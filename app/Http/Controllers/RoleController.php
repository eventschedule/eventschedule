<?php

namespace App\Http\Controllers;

use App\Console\Commands\SendTicketReminders;
use App\Exceptions\BillingCancellationException;
use App\Exceptions\ContentModerationException;
use App\Http\Requests\MemberAddRequest;
use App\Http\Requests\RoleCreateRequest;
use App\Http\Requests\RoleEmailVerificationRequest;
use App\Http\Requests\RoleUpdateRequest;
use App\Http\Requests\RoleVideoRemoveRequest;
use App\Http\Requests\RoleVideoSaveRequest;
use App\Http\Requests\RoleVideosSaveRequest;
use App\Http\Requests\ScheduleTransferRequest;
use App\Jobs\PlaceScheduleVenues;
use App\Jobs\RetranslateGlossaryTerms;
use App\Jobs\SendQueuedSms;
use App\Mail\FeedbackRequest;
use App\Mail\TicketReminder;
use App\Models\AnalyticsAppearancesDaily;
use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\AnalyticsSocialClicksDaily;
use App\Models\AnalyticsUtmDaily;
use App\Models\AppointmentType;
use App\Models\AuditLog;
use App\Models\AuroraSetting;
use App\Models\BoostCampaign;
use App\Models\CalendarSync;
use App\Models\CustomDomainSetting;
use App\Models\DismissedTimezoneWarning;
use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventFeed;
use App\Models\EventPhoto;
use App\Models\EventPoll;
use App\Models\EventVideo;
use App\Models\Group;
use App\Models\GuestPageSetting;
use App\Models\NewsletterUnsubscribe;
use App\Models\PageView;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\RoleTransfer;
use App\Models\RoleUser;
use App\Models\Sale;
use App\Models\SeatingPlan;
use App\Models\TicketReminderSetting;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;
use App\Notifications\AddedMemberNotification;
use App\Notifications\DeletedRoleNotification;
use App\Repos\EventRepo;
use App\Services\AnalyticsService;
use App\Services\AppointmentHostService;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\BoostPartnerService;
use App\Services\CalendarArrival;
use App\Services\CuratorSourceService;
use App\Services\DemoService;
use App\Services\DigitalOceanService;
use App\Services\EmailService;
use App\Services\FederationService;
use App\Services\GeocodingService;
use App\Services\GoogleCalendarService;
use App\Services\InstallmentService;
use App\Services\MetaAdsService;
use App\Services\MicrosoftCalendarService;
use App\Services\NotificationEmailService;
use App\Services\OneSignalService;
use App\Services\Participants\ParticipantBookings;
use App\Services\Participants\ParticipantDirectory;
use App\Services\PromoterLinks;
use App\Services\ScheduleDeletionService;
use App\Services\ScheduleTransferService;
use App\Services\SmsService;
use App\Services\Stay22Service;
use App\Services\TicketPresets;
use App\Services\TranslationGlossary;
use App\Services\UsageTrackingService;
use App\Services\VendorMaps\VendorMapKinds;
use App\Services\VenueMap;
use App\Support\EmbedEventView;
use App\Utils\AiImageIssuance;
use App\Utils\Aurora;
use App\Utils\ColorUtils;
use App\Utils\CustomFieldUtils;
use App\Utils\DateUtils;
use App\Utils\GalleryUtils;
use App\Utils\GeminiUtils;
use App\Utils\GuestFunnel;
use App\Utils\HoneypotUtils;
use App\Utils\ImageUtils;
use App\Utils\ImportOptions;
use App\Utils\ListWording;
use App\Utils\OpenAIUtils;
use App\Utils\PhoneUtils;
use App\Utils\QrCodeUtils;
use App\Utils\SetupGuide;
use App\Utils\SlugPatternUtils;
use App\Utils\SponsorUtils;
use App\Utils\UrlUtils;
use App\Utils\VenueUtils;
use App\Utils\VideoUtils;
use Carbon\Carbon;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Mailer\Exception\ExceptionInterface;

class RoleController extends Controller
{
    use Traits\CalendarDataTrait;
    use Traits\RendersGuestNotFound;
    use Traits\ResolvesGuestLanguage;

    // Max events loaded whenever the month window is dropped, which is now both calendar-events
    // endpoints, guest and admin, in either layout. The nearest 400 upcoming rows keep the query
    // bounded (prevents hydrating the full event table on large schedules). It is a cut, not a
    // superset: each query asks for one row more, and the payload's `truncated` says when that
    // row was there, so the end of the list can say later events exist (capListEvents()).
    private const LIST_EVENT_CAP = 400;

    protected $eventRepo;

    public function __construct(EventRepo $eventRepo)
    {
        $this->eventRepo = $eventRepo;
    }

    public function deleteImage(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('update', $role);

        if ($request->image_type == 'profile') {
            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $role->profile_image_url = null;

                $role->save();
            }
        } elseif ($request->image_type == 'background') {
            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $role->background_image_url = null;

                $role->save();
            }
        } elseif ($request->image_type == 'header') {
            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $role->header_image_url = null;

                $role->save();
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('messages.deleted_image')]);
        }

        return redirect(route('role.edit', ['subdomain' => $subdomain]))
            ->with('message', __('messages.deleted_image'));
    }

    public function delete(Request $request, $subdomain)
    {
        $user = $request->user();
        $role = Role::subdomain($subdomain)->firstOrFail();
        $type = $role->type;

        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.demo_mode_settings_disabled'));
        }

        if ($user->id != $role->user_id) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // First, before any teardown. The subscription belongs to this row and has no foreign
        // key, so once $role->delete() runs nothing can reach it and Stripe renews it forever.
        // A Stripe failure aborts with the schedule intact.
        try {
            $role->cancelBillingForDeletion($user->id);
        } catch (BillingCancellationException $e) {
            report($e);

            return redirect()->back()->with('error', __('messages.delete_subscription_cancel_failed'));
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

        if ($role->sponsor_logos) {
            $sponsors = json_decode($role->sponsor_logos, true) ?: [];
            foreach ($sponsors as $sponsor) {
                if (! empty($sponsor['logo'])) {
                    $path = $sponsor['logo'];
                    if (config('filesystems.default') == 'local') {
                        $path = 'public/'.$path;
                    }
                    Storage::delete($path);
                }
            }
        }

        $emails = $role->members()->pluck('email');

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

        // Prevent orphaned events
        if ($role->isTalent()) {
            $events = $role->events()->get();
            foreach ($events as $event) {
                if ($event->members()->count() == 1) {
                    $event->delete();
                }
            }
        }

        // Delete analytics data
        AnalyticsDaily::where('role_id', $role->id)->delete();
        AnalyticsReferrersDaily::where('role_id', $role->id)->delete();
        AnalyticsAppearancesDaily::where('role_id', $role->id)->delete();

        AuditService::log(AuditService::SCHEDULE_DELETE, $user->id, 'Role', $role->id, null, null, $role->name);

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

        $role->delete();

        try {
            Notification::route('mail', $emails)->notify(new DeletedRoleNotification($role, $user));
        } catch (\Exception $e) {
            \Log::warning('Failed to send deletion notification', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);
        }

        OneSignalService::pushToUser($user, [
            'title_key' => 'messages.push_role_deleted_title',
            'body_key' => 'messages.push_role_deleted_body',
            'body_params' => ['name' => $role->name],
            'url' => route('home'),
            'options' => ['icon' => $role->profile_image_url],
        ], $role);

        return redirect(route('home'))
            ->with('message', __('messages.deleted_schedule'));
    }

    /**
     * The follow address opened as a page: an old link, a bookmark, or something that only loads
     * it. Following shows a person's name and email to the schedule, so nothing is done here.
     */
    public function followLanding(Request $request, $subdomain)
    {
        return redirect(Role::findForGuestOrFail($subdomain)->getGuestUrl());
    }

    public function follow(Request $request, $subdomain)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does. This used to redirect, which told anybody who asked that it was there.
        $role = Role::findForGuestOrFail($subdomain);

        // Nobody may follow a placeholder from the outside, and this is a guard rather than a
        // missing button. isEditableBy() grants edit rights on an unclaimed schedule to anyone
        // who follows it, and canMergeRoles() needs no more than that - so a public Follow on a
        // published placeholder is a one-click path to editing, and then absorbing, a page about
        // a stranger. The curator who created the row does not come through here: EventRepo
        // attaches them as a follower at creation, which is what their cleanup rights hang off.
        // unfollow() is the other half of the reason - it soft-deletes an ownerless, email-less
        // role once the last pivot goes, so a follow-then-unfollow would delete the page.
        if ($role->is_deleted || ! $role->hasRealOwner()) {
            return redirect(app_url(route('following', [], false)))
                ->with('error', __('messages.invalid_request'));
        }

        if (! auth()->user()) {
            $lang = session()->has('translate') ? $role->translation_language_code : $role->language_code;

            return redirect_with_pending_action(
                app_url(route('sign_up', ['lang' => $lang], false)),
                [
                    'pending_follow' => $subdomain,
                    'pending_follow_consent_dismissed' => $request->boolean('follow_consent_dismissed'),
                ]
            );
        }

        $user = $request->user();

        // Prevent demo account from following other roles
        if (DemoService::isDemoUser($user)) {
            return redirect(app_url(route('following', [], false)))
                ->with('error', __('messages.demo_mode_restriction'));
        }

        if ($request->boolean('follow_consent_dismissed') && ! $user->follow_consent_dismissed) {
            $user->update(['follow_consent_dismissed' => true]);
        }

        if (! $user->isConnected($role->subdomain)) {
            $user->roles()->attach($role->id, ['level' => 'follower', 'created_at' => now()]);

            // Not when this is the stop on the way to a booking request (HomeController sends
            // pending_request through here): that visitor asked to book, not to follow.
            if (! session()->has('pending_request')) {
                GuestFunnel::count('follow', $request, $role);
            }
        }

        session()->forget('pending_follow');

        if ($subdomain = session('pending_request')) {
            $pendingRole = Role::whereSubdomain($subdomain)->first();

            $pendingData = [
                'pending_request' => $subdomain,
                'pending_request_allow_guest' => session('pending_request_allow_guest', $pendingRole ? ! $pendingRole->bookingFormRequiresAccount() : false),
                'pending_request_form' => session('pending_request_form', 'import'),
            ];

            if ($pendingRole && $pendingRole->isTalent()) {
                // Requesting a talent - need a venue schedule
                if ($user->venues()->count() == 0) {
                    return redirect_with_pending_action(
                        app_url(route('new', ['type' => 'venue'], false)),
                        $pendingData
                    );
                }
                $redirectRole = $user->venues()->first();
            } else {
                // Requesting a venue/curator - need a talent schedule
                if ($user->talents()->count() == 0) {
                    return redirect_with_pending_action(
                        app_url(route('new', ['type' => 'talent'], false)),
                        $pendingData
                    );
                }
                $redirectRole = $user->talents()->first();
            }

            return redirect_with_pending_action(
                app_url(route('event.create', ['subdomain' => $redirectRole->subdomain], false)),
                $pendingData
            );

        } else {
            return redirect(app_url(route('following', [], false)))
                ->with('message', str_replace(':name', $role->name, __('messages.followed_role')));
        }
    }

    public function unfollow(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        $user = $request->user();

        // A follower only. An owner or a team member leaves from the Team tab; taken off here,
        // an owner lost their own schedule and it could be marked deleted behind them.
        if ($user->isFollowing($role->subdomain)) {
            $user->roles()->detach($role->id);

            if (! $role->email && $role->users()->count() === 0) {
                $role->is_deleted = true;
                $role->save();
            }
        }

        return redirect(route('following'))
            ->with('message', str_replace(':name', $role->name, __('messages.unfollowed_role')));
    }

    public function bulkUnfollow(Request $request)
    {
        $subdomains = json_decode($request->input('subdomains', '[]'), true);
        $user = $request->user();
        $count = 0;

        foreach ($subdomains as $subdomain) {
            $role = Role::subdomain($subdomain)->first();
            if ($role && $user->isFollowing($role->subdomain)) {
                $user->roles()->detach($role->id);

                if (! $role->email && $role->users()->count() === 0) {
                    $role->is_deleted = true;
                    $role->save();
                }

                $count++;
            }
        }

        return redirect(route('following'))
            ->with('message', str_replace(':count', $count, __('messages.unfollowed_roles_count')));
    }

    public function mergePreview(Request $request, $subdomain)
    {
        $source = Role::subdomain($subdomain)->where('is_deleted', false)->firstOrFail();
        $targetSubdomain = $request->input('target_subdomain');

        if (! $targetSubdomain) {
            return response()->json(['error' => __('messages.not_authorized')], 422);
        }

        $target = Role::subdomain($targetSubdomain)->where('is_deleted', false)->firstOrFail();
        $user = auth()->user();

        if (! $this->canMergeRoles($source, $target, $user)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if ($source->hasLiveBilling()) {
            return response()->json(['error' => __('messages.merge_source_has_subscription')], 422);
        }

        $totalEvents = DB::table('event_role')->where('role_id', $source->id)->count();
        $targetEventIds = DB::table('event_role')->where('role_id', $target->id)->pluck('event_id');
        $overlapCount = $targetEventIds->isEmpty()
            ? 0
            : DB::table('event_role')
                ->where('role_id', $source->id)
                ->whereIn('event_id', $targetEventIds)
                ->count();

        return response()->json([
            'source_name' => $source->getDisplayName(false),
            'target_name' => $target->getDisplayName(false),
            'event_count' => $totalEvents,
            'overlap_count' => $overlapCount,
        ]);
    }

    public function mergeInto(Request $request, $subdomain)
    {
        $source = Role::subdomain($subdomain)->where('is_deleted', false)->firstOrFail();
        $targetSubdomain = $request->input('target_subdomain');

        if (! $targetSubdomain) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $target = Role::subdomain($targetSubdomain)->where('is_deleted', false)->firstOrFail();
        $user = auth()->user();

        if (! $this->canMergeRoles($source, $target, $user)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // A merge soft-deletes the source, and a deleted schedule must not go on being billed.
        // Refused rather than cancelled on the owner's behalf: ending a paid plan should be a
        // decision they make on the Plan tab, not a side effect of tidying up duplicates. After
        // the authorization check, so it tells nobody else that the schedule has a paid plan.
        if ($source->hasLiveBilling()) {
            return redirect()->back()->with('error', __('messages.merge_source_has_subscription'));
        }

        $eventCount = 0;
        DB::transaction(function () use ($source, $target, &$eventCount) {
            $eventCount = $this->performMerge($source, $target);
        });

        $message = str_replace(
            [':count', ':target'],
            [$eventCount, $target->getDisplayName(false)],
            __('messages.merged_into_count')
        );

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'event_count' => $eventCount, 'message' => $message]);
        }

        return redirect(route('following'))->with('message', $message);
    }

    /**
     * Merge source role into target. Caller must wrap in a DB::transaction.
     * Returns the number of event_role rows moved (excludes overlap-only events).
     */
    private function performMerge(Role $source, Role $target): int
    {
        // A vendor page that stood on a market's map stands there as the page it is merged into.
        // One at a time: the same stall on the same day for both would break the one-vendor rule,
        // and that row is left with the source (which the merge then retires).
        foreach (VendorMapOccupant::where('vendor_role_id', $source->id)->get() as $vendorRow) {
            try {
                $vendorRow->forceFill(['vendor_role_id' => $target->id])->save();
            } catch (QueryException $e) {
                // A duplicate approved spot for that day: keep the target's. Anything else (a
                // deadlock, a lock timeout) has rolled the merge back and must not pass silently.
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
            }
        }

        // (Re-)read existing target event ids inside the helper so when this
        // is called repeatedly in a loop (group merge), each call sees the
        // state left by the previous call and respects the (event_id, role_id)
        // unique on event_role.
        $existingEventIds = DB::table('event_role')
            ->where('role_id', $target->id)
            ->pluck('event_id')
            ->all();

        $movedQuery = DB::table('event_role')->where('role_id', $source->id);

        if (! empty($existingEventIds)) {
            $movedQuery->whereNotIn('event_id', $existingEventIds);
        }

        $eventCount = $movedQuery->update(['role_id' => $target->id]);

        // For overlapping (event_id) rows on source and target, backfill
        // non-empty source pivot fields onto the target row when the
        // target's field is empty. Prevents silent data loss on merge.
        if (! empty($existingEventIds)) {
            $overlappingSourceRows = DB::table('event_role')
                ->where('role_id', $source->id)
                ->whereIn('event_id', $existingEventIds)
                ->get();

            $pivotFields = [
                'name_translated',
                'description_translated',
                'description_html_translated',
                'is_accepted',
                'group_id',
                'google_event_id',
                'caldav_event_uid',
                'caldav_event_etag',
            ];

            foreach ($overlappingSourceRows as $sourceRow) {
                $targetRow = DB::table('event_role')
                    ->where('role_id', $target->id)
                    ->where('event_id', $sourceRow->event_id)
                    ->first();

                if (! $targetRow) {
                    continue;
                }

                $updates = [];
                foreach ($pivotFields as $field) {
                    if ($field === 'is_accepted') {
                        // Tri-state: null=pending, true=accepted, false=declined.
                        // Promote to accepted if either side was accepted; never
                        // silently demote a target that was accepted.
                        $merged = $targetRow->is_accepted || $sourceRow->is_accepted;
                        if ((bool) $merged !== (bool) $targetRow->is_accepted) {
                            $updates['is_accepted'] = (bool) $merged;
                        }

                        continue;
                    }
                    if (empty($targetRow->{$field}) && ! empty($sourceRow->{$field})) {
                        $updates[$field] = $sourceRow->{$field};
                    }
                }

                if (! empty($updates)) {
                    DB::table('event_role')
                        ->where('role_id', $target->id)
                        ->where('event_id', $sourceRow->event_id)
                        ->update($updates);
                }
            }
        }

        // Drop the now-merged source pivot rows for overlapping events.
        DB::table('event_role')->where('role_id', $source->id)->delete();

        // What a schedule's owner decided about the merged-away venue on THEIR venue map (off it,
        // or a pin placed by hand) now belongs to the venue it became. Where the target already
        // has that owner's decision, the target's stands and the source's row is dropped.
        $markedFor = DB::table('venue_map_marks')->where('venue_id', $target->id)->pluck('role_id');
        DB::table('venue_map_marks')->where('venue_id', $source->id)->whereNotIn('role_id', $markedFor)->update(['venue_id' => $target->id]);
        DB::table('venue_map_marks')->where('venue_id', $source->id)->delete();

        // Booking details follow the merge on both sides: what a schedule kept ABOUT the source
        // is now about the target, and what the source kept about the people on its events is
        // the target's. Where the target already has that pair the two are folded into one.
        ParticipantBookings::mergeSchedules($source->id, $target->id);

        // Re-point calendar_syncs.role_id from source to target so future
        // Google/CalDAV sync doesn't lose state or PATCH/DELETE the wrong
        // calendar event. Drop source rows that would collide with an existing
        // (user_id, event_id, target_id) row first.
        $collisionIds = DB::table('calendar_syncs as src')
            ->join('calendar_syncs as tgt', function ($j) {
                $j->on('src.user_id', '=', 'tgt.user_id')
                    ->on('src.event_id', '=', 'tgt.event_id');
            })
            ->where('src.role_id', $source->id)
            ->where('tgt.role_id', $target->id)
            ->pluck('src.id');

        if ($collisionIds->isNotEmpty()) {
            DB::table('calendar_syncs')->whereIn('id', $collisionIds)->delete();
        }

        DB::table('calendar_syncs')
            ->where('role_id', $source->id)
            ->update(['role_id' => $target->id]);

        // Same treatment for Outlook. microsoft_calendar_syncs has its own
        // (user_id, event_id, role_id) unique, and its cascadeOnDelete never fires because the
        // source is only soft-deleted - so without this the rows dangle on a dead schedule and
        // the next Graph sync loses its event ids.
        $microsoftCollisionIds = DB::table('microsoft_calendar_syncs as src')
            ->join('microsoft_calendar_syncs as tgt', function ($j) {
                $j->on('src.user_id', '=', 'tgt.user_id')
                    ->on('src.event_id', '=', 'tgt.event_id');
            })
            ->where('src.role_id', $source->id)
            ->where('tgt.role_id', $target->id)
            ->pluck('src.id');

        if ($microsoftCollisionIds->isNotEmpty()) {
            DB::table('microsoft_calendar_syncs')->whereIn('id', $microsoftCollisionIds)->delete();
        }

        DB::table('microsoft_calendar_syncs')
            ->where('role_id', $source->id)
            ->update(['role_id' => $target->id]);

        // The merged-away schedule's feeds go on reading into the one it became: their events
        // are re-pointed below, and a feed left on a deleted schedule would never be read again
        // while its events lived on with nothing keeping them up to date. A feed of an address
        // the target already reads is dropped (one address is one feed per schedule), and its
        // items go with it: the target's own feed finds the same events by its own ledger.
        if (EventFeed::tablesReady()) {
            $read = DB::table('event_feeds')->where('role_id', $target->id)->pluck('url_hash');
            DB::table('event_feeds')->where('role_id', $source->id)->whereIn('url_hash', $read)->delete();
            DB::table('event_feeds')->where('role_id', $source->id)->update(['role_id' => $target->id, 'group_id' => null]);
        }

        // events.external_id is unique for the schedule that owns the event, so an id both
        // schedules use would stop the re-point below with a duplicate key, inside this
        // transaction. The target's event keeps the id and the merged-away schedule's loses it.
        $takenExternalIds = DB::table('events')
            ->where('creator_role_id', $target->id)
            ->whereNotNull('external_id')
            ->pluck('external_id');
        if ($takenExternalIds->isNotEmpty()) {
            DB::table('events')
                ->where('creator_role_id', $source->id)
                ->whereIn('external_id', $takenExternalIds)
                ->update(['external_id' => null]);
        }

        // Re-point events.creator_role_id so CheckData doesn't later "auto-fix"
        // by picking an arbitrary role on the event.
        DB::table('events')
            ->where('creator_role_id', $source->id)
            ->update(['creator_role_id' => $target->id]);

        // Gallery rows follow: an event's photos belong to its (now re-pointed) owner, and the
        // source schedule's own gallery is appended after the target's, which would otherwise
        // take them with it when the source row is deleted below (role_id cascades).
        DB::table('gallery_images')
            ->where('role_id', $source->id)
            ->whereNotNull('event_id')
            ->update(['role_id' => $target->id]);

        $targetGallerySize = (int) DB::table('gallery_images')
            ->where('role_id', $target->id)
            ->whereNull('event_id')
            ->max('sort_order');

        DB::table('gallery_images')
            ->where('role_id', $source->id)
            ->whereNull('event_id')
            ->update([
                'role_id' => $target->id,
                'sort_order' => DB::raw('sort_order + '.($targetGallerySize + 1)),
            ]);

        // Whether the source's nominal owner actually runs it, decided BEFORE the pivots move.
        // canMergeRoles only requires the source to be UNCLAIMED, and an unclaimed role can still
        // carry someone else's user_id - ConvertsLocationToVenue stamps user_id on every venue it
        // invents while attaching that user only as a follower. Without this test, merging a venue
        // you happen to follow could hand its stranger owner your survivor.
        $sourceHasRealOwner = $source->user_id && DB::table('role_user')
            ->where('role_id', $source->id)
            ->where('user_id', $source->user_id)
            ->whereIn('level', ['owner', 'admin'])
            ->exists();

        // Move role_user (followers/owners) that don't already exist on target.
        $targetLevels = DB::table('role_user')
            ->where('role_id', $target->id)
            ->pluck('level', 'user_id');

        $targetUserIds = $targetLevels->keys()->all();

        // A user on BOTH schedules keeps the stronger of the two levels. Without this the
        // target's level always won, so merging a venue you own into one you merely follow
        // demoted you to follower on the survivor and took away your own edit rights.
        if (! empty($targetUserIds)) {
            $sourceOverlap = DB::table('role_user')
                ->where('role_id', $source->id)
                ->whereIn('user_id', $targetUserIds)
                ->get(['user_id', 'level']);

            foreach ($sourceOverlap as $row) {
                $targetLevel = $targetLevels[$row->user_id] ?? null;
                if ($this->isStrongerLevel($row->level, $targetLevel)) {
                    DB::table('role_user')
                        ->where('role_id', $target->id)
                        ->where('user_id', $row->user_id)
                        ->update(['level' => $row->level]);
                }
            }
        }

        DB::table('role_user')
            ->where('role_id', $source->id)
            ->when(! empty($targetUserIds), function ($q) use ($targetUserIds) {
                $q->whereNotIn('user_id', $targetUserIds);
            })
            ->update(['role_id' => $target->id]);

        DB::table('role_user')->where('role_id', $source->id)->delete();

        // An unclaimed target absorbing a genuinely owned source keeps the owner. Otherwise the
        // survivor stays ownerless forever: isClaimed() never turns true, and the AI import's
        // is_claimable flag (keyed on user_id) would offer someone else's venue to anyone.
        if (! $target->user_id && $sourceHasRealOwner) {
            $target->user_id = $source->user_id;
            $target->save();
        }

        // Re-point role_subscribers and its suppression list onto the survivor.
        //
        // Both are unique on (role_id, email), so a bare update() throws 1062 the moment one
        // address exists on both schedules - and this runs inside performMerge's transaction.
        //
        // Delete-the-collisions-then-update, via a self-join, rather than plucking the target's
        // emails into a whereNotIn: a venue with tens of thousands of subscribers would build a
        // query with that many bind parameters and hit MySQL's placeholder limit mid-merge. The
        // join keeps it to one bounded statement, and it sidesteps 1093 (which forbids a subquery
        // on the table being written) because a multi-table DELETE is allowed to read its own
        // target.
        // Carry the stronger confirmation across before the collision rows are dropped. The delete
        // below keeps the TARGET's row, so a confirmed source colliding with a pending target would
        // demote somebody who has already proved their mailbox - while their follower pivot moves
        // across regardless, leaving them mailed through all_followers with the audience tab
        // rendering "Awaiting confirmation, so they are not emailed" beside their name.
        DB::table('role_subscribers as dst')
            ->join('role_subscribers as src', function ($join) use ($source) {
                $join->on('src.email', '=', 'dst.email')
                    ->where('src.role_id', '=', $source->id);
            })
            ->where('dst.role_id', $target->id)
            ->whereNull('dst.confirmed_at')
            ->whereNotNull('src.confirmed_at')
            ->update(['dst.confirmed_at' => DB::raw('src.confirmed_at')]);

        foreach (['role_subscribers', 'newsletter_unsubscribes'] as $table) {
            DB::table($table.' as src')
                ->join($table.' as dst', function ($join) use ($target) {
                    $join->on('dst.email', '=', 'src.email')
                        ->where('dst.role_id', '=', $target->id);
                })
                ->where('src.role_id', $source->id)
                ->delete();

            DB::table($table)->where('role_id', $source->id)->update(['role_id' => $target->id]);
        }

        // Re-point carpool_offers.role_id so offers attached to the source venue
        // continue to surface against the merged-into venue. Source is only
        // soft-deleted, so the FK's nullOnDelete wouldn't fire on its own.
        DB::table('carpool_offers')
            ->where('role_id', $source->id)
            ->update(['role_id' => $target->id]);

        // Re-point users whose landing schedule was the source. Every read site re-filters
        // is_deleted, so leaving it would not error - it would silently drop them to "no
        // default schedule" instead of following the venue they merged into.
        DB::table('users')
            ->where('default_role_id', $source->id)
            ->update(['default_role_id' => $target->id]);

        $this->repointRoleSources($source, $target);

        // Soft-delete the source.
        $source->is_deleted = true;
        $source->save();

        // Deliberately no eager reconcile here. Re-pointing role_sources above is what makes the
        // data correct: the curator's own is_auto_sourced rows are untouched by a venue merge,
        // and the events they point at have just been moved onto the target, which the
        // eligibility rule reads - so there is no window in which the curator is missing events.
        // Running CuratorSourceService::reconcile() as well would put an insert and a delete of
        // up to curator_source_batch rows EACH, per source, inside the caller's transaction and
        // hold row locks on event_role for the length of an HTTP request. The five-minute pass
        // picks up anything genuinely outstanding.
        return $eventCount;
    }

    /**
     * Carry role_sources across a merge, in both directions.
     *
     * A curator may list a VENUE as an event source (saveEventSources accepts talent and venue),
     * so a merged-away venue can be somebody's source. The FK is onDelete('cascade'), but the
     * source is only soft-deleted here, so nothing fires - the same reason carpool_offers above
     * needs an explicit re-point. Left alone, CuratorSourceService::applyEligibility() stops
     * matching the row (it requires source_role.is_deleted = false), and the next
     * app:sync-curator-sources pass DELETES every is_auto_sourced event_role row that source was
     * feeding while linkMissing() adds nothing back, because the survivor is not in role_sources.
     * The curator's calendar silently empties for that venue.
     *
     * Two curators can be merged as well, hence the second pass over role_id.
     */
    private function repointRoleSources(Role $source, Role $target): void
    {

        // The source as somebody's SOURCE.
        $asSource = DB::table('role_sources')->where('source_role_id', $source->id)->get();
        $curatorsAlreadyOnTarget = DB::table('role_sources')
            ->where('source_role_id', $target->id)
            ->pluck('role_id')
            ->all();

        foreach ($asSource as $row) {
            // Self-referential (the target's own curator row), or a duplicate of a row the
            // curator already holds - the unique is (role_id, source_role_id), so these have to
            // be dropped rather than updated.
            if ((int) $row->role_id === (int) $target->id
                || in_array($row->role_id, $curatorsAlreadyOnTarget)) {
                DB::table('role_sources')->where('id', $row->id)->delete();

                continue;
            }

            DB::table('role_sources')->where('id', $row->id)->update(['source_role_id' => $target->id]);
            $curatorsAlreadyOnTarget[] = $row->role_id;
        }

        // The source as a CURATOR in its own right.
        $asCurator = DB::table('role_sources')->where('role_id', $source->id)->get();
        $sourcesAlreadyOnTarget = DB::table('role_sources')
            ->where('role_id', $target->id)
            ->pluck('source_role_id')
            ->all();

        foreach ($asCurator as $row) {
            if ((int) $row->source_role_id === (int) $target->id
                || in_array($row->source_role_id, $sourcesAlreadyOnTarget)) {
                DB::table('role_sources')->where('id', $row->id)->delete();

                continue;
            }

            DB::table('role_sources')->where('id', $row->id)->update(['role_id' => $target->id]);
            $sourcesAlreadyOnTarget[] = $row->source_role_id;
        }
    }

    /**
     * True when $level grants strictly more than $against. Unknown/missing levels rank lowest.
     *
     * viewer and follower rank EQUAL on purpose - neither is strictly better than the other here.
     * A viewer is on the team but read-only, while a follower gets edit rights on an UNCLAIMED
     * role (Role::isEditableBy) and is the only level that appears on the Following page
     * (User::following). Ranking viewer above follower would have a merge quietly relabel a
     * followed venue as viewer, dropping it off Following and, when it is unclaimed, taking away
     * the edit rights this promotion exists to protect. Equal means the target keeps its own
     * level, which is the pre-existing behaviour, and only a genuine owner/admin promotion wins.
     */
    private function isStrongerLevel(?string $level, ?string $against): bool
    {
        $rank = ['follower' => 1, 'viewer' => 1, 'admin' => 2, 'owner' => 3];

        return ($rank[$level] ?? 0) > ($rank[$against] ?? 0);
    }

    private function canMergeRoles(Role $source, Role $target, $user, bool $allowDeletedSource = false, bool $allowDeletedTarget = false): bool
    {
        if (! $user) {
            return false;
        }

        if ($source->id === $target->id) {
            return false;
        }

        if ($source->type !== $target->type) {
            return false;
        }

        if ($allowDeletedSource && $source->is_deleted) {
            // User::roles() filters is_deleted=false, so isEditableBy returns false
            // for any soft-deleted role. Check role_user directly so the original
            // owner can still merge a venue they (or another session) soft-deleted.
            // Mirror isEditableBy: followers can edit unclaimed venues, so allow them
            // to merge unclaimed soft-deleted ones too.
            $allowedLevels = $source->isClaimed() || $source->hasRealOwner()
                ? ['owner', 'admin']
                : ['owner', 'admin', 'follower'];

            $hasDirectEditor = DB::table('role_user')
                ->where('role_id', $source->id)
                ->where('user_id', $user->id)
                ->whereIn('level', $allowedLevels)
                ->exists();

            if (! $hasDirectEditor) {
                return false;
            }
        } elseif (! $source->isEditableBy($user)) {
            return false;
        }

        // Mirror isEditableBy(): owner/admin always, plus follower on an unclaimed
        // target. An unclaimed venue has no verified operator to protect from a
        // curator consolidating their own duplicates.
        if ($allowDeletedTarget && $target->is_deleted) {
            $allowedLevels = $target->isClaimed() || $target->hasRealOwner()
                ? ['owner', 'admin']
                : ['owner', 'admin', 'follower'];

            $hasDirectTargetEditor = DB::table('role_user')
                ->where('role_id', $target->id)
                ->where('user_id', $user->id)
                ->whereIn('level', $allowedLevels)
                ->exists();

            if (! $hasDirectTargetEditor) {
                return false;
            }
        } elseif (! $target->isEditableBy($user)) {
            return false;
        }

        // Source must be unclaimed to prevent destroying someone else's verified record.
        if ($source->isClaimed()) {
            return false;
        }

        return true;
    }

    /**
     * True when both roles share at least one owner/admin user, i.e. they are managed by
     * the same person. Used to decide whether a curator's acceptance should carry onto a
     * co-owned venue/talent.
     */
    private function rolesShareOwner(Role $a, Role $b): bool
    {
        return DB::table('role_user as a')
            ->join('role_user as b', 'a.user_id', '=', 'b.user_id')
            ->where('a.role_id', $a->id)
            ->where('b.role_id', $b->id)
            ->whereIn('a.level', ['owner', 'admin'])
            ->whereIn('b.level', ['owner', 'admin'])
            ->exists();
    }

    /**
     * Return duplicate-venue groups across a curator schedule's future, accepted
     * events. Each group is an array of Role models sharing a normalized
     * name|city|country key, with $venue->future_event_count and
     * $venue->ids_hash populated. Soft-deleted venues are included (the whole
     * point of the tool). Groups dismissed by $userId are filtered out.
     */
    private function venueDuplicateGroups(Role $schedule, ?int $userId = null): array
    {
        $eventIds = DB::table('event_role')
            ->where('role_id', $schedule->id)
            ->where('is_accepted', true)
            ->pluck('event_id');

        if ($eventIds->isEmpty()) {
            return [];
        }

        $futureEventIds = Event::whereIn('id', $eventIds)
            ->upcomingOrOngoing()
            ->pluck('id');

        if ($futureEventIds->isEmpty()) {
            return [];
        }

        // Per-venue future-event count on this schedule. Use DISTINCT event_id
        // because event_role has one row per (event, venue, group), so an event
        // associated with multiple sub-schedules would otherwise be counted twice.
        $countsByVenue = DB::table('event_role')
            ->whereIn('event_id', $futureEventIds)
            ->select('role_id', DB::raw('COUNT(DISTINCT event_id) as future_event_count'))
            ->groupBy('role_id')
            ->pluck('future_event_count', 'role_id');

        $venueIds = $countsByVenue->keys()->all();

        if (empty($venueIds)) {
            return [];
        }

        $venues = Role::whereIn('id', $venueIds)
            ->where('type', 'venue')
            ->get(['id', 'subdomain', 'name', 'city', 'country_code', 'email_verified_at', 'phone_verified_at', 'user_id', 'is_deleted']);

        foreach ($venues as $venue) {
            $venue->future_event_count = (int) ($countsByVenue[$venue->id] ?? 0);
        }

        $grouped = VenueUtils::groupDuplicates($venues);

        $dismissedHashes = [];
        if ($userId) {
            $dismissedHashes = DismissedVenueMergeSuggestion::where('user_id', $userId)
                ->where('role_id', $schedule->id)
                ->pluck('venue_ids_hash')
                ->all();
        }

        $groups = [];
        foreach ($grouped as $group) {
            if (count($group) < 2) {
                continue;
            }
            $ids = array_map(fn ($v) => $v->id, $group);
            $hash = DismissedVenueMergeSuggestion::hashForVenueIds($ids);
            if (in_array($hash, $dismissedHashes, true)) {
                continue;
            }
            foreach ($group as $venue) {
                $venue->ids_hash = $hash;
            }
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * Upcoming, accepted events on this schedule whose effective timezone differs from the
     * schedule's timezone (so they may publish at the wrong time in graphics/emails). Returns an
     * empty collection when the warning has been dismissed for the current off-timezone set
     * (passing $userId), or pass no $userId to get the raw set regardless of dismissal.
     */
    private function offTimezoneEvents(Role $schedule, ?int $userId = null): Collection
    {
        if (! $schedule->timezone) {
            return collect();
        }

        // The schedule's OWN events. Every accepted link used to count, so a curator relabelled
        // the timezone of events it only lists, moving their real start for their own schedules.
        $eventIds = $schedule->ownEvents()->wherePivot('is_accepted', true)->pluck('events.id');

        if ($eventIds->isEmpty()) {
            return collect();
        }

        $events = Event::whereIn('id', $eventIds)
            ->upcomingOrOngoing()
            ->where('is_private', false)
            ->where('is_draft', false)
            ->whereNull('event_password')
            ->with('user:id,timezone')
            ->get(['id', 'name', 'starts_at', 'timezone', 'user_id'])
            ->filter(fn (Event $event) => $event->isOffTimezoneFor($schedule))
            ->values();

        if ($userId && $events->isNotEmpty()) {
            $hash = DismissedTimezoneWarning::hashForEventIds($events->pluck('id')->all());
            $dismissed = DismissedTimezoneWarning::where('user_id', $userId)
                ->where('role_id', $schedule->id)
                ->where('events_hash', $hash)
                ->exists();

            if ($dismissed) {
                return collect();
            }
        }

        return $events;
    }

    public function dismissTimezoneWarning(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        // Recompute the current off-timezone set server-side and dismiss exactly that set, so the
        // banner re-appears if a new off-timezone event later changes the set (and hash).
        $events = $this->offTimezoneEvents($role);

        if ($events->isNotEmpty()) {
            DismissedTimezoneWarning::firstOrCreate([
                'user_id' => auth()->user()->id,
                'role_id' => $role->id,
                'events_hash' => DismissedTimezoneWarning::hashForEventIds($events->pluck('id')->all()),
            ]);
        }

        return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);
    }

    public function fixEventsTimezone(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $events = $this->offTimezoneEvents($role);

        // Nothing left to fix (a double submit, or another editor got here first). The banner is
        // already gone, so say nothing rather than report a failure.
        if ($events->isEmpty()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);
        }

        // The button always fixes the events onto the schedule's own timezone. Require the posted
        // value to still match it, so a schedule-timezone change since the banner rendered can't
        // relabel every event to a zone the curator never saw in the confirmation dialog.
        if (! $role->timezone || $request->input('timezone') !== $role->timezone) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);
        }

        // Re-fetch full rows: offTimezoneEvents() selects only a few columns, and saving a partially
        // loaded event would let the saving hook re-derive the *_html columns from unloaded (null)
        // source columns and wipe them.
        $events = Event::whereIn('id', $events->pluck('id'))->get();

        foreach ($events as $event) {
            // Relabel only: keep the wall-clock starts_at and change the timezone it was captured in,
            // so 20:00 America/New_York becomes 20:00 Asia/Jerusalem (the event was really in the
            // schedule's timezone; only its label was wrong).
            $event->timezone = $role->timezone;
            $event->save();

            // The relabel moves the event's absolute instant, so push it to any external calendars the
            // event's roles sync to (both no-op when nothing is synced).
            $event->syncToGoogleCalendar('update');
            $event->syncToMicrosoftCalendar('update');
            $event->syncToCalDAV('update');

            AuditService::log(AuditService::EVENT_UPDATE, auth()->id(), 'Event', $event->id, null, null, $event->name);
        }

        return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
            ->with('message', __('messages.timezone_updated'));
    }

    public function mergeVenues($subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('home')->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $groups = $this->venueDuplicateGroups($role, auth()->user()->id);

        return view('role/merge_venues', [
            'groups' => $groups,
            'backUrl' => route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']),
            'mergeUrl' => route('role.merge_venues_group', ['subdomain' => $role->subdomain]),
            'previewUrl' => route('role.merge_venues_preview', ['subdomain' => $role->subdomain]),
            'dismissUrl' => route('role.merge_venues_dismiss', ['subdomain' => $role->subdomain]),
            'introKey' => 'merge_venues_intro',
            'emptyStateKey' => 'merge_venues_empty_state',
            'eventCountKey' => 'merge_venues_future_events_count',
        ]);
    }

    /**
     * True iff every id in $ids comes from a single duplicate group. Prevents
     * crafted requests from mixing venues that happen to each be in some
     * duplicate group but not the same one.
     */
    /**
     * The account-wide group (mergeableGroups()) whose WHOLE set holds every one of $ids, or null.
     *
     * @return array<int, Role>|null
     */
    private function fullGroupOf(array $groups, array $ids): ?array
    {
        foreach ($groups as $group) {
            if (! array_diff($ids, $group[0]->full_ids ?? [])) {
                return $group;
            }
        }

        return null;
    }

    private function idsBelongToSingleGroup(array $groups, array $ids): bool
    {
        foreach ($groups as $group) {
            $groupIds = array_map(fn ($v) => $v->id, $group);
            if (! array_diff($ids, $groupIds)) {
                return true;
            }
        }

        return false;
    }

    public function mergeVenuesGroupPreview(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return response()->json(['error' => __('messages.not_authorized')], 422);
        }

        $allIds = array_merge([$targetId], $sourceIds);
        $groups = $this->venueDuplicateGroups($role, auth()->user()->id);
        if (! $this->idsBelongToSingleGroup($groups, $allIds)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $target = Role::where('id', $targetId)->where('type', 'venue')->firstOrFail();

        // Scope counts to this curator's future, accepted events so the dialog
        // matches the per-venue totals shown on the page. The merge itself still
        // re-points every event_role row (past + future); this only changes what
        // the preview reports to the user.
        $curatorEventIds = DB::table('event_role')
            ->where('role_id', $role->id)
            ->where('is_accepted', true)
            ->pluck('event_id');

        $futureCuratorEventIds = Event::whereIn('id', $curatorEventIds)
            ->upcomingOrOngoing()
            ->pluck('id');

        $sourceEventIds = DB::table('event_role')
            ->whereIn('role_id', $sourceIds)
            ->whereIn('event_id', $futureCuratorEventIds)
            ->pluck('event_id')
            ->unique();
        $totalEvents = $sourceEventIds->count();

        $targetEventIds = DB::table('event_role')
            ->where('role_id', $target->id)
            ->whereIn('event_id', $futureCuratorEventIds)
            ->pluck('event_id')
            ->unique();
        $overlapEvents = $sourceEventIds->intersect($targetEventIds)->count();

        return response()->json([
            'source_count' => count($sourceIds),
            'total_events' => $totalEvents,
            'overlap_events' => $overlapEvents,
            'target_name' => $target->getDisplayName(false),
            'target_is_deleted' => (bool) $target->is_deleted,
        ]);
    }

    public function mergeVenuesGroup(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $user = auth()->user();
        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $allIds = array_merge([$targetId], $sourceIds);
        $groups = $this->venueDuplicateGroups($role, $user->id);
        if (! $this->idsBelongToSingleGroup($groups, $allIds)) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.not_authorized'));
        }

        $target = Role::where('id', $targetId)->where('type', 'venue')->firstOrFail();
        $sources = Role::whereIn('id', $sourceIds)->where('type', 'venue')->get();

        // Curator-driven merge: the screen guard above requires the user to be
        // an editor of the curator schedule, and idsBelongToSingleGroup() above
        // proves every venue in this request is part of this curator's duplicate
        // set. Venue-level access (canMergeRoles -> isEditableBy) is the wrong
        // gate here because curator-imported venues frequently have no role_user
        // row for the curator's editors - EventRepo::saveEvent's followNewRoles
        // flag is false for Eventbrite, WhatsApp, and guest-submission paths.
        // Structural checks only; partition so a single bad row (e.g. someone
        // claimed a venue between page render and submit) doesn't abort the batch.
        //
        // Two things the group test does not prove, because a group is only "same name, same
        // country, on one of this curator's coming events": that a source is nobody's, and that
        // the caller has any say over the target.
        $callerRunsTarget = DB::table('role_user')
            ->where('role_id', $target->id)
            ->where('user_id', $user->id)
            ->whereIn('level', ['owner', 'admin'])
            ->exists();

        // A venue its owner deleted is not brought back by somebody else's tidying.
        if ($target->is_deleted && $target->hasRealOwner() && ! $callerRunsTarget) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        [$validated, $skipped] = $sources->partition(function ($source) use ($target, $user, $callerRunsTarget) {
            if ($source->id === $target->id) {
                return false;
            }
            if ($source->type !== $target->type) {
                return false;
            }

            // Never destroy a claimed venue's verified record.
            if ($source->isClaimed()) {
                return false;
            }

            // Nor a venue somebody runs, unless the caller is one of the people who run it. An
            // owned venue with no verified contact is not a placeholder.
            if ($source->hasRealOwner() && ! $user->isEditor($source->subdomain)) {
                return false;
            }

            // A source's team comes over with it (performMerge() keeps each person's level). Onto
            // a venue the caller does not run, that put the caller's own owner row on somebody
            // else's venue.
            if (! $callerRunsTarget && DB::table('role_user')->where('role_id', $source->id)->where('level', '!=', 'follower')->exists()) {
                return false;
            }

            // Nor one that is still paying for a plan - see mergeInto().
            if ($source->hasLiveBilling()) {
                return false;
            }

            return true;
        });

        if ($validated->isEmpty()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $eventCount = 0;
        DB::transaction(function () use ($role, $validated, $target, &$eventCount) {
            foreach ($validated as $source) {
                $eventCount += $this->performMerge($source, $target);
            }

            // Auto-revive the target if it was soft-deleted.
            if ($target->is_deleted) {
                $target->is_deleted = false;
                $target->save();
            }

            // When the curator and the target venue are owned by the same user, the merge
            // is a self-consolidation: the events are already accepted on the curator, so
            // accept them on the venue too. Otherwise the venue's own page keeps hiding them
            // (its is_accepted stays false/null from the importer). Gate on co-ownership so a
            // merge into a venue claimed by someone else never force-accepts onto their page.
            if ($this->rolesShareOwner($role, $target)) {
                // Events sitting on the target venue but not yet accepted there...
                $pendingEventIds = DB::table('event_role')
                    ->where('role_id', $target->id)
                    ->where(fn ($q) => $q->whereNull('is_accepted')->orWhere('is_accepted', false))
                    ->pluck('event_id');

                // ...that the curator has already accepted. Materialised (no event_role subquery inside
                // the UPDATE) to avoid MySQL error 1093 (can't update a table referenced by a subquery
                // in its own WHERE).
                $acceptedEventIds = DB::table('event_role')
                    ->where('role_id', $role->id)
                    ->where('is_accepted', true)
                    ->whereIn('event_id', $pendingEventIds)
                    ->pluck('event_id');

                if ($acceptedEventIds->isNotEmpty()) {
                    DB::table('event_role')
                        ->where('role_id', $target->id)
                        ->whereIn('event_id', $acceptedEventIds)
                        ->update(['is_accepted' => true]);
                }
            }
        });

        if ($skipped->isNotEmpty()) {
            $message = str_replace(
                [':done', ':total', ':skipped', ':target'],
                [$validated->count(), $sources->count(), $skipped->count(), $target->getDisplayName(false)],
                __('messages.merge_venues_partial_result')
            );
        } else {
            $message = str_replace(
                [':count', ':target'],
                [$eventCount, $target->getDisplayName(false)],
                __('messages.merged_into_count')
            );
        }

        $remaining = count($this->venueDuplicateGroups($role, $user->id));
        $next = $remaining > 0
            ? route('role.merge_venues', ['subdomain' => $subdomain])
            : route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']);

        return redirect($next)->with('message', $message);
    }

    public function dismissVenueMergeSuggestion(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain) || ! $role->isCurator()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        $venueIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('venue_ids', [])));
        if (count($venueIds) < 2) {
            return redirect()->back();
        }

        $groups = $this->venueDuplicateGroups($role, auth()->user()->id);
        if (! $this->idsBelongToSingleGroup($groups, $venueIds)) {
            return redirect()->route('role.merge_venues', ['subdomain' => $subdomain])
                ->with('error', __('messages.not_authorized'));
        }

        $hash = DismissedVenueMergeSuggestion::hashForVenueIds($venueIds);

        DismissedVenueMergeSuggestion::firstOrCreate([
            'user_id' => auth()->user()->id,
            'role_id' => $role->id,
            'venue_ids_hash' => $hash,
        ]);

        return redirect()->route('role.merge_venues', ['subdomain' => $subdomain]);
    }

    /**
     * Duplicate-venue groups across everything the user is connected to, rather than across one
     * schedule's upcoming events.
     *
     * The per-schedule version keys off event_role, so it can only ever see venues that carry
     * events. The venues that actually pile up are the opposite: stubs invented by an import or
     * a calendar sync that were never attached to anything, which is exactly what clutters the
     * venue picker and the Following list. Soft-deleted venues are included on purpose - they
     * still hold event_role rows, so a "deleted" duplicate is precisely what needs merging.
     *
     * Each venue is decorated with $venue->future_event_count (its TOTAL event count here) and
     * $venue->ids_hash, which the shared merge view and the dismissal check both read.
     *
     * $type 'talent' gives the same page for participant schedules: a curator who types a team
     * under "Someone new" for every game ends up with one stub per game, all followed by them.
     * Those are grouped on their WHOLE name and country (sameNameGroups()), never on the leading
     * comma segment the venue key uses, because an act is routinely called "Earth, Wind & Fire".
     *
     * @return array<int, array<int, Role>>
     */
    private function userVenueDuplicateGroups(User $user, string $type = 'venue'): array
    {
        return $this->userDuplicateGroupsByType($user, [$type])[$type];
    }

    /**
     * userVenueDuplicateGroups() for several types in one pass, keyed by type: /following
     * counts venues and participants on every load, and two scans were four more queries there.
     *
     * @param  array<int, string>  $types
     * @return array<string, array<int, array<int, Role>>>
     */
    private function userDuplicateGroupsByType(User $user, array $types): array
    {
        $result = array_fill_keys($types, []);

        // The two facts canMergeRoles() would re-query per venue, fetched once. This method runs
        // on every /following load, so a per-member isEditor()/isFollowing() pair would be N+1
        // against exactly the users who have the most duplicates.
        $levelsByRoleId = DB::table('role_user')
            ->where('user_id', $user->id)
            ->pluck('level', 'role_id');

        if ($levelsByRoleId->isEmpty()) {
            return $result;
        }

        // Not $user->roles(): that filters is_deleted, and soft-deleted duplicates are half the
        // point of this page. No column list either - withCount() has already set the query's
        // columns, so Builder::onceWithColumns() would ignore one, and the whole row is needed
        // by the view anyway.
        // COUNT(DISTINCT event_id), not withCount's count(*): event_role holds one row per
        // (event, role, sub-schedule), so a plain count double-counts an event filed under two
        // sub-schedules. Matches what venueDuplicateGroups() does on the curator page.
        $allRoles = Role::whereIn('id', $levelsByRoleId->keys())
            ->whereIn('type', $types)
            ->withCount(['events' => fn ($q) => $q->select(DB::raw('count(distinct events.id)'))])
            ->get();

        foreach ($allRoles as $venue) {
            $venue->future_event_count = (int) $venue->events_count;
        }

        // Dismissals share the venue table: a hash is of role ids, which are unique across types.
        $dismissedHashes = DismissedVenueMergeSuggestion::where('user_id', $user->id)
            ->whereNull('role_id')
            ->pluck('venue_ids_hash')
            ->all();

        $runIds = VenueUtils::runIds($allRoles->pluck('id')->all());

        foreach ($types as $type) {
            $venues = $allRoles->where('type', $type)->values();
            $result[$type] = $this->mergeableGroups(
                $type === 'venue' ? VenueUtils::duplicateGroups($venues) : self::sameNameGroups($venues),
                $dismissedHashes,
                $levelsByRoleId,
                $runIds
            );
        }

        return $result;
    }

    /**
     * The candidate groups that are worth offering: not dismissed, and with a legal target.
     *
     * @param  array<int, array<int, Role>>  $candidateGroups
     * @param  array<int, string>  $dismissedHashes
     * @return array<int, array<int, Role>>
     */
    /**
     * @param  array<int, int>  $runIds  the candidates somebody runs (VenueUtils::runIds()):
     *                                   "nobody runs it" is that, never ! isClaimed() alone, which
     *                                   reads an owned schedule whose address is unverified as a
     *                                   placeholder (canMergeRoles() would then refuse every merge
     *                                   the page offered, and the notice would never clear).
     */
    private function mergeableGroups(array $candidateGroups, array $dismissedHashes, Collection $levelsByRoleId, array $runIds): array
    {
        // Mirrors isEditableBy() in memory: owner or admin always, a follower only where nobody
        // runs it. Deciding what to DISPLAY is all this does - mergeMyDuplicatesGroup() still
        // runs the real canMergeRoles() per pair on re-fetched rows.
        $editable = fn (Role $role) => in_array($levelsByRoleId[$role->id] ?? null, ['owner', 'admin'], true)
            || (($levelsByRoleId[$role->id] ?? null) === 'follower' && ! $role->isClaimed() && ! in_array($role->id, $runIds));

        $groups = [];

        foreach ($candidateGroups as $group) {
            // A dismissal is stored against the WHOLE group, as it always was, so one made before
            // the page narrowed its groups still holds, and a save can find it from the name
            // alone (EventRepo::existingParticipantNamed()).
            $fullHash = DismissedVenueMergeSuggestion::hashForVenueIds(array_map(fn ($v) => $v->id, $group));

            if (in_array($fullHash, $dismissedHashes, true)) {
                continue;
            }

            // Only what can be merged is offered: the target among the schedules this person may
            // edit, and every one of those nobody has claimed. Someone else's real page that they
            // follow stays off the group rather than taking the group down with it - picked as
            // the target (it wins pickBest()), it used to hide the copies the page is for.
            $offerable = array_values(array_filter($group, $editable));

            if (count($offerable) < 2) {
                continue;
            }

            $target = VenueUtils::pickBest($offerable);
            $shown = array_values(array_filter($offerable, fn (Role $role) => $role->id === $target->id || ! $role->isClaimed()));

            if (count($shown) < 2) {
                continue;
            }

            $shownHash = DismissedVenueMergeSuggestion::hashForVenueIds(array_map(fn ($v) => $v->id, $shown));

            if (in_array($shownHash, $dismissedHashes, true)) {
                continue;
            }

            // The whole group rides along: a merge or a dismissal is checked against it, not
            // against what was shown, so a source claimed between render and submit is skipped
            // by canMergeRoles() (the partial-result message) rather than refusing the batch.
            $fullIds = array_map(fn ($v) => $v->id, $group);
            foreach ($shown as $role) {
                $role->ids_hash = $shownHash;
                $role->dismiss_hash = $fullHash;
                $role->full_ids = $fullIds;
            }

            $groups[] = $shown;
        }

        return $groups;
    }

    /**
     * Schedules of one type that share a name and a country, in groups of two or more. The
     * account-wide participant merge page and EventRepo::existingParticipantNamed() use the same
     * key (roles.name_normalized and the country), so what a save reuses and what this page
     * offers to merge never disagree.
     *
     * @return array<int, array<int, Role>>
     */
    private static function sameNameGroups(iterable $roles): array
    {
        $grouped = [];

        foreach ($roles as $role) {
            $name = GeminiUtils::normalizeForMatch($role->name);

            if ($name === '') {
                continue;
            }

            $grouped[$name.'|'.strtolower((string) $role->country_code)][] = $role;
        }

        return array_values(array_filter($grouped, fn ($group) => count($group) > 1));
    }

    public function mergeMyVenues()
    {
        return $this->mergeMyDuplicates('venue');
    }

    public function mergeMyParticipants()
    {
        return $this->mergeMyDuplicates('talent');
    }

    public function mergeMyVenuesPreview(Request $request)
    {
        return $this->mergeMyDuplicatesPreview($request, 'venue');
    }

    public function mergeMyParticipantsPreview(Request $request)
    {
        return $this->mergeMyDuplicatesPreview($request, 'talent');
    }

    public function mergeMyVenuesGroup(Request $request)
    {
        return $this->mergeMyDuplicatesGroup($request, 'venue');
    }

    public function mergeMyParticipantsGroup(Request $request)
    {
        return $this->mergeMyDuplicatesGroup($request, 'talent');
    }

    public function dismissMyVenueMergeSuggestion(Request $request)
    {
        return $this->dismissMyMergeSuggestion($request, 'venue');
    }

    public function dismissMyParticipantMergeSuggestion(Request $request)
    {
        return $this->dismissMyMergeSuggestion($request, 'talent');
    }

    /** The route names of the account-wide merge page for one type of schedule. */
    private static function myMergeRoute(string $type, string $action = ''): string
    {
        return ($type === 'venue' ? 'following.merge_venues' : 'following.merge_participants').$action;
    }

    private function mergeMyDuplicates(string $type)
    {
        if (is_demo_mode()) {
            return redirect()->route('home')->with('error', __('messages.demo_mode_restriction'));
        }

        return view('role/merge_venues', $this->myVenueMergeViewData(
            $this->userVenueDuplicateGroups(auth()->user(), $type),
            $type
        ));
    }

    /** Shared view payload so one merge view serves both the curator page and this one. */
    private function myVenueMergeViewData(array $groups, string $type = 'venue'): array
    {
        $data = [
            'groups' => $groups,
            'backUrl' => route('following'),
            'mergeUrl' => route(self::myMergeRoute($type, '_group')),
            'previewUrl' => route(self::myMergeRoute($type, '_preview')),
            'dismissUrl' => route(self::myMergeRoute($type, '_dismiss')),
            'introKey' => 'merge_venues_intro_all',
            'emptyStateKey' => 'merge_venues_empty_state_all',
            'eventCountKey' => 'merge_venues_events_count',
        ];

        if ($type === 'talent') {
            $data['titleKey'] = 'merge_participants_title';
            $data['introKey'] = 'merge_participants_intro_all';
            $data['emptyStateKey'] = 'merge_participants_empty_state_all';
            $data['summaryKey'] = 'merge_participants_summary_counts';
            $data['previewSummaryKey'] = 'merge_participants_preview_summary';
        }

        return $data;
    }

    private function mergeMyDuplicatesPreview(Request $request, string $type)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return response()->json(['error' => __('messages.not_authorized')], 422);
        }

        $groups = $this->userVenueDuplicateGroups(auth()->user(), $type);
        if (! $this->fullGroupOf($groups, array_merge([$targetId], $sourceIds))) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $target = Role::where('id', $targetId)->where('type', $type)->firstOrFail();

        // Every event, not just the upcoming ones: this page is not scoped to a schedule, so
        // there is no "on this schedule" window to match.
        $sourceEventIds = DB::table('event_role')
            ->whereIn('role_id', $sourceIds)
            ->pluck('event_id')
            ->unique();

        $targetEventIds = DB::table('event_role')
            ->where('role_id', $target->id)
            ->pluck('event_id')
            ->unique();

        return response()->json([
            'source_count' => count($sourceIds),
            'total_events' => $sourceEventIds->count(),
            'overlap_events' => $sourceEventIds->intersect($targetEventIds)->count(),
            'target_name' => $target->getDisplayName(false),
            'target_is_deleted' => (bool) $target->is_deleted,
        ]);
    }

    private function mergeMyDuplicatesGroup(Request $request, string $type)
    {
        if (is_demo_mode()) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $user = auth()->user();
        $targetId = (int) UrlUtils::decodeId($request->input('target_id'));
        $sourceIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('source_ids', [])));

        if (! $targetId || empty($sourceIds) || in_array($targetId, $sourceIds, true)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $groups = $this->userVenueDuplicateGroups($user, $type);
        if (! $this->fullGroupOf($groups, array_merge([$targetId], $sourceIds))) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.not_authorized'));
        }

        $target = Role::where('id', $targetId)->where('type', $type)->firstOrFail();
        $sources = Role::whereIn('id', $sourceIds)->where('type', $type)->get();

        // Partition rather than reject the batch, matching the curator flow: one venue someone
        // claimed between render and submit should not cost the user the other four merges.
        // allowDeleted* on both sides because soft-deleted duplicates are the point of the page,
        // and isEditableBy() goes through User::roles(), which filters them out.
        [$validated, $skipped] = $sources->partition(
            // Still billing counts as skipped, like a claimed venue - see mergeInto().
            fn (Role $source) => $this->canMergeRoles($source, $target, $user, true, true) && ! $source->hasLiveBilling()
        );

        if ($validated->isEmpty()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $eventCount = 0;
        DB::transaction(function () use ($validated, $target, &$eventCount) {
            foreach ($validated as $source) {
                $eventCount += $this->performMerge($source, $target);
            }

            if ($target->is_deleted) {
                $target->is_deleted = false;
                $target->save();
            }
        });

        if ($skipped->isNotEmpty()) {
            $message = str_replace(
                [':done', ':total', ':skipped', ':target'],
                [$validated->count(), $sources->count(), $skipped->count(), $target->getDisplayName(false)],
                __($type === 'venue' ? 'messages.merge_venues_partial_result' : 'messages.merge_participants_partial_result')
            );
        } else {
            $message = str_replace(
                [':count', ':target'],
                [$eventCount, $target->getDisplayName(false)],
                __('messages.merged_into_count')
            );
        }

        $next = count($this->userVenueDuplicateGroups($user, $type)) > 0
            ? route(self::myMergeRoute($type))
            : route('following');

        return redirect($next)->with('message', $message);
    }

    private function dismissMyMergeSuggestion(Request $request, string $type)
    {
        if (is_demo_mode()) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.demo_mode_restriction'));
        }

        $venueIds = array_filter(array_map(fn ($id) => (int) UrlUtils::decodeId($id), (array) $request->input('venue_ids', [])));
        if (count($venueIds) < 2) {
            return redirect()->back();
        }

        $groups = $this->userVenueDuplicateGroups(auth()->user(), $type);
        $group = $this->fullGroupOf($groups, $venueIds);
        if (! $group) {
            return redirect()->route(self::myMergeRoute($type))
                ->with('error', __('messages.not_authorized'));
        }

        // The whole group's hash (mergeableGroups()), not the posted ids': the page shows only
        // what can be merged, and "Not duplicates" is about every schedule of that name.
        DismissedVenueMergeSuggestion::firstOrCreate([
            'user_id' => auth()->user()->id,
            'role_id' => null,
            'venue_ids_hash' => $group[0]->dismiss_hash,
        ]);

        return redirect()->route(self::myMergeRoute($type));
    }

    /**
     * The schedule a claim or takedown request is about, or null if this is not one of those rows.
     *
     * claimable() rather than a bare ownerless(), so neither door can ever be pointed at a real
     * customer's schedule whose owner pivot has drifted.
     */
    private function claimTarget(string $subdomain): ?Role
    {
        return Role::subdomain($subdomain)->claimable()->first();
    }

    /**
     * Mask a contact so it can be named to a signed-in claimant without publishing it.
     *
     * The address was typed by one third party about another and this is reached from a public
     * page, so the full value never appears. Enough survives for the person who actually holds the
     * mailbox to recognise it, which is all the hint has to do.
     */
    private function maskContact(string $value): string
    {
        if (str_contains($value, '@')) {
            [$local, $domain] = explode('@', $value, 2);
            $head = mb_substr($domain, 0, 1);

            return mb_substr($local, 0, 1).str_repeat('*', 3).'@'.$head.str_repeat('*', 3)
                .(str_contains($domain, '.') ? mb_substr($domain, mb_strrpos($domain, '.')) : '');
        }

        // The tail is capped at a third of the value, so a short one cannot come back unmasked:
        // without this, anything three characters or fewer was returned verbatim.
        $keep = min(3, (int) floor(mb_strlen($value) / 3));

        return str_repeat('*', max(0, mb_strlen($value) - $keep)).($keep > 0 ? mb_substr($value, -$keep) : '');
    }

    /**
     * "Claim this page".
     *
     * The proof is owning the account the schedule's contact address belongs to, which is the same
     * standard VerifyEmailController has always used and the same one registration now applies -
     * so a claim that arrives this way is settled by User::claimSchedule() and there is no
     * separate code to issue. A visitor whose account carries a different address is told, in
     * masked form, which one this page answers to; that hint is behind the sign-in wall because
     * the page it sits on is public.
     */
    public function claimStart(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);

        $user = $request->user();

        if (! $role) {
            // The commonest way to arrive here is success: registering with the matching address
            // already handed the schedule over, so by the time home() forwards the pending marker
            // there is nothing left to claim. Say so, rather than dropping them on the marketing
            // home page wondering whether it worked.
            $redirect = redirect(app_url());

            return $user && $user->isMember($subdomain)
                ? $redirect->with('message', __('messages.claim_done'))
                : $redirect;
        }

        if (! $user) {
            return redirect_with_pending_action(
                app_url(route('sign_up', [], false)),
                ['pending_claim' => $role->subdomain]
            );
        }

        // Nothing on the row to prove control of, so there is no claim to offer and no address to
        // name. The strip already hides the button in this case, but the URL is public and
        // guessable, and role/claim.blade.php's whole content is the masked address - rendering it
        // with an empty one produces "... is registered to . Sign in with that address".
        if (! $role->email && ! $role->phone) {
            return redirect($role->getClaimUrl() ?: app_url());
        }

        // This GET only ever RENDERS. Taking ownership moves user_id, mints an owner pivot, stamps
        // a verified contact, sets default_role_id and rewrites approved_subdomains, and none of
        // that may happen because something fetched a URL: a link prefetcher, a mail scanner or an
        // <img src> on any third-party page would otherwise have done it. It also means the act can
        // read the page before deciding. claimConfirm() below is the POST that acts.
        return response()->view('role.claim', [
            'role' => $role,
            'fonts' => array_values(array_filter([$role->font_family])),
            'holdsContact' => $this->userHoldsContactFor($user, $role),
            'maskedContact' => $this->maskContact((string) ($role->email ?: $role->phone)),
        ]);
    }

    /** Take ownership. The POST half of claimStart(). */
    public function claimConfirm(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);
        $user = $request->user();

        if (! $role || ! $user || ! $this->userHoldsContactFor($user, $role)) {
            return redirect(app_url())->with('error', __('messages.invalid_request'));
        }

        $channel = $role->email && strcasecmp((string) $role->email, (string) $user->email) === 0 ? 'email' : 'phone';

        if (! $user->claimSchedule($role, $channel)) {
            return redirect(app_url())->with('error', __('messages.invalid_request'));
        }

        return redirect(app_url(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'], false)))
            ->with('message', __('messages.claim_done'));
    }

    /** Whether this account already proves control of the contact on the row. */
    private function userHoldsContactFor(User $user, Role $role): bool
    {
        if ($role->email && $user->hasVerifiedEmail() && strcasecmp((string) $role->email, (string) $user->email) === 0) {
            return true;
        }

        return $role->phone && $user->hasVerifiedPhone()
            && PhoneUtils::normalize((string) $role->phone) === PhoneUtils::normalize((string) $user->phone);
    }

    /** "This is not me". */
    public function claimNotMe(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);

        if (! $role) {
            return redirect(app_url());
        }

        return response()->view('role.claim-not-me', [
            'role' => $role,
            'fonts' => array_values(array_filter([$role->font_family])),
        ]);
    }

    /**
     * Act on "this is not me".
     *
     * Signed in, always: this takes a public page down, so it cannot be a button a passer-by can
     * point at a competitor, and whoever asks has to be nameable in the audit log afterwards.
     *
     * Proving control of the contact on the row removes the page outright, by the same standard
     * that would have handed it over. Everything else is recorded and sent to the schedule that
     * created the row - they typed the name, they know whether it is right, and they can already
     * edit and remove the row - with an audit entry so an admin can see a pattern forming.
     */
    public function claimNotMeSubmit(Request $request, $subdomain)
    {
        $role = $this->claimTarget($subdomain);

        if (! $role) {
            return redirect(app_url());
        }

        $user = $request->user();

        if (! $user) {
            return redirect_with_pending_action(
                app_url(route('sign_up', [], false)),
                ['pending_claim' => $role->subdomain]
            );
        }

        if ($this->userHoldsContactFor($user, $role)) {
            // Through the service, not a bare is_deleted write. Role.php keeps subdomain,
            // is_deleted and subdomain_before_delete out of $fillable precisely so this is the only
            // thing that moves them as a set, and only it releases the name. Setting the flag by
            // hand left the tombstone holding the act's own subdomain forever, so the person who
            // had just asked us to take their page down could never register that name.
            app(ScheduleDeletionService::class)->markDeleted($role, $user->id, AuditService::SCHEDULE_TAKEDOWN);

            return redirect(app_url())->with('message', __('messages.claim_not_me_removed'));
        }

        // Recorded, and that is all - deliberately. There is no notification behind this yet, so
        // the copy says "recorded" and not "passed on"; an admin reads it in the audit log.
        // Role::class, matching what ScheduleDeletionService writes for the granted half. The
        // two outcomes of one action should be filterable together.
        AuditService::log(AuditService::SCHEDULE_TAKEDOWN_REQUESTED, $user->id, Role::class, $role->id);

        return redirect(app_url())->with('message', __('messages.claim_not_me_reported'));
    }

    /**
     * The page for a schedule the app invented while somebody entered an event.
     *
     * EventRepo::saveEvent() mints one of these for every performer or venue named by hand, and
     * until now they served a redirect - so the invitation we mail the act had nothing to point at
     * and nobody could find out a page existed in their name. This is that page: what we know,
     * where it came from, and the two things the person it describes might want to do about it.
     *
     * Its own view rather than role/show-guest, which opens :ad-slot :banner-bar :cart all true
     * and pulls the subscribe panel, the follow modal and the Vue calendar - every one of them the
     * owner's, and there is no owner. (Making show-guest's slot conditional would also break
     * PromotionSlotRenderTest, which greps the view tree for the literal ad-slot="true".)
     *
     * Root only. The events listed here belong to the schedules that published them and their
     * canonical pages are those schedules'; an event page under this subdomain would drag in
     * tickets, the cart and the fan-content surfaces that have no owner to moderate them.
     */
    private function viewGuestUnclaimed(Request $request, Role $role, $slug = '', $id = null, $date = null)
    {
        if ($slug !== '' || $id !== null || $date !== null
            || $request->has('id') || $request->has('date')
            || $request->embed || $request->graphic) {
            return redirect(app_url());
        }

        // The events a guest could see here: accepted on this schedule, and neither a draft, nor
        // unlisted, nor cancelled, nor - older rows can carry a password while listed - locked.
        $guestVisible = fn ($query) => $query
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id)->where('event_role.is_accepted', true))
            ->where('is_draft', false)
            ->where('is_private', false)
            ->where('is_cancelled', false)
            ->notPasswordProtected();

        // No narrowed select: Role::saving recomputes description_html and its siblings from
        // in-memory attributes, and Event needs creator_role_id present or getStartDateTime()
        // short-circuits on the null key and silently falls back to the app timezone.
        $events = Event::with(['roles', 'creatorRole', 'venue'])
            ->tap($guestVisible)
            ->upcomingOrOngoing()
            ->orderBy('starts_at')
            ->limit(20)
            ->get();

        // Who to name in "this page was created by". The row itself records no creator, so the
        // earliest event on it is the best evidence: whoever listed this act first is who brought
        // the page into being. Falls back to nothing rather than to a guess.
        //
        // Only an event a guest could see, the list's own filter: the earliest of ANY event named
        // the schedule behind a draft or a password event, which the visitor could not see. And
        // only a creator whose own pages a guest could see: naming a deleted or unpublished
        // schedule told the visitor it was there.
        $publicCreator = fn (?Event $event) => ($creator = $event?->creatorRole) && $creator->isVisibleToGuest(null)
            ? $creator
            : null;

        $createdBy = $events->map($publicCreator)->filter()->first()
            ?: Event::where('creator_role_id', '!=', null)
                ->tap($guestVisible)
                ->with('creatorRole')
                ->orderBy('created_at')
                ->limit(20)
                ->get()
                ->map($publicCreator)
                ->filter()
                ->first();

        // Recorded like both sibling paths in viewGuest(). Without it this feature emits no signal
        // at all - the page is noindex, every inbound link is rel=nofollow, and the only other
        // trace is a schedule.claim audit row, which fires ONLY on success. That leaves "nobody
        // sees these pages" and "people see them and do not claim" indistinguishable, which are
        // opposite problems. The eventual owner inherits the history.
        app(AnalyticsService::class)->recordView($role, null, $request);

        $fonts = array_values(array_filter([$role->font_family]));

        return response()->view('role.show-guest-unclaimed', [
            'role' => $role,
            'events' => $events,
            'createdBy' => $createdBy,
            'fonts' => $fonts,
            'user' => auth()->user(),
        ]);
    }

    public function viewGuest(Request $request, $subdomain, $slug = '', $id = null, $date = null)
    {
        $user = auth()->user();
        $curatorRoles = $user ? $user->curators() : collect();

        // An event opened inside an embedded calendar (EmbedEventView: ?embed=true&view=event).
        // It is drawn for a signed-out visitor whoever is signed in: a cross-site frame has no
        // session anyway, and a page that may now be framed by any site must not carry anybody's
        // member tools or ticket links, or it is a clickjacking surface. So from here the event is
        // looked up as nobody would, which also keeps a draft and a booking out of the frame.
        // $viewer stays the real visitor, for the one thing that asks who it is: whether the
        // visit is counted.
        $viewer = $user;
        $embedEventView = EmbedEventView::requested($request) && ($slug || $id || $request->id);
        if ($embedEventView) {
            $user = null;
            $curatorRoles = collect();
        }

        $role = Role::subdomain($subdomain)->with('groups')->first();

        // is_deleted too, not just isClaimed(). An admin releasing a squatted subdomain renames
        // this row, but the API delete, unfollow and merge paths have all been soft-deleting
        // WITHOUT renaming - so those schedules kept serving this page indefinitely while their
        // owner had already lost access to them (User::roles() filters is_deleted). The web app
        // manifest has always filtered here; this makes the page agree with it.
        //
        // A 404, not the redirect to the app it used to be: that sent a mistyped subdomain - and a
        // crawler following a dead link - to the login page with a 302, which search engines file
        // as a soft 404 on the app host. There is no schedule here to render a tenant 404 for, so
        // this is the platform's, and in an embed an empty one.
        if (! $role || $role->is_deleted) {
            return $this->platformNotFound();
        }

        // Not published: nobody has verified a contact on it, and it is not a placeholder either.
        // Its own people are sent into the app, where finishing that is one step away. Anybody else
        // gets exactly what an address matching no schedule gets. Not the schedule's own 404,
        // which printed its name for anybody who guessed the address, and not the redirect before
        // that, which answered a crawler with a 302 to the login page: a soft 404, filed against
        // the app host. Not recorded as a missing address - the address is fine, the schedule just
        // is not public yet.
        //
        // Ahead of the language block, which answers ?lang= with a redirect: after it, adding
        // ?lang=zz told an unpublished schedule (a 302) from a missing one (a 404).
        if (! $role->isClaimed() && ! $role->isClaimable()) {
            if ($user && ($user->isMember($role->subdomain) || $user->isAdmin())) {
                return redirect(app_url());
            }

            return $this->platformNotFound();
        }

        // Query params can arrive as arrays (?lang[]=en); is_valid_language_code() is typed
        // ?string, so only honor a string value (matches the sibling submission methods).
        $lang = is_string($request->lang) ? $request->lang : null;

        if ($lang) {
            // Validate the language code before setting it
            if (is_valid_language_code($lang)) {
                app()->setLocale($lang);

                if ($lang == $role->translation_language_code && $lang != $role->language_code) {
                    session()->put('translate', true);
                } else {
                    session()->forget('translate');

                    // Drop only ?lang=. url() would strip the whole query string, so switching
                    // back to the authored language would silently lose ?layout=, ?month=,
                    // ?category= and the rest of the visitor's context.
                    return redirect(request()->fullUrlWithoutQuery('lang'));
                }
            } else {
                // If invalid language code, redirect to the same URL without the lang parameter
                return redirect(request()->fullUrlWithoutQuery('lang'));
            }
        } elseif (session()->has('translate')) {
            app()->setLocale($role->translation_language_code);
        } else {
            // Validate the language code from database before setting it
            if (is_valid_language_code($role->language_code)) {
                app()->setLocale($role->language_code);
            }
        }

        // Split AFTER the language block so a claim page still honours ?lang= and the schedule's
        // own language, and before anything reads $slug/$id/$date.
        //
        // hasRealOwner(), not isClaimed(). The two disagree on a whole population: a schedule
        // somebody really runs but never verified a contact on is NOT claimed, and printing "is
        // this you?" on it would be offering a stranger a page its owner is sitting in. That
        // population was answered above, before the language block. Past this, the schedule is
        // claimed.
        if ($role->isClaimable()) {
            return $this->viewGuestUnclaimed($request, $role, $slug, $id, $date);
        }

        // ?via=CODE: the promoter whose link brought this visitor (the schedule's Promoters tab).
        PromoterLinks::capture($request, $role);

        // The embeddable signup form (issue #125). Answered here, before any event, calendar or
        // analytics work: it renders nothing but the subscribe panel, and like every embed it is
        // not a page view. Root only, so ?form= on an event URL keeps meaning nothing.
        if ($request->embed && $request->get('form') === 'subscribe' && ! $slug && ! $id && ! $date) {
            if (is_demo_mode() || is_demo_role($role)) {
                return $this->platformNotFound();
            }

            return RoleSubscriberController::renderEmbed($role);
        }

        $otherRole = null;
        $event = null;
        $selectedGroup = null;
        // The occurrence the URL asked for, once it is known to be one. See the event branch.
        $requestedOccurrence = null;
        // Support both path params and query params (backwards compatibility).
        // ?date[]=x hands strtotime() an array, which is a TypeError, so only take a string.
        $requestDate = is_string($request->date) ? $request->date : null;
        // Kept before the merge below: only the PATH form is a crawlable, self-canonical URL, so
        // only it is redirected away from a date that is not an occurrence. See the guard further
        // down, which also needs it to know a path date was nulled here.
        $routeDate = $date;
        $date = $date ?: ($requestDate ? date('Y-m-d', strtotime($requestDate)) : null);
        // A real calendar date, not merely the shape of one. The route only constrains {date} to
        // \d{4}-\d{2}-\d{2}, which 2026-13-45 satisfies, and Carbon::parse() below (and in
        // EventRepo::getEvent()) throws on it - a 500 - while 2026-02-30 silently rolls over to
        // March 2nd.
        if ($date && ! Event::isOccurrenceDate($date)) {
            $date = null;
        }
        $eventIdParam = $id ? UrlUtils::decodeId($id) : ($request->id ? UrlUtils::decodeId($request->id) : null);

        if ($date && $date != '1970-01-01') {
            $dateObj = Carbon::parse($date);
            $month = $dateObj->month;
            $year = $dateObj->year;
        } else {
            $month = DateUtils::normalizeMonth($request->month);
            $year = DateUtils::normalizeYear($request->year);
        }

        if ($slug) {
            // Check if slug is a social link's short URL. An event id in the URL means the
            // slug names an event, even one named after a platform, so don't redirect off-site.
            //
            // Scoped to the links this schedule actually HAS, not the global platform list: the
            // old in_array(getUniquePlatforms()) fired even with no such link, so a schedule with
            // an event slugged "discord" and no Discord link bounced /discord to its home page.
            if (! $eventIdParam && ($social = $this->resolveSocialLink($role, $slug))) {
                return $this->handleSocialRedirect($role, $social, $request);
            }

            // An event id identifies an event, so resolve it before treating the slug as a group
            // slug. Otherwise an event sharing its sub-schedule's slug is shadowed by the group.
            if ($eventIdParam) {
                $event = $this->eventRepo->getEvent($subdomain, $slug, $date, $eventIdParam, $role);

                // Fallback: allow schedule members to view pending (not yet accepted) or draft events
                if (! $event && $user && $user->isMember($subdomain)) {
                    $event = Event::with(['roles', 'parts.approvedVideos.user', 'parts.approvedComments.user', 'parts.approvedPhotos.user', 'tickets', 'addons', 'user', 'approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')])
                        ->where('id', $eventIdParam)
                        ->where(function ($q) use ($role) {
                            $q->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->whereNull('is_accepted'))
                                ->orWhere(function ($q) use ($role) {
                                    $q->where('is_draft', true)
                                        ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id));
                                });
                        })
                        ->first();
                }
            }

            // No event resolved, so check if slug is a group slug
            if (! $event) {
                $group = $role->groups ? $role->groups->where('slug', $slug)->first() : null;

                if ($group) {
                    $selectedGroup = $group;
                    $slug = ''; // Clear slug since it's a group, not an event
                } elseif (! $eventIdParam) {
                    // Try to find event by slug
                    $event = $this->eventRepo->getEvent($subdomain, $slug, $date, $eventIdParam, $role);
                }
            }

            // The lookups above ask for the schedule's link in one query and load the event's
            // schedules in the next. A link removed in between (the hourly demo reset deletes and
            // rebuilds them) leaves an event with no row for this schedule, and the page reads
            // that row's pivot: it answers as an event that is not there.
            if ($event && ! $event->roles->contains('id', $role->id)) {
                $event = null;
            }

            if ($event) {
                // Block direct URL access to draft events and appointment bookings for non-members:
                // they answer as an event that is not there. See Event::isMembersOnly().
                if ($event->isMembersOnly() && (! $user || (! $user->isMember($subdomain) && ! $user->isAdmin()))) {
                    $event = null;
                }
            }

            // Unlisted (is_private) events are reachable by direct link - "not listed, anyone with the
            // link can view". They are excluded from every listing, feed and search, but the direct URL
            // renders for anyone holding it. Password-protected private events still fall through to the
            // password gate below; Draft/Internal (is_draft) remain members-only via their own guard.

            if ($event) {
                // A date in the URL has to be a real occurrence of this event. The route only
                // constrains the SHAPE of {date} ('\d{4}-\d{2}-\d{2}'), so without this every
                // well-formed date rendered a distinct, self-canonical, index,follow page with
                // identical content and a synthesized startDate - 1999-01-03 and 2099-12-25 both
                // returned 200. That is an unbounded duplicate-content space, and Google had
                // crawled its way to ~164k "Crawled - currently not indexed" URLs against a
                // sitemap advertising ~5k. matchesDate() covers the non-recurring case too (it
                // range-checks multi-day events and isSameDay()s the rest), so it is applied to
                // every event rather than gated on days_of_week.
                //
                // '1970-01-01' from a ?date= is not a user-supplied date: date('Y-m-d',
                // strtotime($bad)) yields it for an unparseable value, so drop it the way the
                // month/year branch above already does. A PATH 1970-01-01 is nulled here too, and
                // then redirects below like any other date that is not an occurrence.
                if ($date === '1970-01-01') {
                    $date = null;
                }

                $isOccurrence = $date && $event->matchesDate($date, $event->scheduleTimezone());

                // $date is null here for a path date isOccurrenceDate() rejected above, so an
                // impossible date (2026-13-45) redirects exactly like a well-formed non-occurrence.
                if ($routeDate && ! $isOccurrence) {
                    // Redirect rather than 404. Stored dates build user-facing URLs all over
                    // the app - Sale::getEventUrl() on the buyer's tickets page and the
                    // owner's sales table, the Stripe cancel URL, waitlist mail, the
                    // ticket-confirmation push - and every one of them stops matching the
                    // moment an owner edits the recurrence. Excluding a single date IS the
                    // "cancel this occurrence" feature, which is precisely when a ticket
                    // holder is most likely to click their link, so 404ing here would break a
                    // paying customer's own confirmation.
                    //
                    // 302 rather than 301: the state is revocable (an owner can re-include an
                    // excluded date) and a cached 301 would strand that visitor on the undated
                    // page for good. Either way the duplicate 200 is gone, which is all the
                    // crawl problem needed - Googlebot only follows dates it finds linked.
                    //
                    // To the UNDATED URL, never getGuestUrl($subdomain). Handed no date, that one
                    // re-adds the series' first date, and when the first date is not an occurrence
                    // either (excluded, or a starts_at weekday outside days_of_week) the target was
                    // this very request: 25 of the 159 dated recurring URLs in the sitemap 302'd
                    // to themselves forever. The undated URL has no date to reject, so this is
                    // always the last hop.
                    //
                    // Same host as the request, not getCanonicalUrl(), which can name another one
                    // (the custom domain, or whichever schedule accepted the event) - a subdomain
                    // visitor must not be thrown onto it mid-checkout. The canonical tag does the
                    // consolidating: it names this same undated series URL, on the home host.
                    //
                    // reflash(): this can be the second hop of a redirect that already carries a
                    // flash - a stored link followed after its date was excluded, say - and without
                    // it the flash would expire here, one request before the page that shows it.
                    // The fan-content confirmations used to come this way, landing on the
                    // first-date URL; Event::fanContentReturnUrl() now names a real occurrence or
                    // none.
                    session()->reflash();

                    $target = $event->getUndatedGuestUrl($subdomain);

                    if ($query = $request->getQueryString()) {
                        $target .= (str_contains($target, '?') ? '&' : '?').$query;
                    }

                    return redirect($target, 302);
                }

                if (! $isOccurrence) {
                    // A ?date= that is not an occurrence is dropped rather than redirected: a
                    // malformed query param must not break an otherwise valid event page (pinned
                    // by RoleGuestSurfaceCharacterizationTest, where strtotime() rolls
                    // '2026-02-30' over to a real but non-occurring date), and leaving it set
                    // would hand og:url and the password prompt below a dated URL that redirects
                    // away. (The canonical never carries a date.)
                    $date = null;
                }

                // Taken before the backfills below put a date the visitor did NOT ask for in its
                // place: the password prompt posts this back, so only a requested occurrence
                // returns them to a dated URL. The event page's og:url reads it for the same
                // reason - see AppGuestLayout::$occurrenceDate.
                $requestedOccurrence = $date;

                // Direct registration: the event's address with a trailing slash goes straight to
                // its registration link. Only to a link a browser should open, and only for a
                // visitor the password gate below would let through - this runs before that gate,
                // and used to hand a password event's link to anybody who added the slash.
                // Otherwise the request falls through to the page, which asks for the password.
                $registrationHref = $request->attributes->get('has_trailing_slash') ? $event->registrationHref() : null;

                if ($registrationHref && (! $event->isPasswordProtected() || $this->bypassesEventPassword($user, $subdomain, $event))) {
                    if (! auth()->user()?->isAdmin()) {
                        app(AnalyticsService::class)->recordView($role, $event, $request);
                    }

                    return redirect()->away($registrationHref);
                }

                if (! $date && $event->days_of_week) {
                    // The next REAL occurrence, not merely the next matching weekday.
                    //
                    // This used to scan days_of_week alone, and EventRepo::saveEvent() writes
                    // '1111111' for daily, monthly_date, monthly_weekday and yearly "for query
                    // compatibility" (:1066) - so for a monthly or yearly event it answered TODAY,
                    // a day the event does not occur on. Nothing then re-checked it: the
                    // matchesDate() guard above runs on the URL-SUPPLIED date and this backfill
                    // runs after it.
                    //
                    // That date is not cosmetic. It is what event/tickets.blade.php:1180 and
                    // event/rsvp.blade.php:341 post as event_date, and guest checkout does not
                    // validate it - so a monthly event booked sales against a non-occurrence, and
                    // the buyer's ticket URL, the door scanner's QR and the calendar entry all
                    // inherited it.
                    //
                    // Null when there is no occurrence within a year (a recurrence that has already
                    // ended), which is the honest answer and what the rest of this method already
                    // handles. The old loop had no bound at all and spun forever on '0000000'.
                    $date = $event->nextOccurrenceFrom();
                }
            } elseif (! $selectedGroup) {
                // Last rung: a link whose domain we do not recognise answers to its brand name.
                // Deliberately BELOW the sub-schedule and event lookups above - a slug nobody
                // asked for must never cost the schedule a page of its own - and still behind the
                // $eventIdParam guard, because an id in the URL means the slug names an event.
                if (! $eventIdParam && ($social = $this->resolveSocialLink($role, $slug, true))) {
                    return $this->handleSocialRedirect($role, $social, $request);
                }

                // Bottom of the ladder: not a short link, not a sub-schedule, not an event. This
                // used to 302 to the schedule home, which made a dead event address look alive -
                // the visitor got a working calendar, and recordView() below booked the hit
                // against the schedule and against NO event, so the event the address was
                // supposed to name sat at zero views forever. That is indistinguishable from
                // "analytics is broken", and is how it was reported.
                //
                // Safe to 404 here precisely because of the rungs above: owned and platform short
                // links returned at the top of this method, a sub-schedule slug set
                // $selectedGroup (which this arm's elseif excludes), and suggested short links
                // returned immediately above. SocialShortLinkTest pins all of them.
                return $this->guestNotFound($role, $slug);
            }
        }

        // Also check for schedule parameter in query string
        if (! $selectedGroup && $request->has('schedule')) {
            $scheduleSlug = $request->input('schedule');
            if ($role->groups) {
                $group = $role->groups->where('slug', $scheduleSlug)->first();
                if ($group) {
                    $selectedGroup = $group;
                }
            }
        }

        if ($event) {
            if ($role->isCurator()) {
                // When viewing from curator, prioritize first claimed talent, fallback to claimed venue
                $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
                $claimedTalent = $talentRoles->first(fn ($r) => $r->isClaimed());
                if ($claimedTalent) {
                    $otherRole = $claimedTalent;
                } elseif ($event->venue && $event->venue->isClaimed()) {
                    $otherRole = $event->venue;
                } else {
                    $otherRole = $role;
                }
            } elseif ($event->venue) {
                if ($event->venue->subdomain == $subdomain) {
                    // When viewing from venue, find a talent role (exclude venue from roles)
                    $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
                    if ($talentRoles->count() > 0) {
                        // Prioritize the role matching the URL slug, otherwise use first talent
                        $otherRole = $talentRoles->firstWhere('subdomain', $slug) ?? $talentRoles->first();
                    } else {
                        $otherRole = $role;
                    }
                } else {
                    $otherRole = $event->venue;
                }
            } else {
                $otherRole = $role;
            }

            if ($event->starts_at && ! $date) {
                // The schedule-local calendar date, not the UTC one: getStartDateTime() applies
                // $date after converting to the schedule timezone, so the UTC date of an evening
                // event west of UTC would render the whole page a day late.
                $startAtDate = Carbon::parse($event->saleEventDateFromStartsAt());
                $month = $startAtDate->month;
                $year = $startAtDate->year;
                if (! $event->days_of_week) {
                    $date = $startAtDate->format('Y-m-d');
                }
            }
        }

        if (! $month) {
            $month = now()->month;
        }

        if (! $year) {
            $year = now()->year;
        }

        // The schedule's, not the viewer's: buildEventsMap() places every event by its own
        // schedule's calendar date, so a window built around the viewer's day can clip an edge
        // event out of the query before it is ever bucketed.
        $timezone = $role->timezone ?: config('app.timezone');

        // Calculate calendar grid start (including overflow days from previous month)
        $firstDayOfWeek = $role->first_day_of_week ?? 0;
        $startOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
        $startOfGrid = $startOfMonth->copy()->startOfWeek($firstDayOfWeek);
        $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');

        // Calendar grid end (including overflow days from the next month), used to upper-bound the
        // event query so it only loads the visible window rather than every future event. The
        // 2-day buffer absorbs timezone skew: matchesDate() places events by the EVENT's own
        // timezone, so an event on the last grid day in a zone behind the schedule's could sit
        // just past a tight bound. Extra loaded rows never render (buildEventsMap does exact
        // per-day placement), so the query stays a safe superset of the visible window.
        $lastDayOfWeek = ($firstDayOfWeek + 6) % 7;
        $endOfGridUtc = $startOfMonth->copy()->endOfMonth()->endOfWeek($lastDayOfWeek)->addDays(2)->setTimezone('UTC');

        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        $unlockedEventIds = ! $isMemberOrAdmin ? $this->getUnlockedEventIds() : [];

        // The schedule page's next public events (EventRepo::upcomingForGuest()): its <noscript>
        // list, and on its own page the title and description (AppGuestLayout::$upcoming).
        $upcoming = null;

        // The event page's other upcoming events, down its left column (event/partials/more-events).
        $moreEvents = collect();

        // Whether the schedule page loads the poll celebration script. Null leaves the calendar
        // partial to its own check of $events, which ?graphic=1 still uses.
        $hasActivePolls = null;

        if ($event && ! request()->graphic) {
            // An event page has no calendar on it any more (its other events are drawn by the
            // server, $moreEvents below), so there is nothing to ask about this month. It used
            // to run an EXISTS here on every view, for a second calendar app that is gone.
            $events = collect();
        } elseif (request()->graphic) {
            // ?graphic=1 renders the month itself (role/partials/calendar-graphic), so it keeps the
            // full month's events with everything a card shows.
            //
            // Never a password-protected event, for anyone, members included: this page is made to
            // be shared as an image, and its builder serializes the name, flyer, venue,
            // registration link and coupon unblanked. The downloadable graphic has always left
            // those events out (GraphicController), and so do the past events fetched below for
            // this same view.
            if ($role->isCurator()) {
                $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->inMonth($startOfGridUtc, $endOfGridUtc)
                    ->whereIn('id', function ($query) use ($role) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    })
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected()
                    ->orderBy('starts_at')
                    ->get();
            } else {
                $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->inMonth($startOfGridUtc, $endOfGridUtc)
                    ->where(function ($query) use ($role) {
                        $query->whereHas('roles', function ($query) use ($role) {
                            $query->where('role_id', $role->id)
                                ->where('is_accepted', true);
                        });
                    })
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected();

                $events = $events->orderBy('starts_at')->get();
            }
        } else {
            // Every other schedule page (the home, a sub-schedule, the embed). The calendar fetches
            // its own months by Ajax, so the page itself needs only the next 50 public events, for
            // its <noscript> list - where $events used to be the month's grid PLUS every recurring
            // series the schedule ever created (inMonth() admits any days_of_week row), each with
            // its parts, videos, photos, commented users and polls. A 3,000-event schedule spent
            // 6.65 s on it.
            $upcoming = $this->eventRepo->upcomingForGuest($role, $selectedGroup, 50);
            $events = $upcoming->pluck('event');

            // The list's cards let a visitor vote in any active poll of the events it shows,
            // and it shows past nights, and unlisted events to the schedule's own people, none
            // of which the list above holds - so asking the list left the confetti
            // script out wherever the only poll was on one of those. Any active poll on an event
            // the schedule accepted loads it: the script is small, and a missing one is a vote
            // with no celebration.
            $hasActivePolls = $role->isPro() && EventPoll::where('is_active', true)
                ->whereIn('event_id', fn ($q) => $q->select('event_id')->from('event_role')
                    ->where('role_id', $role->id)->where('is_accepted', true))
                ->exists();
        }

        // Fetch past non-recurring events only for graphic mode (otherwise loaded via Ajax)
        $pastEvents = collect();
        $hasMorePastEvents = false;
        if (request()->graphic && ! $role->hide_past_events) {
            if ($role->isCurator()) {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereIn('id', function ($query) use ($role) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    })
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected()
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            } else {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                    ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false))
                    ->notPasswordProtected()
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            }
            $hasMorePastEvents = $pastEvents->count() > 50;
            if ($hasMorePastEvents) {
                $pastEvents = $pastEvents->take(50);
            }
        }

        // Filter draft and private events from calendar listings for non-members. Past events are
        // filtered UNCONDITIONALLY: gating this on the current month having events meant an eventless
        // month skipped the filter entirely, leaking Unlisted (is_private) past events into the public
        // ?graphic=1 view (their full data is serialized into pastEventsForVue).
        if (! $isMemberOrAdmin) {
            $keep = fn ($e) => ! $e->is_draft && (! $e->is_private || in_array($e->id, $unlockedEventIds));
            if ($events->first() instanceof Event) {
                $events = $events->filter($keep);
            }
            $pastEvents = $pastEvents->filter($keep);
        }

        // Dedicated bounded query for the homepage "upcoming events with videos" carousel. Kept
        // separate from the calendar's month-windowed $events so it can promote the next videos
        // across months without loading the entire event table (which OOMs large schedules). The
        // blade re-filters this set with getFirstVideoUrl(), so the coarse youtube_links filter
        // here just needs to be a superset.
        $carouselEvents = collect();
        if (! $event && ! $role->isTalent() && ! $role->hide_videos) {
            $carouselEvents = Event::with('roles')
                ->upcomingOrOngoing(Carbon::now('UTC'))
                ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                ->whereHas('roles', fn ($q) => $q->where('type', 'talent')
                    ->whereNotNull('youtube_links')
                    ->where('youtube_links', '!=', '[]'))
                ->when(! $isMemberOrAdmin, fn ($q) => $q->where('is_draft', false)->where('is_cancelled', false)->where('is_private', false))
                // Every card names the event and its venue, so a password-protected event stays
                // out for everyone, as it does from ?graphic=1 above.
                ->notPasswordProtected()
                ->orderBy('starts_at')
                ->limit(20)
                ->get();
        }

        // Track view for analytics (non-member visits only, skip embeds). An event opened inside an
        // embedded calendar IS counted, as a view of that event that came from the organizer's
        // website: it used to be a click from the frame to the event's page in a new tab, which
        // counted, and leaving it out would make their event views fall the day they switch to
        // showing events on their site. The calendar's own loads stay uncounted. Behind the
        // password gate nothing is shown, so nothing is counted.
        if ($embedEventView) {
            if ($event && ! $event->isPasswordProtected() && (! $viewer || (! $viewer->isMember($subdomain) && ! $viewer->isAdmin()))) {
                app(AnalyticsService::class)->recordView($role, $event, $request, 'embed');
            }
        } elseif (! request()->embed && (! $user || (! $user->isMember($subdomain) && ! $user->isAdmin()))) {
            app(AnalyticsService::class)->recordView($role, $event, $request);
        }

        $myPendingVideos = collect();
        $myPendingComments = collect();
        $myPendingPhotos = collect();
        $publicFeedbacks = collect();
        $feedbackCount = 0;
        $avgRating = 0;
        $photoLimitReached = false;
        $userSale = null;
        $userSales = collect();

        $embed = request()->embed;
        $view = 'role/show-guest';

        if ($embed && $event && (request()->get('tickets') === 'true' || request()->get('rsvp') === 'true')) {
            // Password check for embed mode. An empty 404: this runs inside an iframe on the
            // organizer's own site, where abort(404) rendered the platform's full 404 page.
            if ($event->isPasswordProtected() && ! $this->bypassesEventPassword($user, $subdomain, $event)) {
                return $this->platformNotFound();
            }

            // The TICKET embed widget follows the same gate as the event's own page, NOT
            // Event::isPro(). Keying it on the plan alone meant a grandfathered event, or one
            // selling a $0 row, sold on its own page while the organizer's embedded widget 404'd.
            // ?rsvp=true stays open on every plan: it has always worked that way and free
            // schedules may already rely on it.
            //
            // Deliberately NOT abort(404): show-guest-ticket-embed already renders a
            // "tickets not available" state with a link out to the event, and a 404 inside an
            // iframe on someone's own website is a worse answer than that. It is also what
            // PaymentGatewayDriver::handleCancel() returns an abandoned buyer to.
            // The view decides what to render: it asks hasProTicketingPlan() as well as
            // canSellTickets(), because the latter short-circuits true on any surviving $0 row and
            // would let a free schedule publish a working ticket iframe on its own website.

            $view = 'event/show-guest-ticket-embed';
            $event->loadMissing(['tickets']);
        } elseif ($embedEventView && $event) {
            // A password event's form posts to us and would come back to a frame with no session,
            // so the frame says the event has a password and links to its page, where it is asked.
            if ($event->isPasswordProtected()) {
                return $this->renderSignedOut(fn () => response()->view('event/embed-unavailable', [
                    'role' => $role,
                    'event' => $event,
                    'reason' => 'password',
                    'pageUrl' => EmbedEventView::pageUrl($event, $subdomain, $requestedOccurrence, null, $request),
                    'backUrl' => EmbedEventView::calendarUrl($role, $request),
                ]));
            }

            $view = 'event/show-guest';

            // The guest funnel's first stage, as the event's own page counts it: a click in the
            // frame used to open that page, so this keeps the funnel measuring the same thing.
            GuestFunnel::count('event_view', $request, $role, embeddedEvent: true);

            $event->loadMissing(['approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')]);
            $photoLimitReached = ! $role->canUploadPhoto();
        } elseif ($embed) {
            $view = 'role/show-guest-embed';
        } elseif ($event) {
            // Check if event requires a password and user hasn't provided it
            if ($event->isPasswordProtected() && ! $this->bypassesEventPassword($user, $subdomain, $event)) {
                $fonts = [];
                if ($event->venue) {
                    $fonts[] = $event->venue->font_family;
                }
                foreach ($event->roles as $each) {
                    if ($each->isClaimed() && $each->isTalent()) {
                        $fonts[] = $each->font_family;
                    }
                }
                $fonts = array_unique($fonts);

                $passwordGate = true;

                // The occurrence the visitor asked for - a path date or ?date= that survived the
                // guard above, so a real one - for the form to post back, and checkEventPassword()
                // to return them to. Not the computed next occurrence of an undated URL: that
                // visitor goes back to the undated URL.
                $returnDate = $requestedOccurrence;

                return response()->view('event/password-prompt', compact(
                    'role', 'event', 'date', 'fonts', 'passwordGate', 'returnDate'
                ));
            }

            $view = 'event/show-guest';

            // The first stage of the guest funnel, counted across schedules. Here, and not beside
            // the page-view analytics above: this is past the password prompt and the direct
            // registration redirect, so it counts somebody who was shown the event. It leaves out
            // a schedule's own team, embeds and demo schedules (GuestFunnel::counts()).
            GuestFunnel::count('event_view', $request, $role);

            // The schedule's other upcoming events, for the page's left column: up to twenty, as
            // the list there always held, from the schedule's list of what is next (a handful
            // of queries, not a cached answer). Never this event again on another date: a
            // weekly night's page does not need next week's as "more". Inside the sub-schedule
            // and the category the visitor is browsing: the page's links carry both.
            // is_scalar: ?category[]=x arrives as an array, and casting one is an error page.
            // A category is looked for further down the schedule's list than the plain
            // twenty are, or one whose events come later in line would have none.
            $moreCategory = is_scalar(request('category')) ? (string) request('category') : '';
            $moreEvents = $this->eventRepo->upcomingForGuest($role, $selectedGroup, $moreCategory !== '' ? 80 : 21)
                ->reject(fn (array $row) => $row['event']->id === $event->id)
                ->when($moreCategory !== '', fn ($rows) => $rows->filter(fn (array $row) => (string) $row['event']->category_id === $moreCategory))
                ->take(20)
                ->values();
            // Their tickets, in ONE query: a row says what it costs and whether any are left
            // (partials/guest-ticket-chips), and read lazily that was a query a row. With them,
            // what the plan check behind a paid ticket asks each creator schedule, which on a
            // curator's page is a different schedule a row.
            \Illuminate\Database\Eloquent\Collection::make($moreEvents->pluck('event')->all())
                ->loadMissing(['tickets', ...self::creatorPlanRelations()]);
            $event->loadMissing(['approvedVideos.user', 'approvedComments.user', 'approvedPhotos.user', 'polls' => fn ($q) => $q->withCount('votes')]);
            $photoLimitReached = ! $role->canUploadPhoto();

            if (auth()->check()) {
                $myPendingVideos = EventVideo::where('event_id', $event->id)
                    ->where('user_id', auth()->id())
                    ->where('is_approved', false)
                    ->get();
                $myPendingComments = EventComment::where('event_id', $event->id)
                    ->where('user_id', auth()->id())
                    ->where('is_approved', false)
                    ->with('user')
                    ->get();
                $myPendingPhotos = EventPhoto::where('event_id', $event->id)
                    ->where('user_id', auth()->id())
                    ->where('is_approved', false)
                    ->get();

                // Every one of them, newest first: somebody who bought two tickets and then one
                // more has two ticket pages, and the page used to know about one of them.
                $userSales = Sale::with('saleTickets.ticket')
                    ->where('event_id', $event->id)
                    ->where('status', 'paid')
                    ->where('is_deleted', false)
                    ->where(function ($q) {
                        $q->where('user_id', auth()->id());

                        // Not for the shared demo account. Every visitor signed into it has the
                        // same address and the ticket forms prefill it, so the address would hand
                        // one visitor's ticket (its name, email and QR code) to the next, on
                        // every event they bought for. The demo's own purchases carry its
                        // user_id, and DemoService's reset detaches the rest.
                        //
                        // Nor for an address the account has not proved. The link below carries
                        // the sale's secret, so an email match is an authorisation decision: the
                        // same bar as User::claimSalesByEmail(), and not one to leave to
                        // EnsureEmailIsVerified, whose redirect happens to keep unverified
                        // accounts off this page today.
                        if (! is_demo_mode() && auth()->user()->hasVerifiedEmail()) {
                            $q->orWhere('email', auth()->user()->email);
                        }
                    })
                    ->when($date, fn ($q, $d) => $q->where('event_date', $d))
                    // A series with no day left has no "this date": nothing is claimed about
                    // tickets for days gone by.
                    ->when($event->days_of_week && ! $date, fn ($q) => $q->whereRaw('1 = 0'))
                    ->orderByDesc('id')
                    ->limit(60)
                    ->get();

                // The ones the page links: a buyer's own sale, which shows its whole party, and
                // a guest's row only where the party's buyer is somebody else. A buyer who typed
                // their own address on every guest's row matched every row of the party, and a
                // cap of six rows then cut the buyer's own, the oldest, first.
                $userPartyIds = $userSales->filter(fn ($sale) => $sale->group_id && $sale->isPrimarySale())->pluck('group_id');
                $userSales = $userSales->filter(fn ($sale) => ! $sale->group_id || $sale->isPrimarySale() || ! $userPartyIds->contains($sale->group_id))->values();
                $userSale = $userSales->first();
            }

            if ($role->isPro() && $role->feedback_enabled && $role->feedback_public && $event->isFeedbackEnabled($role)) {
                $query = $event->feedbacks()
                    ->whereHas('sale', fn ($q) => $q->where('is_deleted', false)->where('status', 'paid'));
                if ($date) {
                    $query->where('event_date', $date);
                }
                $stats = (clone $query)->selectRaw('COUNT(*) as count, ROUND(AVG(rating), 1) as avg_rating')->first();
                $feedbackCount = (int) $stats->count;
                $avgRating = (float) ($stats->avg_rating ?? 0);
                $publicFeedbacks = $query->with('sale')->latest()->limit(20)->get();
            }
        }

        $fonts = [];
        if ($event) {
            if ($event->venue) {
                $fonts[] = $event->venue->font_family;
            }
            foreach ($event->roles as $each) {
                if ($each->isClaimed() && $each->isTalent()) {
                    $fonts[] = $each->font_family;
                }
            }
        } else {
            $fonts[] = $role->font_family;
        }

        $fonts = array_unique($fonts);

        // The schedule page's next public events, the same for every visitor: its <title> says
        // "Upcoming Events" while there are any, and its meta description names the first few.
        // See AppGuestLayout::$upcoming. Only the schedule page itself (home or sub-schedule) looks,
        // and outside ?graphic=1 the lookup above has already made it.
        if ($upcoming === null && $view === 'role/show-guest' && ! $event) {
            $upcoming = $this->eventRepo->upcomingForGuest($role, $selectedGroup, 50);
        }

        $embedEvent = $embedEventView && $event && $view === 'event/show-guest';

        // compact() before the closure: an arrow function captures the variables it names, and a
        // name inside compact() is a string, not a variable it can see.
        $viewData = compact(
            'subdomain',
            'events',
            'upcoming',
            'moreEvents',
            'carouselEvents',
            'hasActivePolls',
            'role',
            'otherRole',
            'month',
            'year',
            'startOfMonth',
            'user',
            'event',
            'embed',
            'date',
            'requestedOccurrence',
            'curatorRoles',
            'fonts',
            'selectedGroup',
            'pastEvents',
            'hasMorePastEvents',
            'myPendingVideos',
            'myPendingComments',
            'myPendingPhotos',
            'photoLimitReached',
            'userSale',
            'userSales',
            'publicFeedbacks',
            'feedbackCount',
            'avgRating',
            'embedEvent',
        );

        $render = fn () => response()->view($view, $viewData);

        return $embedEvent ? $this->renderSignedOut($render) : $render();
    }

    public function checkEventPassword(Request $request, $subdomain)
    {
        // A public form, and the one a script guessing passwords would post. The refusal is the
        // layout's toast (session('error')), which is what this page can show.
        if (HoneypotUtils::isTripped($request)) {
            return back()->withInput()->with('error', __('messages.invalid_request'));
        }

        $request->validate([
            'event_id' => 'required|string',
            'password' => 'required|string',
        ]);

        // The abort(404) below that a subdomain matching nothing reaches, for a deleted schedule or
        // an unpublished one to anybody outside it. Otherwise this unlocked their events.
        if (! Role::subdomain($subdomain)->first()?->isVisibleToGuest(auth()->user())) {
            abort(404);
        }

        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::whereHas('roles', fn ($q) => $q->where('subdomain', $subdomain))
            ->where('is_draft', false)
            // A booking has no password to enter, and redirecting back to it confirmed it was there.
            ->whereNull('appointment_type_id')
            ->find($eventId);

        if (! $event) {
            abort(404);
        }

        // Constructed server-side. Back to the occurrence the prompt was showing when the form
        // named one and it still IS an occurrence - the same test viewGuest() applies to a path
        // date, so that URL renders rather than redirects - and otherwise to the undated URL.
        //
        // Never getGuestUrl($subdomain) with no date: that carries the series' first date, which
        // need not be an occurrence, and on such a series the wrong-password error was flashed
        // onto a URL that redirected to itself.
        $date = $request->input('date');
        $redirectUrl = Event::isOccurrenceDate($date) && $event->matchesDate($date, $event->scheduleTimezone())
            ? $event->getGuestUrl($subdomain, $date)
            : $event->getUndatedGuestUrl($subdomain);

        if ($event->event_password && hash_equals($event->event_password, $request->password)) {
            session()->put('event_password_'.$event->id, true);

            return redirect($redirectUrl);
        }

        return redirect($redirectUrl)->with('password_error', true);
    }

    /**
     * Whether $user gets past a password event's prompt on this schedule: its members and admins
     * do, and so does a session that already entered the password (checkEventPassword()). One
     * definition for the page, the ticket embed and the direct-registration redirect.
     */
    private function bypassesEventPassword(?User $user, string $subdomain, Event $event): bool
    {
        return ($user && ($user->isAdmin() || $user->isMember($subdomain)))
            || session()->has('event_password_'.$event->id);
    }

    public function listPastEvents(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->with('groups')->first();

        if (! $role || $role->is_deleted || ! $role->isClaimed()) {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        if ($role->hide_past_events) {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        $displayLang = $this->resolveGuestDisplayLanguage($request, $role);

        // A query string can carry an array (?before[]=x), which Carbon::parse() refuses with a
        // TypeError that the catch below, written for \Exception, does not see.
        $before = $request->input('before');
        if (! is_string($before) || $before === '') {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        try {
            $beforeDate = Carbon::parse($before)->setTimezone('UTC');
        } catch (\Exception $e) {
            return response()->json(['events' => [], 'has_more' => false]);
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        $unlockedEventIds = ! $isMemberOrAdmin ? $this->getUnlockedEventIds() : [];

        if ($role->isCurator()) {
            $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->fullyPast($beforeDate)
                ->whereNull('days_of_week')
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderByDesc('starts_at')
                ->limit(51)
                ->get();
        } else {
            $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->fullyPast($beforeDate)
                ->whereNull('days_of_week')
                ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderByDesc('starts_at')
                ->limit(51)
                ->get();
        }

        $hasMore = $pastEvents->count() > 50;
        if ($hasMore) {
            $pastEvents = $pastEvents->take(50);
        }

        $pastEvents->loadMissing('creatorRole');

        $eventsData = $pastEvents->map(function ($event) use ($role, $subdomain, $displayLang) {
            return $this->eventToVueArray($event, $role, $subdomain, $displayLang);
        })->values()->toArray();

        return response()->json([
            'events' => $eventsData,
            'has_more' => $hasMore,
        ]);
    }

    /**
     * The social link a short-URL slug points at, or null when the schedule owns no such slug.
     *
     * A link answers to its domain-derived platform slug, to the owner's custom one when set, and
     * - for a domain we do not recognise - to its brand name, so promee.co.il gets /promee the
     * same way facebook.com gets /facebook. Role::shortLinkSlugs() decides which, once, for the
     * whole set; this only picks the row out of that map.
     *
     * $suggested selects the TIER, because the two sit at different points in viewGuest's ladder.
     * An OWNED slug (typed, or platform-derived) resolves ahead of events and sub-schedules, so a
     * /facebook already printed on a flyer cannot be taken away by somebody naming an event
     * "Facebook". A SUGGESTED one resolves last, after both: the schedule never asked for it, so
     * it must never cost the schedule a page of its own.
     *
     * 'key' is what the click is counted under, and is deliberately NOT the slug: a visit to
     * /facebook and a visit to a custom /fb are the same link and must land in one bucket rather
     * than splitting a platform's existing history in two.
     *
     * @return array{url: string, key: string}|null
     */
    private function resolveSocialLink(Role $role, string $slug, bool $suggested = false): ?array
    {
        $slug = strtolower(trim($slug));

        if ($slug === '') {
            return null;
        }

        $links = $role->decodeLinks('social_links');

        // The platform pass runs FIRST: a custom slug equal to a platform name is rejected at save
        // time, so this only tie-breaks rows written before that validation existed, but it is what
        // makes "a printed slug cannot be stolen" structural rather than a thing to remember. It is
        // also the alias pass - shortLinkSlugs() reports one slug per link, so a facebook.com link
        // carrying a custom /fb is only listed there under "fb".
        //
        // A link with no safe href (UrlUtils::safeHref() - a javascript: value, free text) is
        // skipped by both passes, so its slug answers as an unknown one does. A scheme-less link
        // redirects to its https:// form rather than to a path on this host.
        if (! $suggested) {
            foreach ($links as $link) {
                if (is_string($link->url) && UrlUtils::detectPlatform($link->url) === $slug
                    && ($href = UrlUtils::safeHref($link->url)) !== null) {
                    return ['url' => $href, 'key' => $slug];
                }
            }
        }

        $slugs = $role->shortLinkSlugs();

        foreach ($links as $i => $link) {
            if (($slugs[$i] ?? '') !== $slug) {
                continue;
            }

            // linkSlug() is non-empty exactly for the slugs the schedule owns, so this is the
            // tier test. Skipping rather than returning null keeps a suggested slug resolvable
            // even when an owned slug elsewhere in the map happens to read the same.
            if ((UrlUtils::linkSlug($link) !== '') === $suggested) {
                continue;
            }

            if (! is_string($link->url) || ($href = UrlUtils::safeHref($link->url)) === null) {
                continue;
            }

            $platform = UrlUtils::detectPlatform($link->url);

            return ['url' => $href, 'key' => $platform !== 'website' ? $platform : $slug];
        }

        return null;
    }

    /**
     * @param  array{url: string, key: string}  $social
     */
    private function handleSocialRedirect(Role $role, array $social, Request $request)
    {
        $user = auth()->user();

        if (! $user || (! $user->isMember($role->subdomain) && ! $user->isAdmin())) {
            $this->recordSocialClick($role, $social['key'], $request);
        }

        return redirect($social['url'], 302);
    }

    private function recordSocialClick(Role $role, string $key, Request $request): void
    {
        $userAgent = $request->userAgent();

        if (PageView::isBot($userAgent)) {
            return;
        }

        if (PageView::isSuspiciousRequest($request)) {
            return;
        }

        // ipHash, not visitorHash: this is a flood cap, and visitorHash mixes in the
        // client-chosen User-Agent, so rotating it would mint a fresh bucket per request and
        // the cap would stop existing. See the note on PageView::ipHash().
        $ip = PageView::clientIp($request);
        if ($ip) {
            $ipHash = PageView::ipHash($ip);
            if (PageView::incrementDailyCounter("social_click:{$role->id}:{$ipHash}") > 10) {
                return;
            }
        }

        AnalyticsSocialClicksDaily::incrementClick($role->id, $key);

        // Track referrer source
        $referrer = $request->header('referer');
        $utmSource = $request->query('utm_source');
        $sourceOverride = match ($utmSource) {
            'boost' => 'boost',
            'newsletter' => 'newsletter',
            default => null,
        };
        if (! $sourceOverride && $request->query('promo')) {
            $sourceOverride = 'promo';
        }
        AnalyticsReferrersDaily::incrementView($role->id, $referrer, $role->custom_domain, $sourceOverride);

        // Track UTM parameters
        $utmParams = [
            'source' => $request->query('utm_source'),
            'medium' => $request->query('utm_medium'),
            'campaign' => $request->query('utm_campaign'),
            'content' => $request->query('utm_content'),
            'term' => $request->query('utm_term'),
        ];
        foreach ($utmParams as $paramType => $paramValue) {
            if ($paramValue !== null && $paramValue !== '') {
                $paramValue = mb_substr(trim($paramValue), 0, 255);
                AnalyticsUtmDaily::incrementView($role->id, $paramType, $paramValue);
            }
        }
    }

    private function eventToVueArray(Event $event, ?Role $role, ?string $subdomain, ?string $displayLang = null): array
    {
        $groupId = $role ? $event->getGroupIdForSubdomain($role->subdomain) : null;

        $displayLang = $displayLang ?: ($role ? $role->displayLanguageCode() : 'en');
        $eventName = $event->nameInLanguage($displayLang, $role);
        $venueName = $event->getVenueDisplayName(true, $displayLang);

        // The language a *direction* falls back to when the string itself has nothing to say.
        // Deliberately separate from $displayLang, which decides WHICH text is shown: on the
        // dashboard $role is null and $displayLang is 'en', so a Hebrew event would otherwise
        // have its direction resolved against English and read backwards. Each string defers to
        // whoever owns it - the event's creator, the venue, the talent - and because the
        // known-RTL branch of resolve_content_dir() tests for actual RTL letters, naming a
        // language the string turns out not to be written in is harmless.
        $dirLang = $event->creatorRole?->language_code ?: $displayLang;

        // Event::cardImageFields(), as the month payload uses, so a card loaded by "load more"
        // renders exactly like the same card loaded with the month.
        $imageFields = $event->cardImageFields();

        $data = [
            'id' => UrlUtils::encodeId($event->id),
            'group_id' => $groupId ? UrlUtils::encodeId($groupId) : null,
            'category_id' => $event->category_id,
            'category_name' => $event->resolveCategoryName(),
            'category_color' => $event->resolveCategoryColor(),
            'name' => $eventName,
            'dir' => content_dir_for_language($eventName, $dirLang),
            'venue_name' => $venueName,
            'venue_dir' => content_dir_for_language($venueName, $event->venue?->language_code ?: $dirLang),
            // As the month's payload carries it: a row leaves the place out on the venue's own schedule.
            'venue_subdomain' => $event->venue?->subdomain ?: null,
            'starts_at' => $event->starts_at,
            'days_of_week' => $event->days_of_week,
            'local_starts_at' => $event->localStartsAt(),
            'local_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'utc_date' => $event->starts_at ? $event->getStartDateTime(null, false)->format('Y-m-d') : null,
            'guest_url' => $event->getGuestUrl($subdomain ?? '', ''),
            ...$imageFields,
            // The keys a card's ticket line and a row's chips read, with nothing in them: these
            // are past events (the list's "load more"), which say nothing about tickets, and this
            // query does not load the ticket rows that Event::cardTicketFields() would read.
            ...Event::NO_CARD_TICKET_FIELDS,
            'can_edit' => auth()->user() && auth()->user()->canEditEvent($event),
            'edit_url' => auth()->user() && auth()->user()->canEditEvent($event)
                ? ($role ? app_url(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)], false)) : app_url(route('event.edit_admin', ['hash' => UrlUtils::encodeId($event->id)], false)))
                : null,
            'recurring_end_type' => $event->recurring_end_type ?? 'never',
            'recurring_end_value' => $event->recurring_end_value,
            'start_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'is_online' => ! empty($event->event_url),
            'duration' => $event->duration,
            'parts' => $event->parts->map(fn ($part) => [
                'name' => $part->nameInLanguage($displayLang, $event->getTranslationLanguageCode()),
                'start_time' => $part->start_time,
                'end_time' => $part->end_time,
            ])->values()->toArray(),
            'video_count' => $event->approved_videos_count ?? 0,
            'comment_count' => $event->approved_comments_count ?? 0,
            'photo_count' => $event->approved_photos_count ?? 0,
            'talent' => $event->roles->filter(fn ($r) => $r->type === 'talent' && $r->isClaimed())->map(fn ($r) => [
                'name' => $r->name,
                'dir' => content_dir_for_language($r->name, $r->language_code ?: $dirLang),
                'profile_image' => $r->getProfileImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
                'header_image' => $r->headerImageUrl(960),
                'guest_url' => ($role && $r->subdomain === $role->subdomain) ? null : ($r->getGuestUrl() ?: null),
            ])->values()->toArray(),
            'videos' => $event->approvedVideos->take(3)->map(fn ($v) => [
                'youtube_url' => $v->youtube_url,
                'thumbnail_url' => UrlUtils::getYouTubeThumbnail($v->youtube_url),
                'embed_url' => UrlUtils::getYouTubeEmbed($v->youtube_url) ?: null,
            ])->values()->toArray(),
            'recent_comments' => $event->approvedComments->take(2)->map(fn ($c) => [
                'author' => $c->submitterName(),
                'text' => Str::limit($c->comment, 80),
            ])->values()->toArray(),
            'occurrenceDate' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
            'uniqueKey' => UrlUtils::encodeId($event->id),
            'is_password_protected' => $event->isPasswordProtected(),
            // As the month payload says it (CalendarDataTrait::calendarEventToVueArray()).
            'wording' => $role ? ListWording::card($event, $role, $displayLang) : null,
        ];

        if ($event->isPasswordProtected()) {
            $data = array_merge($data, array_fill_keys(array_keys($imageFields), null));
            $data['wording'] = null;
            $data['venue_name'] = null;
            $data['venue_dir'] = null;
            $data['talent'] = [];
            $data['videos'] = [];
            $data['recent_comments'] = [];
            $data['parts'] = [];
        }

        return $data;
    }

    public function calendarEvents(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->with('groups')->first();

        if (! $role || $role->is_deleted || ! $role->isClaimed()) {
            return response()->json(['events' => [], 'eventsMap' => (object) [], 'pastEvents' => [], 'hasMorePastEvents' => false, 'filterMeta' => ['uniqueCategoryIds' => [], 'hasOnlineEvents' => false]]);
        }

        $displayLang = $this->resolveGuestDisplayLanguage($request, $role);

        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);

        $user = auth()->user();
        // The schedule's timezone bounds the query because the schedule's timezone renders it.
        $timezone = $role->timezone ?: config('app.timezone');

        $firstDayOfWeek = $role->first_day_of_week ?? 0;
        $startOfGrid = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth()->startOfWeek($firstDayOfWeek);
        $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');

        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());
        $unlockedEventIds = ! $isMemberOrAdmin ? $this->getUnlockedEventIds() : [];

        // No upper date bound, for the same reason adminCalendarEvents has none. The list layout
        // renders every upcoming event in one flat list, and in an embed too narrow for the
        // month grid the calendar layout is a flat agenda spanning six months with no month
        // navigation at all, so stopping at the month boundary left later events permanently
        // unreachable there. (On the page itself a phone has a small month it can page.) Cap the row count instead: bounded memory (this is what prevents the
        // original OOM) and a safe superset of what either layout displays. The desktop month grid
        // is unaffected - buildEventsMap() still places events per day within the viewed month, so
        // the extra rows are loaded but never rendered.

        if ($role->isCurator()) {
            $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->inMonth($startOfGridUtc, null)
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        } else {
            $events = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                ->inMonth($startOfGridUtc, null)
                ->where(function ($query) use ($role) {
                    $query->whereHas('roles', function ($query) use ($role) {
                        $query->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    });
                })
                ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                    $q->where('is_draft', false);
                    $q->where('is_cancelled', false);
                    $q->where(function ($q) use ($unlockedEventIds) {
                        $q->where('is_private', false);
                        if ($unlockedEventIds) {
                            $q->orWhereIn('id', $unlockedEventIds);
                        }
                    });
                })
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        }

        [$events, $truncated] = $this->capListEvents($events, self::LIST_EVENT_CAP);

        $pastEvents = collect();
        $hasMorePastEvents = false;

        if (! $role->hide_past_events) {
            if ($role->isCurator()) {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereIn('id', function ($query) use ($role) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    })
                    ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                        $q->where('is_draft', false);
                        $q->where('is_cancelled', false);
                        $q->where(function ($q) use ($unlockedEventIds) {
                            $q->where('is_private', false);
                            if ($unlockedEventIds) {
                                $q->orWhereIn('id', $unlockedEventIds);
                            }
                        });
                    })
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            } else {
                $pastEvents = Event::with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls'])
                    ->fullyPast(Carbon::now('UTC'))
                    ->whereNull('days_of_week')
                    ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
                    ->when(! $isMemberOrAdmin, function ($q) use ($unlockedEventIds) {
                        $q->where('is_draft', false);
                        $q->where('is_cancelled', false);
                        $q->where(function ($q) use ($unlockedEventIds) {
                            $q->where('is_private', false);
                            if ($unlockedEventIds) {
                                $q->orWhereIn('id', $unlockedEventIds);
                            }
                        });
                    })
                    ->orderByDesc('starts_at')
                    ->limit(51)
                    ->get();
            }

            $hasMorePastEvents = $pastEvents->count() > 50;
            if ($hasMorePastEvents) {
                $pastEvents = $pastEvents->take(50);
            }
        }

        return $this->buildCalendarResponse($events, $pastEvents, $hasMorePastEvents, $role, $subdomain, (int) $month, (int) $year, $firstDayOfWeek, true, $displayLang, $truncated);
    }

    public function adminCalendarEvents(Request $request, $subdomain): JsonResponse
    {
        if (! auth()->user()->isMember($subdomain)) {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);

        // The schedule's timezone bounds the query because the schedule's timezone renders it.
        $timezone = $role->timezone ?: config('app.timezone');

        $firstDayOfWeek = $role->first_day_of_week ?? 0;
        $startOfGrid = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth()->startOfWeek($firstDayOfWeek);
        $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');

        // No upper date bound. The desktop grid only renders the viewed month, but the mobile
        // agenda is a flat list spanning six months and has no month navigation at all (the
        // controls are hidden below md), so stopping at the month boundary left later events
        // permanently unreachable there. Cap the row count instead: bounded memory on large
        // schedules, and a safe superset of what either layout displays.
        if ($role->isCurator()) {
            $events = Event::with('roles', 'parts', 'tickets')
                ->inMonth($startOfGridUtc, null)
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        } else {
            $events = Event::with('roles', 'parts', 'tickets')
                ->where(function ($query) use ($role) {
                    $query->whereHas('roles', function ($query) use ($role) {
                        $query->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    });
                })
                ->inMonth($startOfGridUtc, null)
                ->orderBy('starts_at')
                ->limit(self::LIST_EVENT_CAP + 1)
                ->get();
        }

        [$events, $truncated] = $this->capListEvents($events, self::LIST_EVENT_CAP);

        return $this->buildCalendarResponse($events, collect(), false, $role, $subdomain, (int) $month, (int) $year, $firstDayOfWeek, false, null, $truncated);
    }

    public function auditLog(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'category' => 'nullable|string',
            'search' => 'nullable|string|max:200',
        ]);

        $sortBy = $request->input('sort_by', 'created_at');
        $sortDir = strtolower($request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        if (! in_array($sortBy, ['created_at', 'action', 'metadata', 'user_id'])) {
            $sortBy = 'created_at';
        }

        // The events whose history (and buyers) this schedule may read, the Sales page's rule
        // (Event::scopeManagedThrough()): its own events, and somebody else's only once a venue
        // or talent schedule ACCEPTED it. Never every link: a curator that merely lists an event,
        // or a schedule that declined one, is not handed its buyers.
        $eventIds = $role->ownEvents()->pluck('events.id');
        if (! $role->isCurator()) {
            $eventIds = $eventIds
                ->merge($role->events()->wherePivot('is_accepted', true)->pluck('events.id'))
                ->unique()
                ->values();
        }

        $query = AuditLog::with('user')
            ->where(function ($q) use ($eventIds, $role) {
                // Schedule and subscription entries for this role
                $q->where(function ($sq) use ($role) {
                    $sq->where(function ($pq) {
                        $pq->where('action', 'like', 'schedule.%')
                            ->orWhere('action', 'like', 'subscription.%');
                    })
                        ->where('model_type', 'Role')
                        ->where('model_id', $role->id);
                });

                // Boost entries for this role's campaigns
                $q->orWhere(function ($sq) use ($role) {
                    $sq->where('action', 'like', 'boost.%')
                        ->where('metadata', 'like', '%role_id:'.$role->id);
                });

                if ($eventIds->isNotEmpty()) {
                    // Event entries for this schedule's events
                    $q->orWhere(function ($sq) use ($eventIds) {
                        $sq->where('action', 'like', 'event.%')
                            ->where('model_type', 'Event')
                            ->whereIn('model_id', $eventIds);
                    });

                    // Sale entries scoped by event_id in metadata
                    $q->orWhere(function ($sq) use ($eventIds) {
                        $sq->where('action', 'like', 'sale.%')
                            ->where(function ($ssq) use ($eventIds) {
                                foreach ($eventIds as $eventId) {
                                    $ssq->orWhere('metadata', 'like', '%event_id:'.$eventId);
                                }
                            });
                    });
                }
            })
            ->orderBy($sortBy, $sortDir);

        if ($request->filled('category')) {
            $category = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('category'));
            $query->where('action', 'like', $category.'.%');
        }

        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->input('from'));
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<=', Carbon::parse($request->input('to'))->endOfDay());
        }

        if ($request->filled('search')) {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('metadata', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate(50)->withQueryString();

        return view('role.audit-log', compact('role', 'logs', 'sortBy', 'sortDir'));
    }

    public function viewAdmin(Request $request, $subdomain, $tab = 'schedule')
    {
        if (! auth()->user()->isMember($subdomain)) {
            return redirect()->route('home')->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (config('app.hosted') && auth()->user()->id != $role->user_id && ! $role->isEnterprise()) {
            return redirect()->route('home')->with('error', __('messages.enterprise_required_for_team_access'));
        }

        $teamSortBy = '';
        $teamSortDir = 'asc';
        $membersQuery = $role->members();
        if ($tab == 'team') {
            $teamSortBy = request()->get('sort_by', '');
            $teamSortDir = strtolower(request()->get('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
            $allowedTeamSortColumns = ['name', 'email'];
            if (! in_array($teamSortBy, $allowedTeamSortColumns)) {
                $teamSortBy = '';
            }
            if ($teamSortBy) {
                $membersQuery->orderBy($teamSortBy, $teamSortDir);
            }
        }
        $members = $membersQuery->get();
        // accountOnlyFollowers(), not followers(): a confirmed subscriber now also holds a follower
        // pivot, so the raw relation would list them in both audience tables and count them twice
        // in the tab strip below (count($followers) + $subscribersCount).
        $followers = $role->accountOnlyFollowers()->get();
        $followersWithRoles = [];
        // Populated only on the followers tab; compact() below runs for every tab.
        $subscribers = null;
        $subscriberStats = null;
        $subscriberAccountEmails = [];

        // Counted on EVERY tab, not just the followers one, because the tab strip needs it twice:
        // once to label the tab and once to decide whether to render the link at all. The link is
        // otherwise hosted-only, which stranded selfhost - the subscribe panel has no hosted gate,
        // so a selfhoster could collect an audience into a tab they could only reach by hand-typing
        // ?tab=followers. The tab CONTENT was never gated; only the way in was.
        $subscribersCount = RoleSubscriber::where('role_id', $role->id)->count();

        // The pending-handover panel replaces the Transfer button on the Team tab. Owner
        // only: an admin can manage members but cannot give the schedule away.
        $openTransfer = $tab == 'team' && auth()->user()->id == $role->user_id
            ? $role->openTransfer()
            : null;

        $events = collect();
        $eventTemplates = collect();
        $unscheduled = [];
        $requests = [];
        $month = DateUtils::normalizeMonth($request->month);
        $year = DateUtils::normalizeYear($request->year);
        $startOfMonth = '';
        $datesUnavailable = [];
        $unavailableMembers = [];

        $appointmentTypes = collect();
        $seatingPlans = collect();
        $appointmentEditing = null;
        $appointmentBookings = collect();
        $appointmentBookingCounts = [];
        $appointmentHosts = null;
        $currencies = [];

        // sales + appointmentType are read by the appointment branch of show-admin-requests;
        // creatorRole by the localStartsAt() on each row.
        $requests = Event::with(['roles', 'sales', 'appointmentType', 'creatorRole'])
            ->where(function ($query) use ($role) {
                $query->whereHas('roles', function ($query) use ($role) {
                    $query->where('role_id', $role->id)
                        ->whereNull('is_accepted');
                });
            })
            ->orderBy('created_at', 'desc')
            ->get();

        // Appointment bookings still awaiting a decision. Derived from $requests - which is already
        // loaded with its sales - so the tab badge costs no extra query and cannot disagree with the
        // count on the Bookings > Pending filter.
        //
        // Appointments are available on every plan (the free plan carries one type), so the badge is
        // never suppressed: whatever it counts, the owner can act on.
        $pendingBookingCount = collect($requests)
            ->filter(fn ($event) => $event->appointment_type_id
                && ! $event->is_cancelled
                && $event->sales->contains(fn ($sale) => ! $sale->is_deleted
                    && ! in_array($sale->status, ['cancelled', 'refunded', 'expired'], true)))
            ->count();

        if ($tab == 'requests' && ! count($requests)) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'availability' && $role->isCurator()) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'videos' && ! $role->isCurator()) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'seating' && ! $role->isVenue()) {
            // A seating plan is a drawing of a ROOM, so only a venue owns one. Above the plan
            // load below, so a talent or curator schedule never runs the query either.
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        } elseif ($tab == 'vendor-map' && ! $role->isVenue()) {
            // A vendor map is a market's, a fair's or an expo's ground, so only a venue has one.
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        }

        // The Vendor map tab's count: the vendors waiting for an answer, on a venue that has a map.
        $vendorMapWaiting = null;
        if ($role->isVenue()) {
            $vendorMapId = VendorMap::where('role_id', $role->id)->value('id');
            if ($vendorMapId) {
                $vendorMapWaiting = VendorMapOccupant::where('vendor_map_id', $vendorMapId)->where('status', 'pending')->count();
            }
        }

        if ($tab == 'schedule' || $tab == 'availability') {
            // The schedule's timezone bounds the query because the schedule's timezone renders it.
            $timezone = $role->timezone ?: config('app.timezone');

            // Calculate calendar grid start (including overflow days from previous month)
            $firstDayOfWeek = $role->first_day_of_week ?? 0;
            $startOfGrid = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth()->startOfWeek($firstDayOfWeek);
            $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');
            $endOfGridUtc = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->endOfMonth()->endOfWeek(($firstDayOfWeek + 6) % 7)->addDays(2)->setTimezone('UTC');

            if ($tab == 'schedule') {
                if ($role->isCurator()) {
                    $events = Event::with('roles')
                        ->inMonth($startOfGridUtc, $endOfGridUtc)
                        ->whereIn('id', function ($query) use ($role) {
                            $query->select('event_id')
                                ->from('event_role')
                                ->where('role_id', $role->id)
                                ->where('is_accepted', true);
                        })
                        ->orderBy('starts_at')
                        ->get();
                } else {
                    $events = Event::with('roles')
                        ->where(function ($query) use ($role) {
                            $query->whereHas('roles', function ($query) use ($role) {
                                $query->where('role_id', $role->id)
                                    ->where('is_accepted', true);
                            });
                        })
                        ->inMonth($startOfGridUtc, $endOfGridUtc)
                        ->orderBy('starts_at')
                        ->get();

                    $unscheduled = Event::with('roles')
                        ->where(function ($query) use ($role) {
                            $query->whereHas('roles', function ($query) use ($role) {
                                $query->where('role_id', $role->id)
                                    ->where('is_accepted', true);
                            });
                        })
                        ->whereNull('starts_at')
                        ->orderBy('created_at', 'desc')
                        ->get();

                    foreach ($members as $member) {
                        if ($member->pivot->dates_unavailable) {
                            // For the month, which prints a name as text: the name as it is
                            // written, and one entry a member (two members can share a name).
                            $unavailableMembers[] = ['name' => (string) $member->name, 'dates' => (array) json_decode($member->pivot->dates_unavailable)];
                        }
                    }
                }

                // Events will be loaded via Ajax in the calendar partial
                if (! request()->graphic) {
                    $events = collect();
                }
            } elseif ($tab == 'availability') {
                $user = $request->user();
                $roleUser = RoleUser::where('user_id', $user->id)
                    ->where('role_id', $role->id)
                    ->first();

                if ($roleUser && $roleUser->dates_unavailable) {
                    $datesUnavailable = json_decode($roleUser->dates_unavailable);
                }
            }
        } elseif ($tab == 'followers') {
            $followerSortBy = request()->get('sort_by', 'pivot_created_at');
            $followerSortDir = strtolower(request()->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            $allowedFollowerSortColumns = ['name', 'email', 'pivot_created_at'];
            if (! in_array($followerSortBy, $allowedFollowerSortColumns)) {
                $followerSortBy = 'pivot_created_at';
            }

            $followersWithRoles = $role->accountOnlyFollowers()
                ->with(['roles' => function ($query) {
                    $query->wherePivotIn('level', ['owner', 'admin'])
                        ->where('is_deleted', false)
                        ->orderBy('role_user.created_at', 'asc')
                        ->limit(1);
                }])
                ->orderBy($followerSortBy, $followerSortDir)
                ->paginate(10)
                ->withQueryString();

            // Account-less subscribers. A SECOND paginator with its own page name rather than a
            // UNION: the two sources have different columns and different sort keys, and the
            // existing $followersWithRoles paginator keeps 'page'.
            //
            // The status column is left-joined from newsletter_unsubscribes, which is the single
            // suppression list - role_subscribers deliberately has no unsubscribed_at of its own,
            // because a mirrored flag is a second source of truth that will drift.
            $subscribers = RoleSubscriber::query()
                ->where('role_subscribers.role_id', $role->id)
                ->leftJoin('newsletter_unsubscribes', function ($join) use ($role) {
                    $join->on('newsletter_unsubscribes.email', '=', 'role_subscribers.email')
                        ->where('newsletter_unsubscribes.role_id', '=', $role->id);
                })
                ->orderByDesc('role_subscribers.created_at')
                ->select([
                    'role_subscribers.*',
                    DB::raw('newsletter_unsubscribes.id is not null as has_unsubscribed'),
                ])
                ->paginate(10, ['*'], 'subscribers_page')
                ->withQueryString();

            // Breakdown for the panel above the table. Owners cannot otherwise answer "how many
            // people can I actually email?" - the table paginates at 10 and the three states are
            // only legible as badges. Pending rows are never resolved as recipients, so this
            // count and the newsletter's recipient count legitimately differ; the panel says so.
            $suppressed = NewsletterUnsubscribe::where('role_id', $role->id)
                ->pluck('email')
                ->map(fn ($email) => strtolower($email))
                ->all();
            // Which of the rows on THIS page have an account, for the badge. One query over ten
            // emails rather than a join, because the two tables have no key in common.
            $subscriberAccountEmails = User::whereIn(
                'email',
                collect($subscribers->items())->pluck('email')->all()
            )->pluck('email')->map(fn ($email) => strtolower($email))->all();

            $subscriberStats = [
                'confirmed' => RoleSubscriber::where('role_id', $role->id)
                    ->whereNotNull('confirmed_at')
                    ->when($suppressed, fn ($q) => $q->whereNotIn('email', $suppressed))
                    ->count(),
                'pending' => RoleSubscriber::where('role_id', $role->id)
                    ->whereNull('confirmed_at')
                    ->count(),
                'unsubscribed' => $suppressed
                    ? RoleSubscriber::where('role_id', $role->id)
                        ->whereIn('email', $suppressed)
                        ->count()
                    : 0,
            ];
        } elseif ($tab == 'templates') {
            $eventTemplates = $role->eventTemplates;
        } elseif ($tab == 'seating') {
            // A schedule has a handful of plans at most, so seatCount() per row in the view is
            // cheaper to read than a withCount() carrying the live-section subquery.
            $seatingPlans = SeatingPlan::where('role_id', $role->id)
                ->where('is_deleted', false)
                ->orderBy('name')
                ->get();
        } elseif ($tab == 'appointments') {
            [
                $appointmentTypes,
                $appointmentEditing,
                $appointmentBookings,
                $appointmentBookingCounts,
                $currencies,
                $appointmentHosts,
            ] = $this->appointmentsTabData($role);
        }

        if (isset($followerSortBy)) {
            $sortBy = $followerSortBy;
            $sortDir = $followerSortDir;
        } elseif ($tab == 'team') {
            $sortBy = $teamSortBy;
            $sortDir = $teamSortDir;
        } else {
            $sortBy = '';
            $sortDir = 'desc';
        }

        $venueDuplicateGroupCount = 0;
        $timezoneMismatchEvents = collect();
        if ($tab === 'schedule' && $role->isCurator() && auth()->user()->isEditor($subdomain)) {
            $venueDuplicateGroupCount = count($this->venueDuplicateGroups($role, auth()->user()->id));
            $timezoneMismatchEvents = $this->offTimezoneEvents($role, auth()->user()->id);
        }

        // Federation nudge, on the schedule tab only - this is the page you land on
        // after creating an event, which is where the prompt is meant to appear. On the
        // invitation's clock (shouldInvite()): its Not now counts as one of the three asks.
        $showFederationPrompt = $tab === 'schedule'
            && app(FederationService::class)->shouldInvite(auth()->user());

        // And once the install has joined, the same moment is when to ask about THIS schedule.
        // Defined on every tab: compact() below throws on a name that was never set.
        $federationListingSchedules = collect();
        if ($tab === 'schedule' && ! $showFederationPrompt) {
            $federationListingSchedules = app(FederationService::class)
                ->listingPromptSchedules(auth()->user(), $role);
        }

        // This page admits viewers, for the calendar and their own days. Every other tab is for
        // the people who run the schedule: followers, bookings and requests hold names, emails and
        // phone numbers, the plan its card, and feeds the addresses the schedule reads. Asked
        // here, because the tab strip alone used to hide only two of them.
        //
        // Participants is the third a viewer may open: the person running the sound needs
        // tonight's rider. Their view of it holds no contacts and no notes, and the files and
        // links only an owner or admin marked "Viewers can see it" (ParticipantBookingController).
        if (! in_array($tab, ['schedule', 'availability', 'participants'], true) && ! auth()->user()->isEditor($subdomain)) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule'])
                ->with('error', __('messages.not_authorized'));
        }

        // On every tab, for the strip: whether there is a Feeds tab to show, and how much on it
        // is waiting for somebody. One query of at most ten rows; the counts are kept on the feed
        // by each read. Caught rather than asked about (EventFeed::tablesReady() is a schema
        // query per page view): an install that has the code and has not migrated has no feeds.
        $feeds = collect();
        $feedsCount = 0;
        $feedsWaiting = 0;
        try {
            if ($tab === 'feeds') {
                $feeds = EventFeed::where('role_id', $role->id)
                    ->withCount(['items as events_count' => fn ($query) => $query->whereNotNull('event_id')])
                    ->orderBy('id')
                    ->get()
                    // Counted now, on the one tab that lists them: a draft published from the
                    // event's own form leaves the stored number behind until the next read.
                    ->each(fn (EventFeed $feed) => $feed->recount());
                $feedsCount = $feeds->count();
                $feedsWaiting = (int) ($feeds->sum('waiting_count') + $feeds->sum('decide_count'));
            } else {
                $summary = DB::table('event_feeds')->where('role_id', $role->id)
                    ->selectRaw('COUNT(*) as feeds, COALESCE(SUM(waiting_count + decide_count), 0) as waiting')
                    ->first();
                $feedsCount = (int) $summary->feeds;
                $feedsWaiting = (int) $summary->waiting;
            }
        } catch (QueryException $e) {
            // No table yet.
        }

        // A schedule with no events at all: the Schedule tab asks where they can be brought in from
        // (<x-import-options variant="schedule">). The calendar loads its events by Ajax, so this
        // asks the question itself (ImportOptions::scheduleIsEmpty()). Not for a viewer, who cannot
        // add events; not on a schedule that is not claimed, where adding one is refused
        // (EventController::create()) and the calendar's own Add Event is hidden; and not on the
        // redirect that undid an import, whose notice already offers to import again.
        $showImportOptions = $tab === 'schedule'
            && ! is_demo_mode()
            && ! session('import_undone')
            && $role->isClaimed()
            && auth()->user()->isEditor($subdomain)
            && ImportOptions::scheduleIsEmpty($role);

        // The Promoters tab: the schedule's links, what each brought in, and the events a link may
        // point at (its own coming events with tickets or registration: a link to an event it only lists would earn
        // nothing, Event::ticketingRole()). Built on that tab alone.
        $promoters = null;
        if ($tab === 'promoters') {
            $promoterLinks = PromoterLink::where('role_id', $role->id)
                ->orderByRaw('archived_at IS NOT NULL')->orderBy('name')->get();
            $promoters = [
                'links' => $promoterLinks,
                'stats' => PromoterLinks::stats($role, $promoterLinks),
                'events' => $role->ownEvents()
                    ->with(['roles', 'creatorRole'])
                    ->where(fn ($query) => $query->where('events.tickets_enabled', true)->orWhere('events.rsvp_enabled', true))
                    // A link a visitor can open: never a draft, nor a cancelled event.
                    ->where('events.is_draft', false)
                    ->where('events.is_cancelled', false)
                    ->where(fn ($query) => $query->where('events.starts_at', '>=', now()->subDay())->orWhereNotNull('events.days_of_week'))
                    ->orderBy('events.starts_at')
                    ->limit(50)
                    ->get(),
            ];
        }

        // The Participants tab (booking details, issue #142). In the strip only where there is
        // somebody to list, as Feeds and Requests are: one query, skipped on the tab itself. A
        // teacher or a city calendar that never names anyone on an event never sees it.
        $participantsShown = $tab === 'participants' || ParticipantDirectory::hasAny($role);
        $participantsTab = null;
        if ($tab === 'participants') {
            $participantsEditor = auth()->user()->isEditor($subdomain);
            $participantsSort = in_array(request('sort'), ['name', 'last'], true) ? request('sort') : 'next';
            $participantsSearch = is_string(request('q')) ? mb_substr(trim(request('q')), 0, 100) : '';
            $participantsHidden = request()->boolean('hidden');
            $soon = ParticipantDirectory::soon($role);
            $participantsTab = [
                'editor' => $participantsEditor,
                'search' => $participantsSearch,
                'sort' => $participantsSort,
                'showHidden' => $participantsHidden,
                'list' => ParticipantDirectory::page($role, $participantsSearch, $participantsSort, max(1, (int) request('page', 1)), $participantsHidden, ! $participantsEditor),
                'soon' => $soon,
                'soonItems' => ParticipantDirectory::soonItems($role, $soon, $participantsEditor),
            ];
        }

        return view('role/show-admin', compact(
            'participantsShown',
            'participantsTab',
            'promoters',
            'subdomain',
            'role',
            'tab',
            'feeds',
            'feedsCount',
            'feedsWaiting',
            'events',
            'eventTemplates',
            'members',
            'followers',
            'followersWithRoles',
            'subscribers',
            'subscribersCount',
            'subscriberStats',
            'subscriberAccountEmails',
            'requests',
            'month',
            'year',
            'startOfMonth',
            'unscheduled',
            'datesUnavailable',
            'unavailableMembers',
            'sortBy',
            'sortDir',
            'venueDuplicateGroupCount',
            'showFederationPrompt',
            'federationListingSchedules',
            'timezoneMismatchEvents',
            'appointmentTypes',
            'seatingPlans',
            'appointmentEditing',
            'appointmentBookings',
            'appointmentBookingCounts',
            'appointmentHosts',
            'pendingBookingCount',
            'currencies',
            'openTransfer',
            'showImportOptions',
            'vendorMapWaiting',
        ));
    }

    /**
     * Data for the Appointments tab. Lifted out of show-admin-appointments.blade.php, which was
     * building a paginated query inside a @php block.
     *
     * @return array{0: Collection, 1: ?AppointmentType, 2: mixed, 3: array<int,int>, 4: array, 5: array{offered: bool, candidates: Collection, names: array<int,string>, filter: ?int}}
     */
    protected function appointmentsTabData(Role $role): array
    {
        $types = $role->appointmentTypes()->where('is_deleted', false)->orderBy('name')->get();

        // The tab asks canTakePayment() on every type, in the blocked-paid filter and three times
        // inside the list, and that predicate reads $type->role. Handing each one the schedule we
        // already have turns a query per type into none, the same trick
        // Role::bookableAppointmentTypes() uses.
        $types->each(fn ($type) => $type->setRelation('role', $role));

        $editHash = request('edit');
        $editing = $editHash
            ? $types->firstWhere('id', UrlUtils::decodeId($editHash))
            : null;

        // storage/currencies.json, same source the event form uses for its currency select.
        $currencies = json_decode(file_get_contents(base_path('storage/currencies.json'))) ?: [];

        // No plan gate here: appointments are on every plan and the free allowance is a cap on how
        // many types exist, not on seeing the bookings already taken against them. Returning an
        // empty list for a lapsed plan hid bookings the owner still had to honour.

        // starts_at is stored as a UTC 'Y-m-d H:i:s' string, so a lexicographic compare against a
        // UTC-formatted "now" is a correct past/upcoming split.
        $nowUtc = now('UTC')->format('Y-m-d H:i:s');
        $terminal = ['cancelled', 'refunded', 'expired'];

        // No select() here on purpose: pluck() only sets the column list when it is still null, so a
        // pre-set 'sales.*' would survive into the grouped count query and break only_full_group_by.
        //
        // Scoped on events.creator_role_id, NOT sales.subdomain. That column is a booking-time snapshot
        // and RoleController::update() never rewrites it on rename, so scoping on it meant a renamed
        // schedule lost every booking from this list (while the tab badge, which reads the event_role
        // pivot, still counted them) - and worse, whoever next claimed the freed subdomain saw the
        // original schedule's bookings, guest names, emails and phone numbers included. book() sets
        // creator_role_id from the type's own role, so this is the same scope resolveOwnedBooking() uses
        // and it matches every legitimate row.
        $base = fn () => Sale::query()
            ->join('events', 'events.id', '=', 'sales.event_id')
            ->where('events.creator_role_id', $role->id)
            ->where('sales.is_deleted', false)
            ->whereNotNull('events.appointment_type_id');

        // Awaiting approval: the creator schedule's pivot row is still NULL.
        $awaitingApproval = fn ($q) => $q->whereExists(fn ($sub) => $sub
            ->selectRaw('1')
            ->from('event_role')
            ->whereColumn('event_role.event_id', 'sales.event_id')
            ->whereColumn('event_role.role_id', 'events.creator_role_id')
            ->whereNull('event_role.is_accepted'));

        $excludeCancelled = fn ($q) => $q
            ->whereNotIn('sales.status', $terminal)
            ->where('events.is_cancelled', false);

        // Every predicate runs in SQL. Filtering a capped result set in PHP instead would silently
        // hide older bookings once a schedule passes the cap - Past and Cancelled grow forever.
        $filter = request('filter', 'upcoming');
        // The join means an unqualified select would collide `events.id` onto `sales.id`.
        $bookingQuery = $base()->select('sales.*')->with(['event.appointmentType', 'event.roles', 'event.appointmentHost']);

        // One host's bookings (AppointmentHostService): what the owner is sent to when somebody who
        // hosted here leaves the team, to move or cancel what is still booked with them.
        $hostFilter = request('host') ? (int) UrlUtils::decodeId((string) request('host')) : null;
        if ($hostFilter) {
            $bookingQuery->where('events.appointment_host_user_id', $hostFilter);
        }

        // Name/email search, mirroring the Sales page's own filter param.
        if ($search = trim((string) request('search'))) {
            $bookingQuery->where(fn ($q) => $q
                ->where('sales.name', 'like', '%'.$search.'%')
                ->orWhere('sales.email', 'like', '%'.$search.'%'));
        }

        if ($filter === 'cancelled') {
            $bookingQuery->where(fn ($q) => $q
                ->whereIn('sales.status', $terminal)
                ->orWhere('events.is_cancelled', true));
        } elseif ($filter === 'pending') {
            $excludeCancelled($bookingQuery);
            $awaitingApproval($bookingQuery);
        } elseif ($filter === 'past') {
            $excludeCancelled($bookingQuery);
            $bookingQuery->where('events.starts_at', '<', $nowUtc);
        } else {
            $excludeCancelled($bookingQuery);
            $bookingQuery->where('events.starts_at', '>=', $nowUtc);
            // Pending bookings have their own filter and their own count badge; leaving them here as
            // well double-counts them and buries the ones needing a decision among the settled ones.
            $bookingQuery->whereNotExists(fn ($sub) => $sub
                ->selectRaw('1')
                ->from('event_role')
                ->whereColumn('event_role.event_id', 'sales.event_id')
                ->whereColumn('event_role.role_id', 'events.creator_role_id')
                ->whereNull('event_role.is_accepted'));
        }

        // Soonest first for upcoming (what the owner acts on next), newest first otherwise.
        $filter === 'upcoming'
            ? $bookingQuery->orderBy('events.starts_at')
            : $bookingQuery->orderByDesc('sales.id');

        $bookings = $bookingQuery->paginate(50)->withQueryString();

        // One grouped query for the per-type counts, so the type list does not fire one each.
        $counts = $excludeCancelled($base())
            ->where('events.starts_at', '>=', $nowUtc)
            ->groupBy('events.appointment_type_id')
            ->pluck(DB::raw('count(*)'), 'events.appointment_type_id')
            ->all();

        // Who may host a type here, and the name of everybody who does or did (a host who has left
        // is still named on their bookings and on the type they left).
        $types->load('host');
        $hostIds = $types->pluck('host_user_id')->filter()
            ->merge(Event::where('creator_role_id', $role->id)
                ->whereNotNull('appointment_type_id')
                ->whereNotNull('appointment_host_user_id')
                ->distinct()
                ->pluck('appointment_host_user_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        $hosts = [
            'offered' => AppointmentHostService::offered($role),
            'candidates' => app(AppointmentHostService::class)->candidates($role),
            'names' => $hostIds->isEmpty() ? [] : User::whereIn('id', $hostIds)->pluck('name', 'id')->all(),
            'filter' => $hostFilter,
        ];

        return [$types, $editing, $bookings, $counts, $currencies, $hosts];
    }

    public function createMember(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMembers', $role);

        if (! $role->isEnterprise()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'team'])
                ->with('error', __('messages.upgrade_to_enterprise'));
        }

        if (config('app.hosted') && $role->members()->count() >= 5) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'team'])
                ->with('error', __('messages.team_member_limit'));
        }

        $data = [
            'role' => $role,
            'title' => __('messages.add_member'),
        ];

        return view('role/add-member', $data);
    }

    public function storeMember(MemberAddRequest $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMembers', $role);

        if (! $role->isEnterprise()) {
            return redirect()->back()->with('error', __('messages.upgrade_to_enterprise'));
        } elseif (! $role->isClaimed()) {
            return redirect()->back()->with('error', __('messages.email_not_verified'));
        }

        if (config('app.hosted') && $role->members()->count() >= 5) {
            return redirect()->back()->with('error', __('messages.team_member_limit'));
        }

        $data = $request->validated();
        $user = User::whereEmail($data['email'])->first();

        $userFoundByPhone = false;
        if (! $user && ! empty($data['phone'])) {
            $user = User::where('phone', PhoneUtils::normalize($data['phone']))->first();
            if ($user) {
                $userFoundByPhone = true;
            }
        }

        if ($user && $user->isMember($subdomain)) {
            return redirect()->back()->with('error', __('messages.member_already_exists'));
        }

        // Update stub's email to match admin input so the invite goes to the right address
        // (after membership check to avoid side effects on early return)
        // Only update if the stub has no other team memberships (besides this schedule) to avoid corrupting another invite
        $emailUpdateFailed = false;
        if ($user && $userFoundByPhone && ! empty($data['phone']) && $user->isStub() && $user->email !== strtolower($data['email'])) {
            if ($user->roles()->where('roles.id', '!=', $role->id)->count() === 0) {
                try {
                    $user->email = strtolower($data['email']);
                    $user->saveQuietly();
                } catch (QueryException $e) {
                    report($e);
                    $user->refresh();
                    $emailUpdateFailed = true;
                }
            } else {
                $emailUpdateFailed = true;
            }
        }

        $isNewStub = false;
        $phoneAssignFailed = false;
        if (! $user) {
            $isNewStub = true;
            $user = new User;
            $user->email = strtolower($data['email']);
            $user->name = $data['name'];
            $user->password = null;
            $user->timezone = $request->user()->timezone;
            $user->language_code = $request->user()->language_code;
            // Invited members run someone else's schedule; keep them out of the
            // organizer onboarding funnel (selfhost verifies these immediately)
            $user->signup_intent = 'team';

            if (! config('app.hosted')) {
                $user->email_verified_at = now();
            }

            if (! empty($data['phone'])) {
                $user->phone = $data['phone'];
            }

            try {
                $user->save();
            } catch (QueryException $e) {
                if (! empty($data['phone'])) {
                    report($e);
                    $user->phone = null;
                    try {
                        $user->save();
                    } catch (QueryException $e2) {
                        throw $e;
                    }
                    $phoneAssignFailed = true;
                } else {
                    throw $e;
                }
            }
        } elseif (! $user->phone && ! empty($data['phone'])) {
            if (! User::where('phone', PhoneUtils::normalize($data['phone']))->where('id', '!=', $user->id)->exists()) {
                try {
                    $user->phone = $data['phone'];
                    $user->save();
                } catch (QueryException $e) {
                    report($e);
                    $user->refresh();
                    $phoneAssignFailed = true;
                }
            } else {
                $phoneAssignFailed = true;
            }
        }

        $level = in_array($request->input('level'), ['admin', 'viewer']) ? $request->input('level') : 'admin';

        if ($user->isFollowing($subdomain)) {
            $roleUser = RoleUser::where('user_id', $user->id)
                ->where('role_id', $role->id)
                ->first();

            $roleUser->level = $level;
            $roleUser->save();

        } else {
            $user->roles()->attach($role->id, ['level' => $level, 'created_at' => now()]);
        }

        $sendSms = $user->phone && SmsService::isConfigured() && config('app.hosted')
            && ($isNewStub || $userFoundByPhone)
            && ($isNewStub || (! $user->email_verified_at && ! $user->hasVerifiedPhone()));
        if ($sendSms) {
            $token = Str::random(40);
            Cache::put('sms_signup_'.$token, $user->phone, now()->addDays(30));
            $signupUrl = route('sign_up', ['sms_token' => $token]);
            $safeName = str_replace(["\r", "\n"], ' ', Str::limit($role->name, 60));
            $message = __('messages.sms_member_invite', ['name' => $safeName, 'url' => $signupUrl]);
            SendQueuedSms::dispatch($user->phone, $message);
        } else {
            Notification::send($user, new AddedMemberNotification($role, $user, $request->user()));
        }

        AuditService::log(AuditService::SCHEDULE_MEMBER_ADD, auth()->id(), 'Role', $role->id, null, null, $user->name);

        $redirect = redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']));

        if ($phoneAssignFailed) {
            return $redirect->with('warning', __('messages.member_added_phone_failed'));
        }

        if ($sendSms) {
            if ($emailUpdateFailed) {
                return $redirect->with('warning', __('messages.member_added_sms_email_not_updated'));
            }

            return $redirect->with('message', __('messages.member_added_sms_sent'));
        }

        if ($emailUpdateFailed) {
            return $redirect->with('warning', __('messages.member_added_email_failed'));
        }

        if ($userFoundByPhone && ! $user->isStub() && $user->email !== strtolower($data['email'])) {
            return $redirect->with('warning', __('messages.member_added_different_email', ['email' => $user->email]));
        }

        return $redirect->with('message', __('messages.member_added'));
    }

    public function removeMember(Request $request, $subdomain, $hash)
    {
        $userId = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();

        // Allow members to remove themselves, but only the owner can remove others
        if ($userId == auth()->id()) {
            if (! auth()->user()->isMember($subdomain)) {
                return redirect()->back()->with('error', __('messages.not_authorized'));
            }
        } else {
            $this->authorize('manageMemberLevels', $role);
        }

        if ($userId == $role->user_id) {
            return redirect()->back()->with('error', __('messages.cannot_remove_owner'));
        }

        $roleUser = RoleUser::where('user_id', $userId)
            ->where('role_id', $role->id)
            ->first();

        if (! $roleUser) {
            return redirect()->back()->with('error', __('messages.not_found'));
        }

        // Clean up member calendar sync records
        CalendarSync::where('user_id', $userId)
            ->where('role_id', $role->id)
            ->delete();

        $roleUser->delete();

        // The events they made here pass to the owner (not one that has taken money).
        app(ScheduleTransferService::class)->handOverEventsOf((int) $userId, $role);

        // Appointment types they hosted here are switched off and the owner is told.
        app(AppointmentHostService::class)->releaseHost($role, (int) $userId);

        // A feed this member added goes on reading an address only they chose. It waits until
        // somebody still on the team looks at it.
        EventFeed::pauseWhere(
            fn ($query) => $query->where('role_id', $role->id)->where('added_by', $userId),
            EventFeed::PAUSED_MEMBER_LEFT
        );

        AuditService::log(AuditService::SCHEDULE_MEMBER_REMOVE, auth()->id(), 'Role', $role->id, null, null, 'user_id:'.$userId);

        // If user removed themselves, redirect to home instead of team page
        if ($userId == auth()->id()) {
            return redirect(route('home'))
                ->with('message', __('messages.removed_member'));
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))
            ->with('message', __('messages.removed_member'));
    }

    public function updateMemberLevel(Request $request, $subdomain, $hash)
    {
        $userId = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMemberLevels', $role);

        $request->validate([
            'level' => ['required', 'in:admin,viewer'],
        ]);

        if ($userId == $role->user_id) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $roleUser = RoleUser::where('user_id', $userId)
            ->where('role_id', $role->id)
            ->first();

        if (! $roleUser || $roleUser->level == 'owner') {
            return redirect()->back()->with('error', __('messages.not_found'));
        }

        $roleUser->level = $request->level;
        $roleUser->save();

        // A viewer runs nothing here any more: as for somebody who leaves.
        if ($roleUser->level === 'viewer') {
            app(ScheduleTransferService::class)->handOverEventsOf((int) $userId, $role);

            // Nor hosts appointments, whose bookings a viewer could not see. Its own call, not
            // part of handOverEventsOf(), which other paths run for other reasons.
            app(AppointmentHostService::class)->releaseHost($role, (int) $userId);
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))
            ->with('message', __('messages.member_level_updated'));
    }

    /**
     * Ownership handover, owner side (discussion #119).
     *
     * Guarded exactly like delete(): demo first, then roles.user_id - NOT isEditor(), which
     * would let an admin give away a schedule that is not theirs. Deliberately not plan
     * gated; the discussion puts this on Free, Pro and Enterprise alike.
     */
    private function authorizeTransfer(Role $role): ?RedirectResponse
    {
        if (is_demo_role($role)) {
            return redirect()->back()->with('error', __('messages.demo_mode_settings_disabled'));
        }

        if (auth()->user()->id != $role->user_id) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        return null;
    }

    public function createTransfer(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if ($denied = $this->authorizeTransfer($role)) {
            return $denied;
        }

        return view('role/transfer', [
            'role' => $role,
            'title' => __('messages.transfer_ownership'),
            // The Team tab hides the button while an offer is open, but this URL is
            // reachable directly, so the form says what sending a second one does.
            'openTransfer' => $role->openTransfer(),
        ]);
    }

    public function storeTransfer(ScheduleTransferRequest $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if ($denied = $this->authorizeTransfer($role)) {
            return $denied;
        }

        $data = $request->validated();
        $email = strtolower(trim($data['email']));

        // The recipient has to be able to reach the schedule afterwards, and a schedule
        // whose contact channel was never verified cannot send them anything.
        if (! $role->isClaimed()) {
            return redirect()->back()->withInput()->with('error', __('messages.email_not_verified'));
        }

        $existing = User::whereEmail($email)->first();
        if ($existing && $existing->id == $role->user_id) {
            return redirect()->back()->withInput()->with('error', __('messages.schedule_transfer_to_self'));
        }

        // The form's toggle is "Remove me from this schedule", pre-checked, so keeping the
        // previous owner is its inverse. Only honoured where a second team member is
        // allowed at all - createMember is Enterprise-gated - so the field is ignored
        // elsewhere rather than promising a seat the accept path would then drop.
        $keepPreviousOwner = $role->isEnterprise() && ! $request->boolean('remove_me');

        app(ScheduleTransferService::class)->initiate($role, $request->user(), $email, $keepPreviousOwner);

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))
            ->with('message', __('messages.schedule_transfer_sent', ['email' => $email]));
    }

    public function cancelTransfer(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if ($denied = $this->authorizeTransfer($role)) {
            return $denied;
        }

        $transfer = $role->openTransfer();

        if (! $transfer) {
            return redirect()->back()->with('error', __('messages.not_found'));
        }

        app(ScheduleTransferService::class)->cancel($transfer, $request->user());

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))
            ->with('message', __('messages.schedule_transfer_cancelled'));
    }

    public function resendTransfer(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if ($denied = $this->authorizeTransfer($role)) {
            return $denied;
        }

        $transfer = $role->openTransfer();

        if (! $transfer) {
            return redirect()->back()->with('error', __('messages.not_found'));
        }

        app(ScheduleTransferService::class)->sendInvite($transfer);

        return redirect()->back()->with('message', __('messages.invite_resent'));
    }

    /**
     * Ownership handover, recipient side. Public: the invitee may not have an account yet,
     * and bouncing them straight into a login form tells them nothing about what they were
     * offered.
     *
     * The token identifies the offer, it never authorises it - accepting additionally
     * requires being signed in as the address it was sent to. That email match is the
     * verification half of the flow, so a leaked link on its own hands over nothing.
     */
    public function showTransfer(Request $request, $token)
    {
        $transfer = RoleTransfer::where('token', $token)->with(['role', 'fromUser'])->first();

        if (! $transfer || ! $transfer->role || $transfer->role->is_deleted) {
            return view('role/transfer-accept', ['transfer' => null, 'state' => 'missing']);
        }

        $user = auth()->user();

        if (! $transfer->isOpen()) {
            // An owner re-reading their own accepted offer should see that it went through,
            // not a bare "unavailable".
            $state = $transfer->status === 'accepted' ? 'accepted' : 'closed';

            return view('role/transfer-accept', ['transfer' => $transfer, 'state' => $state]);
        }

        if (! $user) {
            // Same pending-action shape as pending_follow / pending_request: park the token
            // in the session, send them to the app host to sign in or register, and
            // HomeController::home() brings them straight back here afterwards. The marker
            // also keeps a brand-new account out of the "create your first schedule"
            // chooser, which would otherwise swallow them (post_signup_redirect_url).
            session(['pending_transfer' => $transfer->token]);

            return view('role/transfer-accept', [
                'transfer' => $transfer,
                'state' => 'guest',
                'signInUrl' => app_url(route('login', [], false)),
                'signUpUrl' => app_url(route('sign_up', ['email' => base64_encode($transfer->to_email)], false)),
            ]);
        }

        // Signed in and past the guest branch: the marker has done its job. Leaving it set
        // would bounce them back here from the dashboard on their next visit.
        session()->forget('pending_transfer');

        if (! $transfer->isFor($user)) {
            return view('role/transfer-accept', ['transfer' => $transfer, 'state' => 'wrong_account']);
        }

        if ($transfer->role->user_id == $user->id) {
            return view('role/transfer-accept', ['transfer' => $transfer, 'state' => 'accepted']);
        }

        return view('role/transfer-accept', ['transfer' => $transfer, 'state' => 'ready']);
    }

    public function acceptTransfer(Request $request, $token)
    {
        $transfer = RoleTransfer::where('token', $token)->first();

        if (! $transfer || ! $transfer->isOpen() || ! $transfer->isFor($request->user())) {
            return redirect(route('home'))->with('error', __('messages.schedule_transfer_unavailable'));
        }

        try {
            $accepted = app(ScheduleTransferService::class)->accept($transfer, $request->user());
        } catch (QueryException $e) {
            // A deadlock (or any DB failure) on a money-adjacent write must not reach the
            // user as a 500 with no idea whether ownership moved. The transaction rolled
            // back, so the offer is still open and retrying is safe.
            report($e);

            return redirect(route('home'))->with('error', __('messages.schedule_transfer_failed'));
        } catch (\Exception $e) {
            // Most likely Stripe refusing to cancel the previous owner's subscription,
            // which cancelSubscription() deliberately does not swallow: we must not take
            // the schedule away from someone we are still charging.
            report($e);

            return redirect(route('home'))->with('error', __('messages.schedule_transfer_failed'));
        }

        if (! $accepted) {
            return redirect(route('home'))->with('error', __('messages.schedule_transfer_unavailable'));
        }

        $role = $transfer->refresh()->role;

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))
            ->with('message', __('messages.schedule_transfer_accepted', ['name' => $role->name]));
    }

    public function declineTransfer(Request $request, $token)
    {
        $transfer = RoleTransfer::where('token', $token)->first();

        if (! $transfer || ! $transfer->isOpen() || ! $transfer->isFor($request->user())) {
            return redirect(route('home'))->with('error', __('messages.schedule_transfer_unavailable'));
        }

        app(ScheduleTransferService::class)->decline($transfer, $request->user());

        return redirect(route('home'))->with('message', __('messages.schedule_transfer_declined'));
    }

    public function following()
    {
        $user = auth()->user();
        $filter = strtolower(request()->filter);
        $sortBy = request()->get('sort_by', 'name');
        $sortDir = request()->get('sort_dir', 'asc');

        // Whitelist allowed sort columns
        $allowedSortColumns = ['name', 'type', 'email', 'phone', 'website'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'name';
        }
        $sortDir = strtolower($sortDir) === 'desc' ? 'desc' : 'asc';

        $roleIds = $user->following()->pluck('roles.id');
        $query = Role::whereIn('id', $roleIds);

        if ($filter) {
            $query->where(function ($q) use ($filter) {
                $q->where('name', 'LIKE', "%{$filter}%")
                    ->orWhere('type', 'LIKE', "%{$filter}%")
                    ->orWhere('email', 'LIKE', "%{$filter}%")
                    ->orWhere('phone', 'LIKE', "%{$filter}%")
                    ->orWhere('website', 'LIKE', "%{$filter}%");
            });
        }

        $roles = $query->orderBy($sortBy, $sortDir)->get();

        // Get member calendar sync status for followed roles
        // Which of these the person may edit, asked once for the list: User::isEditor() is a query,
        // and the table asked it on every row. Same rule: an owner or admin place, while the plan
        // allows a team (planAllowsTeamAccess() reads subscription('default'), hence the eager load).
        $editableRoleIds = $user->editor()->whereIn('roles.id', $roleIds)->with('subscriptions')->get()
            ->filter(fn ($role) => $user->planAllowsTeamAccess($role))
            ->pluck('id')->all();

        $memberSyncCalendarIds = RoleUser::where('user_id', $user->id)
            ->whereIn('role_id', $roleIds)
            ->whereNotNull('google_calendar_id')
            ->pluck('google_calendar_id', 'role_id');

        // Possible duplicate venues, counted from exactly what the merge page this banner links
        // to will offer - so the number cannot disagree with the page, and "Not duplicates"
        // there actually silences it here. Not scoped to followed venues: duplicates land at
        // whatever level the flow that created them used.
        //
        // Only when the banner can actually render: the view hides it while a filter is set, and
        // the ajax branch returns the table partial, which has no banner. The filter box types
        // straight into that ajax branch, so without this the scan ran on every keystroke.
        $duplicateVenueCount = 0;
        $duplicateParticipantCount = 0;
        if (! request()->ajax() && ! $filter) {
            $duplicates = $this->userDuplicateGroupsByType($user, ['venue', 'talent']);
            foreach ($duplicates['venue'] as $group) {
                $duplicateVenueCount += count($group);
            }
            foreach ($duplicates['talent'] as $group) {
                $duplicateParticipantCount += count($group);
            }
        }

        $data = [
            'roles' => $roles,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'memberSyncCalendarIds' => $memberSyncCalendarIds,
            'editableRoleIds' => $editableRoleIds,
            'duplicateVenueCount' => $duplicateVenueCount,
            'duplicateParticipantCount' => $duplicateParticipantCount,
        ];

        if (request()->ajax()) {
            return view('role/following_table', $data);
        }

        // The page a confirmed subscriber lands on after setting a password, and the one place in
        // the portal that is theirs: the offer to start a schedule of their own, for anybody who has
        // no place on one. Same rule as gettingStarted()'s bounce.
        $data['offerSchedule'] = ! is_demo_mode() && ! $user->member()->exists();

        return view('role/index', $data);
    }

    public function create($type)
    {
        restore_pending_action();

        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (config('app.hosted') && auth()->user()->owner()->count() >= 50) {
            return redirect()->route('home')->with('error', __('messages.schedule_limit'));
        }

        // Onboarding funnel stage 4 ("reached the new-schedule step"). First-touch stamp.
        // Base query builder + whereNull writes at most once and does not bump users.updated_at
        // (which the admin active-users metric keys off).
        DB::table('users')
            ->where('id', auth()->id())
            ->whereNull('schedule_form_viewed_at')
            ->update(['schedule_form_viewed_at' => now()]);

        $firstSchedule = ! auth()->user()->owner()->exists();

        // The schedule they are setting up, kept on the account so the onboarding email can send
        // them back to this form rather than to the type chooser, and so the claimed name survives
        // /login (which clears the session copy). The latest pick wins; a name is never replaced
        // by an absent one. Same base-query write as above, for the same updated_at reason.
        if ($firstSchedule) {
            DB::table('users')
                ->where('id', auth()->id())
                ->update(array_filter([
                    'pending_schedule_type' => $type,
                    'pending_schedule_name' => pending_schedule_from_session()['pending_schedule_name'],
                ]));
        }

        $role = new Role;
        $role->type = $type;
        $role->require_account = $type === 'curator';
        // Match the roles.event_layout column default. Without this the form's radio falls back to
        // eventLayout()'s null default of 'calendar' and store()'s fill() persists that, so no
        // schedule created through the UI ever got the list layout the column default asks for.
        // Set here rather than in eventLayout(), whose fallback also serves existing rows.
        $role->event_layout = 'list';
        // Match the roles.announce_new_events column default, for exactly the reason above.
        // The Notifications tab is not gated on $role->exists, so its <x-toggle> renders on this
        // page too - and a toggle reading a null attribute paints OFF while still submitting its
        // companion hidden input at 0. store()'s fill() then persists that over the column's
        // default(true), so no schedule created through the UI would ever announce a new event,
        // silently breaking the promise the subscribe panel makes to every guest who signs up.
        $role->announce_new_events = true;
        // Same again for roles.show_subscribe_panel (Engagement > Mailing list, also rendered here), or
        // every schedule made through the UI would start with its sign-up panel hidden. Its
        // sibling show_event_interest defaults to false, which is what a missing attribute paints.
        $role->show_subscribe_panel = true;
        // And for roles.show_sponsors: its switch is drawn only once a sponsor exists, but a model
        // that reads as off would hide the first sponsor a new schedule adds.
        $role->show_sponsors = true;
        $role->font_family = 'Roboto';
        $role->font_color = '#ffffff';
        // A new schedule's page is an Aurora, on a random palette whose accent the buttons take,
        // so the two match (Aurora::randomStart()). The gradient and the built-in picture are
        // still chosen, so switching the type later lands on something. role/partials/create-form
        // carries all of these, the accent included, as hidden fields.
        $auroraStart = Aurora::randomStart();
        $role->accent_color = $auroraStart['accent'];
        $role->background = 'aurora';
        $role->setRelation('auroraSetting', new AuroraSetting(['palette' => $auroraStart['palette'], 'colors' => null, 'seed' => $auroraStart['seed'], 'motion' => true]));
        $role->background_color = '#888888';
        $role->background_colors = ColorUtils::randomGradient();
        $role->background_image = ColorUtils::randomBackgroundImage();
        $role->background_rotation = rand(0, 359);
        $role->timezone = auth()->user()->timezone;
        $role->language_code = auth()->user()->language_code;
        $role->use_24_hour_time = auth()->user()->use_24_hour_time;

        if (config('app.is_testing')) {
            $role->plan_type = 'enterprise';
            $role->plan_expires = '2099-01-01';
        }

        if (auth()->user()->phone && auth()->user()->hasVerifiedPhone()) {
            $role->phone = auth()->user()->phone;
        }

        if ($role->type == 'talent') {
            $role->name = auth()->user()->name;
        }

        // The name typed into the homepage's "your-name.eventschedule.com" box, carried through
        // sign-up by RegisteredUserController::create(): "blue-room" is shown as "Blue Room", and
        // store() turns it back into the blue-room subdomain while the name is left as is. Read,
        // not pulled, so going back to the type chooser keeps it; only a FIRST schedule gets it,
        // and the first visit here after one exists discards it.
        //
        // When the session copy is gone (they logged in again, or came back from an onboarding
        // email in another browser), the one kept on the account stands in for it.
        if (session()->has('signup_schedule_name')) {
            if (! $firstSchedule) {
                session()->forget('signup_schedule_name');
            } else {
                $role->name = Str::headline(session('signup_schedule_name'));
            }
        } elseif ($firstSchedule && auth()->user()->pending_schedule_name) {
            $role->name = Str::headline(auth()->user()->pending_schedule_name);
        }

        // Header images
        $headers = file_get_contents(base_path('storage/headers.json'));
        $headers = json_decode($headers);

        $headerOptions = [];
        foreach ($headers as $header) {
            $headerOptions[$header->name] = str_replace('_', ' ', $header->name);
        }

        asort($headerOptions);

        $headerOptions = [
            '' => __('messages.custom'),
        ] + $headerOptions;

        // Background images
        $backgrounds = file_get_contents(base_path('storage/backgrounds.json'));
        $backgrounds = json_decode($backgrounds);

        $backgroundOptions = [];
        foreach ($backgrounds as $background) {
            $backgroundOptions[$background->name] = str_replace('_', ' ', $background->name);
        }

        asort($backgroundOptions);

        $backgroundOptions = [
            '' => __('messages.custom'),
        ] + $backgroundOptions;

        // Background gradients
        $gradients = file_get_contents(base_path('storage/gradients.json'));
        $gradients = json_decode($gradients);

        $gradientOptions = [];
        foreach ($gradients as $gradient) {
            $gradientOptions[implode(', ', $gradient->colors)] = $gradient->name;
        }

        asort($gradientOptions);

        $gradientOptions = [
            '' => __('messages.custom'),
        ] + $gradientOptions;

        $fonts = file_get_contents(base_path('storage/fonts.json'));
        $fonts = json_decode($fonts);

        $data = [
            'role' => $role,
            'user' => auth()->user(),
            'title' => __('messages.new_schedule'),
            'gradients' => $gradientOptions,
            'backgrounds' => $backgroundOptions,
            'headers' => $headerOptions,
            'fonts' => $fonts,
            // The links section is gated on $role->exists so this is never read here, but the
            // view must not depend on that gate staying put.
            'socialClickTotals' => [],
        ];

        // A first-run form, not the 9,680-line settings page. See role/create.blade.php for why
        // the hidden inputs it carries are load-bearing; $data is unchanged so the two views stay
        // interchangeable if this is ever reverted.
        return view('role/create', $data);
    }

    public function store(RoleCreateRequest $request): RedirectResponse
    {
        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();

        if (config('app.hosted') && $user->owner()->count() >= 50) {
            return redirect()->back()->with('error', __('messages.schedule_limit'));
        }

        $role = new Role;
        // Not the columns only the server writes: see SERVER_OWNED_FIELDS. Nor two lists that are
        // fillable and that update() rebuilds for itself. No form posts sponsor_logos: a file name
        // stored from the request is deleted as an orphan the next time the schedule is saved or
        // removed, and it can be the name of another schedule's logo. The default curators are
        // held, below, to the ones the picker offered the person making the schedule.
        // A custom domain is set on the schedule's own form, where the plan and the address are checked.
        $role->fill($request->except([...self::SERVER_OWNED_FIELDS, 'sponsor_logos', 'default_curator_ids', 'custom_domain', 'custom_domain_mode']));
        $this->applyListWording($role, $request);
        // sync_direction is fillable: hold it to what the person's Google connection may do.
        $role->sync_direction = self::googleDirectionFor($request->user(), $request->input('sync_direction'));

        // The "offer a second language" toggle maps onto the target column: when it is off (or the
        // submitted target is blank), the target equals the authored language = "no translation".
        // Mirrors update(); without it the create form's <select> submits a bogus first option.
        // Fall back to 'en' so a request that also omits language_code can't null this NOT NULL column.
        if (! $request->boolean('translation_enabled') || ! $role->translation_language_code) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }

        $role->subdomain = Role::generateSubdomain($request->name);

        // The address the homepage's claim box promised ("blue-room.eventschedule.com"), while the
        // name still spells it. generateSubdomain() hands out the shortest free prefix, so "Blue
        // Room" would get "blue" - not what the visitor typed. Compared as slugs, not as the exact
        // prefill: create() can only guess the casing and punctuation ("Dj Mc", "Oreillys Bar"),
        // and fixing that ("DJ MC", "O'Reilly's Bar") is the likeliest edit anyone makes - it must
        // not cost them the address, while a real rename ("Green Hall") does drop the claim. A
        // claim that is taken, reserved or too short keeps the generated one.
        //
        // The copy kept on the account (users.pending_schedule_name) stands in when the session one
        // is gone, but only for a FIRST schedule, checked here before the owner pivot below exists.
        // The session copy is safe without that check because create() drops it for an existing
        // owner; the column is not dropped until a first schedule is saved, so without the guard a
        // second schedule that happened to share the name would inherit the address.
        $firstSchedule = ! $user->owner()->exists();
        $claimed = session('signup_schedule_name') ?? ($firstSchedule ? $user->pending_schedule_name : null);
        if (is_string($claimed)
            && Str::slug((string) $request->name) === $claimed
            && Role::isCleanSubdomain($claimed)
            && ! Role::where('subdomain', $claimed)->exists()) {
            $role->subdomain = $claimed;
        }

        $role->user_id = $user->id;

        if (! config('app.hosted')) {
            $role->email_verified_at = now();
            if ($role->phone) {
                $role->phone_verified_at = now();
            }
        } elseif ($role->email == $user->email) {
            $role->email_verified_at = $user->email_verified_at;
        }

        if (config('app.hosted') && $role->phone && $user->phone === $role->phone && $user->hasVerifiedPhone()) {
            $role->phone_verified_at = now();
        }

        // As in update(): "Custom" is an empty select with two colours beside it, and the short
        // form a first schedule is made on shows none of the three. It used to store ", ".
        if (! $request->background_colors && ($request->has('background_colors') || $request->has('custom_color1'))) {
            $role->background_colors = $request->custom_color1.', '.$request->custom_color2;
        }

        // The curators a new schedule sends its events to: only ones the picker offered this
        // person, and none for a curator schedule, as update() holds them. A posted id was stored
        // as it came, and every new event then went to that curator as a request.
        if ($request->has('default_curator_ids') && ! $role->isCurator()) {
            $offeredCuratorIds = $user->allCurators()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $chosenCuratorIds = array_values(array_intersect(
                array_unique(array_filter(array_map('intval', (array) $request->input('default_curator_ids', [])))),
                $offeredCuratorIds
            ));
            $role->default_curator_ids = $chosenCuratorIds ?: null;
        }

        if ($request->has('import_urls') || $request->has('import_cities')) {
            $importConfig = $role->import_config;
            $importUrls = array_map('strtolower', array_filter(array_map('trim', $request->input('import_urls', []))));
            foreach ($importUrls as $importUrl) {
                if (! UrlUtils::isUrlSafe($importUrl)) {
                    return redirect()->back()->withInput()->withErrors(['import_urls' => __('messages.invalid_url')]);
                }
            }
            $importConfig['urls'] = $importUrls;
            $importConfig['cities'] = array_map('strtolower', array_filter(array_map('trim', $request->input('import_cities', []))));
            $role->import_config = $importConfig;
        }

        // The new-schedule page renders both of these sections too, so saving has to read them
        // here as well as in update() - the import toggles used to be dropped on create.
        $this->applyImportFormFields($request, $role);
        $this->applyBookingFormConfig($request, $role);

        if (config('app.is_testing')) {
            $role->plan_type = 'enterprise';
            $role->plan_expires = '2099-01-01';
        }

        $role->save();

        // Attach owner with calendar ID before handling sync
        $user->roles()->attach($role->id, [
            'created_at' => now(),
            'level' => 'owner',
            'google_calendar_id' => $request->input('google_calendar_id'),
            'microsoft_calendar_id' => $request->input('microsoft_calendar_id'),
        ]);

        AuditService::log(AuditService::SCHEDULE_CREATE, $user->id, 'Role', $role->id, null, null, $role->name);

        // The schedule they were setting up now exists. Base query, so updated_at is untouched.
        if ($firstSchedule && ($user->pending_schedule_type || $user->pending_schedule_name)) {
            DB::table('users')->where('id', $user->id)->update([
                'pending_schedule_type' => null,
                'pending_schedule_name' => null,
            ]);
        }

        // A first own schedule saved here is what starts the setup guide, and the only thing
        // that does. Not in the guest-submit flow: that visitor came to send an event to
        // somebody else's schedule, and keeps the step band that flow has always shown.
        if ($firstSchedule && ! session('pending_request')) {
            SetupGuide::start($user, $role);
        }

        // Handle sync direction and calendar setup for new role
        $syncDirection = self::googleDirectionFor($request->user(), $request->input('sync_direction'));
        $calendarId = $request->input('google_calendar_id');
        if ($syncDirection || $calendarId) {
            $this->handleSyncAndCalendarChanges($role, $syncDirection, null, $calendarId, null);
        }

        // Handle Outlook / Microsoft sync direction and calendar setup for new role
        $microsoftSyncDirection = $request->input('microsoft_sync_direction');
        $microsoftCalendarId = $request->input('microsoft_calendar_id');
        if ($microsoftSyncDirection || $microsoftCalendarId) {
            $this->handleMicrosoftSyncAndCalendarChanges($role, $microsoftSyncDirection, null, $microsoftCalendarId, null);
        }

        // Save groups
        if ($request->has('groups')) {
            $groupsData = $request->input('groups', []);
            $groupNames = [];

            // Collect all group names for translation if needed
            foreach ($groupsData as $groupData) {
                if (! empty($groupData['name'])) {
                    $groupNames[] = $groupData['name'];
                }
            }

            // Translate names if role is not in English
            $translations = [];
            if (! empty($groupNames) && $role->language_code !== $role->translation_language_code) {
                try {
                    $translations = GeminiUtils::translateGroupNames($groupNames, $role->language_code, $role->translation_language_code);
                } catch (\Exception $e) {
                    \Log::error('Failed to translate group names: '.$e->getMessage());
                    // Continue without translations if API fails
                }
            }

            // Create groups with translations
            foreach ($groupsData as $groupData) {
                if (! empty($groupData['name'])) {
                    $groupCreateData = ['name' => $groupData['name']];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $groupCreateData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $groupCreateData['name_en'] = $translations[$groupData['name']];
                    }

                    // Prefers the English name, then the original, then romanizes - never "".
                    $groupCreateData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $groupCreateData['name_en'] ?? null
                    );

                    $role->groups()->create($groupCreateData);
                }
            }
        }

        if (! $user->default_role_id) {
            $user->default_role_id = $role->id;
            $user->save();
        }

        if ($request->hasFile('profile_image')) {
            $file = $request->file('profile_image');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['profile_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('profile_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->profile_image_url = $filename;

            $role->save();
        }

        if ($request->hasFile('header_image')) {
            $file = $request->file('header_image');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['header_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('header_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->header_image_url = $filename;

            $role->save();
        }

        if ($role->background == 'image' && $request->background_image) {
            $role->background_image = $request->background_image;
            $role->save();
        } elseif ($role->background == 'image' && $request->hasFile('background_image_url')) {
            $file = $request->file('background_image_url');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['background_image_url' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('background_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->background_image_url = $filename;

            $role->save();
        }

        // Aurora's own settings, which live beside the schedule (aurora_settings) and need its id.
        // The first-schedule form posts a random palette and arrangement as hidden fields
        // (role/partials/create-form); the full form posts what its Background row shows.
        if ($request->boolean('aurora_submitted')) {
            Aurora::saveFromRequest($role, $request);
        }

        if (! $role->email_verified_at) {
            $role->sendEmailVerificationNotification();
        }

        $message = __('messages.created_schedule');

        // "Running a market, fair or expo?": the map is made now and the schedule opens on its
        // Vendor map tab, where "When is the market?" makes the market's event.
        $vendorMapKind = $request->input('vendor_map');
        if (in_array($vendorMapKind, VendorMapKinds::KINDS, true) && $role->isVenue()) {
            return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'vendor-map']).'?kind='.$vendorMapKind)
                ->with('message', $message);
        }

        // On to the event form: for a pending request as before, and now also for a first
        // schedule. A schedule with nothing in it is not what anybody came for, and 91% of the
        // people who ever create one do it within an hour of signing up - so the next step has to
        // be in front of them while they are still here, rather than behind a dashboard.
        //
        // owner() has just gained this schedule, so a count of one means it is their first.
        $isFirstSchedule = $user->owner()->count() === 1;

        if (session('pending_request') || $isFirstSchedule) {
            // Somebody who came to sell lands on the form's Tickets tab, where create() has
            // already chosen Sell tickets for a first event (the seller fast lane). The fragment
            // is the form's own way of opening a tab (resolveEventSectionHash()).
            $sellerLane = $isFirstSchedule && ! session('pending_request') && $user->arrivedToSell();
            $redirect = redirect(route('event.create', ['subdomain' => $role->subdomain]).($sellerLane ? '#section-tickets' : ''))
                ->with('message', $message);

            // The flash tells EventController::create() not to stamp event_form_viewed_at for a
            // visit it did not choose. Without it, sending every new organizer to the event form
            // makes the funnel's reached_event stage identical to saved_schedule by construction.
            //
            // Only for the FIRST-SCHEDULE redirect. The pending_request one predates this change
            // and has always stamped; suppressing it too would move a number for a reason nothing
            // in this commit is about.
            // Both conditions, because a guest-submit visitor who signs up and then creates a
            // schedule has BOTH flags set - that is the common shape of the pending_request path -
            // so guarding on $isFirstSchedule alone suppressed the stamp for them too, which is
            // exactly what the comment above says it does not do.
            if ($isFirstSchedule && ! session('pending_request')) {
                $redirect->with('onboarding_event_redirect', true);
            }

            return $redirect;
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))->with('message', $message);
    }

    public function edit($subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::with('groups')->subdomain($subdomain)->firstOrFail();

        // Header images
        $headers = file_get_contents(base_path('storage/headers.json'));
        $headers = json_decode($headers);

        $headerOptions = [];
        foreach ($headers as $header) {
            $headerOptions[$header->name] = str_replace('_', ' ', $header->name);
        }

        asort($headerOptions);

        $headerOptions = [
            '' => __('messages.custom'),
        ] + $headerOptions;

        // Background images
        $backgrounds = file_get_contents(base_path('storage/backgrounds.json'));
        $backgrounds = json_decode($backgrounds);

        $backgroundOptions = [];
        foreach ($backgrounds as $background) {
            $backgroundOptions[$background->name] = str_replace('_', ' ', $background->name);
        }

        asort($backgroundOptions);

        $backgroundOptions = [
            '' => __('messages.custom'),
        ] + $backgroundOptions;

        // Background gradients
        $gradients = file_get_contents(base_path('storage/gradients.json'));
        $gradients = json_decode($gradients);

        $gradientOptions = [];
        foreach ($gradients as $gradient) {
            $gradientOptions[implode(', ', $gradient->colors)] = $gradient->name;
        }

        asort($gradientOptions);

        $gradientOptions = [
            '' => __('messages.custom'),
        ] + $gradientOptions;

        $fonts = file_get_contents(base_path('storage/fonts.json'));
        $fonts = json_decode($fonts);

        $approvedSubdomainNames = [];
        if ($role->approved_subdomains) {
            $approvedSubdomainNames = Role::whereIn('subdomain', $role->approved_subdomains)
                ->pluck('name', 'subdomain')
                ->toArray();
        }

        $availableCurators = collect();
        if (! $role->isCurator()) {
            $availableCurators = auth()->user()->allCurators();
        }

        // Event sources: the talent/venue schedules this curator pulls events from.
        $sourceSchedules = collect();
        $suggestedSources = collect();
        $sourceEventCounts = [];
        if ($role->exists && $role->isCurator()) {
            $sourceSchedules = $role->sources()
                ->with('sourceRole')
                ->get()
                ->filter(fn ($source) => $source->sourceRole !== null)
                ->sortBy(fn ($source) => $source->sourceRole->name)
                ->values();

            // How many of each source's events are on this curator's calendar right now.
            //
            // Coverage, not provenance: filtering on is_auto_sourced here would read zero for a
            // venue that already fans its events across through default_curator_ids and is ALSO
            // listed as a source, because linkMissing() never overwrites the row the push side
            // wrote first, so no auto-sourced row is ever created. A working source reporting
            // "none" is worse than showing no number at all.
            //
            // er.is_accepted drops an event the curator removed by hand - that leaves an
            // is_accepted = false tombstone which unlinkStale() deliberately keeps - and
            // src.is_accepted stops a source that has not accepted the event onto its own
            // schedule from taking credit for it.
            //
            // event_role records no provenance, so an event covered by two sources counts under
            // both and these do not sum to the curator's event total.
            if ($sourceSchedules->isNotEmpty()) {
                $landed = DB::table('event_role as src')
                    ->join('event_role as er', function ($join) use ($role) {
                        $join->on('er.event_id', '=', 'src.event_id')
                            ->where('er.role_id', '=', $role->id)
                            ->where('er.is_accepted', '=', true);
                    })
                    ->whereIn('src.role_id', $sourceSchedules->pluck('source_role_id')->all())
                    ->where('src.is_accepted', true)
                    ->groupBy('src.role_id')
                    ->select('src.role_id', DB::raw('COUNT(DISTINCT src.event_id) as event_count'))
                    ->pluck('event_count', 'src.role_id');

                // Keyed by subdomain: that is all the view's row list carries, since it can be
                // rebuilt from old() input after a failed save.
                $sourceEventCounts = $sourceSchedules
                    ->mapWithKeys(fn ($source) => [
                        $source->sourceRole->subdomain => (int) ($landed[$source->source_role_id] ?? 0),
                    ])
                    ->all();
            }

            // Schedules this curator has already shared events with, minus the ones it
            // already pulls from. Same event_role self-join the AI import venue list uses.
            $alreadySourced = $sourceSchedules->pluck('source_role_id')->all();
            $connectedIds = $role->connectedRoleIds('venue')
                ->merge($role->connectedRoleIds('talent'))
                ->reject(fn ($id) => in_array($id, $alreadySourced));

            // The twelve it shares the most events with, and never one with no name: ordered by
            // name, the nameless placeholders a calendar import leaves (a random subdomain and a
            // null name) sorted first and filled every slot with an empty "+" (a curator with 410
            // connected schedules, 19 of them nameless, 2026-11-22). Those are named after their
            // address now, and withOwnName() still leaves them out.
            if ($connectedIds->isNotEmpty()) {
                $shared = DB::table('event_role as mine')
                    ->join('event_role as theirs', 'theirs.event_id', '=', 'mine.event_id')
                    ->where('mine.role_id', $role->id)
                    ->whereIn('theirs.role_id', $connectedIds)
                    ->groupBy('theirs.role_id')
                    ->selectRaw('theirs.role_id, COUNT(DISTINCT mine.event_id) AS n')
                    ->pluck('n', 'theirs.role_id');

                $suggestedSources = Role::whereIn('id', $connectedIds)
                    ->withOwnName()
                    ->get(['id', 'subdomain', 'name'])
                    ->sortBy([fn ($a, $b) => ($shared[$b->id] ?? 0) <=> ($shared[$a->id] ?? 0), fn ($a, $b) => strcmp($a->name, $b->name)])
                    ->take(12)
                    ->values();
            }
        }

        $pivot = $role->users()->where('user_id', auth()->id())->first()?->pivot;
        $notificationSettings = array_merge(
            ['new_sale' => false, 'new_request' => true, 'new_fan_content' => false, 'new_feedback' => false, 'new_poll_option' => false, 'installment_due' => true, 'weekly_digest' => true, 'feed' => true],
            json_decode($pivot?->notification_settings ?? '{}', true)
        );

        $eventCategoryCounts = $role->events()
            ->select('category_id', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->pluck('cnt', 'category_id')
            ->all();

        // Merge candidates: other venues the user is an editor of, surfaced
        // when the source venue is mergeable (unclaimed). canMergeRoles also
        // accepts follower-of-unclaimed targets, but the venue-settings picker
        // stays editor-only to keep the list focused on venues the user owns.
        $mergeCandidates = collect();
        $mergeSuggestion = null;
        if ($role->isVenue() && ! $role->isClaimed()) {
            $candidateIds = auth()->user()
                ->editor()
                ->where('roles.id', '!=', $role->id)
                ->where('roles.type', 'venue')
                ->where('roles.is_deleted', false)
                ->pluck('roles.id');

            $mergeCandidates = Role::whereIn('id', $candidateIds)
                ->orderBy('name')
                ->get(['id', 'subdomain', 'name', 'city', 'country_code']);

            $normName = GeminiUtils::normalizeForMatch($role->name);
            $normCity = GeminiUtils::normalizeForMatch($role->city);
            $roleCountry = $role->country_code ? strtolower($role->country_code) : null;

            if ($normName !== '') {
                $mergeSuggestion = $mergeCandidates->first(function ($candidate) use ($normName, $normCity, $roleCountry) {
                    if (GeminiUtils::normalizeForMatch($candidate->name) !== $normName) {
                        return false;
                    }
                    if ($normCity !== '' && GeminiUtils::normalizeForMatch($candidate->city) !== $normCity) {
                        return false;
                    }
                    if ($roleCountry && $candidate->country_code && strtolower($candidate->country_code) !== $roleCountry) {
                        return false;
                    }

                    return true;
                });
            }
        }

        $data = [
            'user' => auth()->user(),
            'role' => $role,
            'title' => __('messages.edit_schedule'),
            'gradients' => $gradientOptions,
            'backgrounds' => $backgroundOptions,
            'headers' => $headerOptions,
            'fonts' => $fonts,
            'approvedSubdomainNames' => $approvedSubdomainNames,
            'availableCurators' => $availableCurators,
            'sourceSchedules' => $sourceSchedules,
            'suggestedSources' => $suggestedSources,
            'sourceEventCounts' => $sourceEventCounts,
            'notificationSettings' => $notificationSettings,
            'notificationEmailSettings' => $role->notificationEmailSettings(),
            'userCalendarId' => $pivot?->google_calendar_id,
            'userMicrosoftCalendarId' => $pivot?->microsoft_calendar_id,
            'event_category_counts' => $eventCategoryCounts,
            'mergeCandidates' => $mergeCandidates,
            'mergeSuggestion' => $mergeSuggestion,
            'socialClickTotals' => $this->socialClickTotals($role),
            'listAnimationPreviewEvents' => $this->listAnimationPreviewEvents($role),
        ];

        return view('role/edit', $data);
    }

    /**
     * Columns of a schedule that only the server writes. They are fillable for the code that sets
     * them by hand, and update() fills from the whole request, which every member who may edit
     * the schedule can post: the state of the custom domain's verification (which is what makes a
     * domain route to the schedule), the notification counters, the credentials of the CalDAV
     * server its events are synced to (CalDAVController takes those from the owner, over https,
     * after testing them), the import list, which is rebuilt from import_urls through a check of
     * each address, and the event graphics settings, which decide who is mailed and how often and
     * are saved by GraphicController::saveSettings() after it has checked them. sponsor_logos and
     * the geocode columns are held elsewhere.
     */
    public const SERVER_OWNED_FIELDS = [
        'custom_domain_host',
        'custom_domain_status',
        'custom_domain_error',
        'last_notified_request_count',
        'last_notified_poll_option_count',
        'caldav_settings',
        'import_config',
        'graphic_settings',
    ];

    /**
     * "Event list wording" (Style, Events; App\Utils\ListWording): how the schedule's list
     * words each event. Kept in graphic_settings, which no fill reaches (SERVER_OWNED_FIELDS), so it
     * is written here, by key, and only from a save whose form carried the field: absent is not
     * "standard". A wording of the list's own is kept when another choice is made, so choosing it
     * again brings it back.
     */
    private function applyListWording(Role $role, Request $request): void
    {
        if (! $request->boolean('list_wording_submitted')) {
            return;
        }

        $mode = $request->input('list_wording');
        $settings = $role->graphic_settings ?? [];
        $settings['list_wording'] = in_array($mode, ListWording::MODES, true) ? $mode : 'standard';
        $settings['list_template'] = mb_substr(str_replace("\r\n", "\n", (string) $request->input('list_template', '')), 0, 2000);
        $role->graphic_settings = $settings;
    }

    public function update(RoleUpdateRequest $request, $subdomain): RedirectResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // Demo mode restrictions - prevent changes to sensitive settings
        if (is_demo_mode()) {
            // Remove sensitive fields from the request
            $request->merge([
                'language_code' => $role->language_code,
                'translation_language_code' => $role->translation_language_code,
                'timezone' => $role->timezone,
                'new_subdomain' => $role->subdomain,
                'custom_domain' => $role->custom_domain,
                'custom_css' => $role->custom_css,
                'google_calendar_id' => RoleUser::where('role_id', $role->id)->where('user_id', $role->user_id)->first()?->google_calendar_id,
                'sync_direction' => $role->sync_direction,
                'caldav_sync_direction' => $role->caldav_sync_direction,
                'email_settings' => null,
                // Adding a source rewrites thousands of event links, which is exactly the
                // kind of change demo mode exists to prevent.
                'source_schedules_submitted' => 0,
            ]);
            // Remove image uploads
            $request->files->remove('profile_image');
            $request->files->remove('header_image');
            $request->files->remove('new_sponsor_logos');
        }

        // A calendar row posts the direction it was drawn with (role/partials/calendar-publish-
        // switch). When that is what is posted, the owner left the radios alone, and a direction
        // that changed since the page was opened (the operator paused reading, a transfer stopped
        // it) stays as it is: a tab left open must not start reading the calendar again.
        foreach (['google' => 'sync_direction', 'microsoft' => 'microsoft_sync_direction', 'caldav' => 'caldav_sync_direction'] as $provider => $field) {
            if ($request->has("{$provider}_direction_rendered") && $request->has($field)
                && (string) $request->input($field) === (string) $request->input("{$provider}_direction_rendered")
                && (string) $role->{$field} !== (string) $request->input("{$provider}_direction_rendered")) {
                $request->merge([$field => $role->{$field}]);
            }
        }

        // Guard custom_css behind Pro plan
        if (! $role->isPro()) {
            $request->merge(['custom_css' => $role->custom_css]);
        }

        // Custom fields and custom labels are Pro too, and each is rebuilt by its own block
        // below, which runs on Pro when the list was on the page (it posts a marker beside
        // itself). Both columns are fillable, so anywhere that block does not run - another plan,
        // or a post without the marker - the posted array used to be kept exactly as it came.
        if (! $role->isPro() || ! $request->has('event_custom_fields_submitted')) {
            $request->merge(['event_custom_fields' => $role->event_custom_fields]);
        }
        if (! $role->isPro() || ! $request->has('custom_labels_submitted')) {
            $request->merge(['custom_labels' => $role->custom_labels]);
        }
        // The same for the two other lists a block below tidies only when its marker says the list
        // was on the page: without the marker the posted array was filled in and kept as it came.
        if (! $request->boolean('approved_subdomains_submitted')) {
            $request->merge(['approved_subdomains' => $role->approved_subdomains]);
        }
        if (! $request->boolean('event_categories_submitted')) {
            $request->merge(['event_categories' => $role->event_categories]);
        }

        // The CalDAV connection belongs to the owner (CalDAVController refuses anyone else), and
        // so does the direction it syncs in: the radios are on the page for every member.
        // The same goes for what a deleted calendar event does here ("delete it too" removes
        // events), which sits beside those radios.
        $isOwner = (int) auth()->id() === (int) $role->user_id;
        if (! $isOwner) {
            $request->merge([
                'caldav_sync_direction' => $role->caldav_sync_direction,
                'calendar_delete_action' => $role->calendar_delete_action,
            ]);
        }

        // A curator schedule's page has no "default curator schedules", and the block further
        // down that checks the posted ids is skipped for one: without this they were stored as
        // posted, and new events were added to whatever they named.
        if ($role->isCurator()) {
            $request->merge(['default_curator_ids' => $role->default_curator_ids]);
        }

        // sponsor_logos is fillable, but no form posts it on any plan: the sponsor block at the end
        // of this method rebuilds it from existing_sponsors, and deletes every logo the rebuilt list
        // drops from the stored one. A posted sponsor_logos was filled and saved before that block
        // ran, so it became the stored list, and any filename in it - another schedule's logo - was
        // deleted as an orphan.
        $request->merge(['sponsor_logos' => $role->sponsor_logos]);

        // Guard sponsor logos behind Pro plan
        if (! $role->isPro()) {
            $request->merge([
                'sponsor_background_color' => $role->sponsor_background_color,
            ]);
            $request->files->remove('new_sponsor_logos');
        }

        // Guard feedback settings behind Pro plan
        if (! $role->isPro()) {
            $request->merge([
                'feedback_enabled' => $role->feedback_enabled,
                'feedback_delay_hours' => $role->feedback_delay_hours,
                'feedback_public' => $role->feedback_public,
            ]);
        }

        // Guard carpool_enabled behind Pro plan
        if (! $role->isPro()) {
            $request->merge(['carpool_enabled' => $role->carpool_enabled]);
        }

        // Guard the Stay22 fields behind the instance-level switch. The fields are only
        // rendered when the operator has enabled the integration, and the save below is
        // fill($request->all()) rather than validated(), so without this a hand-crafted POST
        // could store them on an install that never opted in. Restoring the stored values
        // (rather than nulling them) means an owner's choice survives an operator toggling
        // the integration off and back on.
        if (! Stay22Service::isEnabled()) {
            $request->merge([
                'stay22_enabled' => $role->stay22_enabled,
                'stay22_aid' => $role->stay22_aid,
            ]);
        }

        // Normalize gift card denominations (unique, positive, sorted). The marker says the list
        // was on the page: with every amount taken off nothing else is posted, and the stored
        // list used to stay as it was while the page showed it empty.
        if ($request->has('gift_card_amounts') || $request->boolean('gift_card_amounts_submitted')) {
            $request->merge([
                'gift_card_amounts' => collect($request->input('gift_card_amounts', []))
                    ->map(fn ($amount) => round((float) $amount, 2))
                    ->filter(fn ($amount) => $amount > 0)
                    ->unique()
                    ->sort()
                    ->values()
                    ->all(),
            ]);
        }

        // Guard gift card settings behind Pro plan
        if (! $role->isPro()) {
            $request->merge([
                'gift_cards_enabled' => $role->gift_cards_enabled,
                'gift_card_amounts' => $role->gift_card_amounts,
                'gift_card_currency_code' => $role->gift_card_currency_code,
                'gift_card_valid_days' => $role->gift_card_valid_days,
                'gift_card_payment_method' => $role->gift_card_payment_method,
            ]);
        }

        // Guard banner behind Pro plan
        if (! $role->isPro()) {
            $request->merge([
                'banner_enabled' => $role->banner_enabled,
                'banner_on_event_pages' => $role->banner_on_event_pages,
                'banner_message' => $role->banner_message,
                'banner_message_en' => $role->banner_message_en,
            ]);
        }

        // Guard custom_domain behind Enterprise plan
        if (! $role->isEnterprise()) {
            $request->merge([
                'custom_domain' => $role->custom_domain,
                'custom_domain_mode' => $role->custom_domain_mode,
            ]);
        }

        // Track custom domain changes for DO API
        $oldCustomDomain = $role->custom_domain;
        $oldCustomDomainMode = $role->custom_domain_mode;
        $oldCustomDomainHost = $role->custom_domain_host;
        $oldCustomDomainStatus = $role->custom_domain_status;

        $existingSettings = $role->getEmailSettings();

        // Asked here, before the calendar blocks below, which save as they go: a refusal after
        // them would leave a half-saved form behind.
        if (self::mailServerMovedWithoutPassword($existingSettings, (array) $request->input('email_settings', []))) {
            return redirect()->back()->withInput()->withErrors(['email_settings.password' => __('messages.email_settings_password_again')]);
        }

        // Handle sync_direction and calendar changes and webhook management.
        //
        // The schedule-level Google controls render only for the connected owner, beside a hidden
        // marker. Without that marker, or from anyone but the owner, this save must leave them
        // alone: an absent select used to read as "calendar cleared", which nulled the owner's
        // pivot, and Role::getGoogleCalendarId() then fell back to 'primary' - so the standing
        // sync started pulling the owner's main calendar onto the public schedule.
        $googleSubmitted = $request->has('google_integration_submitted') && $isOwner;
        $oldSyncDirection = $role->sync_direction;
        $newSyncDirection = $googleSubmitted
            ? self::googleDirectionFor($request->user(), $request->input('sync_direction'))
            : $oldSyncDirection;
        $ownerPivot = RoleUser::where('role_id', $role->id)->where('user_id', $role->user_id)->first();
        $oldCalendarId = $ownerPivot?->google_calendar_id;
        // An empty select is its placeholder or a list that had not loaded yet (the options
        // arrive by fetch after the page renders), never a choice, so it cannot clear the id.
        $newCalendarId = $googleSubmitted && $request->filled('google_calendar_id')
            ? $request->input('google_calendar_id')
            : $oldCalendarId;

        // Outlook / Microsoft sync direction + calendar changes. The new direction is read from
        // the model AFTER fill() (below), not the raw request, so a hand-crafted POST that sets
        // the marker but omits the direction radio can't spuriously null it and tear the sub down.
        //
        // Held to the owner and to a calendar that was really chosen, as Google's are above: the
        // select is empty until its list arrives (and after a failed load), so a save made in
        // that moment cleared the owner's calendar, and the marker posted by any other member
        // set it.
        $microsoftSubmitted = $request->has('microsoft_integration_submitted') && $isOwner;
        $oldMicrosoftSyncDirection = $role->microsoft_sync_direction;
        $oldMicrosoftCalendarId = $ownerPivot?->microsoft_calendar_id;
        $newMicrosoftCalendarId = $microsoftSubmitted && $request->filled('microsoft_calendar_id')
            ? $request->input('microsoft_calendar_id')
            : $oldMicrosoftCalendarId;

        // Starting to read a calendar needs one the owner chose. With none, the sync read the
        // account's main calendar (Google's 'primary', Outlook's default), which is how one
        // schedule published somebody's whole work calendar. A sync already reading is left as
        // it is; the row's main-calendar notice speaks to it.
        $startsReading = fn ($old, $new) => in_array($new, ['from', 'both'], true) && ! in_array($old, ['from', 'both'], true);
        if ($googleSubmitted && $startsReading($oldSyncDirection, $newSyncDirection) && ! $newCalendarId) {
            return redirect()->back()->withInput()->withErrors(['google_calendar_id' => __('messages.calendar_sync_choose_calendar')]);
        }
        if ($microsoftSubmitted && $startsReading($oldMicrosoftSyncDirection, $request->input('microsoft_sync_direction')) && ! $newMicrosoftCalendarId) {
            return redirect()->back()->withInput()->withErrors(['microsoft_calendar_id' => __('messages.calendar_sync_choose_calendar')]);
        }
        // Said on the Schedule tab this save lands on: where the events will turn up, as drafts.
        $readingStarted = match (true) {
            $googleSubmitted && $startsReading($oldSyncDirection, $newSyncDirection) => CalendarArrival::GOOGLE,
            $microsoftSubmitted && $startsReading($oldMicrosoftSyncDirection, $request->input('microsoft_sync_direction')) => CalendarArrival::MICROSOFT,
            $isOwner && $startsReading($role->caldav_sync_direction, $request->input('caldav_sync_direction', $role->caldav_sync_direction)) && $role->hasCalDAVSettings() => CalendarArrival::CALDAV,
            default => null,
        };

        // Capture old category state for rename detection.
        $oldEventCategories = $role->event_categories;
        $eventCategoriesSubmitted = $request->boolean('event_categories_submitted');

        // Compared after the save: picking a new event animation earns a "share it" card.
        $oldListAnimation = $role->listAnimation();

        // Read before the fill replaces them with what was posted.
        $storedCuratorIds = $role->default_curator_ids;
        // The same for the custom fields: further down, "is this field new?" and "have its
        // options changed?" are questions about what is SAVED. getOriginal() cannot answer
        // them there either, because a calendar-sync change saves the model on the way.
        $storedCustomFields = (array) $role->event_custom_fields;

        // Not the columns only the server writes (SERVER_OWNED_FIELDS), and not the type: what kind
        // of schedule this is was decided when it was made.
        $role->fill($request->except([...self::SERVER_OWNED_FIELDS, 'type']));
        $this->applyListWording($role, $request);

        // sync_direction is fillable, so undo it when the Google controls were not submitted,
        // and hold it to what the connection may do when they were.
        $role->sync_direction = $googleSubmitted ? $newSyncDirection : $oldSyncDirection;
        if (! $microsoftSubmitted) {
            $role->microsoft_sync_direction = $oldMicrosoftSyncDirection;
        }

        // The "offer a second language" toggle maps onto the target column: when it is off (or the
        // submitted target is blank), the target equals the authored language = "no translation".
        // Skipped in demo mode, where the controls are disabled and frozen to current values above,
        // and on a save that did not carry the toggle at all: absent is not "off", and reading it
        // as off discarded the translations the schedule already had.
        // Fall back to 'en' so a request that also omits language_code can't null this NOT NULL column.
        if (! is_demo_mode() && $request->has('translation_enabled') && ! $request->boolean('translation_enabled')) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }
        if (! $role->translation_language_code) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }

        if ($request->has('youtube_links')) {
            $role->youtube_links = $this->sanitizeLinksJson($request->input('youtube_links'));
        }
        if ($request->has('social_links')) {
            $role->social_links = $this->sanitizeLinksJson($request->input('social_links'), true);
        }
        if ($request->has('payment_links')) {
            $role->payment_links = $this->sanitizeLinksJson($request->input('payment_links'));
        }

        // Logo wall order: hidden input holds encoded role IDs in drag order; it is
        // only populated when the owner actually dragged, so an untouched save
        // leaves the stored order alone.
        if ($request->filled('logo_wall_order')) {
            $orderedIds = collect(json_decode($request->input('logo_wall_order'), true) ?: [])
                ->map(fn ($id) => UrlUtils::decodeId($id))
                ->filter()
                ->values();
            $validIds = $role->logoWallRoles()->pluck('id');
            $role->logo_wall_order = $orderedIds->intersect($validIds)->values()->toJson();
        }

        // Save calendar ID to owner's pivot
        if ($oldCalendarId !== $newCalendarId) {
            $ownerPivot?->update(['google_calendar_id' => $newCalendarId ?: null]);
        }

        // Before the webhook below is made: Google's first ping pulls inside this request, and
        // what it reads in must arrive the way this save says.
        // Only from a page that drew the switch: one opened before it existed posts the row's
        // marker and no switch, which would read as "off" and quietly stop a sync that publishes.
        if ($googleSubmitted && ! is_demo_mode() && $request->has('google_publish_on_arrival')) {
            $this->savePublishOnArrival($role, CalendarArrival::GOOGLE, $newSyncDirection, $oldSyncDirection, $request->boolean('google_publish_on_arrival'), $request->input('google_publish_rendered'));
        }

        // If sync_direction or calendar changed, handle webhook management
        if (($newSyncDirection && $oldSyncDirection !== $newSyncDirection) ||
            ($oldCalendarId !== $newCalendarId)) {
            $this->handleSyncAndCalendarChanges($role, $newSyncDirection, $oldSyncDirection, $newCalendarId, $oldCalendarId);
        }

        // The whole Outlook tab (Teams toggle, calendar select, direction radios) only renders
        // for the connected owner. Gate every Outlook write on the hidden marker so a save that
        // did NOT render the tab (a non-owner editor, or the owner while disconnected) cannot
        // clobber the owner's calendar selection or tear down their Graph subscription with the
        // wrong account's token. NOTE: microsoft_sync_direction is fillable, so when the tab is
        // absent fill() simply leaves it unchanged.
        if ($microsoftSubmitted) {
            $role->microsoft_create_teams_meetings = $request->boolean('microsoft_create_teams_meetings');

            // Read the new direction from the model post-fill (fillable), not the raw request.
            $newMicrosoftSyncDirection = $role->microsoft_sync_direction;

            // Save Outlook calendar ID to owner's pivot
            if ($oldMicrosoftCalendarId !== $newMicrosoftCalendarId) {
                $ownerPivot?->update(['microsoft_calendar_id' => $newMicrosoftCalendarId ?: null]);
            }

            if (! is_demo_mode() && $request->has('microsoft_publish_on_arrival')) {
                $this->savePublishOnArrival($role, CalendarArrival::MICROSOFT, $newMicrosoftSyncDirection, $oldMicrosoftSyncDirection, $request->boolean('microsoft_publish_on_arrival'), $request->input('microsoft_publish_rendered'));
            }

            // Handle subscription management whenever the direction (incl. to "no sync") or the
            // calendar changed. The direction condition must NOT require a truthy new value, or
            // switching to "no sync" would leave the subscription live until it auto-expires.
            if (($oldMicrosoftSyncDirection !== $newMicrosoftSyncDirection) ||
                ($oldMicrosoftCalendarId !== $newMicrosoftCalendarId)) {
                $this->handleMicrosoftSyncAndCalendarChanges($role, $newMicrosoftSyncDirection, $oldMicrosoftSyncDirection, $newMicrosoftCalendarId, $oldMicrosoftCalendarId);
            }
        }

        // CalDAV's direction is a field of this form (its connection is made on the page by
        // CalDAVController); the switch beside it is saved here, behind its own marker.
        if ($isOwner && $request->has('caldav_integration_submitted') && $request->has('caldav_publish_on_arrival') && ! is_demo_mode()) {
            $this->savePublishOnArrival($role, CalendarArrival::CALDAV, $role->caldav_sync_direction, $role->getOriginal('caldav_sync_direction'), $request->boolean('caldav_publish_on_arrival'), $request->input('caldav_publish_rendered'));
        }

        // Only a CHANGE is cleaned, and the outer guard is load-bearing now that cleanSubdomain()
        // applies its reserved list on selfhost too. new_subdomain is rendered on every settings
        // page and posted on every save, so running the list over an ALREADY-STORED reserved value
        // would replace it with a random string - silently renaming a live schedule on a save that
        // never touched the field, breaking every link to it. Grandfathering the stored value is
        // the same call the custom_domain rule in RoleUpdateRequest makes, for the same reason.
        //
        // Compared with the STORED name, not the URL's: the lookup above matches case-blind, so a
        // /Demo-Night/update path would otherwise send an untouched demo-night through
        // cleanSubdomain(), which now rewrites the demo- prefix, and rename the schedule.
        $storedSubdomain = $role->getOriginal('subdomain');

        if ($request->new_subdomain !== $storedSubdomain) {
            $newSubdomain = Role::cleanSubdomain($request->new_subdomain);
            if ($newSubdomain != $storedSubdomain) {
                if (Role::subdomain($newSubdomain)->first()) {
                    return redirect()->back()->withInput()->withErrors(['new_subdomain' => __('messages.subdomain_taken')]);
                }
                $role->subdomain = $newSubdomain;
            }
        }

        // "Custom" is an empty select with two colours beside it. A save that sent none of the
        // three did not show the background at all, and used to store ", " in its place.
        if (! $request->background_colors && ($request->has('background_colors') || $request->has('custom_color1'))) {
            $role->background_colors = $request->custom_color1.', '.$request->custom_color2;
        }

        // The marker says both lists were on the page: with every row removed nothing else is
        // posted, and the last address or city could not be taken off.
        if ($request->has('import_urls') || $request->has('import_cities') || $request->boolean('import_lists_submitted')) {
            $importConfig = $role->import_config;
            $importUrls = array_map('strtolower', array_filter(array_map('trim', $request->input('import_urls', []))));
            foreach ($importUrls as $importUrl) {
                if (! UrlUtils::isUrlSafe($importUrl)) {
                    return redirect()->back()->withInput()->withErrors(['import_urls' => __('messages.invalid_url')]);
                }
            }
            $importConfig['urls'] = $importUrls;
            $importConfig['cities'] = array_map('strtolower', array_filter(array_map('trim', $request->input('import_cities', []))));
            $role->import_config = $importConfig;
        }

        $this->applyImportFormFields($request, $role);
        $this->applyBookingFormConfig($request, $role);

        // Handle event custom fields (Pro feature)
        if ($request->has('event_custom_fields_submitted') && $role->isPro()) {
            $existingCustomFields = $role->event_custom_fields ?? [];
            // A field new to this save never takes a key some event still holds an answer under:
            // CustomFieldUtils::withUnusedKeys() says how that happens and what it would print.
            // "New" is against what was SAVED ($storedCustomFields): the fill() above has put the
            // posted list on the model, so $existingCustomFields is the post itself by now.
            $submittedFields = CustomFieldUtils::withUnusedKeys($role, (array) $request->input('event_custom_fields', []), $storedCustomFields);
            $eventCustomFields = [];
            $fieldsNeedingTranslation = [];

            // Collect indices already used by existing (persisted) fields
            $usedIndices = [];
            foreach ($submittedFields as $fieldKey => $fieldData) {
                if (! empty($fieldData['name'])) {
                    if (isset($existingCustomFields[$fieldKey]['index'])) {
                        $usedIndices[] = $existingCustomFields[$fieldKey]['index'];
                    }
                }
            }

            foreach ($submittedFields as $fieldKey => $fieldData) {
                // Skip fields without a name
                if (empty($fieldData['name'])) {
                    continue;
                }

                // Preserve existing index or assign next available (1-10)
                $fieldIndex = $existingCustomFields[$fieldKey]['index'] ?? null;
                if (! $fieldIndex) {
                    // Try client-submitted index
                    if (! empty($fieldData['index'])) {
                        $submittedIndex = (int) $fieldData['index'];
                        if ($submittedIndex >= 1 && $submittedIndex <= 10 && ! in_array($submittedIndex, $usedIndices)) {
                            $fieldIndex = $submittedIndex;
                            $usedIndices[] = $submittedIndex;
                        }
                    }
                    // Fall back to next available
                    if (! $fieldIndex) {
                        for ($i = 1; $i <= 10; $i++) {
                            if (! in_array($i, $usedIndices)) {
                                $fieldIndex = $i;
                                $usedIndices[] = $i;
                                break;
                            }
                        }
                    }
                }

                $fieldType = $fieldData['type'] ?? 'string';
                // A pattern only makes sense on free text; the other types are already constrained
                // by their own widget, so drop a stale pattern when the type is switched.
                $acceptsRegex = in_array($fieldType, ['string', 'multiline_string'], true);

                $eventCustomFields[$fieldKey] = [
                    'name' => $fieldData['name'],
                    'type' => $fieldType,
                    'required' => ! empty($fieldData['required']),
                    'private' => ! empty($fieldData['private']),
                    // Missing means an older row that predates the checkbox, which has always been
                    // shown on the request form - the editor posts a paired hidden 0 for new rows.
                    'show_on_request' => (bool) ($fieldData['show_on_request'] ?? true),
                    'show_on_event' => ! empty($fieldData['show_on_event']),
                    // "Show as filter". Missing falls back to the type's default (every dropdown and
                    // multiselect was a filter before the flag existed); the editor posts a paired
                    // hidden 0. Stored false for types that cannot filter, whatever was posted.
                    'filter' => in_array($fieldType, Role::FILTERABLE_CUSTOM_FIELD_TYPES, true)
                        && (bool) ($fieldData['filter'] ?? Role::customFieldFilterDefault($fieldType)),
                    'regex' => $acceptsRegex ? trim($fieldData['regex'] ?? '') : '',
                    'regex_hint' => $acceptsRegex ? trim($fieldData['regex_hint'] ?? '') : '',
                    'options' => implode(',', array_map('trim', explode(',', $fieldData['options'] ?? ''))),
                    'ai_prompt' => $fieldData['ai_prompt'] ?? '',
                    'index' => $fieldIndex,
                ];

                // Preserve options_en if dropdown options haven't changed. Against the stored
                // field: read from the post, it was never there to preserve, and every save of
                // the schedule dropped the options' translations until the next translation run.
                $existingField = $storedCustomFields[$fieldKey] ?? null;
                if ($existingField && ! empty($existingField['options_en'])
                    && implode(',', array_map('trim', explode(',', $existingField['options'] ?? ''))) === $eventCustomFields[$fieldKey]['options']) {
                    $eventCustomFields[$fieldKey]['options_en'] = $existingField['options_en'];
                }

                // Handle name_en - preserve manually entered value or check if translation needed
                if (! empty($fieldData['name_en'])) {
                    // User provided a manual English name
                    $eventCustomFields[$fieldKey]['name_en'] = $fieldData['name_en'];
                } elseif ($role->offersTranslation()) {
                    // Check if name changed or name_en is missing
                    $existingField = $existingCustomFields[$fieldKey] ?? null;
                    $existingName = $existingField['name'] ?? null;
                    $existingNameEn = $existingField['name_en'] ?? null;

                    if ($existingNameEn && $existingName === $fieldData['name']) {
                        // Name unchanged, keep existing translation
                        $eventCustomFields[$fieldKey]['name_en'] = $existingNameEn;
                    } else {
                        // Name changed or no translation exists - mark for translation
                        $fieldsNeedingTranslation[$fieldKey] = $fieldData['name'];
                    }
                }
            }

            // Batch translate field names that need translation
            if (! empty($fieldsNeedingTranslation)) {
                $translations = [];
                try {
                    $translations = GeminiUtils::translateCustomFieldNames(
                        array_values($fieldsNeedingTranslation),
                        $role->language_code,
                        $role->translation_language_code,
                        TranslationGlossary::relevant(TranslationGlossary::forRole($role), array_values($fieldsNeedingTranslation))
                    );

                    foreach ($fieldsNeedingTranslation as $fieldKey => $fieldName) {
                        if (isset($translations[$fieldName])) {
                            $eventCustomFields[$fieldKey]['name_en'] = $translations[$fieldName];
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Failed to translate custom field names: '.$e->getMessage());
                    // Continue without translations if API fails
                }

                // Warn user if translation failed
                if (empty($translations)) {
                    session()->flash('warning', __('messages.translation_failed_warning'));
                }
            }

            // De-duplicate indices as a safety net
            $usedIndices = [];
            foreach ($eventCustomFields as $fieldKey => $fieldData) {
                $index = $fieldData['index'] ?? null;
                if ($index && ! in_array($index, $usedIndices)) {
                    $usedIndices[] = $index;
                } elseif ($index) {
                    for ($i = 1; $i <= 10; $i++) {
                        if (! in_array($i, $usedIndices)) {
                            $eventCustomFields[$fieldKey]['index'] = $i;
                            $usedIndices[] = $i;
                            break;
                        }
                    }
                }
            }

            $role->event_custom_fields = ! empty($eventCustomFields) ? $eventCustomFields : null;
        }

        // Handle custom labels (Pro feature)
        if ($request->has('custom_labels_submitted') && $role->isPro()) {
            $submittedLabels = $request->input('custom_labels', []);
            $existingLabels = $role->custom_labels ?? [];
            $validKeys = array_keys(Role::getCustomizableLabels());
            $customLabels = [];

            foreach ($submittedLabels as $key => $labelData) {
                if (! in_array($key, $validKeys) || empty($labelData['value'])) {
                    continue;
                }

                $customLabels[$key] = ['value' => $labelData['value']];

                if (! empty($labelData['value_en'])) {
                    $customLabels[$key]['value_en'] = $labelData['value_en'];
                } elseif ($role->offersTranslation()) {
                    // Preserve existing translation if value unchanged, otherwise null out for re-translation
                    $existingLabel = $existingLabels[$key] ?? null;
                    if ($existingLabel && ($existingLabel['value'] ?? null) === $labelData['value'] && ! empty($existingLabel['value_en'])) {
                        $customLabels[$key]['value_en'] = $existingLabel['value_en'];
                    }
                }
            }

            $role->custom_labels = ! empty($customLabels) ? $customLabels : null;
        }

        // Gated on the sentinel, not on the values: role/edit.blade.php renders this list only for
        // a non-talent schedule, so an unconditional write nulled the column on every talent save.
        // A claim pre-approves the schedules already listing the act (User::preserveExistingListers)
        // and the act's first visit to their own settings page used to throw that away silently.
        if ($request->boolean('approved_subdomains_submitted')) {
            $approvedSubdomains = array_filter(array_map('trim', $request->input('approved_subdomains', [])));
            $role->approved_subdomains = ! empty($approvedSubdomains) ? array_values($approvedSubdomains) : null;
        }

        // Handle default curator schedules
        if ($request->has('default_curator_ids') && ! $role->isCurator()) {
            $curatorIds = array_filter(array_map('intval', $request->input('default_curator_ids', [])));
            $allowedCuratorIds = auth()->user()->allCurators()->pluck('id')->toArray();
            // The picker lists the curators of whoever is saving, so their save decides those and
            // no others: a curator another member chose was never on this page, and its absence
            // from the post used to take it off the schedule. Kept only while some OTHER member
            // can still manage it, though: a curator nobody on the schedule can reach any more
            // (unfollowed, or no longer taking requests) is on nobody's page, so nobody could
            // ever untick it, and every new event would go on being sent there.
            // "Member" here is one who can open this form (an owner or an admin, as edit() and
            // update() ask): someone with view access never sees the picker. And they are only
            // asked about when the schedule holds a curator that is not the saver's own.
            $notOnThisPage = array_diff(array_map('intval', $storedCuratorIds ?? []), $allowedCuratorIds);
            $othersCuratorIds = $notOnThisPage ? $role->members()
                ->wherePivotIn('level', ['owner', 'admin'])
                ->where('users.id', '!=', auth()->id())
                ->get()
                ->flatMap(fn ($member) => $member->allCurators()->pluck('id'))
                ->map(fn ($id) => (int) $id)
                ->all() : [];
            $validCuratorIds = array_values(array_intersect($notOnThisPage, $othersCuratorIds));
            foreach ($curatorIds as $curatorId) {
                if (in_array($curatorId, $allowedCuratorIds) && ! in_array($curatorId, $validCuratorIds)) {
                    $validCuratorIds[] = $curatorId;
                }
            }
            $role->default_curator_ids = ! empty($validCuratorIds) ? $validCuratorIds : null;
        }

        // Auto-verify phone for selfhost, or if it matches the user's verified phone
        if (! config('app.hosted') && $role->phone && $role->isDirty('phone')) {
            $role->phone_verified_at = now();
        }
        $user = auth()->user();
        if (config('app.hosted') && $role->phone && $user->phone === $role->phone && $user->hasVerifiedPhone()) {
            $role->phone_verified_at = now();
        }

        // Handle email settings
        if ($request->filled('email_settings')) {
            $submittedSettings = $request->input('email_settings', []);

            // If password is all bullets, use the old value
            if (isset($submittedSettings['password'])) {
                $passwordValue = trim($submittedSettings['password']);
                if ($passwordValue === '••••••••••' || $passwordValue === str_repeat('•', 10)) {
                    // Use existing password instead
                    if (isset($existingSettings['password'])) {
                        $submittedSettings['password'] = $existingSettings['password'];
                    } else {
                        // No existing password, remove it
                        unset($submittedSettings['password']);
                    }
                }
            }

            // Merge with existing settings to preserve values not being updated
            $emailSettings = array_merge($existingSettings, $submittedSettings);
            $role->setEmailSettings($emailSettings);
        }

        // Normalise event_categories: ensure stable structure, drop legacy `disabled`
        // entries from the v1 phase, sort alphabetically by name, auto-null orphaned default_category_id.
        if ($eventCategoriesSubmitted) {
            $submitted = $request->input('event_categories', []);
            if (! is_array($submitted)) {
                $submitted = [];
            }

            // Belt-and-braces: prevent a submitted custom id (>= 100) from colliding with an id
            // that was previously used under this role but is no longer in the saved JSON. The
            // Blade `data-next-id` is set from `nextCustomCategoryId()` which already considers
            // history, but a stale client tab or hand-crafted POST could still send a colliding id.
            $previousJsonIds = collect($oldEventCategories ?? [])->pluck('id')->filter()->all();
            $historicalCustomIds = Event::where('creator_role_id', $role->id)
                ->where('category_id', '>=', 100)
                ->distinct()
                ->pluck('category_id')
                ->all();
            $reservedIds = array_unique(array_merge($previousJsonIds, $historicalCustomIds));
            $nextSafeId = (int) max([99, ...$reservedIds]) + 1;
            $usedInPayload = [];

            // Lookup of the OLD entries by id, used to preserve `name_en` across saves when the
            // source `name` is unchanged. Skip any legacy `disabled` entries.
            $oldEntriesById = [];
            foreach (($oldEventCategories ?? []) as $old) {
                if (is_array($old) && isset($old['id']) && empty($old['disabled'])) {
                    $oldEntriesById[(int) $old['id']] = $old;
                }
            }

            $normalised = [];
            foreach ($submitted as $entry) {
                if (! is_array($entry) || ! isset($entry['id'], $entry['name'])) {
                    continue;
                }
                // Backward-compat: legacy v1 entries marked disabled are treated as removed.
                if (! empty($entry['disabled'])) {
                    continue;
                }
                $id = (int) $entry['id'];
                $name = trim((string) $entry['name']);
                if ($name === '') {
                    continue;
                }

                // Reassign any custom id that would collide with a historical id not in the payload's
                // previously-saved list, or with another payload entry's id.
                if ($id >= 100 && ! in_array($id, $previousJsonIds, true)) {
                    while (in_array($nextSafeId, $usedInPayload, true) || in_array($nextSafeId, $historicalCustomIds, true)) {
                        $nextSafeId++;
                    }
                    if (in_array($id, $historicalCustomIds, true)) {
                        $id = $nextSafeId;
                        $nextSafeId++;
                    }
                }
                $usedInPayload[] = $id;

                $row = ['id' => $id, 'name' => $name];
                if (array_key_exists('name_en', $entry)) {
                    // Form submitted name_en (possibly empty) — user has explicit control.
                    // Empty = clear so Translate.php regenerates next nightly run.
                    $nameEn = trim((string) $entry['name_en']);
                    if ($nameEn !== '') {
                        $row['name_en'] = $nameEn;
                    }
                } elseif (isset($oldEntriesById[$id]) && ($oldEntriesById[$id]['name'] ?? null) === $name) {
                    // No name_en key submitted (e.g. English-only schedule whose UI hides the field, or API client).
                    // Source name unchanged — preserve the existing English translation.
                    if (! empty($oldEntriesById[$id]['name_en'])) {
                        $row['name_en'] = $oldEntriesById[$id]['name_en'];
                    }
                }
                // else: rename or brand-new with no submitted name_en — leave absent so Translate regenerates it.

                // Color is independent of name_en: an empty/missing color in the submitted payload
                // means the user cleared it, so do NOT inherit from $oldEntriesById.
                $color = trim((string) ($entry['color'] ?? ''));
                if ($color !== '' && preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                    $row['color'] = $color;
                }

                $normalised[] = $row;
            }
            usort($normalised, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $role->event_categories = $normalised ?: null;

            // If the default_category_id is no longer present in the list, auto-null with a flash.
            if ($role->default_category_id) {
                $enabledIds = collect($role->getEventCategories())->pluck('id')->all();
                if (! in_array((int) $role->default_category_id, $enabledIds, true)) {
                    $role->default_category_id = null;
                    session()->flash('warning', __('messages.default_category_disabled_warning'));
                }
            }
        }

        // The shared notification address. Not fillable, so fill() above never touches it: a
        // confirmation can only come from the mailbox's own link. Only the toggles the form posted
        // are written, like the personal ones below, so a greyed-out toggle keeps its value.
        $notificationEmailChanged = false;
        if (! is_demo_mode() && $request->has('notification_email')) {
            $notificationEmailChanged = $role->setNotificationEmail($request->input('notification_email'));

            $notificationEmailSettings = $role->notificationEmailSettings();
            foreach (Role::NOTIFICATION_EMAIL_TYPES as $notificationType) {
                if ($request->has('notification_email_'.$notificationType)) {
                    $notificationEmailSettings[$notificationType] = $request->boolean('notification_email_'.$notificationType);
                }
            }
            $role->notification_email_settings = $notificationEmailSettings;
        }

        $role->save();

        // Details > Translation glossary, a table of its own (roles is at its row limit). Only on a
        // save whose form drew the list: absent is not empty. After the schedule's own save, so a
        // save refused above (a taken subdomain) changes no glossary either, and ahead of the
        // sub-schedule names translated below, which then use it. What a change touches is handed
        // back to the translator (TranslationGlossary::requeue()), on the queue.
        // Only the rows the page showed are its to remove (glossary_seen[]), as with ticket presets:
        // a term added from another tab since stays. A failure here must not stop the rest of
        // this save, which has already begun (the schedule is saved above).
        if (! is_demo_mode() && $request->boolean('glossary_submitted')) {
            try {
                $glossaryChanges = TranslationGlossary::save(
                    $role,
                    (array) $request->input('glossary', []),
                    $request->boolean('glossary_seen_submitted') ? (array) $request->input('glossary_seen', []) : null
                );
                if ($glossaryChanges) {
                    RetranslateGlossaryTerms::dispatch($role, $glossaryChanges);
                }
            } catch (\Throwable $e) {
                report($e);
                session()->flash('error', __('messages.an_error_occurred'));
            }
        }

        // ResolveCustomDomain keeps a custom host's row for ten minutes, subdomain included, and
        // the custom domain block below forgets it only when the host or the mode changes. After a
        // rename (the field is shown in Direct mode when the subdomain is the main address), the
        // domain would route to the old name: a 404, or the schedule of whoever claims it next.
        // After the save, so a request in between cannot cache the old row again.
        if ($role->subdomain !== $storedSubdomain) {
            foreach (array_unique(array_filter([$oldCustomDomainHost, $role->custom_domain_host])) as $host) {
                Cache::forget("custom_domain:{$host}");
            }
        }

        // Tickets > Ticket presets, right after the schedule's own save and before the image
        // checks below can return early. Only from a page that showed the list, and only by whoever
        // may change it (the owner, or an editor while the team does not pick from presets); the
        // switch is the owner's alone and is offered where a schedule can have a team.
        if ($request->has('ticket_presets_submitted') && TicketPresets::mayEdit(auth()->user(), $role)) {
            TicketPresets::saveFromSchedule(
                $role,
                (array) $request->input('ticket_presets', []),
                // What the page showed. None posted (a page opened with no presets, or one from before
                // the list was sent) removes nothing.
                (array) $request->input('ticket_presets_seen', []),
                $request->input('ticket_presets_default_seen'),
            );

            if ($isOwner && TicketPresets::teamSwitchOffered($role)) {
                TicketPresets::setTeamUsesPresets($role, $request->boolean('ticket_presets_team') && TicketPresets::for($role)->isNotEmpty());
            } elseif ($isOwner && ! $request->boolean('ticket_presets_team') && TicketPresets::teamUsesPresets($role)) {
                // A plan that no longer offers the switch (a hosted downgrade) still lets the owner
                // turn it off; never on.
                TicketPresets::setTeamUsesPresets($role, false);
            }
        }

        // A new shared notification address gets its confirmation straight after the save that
        // stored it, before the image checks below can return early: an address saved with no
        // email on its way would sit "waiting for confirmation" for nothing. The result is
        // flashed at the end, in place of the success toast.
        $notificationEmailResult = ($notificationEmailChanged && $role->notification_email)
            ? app(NotificationEmailService::class)->sendVerification($role, auth()->user())
            : null;

        // Bulk-update events.category_name for renames (always — no toggle) and
        // emit audit log entries for adds / renames / removes.
        if ($eventCategoriesSubmitted) {
            $oldMap = [];
            foreach (($oldEventCategories ?? []) as $entry) {
                if (is_array($entry) && isset($entry['id']) && empty($entry['disabled'])) {
                    $oldMap[(int) $entry['id']] = $entry;
                }
            }
            $newMap = [];
            foreach (($role->event_categories ?? []) as $entry) {
                if (is_array($entry) && isset($entry['id'])) {
                    $newMap[(int) $entry['id']] = $entry;
                }
            }

            $renamedEventCount = 0;
            foreach ($newMap as $id => $entry) {
                $old = $oldMap[$id] ?? null;
                $name = $entry['name'] ?? null;
                if (! $old) {
                    AuditService::log('category.added', auth()->id(), 'Role', $role->id, null, ['id' => $id, 'name' => $name]);
                } elseif (($old['name'] ?? null) !== $name) {
                    $renamedEventCount += Event::where('creator_role_id', $role->id)
                        ->where('category_id', $id)
                        ->update(['category_name' => $name]);
                    AuditService::log('category.renamed', auth()->id(), 'Role', $role->id, ['name' => $old['name'] ?? null], ['name' => $name]);
                }
            }
            foreach ($oldMap as $id => $entry) {
                if (! isset($newMap[$id])) {
                    AuditService::log('category.removed', auth()->id(), 'Role', $role->id, ['id' => $id, 'name' => $entry['name'] ?? null], null);
                }
            }

            if ($renamedEventCount > 0) {
                session()->flash('message', __('messages.categories_updated_with_events', ['count' => $renamedEventCount]));
            }
        }

        // Save notification preferences for the current user.
        //
        // Only the keys the request carries. A greyed-out toggle posts nothing at all (<x-toggle>
        // disables its hidden "0" along with the checkbox), so writing all six keys stored every
        // greyed-out preference as OFF on each save, including installment_due, which defaults ON.
        // A key the form did not post keeps its stored value, or stays absent so its default holds.
        $notificationPivot = $role->users()->where('user_id', auth()->id())->first()?->pivot;
        $notificationSettings = json_decode($notificationPivot?->notification_settings ?? '{}', true);
        if (! is_array($notificationSettings)) {
            $notificationSettings = [];
        }
        foreach (['new_sale', 'new_request', 'new_fan_content', 'new_feedback', 'new_poll_option', 'installment_due', 'weekly_digest', 'feed'] as $notificationKey) {
            if ($request->has('notification_'.$notificationKey)) {
                $notificationSettings[$notificationKey] = $request->boolean('notification_'.$notificationKey);
            }
        }
        $role->users()->updateExistingPivot(auth()->id(), [
            'notification_settings' => json_encode((object) $notificationSettings),
        ]);

        // Handle DigitalOcean custom domain provisioning
        $newCustomDomainHost = $role->custom_domain_host;
        $newCustomDomainMode = $role->custom_domain_mode;
        $doService = app(DigitalOceanService::class);

        if ($doService->isConfigured()) {
            try {
                // Remove the old domain from DO if it was direct mode and the domain/mode changed
                $removeHost = ($oldCustomDomainMode === 'direct' && $oldCustomDomainHost &&
                    ($oldCustomDomainHost !== $newCustomDomainHost || $newCustomDomainMode !== 'direct'))
                    ? $oldCustomDomainHost
                    : null;

                // Add the new domain to DO if direct mode
                $addHost = ($newCustomDomainMode === 'direct' && $newCustomDomainHost &&
                    ($oldCustomDomainHost !== $newCustomDomainHost || $oldCustomDomainMode !== 'direct'
                     || $oldCustomDomainStatus === 'failed'))
                    ? $newCustomDomainHost
                    : null;

                // Both sides go in one spec write. Two separate calls would redeploy the App
                // Platform app twice on a single domain change, with the owner's request held open
                // across both of them.
                if ($removeHost || $addHost) {
                    // Clear any stale cache for the new domain (e.g., previously assigned to a different schedule)
                    foreach (array_filter([$removeHost, $addHost]) as $host) {
                        Cache::forget("custom_domain:{$host}");
                    }

                    $success = $doService->syncDomains(
                        $addHost ? [$addHost] : [],
                        $removeHost ? [$removeHost] : [],
                    );

                    if ($addHost) {
                        $role->update([
                            'custom_domain_status' => $success ? 'pending' : 'failed',
                            'custom_domain_error' => $success ? null : $doService->lastError(),
                        ]);
                    } elseif (! $success) {
                        // Remove-only. Nothing above records the outcome in that case, so a
                        // failed removal was silent: the hostname stayed in the DO app spec
                        // while the owner saw a successful save.
                        \Log::error('Custom domain left in the DO app spec after a remove', [
                            'role_id' => $role->id,
                            'hostname' => $removeHost,
                            'error' => $doService->lastError(),
                        ]);
                    }

                    foreach (array_filter([$removeHost, $addHost]) as $host) {
                        Cache::forget("custom_domain:{$host}");
                    }
                }

                // Clear status and cache if switching away from direct mode
                if ($newCustomDomainMode !== 'direct' && $oldCustomDomainMode === 'direct') {
                    $role->update(['custom_domain_status' => null, 'custom_domain_error' => null]);
                    if ($oldCustomDomainHost) {
                        Cache::forget("custom_domain:{$oldCustomDomainHost}");
                    }
                }
            } catch (\Exception $e) {
                \Log::error('Failed to manage custom domain in DO', [
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
                report($e);
                $role->update([
                    'custom_domain_status' => 'failed',
                    'custom_domain_error' => Str::limit($e->getMessage(), 240),
                ]);
                if ($newCustomDomainHost) {
                    Cache::forget("custom_domain:{$newCustomDomainHost}");
                }
            }
        }

        // Sync groups
        $existingGroupIds = $role->groups()->pluck('id')->toArray();
        $submittedGroups = $request->input('groups', []);
        $submittedIds = [];

        // Collect new group names for translation
        $newGroupNames = [];
        foreach ($submittedGroups as $key => $groupData) {
            if (isset($groupData['name']) && $groupData['name'] && ! is_numeric($key) && empty($groupData['name_en'])) {
                $newGroupNames[] = $groupData['name'];
            }
        }

        // Translate new group names if role is not in English
        $translations = [];
        if (! empty($newGroupNames) && $role->language_code !== $role->translation_language_code) {
            try {
                $translations = GeminiUtils::translateGroupNames($newGroupNames, $role->language_code, $role->translation_language_code, TranslationGlossary::relevant(TranslationGlossary::forRole($role), $newGroupNames));
            } catch (\Exception $e) {
                \Log::error('Failed to translate group names: '.$e->getMessage());
                // Continue without translations if API fails
            }
        }

        foreach ($submittedGroups as $key => $groupData) {
            if (isset($groupData['name']) && $groupData['name']) {
                if (is_numeric($key) && in_array($key, $existingGroupIds)) {
                    // Update existing
                    $updateData = [
                        'name' => $groupData['name'],
                        'color' => $groupData['color'] ?? null,
                    ];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $updateData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $updateData['name_en'] = $translations[$groupData['name']];
                    }

                    // A slug the user typed is honoured but still cleaned - it was stored raw
                    // before, so a non-Latin one persisted unusable.
                    $updateData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $updateData['name_en'] ?? null,
                        $groupData['slug'] ?? null,
                        (int) $key
                    );

                    $role->groups()->where('id', $key)->update($updateData);
                    $submittedIds[] = $key;
                } else {
                    // New group
                    $createData = [
                        'name' => $groupData['name'],
                        'color' => $groupData['color'] ?? null,
                    ];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $createData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $createData['name_en'] = $translations[$groupData['name']];
                    }

                    $createData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $createData['name_en'] ?? null,
                        $groupData['slug'] ?? null
                    );

                    $newGroup = $role->groups()->create($createData);
                    $submittedIds[] = $newGroup->id;
                }
            }
        }

        // Delete removed groups, when the list was on the page (it posts groups_submitted beside
        // itself). Absent is not empty: a save that never showed the list used to delete every
        // sub-schedule the schedule had.
        $toDelete = array_diff($existingGroupIds, $submittedIds);
        if (! empty($toDelete) && $request->boolean('groups_submitted')) {
            $role->groups()->whereIn('id', $toDelete)->delete();
        }

        // After the group sync on purpose: a source can be filed under a sub-schedule created
        // in this same save, and role_sources.group_id is ON DELETE SET NULL, so running before
        // the delete above would hand back a group id that is about to disappear.
        $this->saveEventSources($role, $request);

        if ($request->hasFile('profile_image')) {
            $file = $request->file('profile_image');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['profile_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('profile_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->profile_image_url = $filename;

            $role->save();
        }

        if ($request->hasFile('header_image_url')) {
            $file = $request->file('header_image_url');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['header_image_url' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('header_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->header_image_url = $filename;

            $role->save();
        }

        if ($role->background == 'image' && $request->background_image) {
            $role->background_image = $request->background_image;
            $role->save();
        } elseif ($role->background == 'image' && $request->hasFile('background_image_url')) {
            $file = $request->file('background_image_url');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return back()->withErrors(['background_image_url' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp']);
            }

            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('background_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->background_image_url = $filename;

            $role->save();
        }

        // AI-generated images. generateStyle() and generateStyleImage() already wrote the file, and
        // the form posts back its bare name, which is stored and the image it replaces deleted. So
        // it has to be a name this app issued to THIS schedule (AiImageIssuance); any other value
        // is ignored - never stored, and never a reason to delete the current image. The name the
        // column already holds is the same form posted again, and needs nothing.
        $aiImages = [];
        $aiImageRejected = false;
        foreach ([
            'profile' => ['ai_profile_image', 'profile_image', 'profile_image_url'],
            'header' => ['ai_header_image', 'header_image_url', 'header_image_url'],
            'background' => ['ai_background_image', 'background_image_url', 'background_image_url'],
        ] as $slot => [$input, $upload, $column]) {
            $value = $request->input($input);

            if (! $value || $request->hasFile($upload) || $value === ($role->getAttributes()[$column] ?? null)) {
                continue;
            }

            $aiImages[$slot] = AiImageIssuance::accept($slot, $value, $role);
            $aiImageRejected = $aiImageRejected || $aiImages[$slot] === null;
        }

        if (! empty($aiImages['profile'])) {
            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
            $role->profile_image_url = $aiImages['profile'];

            $role->save();
        }

        if (! empty($aiImages['header'])) {
            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
            $role->header_image_url = $aiImages['header'];

            $role->save();
        }

        if (! empty($aiImages['background'])) {
            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
            $role->background_image_url = $aiImages['background'];
            $role->background = 'image';
            $role->background_image = null;

            $role->save();
        }

        // Used up only now that the schedule holds them, so a save that failed before this point
        // can be posted again (AiImageIssuance::consume()).
        AiImageIssuance::consume(...array_values(array_filter($aiImages)));

        // Handle sponsor logos (Pro feature). Only on a save that carries the sponsor list: the
        // block rebuilds the stored list from existing_sponsors and deletes every logo file the
        // rebuilt list drops, so read with a default of '[]' a save from anywhere else - an API
        // client, a form that never drew the Sponsors row - deleted every sponsor and its files.
        if ($role->isPro() && ! is_demo_mode() && $request->has('existing_sponsors')) {
            $oldSponsors = json_decode($role->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
            $oldLogoFiles = array_filter(array_column($oldSponsors, 'logo'));

            // Process existing sponsors (reordered via drag-and-drop). The browser builds this
            // list, so a logo in it is kept only when this schedule already holds it.
            $existingSponsorsJson = $request->input('existing_sponsors', '[]');
            $sponsors = SponsorUtils::keepStoredLogos(json_decode($existingSponsorsJson, true), $oldLogoFiles);

            // Process new sponsor uploads
            $newFiles = $request->file('new_sponsor_logos', []);
            $newNames = $request->input('new_sponsor_names', []);
            $newUrls = $request->input('new_sponsor_urls', []);
            $newTiers = $request->input('new_sponsor_tiers', []);

            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            $maxSponsors = config('app.max_sponsors');

            foreach ($newFiles as $index => $file) {
                if (count($sponsors) >= $maxSponsors) {
                    break;
                }

                $extension = strtolower($file->getClientOriginalExtension());
                if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                    continue;
                }

                $filename = strtolower('sponsor_'.Str::random(32).'.'.$extension);
                $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

                $sponsors[] = [
                    'name' => $newNames[$index] ?? '',
                    'logo' => $filename,
                    'url' => ! empty($newUrls[$index]) ? $newUrls[$index] : null,
                    'tier' => $newTiers[$index] ?? '',
                ];
            }

            $sponsors = array_slice($sponsors, 0, $maxSponsors);

            // Delete orphaned logo files
            $currentLogoFiles = array_filter(array_column($sponsors, 'logo'));
            $orphanedFiles = array_diff($oldLogoFiles, $currentLogoFiles);
            foreach ($orphanedFiles as $orphanedFile) {
                $path = $orphanedFile;
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $role->sponsor_logos = ! empty($sponsors) ? json_encode(array_values($sponsors)) : null;

            // "Hidden" is about sponsors that exist. With none left the switch is no longer drawn
            // (role/edit), so left off it stayed off unseen: the next sponsors an owner added were
            // saved hidden, the row said "2", and nothing on the form said they were not showing.
            if (empty($sponsors)) {
                $role->show_sponsors = true;
            }

            $role->save();
        }

        // The schedule's own gallery (GalleryUtils::sync()): the photos this form uploaded as
        // drafts are committed in the order it posted, and the ones it no longer lists removed.
        $gallery = $request->has('gallery_images')
            ? GalleryUtils::sync($role, null, $request->input('gallery_images'), $request->input('gallery_draft_token'), $request->user(), $request->input('gallery_known_ids'))
            : null;

        AuditService::log(AuditService::SCHEDULE_UPDATE, auth()->id(), 'Role', $role->id, null, null, $role->name);

        $redirect = redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']));

        // First photos published: a panel with a link to see them, as for an event's gallery.
        if ($gallery && $gallery['before'] === 0 && $gallery['after'] > 0) {
            $role->load('galleryImages');
            $redirect->with('gallery_published', [
                'name' => $role->translatedName(),
                'count' => $gallery['after'],
                'is_hidden' => ! $role->getGuestUrl(),
                'thumbs' => $role->galleryImages->take(4)->map(fn ($image) => $image->thumbUrl())->all(),
                'url' => $role->getGuestUrl() ? $role->getGuestUrl().'#gp-gallery' : null,
                'edit_url' => route('role.edit', ['subdomain' => $role->subdomain]).'#page-tab-gallery',
            ]);
        }

        // Aurora's palette, arrangement and motion, which live beside the schedule
        // (aurora_settings) as the map's switches below do. Only on a save whose form drew the
        // Background row (aurora_submitted), and after the header pictures above, so Match header
        // samples the header this save leaves the schedule with.
        if ($request->boolean('aurora_submitted')) {
            Aurora::saveFromRequest($role, $request);
        }

        // What the guest page shows (guest_page_settings), beside the schedule for the reason
        // Aurora's settings are. Only on a save that carries the switch: absent is not off.
        if ($request->has('show_next_event')) {
            GuestPageSetting::store($role, ['show_next_event' => $request->boolean('show_next_event')]);
        }

        // When ticket holders are reminded (ticket_reminder_settings), beside the schedule for the
        // same reason. Only fields the save carried: absent is not off. A switch left as the page
        // showed it, on a schedule whose owner has never chosen, is not stored: the schedule keeps
        // following Role::optionalMailOnByDefault(), which moves with its plan. Compared with what
        // the page SHOWED (ticket_reminders_shown), not with the default now, because this same save
        // may have added the schedule's own email settings and moved the default under it.
        $reminders = [];
        if ($request->has('ticket_reminders_enabled')) {
            $on = $request->boolean('ticket_reminders_enabled');
            $untouched = $request->has('ticket_reminders_shown') && $on === $request->boolean('ticket_reminders_shown');

            if (! $untouched || ! is_null($role->ticketReminderSetting->enabled)) {
                $reminders['enabled'] = $on;
            }
        }
        if ($request->filled('ticket_reminders_hours')) {
            $reminders['hours_before'] = (int) $request->input('ticket_reminders_hours');
        }
        TicketReminderSetting::store($role, $reminders);

        // The main address of a schedule served directly on its own domain, which lives beside
        // the schedule (custom_domain_settings) as Aurora's settings do. Only on a save that drew
        // the choice, for Direct mode, and on Enterprise, where every custom domain field is
        // frozen otherwise (the guard above).
        if ($request->boolean('custom_domain_main_address_submitted')
            && $role->isEnterprise()
            && $role->custom_domain_mode === 'direct'
            && in_array($request->input('custom_domain_main_address'), CustomDomainSetting::VALUES, true)) {
            CustomDomainSetting::store($role, $request->input('custom_domain_main_address'));
        }

        // A venue map that has not had its first pass: note its venues' addresses now, and give
        // them a head start from the queue (a dozen or so, a second apart). The timer does the
        // rest at four a minute, so a map of thirty venues is on the page in about five minutes.
        // Never inside this request: on the sync driver the job would run right here, and the
        // every-minute app:place-venues does the same work four addresses at a time.
        //
        // The page style (Style > Background), in a table of its own as the map's switches are:
        // only on a save that carries it.
        if (in_array($request->input('page_mode'), GuestPageSetting::MODES, true)) {
            GuestPageSetting::store($role, ['page_mode' => $request->input('page_mode')]);
        }
        if (in_array($request->input('list_image_size'), GuestPageSetting::LIST_IMAGE_SIZES, true)) {
            GuestPageSetting::store($role, ['list_image_size' => $request->input('list_image_size')]);
        }

        // The two switches are stored here and not by the fill above: the map's settings have a
        // table of their own, because `roles` cannot take another column. Only on a save that
        // carries the switch, so a save from anywhere else leaves the map as it was.
        $venueMapWasOn = VenueMap::enabledFor($role);

        if ($request->has('show_venues_map') && VenueMap::offeredTo($role)) {
            // "Open on arrival" only when its switch was on the form: it is not drawn on an
            // install where nobody can allow cookies, and absent is not off.
            VenueMap::saveSettings(
                $role,
                $request->boolean('show_venues_map'),
                $request->has('venues_map_open') ? $request->boolean('venues_map_open') : VenueMap::startsOpen($role)
            );
        }

        // Nothing is looked up here: the addresses are noted, and asked about by the queued job
        // (one a second) or, where the queue runs inline, by app:place-venues on the timer. A map
        // whose addresses are all known already is ready on the spot.
        if (VenueMap::enabledFor($role) && ! VenueMap::refreshReady($role)) {
            if (config('queue.default') !== 'sync') {
                PlaceScheduleVenues::dispatch($role->id);
            }
        }

        if ($readingStarted && ! is_demo_mode()) {
            $redirect->with('calendar_reading_started', $readingStarted);
        }

        // The owner lands on the schedule's admin page, so that is where a map just switched on,
        // or still being prepared, says how far it is (role/show-admin-schedule).
        if (VenueMap::enabledFor($role) && (! $venueMapWasOn || ! VenueMap::ready($role))) {
            $redirect->with('venue_map_saved', true);
        }

        // A new event animation is the moment the page looks its best, so the schedule tab opens
        // with an invitation to share it. Only for a schedule with a public page to share.
        if ($role->listAnimation() !== 'none' && $role->listAnimation() !== $oldListAnimation && $role->getGuestUrl()) {
            $redirect->with('list_animation_saved', $role->listAnimation());
        }

        // Instead of the success toast, which the layout would show in its place: the rest of the
        // save went through, and the owner needs to know to generate the image again. A genuine
        // name is refused only once its record is gone, which a deploy or a day does.
        if ($aiImageRejected) {
            return $redirect->with('error', __('messages.ai_image_not_applied'));
        }

        if ($galleryError = GalleryUtils::errorMessage($gallery)) {
            return $redirect->with('error', $galleryError);
        }

        // Replaces the success toast: "saved" is implied either way, and a confirmation that did
        // not go out is something the owner has to act on.
        if ($notificationEmailResult) {
            [$flashKey, $flashMessage] = NotificationEmailService::verificationFlash($notificationEmailResult, $role);

            return $redirect->with($flashKey, $flashMessage);
        }

        return $redirect->with('message', __('messages.updated_schedule'));
    }

    public function generateStyle(Request $request, $subdomain)
    {
        set_time_limit(300);

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $imageElements = array_intersect($request->input('elements', []), ['profile_image', 'header_image', 'background_image']);
        $textElements = array_diff($request->input('elements', []), $imageElements);

        if (! empty($textElements) && ! $role->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => $role->aiContentDailyLimit()])], 422);
        }

        if (! empty($imageElements) && ! $role->canGenerateAiImage()) {
            return response()->json(['error' => __('messages.ai_daily_limit_reached', ['limit' => $role->aiImageDailyLimit()])], 422);
        }

        if (! empty($imageElements) && ! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $request->validate([
            'style_instructions' => 'nullable|string|max:500',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:profile_image,header_image,accent_color,font,background_image',
            'custom_prompt' => 'nullable|string|max:5000',
            'save_instructions' => 'nullable|boolean',
        ]);

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        try {
            $results = GeminiUtils::generateScheduleStyle(
                $role,
                $request->input('elements'),
                $request->input('style_instructions'),
                $currentValues,
                $request->input('custom_prompt')
            );

            if (empty($results) || (isset($results['text_error']) && isset($results['image_error']) && count($results) === 2)) {
                return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_STYLE, $role->id);

            // Track image generations separately for daily limit enforcement
            if (! empty($imageElements) && (isset($results['profile_image']) || isset($results['header_image']) || isset($results['background_image']))) {
                UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_STYLE_IMAGE, $role->id);
            }

            if ($request->input('save_instructions')) {
                $role->update(['ai_style_instructions' => $request->input('style_instructions', '')]);
            }

            // Build full URLs for generated images
            $response = ['success' => true];

            foreach (['profile_image', 'header_image', 'background_image'] as $imageField) {
                if (isset($results[$imageField])) {
                    $filename = $results[$imageField];

                    // So update() stores this name for this schedule, and no other name.
                    AiImageIssuance::record($filename, $role->id, auth()->id());

                    if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                        $response[$imageField.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                    } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                        $response[$imageField.'_url'] = url('/storage/'.$filename);
                    } else {
                        $response[$imageField.'_url'] = $filename;
                    }
                    $response[$imageField.'_filename'] = $filename;
                }
            }

            if (isset($results['accent_color'])) {
                $response['accent_color'] = $results['accent_color'];
            }
            if (isset($results['font_family'])) {
                $response['font_family'] = $results['font_family'];
            }
            if (isset($results['image_error'])) {
                $response['image_error'] = true;
            }
            if (isset($results['text_error'])) {
                $response['text_error'] = true;
            }

            return response()->json($response);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI style generation failed: '.$e->getMessage(), ['role_id' => $role->id]);

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        }
    }

    public function getStylePrompt(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'present|array',
            'elements.*' => 'in:accent_color,font,profile_image,header_image,background_image',
        ]);

        $allElements = $request->input('elements');
        $textElements = array_values(array_filter($allElements, fn ($el) => ! in_array($el, ['profile_image', 'header_image', 'background_image'])));
        $imageElements = array_values(array_filter($allElements, fn ($el) => in_array($el, ['profile_image', 'header_image', 'background_image'])));

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        $prompt = GeminiUtils::buildScheduleStylePrompt(
            $role,
            $textElements,
            $request->input('style_instructions'),
            $currentValues
        );

        $imagePrompts = [];
        $accentColor = $request->input('accent_color', '#4E81FA');
        $styleInstructions = $request->input('style_instructions');

        foreach ($imageElements as $imageEl) {
            if ($imageEl === 'profile_image') {
                $imagePrompts['profile_image'] = GeminiUtils::buildProfileImagePrompt($role, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'header_image') {
                $imagePrompts['header_image'] = GeminiUtils::buildHeaderImagePrompt($role, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'background_image') {
                $imagePrompts['background_image'] = GeminiUtils::buildBackgroundImagePrompt($role, $accentColor, $styleInstructions);
            }
        }

        return response()->json(['success' => true, 'prompt' => $prompt, 'image_prompts' => $imagePrompts]);
    }

    public function getStylePromptNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'elements' => 'present|array',
            'elements.*' => 'in:accent_color,font,profile_image,header_image,background_image',
        ]);

        $tempRole = new Role;
        $tempRole->name = $request->input('name');
        $tempRole->type = $request->input('type');
        $tempRole->short_description = $request->input('short_description');

        $allElements = $request->input('elements');
        $textElements = array_values(array_filter($allElements, fn ($el) => ! in_array($el, ['profile_image', 'header_image', 'background_image'])));
        $imageElements = array_values(array_filter($allElements, fn ($el) => in_array($el, ['profile_image', 'header_image', 'background_image'])));

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        $prompt = GeminiUtils::buildScheduleStylePrompt(
            $tempRole,
            $textElements,
            $request->input('style_instructions'),
            $currentValues
        );

        $imagePrompts = [];
        $accentColor = $request->input('accent_color', '#4E81FA');
        $styleInstructions = $request->input('style_instructions');

        foreach ($imageElements as $imageEl) {
            if ($imageEl === 'profile_image') {
                $imagePrompts['profile_image'] = GeminiUtils::buildProfileImagePrompt($tempRole, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'header_image') {
                $imagePrompts['header_image'] = GeminiUtils::buildHeaderImagePrompt($tempRole, $accentColor, $styleInstructions);
            } elseif ($imageEl === 'background_image') {
                $imagePrompts['background_image'] = GeminiUtils::buildBackgroundImagePrompt($tempRole, $accentColor, $styleInstructions);
            }
        }

        return response()->json(['success' => true, 'prompt' => $prompt, 'image_prompts' => $imagePrompts]);
    }

    public function getScheduleDetailsPrompt(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
            'name' => 'required|string',
        ]);

        $prompt = GeminiUtils::buildScheduleDetailsPrompt(
            $request->input('name'),
            $request->input('type') ?: $role->type,
            $request->input('short_description'),
            $request->input('elements'),
            $request->input('description')
        );

        return response()->json(['success' => true, 'prompt' => $prompt]);
    }

    public function getScheduleDetailsPromptNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
        ]);

        $prompt = GeminiUtils::buildScheduleDetailsPrompt(
            $request->input('name'),
            $request->input('type', 'talent'),
            $request->input('short_description'),
            $request->input('elements'),
            $request->input('description')
        );

        return response()->json(['success' => true, 'prompt' => $prompt]);
    }

    public function generateStyleImage(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->canGenerateAiImage()) {
            return response()->json(['error' => __('messages.ai_daily_limit_reached', ['limit' => $role->aiImageDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'image_type' => 'required|in:profile_image,header_image,background_image',
            'accent_color' => 'required|string|max:7',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        $imageType = $request->input('image_type');
        $accentColor = $request->input('accent_color');
        $styleInstructions = $request->input('style_instructions');
        $customPrompt = $request->input('custom_prompt');

        if (! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $requestId = Str::uuid()->toString();
        Cache::put("ai_style_image_{$requestId}", ['status' => 'processing'], 300);

        $roleId = $role->id;
        $userId = auth()->id();

        dispatch(function () use ($requestId, $role, $imageType, $accentColor, $styleInstructions, $customPrompt, $roleId, $userId) {
            set_time_limit(120);

            try {
                if ($customPrompt) {
                    $aspectRatio = $imageType === 'profile_image' ? '1:1' : '16:9';
                    $imageData = OpenAIUtils::sendImageGenerationRequest($customPrompt, $aspectRatio);
                } elseif ($imageType === 'profile_image') {
                    $imageData = GeminiUtils::generateScheduleProfileImage($role, $accentColor, $styleInstructions);
                } elseif ($imageType === 'header_image') {
                    $imageData = GeminiUtils::generateScheduleHeaderImage($role, $accentColor, $styleInstructions);
                } else {
                    $imageData = GeminiUtils::generateScheduleBackgroundImage($role, $accentColor, $styleInstructions);
                }

                if (! $imageData) {
                    Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);

                    return;
                }

                $prefix = str_replace('_image', '_', $imageType);
                $filename = ImageUtils::saveImageData($imageData, 'generated_style.png', $prefix);

                // So update() stores this name for this schedule, and no other name.
                AiImageIssuance::record($filename, $roleId, $userId);

                $result = ['status' => 'completed', 'success' => true];
                if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                    $result[$imageType.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                    $result[$imageType.'_url'] = url('/storage/'.$filename);
                } else {
                    $result[$imageType.'_url'] = $filename;
                }
                $result[$imageType.'_filename'] = $filename;

                UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_STYLE_IMAGE, $roleId);

                Cache::put("ai_style_image_{$requestId}", $result, 300);
            } catch (ContentModerationException $e) {
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed', 'error' => __('messages.ai_content_moderation_blocked')], 300);
            } catch (\Exception $e) {
                \Log::error('AI style image generation failed: '.$e->getMessage(), ['role_id' => $roleId]);
                report($e);
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);
            }
        })->afterResponse();

        return response()->json(['request_id' => $requestId]);
    }

    public function pollStyleImage($subdomain, $requestId)
    {
        if (! auth()->check() || ! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $data = Cache::get("ai_style_image_{$requestId}");

        if (! $data) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($data);
    }

    public function generateStyleImageNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'image_type' => 'required|in:profile_image,header_image,background_image',
            'accent_color' => 'required|string|max:7',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        $tempRole = new Role;
        $tempRole->name = $request->input('name');
        $tempRole->type = $request->input('type');
        $tempRole->short_description = $request->input('short_description');

        $imageType = $request->input('image_type');
        $accentColor = $request->input('accent_color');
        $styleInstructions = $request->input('style_instructions');
        $customPrompt = $request->input('custom_prompt');

        if (! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $requestId = Str::uuid()->toString();
        Cache::put("ai_style_image_{$requestId}", ['status' => 'processing'], 300);

        dispatch(function () use ($requestId, $tempRole, $imageType, $accentColor, $styleInstructions, $customPrompt) {
            set_time_limit(120);

            try {
                if ($customPrompt) {
                    $aspectRatio = $imageType === 'profile_image' ? '1:1' : '16:9';
                    $imageData = OpenAIUtils::sendImageGenerationRequest($customPrompt, $aspectRatio);
                } elseif ($imageType === 'profile_image') {
                    $imageData = GeminiUtils::generateScheduleProfileImage($tempRole, $accentColor, $styleInstructions);
                } elseif ($imageType === 'header_image') {
                    $imageData = GeminiUtils::generateScheduleHeaderImage($tempRole, $accentColor, $styleInstructions);
                } else {
                    $imageData = GeminiUtils::generateScheduleBackgroundImage($tempRole, $accentColor, $styleInstructions);
                }

                if (! $imageData) {
                    Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);

                    return;
                }

                $prefix = str_replace('_image', '_', $imageType);
                $filename = ImageUtils::saveImageData($imageData, 'generated_style.png', $prefix);

                $result = ['status' => 'completed', 'success' => true];
                if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                    $result[$imageType.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                    $result[$imageType.'_url'] = url('/storage/'.$filename);
                } else {
                    $result[$imageType.'_url'] = $filename;
                }
                $result[$imageType.'_filename'] = $filename;

                Cache::put("ai_style_image_{$requestId}", $result, 300);
            } catch (ContentModerationException $e) {
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed', 'error' => __('messages.ai_content_moderation_blocked')], 300);
            } catch (\Exception $e) {
                \Log::error('AI style image generation failed: '.$e->getMessage());
                report($e);
                Cache::put("ai_style_image_{$requestId}", ['status' => 'failed'], 300);
            }
        })->afterResponse();

        return response()->json(['request_id' => $requestId]);
    }

    public function pollStyleImageNew($requestId)
    {
        if (! auth()->check()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $data = Cache::get("ai_style_image_{$requestId}");

        if (! $data) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($data);
    }

    public function generateScheduleDetails(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => $role->aiContentDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
            'name' => 'required|string',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
            'save_instructions' => 'nullable|boolean',
        ]);

        try {
            $results = GeminiUtils::generateScheduleDetails(
                $request->input('name'),
                $request->input('type') ?: $role->type,
                $request->input('short_description'),
                $request->input('elements'),
                $request->input('description'),
                $request->input('custom_prompt'),
                $request->input('style_instructions')
            );

            if (empty($results)) {
                return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_SCHEDULE_DETAILS, $role->id);

            if ($request->input('save_instructions')) {
                $role->update(['ai_content_instructions' => $request->input('style_instructions', '')]);
            }

            return response()->json(array_merge(['success' => true], $results));
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI schedule details generation failed: '.$e->getMessage(), ['role_id' => $role->id]);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        }
    }

    public function generateStyleNew(Request $request)
    {
        set_time_limit(300);

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $imageElements = array_intersect($request->input('elements', []), ['profile_image', 'header_image', 'background_image']);
        if (! empty($imageElements) && ! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:talent,venue,curator',
            'style_instructions' => 'nullable|string|max:500',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:profile_image,header_image,accent_color,font,background_image',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        $tempRole = new Role;
        $tempRole->name = $request->input('name');
        $tempRole->type = $request->input('type');
        $tempRole->short_description = $request->input('short_description');
        $tempRole->accent_color = $request->input('accent_color', '#007bff');

        $currentValues = [
            'accent_color' => $request->input('accent_color'),
            'font_family' => $request->input('font_family'),
        ];

        try {
            $results = GeminiUtils::generateScheduleStyle(
                $tempRole,
                $request->input('elements'),
                $request->input('style_instructions'),
                $currentValues,
                $request->input('custom_prompt')
            );

            if (empty($results) || (isset($results['text_error']) && isset($results['image_error']) && count($results) === 2)) {
                return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
            }

            $response = ['success' => true];

            foreach (['profile_image', 'header_image', 'background_image'] as $imageField) {
                if (isset($results[$imageField])) {
                    $filename = $results[$imageField];
                    if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                        $response[$imageField.'_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                    } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                        $response[$imageField.'_url'] = url('/storage/'.$filename);
                    } else {
                        $response[$imageField.'_url'] = $filename;
                    }
                    $response[$imageField.'_filename'] = $filename;
                }
            }

            if (isset($results['accent_color'])) {
                $response['accent_color'] = $results['accent_color'];
            }
            if (isset($results['font_family'])) {
                $response['font_family'] = $results['font_family'];
            }
            if (isset($results['image_error'])) {
                $response['image_error'] = true;
            }
            if (isset($results['text_error'])) {
                $response['text_error'] = true;
            }

            return response()->json($response);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI style generation failed: '.$e->getMessage());

            return response()->json(['error' => __('messages.ai_style_generation_failed')], 500);
        }
    }

    public function generateScheduleDetailsNew(Request $request)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (config('app.hosted') && ! auth()->user()->isAdmin()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:short_description,description',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
        ]);

        try {
            $results = GeminiUtils::generateScheduleDetails(
                $request->input('name'),
                $request->input('type', 'talent'),
                $request->input('short_description'),
                $request->input('elements'),
                $request->input('description'),
                $request->input('custom_prompt'),
                $request->input('style_instructions')
            );

            if (empty($results)) {
                return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
            }

            return response()->json(array_merge(['success' => true], $results));
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI schedule details generation failed: '.$e->getMessage());

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        }
    }

    /**
     * The AI import form's optional fields (Settings > New events): which ones it shows, and which of
     * those a submitter must fill in. Only when the section was on the page.
     */
    private function applyImportFormFields(Request $request, Role $role): void
    {
        if (! $request->has('import_fields')) {
            return;
        }

        $fields = [];
        $required = [];
        foreach (['short_description', 'description', 'ticket_price', 'coupon_code', 'registration_url', 'category_id', 'group_id'] as $field) {
            $fields[$field] = (bool) $request->input('import_fields.'.$field);
            $required[$field] = (bool) $request->input('required_fields.'.$field);
        }

        $importConfig = $role->import_config;
        $importConfig['fields'] = $fields;
        $importConfig['required_fields'] = $required;
        $role->import_config = $importConfig;
    }

    /**
     * The booking form options (Engagement > Requests): which default fields a visitor must fill in,
     * and whether the form offers Online.
     *
     * Gated on the section's sentinel, so a save from anywhere that does not render it leaves the
     * stored options alone. A key that was not posted keeps its stored value - the Location row is
     * not rendered on a venue, where it can never apply.
     */
    private function applyBookingFormConfig(Request $request, Role $role): void
    {
        if (! $request->boolean('booking_form_submitted')) {
            return;
        }

        $current = $role->bookingFormConfig();
        $submitted = $request->input('booking_required_fields');
        $submitted = is_array($submitted) ? $submitted : [];

        $required = [];
        foreach (Role::BOOKING_FORM_REQUIRABLE_FIELDS as $field) {
            $required[$field] = array_key_exists($field, $submitted)
                ? filter_var($submitted[$field], FILTER_VALIDATE_BOOLEAN)
                : $current['required_fields'][$field];
        }

        if ($role->isVenue()) {
            $required['location'] = false;
        }

        $role->booking_form_config = [
            'required_fields' => $required,
            'allow_online' => $request->has('booking_allow_online')
                ? $request->boolean('booking_allow_online')
                : $current['allow_online'],
            'ask_phone' => $request->has('booking_ask_phone')
                ? $request->boolean('booking_ask_phone')
                : $current['ask_phone'],
        ];
    }

    /**
     * @param  bool  $withSlugs  normalize the optional custom short-link slug (social links only)
     */
    private function sanitizeLinksJson($value, bool $withSlugs = false)
    {
        $links = json_decode($value ?? '');

        if (! is_array($links)) {
            return null;
        }

        $links = array_values(array_filter($links, function ($link) {
            return $link && isset($link->url) && $link->url !== '';
        }));

        if ($withSlugs) {
            foreach ($links as $link) {
                // Scratch field added by RoleUpdateRequest so a slug that normalizes away to
                // nothing is still reportable. It must never reach the column.
                unset($link->slug_input);

                if (! isset($link->slug)) {
                    continue;
                }

                // RoleUpdateRequest has already normalized and validated these; this is the
                // belt-and-braces pass so no other caller can land an unnormalized slug in the
                // column. An empty result drops the key rather than storing "", which keeps an
                // untouched link byte-identical to how it was stored before this feature.
                $slug = UrlUtils::normalizeLinkSlug(is_string($link->slug) ? $link->slug : null);

                if ($slug === '') {
                    unset($link->slug);
                } else {
                    $link->slug = $slug;
                }
            }
        }

        return $links ? json_encode($links) : null;
    }

    public function previewLink(Request $request, $subdomain): JsonResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate(['url' => 'required|string|url|max:1000']);

        // A link to Instagram, Facebook, LinkedIn or X keeps what makes it an account and loses
        // what the app it was copied from added ("instagram.com/band/?igsh=...").
        $urlInfo = UrlUtils::getUrlInfo(UrlUtils::tidyAskedLink($request->url));
        if ($urlInfo === null) {
            return response()->json(['error' => __('messages.invalid_url')], 422);
        }

        $urlInfo->brand = UrlUtils::getBrand($urlInfo->url);
        $urlInfo->clean_url = UrlUtils::clean($urlInfo->url);
        $urlInfo->platform = UrlUtils::detectPlatform($urlInfo->url);
        // Which of the four networks the setup guide asks for this is an account on, if any: the
        // form's buttons for those networks hide by it.
        $urlInfo->asked_platform = UrlUtils::askedAccountPlatform($urlInfo->url);

        $role = Role::subdomain($subdomain)->first();
        $taken = $role ? $this->takenSlugs($role) : [];

        // The slug this link gets for free the moment it is saved - the same answer
        // Role::shortLinkSlugs() will give it, computed against everything already spoken for.
        // The AP renders it as the row's live address, so the two must not disagree.
        $urlInfo->auto_slug = UrlUtils::shortLinkSlugs([['url' => $urlInfo->url]], $taken)[0] ?? '';

        // Offered as a placeholder for the editor, never stored on the owner's behalf. Numbered
        // ("promee-2") where auto_slug gives up, so accepting it cannot fail the validation it is
        // about to be checked against.
        $urlInfo->suggested_slug = UrlUtils::suggestLinkSlug($urlInfo->url, $taken);

        return response()->json($urlInfo);
    }

    /**
     * Every first path segment already spoken for on this schedule: sub-schedule slugs, live
     * short links, and the literal routes registered ahead of the /{slug} catch-all.
     *
     * @return array<int, string>
     */
    private function takenSlugs(Role $role): array
    {
        $taken = array_merge(
            $role->groups->pluck('slug')->filter()->map(fn ($s) => strtolower($s))->all(),
            UrlUtils::reservedPathSlugs(),
            array_filter($role->shortLinkSlugs()),
        );

        return array_values(array_unique($taken));
    }

    /**
     * Up to four of the schedule's own events for the event-animation preview on the edit page,
     * so an owner watches THEIR lineup arrive rather than grey bars: the next upcoming ones,
     * topped up with the most recent past ones for a schedule with little ahead of it. Drafts are
     * left out, so the preview shows what guests see.
     *
     * getStartDateTime(null, true), not the bare call: without $locale it returns UTC, and an
     * evening show in the Americas lands on the next day. creatorRole is what resolves the
     * schedule's zone, and roles feeds the image fallback, so both are eager loaded.
     *
     * @return array<int, array{name: string, image: string|null, month: string, day: string, weekday: string, time: string, date: string}>
     */
    private function listAnimationPreviewEvents(Role $role): array
    {
        $query = fn () => $role->events()
            ->wherePivot('is_accepted', true)
            ->where('is_draft', false)
            ->with(['creatorRole', 'roles']);

        $upcoming = $query()
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(4)
            ->get();

        $events = $upcoming->count() < 4
            ? $upcoming->concat($query()
                ->where('starts_at', '<', now())
                ->orderByDesc('starts_at')
                ->limit(4 - $upcoming->count())
                ->get())
            : $upcoming;

        return $events->map(function (Event $event) use ($role) {
            $start = $event->getStartDateTime(null, true);

            return [
                'name' => (string) $event->name,
                'image' => $event->getImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
                'month' => $start->locale(app()->getLocale())->translatedFormat('M'),
                'day' => $start->format('j'),
                // The weekday over the day, as the public list's date tile has it.
                'weekday' => $start->locale(app()->getLocale())->translatedFormat('D'),
                // The clock time, where the preview's cards used to draw grey bars.
                'time' => $start->format($role->use_24_hour_time ? 'G:i' : 'g:i A'),
                // The day itself, for the Style tab's preview, which draws the month an event is in.
                'date' => $start->format('Y-m-d'),
            ];
        })->values()->all();
    }

    /**
     * All-time click totals per analytics key, for the short-link rows in the AP.
     *
     * Keyed the same way recordSocialClick() writes them, so a link carrying both /facebook and a
     * custom /fb reports one combined figure rather than a split one. Answers "is this link
     * used", which is why there is no date window.
     *
     * @return array<string, int>
     */
    private function socialClickTotals(Role $role): array
    {
        return AnalyticsSocialClicksDaily::forRoles([$role->id])
            ->selectRaw('platform, SUM(clicks) as clicks')
            ->groupBy('platform')
            ->pluck('clicks', 'platform')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    public function qrCode($subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        $url = $role->getGuestUrl(true) ?: $role->getGuestUrl();

        // ?subscribe=1 scrolls the guest page to the subscribe panel. Without it a scanned poster
        // lands a phone at the top of a forty-event calendar with the form somewhere below, which
        // is the whole reason this QR code has never produced an audience.
        $url .= (str_contains($url, '?') ? '&' : '?').'subscribe=1';

        return response(QrCodeUtils::png($url, 300))
            ->header('Content-Type', 'image/png')
            ->header('Content-Disposition', 'attachment; filename="qr-code.png"');
    }

    public function verify(RoleEmailVerificationRequest $request, $subdomain)
    {
        $role = Role::whereSubdomain($subdomain)->firstOrFail();

        if ($role->hasVerifiedEmail()) {
            return redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']);
        }

        if ($role->markEmailAsVerified()) {
            event(new Verified($role));
        }

        return redirect()
            ->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'])
            ->with('message', __('messages.confirmed_email'));
    }

    public function resendVerify(Request $request, $subdomain)
    {
        // The schedule's own people only: this mails the schedule's address.
        if (! $request->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::whereSubdomain($subdomain)->firstOrFail();

        if ($role->hasVerifiedEmail()) {
            return redirect()->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']);
        }

        $role->sendEmailVerificationNotification();

        return redirect()
            ->route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'])
            ->with('message', __('messages.sent_confirmation_email'));
    }

    public function request(Request $request, $subdomain)
    {
        // As an unknown subdomain for a deleted schedule, or an unpublished one to anybody outside
        // it: every redirect below would confirm it is there.
        $role = Role::findForGuestOrFail($subdomain);

        // Talent schedules always use the booking form (require_account does not apply)
        if ($role->isTalent()) {
            return redirect(route('event.booking_request', ['subdomain' => $role->subdomain]));
        }

        // require_account=true → structured single-page submission (redirected to the canonical
        // subdomain on custom domains) or the bridged 3-step path (booking-form curators).
        if ($role->require_account) {
            $user = auth()->user();

            // Editors of this schedule go straight to AP add-event for this schedule
            if ($user && $user->isEditor($subdomain)) {
                return redirect(app_url(route('event.create', ['subdomain' => $role->subdomain], false)));
            }

            // Structured single page: collect account + schedule + event together. On a custom
            // domain, redirect to the schedule's canonical {subdomain}.eventschedule.com page so the
            // inline login and the post-submit dashboard share the .eventschedule.com cookie (an
            // in-place login on the custom domain can't set a cookie the app subdomain reads).
            // Booking-form curators use a different form and fall through to the bridged path below.
            if (! $role->usesBookingForm()) {
                if ($request->attributes->get('custom_domain_host')) {
                    // Skip ResolveCustomDomain's Location rewrite so the redirect actually leaves the
                    // custom domain, and forward the chosen language (the host-only custom-domain
                    // session cookie won't carry to the subdomain).
                    $request->attributes->set('skip_location_rewrite', true);

                    // Honor an explicit valid ?lang= (e.g. a shared localized link) so it is not
                    // dropped on the hop to the subdomain; otherwise fall back to the session
                    // translate flag or the schedule's own language. Matches the plain-subdomain
                    // branch below, which also forwards the requested language.
                    $lang = is_string($request->lang) && is_valid_language_code($request->lang)
                        ? $request->lang
                        : (session()->has('translate') ? $role->translation_language_code : $role->language_code);

                    return redirect(route('event.guest_submit', [
                        'subdomain' => $role->subdomain,
                        'lang' => $lang,
                    ]));
                }

                if (! $user) {
                    session()->put('pending_request', $subdomain);
                }

                // Forward a valid ?lang= (e.g. from a shared localized guest-add link bounced
                // through here) so the submit page renders in the language the link promised.
                $lang = is_string($request->lang) && is_valid_language_code($request->lang)
                    ? $request->lang
                    : null;

                return redirect(route('event.guest_submit', array_filter([
                    'subdomain' => $role->subdomain,
                    'lang' => $lang,
                ])));
            }

            if (! $user) {
                $lang = session()->has('translate') ? $role->translation_language_code : $role->language_code;

                return redirect_with_pending_action(
                    app_url(route('sign_up', ['lang' => $lang], false)),
                    [
                        'pending_request' => $subdomain,
                        'pending_request_allow_guest' => false,
                        'pending_request_form' => 'import',
                    ]
                );
            }

            // No follow here. Asking to add an event is not asking for the schedule's emails, and
            // nothing on the way here says it would be (the curator guest-submit form, which does
            // follow, says so on the form). The pending request carries the schedule on its own.
            $pendingData = [
                'pending_request' => $subdomain,
                'pending_request_allow_guest' => false,
                'pending_request_form' => 'import',
            ];

            // Requesting a venue/curator - need a talent schedule
            if ($user->talents()->count() == 0) {
                return redirect_with_pending_action(
                    app_url(route('new', ['type' => 'talent'], false)),
                    $pendingData
                );
            }
            $redirectRole = $user->talents()->first();

            return redirect_with_pending_action(
                app_url(route('event.create', ['subdomain' => $redirectRole->subdomain], false)),
                $pendingData
            );
        }

        // require_account=false → guest booking form OR guest AI-import form
        if ($role->usesBookingForm()) {
            return redirect(route('event.booking_request', ['subdomain' => $role->subdomain]));
        }

        return redirect(route('event.guest_import', ['subdomain' => $role->subdomain]));
    }

    public function validateAddress(Request $request)
    {
        $role = new Role;
        $role->fill($request->all());

        if ($address = $role->fullAddress()) {
            // Through the shared cache, like the saving hook, so an address already resolved is
            // not paid for twice. Anything but a hit is asked again: someone is waiting on this.
            $geocode = GeocodingService::lookup($address, fresh: true);

            if ($geocode['status'] === GeocodingService::NOT_CONFIGURED) {
                return response()->json(['error' => 'Geocoding service not configured'], 500);
            }

            // Only Google saying "no such address" is a verdict on what was typed. A timeout, an
            // exhausted quota or a rejected key is ours, and must not read as a wrong address.
            if (GeocodingService::isDefinitiveMiss($geocode)) {
                return response()->json(['error' => 'Address validation failed'], 400);
            }

            if (! GeocodingService::isResolved($geocode)) {
                return response()->json(['error' => 'Failed to validate address'], 500);
            }

            $addressComponents = $geocode['address_components'];

            $addressParts = [
                'street_number' => '',
                'route' => '',
                'sublocality_level_1' => '',
                'locality' => '',
                'administrative_area_level_1' => '',
                'postal_code' => '',
                'country' => '',
            ];

            foreach ($addressComponents as $component) {
                foreach ($component['types'] as $type) {
                    if (array_key_exists($type, $addressParts)) {
                        $addressParts[$type] = $type == 'country' ? $component['short_name'] : $component['long_name'];
                    }
                }
            }

            $address1 = trim($addressParts['street_number'].' '.$addressParts['route']);
            $address2 = $addressParts['sublocality_level_1'];
            $city = $addressParts['locality'] ?: $addressParts['sublocality_level_1'];
            $state = $addressParts['administrative_area_level_1'];
            $postal_code = $addressParts['postal_code'];
            $country = $addressParts['country'];

            return response()->json([
                'success' => true,
                'data' => [
                    'address1' => $address1,
                    'address2' => $address2,
                    'city' => $city,
                    'state' => $state,
                    'postal_code' => $postal_code,
                    'country' => $country,
                    'formatted_address' => $address1.' '.$city.' '.$state.' '.$postal_code,
                    'lat' => $geocode['lat'],
                    'lng' => $geocode['lng'],
                ],
            ]);
        }

        return response()->json(['error' => 'No address provided'], 400);
    }

    public function availability(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'schedule']));
        }

        $user = $request->user();

        $roleUser = RoleUser::where('user_id', $user->id)
            ->where('role_id', $role->id)
            ->where('level', '!=', 'follower')
            ->first();

        // A team member's own days. Anybody else has no row to keep them on.
        if (! $roleUser) {
            return redirect(route('home'))->with('error', __('messages.not_authorized'));
        }

        $dates = json_decode($roleUser->dates_unavailable);
        $available = json_decode($request->available_days);
        $unavailable = json_decode($request->unavailable_days);

        if ($dates) {
            $dates = array_diff($dates, $available);
        } else {
            $dates = [];
        }

        foreach ($unavailable as $date) {
            $dates[] = $date;
        }

        $dates = array_unique($dates);
        asort($dates);
        $dates = array_values($dates);

        $roleUser->dates_unavailable = json_encode($dates);
        $roleUser->save();

        $data = [
            'subdomain' => $subdomain,
            'tab' => 'availability',
            'month' => $request->month,
            'year' => $request->year,
        ];

        return redirect(route('role.view_admin', $data))
            ->with('message', __('messages.updated_availability'));
    }

    public function showUnsubscribe(Request $request)
    {
        // The claim invites still link here with an unsigned ?email=. It is not proof of anything,
        // so it only prefills the form; the CSRF-protected button is still what unsubscribes.
        $prefill = null;
        $email = $request->query('email');

        if (is_string($email)) {
            $decoded = base64_decode($email, true);

            if (is_string($decoded) && filter_var($decoded, FILTER_VALIDATE_EMAIL)) {
                $prefill = $decoded;
            }
        }

        return view('role/unsubscribe', ['prefill' => $prefill]);
    }

    public function unsubscribe(Request $request)
    {
        if ($request->has('sig')) {
            // Link-based unsubscription (from email) - verify HMAC
            if (! UrlUtils::verifyEmailSignature($request->email, $request->sig)) {
                return redirect()->route('role.show_unsubscribe')->with('error', 'Invalid unsubscribe link.');
            }
            $email = base64_decode($request->email);
        } else {
            // Form-based unsubscription (manual entry, CSRF-protected).
            // Honeypot as a ValidationException, not a flash error: the page uses
            // x-auth-layout, which renders only per-field errors.
            if (HoneypotUtils::isTripped($request)) {
                throw ValidationException::withMessages([
                    'email' => __('messages.invalid_request'),
                ]);
            }

            $request->validate(['email' => 'required|email']);
            $email = $request->email;
        }

        $roles = Role::where('email', $email)->get();

        foreach ($roles as $role) {
            $role->is_subscribed = false;
            $role->save();
        }

        // A session flag, not ?email=: the view used to treat the mere presence of ?email= as
        // success, so every unsigned footer link that carried one reported an unsubscribe that
        // never happened.
        return redirect()->route('role.show_unsubscribe')->with('role_unsubscribed', true);
    }

    /**
     * The account-wide opt-out's confirm page. Renders a button and writes nothing; the POST below
     * is what acts. See the route in routes/web.php for why a mutating GET is not an option.
     */
    public function showUnsubscribeUser(Request $request)
    {
        $this->applyUnsubscribeLocale($request);

        if (! $this->signedUnsubscribeEmail($request)) {
            return $this->invalidUnsubscribeLink();
        }

        return view('user.unsubscribe', [
            'done' => false,
            'action' => route('user.unsubscribe.confirm', $request->only(['email', 'sig', 'lang'])),
        ]);
    }

    /**
     * Sets users.is_subscribed = false for the signed address. CSRF-exempt, because a mail
     * client's RFC 8058 one-click POST carries no session and no token; the HMAC authorises it.
     * The query string carries email and sig on both paths - the one-click POST goes to the
     * List-Unsubscribe URL itself, and the confirm form posts back to the same URL.
     */
    public function unsubscribeUser(Request $request)
    {
        $this->applyUnsubscribeLocale($request);

        // Only the confirm page renders the field, so a one-click POST never trips it.
        if (HoneypotUtils::isTripped($request)) {
            return $this->invalidUnsubscribeLink();
        }

        $email = $this->signedUnsubscribeEmail($request);

        if (! $email) {
            return $this->invalidUnsubscribeLink();
        }

        User::where('email', $email)->update(['is_subscribed' => false]);

        return view('user.unsubscribe', ['done' => true, 'action' => null]);
    }

    /**
     * A mail client's RFC 8058 one-click POST from a claim invitation or a schedule verification
     * email: stop mailing that schedule contact address. Only a correctly signed address writes
     * anything, which is what makes the CSRF exemption safe. Answers 2xx either way, as the RFC
     * asks, so the response says nothing about which addresses exist.
     */
    public function unsubscribeOneClick(Request $request)
    {
        $email = $this->signedUnsubscribeEmail($request);

        if ($email !== null) {
            foreach (Role::where('email', $email)->get() as $role) {
                $role->is_subscribed = false;
                $role->save();
            }
        }

        return response()->noContent();
    }

    /**
     * The one-click link opened in a browser rather than POSTed by a mail app (List-Unsubscribe
     * without List-Unsubscribe-Post support). A GET must not unsubscribe anyone, since link
     * scanners fetch every URL in a message, so it goes to the unsubscribe page, where the button
     * does it.
     */
    public function showUnsubscribeOneClick(Request $request)
    {
        $email = $request->query('email');

        return redirect()->route('role.show_unsubscribe', is_string($email) ? ['email' => $email] : []);
    }

    /**
     * The decoded address, or null when the link is missing, malformed or not ours.
     *
     * is_string() first: ?email[]= arrives as an array, and verifyEmailSignature() is typed
     * string, so an array would be a TypeError and a 500 rather than a refusal.
     */
    private function signedUnsubscribeEmail(Request $request): ?string
    {
        $email = $request->query('email');
        $sig = $request->query('sig');

        if (! is_string($email) || ! is_string($sig) || ! UrlUtils::verifyEmailSignature($email, $sig)) {
            return null;
        }

        $decoded = base64_decode($email, true);

        return is_string($decoded) && $decoded !== '' ? $decoded : null;
    }

    /**
     * The link carries the recipient's language. The signature covers only the email, so this is
     * cosmetic and safe to take from the query string.
     */
    private function applyUnsubscribeLocale(Request $request): void
    {
        $lang = $request->query('lang');

        if (is_string($lang) && is_valid_language_code($lang)) {
            app()->setLocale($lang);
        }
    }

    /**
     * Back to the manual form with a field error: x-auth-layout renders per-field errors only, so
     * a session('error') flash - which is what this used to send, in hardcoded English - never
     * reached the screen.
     */
    private function invalidUnsubscribeLink()
    {
        // Carry the language along, or a Hebrew error lands inside an English page.
        // applyUnsubscribeLocale() has already validated it into the app locale.
        return redirect()->route('role.show_unsubscribe', ['lang' => app()->getLocale()])
            ->withErrors(['email' => __('messages.invalid_unsubscribe_link')]);
    }

    public function resendInvite(Request $request, $subdomain, $hash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMembers', $role);
        $userId = UrlUtils::decodeId($hash);
        $user = User::findOrFail($userId);

        // Verify the user is actually a member of this schedule
        if (! $user->roles()->where('roles.id', $role->id)->exists()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Don't resend if user has already signed up
        if (! $user->isStub()) {
            return redirect()->back()->with('error', __('messages.member_already_signed_up'));
        }

        // Send SMS if user has phone and SMS is configured, otherwise send email
        if ($request->input('via') === 'sms' && $user->phone && SmsService::isConfigured() && config('app.hosted')) {
            $token = Str::random(40);
            Cache::put('sms_signup_'.$token, $user->phone, now()->addDays(30));
            $signupUrl = route('sign_up', ['sms_token' => $token]);
            $safeName = str_replace(["\r", "\n"], ' ', Str::limit($role->name, 60));
            $message = __('messages.sms_member_invite', ['name' => $safeName, 'url' => $signupUrl]);
            SendQueuedSms::dispatch($user->phone, $message);

            return redirect()->back()->with('message', __('messages.invite_resent'));
        } else {
            Notification::send($user, new AddedMemberNotification($role, $user, $request->user()));
        }

        return redirect()->back()->with('message', __('messages.invite_resent'));
    }

    public function search(Request $request)
    {
        $type = $request->type;
        $search = $request->search;

        $normalizedPhone = PhoneUtils::normalize($search);

        $roles = Role::whereIn('type', $type == 'venue' ? ['venue'] : ['talent'])
            ->where(function ($query) use ($search, $normalizedPhone) {
                $query->where('email', '=', $search)
                    ->orWhere('phone', '=', $normalizedPhone ?: $search);
                // ->orWhere('name', 'like', "%{$search}%");
            })
            ->get([
                'id',
                'subdomain',
                'name',
                'address1',
                'address2',
                'city',
                'state',
                'postal_code',
                'email',
                'phone',
                'user_id',
                'profile_image_url',
                'country_code',
                'youtube_links',
            ]);

        $roles = $roles->map(function ($role) {
            return $role->toData();
        });

        $roles = array_values($roles->toArray());

        return response()->json($roles);
    }

    /**
     * Persist the curator's event sources and relink its calendar.
     *
     * Adding a source can move thousands of event_role rows, so this both audit-logs each
     * change and leans on CuratorSourceService's set queries rather than looping rows.
     */
    protected function saveEventSources(Role $role, Request $request): void
    {
        if (! $request->boolean('source_schedules_submitted') || ! $role->isCurator()) {
            return;
        }

        $subdomains = array_map('trim', (array) $request->input('source_schedules', []));
        $groups = (array) $request->input('source_groups', []);

        $ownGroupIds = $role->groups()->pluck('id')->all();
        $desired = [];

        // The count is bounded by RoleUpdateRequest so an over-long list is refused outright
        // rather than trimmed here, where the user would get no feedback.
        foreach ($subdomains as $index => $subdomain) {
            if ($subdomain === '') {
                continue;
            }

            $source = Role::subdomain($subdomain)->where('is_deleted', false)->first();

            // Only talent and venue schedules, and never the curator itself: a curator
            // pulling from a curator would chain one aggregation onto another.
            if (! $source || $source->id === $role->id || ! in_array($source->type, ['talent', 'venue'])) {
                continue;
            }

            $groupId = ! empty($groups[$index]) ? UrlUtils::decodeId($groups[$index]) : null;

            $desired[$source->id] = in_array($groupId, $ownGroupIds) ? $groupId : null;
        }

        $existing = $role->sources()->get()->keyBy('source_role_id');

        foreach ($existing as $sourceRoleId => $source) {
            if (! array_key_exists($sourceRoleId, $desired)) {
                $source->delete();
                AuditService::log('source.removed', auth()->id(), 'Role', $role->id, ['source_role_id' => $sourceRoleId], null);
            }
        }

        $curatorSources = app(CuratorSourceService::class);

        foreach ($desired as $sourceRoleId => $groupId) {
            $current = $existing->get($sourceRoleId);

            if (! $current) {
                $role->sources()->create(['source_role_id' => $sourceRoleId, 'group_id' => $groupId]);
                AuditService::log('source.added', auth()->id(), 'Role', $role->id, null, ['source_role_id' => $sourceRoleId]);
            } elseif ($current->group_id != $groupId) {
                $current->update(['group_id' => $groupId]);
                // Existing links keep the old sub-schedule unless they are moved explicitly.
                $curatorSources->refileSource($role, $sourceRoleId, $groupId);
            }
        }

        // pruneDeclined: editing the source list is the one moment a per-event removal should be
        // cleared, so re-adding a source restores everything it covers. Events still covered by a
        // remaining source are unaffected - they never become ineligible.
        $curatorSources->reconcile($role, null, true);
    }

    public function searchSubdomains(Request $request): JsonResponse
    {
        $q = trim($request->get('q', ''));
        $exclude = array_filter((array) $request->get('exclude', []));

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        // A name typed by the user is a LIKE pattern until these are escaped, so "50%" would
        // otherwise match everything. Mirrors AdminScheduleController::schedules().
        $q = str_replace(['%', '_'], ['\\%', '\\_'], $q);

        // Callers that pick from a list the page can also render must say which list, or the
        // dropdown offers schedules that filter to nothing (see admin/schedules).
        $types = array_filter(array_map('trim', explode(',', (string) $request->get('types', ''))));

        $roles = Role::where(function ($query) use ($q) {
            $query->where('subdomain', 'like', "{$q}%")
                ->orWhere('name', 'like', "%{$q}%");
        })
            // Deleted schedules are excluded unless an ADMIN asks for them specifically, because
            // most callers here are owner-facing pickers (the approve list, curator sources, the
            // merge targets) that must never be offered one.
            //
            // deleted_only, not include_deleted: the table on /admin/schedules has exactly two
            // states - everything live, or `status=deleted` showing deleted ONLY - so a flag that
            // merely ADDED deleted rows would make the dropdown a superset of the table under the
            // Deleted view, offering live schedules that then filter to nothing. Mirroring the two
            // states keeps "the picker offers exactly what the table can return" true either way.
            //
            // The isAdmin() gate is load-bearing, unlike the ungated admin_listable below: that
            // one only ever NARROWS the result, while this one changes which rows are visible at
            // all, and this endpoint is reachable by any signed-in user with no throttle.
            ->where('is_deleted', $request->boolean('deleted_only') && auth()->user()?->isAdmin())
            ->when(! empty($exclude), fn ($query) => $query->whereNotIn('subdomain', $exclude))
            ->when(! empty($types), fn ($query) => $query->whereIn('type', $types))
            ->when($request->boolean('claimed'), fn ($query) => $query->claimed())
            ->when($request->boolean('admin_listable'), fn ($query) => match ($request->input('owner')) {
                'unclaimed' => $query->adminListableUnclaimed(),
                'any' => $query->adminListableAny(),
                default => $query->adminListable(),
            })
            ->limit(10)
            ->get(['subdomain', 'name', 'city']);

        return response()->json($roles->map(fn ($role) => [
            'subdomain' => $role->subdomain,
            'name' => $role->name,
            'city' => $role->city,
        ]));
    }

    public function searchEvents(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        $search = $request->get('q', '');
        $groupSlug = $request->get('group', '');

        if (empty($search)) {
            return response()->json([]);
        }

        $user = auth()->user();
        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        // Any signed-in account may search any schedule here, and the query matches on the
        // description. A password-protected event's description is blanked in the response, but a
        // match still names the event, so searching word by word would read the description back.
        // Its own people can open it anyway; everybody else never matches it at all.
        $hidePasswordEvents = fn ($query) => $query->when(! $isMemberOrAdmin, fn ($q) => $q->notPasswordProtected());

        // Get the group ID if a group slug is provided
        $groupId = null;
        if (! empty($groupSlug)) {
            $group = $role->groups()->where('slug', $groupSlug)->first();
            $groupId = $group ? $group->id : null;
        }

        // First, let's try a very basic search to see if we can get any events at all
        if ($role->isCurator()) {
            // For curators, get events they're associated with
            $events = Event::with(['roles', 'creatorRole'])
                ->whereIn('id', function ($query) use ($role) {
                    $query->select('event_id')
                        ->from('event_role')
                        ->where('role_id', $role->id)
                        ->where('is_accepted', true);
                })
                ->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                })
                ->tap($hidePasswordEvents)
                ->when($groupId, function ($query) use ($groupId) {
                    $query->whereIn('id', function ($subQuery) use ($groupId) {
                        $subQuery->select('event_id')
                            ->from('event_role')
                            ->where('group_id', $groupId);
                    });
                })
                ->orderBy('starts_at')
                ->limit(10)
                ->get();
        } else {
            // For venues/talents
            $baseQuery = Event::with(['roles', 'creatorRole']);

            $baseQuery->whereHas('roles', function ($query) use ($role) {
                $query->where('role_id', $role->id)
                    ->where('is_accepted', true);
            });

            $events = $baseQuery
                ->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                })
                ->tap($hidePasswordEvents)
                ->when($groupId, function ($query) use ($groupId) {
                    $query->whereIn('id', function ($subQuery) use ($groupId) {
                        $subQuery->select('event_id')
                            ->from('event_role')
                            ->where('group_id', $groupId);
                    });
                })
                ->orderBy('starts_at')
                ->limit(10)
                ->get();
        }

        // Filter draft and private events for non-members
        if (! $isMemberOrAdmin) {
            $unlockedEventIds = $this->getUnlockedEventIds();
            $events = $events->filter(fn ($e) => ! $e->is_draft && (! $e->is_private || in_array($e->id, $unlockedEventIds)));
        }

        // Format events for frontend
        $eventsData = $events->map(function ($event) use ($subdomain, $role) {
            $groupId = $event->getGroupIdForSubdomain($role->subdomain);

            $data = [
                'id' => $event->id,
                'name' => $event->translatedName(),
                'description' => $event->translatedDescription(),
                'venue_name' => $event->getVenueDisplayName(),
                'local_starts_at' => $event->localStartsAt(),
                'image_url' => $event->getImageUrl(),
                'guest_url' => $event->getGuestUrl($subdomain, ''),
                'group_id' => $groupId ? UrlUtils::encodeId($groupId) : null,
                'category_id' => $event->category_id,
                'category_name' => $event->resolveCategoryName(),
                'category_color' => $event->resolveCategoryColor(),
            ];

            // Strip sensitive fields from password-protected events
            if ($event->isPasswordProtected()) {
                $data['description'] = null;
                $data['venue_name'] = null;
                $data['image_url'] = null;
            }

            return $data;
        });

        return response()->json($eventsData);
    }

    public function changePlan($subdomain, $plan_type)
    {
        if ($plan_type !== 'free') {
            abort(422);
        }

        if (is_demo_mode()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (auth()->user()->id != $role->user_id) {
            return redirect()->back()->with('error', __('messages.unauthorized'));
        }

        if ($role->hasActiveSubscription() || $role->onGracePeriod()) {
            return redirect()->back()->with('error', __('messages.cancel_subscription_first'));
        }

        $role->plan_type = $plan_type;
        $role->plan_expires = null;
        // Back on the free tier, so there is no granted plan left to attribute.
        $role->plan_source = null;
        $role->save();

        return redirect()->back()->with('message', __('messages.plan_changed'));
    }

    public function updateAllSlugs(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $pattern = $request->input('slug_pattern', '');

        // Save the pattern to the role so future events use it too
        $role->slug_pattern = $pattern;
        $role->save();

        // Its own events: a schedule an event is merely linked to does not rename that event's address.
        $events = $role->ownEvents()->with('roles')->get();
        $count = 0;
        $usedSlugs = [];

        foreach ($events as $event) {
            $venue = $event->venue;
            $newSlug = SlugPatternUtils::generateSlug(
                $pattern,
                $event->name,
                $event->name_en,
                $event,
                $role,
                $venue
            );

            // Ensure slug uniqueness within this role
            if (isset($usedSlugs[$newSlug])) {
                $suffix = 2;
                while (isset($usedSlugs[$newSlug.'-'.$suffix])) {
                    $suffix++;
                }
                $newSlug = $newSlug.'-'.$suffix;
            }
            $usedSlugs[$newSlug] = true;

            if ($newSlug !== $event->slug) {
                $event->slug = $newSlug;
                $event->save();
                $count++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => __('messages.events_slugs_updated', ['count' => $count]),
        ]);
    }

    public function updateAllCategories(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $categoryId = (int) $request->input('category_id');
        $validCategories = collect($role->getEventCategories())->pluck('id')->all();

        if (! in_array($categoryId, $validCategories, true)) {
            return response()->json(['success' => false, 'message' => __('messages.invalid_value')], 422);
        }

        $categoryName = $role->getCategoryName($categoryId);
        $eventIds = $role->ownEvents()->pluck('events.id');
        $count = Event::whereIn('id', $eventIds)->update([
            'category_id' => $categoryId,
            'category_name' => $categoryName,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('messages.events_category_updated', ['count' => $count]),
        ]);
    }

    public function testImport(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $roleId = $role->id;

        if (! $roleId) {
            return response()->json(['success' => false, 'message' => __('messages.role_id_required')]);
        }

        // Ensure roleId is properly formatted
        if (! is_numeric($roleId)) {
            $roleId = UrlUtils::decodeId($roleId);
        }

        try {
            // Get URLs and cities from the request
            $urls = $request->input('urls', []);
            $cities = $request->input('cities', []);

            // Filter out empty values
            $urls = array_filter(array_map('trim', $urls));
            $cities = array_filter(array_map('trim', $cities));

            // Validate URLs against SSRF
            foreach ($urls as $url) {
                if (! UrlUtils::isUrlSafe($url)) {
                    return response()->json([
                        'success' => false,
                        'message' => __('messages.invalid_url'),
                    ]);
                }
            }

            if (empty($urls) && empty($cities)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.please_enter_urls_or_cities'),
                ]);
            }

            // Capture output using BufferedOutput
            $output = new BufferedOutput;

            $artisanParams = [
                '--role_id' => (string) $roleId,
                '--test' => null,
            ];

            // Add URLs and cities as command line arguments
            foreach ($urls as $url) {
                $artisanParams['--urls'][] = $url;
            }
            foreach ($cities as $city) {
                $artisanParams['--cities'][] = $city;
            }

            $exitCode = \Artisan::call('app:import-curator-events', $artisanParams, $output);

            $outputText = $output->fetch();

            // Strip file paths from output to avoid leaking server internals
            $outputText = preg_replace('#(/[a-zA-Z0-9._-]+){3,}#', '[path]', $outputText);

            // Check if the command was successful - look for completion message or successful processing
            $isSuccessful = strpos($outputText, 'Import completed') !== false ||
                           strpos($outputText, 'Import test successful') !== false ||
                           $exitCode === 0;

            // If no events were processed but the command ran successfully, that's still a success
            if ($isSuccessful) {
                return response()->json([
                    'success' => true,
                    'message' => __('messages.import_test_success'),
                    'output' => $outputText,
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.import_test_error'),
                    'output' => $outputText,
                ]);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('messages.import_test_error'),
            ]);
        }
    }

    public function getTalentRolesWithoutVideos(Request $request, $subdomain)
    {
        if (! auth()->user()->isMember($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Get upcoming events for this curator. creatorRole is eager loaded because
        // getGuestUrl() below reads it through getGuestUrlData(); venue and role() both reuse the
        // already loaded roles collection, so they cost nothing extra.
        $upcomingEvents = Event::with(['roles', 'creatorRole'])
            ->upcomingOrOngoing()
            ->whereIn('id', function ($query) use ($role) {
                $query->select('event_id')
                    ->from('event_role')
                    ->where('role_id', $role->id)
                    ->where('is_accepted', true);
            })
            ->orderBy('starts_at')
            ->get();

        // Get talent roles from these events that don't have YouTube videos
        $talentRoles = collect();

        foreach ($upcomingEvents as $event) {
            foreach ($event->roles as $eventRole) {
                // Claimed acts curate their own profile: EventController::clearVideos and
                // VideoUtils::canRemoveVideo both refuse them, so offering them here would let a
                // curator attach a video they could never take back off.
                //
                // `'[]'` needs no test of its own - it is a non-empty string, so `! $x` already
                // excludes it. It is the tombstone the Skip button writes, meaning "a person looked
                // at this act and decided it gets no video"; do not "fix" this into `!== '[]'`,
                // which would invert Skip and offer those acts forever.
                if ($eventRole->isTalent() && ! $eventRole->isClaimed() && ! $eventRole->youtube_links) {
                    // Check if we already have this role
                    if (! $talentRoles->contains('id', $eventRole->id)) {
                        $talentRoles->push([
                            'id' => $eventRole->id,
                            'name' => $eventRole->name,
                            'description' => $eventRole->description,
                            'profile_image_url' => $eventRole->profile_image_url,
                            'event_name' => $event->name,
                            // Pretty, not the raw Y-m-d H:i:s: the matcher renders this now.
                            'event_date' => $event->localStartsAt(true),
                            // The booking is what tells a curator which of two identically named
                            // acts this is, so the matcher links out to it. The subdomain is passed
                            // explicitly because this is a schedule-scoped screen: without it the
                            // helper resolves the event's own home schedule, a different tenant.
                            'event_url' => $event->getGuestUrl($role->subdomain),
                        ]);
                    }
                }
            }
        }

        return response()->json($talentRoles->values());
    }

    public function searchYouTube(Request $request, $subdomain)
    {
        if (! auth()->user()->isMember($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Any schedule type: the import page offers a video for each performer it reads on a
        // venue's or a talent's import too, and a curator-only guard answered those with a 403
        // that the page showed as "Error searching for videos." (the guest endpoint never had it).
        Role::subdomain($subdomain)->firstOrFail();

        $query = $request->get('q');

        if (empty($query)) {
            return response()->json(['success' => false, 'message' => __('messages.query_required')]);
        }

        try {
            $videos = GeminiUtils::searchYouTube($query);

            return response()->json([
                'success' => true,
                'videos' => $videos,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => __('messages.error_searching_videos'),
            ]);
        }
    }

    public function guestSearchYouTube(Request $request, $subdomain)
    {
        // For guest users, we don't require authentication but we do validate the subdomain: a
        // deleted schedule, or an unpublished one to anybody outside it, answers as an unknown one.
        $role = Role::findForGuestOrFail($subdomain);

        $query = $request->get('q');

        if (empty($query)) {
            return response()->json(['success' => false, 'message' => __('messages.query_required')]);
        }

        // Check if YouTube API key is configured
        $apiKey = config('services.google.backend');
        if (! $apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'YouTube API key not configured. Please contact the administrator.',
            ]);
        }

        try {
            $videos = GeminiUtils::searchYouTube($query);

            if (empty($videos)) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.no_videos_found'),
                ]);
            }

            return response()->json([
                'success' => true,
                'videos' => $videos,
            ]);
        } catch (\Exception $e) {

            return response()->json([
                'success' => false,
                'message' => __('messages.error_searching_videos'),
            ]);
        }
    }

    public function saveVideo(RoleVideoSaveRequest $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $talentRole = Role::find($request->role_id);

        if (! $talentRole || ! $talentRole->isTalent()) {
            return response()->json(['success' => false, 'message' => __('messages.talent_role_not_found')]);
        }

        // A claimed act owns its own videos. Without this a curator could attach one here and then
        // have no way to remove it: VideoUtils::canRemoveVideo and EventController::clearVideos
        // both refuse claimed targets, so writes would reach a set removals cannot.
        if ($talentRole->isClaimed()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Verify this talent is in one of the curator's accepted events
        if (! VideoUtils::sharesAcceptedEvent($role, $talentRole)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Add the video to the talent role's YouTube links
        $existingLinks = $talentRole->youtube_links ? json_decode($talentRole->youtube_links, true) : [];

        $newLink = [
            'url' => $request->video_url,
            'title' => $request->video_title,
            'type' => 'youtube',
        ];

        $existingLinks[] = $newLink;

        $talentRole->youtube_links = json_encode($existingLinks);
        $talentRole->save();

        return response()->json([
            'success' => true,
            'message' => __('messages.video_saved_successfully'),
        ]);
    }

    public function saveVideos(RoleVideosSaveRequest $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isCurator()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $talentRole = Role::find($request->role_id);

        if (! $talentRole || ! $talentRole->isTalent()) {
            return response()->json(['success' => false, 'message' => __('messages.talent_role_not_found')]);
        }

        // See saveVideo(): a claimed act owns its own videos, and removals refuse claimed targets.
        if ($talentRole->isClaimed()) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Verify this talent is in one of the curator's accepted events
        if (! VideoUtils::sharesAcceptedEvent($role, $talentRole)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        // Add the videos to the talent role's YouTube links
        $existingLinks = $talentRole->youtube_links ? json_decode($talentRole->youtube_links, true) : [];

        foreach ($request->videos as $video) {
            $newLink = [
                'url' => $video['url'],
                'title' => $video['title'],
                'type' => 'youtube',
            ];

            $existingLinks[] = $newLink;
        }

        $talentRole->youtube_links = json_encode($existingLinks);
        $talentRole->save();

        return response()->json([
            'success' => true,
            'message' => __('messages.videos_saved_successfully'),
        ]);
    }

    /**
     * Remove a single video from a schedule's youtube_links, from the guest pages.
     *
     * A full-page form POST rather than fetch(): these routes sit behind the app_subdomain
     * middleware, so a request from a guest host is 302'd to app.<domain>. fetch() would follow
     * that redirect as a bodyless GET, and an absolute cross-origin fetch is blocked because CORS
     * is scoped to api/*. The form posts to app_url() and redirects back.
     */
    public function removeVideo(RoleVideoRemoveRequest $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $targetId = UrlUtils::decodeId($request->role_hash);
        $target = $targetId ? Role::find($targetId) : null;

        if (! $target) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (! VideoUtils::canRemoveVideo(auth()->user(), $target, $role)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $links = $target->decodeLinks('youtube_links');
        $remaining = VideoUtils::removeByUrl($links, $request->video_url);

        // Nothing matched: a double submit, or the nightly re-check got there first. Not an error.
        if (count($remaining) === count($links)) {
            return redirect()->back()->with('message', __('messages.video_removed'));
        }

        // Direct assignment, not update(): youtube_links is not fillable, and fill() drops guarded
        // keys silently.
        $target->youtube_links = VideoUtils::encodeLinks($remaining);
        $target->save();

        // Filed against the VIEWED schedule, not the target. auditLog() only surfaces schedule.*
        // rows whose model_id is the schedule being viewed, and it requires isEditor on that
        // schedule - so a row filed against an unclaimed act lands somewhere with no team and no
        // reachable admin panel, where nobody can ever read it. The target is named in the
        // metadata, which audit-log.blade.php renders as the row's detail for schedule.* actions.
        AuditService::log(
            AuditService::SCHEDULE_VIDEO_REMOVE,
            auth()->id(),
            'Role',
            $role->id,
            ['url' => $request->video_url, 'schedule' => $target->name],
            null,
            $target->name
        );

        return redirect()->back()->with('message', __('messages.video_removed'));
    }

    /**
     * The sync direction a Google connection can actually carry. One made from the import page
     * may only read, so "to Google" is dropped and "both ways" becomes "from Google". The
     * settings page disables those two choices and says how to allow them; this is what holds
     * when a request arrives anyway.
     */
    /**
     * The owner's "Publish new events automatically" for one calendar (CalendarArrival). Only
     * while the sync reads that calendar; turned on, it is bound to the calendar now chosen, so
     * choosing another one by any path falls back to drafts. Choosing a direction also answers
     * a pause or a change of owner that stopped the reading.
     */
    private function savePublishOnArrival(Role $role, string $provider, ?string $direction, ?string $oldDirection, bool $wanted, ?string $rendered = null): void
    {
        $reads = in_array($direction, ['from', 'both'], true);

        if ($direction !== $oldDirection) {
            CalendarArrival::clearStopped($role, $provider);
        }

        // A sync that no longer reads takes the word given for its arrivals with it, whatever the
        // hidden switch still posts; so does a word given for another calendar (the binding no
        // longer matches), or it would hold again the day that calendar is chosen again.
        if (CalendarArrival::tablesReady() && CalendarArrival::settings($role)->{"{$provider}_publishes"}
            && (! $reads || ! CalendarArrival::publishes($role, $provider))) {
            CalendarArrival::setPublishing($role, $provider, false);
        }
        if (! $reads) {
            return;
        }

        // The switch as the page drew it: left as it was, it says nothing. Otherwise a tab opened
        // before the operator paused the sync (which takes the owner's word back) would give it
        // again with the next save. A page from before this was posted has no such field.
        if ($rendered !== null && (bool) $rendered === $wanted) {
            return;
        }

        // Only a CHANGE is the owner's word. The rows post on every save the owner makes, from any
        // tab, and a sync carried over from before drafts renders with the switch on: answering
        // here would quietly settle the Schedule tab's "keep publishing your main calendar?"
        // (publish_confirmed_at) for somebody who only fixed a typo.
        if ($wanted) {
            if (! CalendarArrival::publishes($role, $provider)) {
                CalendarArrival::setPublishing($role, $provider, true);
            }
        } elseif (CalendarArrival::publishes($role, $provider)) {
            CalendarArrival::setPublishing($role, $provider, false);
        }
    }

    private static function googleDirectionFor($user, $direction): ?string
    {
        if (! in_array($direction, ['to', 'from', 'both'], true)) {
            return null;
        }

        if ($direction !== 'from' && ! $user?->googleCanWrite()) {
            return $direction === 'both' ? 'from' : null;
        }

        return $direction;
    }

    /**
     * Handle sync direction and calendar changes and webhook management
     */
    private function handleSyncAndCalendarChanges($role, $newSyncDirection, $oldSyncDirection, $newCalendarId = null, $oldCalendarId = null)
    {
        $user = auth()->user();

        if (! $user->google_token) {
            return; // No Google Calendar connected, skip webhook management
        }

        try {
            $googleCalendarService = app(GoogleCalendarService::class);

            // Check if we need to remove old webhook (calendar changed or sync direction changed)
            $shouldRemoveOldWebhook = ($oldCalendarId !== $newCalendarId) ||
                                    ($oldSyncDirection !== $newSyncDirection &&
                                     ($oldSyncDirection === 'from' || $oldSyncDirection === 'both'));

            if ($shouldRemoveOldWebhook && $role->google_webhook_id) {
                // Delete existing webhook
                if ($googleCalendarService->ensureValidToken($user)) {
                    $googleCalendarService->setAccessToken([
                        'access_token' => $user->fresh()->google_token,
                        'refresh_token' => $user->fresh()->google_refresh_token,
                        'expires_in' => $this->calculateExpiresIn($user->fresh()->google_token_expires_at),
                    ]);

                    $googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                }

                $role->update([
                    'google_webhook_id' => null,
                    'google_webhook_resource_id' => null,
                    'google_webhook_expires_at' => null,
                ]);
            }

            // Handle webhook management based on sync direction
            if ($newSyncDirection === 'from' || $newSyncDirection === 'both') {
                // Need webhook for syncing from Google
                if (! $role->hasActiveWebhook()) {
                    // Ensure user has valid token before creating webhook
                    if (! $googleCalendarService->ensureValidToken($user)) {
                        \Log::warning('Google Calendar token invalid and refresh failed during sync direction change', [
                            'user_id' => $user->id,
                            'role_id' => $role->id,
                        ]);

                        return;
                    }

                    $googleCalendarService->setAccessToken([
                        'access_token' => $user->fresh()->google_token,
                        'refresh_token' => $user->fresh()->google_refresh_token,
                        'expires_in' => $this->calculateExpiresIn($user->fresh()->google_token_expires_at),
                    ]);

                    $calendarId = $role->getGoogleCalendarId();
                    $webhookUrl = route('google.calendar.webhook.handle');

                    $webhook = $googleCalendarService->createWebhook($calendarId, $webhookUrl);

                    $role->update([
                        'google_webhook_id' => $webhook['id'],
                        'google_webhook_resource_id' => $webhook['resourceId'],
                        'google_webhook_expires_at' => Carbon::createFromTimestamp($webhook['expiration'] / 1000),
                    ]);
                }
            }

        } catch (\Exception $e) {
            \Log::error('Failed to handle sync and calendar changes', [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'old_sync_direction' => $oldSyncDirection,
                'new_sync_direction' => $newSyncDirection,
                'old_calendar_id' => $oldCalendarId,
                'new_calendar_id' => $newCalendarId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle Outlook / Microsoft sync direction and calendar changes and Graph subscription management
     */
    private function handleMicrosoftSyncAndCalendarChanges($role, $newSyncDirection, $oldSyncDirection, $newCalendarId = null, $oldCalendarId = null)
    {
        $user = auth()->user();

        if (! $user->microsoft_token) {
            return; // No Outlook Calendar connected, skip subscription management
        }

        try {
            $microsoftCalendarService = app(MicrosoftCalendarService::class);

            // A deltaLink is scoped to a calendar, so a calendar switch invalidates the stored token.
            // forceFill: system-managed columns kept out of $fillable.
            if ($oldCalendarId !== $newCalendarId) {
                $role->forceFill(['microsoft_sync_token' => null, 'microsoft_last_sync_at' => null])->save();
            }

            $shouldRemoveOldSubscription = ($oldCalendarId !== $newCalendarId) ||
                                    ($oldSyncDirection !== $newSyncDirection &&
                                     ($oldSyncDirection === 'from' || $oldSyncDirection === 'both'));

            if ($shouldRemoveOldSubscription && $role->microsoft_webhook_id) {
                if ($microsoftCalendarService->ensureValidToken($user)) {
                    $microsoftCalendarService->deleteSubscription($user, $role->microsoft_webhook_id);
                }

                $role->forceFill([
                    'microsoft_webhook_id' => null,
                    'microsoft_webhook_expires_at' => null,
                ])->save();
            }

            if ($newSyncDirection === 'from' || $newSyncDirection === 'both') {
                if (! $role->hasActiveMicrosoftWebhook()) {
                    if (! $microsoftCalendarService->ensureValidToken($user)) {
                        \Log::warning('Outlook Calendar token invalid and refresh failed during sync direction change', [
                            'user_id' => $user->id,
                            'role_id' => $role->id,
                        ]);

                        return;
                    }

                    $webhook = $microsoftCalendarService->createSubscription(
                        $user,
                        $role->getMicrosoftCalendarId(),
                        route('microsoft.calendar.webhook.handle')
                    );

                    $role->forceFill([
                        'microsoft_webhook_id' => $webhook['id'],
                        'microsoft_webhook_expires_at' => $webhook['expiration'] ? Carbon::parse($webhook['expiration']) : null,
                    ])->save();
                }
            }

        } catch (\Exception $e) {
            \Log::error('Failed to handle Outlook sync and calendar changes', [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'old_sync_direction' => $oldSyncDirection,
                'new_sync_direction' => $newSyncDirection,
                'old_calendar_id' => $oldCalendarId,
                'new_calendar_id' => $newCalendarId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Safely calculate expires_in seconds from google_token_expires_at
     */
    private function calculateExpiresIn($expiresAt): int
    {
        if (! $expiresAt) {
            return 3600; // Default to 1 hour
        }

        if (is_string($expiresAt)) {
            $expiresAt = Carbon::parse($expiresAt);
        }

        return now()->diffInSeconds($expiresAt);
    }

    /**
     * Send test email to verify SMTP credentials
     */
    /**
     * The stored mail password belongs to the server it was typed for. A save or a test that names
     * another server, port, sign-in name or encryption while leaving the password as the masked
     * placeholder (or leaving it out) would send that password to wherever the new values point,
     * and every member who may edit the schedule can post this form.
     */
    private static function mailServerMovedWithoutPassword(array $stored, array $submitted): bool
    {
        if (empty($stored['password'])) {
            return false;
        }

        $typed = trim((string) ($submitted['password'] ?? ''));

        if ($typed !== '' && $typed !== str_repeat('•', 10)) {
            return false;
        }

        foreach (['host', 'port', 'username', 'encryption'] as $key) {
            if (array_key_exists($key, $submitted) && (string) $submitted[$key] !== (string) ($stored[$key] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The ticket reminder as this schedule's guests will get it (Tickets > Reminders), drawn for its
     * next event with the editor's own name in it. Nothing is sent and nothing is stored: the sale is
     * a model that is never saved.
     */
    public function ticketReminderPreview(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            abort(403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        $upcoming = fn ($query) => $query->where('events.is_cancelled', false)->whereNull('events.appointment_type_id')->whereNotNull('events.starts_at');
        $event = $upcoming($role->ownEvents())->where('events.starts_at', '>=', now())->orderBy('events.starts_at')->first()
            ?? $upcoming($role->ownEvents())->whereNotNull('events.days_of_week')->where('events.days_of_week', '!=', '')->orderByDesc('events.starts_at')->first();

        if (! $event) {
            return response(__('messages.ticket_reminders_preview_none'), 200)->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $user = auth()->user();
        $sale = new Sale([
            'name' => $user->name ?: __('messages.attendee'),
            'email' => $user->email,
            // The series' next real date, or the one-off's own day in the schedule's zone.
            'event_date' => $event->days_of_week
                ? ($event->nextOccurrenceFrom(now($event->scheduleTimezone())->format('Y-m-d')) ?? now($event->scheduleTimezone())->format('Y-m-d'))
                : $event->getStartDateTime(null, true)->format('Y-m-d'),
            'status' => 'paid',
            'payment_method' => $event->rsvp_enabled ? 'rsvp' : 'stripe',
        ]);

        // The sender the real reminder would have (SendTicketReminders::remindOccurrence()).
        $mailRole = $event->getRoleWithEmailSettings();
        if (! $mailRole || $mailRole->is_deleted) {
            $mailRole = SendTicketReminders::owningSchedule($event) ?? $role;
        }
        $previous = app()->getLocale();
        app()->setLocale($mailRole->language_code ?: config('app.locale'));

        try {
            $html = (new TicketReminder($sale, $event, $mailRole, preview: true))->render();
        } finally {
            app()->setLocale($previous);
        }

        return response($html)->header('X-Robots-Tag', 'noindex');
    }

    public function testEmail(Request $request, $subdomain): JsonResponse
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // Get email from request or from role's email settings
        $email = $request->input('email');
        if (! $email) {
            $emailSettings = $role->getEmailSettings();
            $email = $emailSettings['from_address'] ?? null;
        }

        if (! $email) {
            return response()->json(['error' => __('messages.please_enter_from_address')], 400);
        }

        // Validate email format
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['error' => __('messages.invalid_email_address')], 400);
        }

        // If email_settings are provided in the request (from form), temporarily apply them to the role
        // This allows testing before saving the form
        if ($request->has('email_settings')) {
            $submittedSettings = $request->input('email_settings', []);
            $existingSettings = $role->getEmailSettings();

            // Convert port to integer if provided
            if (isset($submittedSettings['port']) && $submittedSettings['port'] !== '') {
                $submittedSettings['port'] = (int) $submittedSettings['port'];
            }

            if (self::mailServerMovedWithoutPassword($existingSettings, $submittedSettings)) {
                return response()->json(['error' => __('messages.email_settings_password_again')], 422);
            }

            // If password is all bullets, use the old value
            if (isset($submittedSettings['password'])) {
                $passwordValue = trim($submittedSettings['password']);
                if ($passwordValue === '••••••••••' || $passwordValue === str_repeat('•', 10)) {
                    // Use existing password instead
                    if (isset($existingSettings['password'])) {
                        $submittedSettings['password'] = $existingSettings['password'];
                    } else {
                        // No existing password, remove it
                        unset($submittedSettings['password']);
                    }
                }
            }

            // Merge with existing settings to preserve values not being updated
            $emailSettings = array_merge($existingSettings, $submittedSettings);

            // Temporarily set email settings on the role for testing
            $role->setEmailSettings($emailSettings);
        }

        $emailService = new EmailService;

        try {
            $emailService->sendTestEmail($role, $email);

            return response()->json(['success' => true, 'message' => __('messages.test_email_sent')]);
        } catch (ExceptionInterface $e) {
            // The SMTP provider rejected the connection, credentials, or sender. Its message is the
            // actionable content (e.g. "Permission denied", authentication failed, unverified
            // sender), and we already surface this same message in the AP failure banner and the
            // owner notification (see RoleMailerService::markFailed), so show it here too. This is
            // an expected user-config failure, so it is not reported to Sentry.
            return response()->json([
                'error' => __('messages.failed_to_send_test_email'),
                'details' => mb_substr($e->getMessage(), 0, 1000),
            ], 500);
        } catch (\Exception $e) {
            // Log the full error server-side but return generic message to user
            \Log::error('Test email failed: '.$e->getMessage(), [
                'role_id' => $role->id,
                'email' => mask_emails((string) $email),
            ]);

            return response()->json([
                'error' => __('messages.failed_to_send_test_email'),
            ], 500);
        }
    }

    public function testFeedbackEmail(Request $request, $subdomain): JsonResponse
    {
        $user = auth()->user();

        if (! $user->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isPro() || ! $role->feedback_enabled) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        // The rule the real feedback requests go out on (see resendFeedbackEmail): the schedule's own
        // SMTP on hosted, a real mailer on selfhost. Without it the test went out through the platform
        // mailer and reported success for mail the schedule could never actually send.
        if (! EmailService::canSendScheduleMail($role)) {
            return response()->json(['error' => __('messages.email_not_configured')], 422);
        }

        if (empty($user->email)) {
            return response()->json(['error' => __('messages.email_required')], 400);
        }

        $rateLimitKey = 'test-feedback-'.$role->id;
        if (RateLimiter::tooManyAttempts($rateLimitKey, 3)) {
            return response()->json(['error' => __('messages.please_wait').'...'], 429);
        }

        $event = Event::where('creator_role_id', $role->id)->orderByDesc('id')->first();
        if (! $event) {
            return response()->json(['error' => __('messages.feedback_test_no_events')], 400);
        }

        $fakeSale = new Sale([
            'name' => $user->name ?? 'Test Attendee',
            'email' => $user->email,
            'secret' => Str::random(32),
            'event_id' => $event->id,
            'event_date' => $event->saleEventDateFromStartsAt() ?? $event->scheduleToday(),
            'subdomain' => $role->subdomain,
            'status' => 'paid',
        ]);

        try {
            $mailable = new FeedbackRequest($fakeSale, $event, $role);

            if (config('app.hosted') && $role->hasEmailSettings()) {
                $emailSettings = $role->getEmailSettings();
                $mailerName = 'role_'.$role->id;
                Config::set("mail.mailers.{$mailerName}", [
                    'transport' => 'smtp',
                    'host' => $emailSettings['host'] ?? config('mail.mailers.smtp.host'),
                    'port' => $emailSettings['port'] ?? config('mail.mailers.smtp.port'),
                    'encryption' => $emailSettings['encryption'] ?? config('mail.mailers.smtp.encryption'),
                    'username' => $emailSettings['username'] ?? null,
                    'password' => $emailSettings['password'] ?? null,
                    'timeout' => null,
                    'local_domain' => config('mail.mailers.smtp.local_domain'),
                ]);
                Mail::mailer($mailerName)->to($user->email)->send($mailable);
            } else {
                Mail::to($user->email)->send($mailable);
            }

            RateLimiter::hit($rateLimitKey, 60);

            return response()->json(['success' => true, 'message' => __('messages.test_email_sent_to', ['email' => $user->email])]);
        } catch (ExceptionInterface $e) {
            // The SMTP provider rejected the message; surface its actionable message just like the
            // Email Settings test button. Expected user-config failure, so we log at warning level
            // for visibility but do not report() it to Sentry.
            \Log::warning('Test feedback email failed: '.$e->getMessage(), ['role_id' => $role->id]);
            RateLimiter::hit($rateLimitKey, 60);

            return response()->json([
                'error' => __('messages.test_email_failed'),
                'details' => mb_substr($e->getMessage(), 0, 1000),
            ], 500);
        } catch (\Exception $e) {
            report($e);
            RateLimiter::hit($rateLimitKey, 60);

            return response()->json(['error' => __('messages.test_email_failed')], 500);
        }
    }

    /**
     * Send a phone verification code for a role.
     */
    public function phoneSendCode(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $phone = $role->phone;
        if (! $phone) {
            return response()->json(['success' => false, 'message' => __('messages.phone_number_required')], 422);
        }

        if (! SmsService::isConfigured()) {
            return response()->json(['success' => false, 'message' => __('messages.failed_to_send_sms')], 500);
        }

        // Rate limiting: max 5 codes per hour per phone
        $attemptsKey = 'phone_verify_attempts_'.$phone;
        $attempts = Cache::get($attemptsKey, 0);

        if ($attempts >= 5) {
            return response()->json(['success' => false, 'message' => __('messages.code_rate_limit')], 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $sent = SmsService::sendSms($phone, __('messages.your_verification_code_is', ['code' => $code]));

        if (! $sent) {
            return response()->json(['success' => false, 'message' => __('messages.failed_to_send_sms')], 500);
        }

        Cache::put('role_phone_verify_code_'.$role->id, $code, now()->addMinutes(10));

        Cache::put($attemptsKey, $attempts + 1, now()->addHour());

        return response()->json(['success' => true, 'message' => __('messages.verification_code_sent_to_phone')]);
    }

    /**
     * Verify a phone code for a role.
     */
    public function phoneVerifyCode(Request $request, $subdomain): JsonResponse
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $cacheKey = 'role_phone_verify_code_'.$role->id;
        $failedKey = 'role_phone_verify_failed_'.$role->id;

        $storedCode = Cache::get($cacheKey);

        if (! $storedCode || ! hash_equals($storedCode, $request->code)) {
            $failed = Cache::get($failedKey, 0) + 1;
            Cache::put($failedKey, $failed, now()->addMinutes(10));

            if ($failed >= 5) {
                Cache::forget($cacheKey);
                Cache::forget($failedKey);
            }

            return response()->json(['success' => false, 'message' => __('messages.phone_verification_code_invalid')], 422);
        }

        Cache::forget($cacheKey);
        Cache::forget($failedKey);

        $role->phone_verified_at = now();
        $role->save();

        return response()->json(['success' => true, 'message' => __('messages.phone_verified')]);
    }

    private function getUnlockedEventIds(): array
    {
        return collect(session()->all())
            ->filter(fn ($value, $key) => str_starts_with($key, 'event_password_') && $value === true)
            ->keys()
            ->map(fn ($key) => (int) str_replace('event_password_', '', $key))
            ->toArray();
    }
}
