{{-- The design's Plan card (2026-11-24): lifted (.ap-hero), the plan's name large with its term
     beside it, the date it runs to in its own left-aligned column, and each allowance as a label,
     a large figure "of 1,000 sent" with what is left on the right, then a thin bar. --}}
<style {!! nonce_attr() !!}>
    .plan-card {
      padding: clamp(1.25rem, 3vw, 1.75rem);
    }
    .plan-card .plan-hero {
      gap: 1.25rem 3rem;
    }
    .plan-card .plan-hero > .min-w-0 {
      flex: 1 1 13.75rem;
    }
    .plan-card .plan-hero-kicker {
      font-size: 0.75rem;
    }
    .plan-card .plan-hero-name {
      display: flex;
      flex-wrap: wrap;
      align-items: baseline;
      gap: 0.25rem 0.75rem;
      margin-top: 0.375rem;
      font-size: clamp(1.875rem, 5vw, 2.5rem);
      line-height: 1.05;
      letter-spacing: -0.03em;
    }
    .plan-card .plan-hero-term {
      margin-inline-start: 0;
      font-size: 1rem;
      font-weight: 400;
    }
    .plan-card .plan-hero-side {
      text-align: start;
    }
    .plan-card .plan-hero-date {
      margin-top: 0.25rem;
      letter-spacing: -0.015em;
    }
    .plan-card .plan-usage {
      grid-template-columns: repeat(auto-fit, minmax(13.75rem, 1fr));
      gap: 1.25rem 2rem;
      margin-top: 1.5rem;
      padding-top: 1.375rem;
    }
    .plan-meter {
      display: flex;
      flex-direction: column;
      gap: 0.625rem;
      min-width: 0;
    }
    .plan-meter-label {
      font-size: 0.75rem;
      font-weight: 600;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: rgb(var(--ap-ink-3));
    }
    .plan-meter-line {
      display: flex;
      flex-wrap: wrap;
      align-items: baseline;
      justify-content: space-between;
      gap: 0.25rem 0.75rem;
      font-variant-numeric: tabular-nums;
    }
    .plan-meter-of {
      font-size: 0.9375rem;
      color: rgb(var(--ap-ink));
    }
    .plan-meter-figure,
    .plan-meter-big {
      font-size: 1.25rem;
      font-weight: 700;
      letter-spacing: -0.015em;
      color: rgb(var(--ap-ink));
    }
    .plan-meter-left,
    .plan-meter-note {
      font-size: 0.875rem;
      color: rgb(var(--ap-ink-2));
    }
    .plan-meter-left {
      white-space: nowrap;
    }
    .plan-meter-left.is-out {
      font-weight: 600;
      color: rgb(180 83 9);
    }
    .dark .plan-meter-left.is-out {
      color: rgb(251 191 36);
    }
    .plan-meter-track {
      height: 0.375rem;
      overflow: hidden;
      border-radius: 0.1875rem;
      background: rgb(var(--ap-surface-active));
    }
    .plan-meter-fill {
      height: 100%;
      background: var(--brand-button-bg);
    }
    .plan-meter-fill.is-out {
      background: #f59e0b;
    }
    .plan-meter-more {
      font-size: 0.8125rem;
      font-weight: 600;
      color: var(--brand-blue);
    }
    .plan-meter-more:hover {
      text-decoration: underline;
    }
</style>

<div>
    {{-- The tab above says "Plan": the card does not say it again. --}}
    <div class="ap-card ap-hero rounded-xl plan-card">

        @php
            $subscription = $role->subscription('default');
            $subscriptionStatus = $role->subscriptionStatusLabel();
            $isOwner = auth()->user()->id == $role->user_id;
        @endphp

        {{-- Wind-down notice for an admin-granted plan that is now on a dated runway.
             These owners never started a trial - the plan was comped - so the generic
             "your trial expires" banner below would read as a mistake. Explains what is
             ending, what they keep for free, and what it costs to continue. --}}
        @php
            $isCompedWindDown = $role->plan_source === 'admin'
                && $role->onGenericTrial()
                && $isOwner;
            $windDownPrice = \App\Services\Plans\PlatformPricing::amount(
                $role->plan_type === 'enterprise' ? 'enterprise' : 'pro',
                'monthly'
            );
        @endphp

        @if ($isCompedWindDown)
        <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/20">
            <div class="flex items-start gap-2">
                <svg class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
                <div>
                    <p class="font-medium text-amber-800 dark:text-amber-200">
                        {{ __('messages.comped_plan_ending_title', ['date' => $role->trial_ends_at->format('F j, Y')]) }}
                    </p>
                    <p class="mt-1 text-sm text-amber-700 dark:text-amber-300">
                        {{ __('messages.comped_plan_ending_body', ['price' => plan_price($windDownPrice)]) }}
                    </p>
                </div>
            </div>
        </div>
        @endif

        {{-- Trial Expiration Warning Banner --}}
        @if (! $isCompedWindDown && $role->onGenericTrial() && $role->trialDaysRemaining() <= 30 && $isOwner)
        <div class="mb-6 p-4 rounded-lg {{ $role->trialDaysRemaining() <= 7 ? 'bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800' : 'bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800' }}">
            <div class="flex items-start">
                <svg class="w-5 h-5 {{ $role->trialDaysRemaining() <= 7 ? 'text-red-500' : 'text-yellow-500' }} mt-0.5 me-3 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                </svg>
                <div>
                    <p class="{{ $role->trialDaysRemaining() <= 7 ? 'text-red-800 dark:text-red-200' : 'text-yellow-800 dark:text-yellow-200' }} font-medium">
                        {{ __('messages.trial_expires_in_days', ['days' => $role->trialDaysRemaining()]) }}
                    </p>
                    <p class="{{ $role->trialDaysRemaining() <= 7 ? 'text-red-700 dark:text-red-300' : 'text-yellow-700 dark:text-yellow-300' }} text-sm mt-1">
                        {{ __('messages.add_payment_method_prompt') }}
                    </p>
                </div>
            </div>
        </div>
        @endif

        @php $planTier = (new \App\Services\Schedules\SchedulePlan($role))->actualPlanTier(); @endphp

        {{-- The upgrade case for ads, shown only where it is actually true: this instance
             runs ads, and this schedule is on the tier that carries them. Removing them is a
             concrete Pro benefit alongside removing the free-tier branding. --}}
        @if ($planTier === 'free' && (new \App\Services\Schedules\SchedulePlan($role))->showAds())
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/20">
            <p class="flex items-start gap-2 text-sm text-amber-800 dark:text-amber-200">
                <svg class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                <span>@lang('messages.plan_ads_upgrade_prompt')</span>
            </p>
        </div>
        @endif

        {{-- 2026-11 redesign: the plan as the card's headline, and the date it runs to (or the trial's
             end) on the other side. What else there is to say follows under it as pairs. --}}
        @php
            $heroDate = null;
            $heroDateLabel = null;
            if ($role->onGenericTrial()) {
                [$heroDateLabel, $heroDate] = [__('messages.trial_ends'), $role->trial_ends_at->translatedFormat('F j, Y')];
            } elseif ($subscription && $subscription->onTrial()) {
                [$heroDateLabel, $heroDate] = [__('messages.trial_ends'), $subscription->trial_ends_at->translatedFormat('F j, Y')];
            } elseif ($subscription && $subscription->onGracePeriod()) {
                [$heroDateLabel, $heroDate] = [__('messages.access_until'), $subscription->ends_at->translatedFormat('F j, Y')];
            } elseif (! $subscription && in_array($role->plan_type, ['pro', 'enterprise']) && $role->plan_expires) {
                [$heroDateLabel, $heroDate] = [__('messages.expires_on'), \Carbon\Carbon::parse($role->plan_expires)->translatedFormat('F j, Y')];
            }
        @endphp
        <div class="plan-hero">
            <div class="min-w-0">
                <p class="plan-hero-kicker">{{ __('messages.curent_plan') }}</p>
                <p class="plan-hero-name">
                    @if ($planTier === 'enterprise')
                        {{ __('messages.enterprise') }}
                    @elseif ($planTier === 'pro')
                        {{ __('messages.pro_plan') }}
                    @else
                        {{ __('messages.free_plan') }}
                    @endif
                    @if ($planTier !== 'free' && $role->currentPlanTerm())
                        <span class="plan-hero-term">{{ $role->currentPlanTerm() == 'yearly' ? __('messages.yearly') : __('messages.monthly') }}</span>
                    @endif
                </p>
            </div>
            @if ($heroDate)
            <div class="plan-hero-side">
                <p class="plan-hero-kicker">{{ $heroDateLabel }}</p>
                <p class="plan-hero-date">{{ $heroDate }}</p>
            </div>
            @endif
        </div>

        <div class="space-y-4 plan-details">

            {{-- Subscription Status --}}
            @if ($subscription || $role->onGenericTrial())
            <div class="flex items-center">
                <span class="text-gray-600 dark:text-gray-400 w-40">{{ __('messages.status') }}</span>
                <span class="font-medium">
                    @if ($subscriptionStatus == 'trial')
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300">
                            {{ __('messages.trial') }}
                        </span>
                    @elseif ($subscriptionStatus == 'active')
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300">
                            {{ __('messages.active') }}
                        </span>
                    @elseif ($subscriptionStatus == 'cancelled' || $subscriptionStatus == 'grace_period')
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300">
                            {{ __('messages.cancelled') }}
                        </span>
                    @elseif ($subscriptionStatus == 'past_due')
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300">
                            {{ __('messages.past_due') }}
                        </span>
                    @else
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300">
                            {{ __('messages.inactive') }}
                        </span>
                    @endif
                </span>
            </div>
            @endif

            {{-- Trial End Date --}}
            @if ($role->onGenericTrial())
            <div class="flex items-center">
                <span class="text-gray-600 dark:text-gray-400 w-40">{{ __('messages.trial_ends') }}</span>
                <span class="font-medium text-gray-700 dark:text-gray-300">
                    {{ $role->trial_ends_at->format('F j, Y') }}
                    ({{ $role->trialDaysRemaining() }} {{ __('messages.days_remaining') }})
                </span>
            </div>
            @elseif ($subscription && $subscription->onTrial())
            <div class="flex items-center">
                <span class="text-gray-600 dark:text-gray-400 w-40">{{ __('messages.trial_ends') }}</span>
                <span class="font-medium text-gray-700 dark:text-gray-300">
                    {{ $subscription->trial_ends_at->format('F j, Y') }}
                </span>
            </div>
            {{-- Entering a card read as paying, and the status said only "Trial": one owner
                 thought they had paid and been put on a second trial. Say that nothing has been
                 charged, what will be and when. --}}
            @php
                // The price this subscription is on when it is one config names, else today's: a
                // trial that began before a STRIPE_PRICE_* repoint is the one case that differs.
                $trialPrice = \App\Services\Plans\PlanPriceUtils::amountFor($subscription->stripe_price)
                    ?: \App\Services\Plans\PlatformPricing::amount(
                        $planTier === 'enterprise' ? 'enterprise' : 'pro',
                        $role->currentPlanTerm() === 'yearly' ? 'yearly' : 'monthly'
                    );
                $trialAmount = plan_price($trialPrice);
            @endphp
            <p class="text-sm text-gray-600 dark:text-gray-400" data-trial-charge>
                @if ($subscription->canceled())
                    {{ __('messages.plan_trial_cancelled_line') }}
                @elseif ($role->pm_last_four)
                    {{ __('messages.plan_trial_charge_line', ['last4' => $role->pm_last_four, 'amount' => $trialAmount, 'date' => $subscription->trial_ends_at->translatedFormat('F j, Y')]) }}
                @else
                    {{ __('messages.plan_trial_charge_line_no_card', ['amount' => $trialAmount, 'date' => $subscription->trial_ends_at->translatedFormat('F j, Y')]) }}
                @endif
            </p>
            {{-- A trial sends the free plan's newsletter allowance (ScheduleLimits::newsletterLimit()); paying
                 now lifts it. Owner only, as every billing action here is. --}}
            @if (! $subscription->canceled() && $isOwner && config('app.hosted'))
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2" data-end-trial>
                @if ((new \App\Services\Schedules\ScheduleLimits($role))->newsletterLimit() !== null)
                <p class="text-sm text-gray-600 dark:text-gray-400 flex-1 min-w-[240px]">
                    {{ __('messages.newsletter_trial_limit', ['limit' => number_format((new \App\Services\Schedules\ScheduleLimits($role))->newsletterLimit()), 'plan_limit' => number_format((int) (new \App\Services\Schedules\ScheduleLimits($role))->planNewsletterLimit())]) }}
                </p>
                @endif
                <form method="POST" action="{{ route('subscription.end_trial', ['subdomain' => $role->subdomain]) }}" data-confirm="{{ __('messages.end_trial_confirm_amount', ['amount' => $trialAmount]) }}">
                    @csrf
                    <button type="submit" class="ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        {{ __('messages.end_trial_pay_now', ['amount' => $trialAmount]) }}
                    </button>
                </form>
            </div>
            @endif
            @endif

            {{-- Subscription End Date (for cancelled subscriptions) --}}
            @if ($subscription && $subscription->onGracePeriod())
            <div class="flex items-center">
                <span class="text-gray-600 dark:text-gray-400 w-40">{{ __('messages.access_until') }}</span>
                <span class="font-medium text-gray-700 dark:text-gray-300">
                    {{ $subscription->ends_at->format('F j, Y') }}
                </span>
            </div>
            @endif

            {{-- Payment Method --}}
            @if ($role->hasDefaultPaymentMethod())
            <div class="flex items-center">
                <span class="text-gray-600 dark:text-gray-400 w-40">{{ __('messages.payment_method') }}</span>
                <span class="font-medium text-gray-700 dark:text-gray-300">
                    {{ ucfirst($role->pm_type) }} **** {{ $role->pm_last_four }}
                </span>
            </div>
            @endif
        </div>

        {{-- Usage. Each allowance is a label, then its figure large ("0 of 1,000 sent", what is
             left on the right) over a thin bar, or "Unlimited" when there is no ceiling. The
             newsletter pages keep the compact <x-usage-meter>; the figures are the same ones,
             with thousands separators. --}}
        @if (config('app.hosted'))
        @php
            // A sentence with its count set large: the translation is escaped whole, then the
            // count is put back in a span, so no translation (or an operator's override of one)
            // can bring markup with it.
            $withFigure = fn (string $key, int $used, int $limit) => str_replace(
                '@@USED@@',
                '<span class="plan-meter-figure">'.e(number_format($used)).'</span>',
                e(__($key, ['used' => '@@USED@@', 'limit' => number_format($limit)]))
            );
            $meters = [];
            $newsletterLimit = (new \App\Services\Schedules\ScheduleLimits($role))->newsletterLimit();
            $meters[] = [
                'label' => __('messages.plan_usage_newsletters_label'),
                'aria' => __('messages.newsletter_usage'),
                'limit' => $newsletterLimit,
                'used' => $newsletterLimit === null ? 0 : (new \App\Services\Schedules\ScheduleLimits($role))->newslettersSentThisMonth(),
                'key' => 'messages.plan_usage_sent_of',
                'left' => 'messages.newsletters_remaining',
                'upgrade' => $newsletterLimit !== null && config('cashier.key') && $planTier !== 'enterprise' && $newsletterLimit < 1000
                    ? [route('role.subscribe', ['subdomain' => $role->subdomain]), __('messages.newsletter_upgrade_plan')] : null,
            ];
            $photoLimit = (new \App\Services\Schedules\ScheduleLimits($role))->photoLimit();
            $meters[] = [
                'label' => __('messages.plan_usage_photos_label'),
                'aria' => __('messages.photo_usage'),
                'limit' => $photoLimit,
                'used' => $photoLimit === null ? 0 : (new \App\Services\Schedules\ScheduleLimits($role))->photoCount(),
                'key' => 'messages.usage_used_of',
                'left' => 'messages.photos_remaining',
                'upgrade' => $photoLimit !== null && config('cashier.key')
                    ? [route('role.subscribe', ['subdomain' => $role->subdomain]), __('messages.photo_upgrade_plan')] : null,
            ];
        @endphp
        <div class="plan-usage">
            @foreach ($meters as $meter)
            <div class="plan-meter">
                <p class="plan-meter-label">{{ $meter['label'] }}</p>
                @if ($meter['limit'] === null)
                <p class="plan-meter-big">{{ __('messages.plan_usage_unlimited') }}</p>
                <p class="plan-meter-note">{{ __('messages.plan_usage_included') }}</p>
                @else
                @php
                    $meterLimit = max(0, (int) $meter['limit']);
                    $meterUsed = max(0, (int) $meter['used']);
                    $meterOut = $meterUsed >= $meterLimit;
                    $meterPercent = $meterLimit === 0 ? 100 : min(100, (int) round($meterUsed / $meterLimit * 100));
                    // One unit out of a large allowance rounds to 0% and would draw no bar at all.
                    $meterWidth = $meterPercent === 0 && $meterUsed > 0 ? 2 : $meterPercent;
                    $meterSentence = __($meter['key'], ['used' => number_format($meterUsed), 'limit' => number_format($meterLimit)]);
                @endphp
                <div class="plan-meter-line">
                    <p class="plan-meter-of">{!! $withFigure($meter['key'], $meterUsed, $meterLimit) !!}</p>
                    <p @class(['plan-meter-left', 'is-out' => $meterOut])>{{ __($meter['left'], ['count' => number_format(max(0, $meterLimit - $meterUsed))]) }}</p>
                </div>
                <div class="plan-meter-track" role="progressbar" aria-label="{{ $meter['aria'] }}" aria-valuenow="{{ $meterUsed }}" aria-valuemin="0" aria-valuemax="{{ $meterLimit }}" aria-valuetext="{{ $meterSentence }}">
                    <div @class(['plan-meter-fill', 'is-out' => $meterOut]) style="width: {{ $meterWidth }}%"></div>
                </div>
                @if ($meter['upgrade'])
                <a href="{{ $meter['upgrade'][0] }}" class="plan-meter-more">{{ $meter['upgrade'][1] }}</a>
                @endif
                @endif
            </div>
            @endforeach
        </div>
        @endif
    </div>

    {{-- The card-free selling trial (SchedulePlan::onTicketTrial()) is not a plan, so nothing above
         mentions it: the tier still reads Free. Say it is running and when it stops. --}}
    @if ((new \App\Services\Schedules\SchedulePlan($role))->onTicketTrial())
    <div class="mt-4 ap-card rounded-xl p-6 flex flex-col sm:flex-row sm:items-center gap-4">
        <div class="min-w-0 flex-1">
            <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.ticket_trial_title') }}</h3>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                {{ trans_choice('messages.ticket_trial_days_left', (new \App\Services\Schedules\SchedulePlan($role))->ticketTrialDaysRemaining(), ['count' => (new \App\Services\Schedules\SchedulePlan($role))->ticketTrialDaysRemaining()]) }}
            </p>
        </div>
        @if ($isOwner && config('cashier.key'))
        <x-brand-link href="{{ route('role.subscribe', ['subdomain' => $role->subdomain, 'source' => 'tickets']) }}">{{ __('messages.upgrade_to_pro_plan') }}</x-brand-link>
        @endif
    </div>
    @endif

    {{-- What the plan actually is. This is the page a confused owner lands on, so it is the right
         place to spell out what Free carries and what Pro adds, rather than only showing what is
         running out. --}}
    @if ($planTier === 'free' && config('app.hosted'))
    <div class="mt-4">
        <x-plan-gate
            tier="pro"
            :role="$role"
            :subdomain="$role->subdomain"
            :title="__('messages.plan_overview_title')"
            :learnMoreUrl="marketing_url('/pricing')"
            :bullets="[
                __('messages.ticket_pro_bullet_selling'),
                __('messages.ticket_pro_bullet_checkin'),
                __('messages.ticket_pro_bullet_promo'),
                __('messages.ticket_pro_bullet_waitlist'),
                __('messages.ticket_pro_bullet_passes'),
                __('messages.appointment_type_pro_bullet_unlimited'),
                __('messages.appointment_pro_bullet_paid'),
                __('messages.plan_gate_gallery_bullet'),
            ]">
            {{ __('messages.plan_overview_body', [
                'types' => (new \App\Services\Schedules\ScheduleLimits($role))->appointmentTypeLimit() ?? 0,
            ]) }}
        </x-plan-gate>
    </div>
    @endif

    {{-- Owner-only actions. The card opens INSIDE the condition: every child here is itself
         conditional, so an unconditional card rendered an empty bordered box for team members and
         for selfhost owners with no cashier key. --}}
    @if ($isOwner)
    @php
        // Each action is behind its own condition, and on an Enterprise plan paid by the year (or
        // one given by hand) none of them holds: the page then ended in an empty white card.
        $planActions = trim($__env->make('role.partials.plan-actions', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render());
    @endphp
    @if ($planActions !== '')
    <div class="ap-card rounded-xl p-6 mt-4" data-plan-actions>
        <div class="space-y-4">
            {!! $planActions !!}
        </div>
    </div>
    @endif
    @endif
</div>

@if (config('app.hosted'))
<div class="mt-4">
    <div class="ap-card rounded-xl p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h4 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('messages.referral_program') }}</h4>
                <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('messages.referral_plan_page_description') }}</p>
            </div>
            <x-secondary-link :href="route('referrals')" class="gap-1.5 !py-2.5 !text-sm">
                {{ __('messages.view_referral_dashboard') }}
                <span aria-hidden="true">&rarr;</span>
            </x-secondary-link>
        </div>
    </div>
</div>
@endif

<script {!! nonce_attr() !!}>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.link-confirm').forEach(function(link) {
        link.addEventListener('click', function(e) {
            if (!confirm(this.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });
});
</script>
