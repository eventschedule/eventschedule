<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Dashboard\PendingActions;
use App\Services\Demo\DemoService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Dashboard\PendingActions::items(), the dashboard's "Needs attention" list, held before it is cut
 * into steps (lane 14k): each kind of row over something on both sides of its rule, whole rows, and
 * the order they come in. DashboardPageCharacterizationTest and ScheduleTransferTest hold two of
 * the kinds through the page.
 */
class PendingActionsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $mine;

    private Role $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        config(['app.hosted' => true]);

        $this->owner = $this->createOwner();
        $this->mine = $this->createRole($this->owner, 'venue', ['name' => 'Mine']);
        $this->stranger = $this->createRole($this->createOwner(), 'venue', ['name' => 'Somebody else']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function event(Role $role, array $attrs = [], int $days = 10): Event
    {
        return $this->createEvent($role, $attrs + ['creator_role_id' => $role->id, 'starts_at' => now()->addDays($days)->format('Y-m-d H:i:s')]);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(?array $ids = null): array
    {
        app()->forgetInstance('userRoles');
        $this->actingAs($this->owner->fresh());

        return PendingActions::items(collect($ids ?? $this->owner->editor()->pluck('roles.id')))->all();
    }

    /** The rows of one kind, as [what it is about, how many]. */
    private function counted(array $rows, string $type): array
    {
        return array_values(array_map(fn ($row) => [$row['subtitle'], $row['count']], array_filter($rows, fn ($row) => $row['type'] === $type)));
    }

    private function editUrl(Role $role, Event $event, string $row): string
    {
        return route('event.edit', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]).'?engagement='.$row.'#section-engagement';
    }

    public function test_nothing_waiting_is_an_empty_list(): void
    {
        $this->event($this->mine);

        $this->assertSame([], $this->rows());
        $this->assertSame([], $this->rows([]));
    }

    public function test_a_schedule_offered_to_this_person_is_listed_with_or_without_schedules_of_their_own(): void
    {
        $this->owner->forceFill(['email' => 'Olive@gmail.com'])->save();
        $offer = function (string $name, array $attrs = [], bool $deleted = false) {
            $role = $this->createRole($this->createOwner(), 'venue', ['name' => $name, 'is_deleted' => $deleted]);
            DB::table('role_transfers')->insert($attrs + ['role_id' => $role->id, 'from_user_id' => $role->user_id, 'to_email' => 'olive@gmail.com',
                'token' => 'token-'.$name, 'status' => 'pending', 'expires_at' => now()->addDay()]);
        };
        $offer('Offered');
        $offer('Expired', ['expires_at' => now()->subMinute()]);
        $offer('Answered', ['status' => 'declined']);
        $offer('For another', ['to_email' => 'pat@gmail.com']);
        $offer('Gone', deleted: true);

        $row = ['type' => 'schedule_transfer', 'count' => 1, 'title' => __('messages.pending_action_schedule_transfer'), 'subtitle' => 'Offered',
            'url' => route('role.transfer.show', ['token' => 'token-Offered']), 'color' => 'amber'];
        $this->assertSame([$row], $this->rows());
        $this->assertSame([$row], $this->rows([]));
    }

    public function test_overdue_installments_are_one_row_for_everything_this_person_manages(): void
    {
        $plan = function (Event $event, Role $role, string $status = 'delinquent', array $sale = []) {
            DB::table('sale_installment_plans')->insert(['sale_id' => $this->createSale($event, $role, $sale)->id, 'currency' => 'USD', 'total_amount' => 100,
                'installment_count' => 3, 'status' => $status, 'secret' => Str::random(32)]);
        };
        $event = $this->event($this->mine);
        $plan($event, $this->mine);
        $plan($event, $this->mine);
        $plan($event, $this->mine, 'active');
        $plan($event, $this->mine, sale: ['is_deleted' => true]);
        $plan($this->event($this->mine, ['is_cancelled' => true]), $this->mine);
        $plan($this->event($this->stranger), $this->stranger);

        $this->assertSame([[
            'type' => 'installments_overdue', 'count' => 2, 'title' => '2 overdue installment payments', 'subtitle' => __('messages.installments'),
            'url' => route('sales', ['tab' => 'installments']), 'color' => 'amber',
        ]], $this->rows());

        // Read by what the person manages, not by the schedules asked about; but asked only when there are some.
        $this->assertSame([], $this->rows([]));
    }

    public function test_requests_are_counted_by_schedule(): void
    {
        $second = $this->createRole($this->owner, 'talent', ['name' => 'Second']);
        $request = function (Role $role, ?bool $answer = null): Event {
            $event = $this->createEvent($role, ['creator_role_id' => $this->stranger->id, 'user_id' => $this->stranger->user_id]);
            DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->update(['is_accepted' => $answer]);

            return $event;
        };
        $request($this->mine);
        $request($this->mine);
        $request($this->mine, true);
        $request($this->mine, false);
        $request($second);
        $request($this->stranger);

        $rows = $this->rows();

        $this->assertSame([
            'type' => 'requests', 'count' => 2, 'title' => '2 event requests', 'subtitle' => 'Mine',
            'url' => route('role.view_admin', ['subdomain' => $this->mine->subdomain, 'tab' => 'requests']), 'color' => 'blue',
        ], $rows[0]);
        $this->assertSame([['Mine', 2], ['Second', 1]], $this->counted($rows, 'requests'));
        $this->assertCount(2, $rows);

        // Only the schedules asked about, and only those this person has a place on.
        $this->assertSame([['Second', 1]], $this->counted($this->rows([$second->id, $this->stranger->id]), 'requests'));
    }

    public function test_events_a_calendar_sync_holds_back_are_counted_until_they_are_decided(): void
    {
        $hold = function (Role $role, array $event = ['is_draft' => true], array $hold = [], ?Role $on = null) {
            DB::table('calendar_import_holds')->insert($hold + ['event_id' => $this->event($role, $event)->id, 'role_id' => ($on ?? $role)->id, 'reason' => 'private']);
        };
        $hold($this->mine);
        $hold($this->mine, ['is_draft' => true], ['decided_at' => null]);
        $hold($this->mine, hold: ['decided_at' => now()]);
        $hold($this->mine, ['is_draft' => false]);
        $hold($this->mine, ['is_draft' => true, 'is_cancelled' => true]);
        $hold($this->stranger, on: $this->mine);
        $hold($this->stranger);

        $this->assertSame([[
            'type' => 'calendar_waiting', 'count' => 2, 'title' => '2 events from your calendar are waiting', 'subtitle' => 'Mine',
            'url' => route('role.calendar_review', ['subdomain' => $this->mine->subdomain]), 'color' => 'blue',
        ]], $this->rows());
        $this->assertSame([], $this->rows([$this->stranger->id]));
    }

    public function test_which_priced_events_a_free_schedule_is_told_it_cannot_sell(): void
    {
        $free = ['plan_type' => 'free', 'plan_expires' => '2025-12-02', 'trial_ends_at' => null];
        $priced = function (Role $role, array $attrs = [], int $days = 10, array $ticket = []): Event {
            $event = $this->event($role, $attrs + ['tickets_enabled' => true], $days);
            $this->createTicket($event, $ticket + ['price' => 25]);

            return $event;
        };

        $blocked = $this->createRole($this->owner, 'venue', $free + ['name' => 'Free']);
        $priced($blocked);
        // Ended within the last day, a series whose first date is long past, and one with no date.
        $priced($blocked, ['starts_at' => now()->subHours(20)->format('Y-m-d H:i:s')]);
        $priced($blocked, ['days_of_week' => '1111111', 'recurring_frequency' => 'weekly'], -90);
        DB::table('events')->where('id', $priced($blocked)->id)->update(['starts_at' => null]);
        // None of these.
        $priced($blocked, days: -3);
        $priced($blocked, ['days_of_week' => '1111111', 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'on_date', 'recurring_end_value' => '2026-10-01'], -90);
        $priced($blocked, ['is_draft' => true]);
        $priced($blocked, ['is_cancelled' => true]);
        $priced($blocked, ['tickets_enabled' => false]);
        $priced($blocked, ['tickets_grandfathered_at' => now()]);
        $priced($blocked, ['appointment_type_id' => $this->createAppointmentType($blocked)->id]);
        $priced($blocked, ticket: ['price' => 0]);
        $priced($blocked, ticket: ['is_deleted' => true]);
        $priced($blocked, ticket: ['is_addon' => true]);
        // Listed here, made elsewhere.
        $priced($this->stranger)->roles()->attach($blocked->id, ['is_accepted' => true]);

        $one = $this->createRole($this->owner, 'venue', $free + ['name' => 'One']);
        $priced($one);
        $this->createRole($this->owner, 'venue', $free + ['name' => 'Nothing priced']);
        $priced($this->mine);
        $theirs = $this->createRole($this->createOwner(), 'venue', $free + ['name' => 'Only a team member']);
        $theirs->users()->attach($this->owner->id, ['level' => 'admin']);
        $priced($theirs);
        $priced($this->createRole($this->owner, 'venue', $free + ['name' => 'The demo', 'subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]));

        $rows = $this->rows();

        $this->assertSame([
            'type' => 'ticket_quota', 'count' => 4, 'title' => '4 events have paid tickets that cannot be sold', 'subtitle' => 'Free',
            'url' => route('role.view_admin', ['subdomain' => $blocked->subdomain, 'tab' => 'plan']), 'color' => 'amber',
        ], $rows[0]);
        $this->assertSame([['Free', 4], ['One', 1]], $this->counted($rows, 'ticket_quota'));
        $this->assertCount(2, $rows);

        // An install of your own has no plans.
        config(['app.hosted' => false]);
        $this->assertSame([], $this->rows());
    }

    /** One event's videos, comments and photos are one row, its polls' suggestions another, its ride reports a third. */
    public function test_what_fans_sent_in_is_counted_by_event(): void
    {
        $fan = User::factory()->create();
        $video = fn (Event $event, bool $approved = false) => DB::table('event_videos')->insert(['event_id' => $event->id, 'user_id' => $fan->id,
            'youtube_url' => 'https://youtu.be/x', 'is_approved' => $approved]);
        $comment = fn (Event $event, bool $approved = false) => DB::table('event_comments')->insert(['event_id' => $event->id, 'user_id' => $fan->id,
            'comment' => 'Great night', 'is_approved' => $approved]);
        $photo = fn (Event $event, bool $approved = false) => DB::table('event_photos')->insert(['event_id' => $event->id, 'user_id' => $fan->id,
            'photo_url' => 'x.jpg', 'is_approved' => $approved]);
        $poll = fn (Event $event, ?array $pending) => DB::table('event_polls')->insert(['event_id' => $event->id, 'question' => 'Which song?',
            'options' => '["A","B"]', 'pending_options' => $pending === null ? null : json_encode($pending)]);

        $first = $this->event($this->mine, ['name' => 'First Night']);
        $video($first);
        $comment($first);
        $comment($first);
        $photo($first);
        $video($first, true);
        $comment($first, true);
        $photo($first, true);
        $poll($first, [['text' => 'C'], ['text' => 'D']]);
        $poll($first, [['text' => 'E']]);
        $poll($first, null);

        $second = $this->event($this->mine, ['name' => 'Second Night']);
        $photo($second);
        $poll($second, []);

        $third = $this->event($this->mine, ['name' => 'Third Night']);
        $poll($third, [['text' => 'G']]);

        $elsewhere = $this->event($this->stranger, ['name' => 'Elsewhere']);
        $video($elsewhere);
        $poll($elsewhere, [['text' => 'F']]);

        $this->assertSame([
            ['type' => 'fan_content', 'count' => 4, 'title' => '4 submissions to review', 'subtitle' => 'First Night · Mine',
                'url' => $this->editUrl($this->mine, $first, 'fan_content'), 'color' => 'purple'],
            ['type' => 'fan_content', 'count' => 1, 'title' => '1 submission to review', 'subtitle' => 'Second Night · Mine',
                'url' => $this->editUrl($this->mine, $second, 'fan_content'), 'color' => 'purple'],
            ['type' => 'polls', 'count' => 3, 'title' => '3 poll suggestions', 'subtitle' => 'First Night · Mine',
                'url' => $this->editUrl($this->mine, $first, 'polls'), 'color' => 'green'],
            ['type' => 'polls', 'count' => 1, 'title' => '1 poll suggestion', 'subtitle' => 'Third Night · Mine',
                'url' => $this->editUrl($this->mine, $third, 'polls'), 'color' => 'green'],
        ], $this->rows());
    }

    /** An event that is on one of this person's schedules links there, whoever else it is on. */
    public function test_the_event_rows_link_through_a_schedule_of_this_persons(): void
    {
        $event = $this->event($this->stranger, ['name' => 'Shared']);
        $event->roles()->attach($this->mine->id, ['is_accepted' => true]);
        DB::table('event_comments')->insert(['event_id' => $event->id, 'user_id' => $this->owner->id, 'comment' => 'Hi', 'is_approved' => false]);
        DB::table('event_polls')->insert(['event_id' => $event->id, 'question' => 'Q', 'options' => '[]', 'pending_options' => '["C"]']);

        $this->assertSame(
            [$this->editUrl($this->mine, $event, 'fan_content'), $this->editUrl($this->mine, $event, 'polls')],
            array_column($this->rows(), 'url'),
        );
    }

    /** Every event row leads to the event's form, so an event whose form refuses this person has none. */
    public function test_an_event_this_person_cannot_edit_has_no_row(): void
    {
        $curator = $this->createRole($this->owner, 'curator', ['name' => 'My list', 'carpool_enabled' => true]);
        $fan = User::factory()->create();
        $waiting = function (string $name, Role $by, array $links) use ($fan): Event {
            $event = $this->event($by, ['name' => $name, 'user_id' => $by->user_id]);
            foreach ($links as [$role, $answer]) {
                DB::table('event_role')->insert(['event_id' => $event->id, 'role_id' => $role->id, 'is_accepted' => $answer, 'gives_rights' => 1]);
            }
            DB::table('event_comments')->insert(['event_id' => $event->id, 'user_id' => $fan->id, 'comment' => 'Hi', 'is_approved' => false]);
            DB::table('event_polls')->insert(['event_id' => $event->id, 'question' => 'Q', 'options' => '[]', 'pending_options' => '["C"]']);
            $offer = DB::table('carpool_offers')->insertGetId(['event_id' => $event->id, 'user_id' => $fan->id, 'city' => 'Springfield', 'total_spots' => 3, 'status' => 'active']);
            DB::table('carpool_reports')->insert(['reporter_user_id' => $this->owner->id, 'reported_user_id' => $fan->id, 'carpool_offer_id' => $offer, 'reason' => 'Late']);

            return $event;
        };

        $events = [
            $waiting('Listed', $this->stranger, [[$curator, true]]),
            $waiting('Declined by the list', $this->stranger, [[$curator, false]]),
            $waiting('Declined by the venue', $this->stranger, [[$this->mine, false]]),
            $waiting('The list made it', $curator, []),
            $waiting('At the venue', $this->stranger, [[$this->mine, true]]),
            $waiting('Asked of the venue', $this->stranger, [[$this->mine, null]]),
            $waiting('Listed and at the venue', $this->stranger, [[$curator, true], [$this->mine, true]]),
        ];
        // From before events.creator_role_id: whoever it was put on first owns it.
        $events[] = $first = $waiting('Old, the list had it first', $curator, [[$this->stranger, true]]);
        $events[] = $later = $waiting('Old, listed later', $this->stranger, [[$curator, true]]);
        DB::table('events')->whereIn('id', [$first->id, $later->id])->update(['creator_role_id' => null]);
        $taken = $events[] = $waiting('Made here, taken off', $this->mine, [[$curator, true]]);
        DB::table('event_role')->where('event_id', $taken->id)->where('role_id', $this->mine->id)->delete();

        $rows = $this->rows();
        $named = fn (string $type) => collect($rows)->where('type', $type)->map(fn ($row) => Str::before($row['subtitle'], ' · '))->sort()->values()->all();
        $open = collect($events)->filter(fn ($event) => auth()->user()->can('update', $event->fresh()))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Asked of the venue', 'At the venue', 'Listed and at the venue', 'Made here, taken off', 'Old, the list had it first', 'The list made it'], $open);
        $this->assertSame($open, $named('fan_content'));
        $this->assertSame($open, $named('polls'));
        // Ride reports also want a schedule that offers rides, which the venue does not.
        $this->assertSame(['Listed and at the venue', 'Made here, taken off', 'Old, the list had it first', 'The list made it'], $named('carpool'));

        foreach ($rows as $row) {
            $this->get($row['url'])->assertOk();
        }
    }

    public function test_ride_reports_are_counted_where_the_schedule_offers_rides(): void
    {
        $fans = User::factory()->count(3)->create();
        $reports = function (Event $event, int $count, string $status = 'active') use ($fans) {
            $offer = DB::table('carpool_offers')->insertGetId(['event_id' => $event->id, 'user_id' => $fans[0]->id, 'city' => 'Springfield', 'total_spots' => 3, 'status' => $status]);
            foreach (range(1, $count) as $n) {
                DB::table('carpool_reports')->insert(['reporter_user_id' => $fans[$n]->id, 'reported_user_id' => $fans[0]->id, 'carpool_offer_id' => $offer, 'reason' => 'Late']);
            }
        };
        $rides = $this->createRole($this->owner, 'talent', ['name' => 'Rides', 'carpool_enabled' => true]);

        // Also on a schedule of theirs that offers none, which the event was put on first.
        $event = $this->event($this->mine, ['name' => 'Away Game']);
        $event->roles()->attach($rides->id, ['is_accepted' => true]);
        $reports($event, 2);
        $reports($event, 1, 'cancelled');

        $reports($this->event($this->mine, ['name' => 'No rides here']), 1);
        $reports($this->event($this->stranger, ['name' => 'Elsewhere']), 1);
        $ended = $this->event($rides, ['name' => 'Ride cancelled']);
        $reports($ended, 1, 'cancelled');

        $this->assertSame([[
            'type' => 'carpool', 'count' => 2, 'title' => '2 carpool reports to review', 'subtitle' => 'Away Game · Rides',
            'url' => $this->editUrl($rides, $event, 'carpool'), 'color' => 'amber',
        ]], $this->rows());
    }

    public function test_the_rows_come_by_kind_and_then_by_how_many(): void
    {
        $fan = User::factory()->create();
        $this->mine->forceFill(['carpool_enabled' => true])->save();
        $comments = function (Event $event, int $count) use ($fan) {
            foreach (range(1, $count) as $n) {
                DB::table('event_comments')->insert(['event_id' => $event->id, 'user_id' => $fan->id, 'comment' => 'Hi '.$n, 'is_approved' => false]);
            }
        };
        $few = $this->event($this->mine, ['name' => 'Few']);
        $many = $this->event($this->mine, ['name' => 'Many']);
        $comments($few, 1);
        $comments($many, 11);
        DB::table('event_polls')->insert(['event_id' => $few->id, 'question' => 'Q', 'options' => '[]', 'pending_options' => '["C"]']);
        $offer = DB::table('carpool_offers')->insertGetId(['event_id' => $few->id, 'user_id' => $fan->id, 'city' => 'Springfield', 'total_spots' => 3]);
        DB::table('carpool_reports')->insert(['reporter_user_id' => $this->owner->id, 'reported_user_id' => $fan->id, 'carpool_offer_id' => $offer, 'reason' => 'Late']);
        DB::table('sale_installment_plans')->insert(['sale_id' => $this->createSale($few, $this->mine)->id, 'currency' => 'USD', 'total_amount' => 100,
            'installment_count' => 3, 'status' => 'delinquent', 'secret' => Str::random(32)]);
        DB::table('role_transfers')->insert(['role_id' => $this->stranger->id, 'from_user_id' => $this->stranger->user_id, 'to_email' => strtolower($this->owner->email),
            'token' => 'token', 'status' => 'pending', 'expires_at' => now()->addDay()]);
        foreach ([1, 2] as $n) {
            DB::table('calendar_import_holds')->insert(['event_id' => $this->event($this->mine, ['is_draft' => true])->id, 'role_id' => $this->mine->id, 'reason' => 'private']);
        }
        $asked = $this->createEvent($this->mine, ['creator_role_id' => $this->stranger->id, 'user_id' => $this->stranger->user_id]);
        DB::table('event_role')->where('event_id', $asked->id)->update(['is_accepted' => null]);

        $this->assertSame([
            [0, 'installments_overdue', 1], [1, 'requests', 1], [2, 'fan_content', 11], [3, 'fan_content', 1], [4, 'polls', 1],
            [5, 'carpool', 1], [6, 'calendar_waiting', 2], [7, 'schedule_transfer', 1],
        ], array_map(fn ($key, $row) => [$key, $row['type'], $row['count']], array_keys($rows = $this->rows()), $rows));

        // The same with nothing an event's fans sent in.
        foreach (['event_comments', 'event_polls', 'carpool_reports'] as $table) {
            DB::table($table)->delete();
        }
        $this->assertSame(['installments_overdue', 'requests', 'calendar_waiting', 'schedule_transfer'], array_column($this->rows(), 'type'));
    }
}
