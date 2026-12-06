<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Services\Demo\DemoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Characterization\Concerns\AdminReportGolden;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The platform admin's schedules page (/admin/schedules), held before its reads move to a page
 * view-model (lane 14h): the plan cards (free, Pro, Enterprise, unverified, Stripe, granted, trial,
 * expiring), and the list under every filter it offers (owner, search, plan, status, source,
 * verification), hosted and selfhost, where the plan filters are ignored.
 * A golden master: see AdminReportGolden.
 */
class AdminSchedulesPageCharacterizationTest extends TestCase
{
    use AdminReportGolden;
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => true, 'app.is_nexus' => true]);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        $this->goldenVolatile[] = 'referral_code';
        // Twenty schedules a page over some thirty requests: what tells one row from another.
        $this->goldenSlim = ['events' => $this->goldenSlim['events'], 'roles' => ['id', 'subdomain', 'user_id', 'plan_type', 'plan_expires', 'is_deleted'], 'users' => ['id', 'name'], 'subscriptions' => ['id', 'stripe_status']];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_schedules_page_shows_what_it_did(): void
    {
        $admin = $this->goldenAdmin();
        $owner = $this->createOwner();
        DB::table('users')->where('id', $owner->id)->update(['name' => 'Olive Owner', 'email' => 'olive.owner@gmail.com']);
        $owner = $owner->fresh();

        $n = 0;
        $role = function (string $subdomain, array $attrs = [], array $raw = []) use ($owner, &$n): Role {
            $n++;
            $role = $this->createRole($owner, $attrs['type'] ?? 'venue', $attrs + ['subdomain' => $subdomain, 'name' => ucfirst($subdomain), 'email' => $subdomain.'@gmail.com', 'plan_type' => 'free', 'plan_expires' => null]);
            DB::table('roles')->where('id', $role->id)->update($raw + ['created_at' => Carbon::parse('2026-11-01 00:00:00')->addHours($n)->format('Y-m-d H:i:s')]);

            return $role->fresh();
        };
        $sub = fn (Role $r, string $status, array $attrs = []) => $r->subscriptions()->create($attrs + ['type' => 'default', 'stripe_id' => 'sub_'.$r->subdomain.'_'.$status, 'stripe_status' => $status, 'stripe_price' => 'price_x', 'quantity' => 1]);

        $role('alpha-free');
        $role('beta_free', ['name' => 'Beta 100% Free']);
        $proGranted = $role('pro-granted', ['plan_type' => 'pro', 'plan_expires' => '2027-01-01']);
        $role('pro-expiring', ['plan_type' => 'pro', 'plan_expires' => '2026-12-20']);
        $role('pro-expired', ['plan_type' => 'pro', 'plan_expires' => '2026-11-01']);
        $role('ent-granted', ['plan_type' => 'enterprise', 'plan_expires' => '2027-05-01']);
        $role('ent-expiring', ['plan_type' => 'enterprise', 'plan_expires' => '2026-12-31']);
        $role('pro-ends-today', ['plan_type' => 'pro', 'plan_expires' => '2026-12-02']);
        $role('pro-three-weeks', ['plan_type' => 'pro', 'plan_expires' => '2026-12-25']);
        $role('free-dated', ['plan_type' => 'free', 'plan_expires' => '2026-12-15']);
        $sub($role('pro-stripe'), 'active');
        $sub($role('pro-stripe-grace', ['plan_type' => 'pro', 'plan_expires' => '2026-10-01']), 'canceled', ['ends_at' => '2026-12-10 00:00:00']);
        $sub($role('pro-stripe-ended'), 'canceled', ['ends_at' => '2026-11-10 00:00:00']);
        $sub($role('stripe-trialing'), 'trialing', ['trial_ends_at' => '2026-12-12 00:00:00']);
        $role('card-free-trial', [], ['trial_ends_at' => '2026-12-15 00:00:00']);
        $role('trial-over', [], ['trial_ends_at' => '2026-11-15 00:00:00']);
        $role('trial-and-plan', ['plan_type' => 'pro', 'plan_expires' => '2027-01-01'], ['trial_ends_at' => '2026-12-15 00:00:00']);
        $role('unverified', [], ['email_verified_at' => null]);
        $role('phone-only', [], ['email_verified_at' => null, 'phone_verified_at' => '2026-11-02 00:00:00', 'phone' => '+15555550101']);
        $role('unverified-pro', ['plan_type' => 'pro', 'plan_expires' => '2027-01-01'], ['email_verified_at' => null]);
        $role('deleted-one', [], ['is_deleted' => true]);
        $role('deleted-unverified', [], ['is_deleted' => true, 'email_verified_at' => null]);
        $role(DemoService::DEMO_ROLE_SUBDOMAIN, ['plan_type' => 'pro', 'plan_expires' => '2027-01-01']);
        $role('demo-pro', ['plan_type' => 'pro', 'plan_expires' => '2027-01-01']);
        // Ownerless: a venue an import made (no owner) and one a curator's import made (the curator's id, a follower row).
        $imported = $role('imported-venue');
        DB::table('roles')->where('id', $imported->id)->update(['user_id' => null]);
        $converted = $role('converted-venue');
        DB::table('role_user')->where('role_id', $converted->id)->update(['level' => 'follower']);
        $adminOwned = $role('admin-level');
        DB::table('role_user')->where('role_id', $adminOwned->id)->update(['level' => 'admin']);
        for ($i = 1; $i <= 12; $i++) {
            $role(sprintf('filler-%02d', $i));
        }
        // Paid through Stripe with a plan date too, as the billing sync leaves one: never "granted by hand".
        $sub($role('pro-stripe-dated', ['plan_type' => 'pro', 'plan_expires' => '2027-02-01']), 'active');
        $other = $this->createOwner();
        DB::table('users')->where('id', $other->id)->update(['name' => 'Otto Other', 'email' => 'otto@gmail.com']);
        $proGranted->users()->attach($other->id, ['level' => 'admin']);

        $this->goldenLabel(['users', 'roles', 'subscriptions']);

        $queries = ['', '?page=2', '?owner=unclaimed', '?owner=any', '?owner=nonsense', '?search=alpha', '?search=gmail', '?search=100%25', '?search=%25', '?search=_', '?search=beta_', '?search=Olive',
            '?plan_type=pro', '?plan_type=enterprise', '?status=deleted', '?status=active', '?status=expired', '?status=trial', '?status=deleted&verification=unverified',
            '?source=stripe', '?source=manual', '?source=trial', '?verification=verified', '?verification=unverified', '?verification=unverified&owner=any',
            '?status=active&source=manual&plan_type=pro'];
        foreach ($queries as $query) {
            $url = '/admin/schedules'.$query;
            $this->goldenRecordResponse($url, $this->goldenGet($admin, $url));
        }
        config(['app.hosted' => false]);
        foreach (['', '?plan_type=pro', '?status=expired', '?source=stripe', '?status=deleted'] as $query) {
            $url = '/admin/schedules'.$query;
            $this->goldenRecordResponse('selfhost '.$url, $this->goldenGet($admin, $url));
        }
        $this->goldenRecordResponse('/admin/schedules as a member', $this->goldenGet($owner, '/admin/schedules'));

        $this->goldenAssert('admin_schedules_page.json');
    }
}
