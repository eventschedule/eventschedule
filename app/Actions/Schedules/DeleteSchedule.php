<?php

namespace App\Actions\Schedules;

use App\Exceptions\BillingCancellationException;
use App\Models\AnalyticsAppearancesDaily;
use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\DeletedRoleNotification;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\BoostPartnerService;
use App\Services\DigitalOceanService;
use App\Services\GoogleCalendarService;
use App\Services\InstallmentService;
use App\Services\MetaAdsService;
use App\Services\MicrosoftCalendarService;
use App\Services\OneSignalService;
use App\Services\ScheduleDeletionService;
use App\Services\Storage\StoredFiles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * An owner deletes their own schedule, for the two doors that do: the form
 * (RoleController::delete()) and the API (ApiScheduleController::destroy()). Each door has found
 * the schedule and decided the caller owns it; this holds the teardown both repeated, in the order
 * the form ran it: the subscription first (a Stripe failure refuses, nothing touched), the pictures,
 * the calendar hooks, a performer's events nobody else is on, the analytics, the boosts, then the
 * row, the members' mail and the owner's push.
 *
 * The doors did not tear down alike, and nothing was unified (docs/REFACTOR_PLAN.md, lane 12): the
 * API keeps the row and releases its address (ScheduleDeletionService::markDeleted(), which writes
 * the audit row), and mails the members before it stops the boosts, while the row still has the
 * address the mail's unsubscribe link names; the form deletes the row and also deletes the sponsor
 * logos, gives a direct custom domain back to DigitalOcean, stops the installment plans of the
 * schedule's sales and pushes to the owner. DeleteScheduleInput carries each difference, so a
 * decision about the API is a change at its door.
 *
 * The admin's Mark deleted, a claim's takedown, a block and the meeting-link venue cleanup are a
 * different use case: a reversible takedown with no teardown, ScheduleDeletionService::markDeleted()
 * alone. Deleting an account takes its schedules by the roles.user_id cascade
 * (ProfileController::destroy()).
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
            $role->cancelBillingForDeletion($user->id);
        } catch (BillingCancellationException $e) {
            report($e);

            return new DeleteScheduleRefused(DeleteScheduleRefused::BILLING_NOT_CANCELLED);
        }

        $this->deleteImages($role);

        if ($input->deleteSponsorLogos) {
            $this->deleteSponsorLogos($role);
        }

        $emails = $role->members()->pluck('email');

        if ($input->giveBackCustomDomain) {
            $this->giveBackCustomDomain($role);
        }

        $this->removeGoogleWebhook($role);
        $this->removeOutlookSubscription($role);
        $this->deleteOrphanedEvents($role);
        $this->deleteAnalytics($role);

        if ($input->keepRow) {
            // Mailed while the row still has its address: the mail's unsubscribe link names it,
            // and markDeleted() below releases it.
            $this->mailMembers($role, $user, $emails);
        } else {
            AuditService::log(AuditService::SCHEDULE_DELETE, $user->id, 'Role', $role->id, null, null, $role->name);
        }

        $this->stopBoosts($role);

        if ($input->stopInstallments) {
            $this->stopInstallments($role);
        }

        if ($input->keepRow) {
            // Releases the subdomain as well as setting the flag. Setting is_deleted alone left the
            // name consumed forever - roles.subdomain is UNIQUE and every availability check ignores
            // the flag - which made the API the supported way to squat a good subdomain
            // permanently. Shared with the admin action so "deleted" means one thing.
            //
            // Logs SCHEDULE_DELETE, not the admin.* default: this is an owner deleting their own
            // schedule, and /admin/audit-log filters on the admin. prefix. The service writes that
            // entry, which is why the audit row above is the form's alone.
            app(ScheduleDeletionService::class)
                ->markDeleted($role, $user->id, AuditService::SCHEDULE_DELETE);
        } else {
            $role->delete();

            $this->mailMembers($role, $user, $emails);
        }

        if ($input->pushToOwner) {
            OneSignalService::pushToUser($user, [
                'title_key' => 'messages.push_role_deleted_title',
                'body_key' => 'messages.push_role_deleted_body',
                'body_params' => ['name' => $role->name],
                'url' => route('home'),
                'options' => ['icon' => $role->profile_image_url],
            ], $role);
        }

        return null;
    }

    /** The profile, header and background pictures. */
    private function deleteImages(Role $role): void
    {
        StoredFiles::delete($role->getAttributes()['profile_image_url'] ?? null);

        StoredFiles::delete($role->getAttributes()['header_image_url'] ?? null);

        StoredFiles::delete($role->getAttributes()['background_image_url'] ?? null);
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

    /** A performer's events that nobody else is on. */
    private function deleteOrphanedEvents(Role $role): void
    {
        // Prevent orphaned events
        if ($role->isTalent()) {
            $events = $role->events()->with('roles')->get();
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
        $activeCampaigns = BoostCampaign::where('role_id', $role->id)
            ->unsettled()
            ->get();

        foreach ($activeCampaigns as $campaign) {
            // A partner boost is stopped, never deleted at Meta and never refunded: the platform
            // holds none of its money, and its spend must stay readable for the statement.
            if ($campaign->isPartner()) {
                BoostPartnerService::stopInCascade($campaign);

                continue;
            }

            try {
                $cancelled = \DB::transaction(function () use ($campaign) {
                    $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
                    if (! $campaign || ! $campaign->canBeCancelled()) {
                        return false;
                    }
                    $campaign->update([
                        'status' => 'cancelled',
                        'meta_status' => $campaign->meta_campaign_id ? 'DELETED' : null,
                    ]);

                    return true;
                });

                if ($cancelled) {
                    if ($campaign->meta_campaign_id) {
                        (new MetaAdsService)->deleteCampaign($campaign);
                    }

                    // Gate the STRIPE call, not the refund. settlePayment()'s credit branch
                    // debits boost_credit regardless of mode, so gating the whole block meant
                    // deleting on selfhost destroyed the advertiser's wallet balance outright.
                    // refundOnCancellation() reaches Stripe only when there is an intent, which
                    // a selfhost campaign never has.
                    $campaign->refresh();
                    if (! in_array($campaign->billing_status, ['refunded', 'partially_refunded'])) {
                        $billingService = new BoostBillingService;
                        if ($campaign->billing_status === 'pending') {
                            if (config('app.hosted') && ! config('app.is_testing') && $campaign->stripe_payment_intent_id) {
                                $billingService->cancelPaymentIntent($campaign);
                            }
                        } else {
                            $billingService->refundOnCancellation($campaign);
                        }
                    }
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to cancel boost campaign during schedule deletion', [
                    'campaign_id' => $campaign->id,
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /** The installment plans of its events' sales. */
    private function stopInstallments(Role $role): void
    {
        // Stop off-session installment charges before the schedule goes away.
        //
        // Only a TALENT schedule's single-member events are deleted above, so a venue's or
        // curator's events and sales outlive $role->delete() with their plans intact - and the
        // owner can no longer even see them to stop the charges. Same discipline as the boost
        // loop directly above: unwind live money before deleting.
        try {
            $saleIds = Sale::whereIn('event_id', $role->events()->pluck('events.id'))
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
