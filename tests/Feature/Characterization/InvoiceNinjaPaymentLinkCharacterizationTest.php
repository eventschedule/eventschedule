<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Sale;
use App\Models\Ticket;
use App\Services\Admin\AuditService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what the Invoice Ninja payment link's webhook makes of a paid link
 * (InvoiceNinjaController::eventPurchaseWebhook()), ahead of that work going down below the door:
 * the tickets made from the invoice's line items (which ones are passed by, each capped at what is
 * left on the sale's date, alone or out of a combined house), the discount the invoice carries (an
 * amount or a percentage), and the total it is checked against (amount, then total, then balance,
 * a cent either way) before the sale is settled or parked for a person. Offline: the webhook reads
 * a JSON body and a shared secret.
 */
class InvoiceNinjaPaymentLinkCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const SECRET = 'test-webhook-secret';

    private $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = $this->createOwner();
        $owner->forceFill([
            'invoiceninja_api_key' => 'test-key',
            'invoiceninja_api_url' => 'https://invoicing.example',
            'invoiceninja_webhook_secret' => self::SECRET,
        ])->save();

        $this->role = $this->createRole($owner);
        $this->event = $this->createEvent($this->role, ['tickets_enabled' => true, 'payment_method' => 'invoiceninja', 'ticket_currency_code' => 'USD']);
    }

    private function ticket(string $product, float $price, int $quantity, array $attrs = []): Ticket
    {
        return $this->createTicket($this->event, ['type' => $product, 'price' => $price, 'quantity' => $quantity, 'invoiceninja_product_id' => $product] + $attrs);
    }

    private function sold(Ticket $ticket, int $count): void
    {
        $ticket->forceFill(['sold' => json_encode([$this->sale()->event_date => $count])])->save();
    }

    private ?Sale $sale = null;

    private function sale(): Sale
    {
        return $this->sale ??= $this->createSale($this->event, $this->role, [
            'status' => 'unpaid',
            'payment_method' => 'invoiceninja',
            'payment_amount' => 0,
            'transaction_reference' => 'sub:link',
            'email' => 'link-buyer@gmail.com',
        ]);
    }

    private function paid(array $payload)
    {
        $this->sale();

        return $this->call('POST', route('invoiceninja.event_purchase_webhook', ['event' => UrlUtils::encodeId($this->event->id)]), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SECRET' => self::SECRET,
        ], json_encode(['client' => ['contacts' => [['email' => 'link-buyer@gmail.com']]]] + $payload))->assertOk();
    }

    /** @return array<string, int> quantity by ticket type */
    private function lines(): array
    {
        return $this->sale->fresh()->saleTickets()->with('ticket')->get()
            ->mapWithKeys(fn ($line) => [$line->ticket->type => (int) $line->quantity])->all();
    }

    public function test_each_line_item_becomes_a_ticket_and_the_rest_are_passed_by(): void
    {
        $this->ticket('general', 10, 50);
        $this->ticket('vip', 25, 0);
        // A ticket type with no Invoice Ninja product: never matched by a line item without one.
        $this->createTicket($this->event, ['type' => 'unlinked', 'price' => 1, 'quantity' => 0]);
        $addon = $this->createTicket($this->event, ['type' => 'parking', 'price' => 5, 'quantity' => 0, 'is_addon' => true, 'invoiceninja_product_id' => 'parking']);

        $this->paid(['line_items' => [
            ['product_id' => 'general', 'quantity' => 2],
            ['product_id' => 'vip', 'quantity' => '1'],
            ['product_id' => 'parking', 'quantity' => 1],
            ['product_id' => 'unknown', 'quantity' => 4],
            ['product_id' => 'general', 'quantity' => 0],
            ['quantity' => 3],
            ['product_id' => 'vip'],
        ], 'amount' => 50]);

        $sale = $this->sale->fresh();
        $this->assertSame(['general' => 2, 'vip' => 1, 'parking' => 1], $this->lines());
        $this->assertSame(50.0, (float) $sale->payment_amount);
        $this->assertSame('paid', $sale->status);
        $this->assertNull($sale->promo_code_id);
        $this->assertSame('{"1":null,"2":null}', $sale->saleTickets()->whereHas('ticket', fn ($q) => $q->where('type', 'general'))->value('seats'));
        $this->assertTrue($sale->saleTickets()->where('ticket_id', $addon->id)->exists());
    }

    public function test_a_ticket_is_capped_at_what_is_left_on_the_sales_date(): void
    {
        $limited = $this->ticket('limited', 10, 5);
        $this->sold($limited, 3);
        $gone = $this->ticket('gone', 10, 4);
        $this->sold($gone, 4);
        $over = $this->ticket('over', 10, 4);
        $this->sold($over, 6);
        $unlimited = $this->ticket('unlimited', 1, 0);
        $this->sold($unlimited, 900);

        $this->paid(['line_items' => [
            ['product_id' => 'limited', 'quantity' => 4],
            ['product_id' => 'gone', 'quantity' => 1],
            ['product_id' => 'over', 'quantity' => 1],
            ['product_id' => 'unlimited', 'quantity' => 7],
        ], 'amount' => 27]);

        $this->assertSame(['limited' => 2, 'unlimited' => 7], $this->lines());
        $this->assertSame('paid', $this->sale->fresh()->status);
    }

    public function test_another_dates_sales_do_not_count(): void
    {
        $limited = $this->ticket('limited', 10, 3);
        $limited->forceFill(['sold' => json_encode(['1999-01-01' => 3])])->save();

        $this->paid(['line_items' => [['product_id' => 'limited', 'quantity' => 3]], 'amount' => 30]);

        $this->assertSame(['limited' => 3], $this->lines());
    }

    public function test_a_combined_house_is_shared_by_every_ticket_type(): void
    {
        $this->event->forceFill(['total_tickets_mode' => 'combined'])->save();
        $a = $this->ticket('a', 10, 10);
        $b = $this->ticket('b', 10, 10);
        $this->sold($a, 6);
        $this->sold($b, 2);

        $this->paid(['line_items' => [['product_id' => 'a', 'quantity' => 5]], 'amount' => 20]);

        $this->assertSame(['a' => 2], $this->lines());
    }

    public function test_a_combined_house_counts_only_tickets_of_the_sales_date(): void
    {
        $this->event->forceFill(['total_tickets_mode' => 'combined'])->save();
        $a = $this->ticket('a', 10, 10);
        $b = $this->ticket('b', 10, 10);
        $date = $this->sale()->event_date;
        $a->forceFill(['sold' => json_encode([$date => 6, '1999-01-01' => 5])])->save();
        $this->sold($b, 2);
        // Add-ons are not seats in the house.
        $addon = $this->createTicket($this->event, ['type' => 'parking', 'price' => 5, 'quantity' => 50, 'is_addon' => true, 'invoiceninja_product_id' => 'parking']);
        $this->sold($addon, 5);

        $this->paid(['line_items' => [['product_id' => 'a', 'quantity' => 5]], 'amount' => 20]);

        $this->assertSame(['a' => 2], $this->lines());
    }

    public function test_a_combined_house_with_unequal_quantities_counts_each_type_alone(): void
    {
        $this->event->forceFill(['total_tickets_mode' => 'combined'])->save();
        $a = $this->ticket('a', 10, 10);
        $b = $this->ticket('b', 10, 20);
        $this->sold($a, 6);
        $this->sold($b, 2);

        $this->paid(['line_items' => [['product_id' => 'a', 'quantity' => 5]], 'amount' => 40]);

        $this->assertSame(['a' => 4], $this->lines());
    }

    public function test_an_addon_is_capped_alone_in_a_combined_house(): void
    {
        $this->event->forceFill(['total_tickets_mode' => 'combined'])->save();
        $a = $this->ticket('a', 10, 10);
        $b = $this->ticket('b', 10, 10);
        $this->sold($a, 9);
        $this->sold($b, 1);
        $addon = $this->createTicket($this->event, ['type' => 'parking', 'price' => 5, 'quantity' => 3, 'is_addon' => true, 'invoiceninja_product_id' => 'parking']);
        $this->sold($addon, 1);

        $this->paid(['line_items' => [['product_id' => 'parking', 'quantity' => 3]], 'amount' => 10]);

        $this->assertSame(['parking' => 2], $this->lines());
    }

    public function test_an_amount_discount_is_taken_off(): void
    {
        $this->ticket('general', 100, 50);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 3]], 'discount' => 50, 'amount' => 250]);

        $sale = $this->sale->fresh();
        $this->assertSame(50.0, (float) $sale->discount_amount);
        $this->assertSame(250.0, (float) $sale->payment_amount);
        $this->assertNull($sale->promo_code_id);
        $this->assertSame('paid', $sale->status);
    }

    public function test_a_discount_is_an_amount_unless_the_invoice_says_otherwise(): void
    {
        $this->ticket('general', 100, 50);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 3]], 'discount' => '12.5', 'is_amount_discount' => true, 'amount' => 287.5]);

        $this->assertSame(12.5, (float) $this->sale->fresh()->discount_amount);
        $this->assertSame('paid', $this->sale->fresh()->status);
    }

    public function test_a_percentage_discount_is_worked_out_in_the_events_currency(): void
    {
        $this->ticket('general', 33.33, 50);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 1]], 'discount' => 10, 'is_amount_discount' => false, 'amount' => 30.00]);

        $sale = $this->sale->fresh();
        $this->assertSame(3.33, (float) $sale->discount_amount);
        $this->assertSame(30.0, (float) $sale->payment_amount);
        $this->assertSame('paid', $sale->status);
    }

    public function test_a_percentage_in_a_currency_without_cents_is_whole(): void
    {
        $this->event->forceFill(['ticket_currency_code' => 'JPY'])->save();
        $this->ticket('general', 1005, 50);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 1]], 'discount' => 10, 'is_amount_discount' => false, 'amount' => 904]);

        $sale = $this->sale->fresh();
        $this->assertSame(101.0, (float) $sale->discount_amount);
        $this->assertSame(904.0, (float) $sale->payment_amount);
    }

    public function test_a_discount_larger_than_the_sale_leaves_nothing_to_pay(): void
    {
        $this->ticket('general', 10, 50);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 1]], 'discount' => 25, 'amount' => 0]);

        $sale = $this->sale->fresh();
        $this->assertSame(25.0, (float) $sale->discount_amount);
        $this->assertSame(0.0, (float) $sale->payment_amount);
    }

    public function test_no_discount_and_a_zero_discount_record_none(): void
    {
        $this->ticket('general', 10, 50);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 1]], 'discount' => 0, 'is_amount_discount' => false, 'amount' => 10]);

        $this->assertSame(0.0, (float) $this->sale->fresh()->discount_amount);
        $this->assertSame('paid', $this->sale->fresh()->status);
    }

    public function test_a_sale_that_has_its_tickets_is_priced_as_it_stands(): void
    {
        $ticket = $this->ticket('general', 10, 50);
        $this->sale = $this->createSale($this->event, $this->role, [
            'status' => 'unpaid',
            'payment_method' => 'invoiceninja',
            'payment_amount' => 40,
            'transaction_reference' => 'sub:link',
            'email' => 'link-buyer@gmail.com',
        ], $ticket, 4);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 1]], 'discount' => 5, 'amount' => 40]);

        $sale = $this->sale->fresh();
        $this->assertSame(['general' => 4], $this->lines());
        $this->assertSame(40.0, (float) $sale->payment_amount);
        $this->assertSame(0.0, (float) $sale->discount_amount);
        $this->assertSame('paid', $sale->status);
    }

    /** @return array<string, array{0: array, 1: string}> */
    public static function totals(): array
    {
        return [
            'amount first' => [['amount' => 20, 'total' => 1, 'balance' => 1], 'paid'],
            'total when no amount' => [['total' => 20, 'balance' => 1], 'paid'],
            'balance last' => [['balance' => 20], 'paid'],
            'a total that is not a number is passed by' => [['amount' => 'twenty', 'total' => 20], 'paid'],
            'no total at all' => [[], 'paid'],
            'half a cent over' => [['amount' => 20.005], 'paid'],
            'half a cent under' => [['amount' => 19.995], 'paid'],
            'a cent over' => [['amount' => 20.01], 'amount_mismatch'],
            'a cent under' => [['amount' => 19.99], 'amount_mismatch'],
            'two cents over' => [['amount' => 20.02], 'amount_mismatch'],
            'a balance that does not match' => [['balance' => 5], 'amount_mismatch'],
            'the wrong one first' => [['amount' => 5, 'total' => 20], 'amount_mismatch'],
        ];
    }

    #[DataProvider('totals')]
    public function test_the_total_the_invoice_says_is_checked(array $totals, string $status): void
    {
        $this->ticket('general', 10, 50);

        $this->paid(['line_items' => [['product_id' => 'general', 'quantity' => 2]]] + $totals);

        $sale = $this->sale->fresh();
        $this->assertSame($status, $sale->status);
        $this->assertSame(20.0, (float) $sale->payment_amount, 'the total derived is kept either way');
        $this->assertSame(['general' => 2], $this->lines(), 'and the tickets with it');

        if ($status === 'amount_mismatch') {
            $audit = AuditLog::where('action', AuditService::SALE_PAID)->where('model_id', $sale->id)->sole();
            $this->assertSame('Sale', $audit->model_type);
            $this->assertSame(['status' => 'unpaid'], $audit->old_values);
            $this->assertSame(['status' => 'amount_mismatch'], $audit->new_values);
            $this->assertSame('invoiceninja_event_purchase_amount_mismatch:event_id:'.$this->event->id, $audit->metadata);
        }
    }
}
