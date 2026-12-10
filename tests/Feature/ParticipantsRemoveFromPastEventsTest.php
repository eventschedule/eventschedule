<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\ParticipantBooking;
use App\Models\Role;
use App\Services\Participants\ParticipantBookings;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Remove from past events, on the Participants tab: a curator found wrong performers on its
 * events (Duplicate carries a lineup over) and could take them off only one event at a time.
 * The ticked participants come off the schedule's OWN events that are over, and nothing else
 * changes: events still to come, a series still running, an event the schedule only lists, the
 * participants' own schedules and the schedule's booking details about them.
 */
class ParticipantsRemoveFromPastEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function act(string $name): Role
    {
        $role = new Role;
        $role->subdomain = 'act'.strtolower(Str::random(10));
        $role->type = 'talent';
        $role->name = $name;
        $role->timezone = 'America/New_York';
        $role->save();

        return $role->fresh();
    }

    private function ownEvent(Role $schedule, array $attrs, array $acts): Event
    {
        $event = $this->createEvent($schedule, $attrs + ['creator_role_id' => $schedule->id]);
        foreach ($acts as $act) {
            $event->roles()->attach($act->id, ['is_accepted' => true]);
        }

        return $event;
    }

    private function daysAgo(int $days, int $hour = 12): string
    {
        return Carbon::now('UTC')->subDays($days)->setTime($hour, 0)->format('Y-m-d H:i:s');
    }

    private function on(Event $event, Role $act): bool
    {
        return $event->roles()->where('roles.id', $act->id)->exists();
    }

    private function url(Role $schedule, string $name, array $query = []): string
    {
        return route($name, ['subdomain' => $schedule->subdomain] + $query);
    }

    public function test_the_owner_takes_the_ticked_performers_off_the_schedules_own_past_events_and_nothing_else(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator', ['name' => 'City Nights']);
        $wrong = $this->act('Wrong Band');
        $right = $this->act('Right Band');

        $past = $this->ownEvent($curator, ['starts_at' => $this->daysAgo(10)], [$wrong, $right]);
        $upcoming = $this->ownEvent($curator, ['starts_at' => Carbon::now('UTC')->addDays(5)->format('Y-m-d H:i:s')], [$wrong]);
        // Started an hour ago and runs three: not over yet.
        $tonight = $this->ownEvent($curator, ['starts_at' => Carbon::now('UTC')->subHour()->format('Y-m-d H:i:s'), 'duration' => 3], [$wrong]);
        $endedSeries = $this->ownEvent($curator, [
            'starts_at' => $this->daysAgo(120), 'days_of_week' => '1111111', 'recurring_frequency' => 'weekly',
            'recurring_end_type' => 'on_date', 'recurring_end_value' => Carbon::now('UTC')->subDays(30)->format('Y-m-d'),
        ], [$wrong]);
        $runningSeries = $this->ownEvent($curator, [
            'starts_at' => $this->daysAgo(120), 'days_of_week' => '1111111', 'recurring_frequency' => 'weekly',
        ], [$wrong]);
        $seriesEndingLater = $this->ownEvent($curator, [
            'starts_at' => $this->daysAgo(120), 'days_of_week' => '1111111', 'recurring_frequency' => 'weekly',
            'recurring_end_type' => 'on_date', 'recurring_end_value' => Carbon::now('UTC')->addDays(30)->format('Y-m-d'),
        ], [$wrong]);

        // Another schedule's past event the curator only lists: its lineup is not the curator's.
        $otherOwner = $this->createRole($this->createOwner(), 'venue');
        $listed = $this->createEvent($otherOwner, ['creator_role_id' => $otherOwner->id, 'starts_at' => $this->daysAgo(10)]);
        $listed->roles()->attach($curator->id, ['is_accepted' => true]);
        $listed->roles()->attach($wrong->id, ['is_accepted' => true]);

        $booking = ParticipantBookings::forParticipant($curator, $wrong);

        $this->actingAs($owner)
            ->postJson($this->url($curator, 'participant_booking.remove_past_count'), ['participants' => [UrlUtils::encodeId($wrong->id)]])
            ->assertOk()->assertExactJson(['events' => 2, 'participants' => 1]);

        $this->actingAs($owner)
            ->post($this->url($curator, 'participant_booking.remove_past'), ['participants' => [UrlUtils::encodeId($wrong->id)]])
            ->assertRedirect()
            ->assertSessionHas('message', 'Removed 1 performer from 2 past events.');

        $this->assertFalse($this->on($past, $wrong));
        $this->assertFalse($this->on($endedSeries, $wrong));
        $this->assertTrue($this->on($past, $right), 'a performer who was not ticked stays');
        $this->assertTrue($this->on($past, $curator), 'the schedule stays on its own event');
        foreach ([$upcoming, $tonight, $runningSeries, $seriesEndingLater, $listed] as $kept) {
            $this->assertTrue($this->on($kept, $wrong), $kept->starts_at);
        }

        // The participant's own schedule and the curator's booking details about it are kept.
        $this->assertNotNull(Role::find($wrong->id));
        $this->assertNotNull(ParticipantBooking::find($booking->id));

        $log = AuditLog::where('action', 'schedule.participants_remove_past')->where('model_id', $curator->id)->sole();
        $this->assertSame(['events' => 2, 'participants' => 1], $log->new_values);
    }

    public function test_a_series_that_ended_lately_is_over_only_once_its_last_occurrence_is(): void
    {
        // 1pm in New York, the schedule's zone.
        Carbon::setTestNow(Carbon::parse('2026-12-10 18:00:00', 'UTC'));
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator', ['timezone' => 'America/New_York']);
        $act = $this->act('The Band');
        $daily = ['days_of_week' => '1111111', 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'on_date', 'duration' => 2];

        $endedYesterday = $this->ownEvent($curator, $daily + ['starts_at' => '2026-12-01 12:00:00', 'recurring_end_value' => '2026-12-09'], [$act]);
        // Ends today: this morning's has finished, so it is over.
        $endedThisMorning = $this->ownEvent($curator, $daily + ['starts_at' => '2026-12-01 12:00:00', 'recurring_end_value' => '2026-12-10'], [$act]);
        // Ends today, and today's is at 3pm: still to come.
        $lastIsTonight = $this->ownEvent($curator, $daily + ['starts_at' => '2026-12-01 20:00:00', 'recurring_end_value' => '2026-12-10'], [$act]);
        // Ended after a number of times, long ago.
        $afterTimes = $this->ownEvent($curator, ['days_of_week' => '1111111', 'recurring_frequency' => 'weekly', 'recurring_end_type' => 'after_events',
            'recurring_end_value' => '3', 'starts_at' => '2026-10-01 12:00:00'], [$act]);
        // Begins more than a year from now: further off than the look ahead, and not over.
        $farOff = $this->ownEvent($curator, $daily + ['starts_at' => '2028-02-10 12:00:00', 'recurring_end_value' => '2028-06-10'], [$act]);

        $this->actingAs($owner)->post($this->url($curator, 'participant_booking.remove_past'), ['participants' => [UrlUtils::encodeId($act->id)]])
            ->assertSessionHas('message', 'Removed 1 performer from 3 past events.');

        $this->assertFalse($this->on($endedYesterday, $act));
        $this->assertFalse($this->on($endedThisMorning, $act));
        $this->assertFalse($this->on($afterTimes, $act));
        $this->assertTrue($this->on($lastIsTonight, $act));
        $this->assertTrue($this->on($farOff, $act));
    }

    public function test_select_all_works_from_the_search_minus_the_rows_unticked(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');
        $alpha = $this->act('Alpha Band');
        $beta = $this->act('Beta Band');
        $gamma = $this->act('Gamma Trio');
        $past = $this->ownEvent($curator, ['starts_at' => $this->daysAgo(3)], [$alpha, $beta, $gamma]);

        $this->actingAs($owner)->post($this->url($curator, 'participant_booking.remove_past'), [
            'scope' => 'all',
            'q' => 'Band',
            'except' => [UrlUtils::encodeId($beta->id)],
        ])->assertRedirect()->assertSessionHas('message', 'Removed 1 performer from 1 past event.');

        $this->assertFalse($this->on($past, $alpha));
        $this->assertTrue($this->on($past, $beta), 'unticked after Select all');
        $this->assertTrue($this->on($past, $gamma), 'not matching the search');
    }

    public function test_a_viewer_is_refused(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');
        $act = $this->act('The Band');
        $past = $this->ownEvent($curator, ['starts_at' => $this->daysAgo(3)], [$act]);
        $viewer = $this->createOwner();
        $this->followRole($viewer, $curator, 'viewer');

        $ids = ['participants' => [UrlUtils::encodeId($act->id)]];
        $this->actingAs($viewer)->postJson($this->url($curator, 'participant_booking.remove_past_count'), $ids)->assertForbidden();
        $this->actingAs($viewer)->post($this->url($curator, 'participant_booking.remove_past'), $ids)->assertForbidden();

        // Nor is the list drawn with ticks for them.
        $this->actingAs($viewer)->get(route('role.view_admin', ['subdomain' => $curator->subdomain, 'tab' => 'participants']))
            ->assertOk()->assertDontSee('class="participant-tick', false)->assertDontSee('participant-past-dialog', false);

        $this->assertTrue($this->on($past, $act));
    }

    public function test_a_schedule_that_is_not_a_performer_is_ignored(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');
        $venue = $this->createRole($this->createOwner(), 'venue');
        $past = $this->createEvent($curator, ['creator_role_id' => $curator->id, 'starts_at' => $this->daysAgo(3)]);
        $past->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->actingAs($owner)->post($this->url($curator, 'participant_booking.remove_past'), [
            'participants' => [UrlUtils::encodeId($venue->id), UrlUtils::encodeId($curator->id)],
        ])->assertRedirect()->assertSessionHas('message', 'Removed 0 performers from 0 past events.');

        $this->assertTrue($this->on($past, $venue));
        $this->assertTrue($this->on($past, $curator));
        $this->assertFalse(AuditLog::where('action', 'schedule.participants_remove_past')->exists());
    }

    public function test_the_list_ticks_rows_with_a_participant_by_encoded_id(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator');
        $act = $this->act('Ticked Band');
        $this->ownEvent($curator, ['starts_at' => $this->daysAgo(3)], [$act]);
        $byName = ParticipantBookings::createByName($curator, 'Somebody Asked');

        $html = $this->actingAs($owner)->get(route('role.view_admin', ['subdomain' => $curator->subdomain, 'tab' => 'participants']))
            ->assertOk()->assertSee('Somebody Asked')->getContent();

        // One tick, the act's, carrying its encoded id, never the raw one; none for the booking
        // made by name, which is on no event.
        $this->assertSame(1, substr_count($html, 'class="participant-tick'));
        $this->assertStringContainsString('value="'.UrlUtils::encodeId($act->id).'"', $html);
        $this->assertStringNotContainsString('value="'.UrlUtils::encodeId($byName->id).'"', $html);
        $this->assertStringContainsString(__('messages.participant_past_remove'), $html);

        // A raw id posted is not an id.
        $this->actingAs($owner)->postJson($this->url($curator, 'participant_booking.remove_past_count'), ['participants' => [(string) $act->id]])
            ->assertOk()->assertExactJson(['events' => 0, 'participants' => 0]);
    }
}
