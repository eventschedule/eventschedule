<?php

namespace App\Http\Controllers;

use App\Jobs\CreateBoostCampaign;
use App\Models\BoostAd;
use App\Models\BoostBillingRecord;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\Event;
use App\Models\Role;
use App\Services\AuditService;
use App\Services\BoostBillingService;
use App\Services\Events\ScheduleForEvent;
use App\Services\MetaAdsService;
use App\Services\MetaAdsServiceFake;
use App\Services\PromotionAnalyticsService;
use App\Services\PromotionService;
use App\Services\Schedules\ScheduleLimits;
use App\Utils\BoostAudience;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Stripe\StripeClient;

class BoostController extends Controller
{
    protected function getMetaService(): MetaAdsService
    {
        if (! MetaAdsService::isBoostConfigured()) {
            return new MetaAdsServiceFake;
        }

        return new MetaAdsService;
    }

    protected function getRoles()
    {
        // subscriptions: each one's plan decides whether it can boost (isPro()).
        return auth()->user()->roles()->wherePivot('level', '!=', 'follower')->with('subscriptions')->get();
    }

    protected function getRole(Request $request)
    {
        $roleId = $request->role_id ? UrlUtils::decodeId($request->role_id) : null;
        if (! $roleId) {
            return null;
        }

        $role = auth()->user()->roles()->where('roles.id', $roleId)->first();
        if (! $role || $role->pivot->level === 'follower') {
            return null;
        }

        return $role;
    }

    /**
     * Campaign list dashboard
     */
    public function index(Request $request)
    {
        // A partner reviews and follows its schedules' boosts on its own pages.
        if (BoostPartner::forUser(auth()->user())) {
            return redirect()->route('boost.partner.requests');
        }

        $roles = $this->getRoles();
        $role = $this->getRole($request);

        // Your own campaigns, and on a partner's schedule every request of the schedules you
        // edit, so colleagues see one another's open requests instead of starting a second.
        $editableRoleIds = auth()->user()->roles()->wherePivotIn('level', ['owner', 'admin'])->pluck('roles.id');
        $query = BoostCampaign::with(['event', 'role', 'user'])
            ->where(function ($q) use ($editableRoleIds) {
                $q->where('user_id', auth()->id())
                    ->orWhere(fn ($q) => $q->whereNotNull('boost_partner_id')->whereIn('role_id', $editableRoleIds));
            });

        if ($role) {
            $query->where('role_id', $role->id);
        }

        $campaigns = $query->latest()->paginate(20);

        // Load future boostable events for the "Boost Event" button
        $proRoleIds = $roles->filter(fn ($r) => $r->isPro())->pluck('id');
        if ($role) {
            $proRoleIds = $proRoleIds->intersect([$role->id]);
        }

        // An event a boost partner covers is boosted as a request to that partner, so the dialog
        // offers it no "On this site" promotion (which would charge the Business's card and skip
        // the partner). forEvent() is the rule; the list of partner accounts only spares asking
        // it for events none of whose schedules a partner owns.
        $partnerUserIds = config('app.hosted')
            ? BoostPartner::whereNotNull('enabled_at')->pluck('user_id')
            : collect();

        $eventsData = collect();
        if ($proRoleIds->isNotEmpty()) {
            $eventsData = Event::with('roles', 'creatorRole')
                ->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $proRoleIds))
                ->upcomingOrOngoing()
                ->where('is_draft', false)
                ->where('name', '!=', '')
                ->whereNotNull('name')
                ->orderBy('starts_at')
                ->limit(50)
                ->get()
                ->map(fn ($event) => [
                    'id' => UrlUtils::encodeId($event->id),
                    'name' => $event->translatedName(),
                    'starts_at' => $event->getShortDateRangeDisplay('D, M j, Y'),
                    'image_url' => $event->getImageUrl(),
                    'role_id' => UrlUtils::encodeId($event->roles->firstWhere(fn ($r) => $proRoleIds->contains($r->id))?->id),
                    'partner' => $partnerUserIds->isNotEmpty()
                        && ($event->creatorRole ? $partnerUserIds->contains($event->creatorRole->user_id) : $event->roles->contains(fn ($r) => $partnerUserIds->contains($r->user_id)))
                        && BoostPartner::forEvent($event) !== null,
                ]);
        }

        return view('boost.index', [
            'campaigns' => $campaigns,
            'roles' => $roles,
            'selectedRole' => $role,
            'eventsData' => $eventsData,
        ]);
    }

    /**
     * Quick Boost / Advanced Boost creation page
     */
    public function create(Request $request)
    {
        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::with(['roles', 'tickets'])->findOrFail($eventId);

        if (! auth()->user()->canEditEvent($event)) {
            abort(403);
        }

        if ($event->is_draft) {
            abort(403);
        }

        // An event owned by a partner's schedule is boosted as a request to that partner,
        // whichever of the event's schedules the boost was started from.
        if ($partner = BoostPartner::forEvent($event)) {
            return app(BoostPartnerController::class)->create($event, $partner);
        }

        // Get the role for this boost
        $role = null;
        if ($request->role_id) {
            $roleId = UrlUtils::decodeId($request->role_id);
            $role = $event->roles->firstWhere('id', $roleId);
        }
        if (! $role) {
            $role = (new ScheduleForEvent($event))->getViewableRole();
        }

        if (! $role) {
            abort(404);
        }

        // Require Pro plan for boost
        if (! $role->isPro()) {
            return redirect()->back()->with('error', __('messages.pro_feature_required'));
        }

        // Require verified phone for boost (hosted mode only)
        if (config('app.hosted') && ! config('app.is_testing') && ! auth()->user()->hasVerifiedPhone()) {
            return redirect()->to(route('profile.edit').'?highlight=phone#section-profile')
                ->with('error', __('messages.phone_required_for_boost'));
        }

        // Check concurrent boost limit (trust-based)
        $completedCampaigns = BoostCampaign::meta()
            ->where('role_id', $role->id)
            ->where('status', 'completed')
            ->count();

        // ::meta() matters: network promotions have their own cap
        // (ads.native_max_concurrent), so letting them count here would let one channel
        // starve the other.
        $activeCampaigns = BoostCampaign::meta()
            ->where('role_id', $role->id)
            ->whereIn('status', ['active', 'pending_payment'])
            ->count();

        $maxConcurrent = config('app.hosted')
            ? ScheduleLimits::calculateBoostMaxConcurrentForCompletedCount($completedCampaigns)
            : (int) config('services.meta.max_concurrent_boosts', 3);

        // Generate defaults
        $metaService = $this->getMetaService();
        $defaults = $metaService->generateQuickBoostDefaults($event);

        // Build human-readable geo description (shared with partner requests and the API).
        $geoDescription = BoostAudience::geo($defaults['targeting'] ?? [], $event);

        $isAdvanced = $request->boolean('advanced');
        $isFirstTime = ! BoostCampaign::where('user_id', auth()->id())->exists();

        // Cap default budget to role's max
        $maxBudget = (new ScheduleLimits($role))->getBoostMaxBudget();
        $defaults['budget'] = min($defaults['budget'], $maxBudget);

        $view = $isAdvanced ? 'boost.create-advanced' : 'boost.create';

        $currencyCode = config('services.meta.default_currency', 'USD');
        $currencySymbol = MoneyUtils::symbol($currencyCode);

        return view($view, [
            'event' => $event,
            'role' => $role,
            'defaults' => $defaults,
            'activeCampaigns' => $activeCampaigns,
            'maxConcurrent' => $maxConcurrent,
            'isFirstTime' => $isFirstTime,
            'stripeKey' => config('services.stripe_platform.key'),
            'markupRate' => config('app.hosted') ? config('services.meta.markup_rate', 0.20) : 0,
            'minBudget' => config('services.meta.min_budget', 10),
            'maxBudget' => $maxBudget,
            'currencySymbol' => $currencySymbol,
            'isTesting' => config('app.is_testing'),
            'isHosted' => config('app.hosted'),
            'boostCredit' => $role->boost_credit,
            'pmLastFour' => $role->pm_last_four,
            'pmType' => $role->pm_type,
            'roleLanguage' => $role->language_code,
            'geoDescription' => $geoDescription,
        ]);
    }

    /**
     * Store a new boost campaign
     */
    public function store(Request $request)
    {
        $isAjax = $request->ajax() || $request->wantsJson();

        $partnerEvent = $request->event_id ? Event::find(UrlUtils::decodeId($request->event_id)) : null;
        if ($partnerEvent && ($partner = BoostPartner::forEvent($partnerEvent))) {
            // The partner was switched on while this form was open, and the card may already have
            // been charged for the platform's own boost. The boost is a request to the partner,
            // who is paid separately, so that payment goes back.
            app(BoostBillingService::class)->abandonPaymentIntent($request->payment_intent_id, 'boost_partner_request', 'boost_abandon_', (int) $partnerEvent->id, 'boost', (int) auth()->id());

            return app(BoostPartnerController::class)->store($request, $partnerEvent, $partner);
        }

        $request->validate([
            'event_id' => 'required|string',
            'role_id' => 'required|string',
            'budget' => 'required|numeric|min:'.config('services.meta.min_budget').'|max:'.config('services.meta.max_budget'),
            'payment_intent_id' => 'nullable|string',
            'headline' => 'nullable|string|max:40',
            'primary_text' => 'nullable|string|max:125',
            'description' => 'nullable|string|max:30',
            'call_to_action' => 'nullable|string|max:30',
            'budget_type' => 'required|in:daily,lifetime',
            'objective' => 'nullable|in:OUTCOME_AWARENESS,OUTCOME_TRAFFIC,OUTCOME_ENGAGEMENT',
            'targeting' => 'nullable|json',
            'placements' => 'nullable|json',
            // The form posts plain days. A day is midnight, so `after_or_equal:now` refused today
            // itself, which is what the advanced form opens with - and on a hosted install the
            // card is confirmed before this request, so the advertiser had already paid. A day
            // back is allowed too: a day picked in somebody's own evening can be yesterday on
            // this server's clock. Whatever is already behind us starts now (below).
            'scheduled_start' => 'nullable|date|after_or_equal:yesterday',
            'scheduled_end' => 'nullable|date|after:scheduled_start|after:now',
        ]);

        $eventId = UrlUtils::decodeId($request->event_id);
        $roleId = UrlUtils::decodeId($request->role_id);

        $event = Event::with(['roles', 'tickets'])->findOrFail($eventId);

        if (! auth()->user()->canEditEvent($event)) {
            abort(403);
        }

        if ($event->is_draft) {
            abort(403);
        }

        $role = $event->roles->firstWhere('id', $roleId);
        if (! $role) {
            abort(403);
        }

        // Require Pro plan for boost
        if (! $role->isPro()) {
            if ($isAjax) {
                return response()->json(['error' => __('messages.pro_feature_required')], 403);
            }

            return redirect()->back()->with('error', __('messages.pro_feature_required'));
        }

        // Check budget against trust-based limit
        $boostMaxBudget = (new ScheduleLimits($role))->getBoostMaxBudget();
        if ((float) $request->budget > $boostMaxBudget) {
            if ($isAjax) {
                return response()->json(['error' => __('messages.boost_exceeds_limit', ['limit' => MoneyUtils::format($boostMaxBudget, config('services.meta.default_currency', 'USD'))])], 422);
            }

            return back()->with('error', __('messages.boost_exceeds_limit', ['limit' => MoneyUtils::format($boostMaxBudget, config('services.meta.default_currency', 'USD'))]));
        }

        // Require verified phone for boost (hosted mode only)
        if (config('app.hosted') && ! config('app.is_testing') && ! auth()->user()->hasVerifiedPhone()) {
            if ($isAjax) {
                return response()->json([
                    'error' => __('messages.phone_required_for_boost'),
                    'redirect' => route('profile.edit').'?highlight=phone#section-profile',
                ], 403);
            }

            return redirect()->to(route('profile.edit').'?highlight=phone#section-profile')
                ->with('error', __('messages.phone_required_for_boost'));
        }

        // Prevent duplicate campaigns from the same payment
        if ($request->payment_intent_id) {
            $existingCampaign = BoostCampaign::where('stripe_payment_intent_id', $request->payment_intent_id)->first();
            if ($existingCampaign) {
                if ($existingCampaign->user_id === auth()->id()) {
                    $url = route('boost.show', ['hash' => $existingCampaign->hashedId()]);
                    if ($isAjax) {
                        return response()->json(['redirect' => $url]);
                    }

                    return redirect($url)->with('success', __('messages.boost_created'));
                }

                if ($isAjax) {
                    return response()->json(['error' => __('messages.boost_payment_failed')], 422);
                }

                return back()->with('error', __('messages.boost_payment_failed'));
            }
        }

        // Generate defaults for fields not provided
        $metaService = $this->getMetaService();
        $defaults = $metaService->generateQuickBoostDefaults($event);

        $budget = (float) $request->budget;
        $budgetType = $request->budget_type ?? 'lifetime';
        $markupRate = config('app.hosted') ? config('services.meta.markup_rate', 0.20) : 0;

        // Check concurrent boost limit and create campaign atomically
        DB::beginTransaction();
        try {
            DB::table('roles')->where('id', $roleId)->lockForUpdate()->first();

            // Meta-only: network promotions are capped separately by
            // ads.native_max_concurrent in PromotionController::store().
            $activeCampaigns = BoostCampaign::meta()
                ->where('role_id', $roleId)
                ->whereIn('status', ['active', 'pending_payment'])
                ->count();

            $completedCampaigns = BoostCampaign::meta()
                ->where('role_id', $roleId)
                ->where('status', 'completed')
                ->count();

            $maxConcurrent = config('app.hosted')
                ? ScheduleLimits::calculateBoostMaxConcurrentForCompletedCount($completedCampaigns)
                : (int) config('services.meta.max_concurrent_boosts', 3);

            if ($activeCampaigns >= $maxConcurrent) {
                DB::rollBack();
                if ($isAjax) {
                    return response()->json(['error' => __('messages.boost_max_concurrent')], 422);
                }

                return back()->with('error', __('messages.boost_max_concurrent'));
            }

            // "Today" means from now on, never from midnight: the ad set is not handed a start
            // time that has passed.
            $scheduledStart = $request->scheduled_start
                ? Carbon::parse($request->scheduled_start)
                : $defaults['scheduled_start'];
            if ($scheduledStart->lt(now())) {
                $scheduledStart = now();
            }

            $campaign = BoostCampaign::create([
                'event_id' => $eventId,
                'role_id' => $roleId,
                'user_id' => auth()->id(),
                'name' => 'Boost: '.$event->translatedName(),
                'objective' => $request->objective ?? 'OUTCOME_AWARENESS',
                'status' => 'pending_payment',
                'daily_budget' => $budgetType === 'daily' ? $budget : null,
                'lifetime_budget' => $budgetType === 'lifetime' ? $budget : null,
                'budget_type' => $budgetType,
                'currency_code' => config('services.meta.default_currency', 'USD'),
                'scheduled_start' => $scheduledStart,
                'scheduled_end' => $request->scheduled_end ?? $defaults['scheduled_end'],
                'targeting' => $request->targeting ? json_decode($request->targeting, true) : $defaults['targeting'],
                'placements' => $request->placements ? json_decode($request->placements, true) : null,
                'user_budget' => $budget,
                'billing_status' => config('app.hosted') ? 'pending' : 'charged',
                'stripe_payment_intent_id' => $request->payment_intent_id ?? (config('app.is_testing') ? 'test_pi_'.Str::random(24) : null),
            ]);

            // Set markup_rate explicitly (not via $fillable to prevent mass-assignment)
            $campaign->markup_rate = $markupRate;
            $campaign->save();

            DB::commit();
        } catch (QueryException $e) {
            DB::rollBack();
            // Duplicate payment intent - look up existing campaign
            $existingCampaign = BoostCampaign::where('stripe_payment_intent_id', $request->payment_intent_id)->first();
            if ($existingCampaign && $existingCampaign->user_id === auth()->id()) {
                $url = route('boost.show', ['hash' => $existingCampaign->hashedId()]);
                if ($isAjax) {
                    return response()->json(['redirect' => $url]);
                }

                return redirect($url)->with('success', __('messages.boost_created'));
            }

            if ($isAjax) {
                return response()->json(['error' => __('messages.boost_payment_failed')], 422);
            }

            return back()->with('error', __('messages.boost_payment_failed'));
        }

        // Create ad
        $destinationUrl = $event->getGuestUrl(false, null, true);
        $utmSeparator = str_contains($destinationUrl, '?') ? '&' : '?';
        $destinationUrl .= $utmSeparator.http_build_query([
            'utm_source' => 'boost',
            'utm_medium' => 'paid_social',
            'utm_campaign' => $campaign->hashedId(),
        ]);
        try {
            BoostAd::create([
                'boost_campaign_id' => $campaign->id,
                'headline' => $request->headline ?? $defaults['headline'],
                'primary_text' => $request->primary_text ?? $defaults['primary_text'],
                'description' => $request->description ?? $defaults['description'],
                'call_to_action' => $request->call_to_action ?? $defaults['call_to_action'],
                'image_url' => $defaults['image_url'],
                'destination_url' => $destinationUrl,
                'variant' => 'A',
                'status' => 'pending',
            ]);
        } catch (\Exception $e) {
            Log::error('Boost ad creation failed', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
            $campaign->update(['status' => 'failed']);
            if (config('app.hosted') && ! config('app.is_testing')) {
                $billingService = new BoostBillingService;
                $billingService->cancelPaymentIntent($campaign->fresh());
            }

            if ($isAjax) {
                return response()->json(['error' => __('messages.boost_payment_failed')], 422);
            }

            return back()->with('error', __('messages.boost_payment_failed'));
        }

        // Confirm payment (credit, testing/selfhosted, or Stripe)
        $billingService = new BoostBillingService;
        $totalCost = $campaign->getTotalCost();
        $role = Role::find($roleId);

        if ($role && $role->boost_credit >= $totalCost) {
            // Pay with boost credit (lock role to prevent race condition)
            $creditPaid = DB::transaction(function () use ($roleId, $campaign, $totalCost) {
                $role = Role::lockForUpdate()->find($roleId);
                if (! $role || $role->boost_credit < $totalCost) {
                    return false;
                }
                $role->decrement('boost_credit', $totalCost);
                $campaign->update([
                    'total_charged' => $totalCost,
                    'billing_status' => 'charged',
                    'stripe_payment_intent_id' => null,
                ]);
                BoostBillingRecord::create([
                    'boost_campaign_id' => $campaign->id,
                    'type' => 'charge',
                    'amount' => $totalCost,
                    'meta_spend' => $campaign->user_budget,
                    'markup_amount' => $campaign->getMarkupAmount(),
                    'status' => 'completed',
                    'notes' => 'Paid with boost credit',
                ]);

                return true;
            });
            if ($creditPaid) {
                $paymentConfirmed = true;
            } elseif (! config('app.hosted') || config('app.is_testing')) {
                $campaign->update([
                    'total_charged' => config('app.hosted') ? $totalCost : 0,
                    'billing_status' => 'charged',
                ]);
                $paymentConfirmed = true;
            } else {
                if (! $request->payment_intent_id) {
                    $campaign->update(['status' => 'failed']);

                    if ($isAjax) {
                        return response()->json(['error' => __('messages.boost_payment_failed')], 422);
                    }

                    return back()->with('error', __('messages.boost_payment_failed'));
                }
                $paymentConfirmed = $billingService->confirmPayment($campaign, $request->payment_intent_id);
            }
        } elseif (! config('app.hosted') || config('app.is_testing')) {
            $campaign->update([
                'total_charged' => config('app.hosted') ? $totalCost : 0,
                'billing_status' => 'charged',
            ]);
            $paymentConfirmed = true;
        } else {
            if (! $request->payment_intent_id) {
                $campaign->update(['status' => 'failed']);

                if ($isAjax) {
                    return response()->json(['error' => __('messages.boost_payment_failed')], 422);
                }

                return back()->with('error', __('messages.boost_payment_failed'));
            }
            $paymentConfirmed = $billingService->confirmPayment($campaign, $request->payment_intent_id);
        }

        if (! $paymentConfirmed) {
            $campaign->update(['status' => 'failed']);
            $billingService->cancelPaymentIntent($campaign->fresh());

            if ($isAjax) {
                return response()->json(['error' => __('messages.boost_payment_failed')], 422);
            }

            return back()->with('error', __('messages.boost_payment_failed'));
        }

        // Update status and dispatch campaign creation job
        $campaign->update(['status' => 'active']);

        AuditService::log(AuditService::BOOST_CREATE, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);

        CreateBoostCampaign::dispatch($campaign);

        $url = route('boost.show', ['hash' => $campaign->hashedId()]);
        if ($isAjax) {
            return response()->json(['redirect' => $url]);
        }

        return redirect($url)->with('success', __('messages.boost_created'));
    }

    /**
     * Campaign detail + analytics
     */
    public function show(string $hash)
    {
        $id = UrlUtils::decodeIdOrFail($hash);
        $campaign = BoostCampaign::with(['event', 'role', 'ads', 'billingRecords'])
            ->findOrFail($id);

        // A partner boost has its own rules (the partner reaches it whatever became of the event
        // or its schedule; a Business only while it can still edit the event).
        if ($campaign->isPartner()) {
            return app(BoostPartnerController::class)->showCampaign($campaign);
        }

        if ($campaign->user_id !== auth()->id()) {
            if (! $campaign->event || ! auth()->user()->canEditEvent($campaign->event)) {
                abort(403);
            }
        }

        // Same ownership checks either way; only the reporting differs.
        if ($campaign->isNetwork()) {
            $analytics = app(PromotionAnalyticsService::class);

            return view('boost.show-network', [
                'campaign' => $campaign,
                'summary' => $analytics->summary($campaign),
                'dailySeries' => $analytics->dailySeries($campaign)->all(),
                'countries' => $analytics->countries($campaign),
                'placements' => $analytics->placementSummary($campaign),
                'conversions' => $analytics->conversions($campaign),
            ]);
        }

        return view('boost.show', [
            'campaign' => $campaign,
        ]);
    }

    /**
     * Pause/resume a campaign
     */
    public function togglePause(string $hash)
    {
        $id = UrlUtils::decodeIdOrFail($hash);
        $campaign = BoostCampaign::with('event')->findOrFail($id);

        if ($campaign->user_id !== auth()->id()) {
            if (! $campaign->event || ! auth()->user()->canEditEvent($campaign->event)) {
                abort(403);
            }
        }

        // A network promotion is served by this platform, so pausing is purely local -
        // there is nothing to tell Meta, and no meta_campaign_id will ever exist. Without
        // this branch the guard below would reject every pause/resume on the channel.
        // A partner boost has no pause: an edit pauses it for approval, and Stop ends it.
        if ($campaign->isPartner()) {
            return back()->with('error', __('messages.boost_partner_use_stop'));
        }

        if ($campaign->isNetwork()) {
            return $this->toggleNetworkPause($campaign);
        }

        if (! $campaign->meta_campaign_id) {
            return back()->with('error', __('messages.boost_not_ready'));
        }

        $metaService = $this->getMetaService();

        if ($campaign->isActive()) {
            $success = $metaService->pauseCampaign($campaign);
            if ($success) {
                DB::transaction(function () use ($campaign) {
                    $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
                    if ($campaign->isActive()) {
                        $campaign->update(['status' => 'paused', 'meta_status' => 'PAUSED']);
                    }
                });

                AuditService::log(AuditService::BOOST_PAUSE, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);
            }

            return back()->with($success ? 'success' : 'error',
                $success ? __('messages.boost_paused') : __('messages.boost_pause_failed'));
        }

        if ($campaign->isPaused()) {
            $success = $metaService->resumeCampaign($campaign);
            if ($success) {
                DB::transaction(function () use ($campaign) {
                    $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
                    if ($campaign->isPaused()) {
                        $campaign->update(['status' => 'active', 'meta_status' => 'ACTIVE', 'budget_alert_sent_at' => null]);
                    }
                });

                AuditService::log(AuditService::BOOST_RESUME, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);
            }

            return back()->with($success ? 'success' : 'error',
                $success ? __('messages.boost_resumed') : __('messages.boost_resume_failed'));
        }

        return back()->with('error', __('messages.boost_cannot_toggle'));
    }

    /**
     * Pause or resume an on-network promotion.
     *
     * Purely a local status flip: delivery is decided by PromotionService's candidate
     * query, which only considers active campaigns. The snapshot is dropped so the change
     * takes effect immediately rather than after the cache TTL.
     */
    private function toggleNetworkPause(BoostCampaign $campaign)
    {
        if (! $campaign->isActive() && ! $campaign->isPaused()) {
            return back()->with('error', __('messages.boost_cannot_toggle'));
        }

        $paused = $campaign->isActive();

        DB::transaction(function () use ($campaign, $paused) {
            $locked = BoostCampaign::lockForUpdate()->find($campaign->id);

            if ($paused && $locked->isActive()) {
                $locked->update(['status' => 'paused']);
            } elseif (! $paused && $locked->isPaused()) {
                // Clearing the alert flag lets the 75% budget warning fire again for the
                // remainder of the run, as it does on the Meta side.
                $locked->update(['status' => 'active', 'budget_alert_sent_at' => null]);
            }
        });

        app(PromotionService::class)->forgetCandidates();

        AuditService::log(
            $paused ? AuditService::BOOST_PAUSE : AuditService::BOOST_RESUME,
            auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id
        );

        return back()->with('success', $paused ? __('messages.boost_paused') : __('messages.boost_resumed'));
    }

    /**
     * Cancel a campaign
     */
    public function cancel(string $hash)
    {
        $id = UrlUtils::decodeIdOrFail($hash);
        $campaign = BoostCampaign::with('event')->findOrFail($id);

        if ($campaign->user_id !== auth()->id()) {
            if (! $campaign->event || ! auth()->user()->canEditEvent($campaign->event)) {
                abort(403);
            }
        }

        // Cancelling DELETES the campaign at Meta and refunds through the platform; a partner
        // boost is withdrawn or stopped instead (BoostPartnerController), which keeps its spend.
        if ($campaign->isPartner()) {
            return back()->with('error', __('messages.boost_partner_use_stop'));
        }

        if (! $campaign->canBeCancelled()) {
            return back()->with('error', __('messages.boost_cannot_cancel'));
        }

        // Update status in a transaction with locking (before Meta deletion, which is irreversible)
        $cancelled = DB::transaction(function () use ($campaign) {
            $campaign = BoostCampaign::lockForUpdate()->find($campaign->id);
            if (! $campaign->canBeCancelled()) {
                return false;
            }
            $campaign->update([
                'status' => 'cancelled',
                'meta_status' => $campaign->meta_campaign_id ? 'DELETED' : null,
            ]);

            return true;
        });

        if (! $cancelled) {
            return back()->with('error', __('messages.boost_cannot_cancel'));
        }

        AuditService::log(AuditService::BOOST_CANCEL, auth()->id(), 'BoostCampaign', $campaign->id, null, null, 'role_id:'.$campaign->role_id);

        if ($campaign->meta_campaign_id) {
            $metaService = $this->getMetaService();
            $deleted = $metaService->deleteCampaign($campaign);
            if (! $deleted) {
                Log::warning('Boost Meta campaign deletion failed after local cancellation', [
                    'campaign_id' => $campaign->id,
                    'meta_campaign_id' => $campaign->meta_campaign_id,
                ]);
            }
        }

        // Attempt refund outside the transaction (billing methods handle their own locking)
        $campaign->refresh();
        if (! in_array($campaign->billing_status, ['refunded', 'partially_refunded'])) {
            if (! $campaign->stripe_payment_intent_id && $campaign->billing_status === 'charged') {
                // Credit-paid campaign - return the UNDELIVERED portion to the wallet.
                // This used to hand back total_charged in full without subtracting delivered
                // spend, so a campaign could be run to near-exhaustion and then cancelled for a
                // complete refund. refundOnCancellation() syncs spend first and returns only
                // what was never delivered.
                (new BoostBillingService)->refundOnCancellation($campaign);
            } elseif (config('app.hosted') && ! config('app.is_testing')) {
                $billingService = new BoostBillingService;

                if ($campaign->billing_status === 'pending') {
                    // Payment may not have been confirmed yet - cancel the intent
                    if ($campaign->stripe_payment_intent_id) {
                        $billingService->cancelPaymentIntent($campaign);
                    }
                } else {
                    // Sync actual_spend from Meta before refund to prevent over-refund
                    if ($campaign->meta_campaign_id && $campaign->actual_spend === null) {
                        try {
                            $metaService = $this->getMetaService();
                            $insights = $metaService->fetchCampaignInsights($campaign);
                            if ($insights && isset($insights['spend'])) {
                                $campaign->update([
                                    'actual_spend' => (float) $insights['spend'],
                                    'analytics_synced_at' => now(),
                                ]);
                                $campaign->refresh();
                            }
                        } catch (\Exception $e) {
                            Log::warning('Failed to sync Meta spend before boost refund', [
                                'campaign_id' => $campaign->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }

                    $refunded = $billingService->refundOnCancellation($campaign);

                    if (! $refunded) {
                        Log::warning('Boost cancellation refund failed', [
                            'campaign_id' => $campaign->id,
                        ]);
                    }
                }
            }
        }

        return back()->with('success', __('messages.boost_cancelled'));
    }

    /**
     * AJAX: Generate AI ad copy from event data
     */
    public function generateContent(Request $request)
    {
        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::with(['roles', 'tickets'])->findOrFail($eventId);

        if (! auth()->user()->canEditEvent($event)) {
            abort(403);
        }

        if ($event->is_draft) {
            abort(403);
        }

        $metaService = $this->getMetaService();
        $defaults = $metaService->generateQuickBoostDefaults($event);

        return response()->json([
            'headline' => $defaults['headline'],
            'primary_text' => $defaults['primary_text'],
            'description' => $defaults['description'],
            'call_to_action' => $defaults['call_to_action'],
        ]);
    }

    /**
     * AJAX: Search Meta interests
     */
    public function searchInterests(Request $request)
    {
        $request->validate(['q' => 'required|string|min:2|max:100']);

        $metaService = $this->getMetaService();
        $results = $metaService->searchInterests($request->q);

        return response()->json($results);
    }

    /**
     * AJAX: Estimate reach
     */
    public function estimateReach(Request $request)
    {
        $request->validate(['targeting' => 'required|json']);

        $metaService = $this->getMetaService();
        $targeting = json_decode($request->targeting, true);
        if (! is_array($targeting)) {
            return response()->json(['error' => 'Invalid targeting data'], 422);
        }
        $result = $metaService->estimateReach($targeting);

        return response()->json($result);
    }

    /**
     * Create a Stripe Payment Intent for the boost (AJAX)
     */
    public function createPaymentIntent(Request $request)
    {
        $request->validate([
            'event_id' => 'required|string',
            'budget' => 'required|numeric|min:'.config('services.meta.min_budget').'|max:'.config('services.meta.max_budget'),
            'previous_payment_intent_id' => 'nullable|string',
        ]);

        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::findOrFail($eventId);

        if (! auth()->user()->canEditEvent($event)) {
            abort(403);
        }

        if ($event->is_draft) {
            abort(403);
        }

        // A boost of this event is a request to its partner, paid to the partner: nothing is
        // charged here (a form opened before the partner was switched on asks anyway).
        if ($partner = BoostPartner::forEvent($event)) {
            return response()->json(['error' => __('messages.boost_partner_promotion_refused', ['page' => $partner->displayName()])], 422);
        }

        $budget = (float) $request->budget;
        $markupRate = config('app.hosted') ? config('services.meta.markup_rate', 0.20) : 0;
        $totalAmount = round($budget * (1 + $markupRate), 2);

        // Check if role has enough boost credit to cover the total
        $event->loadMissing('roles');
        $role = $request->role_id
            ? $event->roles->firstWhere('id', UrlUtils::decodeId($request->role_id))
            : (new ScheduleForEvent($event))->getViewableRole();

        // Check budget against trust-based limit
        if ($role) {
            $boostMaxBudget = (new ScheduleLimits($role))->getBoostMaxBudget();
            if ($budget > $boostMaxBudget) {
                return response()->json(['error' => __('messages.boost_exceeds_limit', ['limit' => MoneyUtils::format($boostMaxBudget, config('services.meta.default_currency', 'USD'))])], 422);
            }
        }

        if ($role && $role->boost_credit >= $totalAmount) {
            return response()->json([
                'use_credit' => true,
                'credit_balance' => $role->boost_credit,
                'total_amount' => $totalAmount,
            ]);
        }

        if (config('app.is_testing')) {
            $fakeId = 'test_pi_'.Str::random(24);

            return response()->json([
                'client_secret' => $fakeId.'_secret_test',
                'payment_intent_id' => $fakeId,
                'total_amount' => $totalAmount,
            ]);
        }

        $amountInCents = (int) round($totalAmount * 100);

        try {
            $stripe = new StripeClient(config('services.stripe_platform.secret'));

            // Cancel previous payment intent if provided
            if ($request->previous_payment_intent_id) {
                try {
                    $previous = $stripe->paymentIntents->retrieve($request->previous_payment_intent_id);
                    // Only one this form made for this event and this person: the id is the
                    // request's, and anything else on the account (another advertiser's
                    // checkout, a boost partner's fee waiting on 3-D Secure) must not be cancelled.
                    if (! BoostBillingService::intentIsFor($previous->metadata ? $previous->metadata->toArray() : [], 'boost', (int) $eventId, (int) auth()->id())) {
                        Log::warning('Previous payment intent is not this checkout\'s', [
                            'previous_id' => $request->previous_payment_intent_id,
                            'expected_event_id' => $eventId,
                        ]);
                    } elseif (in_array($previous->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'])) {
                        $stripe->paymentIntents->cancel($request->previous_payment_intent_id);
                    }
                } catch (\Exception $e) {
                    // Non-critical - previous intent may already be cancelled or expired
                    Log::info('Could not cancel previous payment intent', [
                        'previous_id' => $request->previous_payment_intent_id,
                        'reason' => $e->getMessage(),
                    ]);
                }
            }

            $params = [
                'amount' => $amountInCents,
                'currency' => strtolower(config('services.meta.default_currency', 'USD')),
                'payment_method_types' => ['card'],
                'metadata' => [
                    'type' => 'boost',
                    'event_id' => $eventId,
                    // Who made it: only they can have it given back or cancelled from a request
                    // (BoostBillingService::intentIsFor()), and only their campaign can take it.
                    'user_id' => (string) auth()->id(),
                    'user_budget' => $budget,
                    'markup_rate' => $markupRate,
                ],
                'description' => "Boost: {$event->translatedName()}",
            ];

            // Attach Stripe customer so saved payment methods are available
            $customerSessionClientSecret = null;
            if ($role && $role->stripe_id) {
                $params['customer'] = $role->stripe_id;

                try {
                    $customerSession = $stripe->customerSessions->create([
                        'customer' => $role->stripe_id,
                        'components' => [
                            'payment_element' => [
                                'enabled' => true,
                                'features' => [
                                    'payment_method_redisplay' => 'enabled',
                                ],
                            ],
                        ],
                    ]);
                    $customerSessionClientSecret = $customerSession->client_secret;
                } catch (\Exception $e) {
                    // Non-critical - fall back to manual card entry
                    Log::info('Could not create customer session for boost', [
                        'role_id' => $role->id,
                        'reason' => $e->getMessage(),
                    ]);
                }
            }

            $paymentIntent = $stripe->paymentIntents->create($params);

            return response()->json([
                'client_secret' => $paymentIntent->client_secret,
                'payment_intent_id' => $paymentIntent->id,
                'total_amount' => $totalAmount,
                'has_saved_card' => $role && ! empty($role->pm_last_four),
                'pm_last_four' => $role?->pm_last_four,
                'customer_session_client_secret' => $customerSessionClientSecret,
            ]);
        } catch (\Exception $e) {
            Log::error('Stripe payment intent creation failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => __('messages.payment_error')], 500);
        }
    }

    /**
     * AJAX: Regenerate ad copy defaults in English
     */
    public function translateDefaults(Request $request)
    {
        $eventId = UrlUtils::decodeId($request->event_id);
        $event = Event::with(['roles', 'tickets'])->findOrFail($eventId);

        if (! auth()->user()->canEditEvent($event)) {
            abort(403);
        }

        if ($event->is_draft) {
            abort(403);
        }

        $metaService = $this->getMetaService();

        $originalLocale = app()->getLocale();
        app()->setLocale('en');
        $defaults = $metaService->generateQuickBoostDefaults($event);
        app()->setLocale($originalLocale);

        return response()->json([
            'headline' => $defaults['headline'],
            'primary_text' => $defaults['primary_text'],
            'description' => $defaults['description'],
        ]);
    }

    protected static function countryName(string $code): string
    {
        $map = [
            'US' => 'United States', 'GB' => 'United Kingdom', 'CA' => 'Canada',
            'AU' => 'Australia', 'DE' => 'Germany', 'FR' => 'France',
            'ES' => 'Spain', 'IT' => 'Italy', 'NL' => 'Netherlands',
            'BR' => 'Brazil', 'MX' => 'Mexico', 'IL' => 'Israel',
            'PT' => 'Portugal', 'IE' => 'Ireland', 'NZ' => 'New Zealand',
            'AT' => 'Austria', 'CH' => 'Switzerland', 'BE' => 'Belgium',
            'SE' => 'Sweden', 'NO' => 'Norway', 'DK' => 'Denmark',
            'FI' => 'Finland', 'JP' => 'Japan', 'KR' => 'South Korea',
            'IN' => 'India', 'AR' => 'Argentina', 'CL' => 'Chile',
            'CO' => 'Colombia', 'PL' => 'Poland', 'RU' => 'Russia',
            'ZA' => 'South Africa', 'EE' => 'Estonia', 'SA' => 'Saudi Arabia',
            'AE' => 'United Arab Emirates', 'EG' => 'Egypt',
        ];

        return $map[strtoupper($code)] ?? strtoupper($code);
    }
}
