<?php

namespace App\View\Sales;

use App\Models\Sale;
use App\Models\SeatingSeat;
use App\Models\User;
use App\Utils\CsvUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The Sales tab's CSV export as lines (A6: reads): the sales the tab would list (guests of a party
 * too), newest first, a column for each custom field their events and tickets ask, the seats, the
 * first check-in, the pass columns, and every free-text cell neutralized against formulas. A page
 * view-model of SaleAdminController::exportSales(), which keeps the Pro gate and writes the file;
 * moved from it in named steps (docs/REFACTOR_PLAN.md, lane 14j), held by
 * SalesExportCharacterizationTest.
 */
final class SalesExport
{
    private const HEADER = ['Name', 'Email', 'Phone', 'Event', 'Event Date', 'Tickets', 'Add-ons', 'Quantity', 'Amount', 'Currency', 'Promo Code', 'Discount', 'Gift Card', 'Gift Card Amount', 'Donation', 'Promoter', 'Transaction Reference', 'Payment Method', 'Status', 'Date', 'Group ID', 'Order ID', 'Check-in Status', 'Check-in Time', 'Pass Type', 'Pass Visits Used', 'Pass Expires', 'Seats'];

    /**
     * @param  array<int, string>  $customFieldNames
     * @param  array<int, string>  $seatLabels  sale id => its seats
     */
    private function __construct(
        private readonly Collection $sales,
        private readonly array $customFieldNames,
        private readonly array $seatLabels,
    ) {}

    public static function for(User $user, string $filter, bool $includePast): self
    {
        $sales = (new SalesQuery)->build($user, $filter, primaryOnly: false, includePast: $includePast)->with('promoterLink', 'giftCard')->orderBy('created_at', 'DESC')->orderBy('sales.id')->get();

        return new self($sales, self::customFieldNames($sales), self::seatLabels($sales));
    }

    /** The header, then a line per sale. */
    public function lines(): \Generator
    {
        yield array_merge(self::HEADER, $this->customFieldNames);

        foreach ($this->sales as $sale) {
            yield $this->line($sale);
        }
    }

    /**
     * Every custom field name the sales' events and tickets ask, once, in the order first met.
     *
     * @return array<int, string>
     */
    private static function customFieldNames(Collection $sales): array
    {
        $customFieldNames = [];
        foreach ($sales as $sale) {
            if ($sale->event->custom_fields && count($sale->event->custom_fields) > 0) {
                $fallbackIdx = 1;
                foreach ($sale->event->custom_fields as $fieldConfig) {
                    $idx = $fieldConfig['index'] ?? $fallbackIdx;
                    $fallbackIdx++;
                    if ($idx >= 1 && $idx <= 10 && ! in_array($fieldConfig['name'], $customFieldNames)) {
                        $customFieldNames[] = $fieldConfig['name'];
                    }
                }
            }
            foreach ($sale->saleTickets as $saleTicket) {
                if ($saleTicket->ticket && $saleTicket->ticket->custom_fields && count($saleTicket->ticket->custom_fields) > 0) {
                    $fallbackIdx = 1;
                    foreach ($saleTicket->ticket->custom_fields as $fieldConfig) {
                        $idx = $fieldConfig['index'] ?? $fallbackIdx;
                        $fallbackIdx++;
                        if ($idx >= 1 && $idx <= 10 && ! in_array($fieldConfig['name'], $customFieldNames)) {
                            $customFieldNames[] = $fieldConfig['name'];
                        }
                    }
                }
            }
        }

        return $customFieldNames;
    }

    /**
     * Allocated seats, batched once for the whole export rather than per line - this runs over
     * every sale the user owns. Pass seats carry no sale_ticket_id (the pass line is reused across
     * occurrences), so they are keyed by sale instead.
     *
     * @return array<int, string>
     */
    private static function seatLabels(Collection $sales): array
    {
        $seatLabels = [];
        $seatedSaleIds = $sales->filter(fn ($s) => $s->event && $s->event->seating_plan_id)->pluck('id');

        // Chunked, because this export is not capped: a venue with a year of seated shows produces
        // an IN list long enough to run into max_allowed_packet, and one unbounded hydrate of every
        // seat row on top of the sales already held in memory.
        foreach ($seatedSaleIds->chunk(1000) as $chunk) {
            SeatingSeat::with(['section', 'seatingTable'])
                ->whereIn('sale_id', $chunk)
                ->orderBy('row_position')->orderBy('position')
                ->get()
                ->groupBy('sale_id')
                ->each(function ($group, $saleId) use (&$seatLabels) {
                    $seatLabels[$saleId] = $group->map(fn ($seat) => $seat->fullLabel())->filter()->implode(', ');
                });
        }

        return $seatLabels;
    }

    /** @return array<int, mixed> */
    private function line(Sale $sale): array
    {
        $tickets = $sale->saleTickets->filter(fn ($st) => $st->ticket && ! $st->ticket->is_addon)->map(function ($st) {
            return ($st->ticket->type ?: '').' x'.$st->quantity;
        })->implode(', ');

        $addons = $sale->saleTickets->filter(fn ($st) => $st->ticket && $st->ticket->is_addon)->map(function ($st) {
            return ($st->ticket->type ?: '').' x'.$st->quantity;
        })->implode(', ');

        // Free-text cells (attendee-supplied or owner-supplied) are run
        // through CsvUtils::sanitizeCell to neutralize CSV/formula injection
        // when the export is opened in a spreadsheet app. App-formatted
        // numeric/date/encoded columns are left as-is.
        $row = [
            CsvUtils::sanitizeCell($sale->name),
            CsvUtils::sanitizeCell($sale->email),
            CsvUtils::sanitizeCell($sale->phone),
            CsvUtils::sanitizeCell($sale->event->name),
            $sale->event_date,
            CsvUtils::sanitizeCell($tickets),
            CsvUtils::sanitizeCell($addons),
            $sale->quantity(),
            number_format($sale->payment_amount, 2, '.', ''),
            $sale->event->ticket_currency_code,
            CsvUtils::sanitizeCell($sale->promoCode ? $sale->promoCode->code : ''),
            $sale->discount_amount ? number_format($sale->discount_amount, 2, '.', '') : '',
            CsvUtils::sanitizeCell($sale->giftCard ? $sale->giftCard->formattedCode() : ''),
            $sale->gift_card_amount ? number_format($sale->gift_card_amount, 2, '.', '') : '',
            $sale->donation_amount ? number_format($sale->donation_amount, 2, '.', '') : '',
            CsvUtils::sanitizeCell($sale->promoterLink?->name ?? ''),
            CsvUtils::sanitizeCell($sale->transaction_reference),
            CsvUtils::sanitizeCell($sale->payment_method),
            $sale->status,
            $sale->created_at->timezone($sale->event->creatorRole?->timezone ?? config('app.timezone'))->format('Y-m-d H:i'),
            $sale->group_id ? UrlUtils::encodeId($sale->group_id) : '',
            $sale->order_id ? UrlUtils::encodeId($sale->order_id) : '',
        ];

        $row = array_merge($row, $this->checkIn($sale), $this->pass($sale));

        // Allocated seats. Owner-authored labels, so sanitized like any other free text.
        $row[] = CsvUtils::sanitizeCell($this->seatLabels[$sale->id] ?? '');

        return array_merge($row, array_map([CsvUtils::class, 'sanitizeCell'], $this->customValues($sale)));
    }

    /**
     * Check-in: the first non-null timestamp across all SaleTicket seats, and when.
     *
     * @return array{0: string, 1: string}
     */
    private function checkIn(Sale $sale): array
    {
        $checkinTimestamp = null;
        foreach ($sale->saleTickets as $saleTicket) {
            $seats = $saleTicket->seats ? json_decode($saleTicket->seats, true) : [];
            if (is_array($seats)) {
                foreach ($seats as $timestamp) {
                    if ($timestamp !== null && ($checkinTimestamp === null || $timestamp < $checkinTimestamp)) {
                        $checkinTimestamp = $timestamp;
                    }
                }
            }
        }

        return [
            $checkinTimestamp !== null ? 'Yes' : 'No',
            $checkinTimestamp !== null
                ? Carbon::createFromTimestamp($checkinTimestamp)->timezone($sale->event->creatorRole?->timezone ?? config('app.timezone'))->format('Y-m-d H:i')
                : '',
        ];
    }

    /**
     * Pass / subscription columns.
     *
     * @return array{0: mixed, 1: mixed, 2: string}
     */
    private function pass(Sale $sale): array
    {
        $passSt = $sale->saleTickets->first(fn ($st) => $st->ticket && $st->ticket->is_pass);

        return [
            $passSt ? $passSt->ticket->pass_usage_type : '',
            $passSt ? $passSt->passUsageCount() : '',
            ($passSt && $passSt->pass_expires_at) ? $passSt->pass_expires_at->format('Y-m-d') : '',
        ];
    }

    /**
     * The sale's answers, a cell per custom field column: the event's own, then each ticket's,
     * joined with "; " where a ticket answers a column the event already filled.
     *
     * @return array<int, mixed>
     */
    private function customValues(Sale $sale): array
    {
        $customFieldNames = $this->customFieldNames;
        $customValues = array_fill(0, count($customFieldNames), '');

        // Event-level custom fields
        if ($sale->event->custom_fields && count($sale->event->custom_fields) > 0) {
            $fallbackIdx = 1;
            foreach ($sale->event->custom_fields as $fieldConfig) {
                $idx = $fieldConfig['index'] ?? $fallbackIdx;
                $fallbackIdx++;
                if ($idx >= 1 && $idx <= 10) {
                    $value = $sale->{"custom_value{$idx}"};
                    if ($value) {
                        $colIndex = array_search($fieldConfig['name'], $customFieldNames);
                        if ($colIndex !== false) {
                            $customValues[$colIndex] = $value;
                        }
                    }
                }
            }
        }

        // Ticket-level custom fields
        foreach ($sale->saleTickets as $saleTicket) {
            if (! $saleTicket->ticket || ! $saleTicket->ticket->custom_fields) {
                continue;
            }
            $fallbackIdx = 1;
            foreach ($saleTicket->ticket->custom_fields as $fieldConfig) {
                $idx = $fieldConfig['index'] ?? $fallbackIdx;
                $fallbackIdx++;
                if ($idx >= 1 && $idx <= 10) {
                    $value = $saleTicket->{"custom_value{$idx}"};
                    if ($value) {
                        $colIndex = array_search($fieldConfig['name'], $customFieldNames);
                        if ($colIndex !== false) {
                            if ($customValues[$colIndex] !== '') {
                                $customValues[$colIndex] .= '; '.$value;
                            } else {
                                $customValues[$colIndex] = $value;
                            }
                        }
                    }
                }
            }
        }

        return $customValues;
    }
}
