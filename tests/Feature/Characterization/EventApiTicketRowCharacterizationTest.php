<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the ticket rows the API gives an event (EventApiData::toApiData()), ahead of the row
 * becoming a step of its own: the sales dates, the volume discount, a band and whether it is
 * allocated, and every rule a pass carries. EventApiDataCharacterizationTest holds the rest.
 */
class EventApiTicketRowCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_every_field_of_a_ticket_and_a_pass(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $general = $this->createTicket($event, [
            'type' => 'General', 'price' => 20, 'quantity' => 80, 'description' => 'Floor',
            'sales_start_at' => '2026-11-01 10:00:00', 'sales_end_at' => '2026-12-01 18:00:00',
            'volume_discount' => ['min_quantity' => 4, 'type' => 'percentage', 'value' => 10],
            'seating_band' => 'Stalls',
        ]);
        $open = $this->createTicket($event, [
            'type' => 'Open pass', 'price' => 90, 'is_pass' => true, 'pass_usage_type' => 'visits', 'pass_max_uses' => 0,
            'pass_valid_days' => 0, 'pass_scope' => 'all_events', 'pass_allow_booking' => true, 'pass_admits_per_event' => 2,
        ]);
        $chosen = $this->createTicket($event, [
            'type' => 'Chosen pass', 'price' => 50, 'is_pass' => true, 'pass_usage_type' => 'unlimited', 'pass_max_uses' => 5,
            'pass_valid_days' => 30, 'pass_scope' => 'specific_events', 'pass_event_ids' => [1, 2, 3], 'pass_allow_booking' => false,
        ]);

        $event = Event::with(['tickets', 'addons'])->find($event->id);
        $rows = array_column(json_decode(json_encode($event->toApiData()), true)['tickets'], null, 'type');
        $general->refresh();

        $rows = [$rows['General'], $rows['Open pass'], $rows['Chosen pass']];
        $this->assertSame([
            [
                'id' => UrlUtils::encodeId($general->id),
                'type' => 'General',
                'price' => $rows[0]['price'],
                'quantity' => 80,
                'description' => 'Floor',
                'sales_start_at' => $general->sales_start_at->toIso8601String(),
                'sales_end_at' => $general->sales_end_at->toIso8601String(),
                'volume_discount' => ['min_quantity' => 4, 'type' => 'percentage', 'value' => 10],
                'is_pass' => false,
                'seating_band' => 'Stalls',
                'is_allocated' => false,
            ],
            [
                'id' => UrlUtils::encodeId($open->id),
                'type' => 'Open pass',
                'price' => $rows[1]['price'],
                'quantity' => $rows[1]['quantity'],
                'description' => null,
                'sales_start_at' => null,
                'sales_end_at' => null,
                'volume_discount' => null,
                'is_pass' => true,
                'pass_usage_type' => 'visits',
                'pass_max_uses' => null,
                'pass_valid_days' => null,
                'pass_scope' => 'all_events',
                'pass_allow_booking' => true,
                'pass_admits_per_event' => 2,
                'pass_covered_count' => null,
            ],
            [
                'id' => UrlUtils::encodeId($chosen->id),
                'type' => 'Chosen pass',
                'price' => $rows[2]['price'],
                'quantity' => $rows[2]['quantity'],
                'description' => null,
                'sales_start_at' => null,
                'sales_end_at' => null,
                'volume_discount' => null,
                'is_pass' => true,
                'pass_usage_type' => 'unlimited',
                'pass_max_uses' => 5,
                'pass_valid_days' => 30,
                'pass_scope' => 'specific_events',
                'pass_allow_booking' => false,
                'pass_admits_per_event' => 1,
                'pass_covered_count' => 3,
            ],
        ], $rows);
        $this->assertEquals(20, $rows[0]['price']);
    }
}
