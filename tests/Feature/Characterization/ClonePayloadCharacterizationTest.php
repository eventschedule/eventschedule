<?php

namespace Tests\Feature\Characterization;

use App\Models\EventPart;
use App\Models\Ticket;
use App\Repos\EventRepo;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a copy of an event starts from (EventRepo::buildClonePayload(), docs/REFACTOR_PLAN.md S3.1):
 * the `cloned_event` payload EventController::create() reads, read here key by key, beyond what
 * EventDuplicateTest and EventTemplateTest see through the form.
 */
class ClonePayloadCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_payload_carries_the_series_the_preset_and_the_schedules(): void
    {
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $venue = $this->createRole($owner, 'venue');
        $curator = $this->createCurator($owner);
        $group = $this->createGroup($curator);
        $event = $this->createEvent($talent, [
            'days_of_week' => '0101000', 'recurring_frequency' => 'weekly',
            'recurring_include_dates' => ['2026-12-24'], 'recurring_exclude_dates' => ['2026-12-31'],
            'sponsor_mode' => 'custom', 'sponsor_logos' => json_encode([['name' => 'A', 'logo' => 'sponsor_a.png']]),
            'flyer_image_url' => 'flyer_abc123.png', 'rsvp_sold' => 7,
        ]);
        $event->forceFill(['ticket_preset_id' => 42, 'custom_field_values_role_id' => $venue->id])->saveQuietly();
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $event->roles()->attach($curator->id, ['is_accepted' => true, 'group_id' => $group->id]);
        Ticket::create(['event_id' => $event->id, 'type' => 'Drink', 'price' => 3, 'quantity' => 10, 'description' => 'One drink', 'is_addon' => true]);
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'description' => 'Open', 'start_time' => '19:00', 'end_time' => '20:00', 'sort_order' => 0]);

        $payload = EventRepo::buildClonePayload($event->fresh());

        $this->assertSame('0101000', $payload['event']['days_of_week']);
        $this->assertSame(['2026-12-24'], $payload['event']['recurring_include_dates']);
        $this->assertSame(['2026-12-31'], $payload['event']['recurring_exclude_dates']);
        $this->assertSame(42, (int) $payload['event']['ticket_preset_id']);
        $this->assertSame($venue->id, (int) $payload['event']['custom_field_values_role_id']);
        $this->assertSame('default', $payload['event']['sponsor_mode'], 'its own sponsors without the logos would show none');
        $this->assertNull($payload['event']['sponsor_logos']);
        $this->assertNull($payload['event']['flyer_image_url']);
        $this->assertSame(0, $payload['event']['rsvp_sold']);
        $this->assertArrayNotHasKey('slug', $payload['event']);
        $this->assertSame('flyer_abc123.png', $payload['flyer_image_filename']);
        $this->assertSame([[]], $payload['tickets'], 'no tickets is one empty row');
        $this->assertSame([['type' => 'Drink', 'quantity' => 10, 'price' => '3.00', 'description' => 'One drink']], array_map(fn ($a) => array_merge($a, ['price' => number_format((float) $a['price'], 2, '.', '')]), $payload['addons']));
        $this->assertSame(UrlUtils::encodeId($venue->id), $payload['venue_id']);
        $this->assertSame([$talent->id], array_map(fn ($m) => UrlUtils::decodeId($m['id']), $payload['selected_members']));
        // Every schedule the event is on, as EventController::create() ticks the curators among them.
        $expected = array_map(fn ($id) => UrlUtils::encodeId($id), [$talent->id, $venue->id, $curator->id]);
        sort($expected);
        $curators = $payload['curators'];
        sort($curators);
        $this->assertSame($expected, $curators);
        $this->assertSame([UrlUtils::encodeId($curator->id) => UrlUtils::encodeId($group->id)], $payload['curator_groups']);
        $this->assertSame([['name' => 'Doors', 'description' => 'Open', 'start_time' => '19:00', 'end_time' => '20:00']],
            array_map(fn ($p) => array_merge($p, ['start_time' => substr((string) $p['start_time'], 0, 5), 'end_time' => substr((string) $p['end_time'], 0, 5)]), $payload['parts']));
    }

    public function test_a_demo_flyer_is_not_copied(): void
    {
        $owner = $this->createOwner();
        $event = $this->createEvent($this->createRole($owner, 'talent'), ['flyer_image_url' => 'demo_flyer.png']);

        $this->assertNull(EventRepo::buildClonePayload($event)['flyer_image_filename']);
    }
}
