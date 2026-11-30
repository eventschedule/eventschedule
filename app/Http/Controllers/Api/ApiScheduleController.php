<?php

namespace App\Http\Controllers\Api;

use App\Actions\Schedules\ScheduleForm;
use App\Actions\Schedules\UpdateSchedule;
use App\Actions\Schedules\UpdateScheduleInput;
use App\Actions\Schedules\UpdateScheduleRefused;
use App\Exceptions\BillingCancellationException;
use App\Http\Controllers\Controller;
use App\Models\AnalyticsAppearancesDaily;
use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\BoostCampaign;
use App\Models\Role;
use App\Notifications\DeletedRoleNotification;
use App\Rules\UsableTimezone;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\BoostPartnerService;
use App\Services\GoogleCalendarService;
use App\Services\MetaAdsService;
use App\Services\MicrosoftCalendarService;
use App\Services\ScheduleDeletionService;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Utils\Aurora;
use App\Utils\ColorUtils;
use App\Utils\TimezoneUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ApiScheduleController extends Controller
{
    protected const MAX_PER_PAGE = 500;

    protected const DEFAULT_PER_PAGE = 100;

    public function index(Request $request)
    {
        $perPage = min(
            (int) $request->input('per_page', self::DEFAULT_PER_PAGE),
            self::MAX_PER_PAGE
        );

        // subscriptions: each schedule's data says what its plan includes (isPro()).
        // manageableRoles(): owner or admin, and on hosted somebody else's schedule only while
        // it is Enterprise, as on the web (User::isEditor()).
        $schedules = auth()->user()->roles()
            ->with(['groups', 'subscriptions'])
            ->wherePivotIn('level', ['owner', 'admin'])
            ->whereIn('roles.id', auth()->user()->manageableRoles()->pluck('id'))
            ->where('is_deleted', false)
            ->wherePro();

        if ($request->has('subdomain')) {
            $schedules->where('subdomain', $request->subdomain);
        }

        if ($request->has('name')) {
            $name = str_replace(['%', '_'], ['\\%', '\\_'], $request->name);
            $schedules->where('name', 'like', '%'.$name.'%');
        }

        if ($request->has('type')) {
            $schedules->where('type', $request->type);
        }

        $schedules = $schedules->paginate($perPage);

        return response()->json([
            'data' => collect($schedules->items())->map(function ($schedule) {
                return $schedule->toApiData();
            })->values(),
            'meta' => [
                'current_page' => $schedules->currentPage(),
                'from' => $schedules->firstItem(),
                'last_page' => $schedules->lastPage(),
                'per_page' => $schedules->perPage(),
                'to' => $schedules->lastItem(),
                'total' => $schedules->total(),
                'path' => $request->url(),
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function show(Request $request, $subdomain)
    {
        $role = auth()->user()->roles()
            ->with('groups')
            ->where('subdomain', $subdomain)
            ->where('is_deleted', false)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();

        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        // On hosted a team belongs to the Enterprise plan, as on the web (User::isEditor()).
        if (! auth()->user()->planAllowsTeamAccess($role)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        return response()->json([
            'data' => $role->toApiData(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function store(Request $request)
    {
        $this->canonicalizeTimezone($request);

        try {
            $request->validate([
                'name' => 'required|string|max:255',
                'type' => 'required|string|in:venue,talent,curator',
                'email' => 'nullable|email|max:255',
                'description' => 'nullable|string|max:10000',
                'short_description' => 'nullable|string|max:200',
                'timezone' => ['nullable', 'string', 'max:100', new UsableTimezone],
                'language_code' => 'nullable|string|in:'.implode(',', array_keys(config('app.supported_languages', ['en' => 'english']))),
                'website' => 'nullable|string|max:255',
                'address1' => 'nullable|string|max:255',
                'city' => 'nullable|string|max:255',
                'state' => 'nullable|string|max:255',
                'postal_code' => 'nullable|string|max:20',
                'country_code' => 'nullable|string|max:10',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $user = auth()->user();

        if (config('app.hosted') && $user->owner()->count() >= 50) {
            return response()->json(['error' => __('messages.schedule_limit')], 422);
        }

        $role = new Role;
        $role->fill($request->only([
            'name', 'type', 'email', 'description', 'short_description',
            'timezone', 'language_code', 'website', 'address1', 'city',
            'state', 'postal_code', 'country_code',
        ]));

        if (! $role->timezone) {
            $role->timezone = $user->timezone;
        }
        if (! $role->language_code) {
            $role->language_code = $user->language_code ?? 'en';
        }

        // A hosted schedule has to have an address to verify, or its public page never opens.
        // The new-schedule form posts the account's own (a hidden field); a call that named none
        // went on to mail a verification link to nobody, which threw after the row was saved:
        // a 500, and a schedule left behind with no owner attached to it.
        if (config('app.hosted') && ! $role->email) {
            $role->email = $user->email;
        }

        $role->subdomain = Role::generateSubdomain($request->name);
        $role->user_id = $user->id;
        $role->background_colors = ColorUtils::randomGradient();
        // An Aurora on a random palette, its accent the palette's, as the new-schedule form makes
        // (RoleController::create()). The row with the palette needs the id, below.
        $auroraStart = Aurora::randomStart();
        $role->background = 'aurora';
        $role->accent_color = $auroraStart['accent'];

        // Handle email verification
        if (! config('app.hosted')) {
            $role->email_verified_at = now();
        } elseif ($role->email == $user->email) {
            $role->email_verified_at = $user->email_verified_at;
        }

        $role->save();

        Aurora::saveSettings($role, $auroraStart['palette'], null, $auroraStart['seed'], true);

        // Mirrors the email half of RoleController::store(). RoleObserver's created hook
        // sends no mail, so without this an API-created schedule sits unverified with no email ever
        // sent, and a schedule with neither a verified email nor a verified phone is not
        // claimed, so its public page answers visitors as an unknown address does
        // (RoleGuestController::viewGuest()). The guard skips the rows the block above already
        // verified: selfhost, or the owner's own address when the owner has verified it.
        if (! $role->email_verified_at) {
            $role->sendEmailVerificationNotification();
        }

        $user->roles()->attach($role->id, ['created_at' => now(), 'level' => 'owner']);

        if (! $user->default_role_id) {
            $user->default_role_id = $role->id;
            $user->save();
        }

        AuditService::log(AuditService::SCHEDULE_CREATE, $user->id, 'Role', $role->id, null, null, $role->name);

        $role->load('groups');

        return response()->json([
            // Whatever the plan: a schedule made here starts on Free, and the caller has to be
            // told what it made. Every other endpoint still needs Pro.
            'data' => $role->toApiData(whateverThePlan: true),
        ], 201, [], JSON_PRETTY_PRINT);
    }

    public function update(Request $request, $subdomain, UpdateSchedule $updateSchedule)
    {
        $role = auth()->user()->roles()
            ->where('subdomain', $subdomain)
            ->where('is_deleted', false)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();

        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        // On hosted a team belongs to the Enterprise plan, as on the web (User::isEditor()).
        if (! auth()->user()->planAllowsTeamAccess($role)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        $this->canonicalizeTimezone($request);

        try {
            $request->validate([
                'name' => 'sometimes|required|string|max:255',
                'email' => 'nullable|email|max:255',
                'description' => 'nullable|string|max:10000',
                'short_description' => 'nullable|string|max:200',
                'timezone' => ['nullable', 'string', 'max:100', new UsableTimezone],
                'language_code' => 'nullable|string|in:'.implode(',', array_keys(config('app.supported_languages', ['en' => 'english']))),
                'website' => 'nullable|string|max:255',
                'address1' => 'nullable|string|max:255',
                'city' => 'nullable|string|max:255',
                'state' => 'nullable|string|max:255',
                'postal_code' => 'nullable|string|max:20',
                'country_code' => 'nullable|string|max:10',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        // The schedule form's own save (docs/REFACTOR_PLAN.md S2.10), with only the fields the API
        // accepts: ScheduleSaveGuard holds the plan, owner and demo rules for it as for the form,
        // and the save audits itself. A refusal is answered as the API's validation is.
        $result = $updateSchedule->handle($this->scheduleInput($role, $request));
        if ($result instanceof UpdateScheduleRefused) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $result->errors,
            ], 422);
        }

        $role = $result->role;
        $role->load('groups');

        return response()->json([
            'data' => $role->toApiData(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    /** The fields the API accepts, and nothing it was not sent: every other part of the save is left alone. */
    private const UPDATE_FIELDS = [
        'name', 'email', 'description', 'short_description',
        'timezone', 'language_code', 'website', 'address1', 'city',
        'state', 'postal_code', 'country_code',
    ];

    /**
     * UpdateSchedule's input for an API update, built here and not through RoleUpdateRequest: the
     * form holds only the fields the API accepts, as sent, and every typed field keeps its default,
     * which is "not sent" (no rename, no list, no switch). ScheduleSaveGuard runs over it first, as
     * RoleUpdateRequest::toInput() runs it over the post.
     */
    private function scheduleInput(Role $role, Request $request): UpdateScheduleInput
    {
        $user = $request->user();
        $isOwner = (int) $user->id === (int) $role->user_id;
        $demoMode = is_demo_mode();
        $form = new ScheduleForm($request->only(self::UPDATE_FIELDS));
        ScheduleSaveGuard::apply($form, $role, $isOwner, $demoMode);

        return new UpdateScheduleInput(role: $role, user: $user, isOwner: $isOwner, form: $form, demoMode: $demoMode);
    }

    public function destroy(Request $request, $subdomain)
    {
        $user = auth()->user();

        $role = $user->roles()
            ->where('subdomain', $subdomain)
            ->where('is_deleted', false)
            ->wherePivotIn('level', ['owner'])
            ->first();

        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        // Before any teardown below, so a Stripe failure leaves the schedule intact rather than
        // half-deleted and still billing. markDeleted() repeats this at the end as a no-op.
        try {
            $role->cancelBillingForDeletion($user->id);
        } catch (BillingCancellationException $e) {
            report($e);

            return response()->json(['error' => __('messages.delete_subscription_cancel_failed')], 502);
        }

        // Clean up images
        foreach (['profile_image_url', 'header_image_url', 'background_image_url'] as $imageField) {
            if ($role->$imageField) {
                $path = $role->getAttributes()[$imageField];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
        }

        $emails = $role->members()->pluck('email');

        // Clean up Google Calendar webhook
        if ($role->google_webhook_id && $role->google_webhook_resource_id) {
            try {
                $webhookUser = $role->users()->first();
                if ($webhookUser && $webhookUser->google_token) {
                    $googleCalendarService = app(GoogleCalendarService::class);
                    if ($googleCalendarService->ensureValidToken($webhookUser)) {
                        $googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                    }
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up webhook during API role deletion', [
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Clean up the Outlook / Microsoft Graph subscription
        if ($role->microsoft_webhook_id) {
            try {
                $microsoftUser = $role->user;
                if ($microsoftUser && $microsoftUser->microsoft_token) {
                    app(MicrosoftCalendarService::class)
                        ->deleteSubscription($microsoftUser, $role->microsoft_webhook_id);
                }
            } catch (\Exception $e) {
                \Log::warning('Failed to clean up Outlook subscription during API role deletion', [
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Prevent orphaned events for talent schedules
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

        try {
            Notification::route('mail', $emails)->notify(new DeletedRoleNotification($role, $user));
        } catch (\Exception $e) {
            \Log::warning('Failed to send deletion notification', [
                'role_id' => $role->id,
                'error' => $e->getMessage(),
            ]);
        }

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
                \Log::warning('Failed to cancel boost campaign during API schedule deletion', [
                    'campaign_id' => $campaign->id,
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Releases the subdomain as well as setting the flag. Setting is_deleted alone left the
        // name consumed forever - roles.subdomain is UNIQUE and every availability check ignores
        // the flag - which made this endpoint the supported way to squat a good subdomain
        // permanently. Shared with the admin action so "deleted" means one thing.
        //
        // Logs SCHEDULE_DELETE, not the admin.* default: this is an owner deleting their own
        // schedule, and /admin/audit-log filters on the admin. prefix. The service writes that
        // entry, which is why there is no separate AuditService::log() call here.
        app(ScheduleDeletionService::class)
            ->markDeleted($role, $user->id, AuditService::SCHEDULE_DELETE);

        return response()->json([
            'data' => [
                'message' => 'Schedule deleted successfully',
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    /**
     * Store the listed name for a backward-compat alias (Asia/Calcutta -> Asia/Kolkata), so the
     * schedule's timezone matches an option in the web form's timezone select. Anything that is not a timezone at all is left for the `timezone` rule to refuse: it used
     * to be stored as-is, and setTimezone() throws on it at render.
     */
    private function canonicalizeTimezone(Request $request): void
    {
        if (is_string($request->input('timezone')) && ($canonical = TimezoneUtils::canonicalize($request->input('timezone')))) {
            $request->merge(['timezone' => $canonical]);
        }
    }
}
