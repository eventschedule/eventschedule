<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\EventPart;
use App\Services\Events\Occurrences;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Event::toApiData(), the API's event resource and the webhooks' payload, as a whole: every key
 * it writes for a full event, and the branches that leave keys out (REFACTOR_PLAN.md P-B nets,
 * before it moves out of the model). The API's own tests read the fields they are about.
 */
class EventApiDataCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_full_event_is_described_field_by_field(): void
    {
        $venue = $this->createVenueWithAddress($this->createOwner(), ['name' => 'Hall']);
        $group = $this->createGroup($venue, ['name' => 'Main room', 'slug' => 'main-room']);
        $talent = $this->createRole($this->createOwner(), 'talent', ['name' => 'Act One', 'email' => 'act@gmail.com']);

        $event = $this->createEvent($venue, [
            'creator_role_id' => $venue->id,
            'name' => 'Opening night',
            'short_description' => 'Short',
            'description' => 'Long',
            'starts_at' => '2026-12-05 20:00:00',
            'duration' => 2,
            'days_of_week' => '0000011',
            'recurring_frequency' => 'weekly',
            'recurring_interval' => 1,
            'recurring_end_type' => 'never',
            'tickets_enabled' => true,
            'rsvp_limit' => 30,
            'ticket_currency_code' => 'EUR',
            'payment_method' => 'cash',
            'terms_url' => 'https://example.com/terms',
            'event_url' => 'https://meet.example.com/x',
            'registration_url' => 'https://tickets.example.com/x',
            'external_id' => 'ext-1',
        ]);
        $event->roles()->updateExistingPivot($venue->id, ['group_id' => $group->id]);
        $event->roles()->attach($talent->id, ['is_accepted' => true]);
        $general = $this->createTicket($event, ['type' => 'General', 'price' => 12.5, 'quantity' => 40, 'description' => 'Floor']);
        $pass = $this->createTicket($event, ['type' => 'Season', 'price' => 90, 'is_pass' => true, 'pass_scope' => 'specific_events', 'pass_event_ids' => [1, 2]]);
        $addon = $this->createTicket($event, ['type' => 'Poster', 'price' => 5, 'is_addon' => true, 'url' => 'https://example.com/poster']);
        EventPart::create(['event_id' => $event->id, 'name' => 'Doors', 'description' => 'Open', 'start_time' => '19:00', 'end_time' => '20:00']);

        $event = Event::with(['tickets', 'addons', 'roles', 'parts'])->find($event->id);
        $data = json_decode(json_encode($event->toApiData()), true);

        $this->assertSame([
            'id', 'url', 'name', 'short_description', 'description', 'starts_at', 'duration', 'ends_at',
            'category_id', 'category_name', 'category_color', 'is_private', 'is_draft', 'is_internal',
            'is_cancelled', 'cancelled_at', 'external_id', 'custom_field_values', 'is_password_protected',
            'event_url', 'registration_url', 'venue_id', 'venue_name', 'venue_address1', 'venue_subdomain',
            'flyer_image_url', 'schedule_type', 'recurring_frequency', 'recurring_interval', 'days_of_week',
            'recurring_end_type', 'recurring_end_value', 'rsvp_enabled', 'rsvp_limit', 'tickets_enabled',
            'ticket_preset_id', 'seating_plan_id', 'tickets', 'addons', 'members', 'event_parts', 'faqs',
            'ticket_currency_code', 'payment_method', 'terms_url', 'schedules', 'created_at', 'updated_at',
        ], array_keys($data));

        $this->assertSame(UrlUtils::encodeId($event->id), $data['id']);
        $this->assertSame($event->getGuestUrl(), $data['url']);
        $this->assertSame(['Opening night', 'Short', 'Long'], [$data['name'], $data['short_description'], $data['description']]);
        $this->assertSame('2026-12-05 20:00:00', $data['starts_at']);
        $this->assertSame((new Occurrences($event))->endsAtUtc(), $data['ends_at']);
        $this->assertSame([false, false, false, false, null], [$data['is_private'], $data['is_draft'], $data['is_internal'], $data['is_cancelled'], $data['cancelled_at']]);
        $this->assertSame('ext-1', $data['external_id']);
        $this->assertFalse($data['is_password_protected']);
        $this->assertSame('https://meet.example.com/x', $data['event_url']);
        $this->assertSame('https://tickets.example.com/x', $data['registration_url']);
        $this->assertSame([UrlUtils::encodeId($venue->id), 'Hall', $venue->address1, $venue->subdomain],
            [$data['venue_id'], $data['venue_name'], $data['venue_address1'], $data['venue_subdomain']]);
        $this->assertNull($data['flyer_image_url']);
        $this->assertSame(['recurring', 'weekly', 1, '0000011', 'never'],
            [$data['schedule_type'], $data['recurring_frequency'], $data['recurring_interval'], $data['days_of_week'], $data['recurring_end_type']]);
        $this->assertSame([false, 30, true, null, null],
            [$data['rsvp_enabled'], $data['rsvp_limit'], $data['tickets_enabled'], $data['ticket_preset_id'], $data['seating_plan_id']]);
        $this->assertSame(['EUR', 'cash', 'https://example.com/terms'], [$data['ticket_currency_code'], $data['payment_method'], $data['terms_url']]);

        $rows = collect($data['tickets'])->keyBy('type');
        $this->assertSame([
            'id' => UrlUtils::encodeId($general->id), 'type' => 'General', 'price' => '12.500', 'quantity' => 40,
            'description' => 'Floor', 'sales_start_at' => null, 'sales_end_at' => null,
            'volume_discount' => $rows['General']['volume_discount'], 'is_pass' => false,
        ], $rows['General']);
        $this->assertTrue($rows['Season']['is_pass']);
        $this->assertSame('specific_events', $rows['Season']['pass_scope']);
        $this->assertSame(2, $rows['Season']['pass_covered_count']);
        foreach (['pass_usage_type', 'pass_max_uses', 'pass_valid_days', 'pass_allow_booking', 'pass_admits_per_event'] as $key) {
            $this->assertArrayHasKey($key, $rows['Season']);
        }
        $this->assertSame([[
            'id' => UrlUtils::encodeId($addon->id), 'type' => 'Poster', 'price' => '5.000', 'quantity' => 50,
            'description' => null, 'image_url' => null, 'url' => 'https://example.com/poster',
        ]], $data['addons']);

        $this->assertSame([UrlUtils::encodeId($talent->id) => [
            'name' => 'Act One', 'email' => 'act@gmail.com', 'youtube_url' => $talent->getFirstVideoUrl(),
        ]], $data['members']);
        $this->assertSame('Doors', $data['event_parts'][0]['name']);
        $this->assertSame(['id', 'name', 'description', 'start_time', 'end_time'], array_keys($data['event_parts'][0]));

        $schedules = collect($data['schedules'])->keyBy('subdomain');
        $this->assertSame([
            'id' => UrlUtils::encodeId($venue->id), 'subdomain' => $venue->subdomain, 'name' => 'Hall', 'type' => 'venue',
            'group' => ['id' => UrlUtils::encodeId($group->id), 'name' => 'Main room', 'slug' => 'main-room'],
        ], $schedules[$venue->subdomain]);
        $this->assertArrayNotHasKey('group', $schedules[$talent->subdomain]);
        $this->assertSame($event->created_at->toIso8601String(), $data['created_at']);
    }

    public function test_the_branches_that_leave_keys_out(): void
    {
        $venue = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'tickets_enabled' => true]);
        $this->createTicket($event);

        // A one-off has no recurrence keys; tickets only when their relation is loaded, and only
        // while tickets are on. (The schedules are always there: isPro() loads the roles.)
        $data = json_decode(json_encode(Event::find($event->id)->toApiData()), true);
        $this->assertSame('single', $data['schedule_type']);
        $this->assertArrayNotHasKey('recurring_frequency', $data);
        $this->assertArrayNotHasKey('tickets', $data);
        $this->assertArrayHasKey('schedules', $data);

        Event::whereKey($event->id)->update(['tickets_enabled' => false]);
        $data = json_decode(json_encode(Event::with('tickets')->find($event->id)->toApiData()), true);
        $this->assertArrayNotHasKey('tickets', $data);
    }

    public function test_an_event_on_no_paid_schedule_is_described_as_nothing(): void
    {
        $venue = $this->createFreeRole();
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id]);

        $this->assertEquals(new \stdClass, Event::find($event->id)->toApiData());
    }
}
