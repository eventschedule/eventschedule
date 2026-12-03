<?php

namespace Tests\Feature;

use App\Models\UsageDaily;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * /admin/usage lists the schedules that send the most newsletters through the platform's mail,
 * each with its plan. The plan was worked out from a row read with three columns (id, subdomain,
 * email settings), so a plan the operator granted by hand (plan_type and plan_expires) or a trial
 * read as Free, and each row's subscriptions were loaded one schedule at a time.
 */
class AdminUsageNewsletterSendersTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_sender_is_shown_on_its_own_plan(): void
    {
        $admin = $this->createOwner(true);
        $owner = $this->createOwner();

        $granted = $this->createRole($owner, 'talent', ['plan_type' => 'pro', 'plan_expires' => '2027-06-01']);
        $enterprise = $this->createRole($owner, 'talent', ['plan_type' => 'enterprise', 'plan_expires' => '2027-06-01']);
        $trial = $this->createRole($owner, 'talent', ['plan_type' => 'free', 'plan_expires' => null, 'trial_ends_at' => '2026-12-20 00:00:00']);
        $free = $this->createRole($owner, 'talent', ['plan_type' => 'free', 'plan_expires' => null]);

        foreach ([[$granted, 40], [$enterprise, 30], [$trial, 20], [$free, 10]] as [$role, $count]) {
            UsageDaily::create(['date' => '2026-11-30', 'operation' => 'email_newsletter', 'role_id' => $role->id, 'count' => $count]);
        }

        $response = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($admin)
            ->get('/admin/usage');

        $response->assertOk();
        $this->assertSame(
            [$granted->subdomain => 'pro', $enterprise->subdomain => 'enterprise', $trial->subdomain => 'pro', $free->subdomain => 'free'],
            $response->viewData('topNewsletterData')->pluck('plan_tier', 'subdomain')->all()
        );
    }
}
