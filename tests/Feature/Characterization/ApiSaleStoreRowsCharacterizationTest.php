<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Jobs\SendWebhook;
use App\Models\AnalyticsEventsDaily;
use App\Models\AuditLog;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Admin\AuditService;
use App\Services\Ticketing\EventSelling;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What POST /api/sales writes, read back row by row. Written before S2.10 (docs/REFACTOR_PLAN.md)
 * put it on the CheckOut Action the web checkout uses, and held through it. The refusals before the
 * order are pinned word for word in ApiSaleStoreErrorsCharacterizationTest; this pins the order
 * itself: the sale's columns, its lines, the stock and seats it takes, what a free order is marked
 * and counted, the webhooks, the answer's JSON, and the refusals raised inside the order's
 * transaction, in the API's words.
 *
 * What S2.10 changed on purpose, as the owner decided: the API takes the web's pricing (a promo
 * code, a gift card and a donation, beside the volume discount and add-ons it had), the web's
 * per-order limit and its rule that a pass is bought on its own, and writes the checkout's audit
 * row. It still records and never collects, and still seats an order on the best seats left.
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
        // The checkout's audit row, since S2.10 (none before it).
        $this->assertSame([[AuditService::SALE_CHECKOUT, $this->owner->id, $sale->id]], AuditLog::all()->map(fn ($row) => [$row->action, $row->user_id, $row->model_id])->all());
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

    private function paypalEvent(array $attrs = []): array
    {
        $this->owner->forceFill(['paypal_client_id' => 'client', 'paypal_client_secret' => 'secret', 'paypal_sandbox' => true])->save();

        return $this->eventWith($attrs + ['payment_method' => 'paypal', 'donations_enabled' => true]);
    }

    private function giftCard($role, float $remaining): GiftCard
    {
        return GiftCard::create(['role_id' => $role->id, 'code' => GiftCard::generateCode(), 'secret' => Str::random(32),
            'amount' => $remaining, 'remaining_amount' => $remaining, 'currency_code' => 'USD', 'status' => 'active',
            'payment_method' => 'stripe', 'purchaser_name' => 'Gifter', 'purchaser_email' => 'gifter@gmail.com',
            'recipient_name' => 'API Buyer', 'recipient_email' => 'buyer@gmail.com']);
    }

    public function test_the_api_takes_the_web_checkouts_pricing(): void
    {
        $this->setUpOwner();
        [$role, $event] = $this->paypalEvent();
        $ticket = $this->createTicket($event, ['type' => 'General', 'price' => 20, 'quantity' => 20]);
        PromoCode::create(['event_id' => $event->id, 'code' => 'HALF', 'type' => 'percentage', 'value' => 50, 'is_active' => true]);
        $card = $this->giftCard($role, 10);

        // 2 x 20 less half is 20, plus a donation of 5, less 10 from the card.
        $this->sell($this->body($event, ['General' => 2], ['promo_code' => 'half', 'donation_amount' => '5', 'gift_card_code' => $card->code]))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'unpaid');

        $sale = Sale::sole();
        $this->assertSame([15.0, 20.0, 5.0, 10.0, 'paypal'], [(float) $sale->payment_amount, (float) $sale->discount_amount,
            (float) $sale->donation_amount, (float) $sale->gift_card_amount, $sale->payment_method]);
        $this->assertSame([PromoCode::where('code', 'HALF')->value('id'), $card->id], [$sale->promo_code_id, $sale->gift_card_id]);
        $this->assertSame(1, (int) PromoCode::where('code', 'HALF')->value('times_used'));
        $this->assertSame(0.0, (float) $card->fresh()->remaining_amount);
        $this->assertSame(2, $ticket->fresh()->soldCountFor($sale->event_date));
    }

    public function test_an_order_a_promo_code_pays_for_is_recorded_paid_and_counted_as_a_promo_sale(): void
    {
        $this->setUpOwner();
        [, $event] = $this->eventWith();
        $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 20]);
        PromoCode::create(['event_id' => $event->id, 'code' => 'COMP', 'type' => 'percentage', 'value' => 100, 'is_active' => true]);

        $this->sell($this->body($event, ['General' => 2], ['promo_code' => 'COMP']))->assertStatus(201)->assertJsonPath('data.status', 'paid');

        $this->assertSame(['paid', 0.0, 20.0], [Sale::sole()->status, (float) Sale::sole()->payment_amount, (float) Sale::sole()->discount_amount]);
        $daily = AnalyticsEventsDaily::where('event_id', $event->id)->firstOrFail();
        $this->assertSame([1, 1, 20.0], [(int) $daily->sales_count, (int) $daily->promo_sales_count, (float) $daily->promo_discount_total]);
    }

    public function test_the_web_checkouts_rules_say_no_in_the_apis_words(): void
    {
        $this->setUpOwner();
        [$role, $event] = $this->paypalEvent();
        $this->createTicket($event, ['type' => 'Capped', 'price' => 10, 'quantity' => 20, 'max_per_order' => 1]);
        $this->createTicket($event, ['type' => 'Pass', 'price' => 50, 'quantity' => 20, 'is_pass' => true]);
        $this->createTicket($event, ['type' => 'General', 'price' => 10, 'quantity' => 20]);

        $this->sell($this->body($event, ['Capped' => 2]))
            ->assertStatus(422)->assertExactJson(['error' => 'Quantity exceeds the maximum per order. Maximum: 1']);
        $this->sell($this->body($event, ['General' => 1, 'Pass' => 1]))
            ->assertStatus(422)->assertExactJson(['error' => 'A pass cannot be combined with other tickets in one sale']);
        $this->sell($this->body($event, ['General' => 1], ['gift_card_code' => 'NOPE-NOPE']))
            ->assertStatus(422)->assertExactJson(['error' => 'Gift card not found or cannot be used for this event']);

        [$maximum] = array_slice((new EventSelling($event->fresh()))->donationLimits(10), 1);
        $this->sell($this->body($event, ['General' => 1], ['donation_amount' => (string) ($maximum + 1)]))
            ->assertStatus(422)->assertExactJson(['error' => 'Donation must be between 0.01 and '.$maximum.' USD']);

        [, $cashEvent] = $this->eventWith();
        $this->createTicket($cashEvent, ['type' => 'General', 'price' => 10, 'quantity' => 20]);
        $this->sell($this->body($cashEvent, ['General' => 1], ['donation_amount' => '5']))
            ->assertStatus(422)->assertExactJson(['error' => 'This event does not accept this donation']);

        $this->sell($this->body($event, ['General' => 1], ['promo_code' => ['x'], 'donation_amount' => 'lots']))
            ->assertStatus(422)->assertJsonPath('error', 'Validation failed')
            ->assertJsonValidationErrors(['promo_code', 'donation_amount'], 'errors');

        $this->assertSame(0, Sale::count());

        // An unknown promo code is no reason to refuse, as on the web: the sale is at full price.
        $this->sell($this->body($event, ['General' => 1], ['promo_code' => 'NOPE']))->assertStatus(201);
        $this->assertSame([10.0, null], [(float) Sale::sole()->payment_amount, Sale::sole()->promo_code_id]);
    }

    public function test_an_allocated_order_is_seated_on_the_best_seats_left(): void
    {
        $this->setUpOwner();
        $role = $this->createRole($this->owner, 'venue');
        $plan = SeatingPlan::create(['role_id' => $role->id, 'name' => 'House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id,
            'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated', 'position' => 0]);
        foreach (range(1, 4) as $n) {
            SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A',
                'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n, 'x' => $n * 26, 'y' => 0]);
        }
        $request = Request::create('/', 'POST', ['name' => 'Show', 'starts_at' => now()->addMonth()->setTime(19, 30)->format('Y-m-d H:i:s'),
            'tickets_enabled' => 1, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $role->id,
            'seating_plan_id' => $plan->id, 'tickets' => [['type' => 'Stalls', 'price' => 40, 'quantity' => 999, 'seating_band' => 'Stalls']]]);
        $request->setUserResolver(fn () => $this->owner);
        $event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($role, $request))->event->fresh();
        $event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);

        $this->sell($this->body($event, ['Stalls' => 3]))->assertStatus(201);

        $sale = Sale::sole();
        $line = SaleTicket::where('sale_id', $sale->id)->sole();
        $this->assertSame(80.0 + 40.0, (float) $sale->payment_amount);
        $this->assertSame(3, SeatingSeat::whereNotNull('event_seating_map_id')->where('status', 'sold')
            ->where('sale_id', $sale->id)->where('sale_ticket_id', $line->id)->count());

        // One seat left: an allocated ticket's stock is the map's, so the stock check says so first.
        $this->sell($this->body($event, ['Stalls' => 2]))
            ->assertStatus(422)->assertExactJson(['error' => 'Tickets not available for ticket '.UrlUtils::encodeId($line->ticket_id).'. Remaining: 1']);
        $this->assertSame(1, Sale::count());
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
