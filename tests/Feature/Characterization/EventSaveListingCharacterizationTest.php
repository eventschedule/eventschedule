<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\TicketPreset;
use App\Repos\EventRepo;
use App\Services\TicketPresets;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The accept loop of EventRepo::saveEvent() and the AI flyer's no-op case, beyond
 * TicketPresetLockTest and AiImageOwnershipTest (REFACTOR_PLAN.md S2.7): an event a bound team
 * member makes elsewhere waits on the binding schedule when it takes sign-ups or links out to
 * them, not only when it sells tickets; a curator's sub-schedule must be its own; and a flyer name
 * the event already holds is neither re-checked nor refused.
 */
class EventSaveListingCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_bound_members_event_that_takes_sign_ups_or_links_out_waits_on_the_venue(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $member = $this->createOwner();
        $venue->users()->attach($member->id, ['level' => 'admin']);
        TicketPreset::create(['role_id' => $venue->id, 'name' => 'Regular', 'kind' => 'tickets', 'is_default' => true, 'sort_order' => 0, 'settings' => [
            'currency_code' => 'EUR', 'payment_method' => 'cash', 'tickets' => [['type' => 'Entry', 'price' => 5, 'quantity' => null]],
        ]]);
        TicketPresets::setTeamUsesPresets($venue, true);
        $talent = $this->createRole($member, 'talent');

        $post = fn (array $data) => $this->actingAs($member)->post(route('event.store', ['subdomain' => $talent->subdomain]), array_merge([
            'name' => 'My night '.Str::random(4),
            'starts_at' => now()->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2, 'schedule_type' => 'one_time',
            'venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => 1,
            'ticket_panel' => 'full', 'tickets_enabled' => 0,
        ], $data));
        $accepted = fn () => DB::table('event_role')->where('event_id', Event::query()->latest('id')->value('id'))->where('role_id', $venue->id)->value('is_accepted');

        $post(['rsvp_enabled' => 1])->assertSessionHasNoErrors();
        $this->assertNotEquals(1, $accepted(), 'sign-ups wait for the owner');

        $post(['rsvp_enabled' => 0, 'registration_url' => 'https://tickets.example/night'])->assertSessionHasNoErrors();
        $this->assertNotEquals(1, $accepted(), 'a link out to sign-ups waits too');
    }

    public function test_a_posted_acceptance_kept_for_is_not_read(): void
    {
        // The schedules the API's keeps carried rather than named reach the accept loop from
        // Save\KeepUnsent itself. Until S2.7(b) they rode in an acceptance_kept_for key the loop
        // read from whatever was sent, so a form that posted it by hand left its own venue waiting.
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $talent = $this->createRole($owner, 'talent');

        $post = fn (array $data) => $this->actingAs($owner)->post(route('event.store', ['subdomain' => $talent->subdomain]), array_merge([
            'name' => 'Our night '.Str::random(4),
            'starts_at' => now()->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2, 'schedule_type' => 'one_time',
            'venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => 1,
        ], $data));
        $accepted = fn () => DB::table('event_role')->where('event_id', Event::query()->latest('id')->value('id'))->where('role_id', $venue->id)->value('is_accepted');

        $post([])->assertSessionHasNoErrors();
        $this->assertEquals(1, $accepted(), 'the owner\'s own venue accepts it');

        $post(['acceptance_kept_for' => [$venue->id]])->assertSessionHasNoErrors();
        $this->assertEquals(1, $accepted(), 'a posted acceptance_kept_for is not read');
    }

    public function test_a_curators_sub_schedule_from_another_schedule_is_not_filed(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $curator = $this->createCurator($owner, ['require_approval' => false]);
        $foreignGroup = $this->createGroup($this->createRole($this->createOwner(), 'talent'));

        $this->actingAs($owner);
        $request = new Request([
            'name' => 'Filed', 'starts_at' => '2026-08-15 20:00:00', 'duration' => 2, 'schedule_type' => 'one_time',
            'curators' => [UrlUtils::encodeId($curator->id)],
            'curator_groups' => [UrlUtils::encodeId($curator->id) => UrlUtils::encodeId($foreignGroup->id)],
        ]);
        $request->setUserResolver(fn () => $owner);
        $event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, null, true, 'America/New_York'))->event;

        $this->assertDatabaseHas('event_role', ['event_id' => $event->id, 'role_id' => $curator->id, 'group_id' => null]);
    }

    public function test_posting_back_the_flyer_the_event_already_has_is_not_a_refused_ai_flyer(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $event = $this->createEvent($schedule, ['flyer_image_url' => 'flyer_alreadyhere1.png']);

        $this->actingAs($owner);
        $request = new Request([
            'name' => 'Same flyer', 'starts_at' => '2026-08-15 20:00:00', 'duration' => 2, 'schedule_type' => 'one_time',
            'ai_flyer_image' => 'flyer_alreadyhere1.png',
        ]);
        $request->setUserResolver(fn () => $owner);
        $outcome = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($schedule, $request, $event, true, 'America/New_York'));

        $this->assertFalse($outcome->aiImageRejected);
        $this->assertSame('flyer_alreadyhere1.png', $event->fresh()->getAttributes()['flyer_image_url']);
    }
}
