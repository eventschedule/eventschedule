<?php

namespace App\Http\Controllers;

use App\Actions\Promotions\BuyBoost;
use App\Actions\Promotions\BuyBoostInput;
use App\Actions\Promotions\BuyBoostRefused;
use App\Actions\Promotions\CancelBoost;
use App\Actions\Promotions\OpenBoostPayment;
use App\Actions\Promotions\OpenBoostPaymentInput;
use App\Actions\Promotions\PauseOrResumeBoost;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\Event;
use App\Models\Role;
use App\Services\Promotions\BoostAudience;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\MetaAdsService;
use App\Services\Promotions\MetaAdsServiceFake;
use App\Services\Promotions\PromotionAnalyticsService;
use App\Services\Schedules\ScheduleLimits;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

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

    /** The schedules a boost of this event can be made for: the ones on it that the person asking runs. */
    private function payingSchedules(Event $event): Collection
    {
        $event->loadMissing('roles.subscriptions');

        return $event->roles->filter(fn (Role $role) => auth()->user()->isEditor($role->subdomain))
            ->sortByDesc(fn (Role $role) => (int) $role->id === (int) $event->creator_role_id)->values();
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
        $payers = $this->payingSchedules($event);
        $role = $payers->firstWhere('id', UrlUtils::decodeId($request->role_id)) ?? $payers->first();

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

        $role = $this->payingSchedules($event)->firstWhere('id', $roleId);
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

        $outcome = (new BuyBoost($this->getMetaService()))->handle(new BuyBoostInput(
            event: $event,
            role: $role,
            eventId: $eventId,
            roleId: $roleId,
            userId: auth()->id(),
            budget: (float) $request->budget,
            budgetType: $request->budget_type ?? 'lifetime',
            objective: $request->objective,
            targeting: $request->targeting,
            placements: $request->placements,
            scheduledStart: $request->scheduled_start,
            scheduledEnd: $request->scheduled_end,
            headline: $request->headline,
            primaryText: $request->primary_text,
            description: $request->description,
            callToAction: $request->call_to_action,
            paymentIntentId: $request->payment_intent_id,
        ));

        if ($outcome instanceof BuyBoostRefused) {
            $message = $outcome->code === BuyBoostRefused::MAX_CONCURRENT
                ? __('messages.boost_max_concurrent')
                : __('messages.boost_payment_failed');

            if ($isAjax) {
                return response()->json(['error' => $message], 422);
            }

            return back()->with('error', $message);
        }

        $url = route('boost.show', ['hash' => $outcome->campaign->hashedId()]);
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

        // A partner boost has no pause: an edit pauses it for approval, and Stop ends it.
        if ($campaign->isPartner()) {
            return back()->with('error', __('messages.boost_partner_use_stop'));
        }

        [$key, $message] = match ((new PauseOrResumeBoost($this->getMetaService()))->handle($campaign, auth()->id())) {
            PauseOrResumeBoost::PAUSED => ['success', 'messages.boost_paused'],
            PauseOrResumeBoost::PAUSE_FAILED => ['error', 'messages.boost_pause_failed'],
            PauseOrResumeBoost::RESUMED => ['success', 'messages.boost_resumed'],
            PauseOrResumeBoost::RESUME_FAILED => ['error', 'messages.boost_resume_failed'],
            PauseOrResumeBoost::NOT_READY => ['error', 'messages.boost_not_ready'],
            default => ['error', 'messages.boost_cannot_toggle'],
        };

        return back()->with($key, __($message));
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

        if (! (new CancelBoost($this->getMetaService()))->handle($campaign, auth()->id())) {
            return back()->with('error', __('messages.boost_cannot_cancel'));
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

        $payers = $this->payingSchedules($event);
        $role = $request->role_id
            ? $payers->firstWhere('id', UrlUtils::decodeId($request->role_id))
            : $payers->first();
        if (! $role) {
            abort(403);
        }

        // Check budget against trust-based limit
        $boostMaxBudget = (new ScheduleLimits($role))->getBoostMaxBudget();
        if ($budget > $boostMaxBudget) {
            return response()->json(['error' => __('messages.boost_exceeds_limit', ['limit' => MoneyUtils::format($boostMaxBudget, config('services.meta.default_currency', 'USD'))])], 422);
        }

        $answer = (new OpenBoostPayment)->handle(new OpenBoostPaymentInput(
            event: $event,
            role: $role,
            userId: auth()->id(),
            budget: $budget,
            previousPaymentIntentId: $request->previous_payment_intent_id,
        ));

        return $answer === null
            ? response()->json(['error' => __('messages.payment_error')], 500)
            : response()->json($answer);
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
}
