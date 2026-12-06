<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The checks POST /api/sales makes before its order, pinned case by case before they move out of
 * ApiSaleController::store() into a rule class (docs/REFACTOR_PLAN.md, lane 14j), beside
 * ApiSaleStoreErrorsCharacterizationTest, which holds each refusal's words: when an event that
 * sells after it starts, runs for days or recurs is over and when it is not (in the schedule's
 * timezone), an event with no date, one that does not sell, an add-on asked for none of, the
 * schedule a sale is filed under, and that a free order recorded through the API mails nobody.
 *
 * Planted but invisible: the eager loads of the event; leaving deleted ticket types in, because
 * Event::tickets() already leaves them out; the date test, because the order's own
 * (SaleDate::assertIsTheEvents()) refuses the same date in the same words; and the timezone the
 * check that a recurring event's occurrence is over reads the occurrence in, which changes how the moment is written, not the moment.
 */
class ApiSaleStoreGateCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false, 'mail.default' => 'smtp']);
        Queue::fake();
        // 16:00 in New York, 20:00 UTC.
        $this->travelTo('2026-06-15 20:00:00');

        $this->owner = $this->createOwner();
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();
        $this->key = $raw;
        $this->role = $this->createRole($this->owner, 'talent', ['timezone' => 'America/New_York']);
    }

    private function event(array $attrs = [], ?Role $role = null): Event
    {
        $role ??= $this->role;
        $event = $this->createEvent($role, $attrs + ['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'creator_role_id' => $role->id]);
        $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 20]);

        return $event->fresh();
    }

    /** @return array{0: int, 1: mixed} the status and the error, or the subdomain the sale was filed under */
    private function sell(Event $event, array $extra = []): array
    {
        $response = $this->withHeaders(['X-API-Key' => $this->key])->postJson('/api/sales', $extra + [
            'event_id' => UrlUtils::encodeId($event->id), 'name' => 'API Buyer', 'email' => 'buyer@gmail.com', 'tickets' => ['General' => 1],
        ]);

        return [$response->status(), $response->json('error') ?? $response->json('data.subdomain')];
    }

    public function test_when_an_event_is_over(): void
    {
        $sub = $this->role->subdomain;
        $past = 'Cannot sell tickets for events in the past';
        $notSelling = 'Event does not have tickets enabled or is not a Pro account';

        $this->assertSame([
            'sells after start, under way' => [201, $sub],
            'sells after start, over' => [422, $past],
            'runs for days, under way' => [201, $sub],
            'runs for days, over' => [422, $past],
            'started an hour ago' => [422, $past],
            'weekly, tonight in New York' => [201, $sub],
            // Said before whether the event sells at all, as for an event that does not repeat.
            'weekly, last week' => [422, $past],
            'weekly, last week, tickets off' => [422, $past],
            'weekly, tonight, tickets off' => [422, $notSelling],
            'weekly, sells after start, under way' => [201, $sub],
            'weekly, sells after start, over' => [422, $past],
        ], [
            'sells after start, under way' => $this->sell($this->event(['starts_at' => '2026-06-15 19:00:00', 'duration' => 3, 'sell_after_start' => true])),
            'sells after start, over' => $this->sell($this->event(['starts_at' => '2026-06-15 15:00:00', 'duration' => 3, 'sell_after_start' => true])),
            'runs for days, under way' => $this->sell($this->event(['starts_at' => '2026-06-14 12:00:00', 'duration' => 72])),
            'runs for days, over' => $this->sell($this->event(['starts_at' => '2026-06-10 12:00:00', 'duration' => 48])),
            'started an hour ago' => $this->sell($this->event(['starts_at' => '2026-06-15 19:00:00', 'duration' => 3])),
            // 19:00 in New York on the 15th is 23:00 UTC: still ahead here, behind if read as UTC.
            'weekly, tonight in New York' => $this->sell($this->createRecurringEventWithTicket(['starts_at' => '2026-06-01 23:00:00', 'duration' => 2]), ['event_date' => '2026-06-15']),
            'weekly, last week' => $this->sell($this->createRecurringEventWithTicket(['starts_at' => '2026-06-01 23:00:00', 'duration' => 2]), ['event_date' => '2026-06-08']),
            'weekly, last week, tickets off' => $this->sell($this->createRecurringEventWithTicket(['starts_at' => '2026-06-01 23:00:00', 'duration' => 2, 'tickets_enabled' => false]), ['event_date' => '2026-06-08']),
            'weekly, tonight, tickets off' => $this->sell($this->createRecurringEventWithTicket(['starts_at' => '2026-06-01 23:00:00', 'duration' => 2, 'tickets_enabled' => false]), ['event_date' => '2026-06-15']),
            'weekly, sells after start, under way' => $this->sell($this->createRecurringEventWithTicket(['starts_at' => '2026-06-01 19:00:00', 'duration' => 3, 'sell_after_start' => true]), ['event_date' => '2026-06-15']),
            'weekly, sells after start, over' => $this->sell($this->createRecurringEventWithTicket(['starts_at' => '2026-06-01 15:00:00', 'duration' => 3, 'sell_after_start' => true]), ['event_date' => '2026-06-15']),
        ]);
    }

    private function createRecurringEventWithTicket(array $attrs): Event
    {
        return $this->event($attrs + ['days_of_week' => '1111111', 'recurring_frequency' => 'weekly']);
    }

    public function test_an_event_with_no_date_one_that_does_not_sell_and_an_add_on_asked_for_none_of(): void
    {
        $undated = $this->event();
        $undated->forceFill(['starts_at' => null])->saveQuietly();

        $this->assertSame([
            'no date' => [422, 'Event has no start date. Please provide event_date parameter.'],
            'not selling' => [422, 'Event does not have tickets enabled or is not a Pro account'],
            'add-on of none' => [201, $this->role->subdomain],
        ], [
            'no date' => $this->sell($undated),
            'not selling' => $this->sell($this->event(['tickets_enabled' => false])),
            'add-on of none' => $this->sell($this->event(), ['addons' => ['nope' => 0]]),
        ]);
    }

    public function test_the_schedule_a_sale_is_filed_under(): void
    {
        $venue = $this->createRole($this->owner, 'venue');
        $other = $this->createRole($this->owner, 'talent');

        // The creator's, before a venue the event is at.
        $mine = $this->event([], $other);
        $mine->roles()->attach($venue->id, ['is_accepted' => true]);
        $mine->forceFill(['creator_role_id' => $this->role->id])->saveQuietly();
        $mine->roles()->attach($this->role->id, ['is_accepted' => true]);

        // With no creator: the venue's, before the first schedule it is on.
        $legacy = $this->event([], $other);
        $legacy->roles()->attach($venue->id, ['is_accepted' => true]);
        $legacy->forceFill(['creator_role_id' => null])->saveQuietly();

        // With neither: the first schedule it is on.
        $plain = $this->event([], $other);
        $plain->forceFill(['creator_role_id' => null])->saveQuietly();

        $this->assertSame([
            'creator' => [201, $this->role->subdomain],
            'venue' => [201, $venue->subdomain],
            'first' => [201, $other->subdomain],
        ], [
            'creator' => $this->sell($mine),
            'venue' => $this->sell($legacy),
            'first' => $this->sell($plain),
        ]);
    }

    public function test_an_event_on_no_schedule_has_nowhere_to_file_the_sale(): void
    {
        $orphan = $this->event();
        $orphan->roles()->detach();
        $orphan->forceFill(['creator_role_id' => null])->saveQuietly();

        $this->assertSame([422, 'Unable to determine subdomain for event'], $this->sell($orphan));
        $this->assertSame(0, Sale::count());
    }

    public function test_a_free_order_is_recorded_and_mails_nobody(): void
    {
        $event = $this->event();
        $this->createTicket($event, ['type' => 'Free', 'price' => 0, 'quantity' => 20]);

        $this->assertSame([201, $this->role->subdomain], $this->sell($event, ['tickets' => ['Free' => 1]]));
        $this->assertSame('paid', Sale::sole()->status);
        $this->assertSame(0, Queue::pushed(SendQueuedEmail::class)->count());
    }
}
