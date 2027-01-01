<?php

namespace App\Actions\Schedules;

use App\Actions\Promotions\StopBoosts;
use App\Actions\Promotions\StopBoostsInput;
use App\Exceptions\BillingCancellationException;
use App\Models\AnalyticsAppearancesDaily;
use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\DeletedRoleNotification;
use App\Services\Admin\AuditService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Graphics\HeaderPictures;
use App\Services\Messaging\OneSignalService;
use App\Services\Schedules\DigitalOceanService;
use App\Services\Storage\StoredFiles;
use App\Services\Ticketing\InstallmentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * An owner deletes their own schedule, for the two doors that do: the form
 * (RoleController::delete()) and the API (ApiScheduleController::destroy()). Each door has found
 * the schedule and decided the caller owns it; this holds the teardown both repeated, in the order
 * the form ran it: the subscription first (a Stripe failure refuses, nothing touched), the pictures,
 * the sponsor logos, a direct custom domain given back to DigitalOcean, the calendar hooks, a
 * performer's own events nobody else plays, the analytics, the audit row, the boosts, the installment
 * plans of its own events' sales, then the row, the members' mail and the owner's push.
 *
 * Both doors do all of it: the owner decided (2026-12-01) that a delete through the API is the
 * website's Delete. Until then the API kept the row and released its address
 * (ScheduleDeletionService::markDeleted()), and left the sponsor logos, the custom domain, the
 * installment plans and the push alone (docs/REFACTOR_PLAN.md, Campaign Log "L12 API delete").
 *
 * The admin's Mark deleted, a claim's takedown, a block and the meeting-link venue cleanup are a
 * different use case: a reversible takedown with no teardown, ScheduleDeletionService::markDeleted()
 * alone. Deleting an account takes its schedules by the roles.user_id cascade
 * (App\Actions\Accounts\DeleteAccount).
 */
final class DeleteSchedule
{
    public function handle(DeleteScheduleInput $input): ?DeleteScheduleRefused
    {
        $role = $input->role;
        $user = $input->user;

        // First, before any teardown. The subscription belongs to this row and has no foreign
        // key, so once $role->delete() runs nothing can reach it and Stripe renews it forever.
        // A Stripe failure aborts with the schedule intact.
        try {
            app(CancelBillingForDeletion::class)->handle($role, $user->id);
        } catch (BillingCancellationException $e) {
            report($e);

            return new DeleteScheduleRefused(DeleteScheduleRefused::BILLING_NOT_CANCELLED);
        }

        $this->deleteImages($role);
        $this->deleteSponsorLogos($role);

        $emails = $role->members()->pluck('email');

        $this->giveBackCustomDomain($role);

        $this->removeGoogleWebhook($role);
        $this->removeOutlookSubscription($role);
        $this->deleteOrphanedEvents($role);
        $this->deleteAnalytics($role);

        AuditService::log(AuditService::SCHEDULE_DELETE, $user->id, 'Role', $role->id, null, null, $role->name);

        $this->stopBoosts($role);
        $this->stopInstallments($role);

        $role->delete();

        $this->mailMembers($role, $user, $emails);

        OneSignalService::pushToUser($user, [
            'title_key' => 'messages.push_role_deleted_title',
            'body_key' => 'messages.push_role_deleted_body',
            'body_params' => ['name' => $role->name],
            'url' => route('home'),
            'options' => ['icon' => $role->profile_image_url],
        ], $role);

        return null;
    }

    /** The profile, header and background pictures, and those of its Events graphic's header. */
    private function deleteImages(Role $role): void
    {
        StoredFiles::delete($role->getAttributes()['profile_image_url'] ?? null);

        StoredFiles::delete($role->getAttributes()['header_image_url'] ?? null);

        StoredFiles::delete($role->getAttributes()['background_image_url'] ?? null);

        HeaderPictures::deleteAll($role);
    }

    /** The sponsors' logo files. */
    private function deleteSponsorLogos(Role $role): void
    {
        if ($role->sponsor_logos) {
            $sponsors = json_decode($role->sponsor_logos, true) ?: [];
            foreach ($sponsors as $sponsor) {
                StoredFiles::delete($sponsor['logo'] ?? null);
            }
        }
    }

    /** A direct custom domain given back to DigitalOcean. */
    private function giveBackCustomDomain(Role $role): void
    {
        // Clean up custom domain from DigitalOcean before deleting role.
        //
        // syncDomains() reports failure by RETURNING FALSE, not by throwing, so the catch here
        // never fired for the ordinary failures. Deleting the schedule regardless is still the
        // right call - the user asked for it, and the row is going away either way - but a
        // failure has to be loud, because it strands the hostname in the DO app spec with
        // nothing left in the database to retry from.
        if ($role->custom_domain_mode === 'direct' && $role->custom_domain_host) {
            try {
                $doService = app(DigitalOceanService::class);
                if ($doService->isConfigured()) {
                    if (! $doService->removeDomain($role->custom_domain_host)) {
                        \Log::error('Custom domain left in the DO app spec after a schedule delete', [
                            'role_id' => $role->id,
                            'hostname' => $role->custom_domain_host,
                            'error' => $doService->lastError(),
                        ]);
                    }

                    Cache::forget("custom_domain:{$role->custom_domain_host}");
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up custom domain during role deletion', [
                    'role_id' => $role->id,
                    'hostname' => $role->custom_domain_host,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /** The Google Calendar push channel. */
    private function removeGoogleWebhook(Role $role): void
    {
        // Clean up Google Calendar webhook before deleting role
        if ($role->google_webhook_id && $role->google_webhook_resource_id) {
            try {
                $googleUser = $role->users()->first();
                if ($googleUser && $googleUser->google_token) {
                    $googleCalendarService = app(GoogleCalendarService::class);

                    // Ensure user has valid token before deleting webhook
                    if ($googleCalendarService->ensureValidToken($googleUser)) {
                        $googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                    }
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up webhook during role deletion', [
                    'role_id' => $role->id,
                    'webhook_id' => $role->google_webhook_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /** The Outlook subscription. */
    private function removeOutlookSubscription(Role $role): void
    {
        // Clean up the Outlook / Microsoft Graph subscription before deleting role
        if ($role->microsoft_webhook_id) {
            try {
                $microsoftUser = $role->user;
                if ($microsoftUser && $microsoftUser->microsoft_token) {
                    app(MicrosoftCalendarService::class)
                        ->deleteSubscription($microsoftUser, $role->microsoft_webhook_id);
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up Outlook subscription during role deletion', [
                    'role_id' => $role->id,
                    'subscription_id' => $role->microsoft_webhook_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /** A performer's own events with no other performer. An event somebody else owns only loses this one. */
    private function deleteOrphanedEvents(Role $role): void
    {
        // Prevent orphaned events
        if ($role->isTalent()) {
            $events = $role->ownEvents()->with('roles')->get();
            foreach ($events as $event) {
                if ($event->members()->count() == 1) {
                    $event->delete();
                }
            }
        }
    }

    /** The schedule's daily analytics. */
    private function deleteAnalytics(Role $role): void
    {
        // Delete analytics data
        AnalyticsDaily::where('role_id', $role->id)->delete();
        AnalyticsReferrersDaily::where('role_id', $role->id)->delete();
        AnalyticsAppearancesDaily::where('role_id', $role->id)->delete();
    }

    /** Its boosts stopped, refunded where the platform holds the money. */
    private function stopBoosts(Role $role): void
    {
        // Cancel active boost campaigns before deletion (prevents orphaned Meta campaigns)
        app(StopBoosts::class)->handle(new StopBoostsInput(
            BoostCampaign::where('role_id', $role->id),
            'Failed to cancel boost campaign during schedule deletion',
            ['role_id' => $role->id],
        ));
    }

    /** The installment plans of its own events' sales. An event somebody else owns goes on, and so does what its buyers owe. */
    private function stopInstallments(Role $role): void
    {
        // Stop off-session installment charges before the schedule goes away.
        //
        // Only a TALENT schedule's single-member events are deleted above, so a venue's or
        // curator's events and sales outlive $role->delete() with their plans intact - and the
        // owner can no longer even see them to stop the charges. Same discipline as the boost
        // loop directly above: unwind live money before deleting.
        try {
            $saleIds = Sale::whereIn('event_id', $role->ownEvents()->pluck('events.id'))
                ->where('is_deleted', false)
                ->pluck('id');

            $cancelledPlans = app(InstallmentService::class)
                ->cancelPlansForSales($saleIds, 'schedule_deleted');

            if ($cancelledPlans) {
                \Log::info('Cancelled installment plans during schedule deletion', [
                    'role_id' => $role->id,
                    'plans' => $cancelledPlans,
                ]);
            }
        } catch (\Exception $e) {
            report($e);
            \Log::error('Failed to cancel installment plans during schedule deletion', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** The schedule's members (its owner among them) are told. */
    private function mailMembers(Role $role, User $user, Collection $emails): void
    {
        try {
            Notification::route('mail', $emails)->notify(new DeletedRoleNotification($role, $user));
        } catch (\Exception $e) {
            \Log::warning('Failed to send deletion notification', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
