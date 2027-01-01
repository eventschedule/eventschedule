<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\GiftCard;
use App\Models\PromoCode;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleTicket;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\User;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The Sales tab's CSV export (GET /sales/export, SaleAdminController::exportSales()), every cell,
 * pinned before its reads become a page view-model in App\View\Sales (docs/REFACTOR_PLAN.md, lane
 * 14j): which sales it carries (guests of a party too, the past only when asked, the search), in
 * what order, the custom field columns it collects from events and tickets, the seats, the first
 * check-in, the pass columns, the money columns and the cells it neutralizes against formulas.
 *
 * Planted but invisible: lower-casing the search, because MySQL's LIKE ignores case on these
 * columns (as SalesTabsCharacterizationTest says of the same query); and the fallback index of an
 * event's custom field in the pass that collects the column names, where it only decides whether
 * a tenth field with no index of its own still fits.
 */
class SalesExportCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const HEADER = ['Name', 'Email', 'Phone', 'Event', 'Event Date', 'Tickets', 'Add-ons', 'Quantity', 'Amount', 'Currency', 'Promo Code', 'Discount', 'Gift Card', 'Gift Card Amount', 'Donation', 'Promoter', 'Transaction Reference', 'Payment Method', 'Status', 'Date', 'Group ID', 'Order ID', 'Check-in Status', 'Check-in Time', 'Pass Type', 'Pass Visits Used', 'Pass Expires', 'Seats'];

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);
        $this->travelTo('2026-06-15 12:00:00');
    }

    private function line(Sale $sale, $ticket, int $qty, array $attrs = []): SaleTicket
    {
        return SaleTicket::create($attrs + ['sale_id' => $sale->id, 'ticket_id' => $ticket->id, 'quantity' => $qty, 'seats' => json_encode(array_fill(1, $qty, null))]);
    }

    private function export(array $query = []): array
    {
        $response = $this->actingAs($this->owner)->get(route('sales.export', $query))->assertOk();
        $this->assertSame('text/csv; charset=utf-8', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=sales-2026-06-15.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, substr($csv, 3));
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array{0: Sale, 1: Sale, 2: Sale, 3: Sale, 4: list<SeatingSeat>} */
    private function seedFixture(): array
    {
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['timezone' => 'America/New_York']);

        $plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => '=Stalls', 'band' => 'Stalls', 'kind' => 'seated']);

        $gala = $this->createEvent($this->role, ['name' => 'Gala', 'starts_at' => '2026-07-01 23:00:00', 'tickets_enabled' => true,
            'creator_role_id' => $this->role->id, 'ticket_currency_code' => 'EUR', 'seating_plan_id' => $plan->id,
            'custom_fields' => [['name' => 'Diet'], ['name' => 'Company', 'index' => 3], ['name' => 'Ignored', 'index' => 11]]]);
        $adult = $this->createTicket($gala, ['type' => 'Adult', 'price' => 20,
            'custom_fields' => [['name' => 'Size'], ['name' => 'Diet', 'index' => 2]]]);
        $parking = $this->createTicket($gala, ['type' => 'Parking', 'price' => 5, 'is_addon' => true]);
        $programme = $this->createTicket($gala, ['type' => 'Programme', 'price' => 3, 'is_addon' => true]);

        $club = $this->createEvent($this->role, ['name' => 'Club', 'starts_at' => '2026-07-10 23:00:00', 'tickets_enabled' => true,
            'creator_role_id' => $this->role->id, 'ticket_currency_code' => 'USD']);
        $pass = $this->createTicket($club, ['type' => 'Ten visits', 'price' => 90, 'is_pass' => true, 'pass_usage_type' => 'total', 'pass_max_uses' => 10]);
        $plain = $this->createTicket($club, ['type' => '', 'price' => 10]);

        $past = $this->createEvent($this->role, ['name' => 'Spring', 'starts_at' => '2026-05-01 23:00:00', 'tickets_enabled' => true, 'creator_role_id' => $this->role->id]);
        $pastTicket = $this->createTicket($past, ['type' => 'Early']);

        $stranger = $this->createOwner();
        $theirs = $this->createEvent($this->createRole($stranger), ['name' => 'Theirs', 'tickets_enabled' => true]);

        $promo = PromoCode::create(['event_id' => $gala->id, 'code' => 'SAVE10', 'type' => 'percentage', 'value' => 10, 'is_active' => true]);
        $card = new GiftCard;
        $card->forceFill(['role_id' => $this->role->id, 'code' => 'ABCD1234EFGH', 'secret' => Str::random(32), 'amount' => 50,
            'remaining_amount' => 40, 'currency_code' => 'EUR', 'status' => 'active', 'payment_method' => 'cash',
            'purchaser_name' => 'P', 'purchaser_email' => 'p@gmail.com', 'recipient_name' => 'R', 'recipient_email' => 'r@gmail.com', 'activated_at' => now()])->save();
        $link = PromoterLink::create(['role_id' => $this->role->id, 'name' => '+Radio', 'code' => 'radio']);

        $lead = $this->createSale($gala, $this->role, ['name' => '=Lead Buyer', 'email' => 'lead@gmail.com', 'phone' => '+1 555 0100',
            'status' => 'paid', 'payment_method' => 'stripe', 'payment_amount' => 45.5, 'transaction_reference' => 'ch_1',
            'promo_code_id' => $promo->id, 'discount_amount' => 4.5, 'gift_card_id' => $card->id, 'gift_card_amount' => 10,
            'donation_amount' => 5, 'promoter_link_id' => $link->id, 'custom_value1' => 'Vegan', 'custom_value2' => 'stale', 'custom_value3' => '=Acme',
            'created_at' => '2026-06-14 03:30:00']);
        $lead->forceFill(['group_id' => $lead->id, 'order_id' => $lead->id])->saveQuietly();
        $this->line($lead, $adult, 2, ['seats' => json_encode([1 => 1781000000, 2 => 1780000000]), 'custom_value1' => 'L', 'custom_value2' => 'No nuts']);
        $this->line($lead, $parking, 1);
        $this->line($lead, $programme, 2);
        $seats = [];
        foreach ([[2, 'B', '7'], [1, 'A', '3'], [2, 'B', '6']] as [$rowPos, $row, $label]) {
            $seats[] = SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => $row,
                'row_position' => $rowPos, 'seat_label' => $label, 'position' => (int) $label, 'sale_id' => $lead->id]);
        }

        $guest = $this->createSale($gala, $this->role, ['name' => 'Guest', 'email' => 'guest@gmail.com', 'status' => 'paid',
            'payment_method' => 'stripe', 'payment_amount' => 0, 'group_id' => $lead->id, 'created_at' => '2026-06-14 03:30:00']);
        $this->line($guest, $adult, 1, ['custom_value2' => 'Gluten free']);

        $holder = $this->createSale($club, $this->role, ['name' => 'Pass Holder', 'email' => 'pass@gmail.com', 'status' => 'unpaid',
            'payment_method' => 'cash', 'payment_amount' => 90, 'created_at' => '2026-06-15 01:00:00']);
        $this->line($holder, $pass, 1, ['pass_usages' => [['event_id' => $club->id, 'date' => '2026-07-10'], ['event_id' => $club->id, 'date' => '2026-07-17']],
            'pass_expires_at' => '2026-12-31 00:00:00']);
        $this->line($holder, $plain, 3);

        $old = $this->createSale($past, $this->role, ['name' => 'Old Buyer', 'email' => 'old@gmail.com', 'status' => 'refunded',
            'payment_method' => 'cash', 'payment_amount' => 0, 'created_at' => '2026-04-01 12:00:00']);
        $this->line($old, $pastTicket, 1);

        $deleted = $this->createSale($gala, $this->role, ['name' => 'Deleted', 'email' => 'deleted@gmail.com', 'is_deleted' => true]);
        $this->line($deleted, $adult, 1);
        $this->line($this->createSale($theirs, $this->role, ['name' => 'Not Mine', 'email' => 'other@gmail.com']), $this->createTicket($theirs), 1);

        return [$lead, $guest, $holder, $old, $seats];
    }

    public function test_every_column_of_every_row(): void
    {
        [$lead, $guest, $holder, , $seats] = $this->seedFixture();
        $seatCell = collect([$seats[1], $seats[2], $seats[0]])->map(fn ($s) => $s->fresh()->fullLabel())->implode(', ');
        $id = fn ($sale) => UrlUtils::encodeId($sale->id);

        $rows = $this->export();

        $this->assertSame(array_merge(self::HEADER, ['Diet', 'Company', 'Size']), $rows[0]);
        $this->assertSame([
            ['Pass Holder', 'pass@gmail.com', '', 'Club', $holder->event_date, 'Ten visits x1,  x3', '', '4', '90.00', 'USD', '', '', '', '', '', '', '', 'cash', 'unpaid',
                '2026-06-14 21:00', '', '', 'No', '', 'total', '2', '2026-12-31', '', '', '', ''],
            ["'=Lead Buyer", 'lead@gmail.com', "'+1 555 0100", 'Gala', $lead->event_date, 'Adult x2', 'Parking x1, Programme x2', '2', '45.50', 'EUR', 'SAVE10', '4.50',
                'ABCD-1234-EFGH', '10.00', '5.00', "'+Radio", 'ch_1', 'stripe', 'paid', '2026-06-13 23:30', $id($lead), $id($lead), 'Yes',
                Carbon::createFromTimestamp(1780000000)->timezone('America/New_York')->format('Y-m-d H:i'), '', '', '', "'".$seatCell, 'Vegan; No nuts', "'=Acme", 'L'],
            ['Guest', 'guest@gmail.com', '', 'Gala', $guest->event_date, 'Adult x1', '', '1', '0.00', 'EUR', '', '', '', '', '', '', '', 'stripe', 'paid',
                '2026-06-13 23:30', $id($lead), '', 'No', '', '', '', '', '', 'Gluten free', '', ''],
        ], array_slice($rows, 1));
    }

    public function test_the_past_and_the_search(): void
    {
        [, , , $old] = $this->seedFixture();

        $past = $this->export(['include_past' => 1]);
        $this->assertSame(['Pass Holder', "'=Lead Buyer", 'Guest', 'Old Buyer'], array_column(array_slice($past, 1), 0));
        $this->assertSame(['Old Buyer', 'old@gmail.com', '', 'Spring', $old->event_date, 'Early x1', '', '1', '0.00'], array_slice($past[4], 0, 9));

        $this->assertSame([['Guest']], array_map(fn ($r) => [$r[0]], array_slice($this->export(['filter' => 'guest@']), 1)));
        $this->assertSame(['Pass Holder'], array_column(array_slice($this->export(['filter' => 'Club']), 1), 0), 'the event name is searched');
        $this->assertSame(self::HEADER, $this->export(['filter' => 'nobody-at-all'])[0], 'no sales, no custom field columns');
    }
}
