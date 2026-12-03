<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the request pages' door (EventSubmissionController::guestImport()) checks of what was sent
 * before it hands it to SubmitEventRequest, beyond what EventRequestSubmitCharacterizationTest,
 * GuestSubmitProtectionTest and the rest hold: the honeypot, a schedule that takes no requests,
 * the lengths and ranges each field is held to and the words they are named by, the visibility a
 * guest may not set (in a JSON body and in a form body), the schedule's own questions (none on a
 * free plan, only those on the request form), the booking-form schedule's refusal, and the answer's
 * sentence. Written before the door's checks become named steps of the door (docs/REFACTOR_PLAN.md,
 * lane 14i), against the code as it was.
 *
 * One planted break cannot be caught: dropping the removal from the JSON bag alone. A JSON
 * request's input bag IS its JSON bag (Illuminate\Http\Request::createFromBase() sets one to the
 * other), so the removal from `$request->request` beside it already takes the key out of both.
 */
class GuestImportDoorCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Mail::fake();
    }

    private function curator(array $attrs = []): Role
    {
        return $this->createCurator($this->createOwner(), $attrs + [
            'accept_requests' => true,
            'require_account' => false,
            'require_approval' => true,
        ]);
    }

    private function body(array $over = []): array
    {
        return $over + [
            'name' => 'Jazz Night',
            'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00',
            'duration' => 2,
        ];
    }

    private function submit(Role $role, array $over = [])
    {
        return $this->postJson(route('event.guest_import.store', ['subdomain' => $role->subdomain]), $this->body($over));
    }

    public function test_a_tripped_honeypot_and_a_schedule_taking_no_requests_save_nothing(): void
    {
        $this->submit($this->curator(), ['website' => 'https://spam.example.org'])->assertStatus(422);
        $this->submit($this->curator(['accept_requests' => false]))->assertForbidden();
        $this->assertSame(0, Event::count());
    }

    public function test_each_field_is_held_to_what_its_column_takes(): void
    {
        $role = $this->curator();

        $this->submit($role, ['name' => str_repeat('n', 256)])->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->submit($role, ['name_en' => str_repeat('n', 256)])->assertStatus(422)->assertJsonValidationErrors(['name_en']);
        $this->submit($role, ['duration' => 9000])->assertStatus(422)->assertJsonValidationErrors(['duration']);
        $this->submit($role, ['venue_name' => 'Hall', 'venue_postal_code' => str_repeat('9', 256)])->assertStatus(422)->assertJsonValidationErrors(['venue_postal_code']);
        $this->submit($role, ['coupon_code' => 'SAVE', 'coupon_discount_type' => 'percentage', 'coupon_discount' => 150])->assertStatus(422)->assertJsonValidationErrors(['coupon_discount']);
        $this->assertSame(0, Event::count());
    }

    public function test_a_start_it_cannot_read_is_named_as_the_start_time(): void
    {
        $response = $this->submit($this->curator(), ['starts_at' => 'tomorrow evening'])->assertStatus(422);

        $this->assertStringContainsString(__('messages.start_time'), $response->json('errors.starts_at.0'));
    }

    public function test_a_guest_sets_no_visibility_in_a_json_body_or_a_form_body(): void
    {
        $role = $this->curator();

        $this->submit($role, ['name' => 'From JSON', 'is_draft' => 1, 'is_private' => 1])->assertOk();
        $this->post(route('event.guest_import.store', ['subdomain' => $role->subdomain]), $this->body(['name' => 'From a form', 'is_draft' => 1, 'is_private' => 1]))->assertOk();

        foreach (['From JSON', 'From a form'] as $name) {
            $event = Event::where('name', $name)->sole();
            $this->assertFalse((bool) $event->is_draft, $name);
            $this->assertFalse((bool) $event->is_private, $name);
        }
    }

    public function test_a_free_schedule_keeps_no_answer_and_a_pro_one_only_those_its_form_asks(): void
    {
        $fields = [
            'gear' => ['name' => 'Gear', 'type' => 'string', 'show_on_request' => true],
            'internal' => ['name' => 'Internal note', 'type' => 'string', 'show_on_request' => false],
        ];

        $pro = $this->curator(['event_custom_fields' => $fields]);
        $this->submit($pro, ['name' => 'Pro night', 'custom_field_values' => ['gear' => 'Amp', 'internal' => 'injected']])->assertOk();
        $this->assertSame(['gear' => 'Amp'], Event::where('name', 'Pro night')->sole()->custom_field_values);

        $free = $this->createFreeRole($this->createOwner(), 'curator', [
            'accept_requests' => true, 'require_account' => false, 'require_approval' => true, 'event_custom_fields' => $fields,
        ]);
        $this->submit($free, ['name' => 'Free night', 'custom_field_values' => ['gear' => 'Amp']])->assertOk();
        $this->assertNull(Event::where('name', 'Free night')->sole()->custom_field_values);
    }

    public function test_a_schedule_with_the_booking_form_turns_the_submit_page_away(): void
    {
        $role = $this->curator(['require_account' => true, 'event_request_form' => 'booking']);

        $this->submit($role)->assertForbidden();
        $this->assertSame(0, Event::count());
    }

    public function test_the_answer_says_whether_the_event_is_up_or_waiting(): void
    {
        $waiting = $this->curator();
        $this->submit($waiting, ['name' => 'Waits'])->assertOk()
            ->assertJsonPath('event.status', 'pending')
            ->assertJsonPath('event.message', __('messages.event_request_received', ['name' => $waiting->getDisplayName(true)]));

        $open = $this->curator(['require_approval' => false]);
        $this->submit($open, ['name' => 'Up now'])->assertOk()
            ->assertJsonPath('event.status', 'live')
            ->assertJsonPath('event.message', __('messages.event_created_guest'));
    }
}
