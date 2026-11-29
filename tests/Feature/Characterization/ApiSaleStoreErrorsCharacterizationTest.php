<?php

namespace Tests\Feature\Characterization;

use App\Models\Sale;
use App\Models\User;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * POST /api/sales says no in its own words, and those words are API contract: a client branches on
 * the status and reads the `error` string. Pinned before S1.2 (docs/REFACTOR_PLAN.md, Section 6.1)
 * moves the checkout's date rule into a class of its own, which the API's copy of that rule
 * (ApiSaleController::store()) may later share. Each refusal writes no sale.
 */
class ApiSaleStoreErrorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function apiKey(User $user): string
    {
        $raw = 'testapikey_'.Str::random(24);
        $user->api_key = substr(hash('sha256', $raw), 0, 8);
        $user->api_key_hash = Hash::make($raw);
        $user->save();

        return $raw;
    }

    private function sell(string $key, array $body)
    {
        return $this->withHeaders(['X-API-Key' => $key])->postJson('/api/sales', $body);
    }

    private function body($event, array $tickets, array $extra = []): array
    {
        return array_merge([
            'event_id' => UrlUtils::encodeId($event->id),
            'name' => 'API Buyer',
            'email' => 'buyer@gmail.com',
            'tickets' => $tickets,
        ], $extra);
    }

    public function test_each_refusal_keeps_its_status_and_its_words(): void
    {
        $owner = $this->createOwner();
        $key = $this->apiKey($owner);
        $role = $this->createRole($owner);
        $base = ['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'creator_role_id' => $role->id];
        $event = $this->createEvent($role, $base);
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 20]);
        $ended = $this->createTicket($event, ['type' => 'Early', 'price' => 5, 'quantity' => 20, 'sales_end_at' => now()->subDay()]);
        $this->createTicket($event, ['type' => 'Late', 'price' => 15, 'quantity' => 20, 'sales_start_at' => now()->addDay()]);
        $hash = UrlUtils::encodeId($ticket->id);
        $date = Carbon::parse($event->starts_at)->format('Y-m-d');

        $this->sell($key, ['event_id' => UrlUtils::encodeId($event->id), 'email' => 'not-an-address', 'tickets' => [$hash => 0], 'event_date' => '06/01/2026'])
            ->assertStatus(422)
            ->assertExactJson(['error' => 'Validation failed', 'errors' => [
                'name' => ['The name field is required.'],
                'email' => ['The email field must be a valid email address.'],
                'tickets.'.$hash => ['The tickets.'.$hash.' field must be at least 1.'],
                'event_date' => ['The event date field must match the format Y-m-d.'],
            ]]);

        $this->sell($key, $this->body($event, [$hash => 1], ['event_id' => UrlUtils::encodeId(999999)]))
            ->assertStatus(404)->assertExactJson(['error' => 'Event not found']);

        $stranger = $this->createEvent($this->createRole($this->createOwner()), ['tickets_enabled' => true]);
        $this->sell($key, $this->body($stranger, [$hash => 1]))
            ->assertStatus(403)->assertExactJson(['error' => 'Unauthorized']);

        $past = $this->createEvent($role, $base + ['starts_at' => now()->subDays(2)->format('Y-m-d H:i:s')]);
        $this->sell($key, $this->body($past, ['General' => 1]))
            ->assertStatus(422)->assertExactJson(['error' => 'Cannot sell tickets for events in the past']);

        $weekly = $this->createRecurringEvent($role, $base);
        $this->sell($key, $this->body($weekly, ['General' => 1]))
            ->assertStatus(422)->assertExactJson(['error' => 'The event_date parameter is required for recurring events']);

        $this->sell($key, $this->body($event, [$hash => 1], ['event_date' => Carbon::parse($date)->addDay()->format('Y-m-d')]))
            ->assertStatus(422)->assertExactJson(['error' => 'The event does not take place on this event_date']);

        $this->sell($key, $this->body($event, ['No Such Type' => 1]))
            ->assertStatus(422)->assertExactJson(['error' => 'Ticket not found']);

        $this->sell($key, $this->body($event, [UrlUtils::encodeId($ended->id) => 1]))
            ->assertStatus(422)->assertExactJson(['error' => 'Ticket sales have ended']);

        $this->sell($key, $this->body($event, ['Late' => 1]))
            ->assertStatus(422)->assertExactJson(['error' => 'Ticket sales have not started']);

        $this->sell($key, $this->body($event, [$hash => 1], ['addons' => ['nope' => 1]]))
            ->assertStatus(422)->assertExactJson(['error' => 'Add-on not found: nope']);

        $this->assertSame(0, Sale::count());

        // And the one that is let through, so the refusals above are refusals of a request that works.
        $this->sell($key, $this->body($event, [$hash => 2], ['event_date' => $date]))->assertSuccessful();
        $this->assertSame(1, Sale::count());
    }
}
