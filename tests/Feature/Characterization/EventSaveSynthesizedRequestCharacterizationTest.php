<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Repos\EventRepo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Landmine L1 (REFACTOR_PLAN.md Section 4), pinned for S2.7. The recurrence section of
 * EventRepo::saveEvent() asks the GLOBAL request() whether the event repeats and which weekdays
 * it falls on, while it reads the frequency, the end and the added and skipped dates from the
 * $request it was handed. Over HTTP the two are the same request. The callers that build their
 * own Request (WhatsAppWebhookController, EventbriteController, FeedEventWriter,
 * ImportCuratorEvents) hand saveEvent() one that request() never sees, so on those paths the
 * two halves come from different requests.
 *
 * None of those callers asks for a recurring event today (each sends one_time or once), so this
 * is not a reachable bug report; it is the shape a decomposition must keep token for token.
 */
class EventSaveSynthesizedRequestCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function saveWith(User $owner, Role $schedule, array $fields): Event
    {
        $request = new Request(array_merge([
            'name' => 'Synthesized',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
        ], $fields));
        $request->setUserResolver(fn () => $owner);

        return app(EventRepo::class)->saveEvent($schedule, $request, null, false);
    }

    public function test_a_handed_request_asking_for_a_series_is_saved_as_a_one_time_event(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $event = $this->saveWith($owner, $schedule, [
            'schedule_type' => 'recurring',
            'recurring_frequency' => 'weekly',
            'days_of_week_1' => '1',
            'recurring_end_type' => 'after_events',
            'recurring_end_value' => '4',
            'recurring_include_dates' => ['2026-09-01'],
            'recurring_exclude_dates' => ['2026-09-08'],
        ]);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'days_of_week' => null,
            'recurring_frequency' => null,
            'recurring_interval' => null,
            'recurring_end_type' => 'never',
            'recurring_end_value' => null,
            'recurring_include_dates' => null,
            'recurring_exclude_dates' => null,
        ]);
    }

    public function test_the_series_and_its_weekdays_come_from_the_global_request_and_the_rest_from_the_handed_one(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        // What request() answers: a series on Tuesdays, ending after 9, with its own dates.
        $this->app->instance('request', Request::create('/elsewhere', 'POST', [
            'schedule_type' => 'recurring',
            'recurring_frequency' => 'every_n_weeks',
            'recurring_interval' => '5',
            'days_of_week_2' => '1',
            'recurring_end_type' => 'after_events',
            'recurring_end_value' => '9',
            'recurring_include_dates' => ['2026-10-01'],
            'recurring_exclude_dates' => ['2026-10-08'],
        ]));

        // What saveEvent() was handed: one-time, with a Thursday and an end of its own.
        $event = $this->saveWith($owner, $schedule, [
            'schedule_type' => 'one_time',
            'days_of_week_4' => '1',
            'recurring_end_type' => 'after_events',
            'recurring_end_value' => '3',
            'recurring_include_dates' => ['2026-09-01'],
            'recurring_exclude_dates' => ['2026-09-08'],
        ]);

        // The frequency is the handed request's (absent, so the 'weekly' default), the weekdays
        // the global one's (Tuesday, not Thursday), and the end and the dates the handed one's.
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'recurring_frequency' => 'weekly',
            'recurring_interval' => null,
            'days_of_week' => '0010000',
            'recurring_end_type' => 'after_events',
            'recurring_end_value' => '3',
        ]);
        $this->assertSame(['2026-09-01'], $event->fresh()->recurring_include_dates);
        $this->assertSame(['2026-09-08'], $event->fresh()->recurring_exclude_dates);
    }
}
