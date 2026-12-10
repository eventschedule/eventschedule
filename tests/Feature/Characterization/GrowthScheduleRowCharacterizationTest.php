<?php

namespace Tests\Feature\Characterization;

use App\Services\Growth\GrowthExportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the columns of a schedule row in the growth export that come from its pre-aggregated maps
 * (GrowthExportService::scheduleRows()), ahead of those maps being read through steps: the public
 * and created events, the ticket types (no add-ons, nothing deleted), the audience (followers only,
 * confirmed subscribers, interest addresses in the last 90 days and of all time, each address once),
 * appointment types not deleted, this month's newsletter mail, revenue in a currency nobody named,
 * the steps dismissed in order, 90 days of page views on every device, the days to the first real
 * subscription and the month the schedule first took money.
 */
class GrowthScheduleRowCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00'));
    }

    public function test_the_columns_read_from_the_maps(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['plan_type' => 'free', 'plan_expires' => now()->subYear()->format('Y-m-d'), 'trial_ends_at' => null]);
        DB::table('roles')->where('id', $role->id)->update(['created_at' => '2026-01-01 00:00:00']);
        $other = $this->createRole($this->createOwner(), 'talent');

        // Events: two of its own (one a draft), and one another schedule made that it accepted.
        $public = $this->createEvent($role, ['creator_role_id' => $role->id, 'ticket_currency_code' => 'USD']);
        $draft = $this->createEvent($role, ['creator_role_id' => $role->id, 'is_draft' => true, 'ticket_currency_code' => '']);
        $this->createEvent($other, ['creator_role_id' => $other->id])->roles()->attach($role->id, ['is_accepted' => true]);

        // Ticket types: two counted (one paid), an add-on and a deleted one not.
        $paid = $this->createTicket($public, ['price' => 20]);
        $this->createTicket($public, ['price' => 0]);
        $this->createTicket($public, ['price' => 5, 'is_addon' => true]);
        $this->createTicket($public, ['price' => 9, 'is_deleted' => true]);
        $unnamed = $this->createTicket($draft, ['price' => 7]);

        // Paid tickets in two months, in USD and in a currency nobody named.
        $this->createSale($public, $role, ['status' => 'paid', 'payment_amount' => 20, 'paid_at' => '2026-04-10 10:00:00'], $paid);
        $this->createSale($public, $role, ['status' => 'paid', 'payment_amount' => 20, 'paid_at' => '2026-06-10 10:00:00'], $paid);
        $this->createSale($draft, $role, ['status' => 'paid', 'payment_amount' => 7, 'paid_at' => '2026-06-11 10:00:00'], $unnamed);

        // The audience.
        $role->users()->attach($this->createOwner()->id, ['level' => 'follower']);
        $role->users()->attach($this->createOwner()->id, ['level' => 'admin']);
        foreach ([['a@gmail.com', true], ['b@gmail.com', false]] as [$email, $confirmed]) {
            DB::table('role_subscribers')->insert(['role_id' => $role->id, 'email' => $email, 'source' => 'guest_panel', 'confirmed_at' => $confirmed ? now() : null, 'token' => Str::random(64), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([['x@gmail.com', '2026-06-01', now()->subDays(5), true], ['x@gmail.com', '2026-06-02', now()->subDays(4), true], ['y@gmail.com', '2026-06-03', now()->subDays(200), true], ['z@gmail.com', '2026-06-04', now()->subDays(3), false]] as [$email, $date, $at, $confirmed]) {
            DB::table('event_interests')->insert(['event_id' => $public->id, 'event_date' => $date, 'email' => $email, 'token' => Str::random(64), 'confirmed_at' => $confirmed ? $at : null, 'created_at' => $at, 'updated_at' => $at]);
        }

        $this->createAppointmentType($role);
        $this->createAppointmentType($role, ['is_deleted' => true]);

        foreach ([['email_newsletter', '2026-06-03', 5], ['email_newsletter', '2026-05-20', 3], ['email_other', '2026-06-04', 7]] as [$op, $date, $count]) {
            DB::table('usage_daily')->insert(['date' => $date, 'operation' => $op, 'role_id' => $role->id, 'count' => $count]);
        }

        foreach (['next_step_apple', 'banana'] as $step) {
            DB::table('dismissed_next_steps')->insert(['user_id' => $owner->id, 'role_id' => $role->id, 'step_type' => $step, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('analytics_daily')->insert(['role_id' => $role->id, 'date' => '2026-06-01', 'desktop_views' => 3, 'mobile_views' => 4, 'tablet_views' => 5, 'unknown_views' => 6]);
        DB::table('analytics_daily')->insert(['role_id' => $role->id, 'date' => '2026-01-01', 'desktop_views' => 100]);

        foreach ([['sub_a', 'incomplete', '2026-01-02'], ['sub_b', 'canceled', '2026-01-11'], ['sub_c', 'active', '2026-01-21']] as [$id, $status, $at]) {
            DB::table('subscriptions')->insert(['role_id' => $role->id, 'type' => 'default', 'stripe_id' => $id, 'stripe_status' => $status, 'stripe_price' => 'price_x', 'quantity' => 1, 'created_at' => $at, 'updated_at' => $at]);
        }

        $data = app(GrowthExportService::class)->build(now()->subDays(30), now(), now()->subDays(60), now()->subDays(31));
        $i = array_flip($data['schedules']['columns']);
        $sid = (fn () => $this->hashId('s', $role->id))->call(app(GrowthExportService::class));
        $row = collect($data['schedules']['rows'])->firstWhere($i['sid'], $sid);

        $this->assertNotNull($row);
        $this->assertSame(3, $row[$i['events_total']]);
        $this->assertSame(2, $row[$i['events_public']]);
        $this->assertSame(2, $row[$i['events_by_source']]['created']);
        $this->assertSame(1, $row[$i['events_by_source']]['other_schedules']);
        $this->assertSame(3, $row[$i['ticket_types']]);
        $this->assertSame(2, $row[$i['paid_ticket_types']]);
        $this->assertSame(1, $row[$i['followers']]);
        $this->assertSame(1, $row[$i['subscribers']]);
        $this->assertSame(1, $row[$i['interests_90d']]);
        $this->assertSame(2, $row[$i['interests_total']]);
        $this->assertSame(1, $row[$i['appointment_types']]);
        $this->assertSame(5, $row[$i['newsletter_emails_this_month']]);
        $this->assertSame(['apple', 'banana'], $row[$i['dismissed_steps']]);
        $this->assertSame(18, $row[$i['views_90d']]);
        $this->assertEquals(10, $row[$i['days_to_upgrade']]);
        $this->assertSame('2026-04', $row[$i['first_paid_sale_month']]);
        $this->assertNull($row[$i['gmv_currency']]);
        $this->assertEqualsCanonicalizing(['USD', 'unknown'], array_keys($row[$i['gmv_recent_by_currency']]));
    }
}
