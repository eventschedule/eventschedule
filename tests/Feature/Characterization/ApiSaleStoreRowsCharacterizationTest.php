<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendWebhook;
use App\Models\AnalyticsEventsDaily;
use App\Models\AuditLog;
use App\Models\PromoCode;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\User;
use App\Models\Webhook;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What POST /api/sales writes, read back row by row, before S2.10 (docs/REFACTOR_PLAN.md) puts it
 * on the CheckOut Action the web checkout uses. The refusals before the order are pinned word for
 * word in ApiSaleStoreErrorsCharacterizationTest; this pins the order itself: the sale's columns,
 * its lines, the stock it takes, what a free order is marked and counted, the webhooks, the
 * answer's JSON, and the refusals raised inside the order's transaction, in the API's words.
 *
 * Where the API does less than the web checkout today (no promo code, gift card or donation, no
 * per-order limit, a pass beside a ticket allowed, no audit row) it is pinned as it is, so the
 * report of S2.10 can list each answer that changes.
 */
class ApiSaleStoreRowsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private string $key;

    private function prop(object $object, string $name): mixed
    {
        return (new \ReflectionProperty($object, $name))->getValue($object);
    }

    private function setUpOwner(): void
    {
        $this->owner = $this->createOwner();
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $this->owner->api_key_hash = Hash::make($raw);
        $this->owner->save();
        $this->key = $raw;
    }

    private function sell(array $body)
    {
        return $this->withHeaders(['X-API-Key' => $this->key])->postJson('/api/sales', $body);
    }

    private function eventWith(array $attrs = [])
    {
        $role = $this->createRole($this->owner);

        return [$role, $this->createEvent($role, $attrs + ['tickets_enabled' => true, 'ticket_currency_code' => 'USD',
            'payment_method' => 'cash', 'creator_role_id' => $role->id])];
    }

    private function body($event, array $tickets, array $extra = []): array
    {
        return array_merge(['event_id' => UrlUtils::encodeId($event->id), 'name' => 'API Buyer',
            'email' => 'buyer@gmail.com', 'tickets' => $tickets], $extra);
    }

    public function test_a_priced_order_is_written_unpaid_with_its_lines_and_answers_201(): void
    {
        $this->setUpOwner();
        Bus::fake([SendWebhook::class]);
        Webhook::create(['user_id' => $this->owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's', 'is_active' => true]);
        [$role, $event] = $this->eventWith();
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 20,
            'volume_discount' => ['min_quantity' => 3, 'type' => 'percentage', 'value' => 10]]);
        $addon = $this->createTicket($event, ['type' => 'Parking', 'price' => 4, 'quantity' => 5, 'is_addon' => true]);
        $date = Carbon::parse($event->starts_at)->format('Y-m-d');

        $response = $this->sell($this->body($event, [UrlUtils::encodeId($ticket->id) => 3], ['addons' => [UrlUtils::encodeId($addon->id) => 2]]))
            ->assertStatus(201);

        $sale = Sale::sole();
        $this->assertSame(
            ['event_id' => $event->id, 'user_id' => $this->owner->id, 'name' => 'API Buyer', 'email' => 'buyer@gmail.com',
                'event_date' => $date, 'subdomain' => $role->subdomain, 'payment_method' => 'cash', 'status' => 'unpaid',
                'origin' => 'api', 'group_id' => null, 'order_id' => null, 'promo_code_id' => null, 'discount_amount' => null,
                'gift_card_id' => null, 'gift_card_amount' => null, 'donation_amount' => null, 'utm_source' => null,
                'promoter_link_id' => null, 'language_code' => null],
            $sale->only(['event_id', 'user_id', 'name', 'email', 'event_date', 'subdomain', 'payment_method', 'status',
                'origin', 'group_id', 'order_id', 'promo_code_id', 'discount_amount', 'gift_card_id', 'gift_card_amount',
                'donation_amount', 'utm_source', 'promoter_link_id', 'language_code'])
        );
        // 3 x 10 less 10% = 27, plus two add-ons at 4.
        $this->assertSame([35.0, 3.0], [(float) $sale->payment_amount, (float) $sale->volume_discount_amount]);
        $this->assertSame(32, strlen($sale->secret));
        $this->assertSame(
            [[$ticket->id, 3, '{"1":null,"2":null,"3":null}'], [$addon->id, 2, '{"1":null,"2":null}']],
            SaleTicket::where('sale_id', $sale->id)->orderBy('id')->get()->map(fn ($l) => [$l->ticket_id, (int) $l->quantity, $l->seats])->all()
        );
        $this->assertSame(3, $ticket->fresh()->soldCountFor($date));
        $this->assertSame(2, $addon->fresh()->soldCountFor($date));

        $data = $response->json('data');
        $this->assertSame(
            [UrlUtils::encodeId($sale->id), 'unpaid', 'cash', 35.0, 3.0, $date, $role->subdomain],
            [$data['id'], $data['status'], $data['payment_method'], (float) $data['payment_amount'], (float) $data['volume_discount_amount'], $data['event_date'], $data['subdomain']]
        );
        $this->assertSame('Sale created successfully', $response->json('meta.message'));

        $this->assertSame(['sale.created'], Bus::dispatchedAfterResponse(SendWebhook::class)->map(fn ($job) => $this->prop($job, 'eventType'))->values()->all());
        $this->assertSame(0, AuditLog::count(), 'the API writes no audit row today');
        $this->assertSame(0, (int) AnalyticsEventsDaily::sum('sales_count'));
    }

    public function test_a_free_order_is_marked_paid_counted_and_announced_twice(): void
    {
        $this->setUpOwner();
        Bus::fake([SendWebhook::class]);
        Webhook::create(['user_id' => $this->owner->id, 'url' => 'https://hooks.example.org/in', 'secret' => 's', 'is_active' => true]);
        [, $event] = $this->eventWith();
        $ticket = $this->createTicket($event, ['type' => 'Free', 'price' => 0, 'quantity' => 20]);

        $this->sell($this->body($event, ['Free' => 2]))->assertStatus(201)->assertJsonPath('data.status', 'paid');

        $sale = Sale::sole();
        $this->assertSame(['paid', 0.0], [$sale->status, (float) $sale->payment_amount]);
        $this->assertSame(1, (int) AnalyticsEventsDaily::where('event_id', $event->id)->sum('sales_count'));
        $this->assertSame(['sale.created', 'sale.paid'], Bus::dispatchedAfterResponse(SendWebhook::class)->map(fn ($job) => $this->prop($job, 'eventType'))->values()->all());
        $this->assertSame(2, $ticket->fresh()->soldCountFor($sale->event_date));
    }

    public function test_what_the_api_does_not_apply_today(): void
    {
        $this->setUpOwner();
        [, $event] = $this->eventWith();
        $capped = $this->createTicket($event, ['type' => 'Capped', 'price' => 10, 'quantity' => 20, 'max_per_order' => 1]);
        $pass = $this->createTicket($event, ['type' => 'Pass', 'price' => 50, 'quantity' => 20, 'is_pass' => true]);
        PromoCode::create(['event_id' => $event->id, 'code' => 'HALF', 'type' => 'percentage', 'value' => 50, 'is_active' => true]);

        // Over the per-order limit, a pass beside a ticket, and a promo code: all taken as sent.
        $this->sell($this->body($event, ['Capped' => 2, 'Pass' => 1], ['promo_code' => 'HALF', 'gift_card_code' => 'NOPE', 'donation_amount' => '5']))
            ->assertStatus(201);

        $sale = Sale::sole();
        $this->assertSame([70.0, null, null, null], [(float) $sale->payment_amount, $sale->promo_code_id, $sale->gift_card_id, $sale->donation_amount]);
        $this->assertSame(0, (int) PromoCode::where('code', 'HALF')->value('times_used'));
        $this->assertSame(2, $capped->fresh()->soldCountFor($sale->event_date));
        $this->assertSame(1, $pass->fresh()->soldCountFor($sale->event_date));
    }

    public function test_the_refusals_inside_the_order_keep_their_words(): void
    {
        $this->setUpOwner();
        [, $event] = $this->eventWith();
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 2]);
        $addon = $this->createTicket($event, ['type' => 'Parking', 'price' => 4, 'quantity' => 1, 'is_addon' => true]);
        $hash = UrlUtils::encodeId($ticket->id);

        $this->sell($this->body($event, [$hash => 3]))
            ->assertStatus(422)->assertExactJson(['error' => 'Tickets not available for ticket '.$hash.'. Remaining: 2']);

        $this->sell($this->body($event, [$hash => 1], ['addons' => [UrlUtils::encodeId($addon->id) => 2]]))
            ->assertStatus(422)->assertExactJson(['error' => 'Add-on not available: '.UrlUtils::encodeId($addon->id).'. Remaining: 1']);

        [, $combined] = $this->eventWith(['total_tickets_mode' => 'combined']);
        $a = $this->createTicket($combined, ['type' => 'A', 'price' => 10, 'quantity' => 3]);
        $this->createTicket($combined, ['type' => 'B', 'price' => 10, 'quantity' => 3]);
        $this->sell($this->body($combined, ['A' => 2]))->assertStatus(201);
        $this->sell($this->body($combined, ['B' => 2]))
            ->assertStatus(422)->assertExactJson(['error' => 'Tickets not available. Remaining: 1']);

        $this->assertSame(1, Sale::count());
    }

    public function test_a_recurring_order_is_for_the_date_it_names(): void
    {
        $this->setUpOwner();
        $role = $this->createRole($this->owner);
        $weekly = $this->createRecurringEvent($role, ['tickets_enabled' => true, 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'creator_role_id' => $role->id]);
        $ticket = $this->createTicket($weekly, ['type' => 'General', 'price' => 10, 'quantity' => 5]);
        $next = Carbon::parse($weekly->starts_at)->addWeek()->format('Y-m-d');

        $this->sell($this->body($weekly, ['General' => 2], ['event_date' => $next]))->assertStatus(201);

        $this->assertSame($next, Sale::sole()->event_date);
        $this->assertSame(2, $ticket->fresh()->soldCountFor($next));
    }
}
