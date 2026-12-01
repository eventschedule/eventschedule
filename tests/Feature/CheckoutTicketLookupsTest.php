<?php

namespace Tests\Feature;

use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Sale;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pricing a checkout leg (App\Services\Ticketing\Checkout\PriceLeg) reads the ticket types it sells
 * once, however many types and attendees the order has. It used to look each type up again for the
 * lines, the volume discount and the promo code, and once more for every attendee's answers, so an
 * order of five types for five attendees ran the same SELECT twenty times (QueryGuard's repeat rule).
 *
 * Counted here as the plain reads of an event's `tickets`, at two sizes of the same order: the count
 * must not move. Left out are LegStock's row locks (`for update`), the stock check's own, and the
 * read by id alone that SaleTicket's `creating` hook makes for each line it writes beside the
 * line's own insert, lock and sold count.
 */
class CheckoutTicketLookupsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** Plain reads of the event's tickets during one checkout of $types types, one seat each. */
    private function ticketReads(Role $role, int $types, bool $individual): int
    {
        $event = $this->createEvent($role, [
            'tickets_enabled' => true,
            'ticket_currency_code' => 'USD',
            'payment_method' => 'cash',
            'creator_role_id' => $role->id,
            'individual_tickets' => $individual,
            'individual_ticket_fields' => $individual,
        ]);
        PromoCode::create(['event_id' => $event->id, 'code' => 'TEN', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);

        $tickets = [];
        $guests = [];
        $answers = [];
        for ($i = 0; $i < $types; $i++) {
            $ticket = $this->createTicket($event, [
                'type' => 'Type '.$i, 'price' => 10 + $i, 'quantity' => 20,
                'volume_discount' => ['min_quantity' => 2, 'type' => 'percentage', 'value' => 5],
                'custom_fields' => ['size' => ['name' => 'Size', 'type' => 'string']],
            ]);
            $tickets[UrlUtils::encodeId($ticket->id)] = 1;
            $guests[] = ['name' => 'Guest '.$i, 'email' => "guest{$i}.{$types}@guests.org"];
            $answers[] = ['size' => 'M'];
        }

        $reads = 0;
        $listening = true;
        DB::listen(function ($query) use (&$reads, &$listening) {
            if ($listening && str_starts_with($query->sql, 'select * from `tickets`') && str_contains($query->sql, '`tickets`.`event_id`')
                && ! str_contains($query->sql, 'for update')) {
                $reads++;
            }
        });

        $data = [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => Carbon::parse($event->starts_at)->format('Y-m-d'),
            'name' => 'Guest 0', 'email' => "guest0.{$types}@guests.org",
            'tickets' => $tickets, 'promo_code' => 'TEN',
        ];
        if ($individual) {
            $data['guests'] = $guests;
            $data['guest_ticket_custom_values'] = $answers;
        } else {
            $data['ticket_custom_values'] = array_map(fn () => ['size' => 'M'], $tickets);
        }

        $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), $data);
        $listening = false;

        $this->assertSame($individual ? $types : 1, Sale::where('event_id', $event->id)->count(), 'the order went through');

        return $reads;
    }

    public function test_one_sale_per_attendee_reads_its_ticket_types_once(): void
    {
        $role = $this->createRole($this->createOwner());

        $small = $this->ticketReads($role, 2, true);
        $large = $this->ticketReads($role, 5, true);

        $this->assertSame($small, $large, "{$small} reads of tickets for two types and attendees, {$large} for five");
    }

    public function test_one_sale_reads_its_ticket_types_once(): void
    {
        $role = $this->createRole($this->createOwner());

        $small = $this->ticketReads($role, 2, false);
        $large = $this->ticketReads($role, 5, false);

        $this->assertSame($small, $large, "{$small} reads of tickets for two types, {$large} for five");
    }
}
