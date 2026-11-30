<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Repos\EventRepo;
use App\Utils\GeminiUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The questions an event asks, in EventRepo::saveEvent() (REFACTOR_PLAN.md S2.7): the per-order
 * questions (events.custom_fields) and their plan gate, the English names the save keeps or asks
 * the model for, the same for a ticket type's own questions, and the schedule-level answers
 * (custom_field_values) a form that had nothing to say about leaves alone.
 *
 * The model is stood in for by GeminiUtils::fakeResponses(), so no request leaves.
 */
class EventSaveQuestionsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** @var array<int, array<int, string>> the names each translation call asked about */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        GeminiUtils::fakeResponses(function ($prompt) {
            preg_match('/\[[^\[\]]*\]/', $prompt, $m);
            $names = json_decode($m[0] ?? '[]', true) ?: [];
            $this->asked[] = $names;

            return [array_combine($names, array_map(fn ($n) => 'EN '.$n, $names))];
        });
    }

    protected function tearDown(): void
    {
        GeminiUtils::fakeResponses(null);

        parent::tearDown();
    }

    private function save(User $owner, Role $schedule, array $fields, ?Event $event = null): Event
    {
        $this->actingAs($owner);

        $request = new Request(array_merge([
            'name' => 'Questions',
            'starts_at' => '2026-08-15 20:00:00',
            'duration' => 2,
            'schedule_type' => 'one_time',
        ], $fields));
        $request->setUserResolver(fn () => $owner);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'))->event;
    }

    private function translatingSchedule(User $owner, array $attrs = []): Role
    {
        return $this->createRole($owner, 'talent', $attrs + ['language_code' => 'fr', 'translation_language_code' => 'en']);
    }

    public function test_order_questions_keep_an_unchanged_english_name_and_ask_only_for_the_rest(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->translatingSchedule($owner);
        $event = $this->createEvent($schedule, [
            'custom_fields' => [
                'field_1' => ['name' => 'Taille', 'name_en' => 'Size kept', 'type' => 'string', 'index' => 1],
                'field_2' => ['name' => 'Ancien', 'name_en' => 'Old', 'type' => 'string', 'index' => 2],
            ],
        ]);

        $event = $this->save($owner, $schedule, [
            'custom_fields' => json_encode([
                'field_1' => ['name' => 'Taille', 'type' => 'string', 'index' => 1],
                'field_2' => ['name' => 'Nouveau', 'type' => 'string', 'index' => 2],
                'field_3' => ['name' => 'Repas', 'name_en' => 'Meal typed', 'type' => 'string', 'index' => 3],
            ]),
        ], $event);

        $fields = $event->fresh()->custom_fields;
        $this->assertSame('Size kept', $fields['field_1']['name_en']);
        $this->assertSame('EN Nouveau', $fields['field_2']['name_en']);
        $this->assertSame('Meal typed', $fields['field_3']['name_en']);
        $this->assertSame([['Nouveau']], $this->asked);
    }

    public function test_order_questions_are_dropped_from_a_save_on_no_plan_with_them(): void
    {
        $owner = $this->createOwner();
        $free = $this->createFreeRole($owner, 'talent');
        $stored = ['field_1' => ['name' => 'Stored', 'type' => 'string', 'index' => 1]];
        $event = $this->createEvent($free, ['custom_fields' => $stored]);

        $this->save($owner, $free, [
            'custom_fields' => json_encode(['field_1' => ['name' => 'Posted', 'type' => 'string', 'index' => 1]]),
        ], $event);

        $this->assertSame($stored, $event->fresh()->custom_fields);
    }

    public function test_order_questions_saved_from_a_free_schedule_count_the_events_own_plan(): void
    {
        $owner = $this->createOwner();
        config(['app.hosted' => true]);
        $pro = $this->createRole($owner, 'talent');
        $free = $this->createFreeRole($owner, 'venue');
        $event = $this->createEvent($pro);
        $event->roles()->attach($free->id, ['is_accepted' => true]);

        $this->save($owner, $free, [
            'custom_fields' => json_encode(['field_1' => ['name' => 'Posted', 'type' => 'string', 'index' => 1]]),
        ], $event);

        $this->assertSame('Posted', $event->fresh()->custom_fields['field_1']['name']);
    }

    public function test_ticket_questions_are_normalised_kept_and_translated_like_the_events(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->translatingSchedule($owner);
        $event = $this->createEvent($schedule, ['tickets_enabled' => true]);
        $ticket = $this->createTicket($event, [
            'type' => 'General',
            'custom_fields' => [
                'field_1' => ['name' => 'Taille', 'name_en' => 'Size kept', 'type' => 'string', 'index' => 1],
            ],
        ]);

        $this->save($owner, $schedule, [
            'tickets_enabled' => '1',
            'tickets' => [[
                'id' => $ticket->id,
                'type' => 'General',
                'price' => '10',
                'quantity' => '5',
                'custom_fields' => json_encode([
                    'field_1' => ['name' => 'Taille', 'type' => 'string', 'index' => 1],
                    'field_2' => ['name' => 'Choix', 'type' => 'dropdown', 'options' => ' a ,b,  c', 'index' => 1],
                ]),
            ]],
        ], $event);

        $fields = Ticket::find($ticket->id)->custom_fields;
        $this->assertSame('Size kept', $fields['field_1']['name_en']);
        $this->assertSame('EN Choix', $fields['field_2']['name_en']);
        $this->assertSame('a,b,c', $fields['field_2']['options']);
        $this->assertSame(1, $fields['field_1']['index']);
        $this->assertSame(2, $fields['field_2']['index']);
        $this->assertSame([['Choix']], $this->asked);
    }

    public function test_blank_answers_from_another_schedules_form_leave_the_owners_answers_alone(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($talent, [
            'custom_field_values' => ['field_a' => 'Talent answer'],
            'custom_field_values_role_id' => $talent->id,
        ]);
        $event->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->save($owner, $venue, ['custom_field_values' => ['field_a' => '']], $event);

        $event = $event->fresh();
        $this->assertSame(['field_a' => 'Talent answer'], $event->custom_field_values);
        $this->assertSame($talent->id, $event->custom_field_values_role_id);
    }

    public function test_answers_left_blank_on_the_schedules_own_form_are_stored_as_null(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $event = $this->createEvent($talent, [
            'custom_field_values' => ['field_a' => 'Old answer'],
            'custom_field_values_role_id' => $talent->id,
        ]);

        $this->save($owner, $talent, ['custom_field_values' => ['field_a' => '']], $event);

        $this->assertNull(DB::table('events')->where('id', $event->id)->value('custom_field_values'));
        $this->assertNull($event->fresh()->custom_field_values_role_id);
    }
}
