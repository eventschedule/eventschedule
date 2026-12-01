<?php

namespace App\Actions\Accounts;

use App\Actions\Schedules\CancelBillingForDeletion;
use App\Exceptions\BillingCancellationException;
use App\Mail\SupportEmail;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\GalleryImage;
use App\Models\RealtimeHit;
use App\Models\Role;
use App\Models\User;
use App\Notifications\DeletedUserNotification;
use App\Services\AccountDeletionService;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\BoostPartnerService;
use App\Services\GoogleCalendarService;
use App\Services\MetaAdsService;
use App\Services\MicrosoftCalendarService;
use App\Utils\GalleryUtils;
use App\Utils\RealtimeTracker;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * A person deletes their own account. The settings page (ProfileController::destroy()) is the only
 * door: no API, admin or console path deletes an account. The door has refused the demo account and
 * a selfhost install's last admin, and checked the password; this does the rest, in the order the
 * door always ran it: the owned schedules' subscriptions first and the hand-over of what the person
 * made for other people's schedules (either failure refuses, nothing deleted), the feedback mail,
 * the audit row, signing out, the person's picture, each owned schedule's calendar hooks and
 * pictures, the person's boosts, everything around the user row (AccountDeletionService::prepare()),
 * the realtime rows, the galleries the cascades take, the farewell mail, then the row, whose
 * database cascades take the schedules, their events and the rest.
 *
 * Signing out is the door's (it is the session), and it runs between the audit row and the
 * teardown as it always has: $signOut is called there. It must come before the row is deleted,
 * because logging out cycles the remember token, which saves the user.
 *
 * Deleting one schedule is a different use case (App\Actions\Schedules\DeleteSchedule): there the
 * schedule's row is deleted with its model events, here the schedules go by the roles.user_id
 * cascade, which runs none, so the teardown around them is repeated here and in
 * AccountDeletionService.
 */
final class DeleteAccount
{
    public function handle(DeleteAccountInput $input, \Closure $signOut): ?DeleteAccountRefused
    {
        $user = $input->user;

        if ($refused = $this->cancelBilling($user)) {
            return $refused;
        }

        // Events, newsletters and templates this account made for schedules other people own are
        // re-keyed to those owners, in one transaction, BEFORE anything irreversible. If that
        // fails, stop: the cascades below would take other people's events with the account.
        try {
            app(AccountDeletionService::class)->handOver($user);
        } catch (\Throwable $e) {
            report($e);

            return new DeleteAccountRefused(DeleteAccountRefused::NOT_HANDED_OVER);
        }

        $this->sendFeedback($user, $input->feedback);

        // How many schedules go with the account, for the Activity card on /admin/realtime: they go
        // by the roles.user_id cascade, which audits nothing. A number, never their names, which can
        // be the name of the person being erased.
        AuditService::log(AuditService::PROFILE_DELETE, $user->id, 'User', $user->id, null, [
            'schedules' => Role::where('user_id', $user->id)->where('is_deleted', false)->count(),
        ]);

        $signOut();

        $this->deletePicture($user);
        $this->tearDownOwnedSchedules($user);
        $this->stopBoosts($user);

        // Everything else around the user row, best effort: delete the files the cascades would
        // strand, forget the address where it is the key (the account-less sign-ups to schedule
        // emails among them), and end every session. Before the gallery purge below, which must
        // not reach the galleries of events the hand-over kept.
        app(AccountDeletionService::class)->prepare($user);

        // Same promise for the last hour of /admin/realtime page views: realtime_hits has no
        // foreign keys (see its migration), so nothing else takes them with the account. Guarded: a
        // selfhost install that pulled the code without migrating must still be able to delete.
        if (RealtimeTracker::tableExists()) {
            RealtimeHit::where('user_id', $user->id)->delete();
        }

        $this->purgeGalleries($user);

        // Send notification to the deleted user
        Notification::route('mail', $user->email)->notify(new DeletedUserNotification($user));

        $user->delete();

        return null;
    }

    /** The subscription of every schedule the person owns; a Stripe failure refuses. */
    private function cancelBilling(User $user): ?DeleteAccountRefused
    {
        // Cancel every owned schedule's subscription before anything else happens. roles.user_id
        // cascades at the database level, so the schedules vanish with the user without a single
        // model event, and subscriptions.role_id has no foreign key: skipping this left Stripe
        // renewing the card of someone whose account no longer existed.
        //
        // Keyed on roles.user_id, not $user->owner(): that is the column the cascade follows, and
        // User::roles() filters out soft-deleted schedules, which can still be billing.
        foreach (Role::where('user_id', $user->id)->whereNotNull('stripe_id')->get() as $ownedRole) {
            try {
                app(CancelBillingForDeletion::class)->handle($ownedRole, $user->id);
            } catch (BillingCancellationException $e) {
                report($e);

                // Nothing has been deleted yet. Any subscription cancelled before the failure
                // stays cancelled, which is what the user asked for either way.
                return new DeleteAccountRefused(DeleteAccountRefused::BILLING_NOT_CANCELLED);
            }
        }

        return null;
    }

    /** Their words, mailed to Event Schedule (the nexus only). */
    private function sendFeedback(User $user, ?string $feedback): void
    {
        // Send feedback email if provided (before logout so we have user data)
        // Skip for demo mode to prevent spam. eventschedule.com only: the address is Event
        // Schedule's own, and no other install, a selfhosted SaaS included (IS_HOSTED without
        // IS_NEXUS), may send its users' names, emails and words to us (self-hosting terms,
        // "what crosses the line").
        if ($feedback !== null && ! is_demo_mode() && config('app.is_nexus')) {
            Mail::to('contact@eventschedule.com')->send(new SupportEmail(
                $user->name ?? $user->email,
                $user->email,
                $feedback,
                'Account Deletion Feedback'
            ));
        }
    }

    /** The person's own picture. */
    private function deletePicture(User $user): void
    {
        if ($user->profile_image_url) {
            $rawPath = $user->getAttributes()['profile_image_url'];
            if (! str_starts_with($rawPath, 'http')) {
                $path = $rawPath;
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
        }
    }

    /** Each owned schedule's Google channel, Outlook subscription and three pictures. */
    private function tearDownOwnedSchedules(User $user): void
    {
        $roles = $user->owner()->get();

        foreach ($roles as $role) {
            // Clean up Google Calendar webhook before deleting role
            if ($role->google_webhook_id && $role->google_webhook_resource_id) {
                try {
                    if ($user->google_token) {
                        $googleCalendarService = app(GoogleCalendarService::class);

                        // Ensure user has valid token before deleting webhook
                        if ($googleCalendarService->ensureValidToken($user)) {
                            $googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                        }
                    }
                } catch (\Exception $e) {
                    \Log::warning('Failed to clean up webhook during user deletion', [
                        'user_id' => $user->id,
                        'role_id' => $role->id,
                        'webhook_id' => $role->google_webhook_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // Clean up the Outlook / Microsoft Graph subscription before deleting role
            if ($role->microsoft_webhook_id && $user->microsoft_token) {
                try {
                    app(MicrosoftCalendarService::class)
                        ->deleteSubscription($user, $role->microsoft_webhook_id);
                } catch (\Exception $e) {
                    \Log::warning('Failed to clean up Outlook subscription during user deletion', [
                        'user_id' => $user->id,
                        'role_id' => $role->id,
                        'subscription_id' => $role->microsoft_webhook_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
        }
    }

    /** The person's open boosts, wherever they run, refunded where the platform holds the money. */
    private function stopBoosts(User $user): void
    {
        // Cancel active boost campaigns before deletion (prevents orphaned Meta campaigns)
        $activeCampaigns = BoostCampaign::where('user_id', $user->id)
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
                \Log::warning('Failed to cancel boost campaign during user deletion', [
                    'campaign_id' => $campaign->id,
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /** The gallery files of the schedules and events the cascades take. */
    private function purgeGalleries(User $user): void
    {
        // The account's schedules and events go by database cascade (roles.user_id,
        // events.user_id, events.creator_role_id), which never reaches GalleryImage's deleting
        // hook, so their gallery files are removed here first.
        $ownedRoleIds = Role::where('user_id', $user->id)->pluck('id');
        GalleryUtils::purge(GalleryImage::query()->where(function ($query) use ($user, $ownedRoleIds) {
            $query->whereIn('role_id', $ownedRoleIds)
                ->orWhereIn('event_id', Event::where('user_id', $user->id)->select('id'))
                ->orWhereIn('event_id', Event::whereIn('creator_role_id', $ownedRoleIds)->select('id'));
        }));
    }
}
