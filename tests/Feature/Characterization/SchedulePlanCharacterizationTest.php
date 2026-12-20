<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Services\Schedules\SchedulePlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what a schedule's plan gives it, rule by rule, ahead of the move of Role's plan methods
 * (everything but isPro()) out of the model (REFACTOR_PLAN.md P-B): the tier, Enterprise and
 * white-label, the trials, priced tickets, the default visibility, the branding and the credit
 * chip. Every case but the selfhost ones runs as the hosted platform.
 */
class SchedulePlanCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true, 'app.is_nexus' => true]);
    }

    private function schedule(?string $plan, ?string $expires, array $attrs = []): Role
    {
        return $this->createRole($this->createOwner(), 'venue', ['plan_type' => $plan, 'plan_expires' => $expires] + $attrs);
    }

    private function future(): string
    {
        return now()->addMonth()->format('Y-m-d');
    }

    private function past(): string
    {
        return now()->subDay()->format('Y-m-d');
    }

    public function test_the_tier_a_schedule_is_actually_on(): void
    {
        $this->assertSame('enterprise', (new SchedulePlan($this->schedule('enterprise', $this->future())))->actualPlanTier());
        $this->assertSame('pro', (new SchedulePlan($this->schedule('pro', $this->future())))->actualPlanTier());
        $this->assertSame('free', (new SchedulePlan($this->schedule('enterprise', $this->past())))->actualPlanTier());
        $this->assertSame('free', (new SchedulePlan($this->schedule('pro', $this->past())))->actualPlanTier());
        $this->assertSame('pro', (new SchedulePlan($this->schedule('free', null, ['trial_ends_at' => now()->addDays(3)])))->actualPlanTier());

        $subscribed = $this->schedule('free', null);
        $subscribed->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_'.Str::random(14), 'stripe_status' => 'active', 'stripe_price' => 'price_pro_m', 'quantity' => 1]);
        $this->assertSame('pro', (new SchedulePlan($subscribed->fresh()))->actualPlanTier());
        $this->assertTrue((new SchedulePlan($subscribed->fresh()))->isWhiteLabeled());

        config(['app.hosted' => false]);
        $this->assertSame('enterprise', (new SchedulePlan($this->schedule('free', null)))->actualPlanTier());
    }

    public function test_enterprise_and_white_label(): void
    {
        $this->assertTrue($this->schedule('enterprise', $this->future())->isEnterprise());
        $this->assertFalse($this->schedule('enterprise', $this->past())->isEnterprise());
        $this->assertFalse($this->schedule('pro', $this->future())->isEnterprise());

        $this->assertTrue((new SchedulePlan($this->schedule('pro', $this->future())))->isWhiteLabeled());
        $this->assertTrue((new SchedulePlan($this->schedule('enterprise', $this->future())))->isWhiteLabeled());
        $this->assertTrue((new SchedulePlan($this->schedule('free', null, ['trial_ends_at' => now()->addDays(3)])))->isWhiteLabeled());
        $this->assertFalse((new SchedulePlan($this->schedule('pro', $this->past())))->isWhiteLabeled());
        $this->assertFalse((new SchedulePlan($this->schedule('free', null)))->isWhiteLabeled());

        config(['app.hosted' => false]);
        $free = $this->schedule('free', null);
        $this->assertTrue($free->isEnterprise());
        $this->assertTrue((new SchedulePlan($free))->isWhiteLabeled());
    }

    public function test_the_ticket_selling_trial(): void
    {
        $free = $this->schedule('free', null);
        $this->assertNull((new SchedulePlan($free))->ticketTrialDaysRemaining());
        $this->assertFalse((new SchedulePlan($free))->onTicketTrial());
        $this->assertFalse((new SchedulePlan($free))->canSellPaidTickets());

        $trial = $this->schedule('free', null, ['ticket_trial_ends_at' => now()->addHours(60)]);
        $this->assertTrue((new SchedulePlan($trial))->onTicketTrial());
        $this->assertSame(3, (new SchedulePlan($trial))->ticketTrialDaysRemaining());
        $this->assertTrue((new SchedulePlan($trial))->canSellPaidTickets());

        $ended = $this->schedule('free', null, ['ticket_trial_ends_at' => now()->subHour()]);
        $this->assertFalse((new SchedulePlan($ended))->canSellPaidTickets());

        $pro = $this->schedule('pro', $this->future(), ['ticket_trial_ends_at' => now()->addDays(5)]);
        $this->assertFalse((new SchedulePlan($pro))->onTicketTrial());
        $this->assertNull((new SchedulePlan($pro))->ticketTrialDaysRemaining());
        $this->assertTrue((new SchedulePlan($pro))->canSellPaidTickets());
    }

    public function test_the_visibility_new_events_start_with(): void
    {
        $this->assertSame('public', (new SchedulePlan($this->schedule('pro', $this->future())))->defaultEventVisibility());
        // The column defaults to 'public'; a row without it (one not yet stored) reads as public too.
        $this->assertSame('public', (new SchedulePlan((new Role)))->defaultEventVisibility());
        $this->assertSame('draft', (new SchedulePlan($this->schedule('pro', $this->future(), ['default_event_visibility' => 'internal'])))->defaultEventVisibility());
        $this->assertSame('public', (new SchedulePlan($this->schedule('pro', $this->future(), ['default_event_visibility' => 'unlisted'])))->defaultEventVisibility());
        $this->assertSame('internal', (new SchedulePlan($this->schedule('enterprise', $this->future(), ['default_event_visibility' => 'internal'])))->defaultEventVisibility());
        $this->assertSame('unlisted', (new SchedulePlan($this->schedule('enterprise', $this->future(), ['default_event_visibility' => 'unlisted'])))->defaultEventVisibility());
        $this->assertSame('draft', (new SchedulePlan($this->schedule('free', null, ['default_event_visibility' => 'draft'])))->defaultEventVisibility());
    }

    public function test_branding_and_the_credit_chip(): void
    {
        $free = $this->schedule('free', null);
        $this->assertTrue((new SchedulePlan($free))->showBranding());
        $this->assertSame('free_plan', (new SchedulePlan($free))->creditChipReason());
        $this->assertSame('https://eventschedule.com?utm_source=free-plan&utm_medium=footer', (new SchedulePlan($free))->creditChipUrl());

        $pro = $this->schedule('pro', $this->future());
        $this->assertFalse((new SchedulePlan($pro))->showBranding());
        $this->assertNull((new SchedulePlan($pro))->creditChipReason());
        $this->assertNull((new SchedulePlan($pro))->creditChipUrl());

        $granted = $this->schedule('enterprise', $this->future(), ['plan_source' => 'admin']);
        $this->assertSame('granted_plan', (new SchedulePlan($granted))->creditChipReason());
        $this->assertSame('https://eventschedule.com?utm_source=granted-plan&utm_medium=footer', (new SchedulePlan($granted))->creditChipUrl());
        $this->assertNull((new SchedulePlan($this->schedule('enterprise', $this->future())))->creditChipReason());
        // A Pro plan granted by hand keeps it too (2026-12-20): every plan an admin gives for free.
        $this->assertSame('granted_plan', (new SchedulePlan($this->schedule('pro', $this->future(), ['plan_source' => 'admin'])))->creditChipReason());
        $this->assertSame('free_plan', (new SchedulePlan($this->schedule('enterprise', $this->past(), ['plan_source' => 'admin'])))->creditChipReason());

        config(['app.is_nexus' => false]);
        $this->assertSame('saas', (new SchedulePlan($pro))->creditChipReason());
        $this->assertSame('https://eventschedule.com?utm_source=saas&utm_medium=footer', (new SchedulePlan($pro))->creditChipUrl());

        config(['app.hosted' => false]);
        $this->assertFalse((new SchedulePlan($free))->showBranding());
        $this->assertSame('selfhost', (new SchedulePlan($free))->creditChipReason());
        $this->assertSame('https://eventschedule.com?utm_source=selfhost&utm_medium=footer', (new SchedulePlan($free))->creditChipUrl());
    }

    public function test_ads_follow_the_free_tier_off_the_nexus(): void
    {
        config(['ads.enabled' => true, 'app.is_nexus' => false]);

        $this->assertTrue((new SchedulePlan($this->schedule('free', null)))->showAds());
        $this->assertFalse((new SchedulePlan($this->schedule('pro', $this->future())))->showAds());

        config(['ads.enabled' => false]);
        $this->assertFalse((new SchedulePlan($this->schedule('free', null)))->showAds());

        config(['ads.enabled' => true, 'app.is_nexus' => true]);
        $this->assertFalse((new SchedulePlan($this->schedule('free', null)))->showAds());
    }

    public function test_a_stripe_trial_is_a_trial_until_it_is_cancelled_or_ends(): void
    {
        $role = $this->schedule('free', null);
        $subscription = $role->subscriptions()->create([
            'type' => 'default', 'stripe_id' => 'sub_'.Str::random(14), 'stripe_status' => 'trialing',
            'stripe_price' => 'price_pro_m', 'quantity' => 1, 'trial_ends_at' => now()->addDays(5),
        ]);
        $role = $role->fresh();
        $this->assertTrue((new SchedulePlan($role))->onSubscriptionTrial());
        $this->assertTrue((new SchedulePlan($role))->canEndTrial());
        $this->assertTrue((new SchedulePlan($role))->isOnTrial());

        $subscription->forceFill(['ends_at' => now()->addDays(5)])->save();
        $role = $role->fresh();
        $this->assertTrue((new SchedulePlan($role))->onSubscriptionTrial());
        $this->assertFalse((new SchedulePlan($role))->canEndTrial());
        $this->assertFalse((new SchedulePlan($role))->isOnTrial());

        $subscription->forceFill(['trial_ends_at' => now()->subDay(), 'ends_at' => null])->save();
        $role = $role->fresh();
        $this->assertFalse((new SchedulePlan($role))->onSubscriptionTrial());
        $this->assertFalse((new SchedulePlan($role))->isOnTrial());
        $this->assertTrue((new SchedulePlan($this->schedule('free', null, ['trial_ends_at' => now()->addDay()])))->isOnTrial());

        config(['app.hosted' => false]);
        $subscription->forceFill(['trial_ends_at' => now()->addDays(5)])->save();
        $role = $role->fresh();
        $this->assertFalse((new SchedulePlan($role))->onSubscriptionTrial());
        $this->assertFalse((new SchedulePlan($role))->canEndTrial());
    }
}
