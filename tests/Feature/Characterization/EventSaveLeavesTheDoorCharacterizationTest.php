<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\TicketPreset;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the event form reads AFTER the save, of what the save changed first (docs/REFACTOR_PLAN.md
 * S2.7(b), the input without the request). The save takes the Tickets panel's fields away when a
 * preset is applied or the presets-only tab was posted (SaveEvent::settleTicketPreset()), and
 * "Save these tickets as a preset" is one of those fields, so the form's own read of it afterwards
 * finds nothing and saves no preset. Pinned as it behaves: the tickets a pressed preset gave the
 * event are that preset already.
 *
 * And what SubmitEventRequest takes out of the fields before it hands them to the save: the
 * answers, which belong to the curator's form and not to the submitter's schedule the event is
 * saved on.
 */
class EventSaveLeavesTheDoorCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);
    }

    private function preset(int $roleId): TicketPreset
    {
        return TicketPreset::create(['role_id' => $roleId, 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => true,
            'settings' => ['currency_code' => 'EUR', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5]]]]);
    }

    private function fields(array $extra = []): array
    {
        return $extra + [
            'name' => 'Night', 'starts_at' => now()->addDays(5)->setTime(20, 0)->format('Y-m-d H:i:s'), 'duration' => 2,
            'save_ticket_preset' => 1, 'ticket_preset_name' => 'Copy',
        ];
    }

    public function test_a_new_event_given_a_pressed_preset_saves_no_preset_of_its_tickets(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $preset = $this->preset($venue->id);

        $this->actingAs($owner)->post(route('event.store', ['subdomain' => $venue->subdomain]), $this->fields([
            'ticket_panel' => 'full', 'ticket_preset_id' => UrlUtils::encodeId($preset->id), 'ticket_preset_apply' => 1,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1, Event::where('name', 'Night')->count(), 'the event saved');
        $this->assertSame(['Regular'], TicketPreset::pluck('name')->all());
    }

    public function test_an_update_given_a_pressed_preset_saves_no_preset_of_its_tickets(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $preset = $this->preset($venue->id);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'user_id' => $owner->id]);

        $this->actingAs($owner)->put(route('event.update', ['subdomain' => $venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), $this->fields([
            'name' => 'Night', 'ticket_panel' => 'full', 'ticket_preset_id' => UrlUtils::encodeId($preset->id), 'ticket_preset_apply' => 1,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Night', $event->fresh()->name, 'the event saved');
        $this->assertSame(['Regular'], TicketPreset::pluck('name')->all());
    }

    public function test_an_update_from_the_presets_tab_saves_no_preset(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $this->preset($venue->id);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'user_id' => $owner->id]);

        $this->actingAs($owner)->put(route('event.update', ['subdomain' => $venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), $this->fields([
            'name' => 'Night', 'ticket_panel' => 'presets',
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('Night', $event->fresh()->name, 'the event saved');
        $this->assertSame(['Regular'], TicketPreset::pluck('name')->all());
    }

    public function test_the_full_tab_saves_its_tickets_as_a_preset(): void
    {
        // The control: nothing took the field away, so the form saves the preset.
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'user_id' => $owner->id]);

        $this->actingAs($owner)->put(route('event.update', ['subdomain' => $venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), $this->fields([
            'ticket_panel' => 'full', 'tickets_enabled' => 1, 'ticket_currency_code' => 'EUR', 'payment_method' => 'cash',
            'tickets' => [['type' => 'Entry', 'price' => 7]],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(['Copy'], TicketPreset::pluck('name')->all());
    }

    public function test_a_submission_saved_on_the_submitters_schedule_keeps_no_answer_the_curator_did_not_ask(): void
    {
        // The talent's save would keep any posted answer (its own fields read with no list), so the
        // Action removes them before it, and lays the curator's own answers in afterwards. An
        // answer to a field the curator keeps off its form is in neither.
        $curator = $this->createCurator($this->createOwner(), [
            'accept_requests' => true,
            'require_account' => true,
            'event_custom_fields' => [
                'gear' => ['name' => 'Gear', 'type' => 'string', 'show_on_request' => true],
                'internal' => ['name' => 'Internal note', 'type' => 'string', 'show_on_request' => false],
            ],
        ]);

        $this->postJson(route('event.guest_import.store', ['subdomain' => $curator->subdomain]), [
            'name' => 'Submitted With Account',
            'starts_at' => now()->addDays(4)->format('Y-m-d H:i:s'),
            'duration' => 2,
            'account_mode' => 'register',
            'terms' => true,
            'account_name' => 'Sam Guest',
            'account_email' => 'sam-submit@eventschedule-test.org',
            'account_password' => 'password1234',
            'schedule_name' => 'Sam Band',
            'custom_field_values' => ['internal' => 'injected'],
        ])->assertOk();

        $this->assertNull(Event::where('name', 'Submitted With Account')->firstOrFail()->custom_field_values);
    }

    public function test_a_submission_with_an_account_is_saved_as_the_submitters_own_event(): void
    {
        // Who saves is the account the door signed in, not a stand-in: the event is theirs and
        // not marked as a guest's (EventListingController::decline() mails a guest submission's maker).
        $curator = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_account' => true]);

        $this->postJson(route('event.guest_import.store', ['subdomain' => $curator->subdomain]), [
            'name' => 'Submitted With Account',
            'starts_at' => now()->addDays(4)->format('Y-m-d H:i:s'),
            'duration' => 2,
            'account_mode' => 'register',
            'terms' => true,
            'account_name' => 'Sam Guest',
            'account_email' => 'sam-submit@eventschedule-test.org',
            'account_password' => 'password1234',
            'schedule_name' => 'Sam Band',
        ])->assertOk();

        $event = Event::where('name', 'Submitted With Account')->firstOrFail();
        $this->assertFalse((bool) $event->is_guest_submission);
        $this->assertSame('sam-submit@eventschedule-test.org', $event->user->email);
    }
}
