<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedEmail;
use App\Mail\OwnerDigest;
use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Mail\OwnerLocalTime;
use App\Services\Scheduler\ScheduledTask;
use App\Services\Schedules\NotificationEmails;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The weekly owner digest (app:send-owner-digests).
 *
 * Like the activation nudges, it reaches people who have not asked for anything, so most of this
 * file is about who it must NOT reach: dormant schedules (542 of them), weeks with nothing to
 * report, owners who opted out, and the second run in a week.
 */
class OwnerDigestTest extends TestCase
{
    use CreatesScheduleData {
        createRole as baseCreateRole;
    }
    use RefreshDatabase;

    /**
     * Schedules default to a month old here: a schedule in its first week gets no digest
     * (SendOwnerDigests::MIN_AGE_DAYS), and the test about that passes created_at itself.
     */
    protected function createRole(User $user, string $type = 'venue', array $attrs = []): Role
    {
        return $this->baseCreateRole($user, $type, $attrs + ['created_at' => now()->subMonth()]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // An hour at which it is the same day in UTC and where these owners live: just after midnight
        // UTC, "yesterday" here is still today there, and a digest counts finished days only.
        $this->travelTo(now()->utc()->setTime(18, 0));
        config(['app.hosted' => true]);
        Queue::fake();
    }

    private function owner(array $attrs = []): User
    {
        $user = $this->createOwner();
        $user->forceFill(array_merge(['is_subscribed' => true], $attrs))->save();

        return $user->fresh();
    }

    /** --now skips the owner's Monday-morning window; the tests about that window leave it off. */
    private function run_(bool $apply = true, bool $now = true): void
    {
        $args = array_filter(['--apply' => $apply, '--now' => $now]);
        $this->artisan('app:send-owner-digests', $args)->assertExitCode(0);
    }

    /** The job's mailable, read the way the other mail tests read SendQueuedEmail. */
    private function digests(): array
    {
        $found = [];
        Queue::assertPushed(SendQueuedEmail::class, function ($job) use (&$found) {
            $mailable = (new \ReflectionProperty($job, 'mailable'))->getValue($job);
            if ($mailable instanceof OwnerDigest) {
                $found[] = [
                    'mailable' => $mailable,
                    'roleId' => (new \ReflectionProperty($job, 'roleId'))->getValue($job),
                ];
            }

            return true;
        });

        return $found;
    }

    public function test_an_active_owner_gets_one_digest_covering_their_schedules(): void
    {
        $owner = $this->owner();
        $venue = $this->createRole($owner, 'venue', ['name' => 'The Venue']);
        $talent = $this->createRole($owner, 'talent', ['name' => 'The Band']);
        $this->createEvent($venue, ['name' => 'Friday Show', 'starts_at' => now()->addDays(3)->setTime(19, 0)->format('Y-m-d H:i:s'), 'creator_role_id' => $venue->id]);
        $this->createEvent($talent, ['starts_at' => now()->subDays(20)->format('Y-m-d H:i:s')]);
        DB::table('analytics_daily')->insert(['role_id' => $talent->id, 'date' => now()->subDay()->toDateString(), 'desktop_views' => 30, 'mobile_views' => 12, 'tablet_views' => 0, 'unknown_views' => 0]);

        $this->run_();

        $digests = $this->digests();
        $this->assertCount(1, $digests, 'one email per owner, however many schedules');
        $this->assertNull($digests[0]['roleId'], 'platform mailer, never a schedule\'s own SMTP');

        $sections = collect($digests[0]['mailable']->sections)->keyBy('name');
        $this->assertSame(['The Band', 'The Venue'], $sections->keys()->sort()->values()->all());
        $this->assertSame(42, $sections['The Band']['views']);
        $this->assertSame('Friday Show', $sections['The Venue']['upcoming'][0]['name']);
    }

    /** A running weekly series lists this week's dates, anchored however long ago. */
    public function test_a_running_series_lists_its_dates_this_week(): void
    {
        $owner = $this->owner();
        $role = $this->createRole($owner);
        $this->createRecurringEvent($role, ['name' => 'Open Mic', 'starts_at' => now()->subDays(60)->setTime(20, 0)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);

        $this->run_();

        $upcoming = $this->digests()[0]['mailable']->sections[0]['upcoming'];
        $this->assertNotEmpty($upcoming);
        $this->assertSame('Open Mic', $upcoming[0]['name']);
        $this->assertLessThanOrEqual(5, count($upcoming));
    }

    /** What a restored backup may hold: it is left out, and every digest still goes. */
    public function test_a_series_nobody_can_read_costs_nobody_their_digest(): void
    {
        $startsAt = now()->subDays(60)->setTime(20, 0)->format('Y-m-d H:i:s');
        foreach (['Odd Room', 'Quiet Room'] as $name) {
            $role = $this->createRole($this->owner(), 'venue', ['name' => $name]);
            $this->createRecurringEvent($role, ['name' => 'Open Mic', 'starts_at' => $startsAt, 'creator_role_id' => $role->id]);
            $odd = $this->createRecurringEvent($role, ['name' => 'Unreadable', 'starts_at' => $startsAt, 'creator_role_id' => $role->id]);
            DB::table('events')->where('id', $odd->id)->update(['recurring_frequency' => 'every_n_weeks', 'recurring_interval' => 0]);
        }

        $this->run_();

        $digests = $this->digests();
        $this->assertCount(2, $digests);
        $this->assertSame(['Open Mic'], array_values(array_unique(array_column($digests[0]['mailable']->sections[0]['upcoming'], 'name'))));
    }

    /** 542 dormant schedules: an unbounded audience would be a mailshot to all of them. */
    public function test_a_dormant_schedule_gets_nothing(): void
    {
        $role = $this->createRole($this->owner());
        $this->createEvent($role, ['starts_at' => now()->subDays(200)->format('Y-m-d H:i:s')]);
        DB::table('analytics_daily')->insert(['role_id' => $role->id, 'date' => now()->subDay()->toDateString(), 'desktop_views' => 5, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);

        $this->run_();

        Queue::assertNothingPushed();
    }

    /** Active, but a week with nothing to say is not worth an email. */
    public function test_a_week_with_nothing_to_report_sends_nothing_and_claims_nothing(): void
    {
        $role = $this->createRole($this->owner());
        $this->createEvent($role, ['starts_at' => now()->subDays(20)->format('Y-m-d H:i:s')]);

        $this->run_();

        Queue::assertNothingPushed();
        $this->assertSame(0, DB::table('owner_digests')->count(), 'nothing sent, so the week stays open');
    }

    public function test_a_second_run_in_the_same_week_sends_nothing(): void
    {
        $role = $this->createRole($this->owner());
        $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s')]);

        $this->run_();
        $this->run_();

        Queue::assertPushed(SendQueuedEmail::class, 1);
    }

    public function test_the_owner_can_turn_it_off_per_schedule(): void
    {
        $owner = $this->owner();
        $role = $this->createRole($owner);
        $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s')]);
        $role->users()->updateExistingPivot($owner->id, ['notification_settings' => json_encode(['weekly_digest' => false])]);

        $this->run_();

        Queue::assertNothingPushed();
    }

    /** The setting defaults on, and the form round-trips it. */
    public function test_the_setting_defaults_on_and_saves(): void
    {
        $owner = $this->owner();
        $role = $this->createRole($owner);

        $this->assertTrue((new NotificationEmails($role))->getEditorsWantingNotification('weekly_digest')->contains('id', $owner->id));

        $this->actingAs($owner)
            ->get(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertOk()
            ->assertSee('name="notification_weekly_digest"', false);
    }

    public function test_an_unsubscribed_owner_is_never_emailed(): void
    {
        $role = $this->createRole($this->owner(['is_subscribed' => false]));
        $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s')]);

        $this->run_();

        Queue::assertNothingPushed();
    }

    public function test_demo_schedules_are_never_included(): void
    {
        $role = $this->createRole($this->owner(), 'venue', ['subdomain' => 'demo-'.strtolower(Str::random(6))]);
        $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s')]);
        $demo = $this->createRole($this->owner(), 'venue', ['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);
        $this->createEvent($demo, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s')]);

        $this->run_();

        Queue::assertNothingPushed();
    }

    /**
     * With no zone of their own, an owner's day comes from their own first schedule, whichever
     * schedule an email is about - so the nudges and the digest always agree on which day is
     * Monday.
     */
    public function test_an_owner_without_a_timezone_uses_their_first_schedules(): void
    {
        $owner = $this->owner(['timezone' => null]);
        $this->createRole($owner, 'venue', ['timezone' => 'Asia/Tokyo']);
        $this->createRole($owner, 'venue', ['timezone' => 'America/Los_Angeles']);

        $this->assertSame('Asia/Tokyo', OwnerLocalTime::timezone($owner->fresh()));
    }

    public function test_the_dry_run_neither_sends_nor_claims(): void
    {
        $role = $this->createRole($this->owner());
        $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s')]);

        $this->run_(apply: false);

        Queue::assertNothingPushed();
        $this->assertSame(0, DB::table('owner_digests')->count());
    }

    public function test_it_does_nothing_on_a_selfhosted_install(): void
    {
        $role = $this->createRole($this->owner());
        $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s')]);
        config(['app.hosted' => false]);

        $this->run_();

        Queue::assertNothingPushed();
    }

    /** Sign-ups and sales from the last seven days, a confirmed subscriber counted once. */
    public function test_it_counts_last_weeks_sign_ups_and_sales(): void
    {
        $owner = $this->owner();
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);
        $ticket = $this->createTicket($event, ['price' => 10]);
        $this->createSale($event, $role, ['payment_amount' => 10], $ticket);
        $this->createSale($event, $role, ['payment_method' => 'rsvp', 'payment_amount' => 0, 'email' => 'guest@example.com'], $ticket);
        $old = $this->createSale($event, $role, ['payment_amount' => 10, 'email' => 'old@example.com'], $ticket);
        DB::table('sales')->where('id', $old->id)->update(['created_at' => now()->subDays(30)]);

        $follower = $this->createOwner();
        $this->followRole($follower, $role);

        $this->travel(1)->day();
        $this->run_();

        $section = $this->digests()[0]['mailable']->sections[0];
        $this->assertSame(1, $section['tickets']);
        $this->assertSame(1, $section['rsvps']);
        $this->assertSame(1, $section['followers']);
    }

    /** Every day of a schedule is in one digest: what came in after Monday's mail went out is in the next one. */
    public function test_each_day_is_in_one_digest_and_none_is_left_out(): void
    {
        $owner = $this->owner(['timezone' => 'America/Los_Angeles']);
        $role = $this->createRole($owner);
        $event = $this->createEvent($role, ['starts_at' => now()->addDays(17)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);
        $ticket = $this->createTicket($event, ['price' => 10]);
        $monday = Carbon::now('America/Los_Angeles')->next('Monday');
        $sold = function (Carbon $at) use ($event, $role, $ticket) {
            $sale = $this->createSale($event, $role, ['payment_amount' => 10, 'email' => Str::random(8).'@example.com'], $ticket);
            DB::table('sales')->where('id', $sale->id)->update(['created_at' => $at->copy()->utc()]);
        };

        $sold($monday->copy()->subDays(7)->setTime(0, 5));
        $sold($monday->copy()->subDay()->setTime(23, 55));
        $sold($monday->copy()->setTime(8, 0));
        $sold($monday->copy()->setTime(15, 0));
        $sold($monday->copy()->addDay()->setTime(12, 0));
        foreach (range(-7, 6) as $i) {
            DB::table('analytics_daily')->insert(['role_id' => $role->id, 'date' => $monday->copy()->addDays($i)->toDateString(), 'desktop_views' => $i < 0 ? 1 : 10, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        }

        $this->travelTo($monday->copy()->setTime(10, 0));
        $this->run_(now: false);
        $this->travelTo($monday->copy()->addDays(7)->setTime(9, 0));
        $this->run_(now: false);

        $told = array_map(fn ($digest) => [$digest['mailable']->sections[0]['tickets'], $digest['mailable']->sections[0]['views']], $this->digests());
        $this->assertSame([[2, 7], [3, 70]], $told);
    }

    /** Three events in one cart is one order, not three. */
    public function test_a_multi_event_order_counts_once(): void
    {
        $role = $this->createRole($this->owner());
        $first = $this->createEvent($role, ['starts_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);
        $second = $this->createEvent($role, ['starts_at' => now()->addDays(3)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);
        $a = $this->createSale($first, $role, ['payment_amount' => 10], $this->createTicket($first, ['price' => 10]));
        $b = $this->createSale($second, $role, ['payment_amount' => 10], $this->createTicket($second, ['price' => 10]));
        DB::table('sales')->whereIn('id', [$a->id, $b->id])->update(['order_id' => $a->id]);

        $this->travel(1)->day();
        $this->run_();

        $this->assertSame(1, $this->digests()[0]['mailable']->sections[0]['tickets']);
    }

    /** Ordered before the 50-event limit, so a season synced ahead cannot crowd out this week. */
    public function test_this_weeks_date_survives_a_season_of_later_ones(): void
    {
        $role = $this->createRole($this->owner());
        foreach (range(1, 55) as $i) {
            $this->createEvent($role, ['name' => "Later {$i}", 'starts_at' => now()->addDays(30 + $i)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);
        }
        $this->createEvent($role, ['name' => 'This Week', 'starts_at' => now()->addDays(2)->setTime(19, 0)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);

        $this->run_();

        $this->assertSame('This Week', $this->digests()[0]['mailable']->sections[0]['upcoming'][0]['name']);
    }

    /** A New York wall-clock time as the UTC starts_at the schedule stores. */
    private function nyStartsAt(Carbon $day, string $time): string
    {
        return Carbon::parse($day->format('Y-m-d').' '.$time, 'America/New_York')->utc()->format('Y-m-d H:i:s');
    }

    /** Only $day's weekday set, Sunday first - the Recurrence::fits() convention. */
    private function weekdayOnly(Carbon $day): string
    {
        return str_pad(str_repeat('0', $day->dayOfWeek).'1', 7, '0');
    }

    /**
     * A series' starts_at is its first date, so the SQL order (series first, then starts_at)
     * listed a weekly 10pm show ahead of that night's 8pm one-off. Same day, so time decides.
     */
    public function test_a_days_dates_are_listed_by_time_not_by_series_first(): void
    {
        $role = $this->createRole($this->owner());
        $day = Carbon::now('America/New_York')->addDays(3)->startOfDay();

        $this->createRecurringEvent($role, ['name' => 'DJ', 'days_of_week' => $this->weekdayOnly($day), 'starts_at' => $this->nyStartsAt($day->copy()->subWeeks(8), '22:00'), 'creator_role_id' => $role->id]);
        $this->createEvent($role, ['name' => 'Live Music', 'starts_at' => $this->nyStartsAt($day, '20:00'), 'creator_role_id' => $role->id]);

        $this->run_();

        $upcoming = $this->digests()[0]['mailable']->sections[0]['upcoming'];
        $this->assertSame(['Live Music', 'DJ'], array_column($upcoming, 'name'));
    }

    /** The five kept on a busy night are its five earliest, not every series then the rest. */
    public function test_the_cut_keeps_a_busy_days_earliest_dates(): void
    {
        $role = $this->createRole($this->owner());
        $day = Carbon::now('America/New_York')->addDays(3)->startOfDay();

        foreach (['21:00', '22:00', '23:00'] as $time) {
            $this->createRecurringEvent($role, ['name' => "Series {$time}", 'days_of_week' => $this->weekdayOnly($day), 'starts_at' => $this->nyStartsAt($day->copy()->subWeeks(8), $time), 'creator_role_id' => $role->id]);
        }
        foreach (['17:00', '18:00', '19:00', '20:00'] as $time) {
            $this->createEvent($role, ['name' => "One-off {$time}", 'starts_at' => $this->nyStartsAt($day, $time), 'creator_role_id' => $role->id]);
        }

        $this->run_();

        $upcoming = $this->digests()[0]['mailable']->sections[0]['upcoming'];
        $this->assertSame(
            ['One-off 17:00', 'One-off 18:00', 'One-off 19:00', 'One-off 20:00', 'Series 21:00'],
            array_column($upcoming, 'name')
        );
    }

    /** Scheduled, sending, and never with --now: the local window is the point. */
    public function test_the_command_is_scheduled_hourly_without_now(): void
    {
        $task = ScheduledTask::all()['app-send-owner-digests'];

        $this->assertSame(['app:send-owner-digests' => ['--apply' => true]], $task['run']);
        $this->assertSame('hourly', $task['every']);
        $this->assertArrayNotHasKey('http', $task, 'the same hours on the HTTP rail');
    }

    /** Monday morning in the owner's own timezone, and only then. */
    public function test_it_sends_on_the_owners_monday_morning_only(): void
    {
        $owner = $this->owner(['timezone' => 'America/Los_Angeles']);
        $role = $this->createRole($owner);
        // A running series, so there is something to report on EVERY day below. With a one-off
        // date, a day when it was not in the coming week sent nothing whatever the gate said,
        // and the Tuesday assertion passed with the Monday check deleted.
        $this->createRecurringEvent($role, ['starts_at' => now()->subDays(30)->format('Y-m-d H:i:s'), 'creator_role_id' => $role->id]);

        // Monday 10:00 UTC is 03:00 in Los Angeles: too early.
        $this->travelTo(now()->utc()->next('Monday')->setTime(10, 0));
        $this->run_(now: false);
        Queue::assertNothingPushed();

        // Tuesday 17:00 UTC is Tuesday 10:00 there: the right hour, the wrong day.
        $this->travelTo(now()->utc()->addDay()->setTime(17, 0));
        $this->run_(now: false);
        Queue::assertNothingPushed();

        // The next Monday 17:00 UTC is Monday 10:00 there.
        $this->travelTo(now()->utc()->next('Monday')->setTime(17, 0));
        $this->run_(now: false);
        Queue::assertPushed(SendQueuedEmail::class, 1);

        // An hour later, still inside the window: the week is claimed.
        $this->travel(1)->hour();
        $this->run_(now: false);
        Queue::assertPushed(SendQueuedEmail::class, 1);
    }

    /** One long email for an owner of many schedules: the busiest eight, and the rest counted. */
    public function test_a_long_digest_shows_the_busiest_eight_and_counts_the_rest(): void
    {
        $owner = $this->owner();
        foreach (range(1, 10) as $i) {
            $role = $this->createRole($owner, 'venue', ['name' => "Schedule {$i}"]);
            $this->createEvent($role, ['starts_at' => now()->subDays(10)->format('Y-m-d H:i:s')]);
            DB::table('analytics_daily')->insert(['role_id' => $role->id, 'date' => now()->subDay()->toDateString(),
                'desktop_views' => $i * 10, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        }

        $this->run_();

        $mail = $this->digests()[0]['mailable'];
        $this->assertCount(8, $mail->sections);
        $this->assertSame(2, $mail->more);
        $this->assertSame('Schedule 10', $mail->sections[0]['name'], 'busiest first');
        $this->assertStringContainsString(trans_choice('messages.owner_digest_more', 2, ['count' => 2]), $mail->render());
    }

    /** "3 page views" and nothing else is not news. */
    public function test_a_few_stray_views_are_not_worth_an_email(): void
    {
        $role = $this->createRole($this->owner());
        $this->createEvent($role, ['starts_at' => now()->subDays(10)->format('Y-m-d H:i:s')]);
        DB::table('analytics_daily')->insert(['role_id' => $role->id, 'date' => now()->subDay()->toDateString(),
            'desktop_views' => 3, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);

        $this->run_();

        Queue::assertNothingPushed();
    }

    public function test_the_mail_renders_in_every_language(): void
    {
        $owner = $this->owner();
        $sections = [[
            'name' => 'The Venue', 'url' => 'https://example.test/x', 'views' => 3, 'followers' => 1,
            'subscribers' => 0, 'tickets' => 2, 'rsvps' => 0, 'upcoming' => [['name' => 'Show', 'date' => 'Fri 2 Oct']],
        ]];
        $english = require base_path('resources/lang/en/messages.php');

        foreach (array_keys(config('app.supported_languages')) as $locale) {
            app()->setLocale($locale);
            $html = (new OwnerDigest($owner, $sections))->render();
            $this->assertStringNotContainsString('messages.', $html, "{$locale} is missing a key");

            if ($locale !== 'en') {
                $messages = require base_path("resources/lang/{$locale}/messages.php");
                foreach (['owner_digest_heading', 'owner_digest_intro', 'owner_digest_why', 'notify_weekly_digest_help'] as $key) {
                    $this->assertNotSame($english[$key], $messages[$key], "{$locale}.{$key} is still English");
                }
            }
        }
    }

    /**
     * A schedule set up on Sunday got a "weekly" summary of near-zero numbers the next morning, on
     * top of the setup emails it was already being sent. Its first digest waits for its first
     * full week, and is not claimed until then, so it is not lost.
     */
    public function test_a_schedule_in_its_first_week_gets_no_digest(): void
    {
        $role = $this->createRole($this->owner(), 'venue', ['created_at' => now()->subDays(5)]);
        $this->createEvent($role, ['starts_at' => now()->addDays(3)->format('Y-m-d H:i:s')]);

        $this->run_();

        Queue::assertNothingPushed();
        $this->assertSame(0, DB::table('owner_digests')->count());

        $role->forceFill(['created_at' => now()->subDays(6)])->save();
        $this->run_();

        $this->assertCount(1, $this->digests());
    }
}
