<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Services\Promotions\AdsService;

/**
 * What a schedule's plan gives it: the tier it is actually on, Enterprise and white-label, the
 * running trials (a Stripe trial, the retired card-free ticket-selling trial), whether it may sell
 * priced tickets, the visibility new events start with, and what its public pages carry for it
 * (the free-tier branding, the credit chip and its reason, ads). isPro() stays on the model: it is
 * the hot predicate the rest build on, and the open-source page quotes it from Role.php. Moved
 * verbatim from App\Models\Role (REFACTOR_PLAN.md P-B); callers build it with the schedule, except for
 * isEnterprise(), which some forty-five files ask and keeps its delegate.
 */
final class SchedulePlan
{
    public function __construct(private Role $role) {}

    /**
     * A card-free trial of paid ticket selling is running. Not a Pro trial: it opens
     * canSellPaidTickets() and nothing else. See the 2026_09_28_000001 migration for why.
     *
     * Retired on 2026-10-20 (one trial per login, at checkout: RoleBillable::checkoutTrialEnd()).
     * Nothing starts one any more; this, ticketTrialRunning(), the Plan tab's card and the
     * ending reminders stay only for the trials already running, and can go once the last
     * ticket_trial_ends_at has passed (2026-10-27 at the latest).
     */
    public function onTicketTrial(): bool
    {
        // False once the schedule is Pro: ticket_trial_ends_at is never cleared on subscribe, and
        // a paying schedule shown "your trial ends in 5 days" with an Upgrade link that bounces
        // is worse than silence. Column first, so the common case costs no plan lookup.
        return $this->ticketTrialRunning() && ! $this->role->isPro();
    }

    /** The raw window, plan aside. canSellPaidTickets() ORs isPro() itself. */
    private function ticketTrialRunning(): bool
    {
        return config('app.hosted')
            && $this->role->ticket_trial_ends_at !== null
            && $this->role->ticket_trial_ends_at->isFuture();
    }

    /** Whole days left on the selling trial, or null when none is running. */
    public function ticketTrialDaysRemaining(): ?int
    {
        if (! $this->onTicketTrial()) {
            return null;
        }

        return (int) ceil(now()->floatDiffInDays($this->role->ticket_trial_ends_at, false)); // @phpstan-ignore method.notFound (Carbon answers floatDiff* through __call())
    }

    /**
     * Whether this schedule's plan lets it sell a PRICED ticket: Pro/Enterprise, or a running
     * selling trial. This is the schedule half of Event::canSellPaidTickets(). Anything asking
     * "can this schedule sell paid tickets" asks this rather than isPro(), or a schedule on the
     * trial is told it cannot. Pro extras (passes, installments, add-ons) stay on isPro().
     */
    public function canSellPaidTickets(): bool
    {
        return $this->role->isPro() || $this->ticketTrialRunning();
    }

    /**
     * The visibility state new events start with on this schedule.
     * Internal and Unlisted are Enterprise-only, so for non-Enterprise schedules
     * clamp them to the closest allowed state (internal -> draft to stay hidden,
     * unlisted -> public) - matching SaveEvent's plan gate.
     */
    public function defaultEventVisibility(): string
    {
        $state = $this->role->default_event_visibility ?: 'public';

        if (! $this->isEnterprise()) {
            if ($state === 'internal') {
                return 'draft';
            }
            if ($state === 'unlisted') {
                return 'public';
            }
        }

        return $state;
    }

    public function isEnterprise()
    {
        // Selfhosted deployments get all features
        if (! config('app.hosted')) {
            return true;
        }

        // Check for active enterprise Stripe subscription
        if ($this->role->hasActiveEnterpriseSubscription()) {
            return true;
        }

        // Legacy: Check the plan_type field
        return $this->role->plan_expires >= now()->format('Y-m-d') && $this->role->plan_type === 'enterprise';
    }

    public function isWhiteLabeled()
    {
        if (! config('app.hosted')) {
            return true;
        }

        // Check if user has an active Stripe subscription
        if ($this->role->hasActiveSubscription()) {
            return true;
        }

        // Check if user is on a generic trial
        if ($this->role->onGenericTrial()) {
            return true;
        }

        // Enterprise plans get white-labeling
        if ($this->isEnterprise()) {
            return true;
        }

        // Legacy: Check the plan_expires field
        return $this->role->plan_expires >= now()->format('Y-m-d') && $this->role->plan_type == 'pro';
    }

    public function showBranding()
    {
        // The free-tier fact every free-tier surface reads: the event-page card, both embed
        // snippet lines, the ticket-embed frame and the newsletter footer. The credit the page
        // itself carries is creditChipReason()'s alone.
        //
        // A single-tenant install has no tiers - actualPlanTier() short-circuits to
        // 'enterprise' - and those surfaces are a hosted platform's growth CTAs, so they have
        // nothing to say there. Selfhost attribution is the credit chip instead; see
        // creditChipReason(). This branch used to read `! $this->isWhiteLabeled()`, which
        // was unconditionally false when unhosted, so the behaviour is unchanged.
        if (! config('app.hosted')) {
            return false;
        }

        return $this->actualPlanTier() === 'free';
    }

    /**
     * Where the credit chip points: eventschedule.com, tagged with why this page carries it, or
     * null when it carries none. Always eventschedule.com and never marketing_url(): it is the
     * license attribution, and that is not the operator's to rebrand. The tag lets the /admin
     * traffic sources report tell an operator's platform from a selfhost install from our own
     * free tier from a granted plan.
     */
    public function creditChipUrl(): ?string
    {
        $utm = [
            'selfhost' => '?utm_source=selfhost&utm_medium=footer',
            'saas' => '?utm_source=saas&utm_medium=footer',
            'free_plan' => '?utm_source=free-plan&utm_medium=footer',
            'granted_plan' => '?utm_source=granted-plan&utm_medium=footer',
        ];
        $reason = $this->creditChipReason();

        return $reason ? 'https://eventschedule.com'.($utm[$reason] ?? '') : null;
    }

    /**
     * The words that say who the credit chip credits: its tooltip, and the ticket frame's line.
     * They come from the translations for the visitor's language, but a translation can be
     * overridden at /admin/translations, and an operator renamed the chip's tooltip to their own
     * brand that way while the link still went to eventschedule.com. It is the license
     * attribution and not the operator's to rebrand (docs/BRANDING_MATRIX.md rule 1), so any
     * wording that drops the name falls back to the English line.
     */
    public static function creditChipTitle(): string
    {
        $title = __('messages.powered_by_event_schedule');

        return is_string($title) && str_contains($title, 'Event Schedule') ? $title : 'Powered by Event Schedule';
    }

    /**
     * Why this schedule's guest pages carry the small "Event Schedule" credit chip, or null when
     * they do not:
     *
     *  - 'selfhost'     the Attribution Assurance License credit on a single-tenant install.
     *  - 'saas'         the same credit on an operator's own multi-tenant platform, on every
     *                   tenant whatever its tier.
     *  - 'free_plan'    a free schedule on eventschedule.com, where a paid plan takes it off.
     *  - 'granted_plan' a Pro or Enterprise plan a nexus admin handed out by hand, for free
     *                   (Hillel, 2026-12-20: "we should be showing the footer on schedules
     *                   which are manually upgraded for free"; until then only an Enterprise
     *                   grant kept it). Customers paying through Stripe buy white-label and
     *                   never carry it, and neither do plans earned through the referral
     *                   programme.
     *
     * Off the nexus it is keyed on the deployment rather than the plan: the chip is the license
     * credit, owed by whoever redistributes the software, and an operator's tenant is part of
     * that redistribution on every tier, the free one and the ones they charge for alike. The
     * tenant's subscription is between them and the operator. Operators once had a dark footer
     * strip on their free tier, linking their own marketing_url(), and the chip stood down
     * wherever it rendered, so a free tenant there carried no Event Schedule credit at all; the
     * strip was removed on 2026-10-20 and the chip now sits on every page there.
     * eventschedule.com is still the one install that sells white-label, so it is the one install
     * where the chip turns on the plan: its free tier carries it, a paid plan takes it off, and an
     * admin-granted one, Pro or Enterprise, keeps it.
     *
     * Both halves of the granted-plan test are load-bearing. plan_source alone would keep
     * branding someone who was granted a plan and later subscribed, if any Stripe path ever
     * forgot to clear it; hasActiveSubscription() alone would also catch referral rewards,
     * which are earned rather than given (see ReferralController).
     */
    public function creditChipReason(): ?string
    {
        // Tested before is_nexus, and not folded into the branch below: they are independent
        // env vars, so a selfhost operator who also sets IS_NEXUS=true has to land here rather
        // than fall through to the nexus's plan logic, where actualPlanTier() short-circuits to
        // 'enterprise' for every schedule and would answer null - dropping the attribution from
        // every public page on an install that is meant to always carry it.
        if (! config('app.hosted')) {
            return 'selfhost';
        }

        if (! config('app.is_nexus')) {
            return 'saas';
        }

        // The nexus's free tier. Ahead of the granted-plan test, though the order is not load-bearing:
        // that one needs a paid tier, so a lapsed grant - plan_source still 'admin', tier now
        // free - lands here either way.
        if ($this->showBranding()) {
            return 'free_plan';
        }

        $isGrantedPlan = $this->role->plan_source === 'admin'
            && in_array($this->actualPlanTier(), ['pro', 'enterprise'], true)
            && ! $this->role->hasActiveSubscription();

        return $isGrantedPlan ? 'granted_plan' : null;
    }

    /**
     * Whether this schedule's public pages are monetized (ads / paid promotions).
     *
     * Mirrors showBranding(): a free-tier schedule carries them, a paying one does not,
     * so removing ads is a concrete Pro benefit alongside removing the free-tier branding.
     *
     * Gated on actualPlanTier() rather than config('app.hosted') on purpose. Selfhost
     * already resolves to 'enterprise' there, so a single-tenant install is never
     * monetized - while a self-hosted SaaS operator, who legitimately wants to monetize
     * their own free tier, still is.
     *
     * Deliberately free of request state: the embed / graphic / member / custom-domain
     * guards live in AdsService::isEligible() so this stays safe to call anywhere.
     */
    public function showAds(): bool
    {
        if (! AdsService::isEnabled()) {
            return false;
        }

        // The nexus stays ad-free.
        if (config('app.is_nexus')) {
            return false;
        }

        // The demo schedule is a sales surface.
        if (is_demo_role($this->role)) {
            return false;
        }

        // A placeholder nobody has claimed is on the free tier by definition, so without this it
        // would be the most ad-eligible page on the platform - and it is a page about a named
        // third party who never signed up. Serving somebody else's paid promotion beside their
        // name is not a trade we are entitled to make on their behalf.
        if (! $this->role->hasRealOwner()) {
            return false;
        }

        return $this->actualPlanTier() === 'free';
    }

    public function actualPlanTier(): string
    {
        if (! config('app.hosted')) {
            return 'enterprise';
        }

        if ($this->role->hasActiveEnterpriseSubscription()) {
            return 'enterprise';
        }

        if ($this->role->plan_type === 'enterprise' && $this->role->plan_expires >= now()->format('Y-m-d')) {
            return 'enterprise';
        }

        if ($this->role->hasActiveSubscription()) {
            return 'pro';
        }

        if ($this->role->onGenericTrial()) {
            return 'pro';
        }

        if ($this->role->plan_type === 'pro' && $this->role->plan_expires >= now()->format('Y-m-d')) {
            return 'pro';
        }

        return 'free';
    }

    /**
     * A Stripe subscription is still inside its trial window, so nothing has been paid for it yet.
     * Cancelled or not: a cancelled trial runs to its end, and must not keep a plan's allowance
     * meanwhile. endTrial() asks for an uncancelled one itself.
     */
    public function onSubscriptionTrial(): bool
    {
        if (! config('app.hosted')) {
            return false;
        }

        $subscription = $this->role->subscription('default');

        return $subscription && $subscription->onTrial();
    }

    /** A trial that can be ended early and paid for now: running and not cancelled. */
    public function canEndTrial(): bool
    {
        if (! config('app.hosted')) {
            return false;
        }

        $subscription = $this->role->subscription('default');

        return $subscription && $subscription->onTrial() && ! $subscription->canceled();
    }

    public function isOnTrial(): bool
    {
        if ($this->role->onGenericTrial()) {
            return true;
        }

        $subscription = $this->role->subscription('default');

        return $subscription && $subscription->onTrial() && ! $subscription->canceled();
    }
}
