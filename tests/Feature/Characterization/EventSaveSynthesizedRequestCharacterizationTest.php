<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Landmine L1 (REFACTOR_PLAN.md Section 4), as the owner decided it on 2026-11-30: a save reads its
 * recurrence from the request it was HANDED, all of it (Save\ApplyRecurrence on a RecurrenceChoice).
 *
 * Until then the recurrence section asked the GLOBAL request() whether the event repeats and on
 * which weekdays, and the handed $request for the frequency, the end and the dates. Over HTTP the
 * two are one request; the callers that build their own (WhatsAppWebhookController,
 * EventbriteController, FeedEventWriter, ImportCuratorEvents) got the two halves from different
 * requests. These two tests pinned that, and are flipped in the commit that made the change.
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

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, null, false))->event;
    }

    public function test_a_handed_request_asking_for_a_series_is_saved_as_that_series(): void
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
            'days_of_week' => '0100000',
            'recurring_frequency' => 'weekly',
            'recurring_interval' => null,
            'recurring_end_type' => 'after_events',
            'recurring_end_value' => '4',
        ]);
        $this->assertSame(['2026-09-01'], $event->fresh()->recurring_include_dates);
        $this->assertSame(['2026-09-08'], $event->fresh()->recurring_exclude_dates);
    }

    public function test_the_running_request_has_no_say_in_a_handed_requests_recurrence(): void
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

        // What saveEvent() was handed: a one-time event, whatever else it carries.
        $event = $this->saveWith($owner, $schedule, [
            'schedule_type' => 'one_time',
            'days_of_week_4' => '1',
            'recurring_end_type' => 'after_events',
            'recurring_end_value' => '3',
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
}
