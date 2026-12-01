<?php

namespace Tests\Feature;

use App\Services\Schedules\ScheduleLimits;
use App\Services\Schedules\SchedulePlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A trial never gets less AI import than Free. ScheduleLimits::aiParseDailyLimit() used to answer a trial
 * first, with a cap of its own (10), so starting a trial of a paid plan cut a schedule's daily
 * AI import from the 50 it had on Free. A trial now gets the allowance of the plan it is a trial of.
 */
class AiParseTrialLimitTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    public function test_a_pro_trial_gets_the_pro_allowance(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', [
            'plan_type' => 'pro',
            'plan_expires' => now()->addDays(7)->format('Y-m-d'),
            'trial_ends_at' => now()->addDays(7),
        ]);

        $this->assertTrue((new SchedulePlan($role))->isOnTrial(), 'sanity check: the schedule is on a trial');
        $this->assertSame(50, (new ScheduleLimits($role))->aiParseDailyLimit());
    }

    public function test_an_enterprise_trial_gets_the_enterprise_allowance(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', [
            'plan_type' => 'enterprise',
            'plan_expires' => now()->addDays(7)->format('Y-m-d'),
            'trial_ends_at' => now()->addDays(7),
        ]);

        $this->assertTrue((new SchedulePlan($role))->isOnTrial(), 'sanity check: the schedule is on a trial');
        $this->assertSame(100, (new ScheduleLimits($role))->aiParseDailyLimit());
    }

    public function test_a_trial_never_gets_less_than_free(): void
    {
        $free = $this->createRole($this->createOwner(), 'venue', [
            'plan_type' => 'free',
            'plan_expires' => now()->subDay()->format('Y-m-d'),
            'trial_ends_at' => null,
        ]);
        $trial = $this->createRole($this->createOwner(), 'venue', [
            'plan_type' => 'pro',
            'plan_expires' => now()->addDays(7)->format('Y-m-d'),
            'trial_ends_at' => now()->addDays(7),
        ]);

        $this->assertFalse((new SchedulePlan($free))->isOnTrial());
        $this->assertGreaterThanOrEqual((new ScheduleLimits($free))->aiParseDailyLimit(), (new ScheduleLimits($trial))->aiParseDailyLimit());
    }
}
