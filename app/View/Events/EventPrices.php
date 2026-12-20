<?php

namespace App\View\Events;

use App\Models\Event;
use App\Queries\Events\EventStock;
use App\Services\Graphics\EventTextGenerator;
use App\Services\Ticketing\ElsewhereSaleState;
use App\Services\Ticketing\EventSelling;
use App\Utils\MoneyUtils;
use Carbon\Carbon;

/**
 * What an event's prices say: the price line of its page (ticketPriceSummary(), worded by
 * priceWording() and priceText(), the one rule the page, a card and a newsletter share), a calendar
 * card's ticket fields (cardTicketFields(): price, sold out and few left by day, worked out without
 * the page's queries), and its outside coupon ({coupon_discount}, {discounted_price},
 * {original_price}). Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B). The model keeps
 * one-line delegates for the three accessors (`$event->formatted_coupon_discount` and the two
 * prices); every other caller builds this class with the event (`new EventPrices($event)`).
 */
final class EventPrices
{
    public function __construct(private Event $event) {}

    /**
     * What a ticket costs, for one line on the event page: said before anybody presses Buy.
     *
     * The page used to say nothing about price until the form was opened. The line is drawn from
     * the rows a visitor could be shown: the ones on sale, or, when none is, every row only if the
     * owner chose "show unavailable tickets" (an owner who hides tickets before sales open has not
     * published their prices either). Add-ons are never a way in, and a pass counts only when
     * passes are all the event sells: it is priced for several visits, not for this one.
     *
     *  - free: every such row costs nothing.
     *  - min / max / from: the lowest and highest price, and whether they differ.
     *  - says: how the line is worded (priceWording()): 'free', 'free_range', 'from' or
     *          'price'; priceText() turns it into words.
     *  - low:  tickets can be bought and few are left: a tenth of the house or fewer, and never
     *          more than ten. Only where the house has a size (not unlimited, not a seat map).
     *          Never a number: the page says "Few left", not how many.
     *
     * @return array{free: bool, min: float, max: float, from: bool, says: string, currency: ?string, low: bool}|null
     */
    public function ticketPriceSummary($date = null): ?array
    {
        if (! $this->event->tickets_enabled) {
            return null;
        }

        $rows = $this->event->tickets->reject(fn ($ticket) => $ticket->is_addon)
            ->filter(fn ($ticket) => $ticket->setRelation('event', $this->event)->isSellable());
        $onSale = $rows->filter(fn ($ticket) => ! $ticket->isSalesEnded() && ! $ticket->isSalesNotStarted());
        // "From $10" has to be a price somebody can still pay: an early-bird type that sold out
        // with no end date is still "on sale" by its dates. ticketSale() asks the same of stock.
        // When every type is gone the page says Sold out, and the prices stay as they were.
        $inStock = $onSale->filter(function ($ticket) use ($date) {
            $available = $ticket->availableQuantity($date);

            return $available === null || $available > 0;
        });
        $onSale = $inStock->isNotEmpty() ? $inStock : $onSale;
        $shown = $onSale->isNotEmpty() ? $onSale : ($this->event->show_unavailable_tickets ? $rows : collect());

        if ($shown->isEmpty()) {
            return null;
        }

        // A pass is priced for several visits (and may carry a perk of its own), so it is not the
        // price of this night: it speaks for the event only when passes are all that is shown. A
        // free voucher pass beside paid admission made the line say Free entry.
        $entries = $shown->reject(fn ($ticket) => $ticket->is_pass);
        $shown = $entries->isNotEmpty() ? $entries : $shown;

        $prices = $shown->map(fn ($ticket) => (float) $ticket->price);
        $capacity = (new EventStock($this->event))->seatCapacity();
        $left = $capacity !== null ? (new EventStock($this->event))->seatsRemainingForSale($date) : null;

        return [
            'free' => $prices->max() <= 0,
            'min' => $prices->min(),
            'max' => $prices->max(),
            'from' => $prices->min() < $prices->max(),
            'says' => self::priceWording($prices->min(), $prices->max()),
            'currency' => $this->event->ticket_currency_code,
            // "Few left" is about what has gone: a room of two with nothing sold is not running out.
            'low' => $left !== null && $left > 0 && $left < $capacity && (new EventSelling($this->event))->ticketSaleState($date) === 'open'
                && $left <= min(10, max(2, (int) floor($capacity * 0.1))),
        ];
    }

    /**
     * How a set of ticket prices is worded in one line: 'free' where every way in costs nothing,
     * 'free_range' where a free type sits beside paid ones, 'from' where paid prices differ,
     * 'price' where there is one.
     *
     * One rule for the three places that say it: a card or a row of the list and the month
     * (cardTicketFields()), the event page's price line (event/show-guest) and a newsletter's
     * event row (NewsletterService::eventRow()). A free type beside paid ones came out as
     * "From $0" in all three, and then as "Free entry", which hid what the paid types cost
     * (an organizer selling admission at lei 250 and lei 280 beside a free voucher was shown
     * as free). It is "Free - lei 280" now: true in both cases, and never a zero.
     */
    public static function priceWording(float $min, float $max): string
    {
        if ($max <= 0) {
            return 'free';
        }
        if ($min <= 0) {
            return 'free_range';
        }

        return $min < $max ? 'from' : 'price';
    }

    /**
     * The words of a price line for every wording but 'free', which each place says in its own
     * words (the owner's "Free entry" label, or "Free"). $range: a place with room (the event
     * page, a newsletter) says paid prices that differ as "lei 250 - lei 280"; a narrow chip
     * says "From lei 250". In a right-to-left language a single amount is isolated, so it keeps
     * its own order inside the sentence; a range of two prices is ONE left-to-right isolate,
     * because Hebrew and Arabic write a range of numbers left to right ("₪60 - ₪80", the lower
     * on the left). Isolating each amount on its own set the two out right to left, so the
     * lower price sat on the right, which a Hebrew-speaking curator reported (2026-12).
     */
    public static function priceText(string $says, float $min, float $max, ?string $currency, bool $range): ?string
    {
        $amount = function (float $value) use ($currency) {
            $text = MoneyUtils::format($value, $currency);

            return is_rtl() ? "\u{2068}".$text."\u{2069}" : $text;
        };

        return match ($says) {
            'free' => null,
            'free_range' => __('messages.price_free_to', ['max' => $amount($max)]),
            'from' => $range
                ? self::priceRange($min, $max, $currency)
                : __('messages.price_from', ['price' => MoneyUtils::format($min, $currency)]),
            // A starting price with no known top ("Starting price" under Tickets elsewhere).
            'from_open' => __('messages.price_from', ['price' => $amount($min)]),
            default => MoneyUtils::format($min, $currency),
        };
    }

    /**
     * "₪60 - ₪80". Written left to right in every language: in a right-to-left one the whole
     * range is one left-to-right isolate (LRI ... PDI), so the lower price stays on the left
     * and the range never reorders the sentence around it. See priceText().
     */
    public static function priceRange(float $min, float $max, ?string $currency): string
    {
        $text = __('messages.price_range', [
            'min' => MoneyUtils::format($min, $currency),
            'max' => MoneyUtils::format($max, $currency),
        ]);

        return is_rtl() ? "\u{2066}".$text."\u{2069}" : $text;
    }

    /**
     * The price an owner typed under "Tickets elsewhere", worded by the same rule as tickets sold
     * here (priceWording()): one price, or a range when a top above it was typed
     * (App\Services\Ticketing\ElsewherePrice), or 'from_open' for a price marked "Starting price"
     * with no top ("From ₪60" everywhere). Null where no price was typed. WHERE it is
     * shown (a link to the other site, not sign-up, not beside tickets sold here) is each
     * caller's own gate, as it always was: a list falls back on it for an event whose plan
     * cannot sell the tickets it has.
     *
     * @return array{says: string, min: float, max: float, currency: ?string, range: bool, open: bool}|null
     */
    public function elsewherePrice(): ?array
    {
        if ($this->event->ticket_price === null) {
            return null;
        }

        $min = (float) $this->event->ticket_price;
        $top = $this->event->ticket_price_max;
        $max = $top !== null && (float) $top > $min ? (float) $top : $min;
        // "Starting price": the lowest price and no known top. A typed top wins (settle() drops the
        // flag beside one), and a free price is never "From".
        $open = $max === $min && $min > 0 && (bool) $this->event->ticket_price_from;

        return [
            'says' => $open ? 'from_open' : self::priceWording($min, $max),
            'min' => $min,
            'max' => $max,
            'currency' => $this->event->ticket_currency_code,
            'range' => $max > $min,
            'open' => $open,
        ];
    }

    /**
     * elsewherePrice() in words, or null for none and for 'free', which each place says in its
     * own words. $range as in priceText(): "₪60 - ₪80" where there is room, "From ₪60" on a chip.
     */
    public function elsewherePriceText(bool $range): ?string
    {
        $price = $this->elsewherePrice();

        return $price ? self::priceText($price['says'], $price['min'], $price['max'], $price['currency'], $range) : null;
    }

    /**
     * The "Tickets elsewhere" price as a list's card, row and month read it: `ticket_price`, the
     * lowest (which decides Free entry and the row's button, as it always has), and
     * `ticket_price_label`, the words of a RANGE or a starting price in the chip's narrow style
     * ("From ₪60", "Free - ₪80"), null for one price, which the list's script formats itself. The same two
     * fields in every builder of a card (CalendarDataTrait and role/partials/calendar).
     * `sold_out_elsewhere`: its organizer says the other site has sold out (ElsewhereSaleState),
     * which the list says as it says Sold out for tickets sold here (rowSoldOut()).
     *
     * @return array{ticket_price: mixed, ticket_price_label: ?string, sold_out_elsewhere: bool}
     */
    public function elsewhereCardFields(): array
    {
        $price = $this->elsewherePrice();

        return [
            'ticket_price' => $this->event->ticket_price,
            'ticket_price_label' => $price && ($price['range'] || $price['open'])
                ? self::priceText($price['says'], $price['min'], $price['max'], $price['currency'], false)
                : null,
            'sold_out_elsewhere' => (new EventSelling($this->event))->elsewhereSaleState() === ElsewhereSaleState::SOLD_OUT,
        ];
    }

    /**
     * What a schedule's list may say about this event's tickets, on a card (from a tablet up)
     * or a row (a phone): that they are free, what they cost, and the days with nothing or
     * little left. Never a count.
     *
     * For MANY events at once (a schedule's list is up to 400 of them), so it reads only what
     * the list's query already loaded, the ticket rows and their own sold counts, and asks the
     * database nothing. It therefore says nothing where the answer needs more than that: an
     * event behind a password, one with a seat map, one with a pass among its rows. The one
     * thing it cannot see is a seat held by a pass sold on ANOTHER event of the schedule: a card
     * then merely fails to say Sold out, and the event's own page, which counts those, does.
     *
     * The same fields in every builder of a card (as cardImageFields() below), so an event
     * loaded with the month and one loaded by "load more" say the same.
     *
     * It is the event page's own answer, worked out without the page's queries, and each rule
     * here is one of the page's:
     *  - the state is ticketSale()'s. A day is 'open' while the house has room and a type on
     *    sale has stock. Not open, it is 'not_started' when a type has yet to go on sale (the
     *    page says "sales have not started", and the list says NOTHING: the first version said
     *    Sold out there, for an early-bird type that had gone before the general release
     *    opened), and only otherwise 'sold_out'.
     *  - the price is ticketPriceSummary()'s: of the types somebody can still buy, and of the
     *    types on sale when all of them are gone.
     *  - "few left" is ticketPriceSummary()'s too: a share of the WHOLE house, never of the
     *    types that happen to be on sale (eighteen of twenty early birds gone beside two
     *    hundred seats not yet released is not a house running out).
     *  - an event whose sales are over (passesSellingWindow()) says nothing.
     * A series is judged by day for stock; its price is the event's, since the list has one
     * line for it.
     *
     * sells_after_start and zone are for the list's own clock: whether a series' occurrence
     * that has begun today is still selling is a question about now, in the EVENT's schedule
     * timezone (on a curator's page that is not the page's).
     *
     * @return array{ticket_free: bool, ticket_from: ?string, sold_out_dates: string[], low_stock_dates: string[], sells_after_start: bool, zone: ?string}
     */
    public function cardTicketFields(): array
    {
        $none = Event::NO_CARD_TICKET_FIELDS;

        if (! $this->event->tickets_enabled || $this->event->is_cancelled || $this->event->isPasswordProtected() || $this->event->hasAllocatedSeating()) {
            return $none;
        }

        $rows = $this->event->tickets->reject(fn ($ticket) => $ticket->is_addon);
        if ($rows->isEmpty() || $rows->contains(fn ($ticket) => $ticket->is_pass) || ! (new EventSelling($this->event))->canOfferTickets()) {
            return $none;
        }

        $sellable = $rows->filter(fn ($ticket) => $ticket->setRelation('event', $this->event)->isSellable());
        $onSale = $sellable->filter(fn ($ticket) => ! $ticket->isSalesEnded() && ! $ticket->isSalesNotStarted());
        if ($onSale->isEmpty()) {
            return $none;
        }
        $opensLater = $sellable->contains(fn ($ticket) => $ticket->isSalesNotStarted());

        // An event on one day: once its sales are over (it has started, or it is past), a price
        // and "Few left" are about something nobody can buy. A series is judged a day at a
        // time by the list itself (sells_after_start below), since its days differ.
        $oneDay = $this->event->days_of_week ? null : $this->event->saleEventDateFromStartsAt();
        if ($oneDay && ! (new EventSelling($this->event))->passesSellingWindow($oneDay)) {
            return $none;
        }

        // What is left of a type on a day, or null for a type with no ceiling; and of the house.
        $typeLeft = fn ($ticket, string $date) => $ticket->quantity > 0 ? $ticket->quantity - $ticket->soldCountFor($date) : null;
        $inStock = fn ($ticket, string $date) => ($left = $typeLeft($ticket, $date)) === null || $left > 0;
        $capacity = (new EventStock($this->event))->seatCapacity();
        $houseLeft = fn (string $date) => $capacity === null ? null
            : $capacity - (new EventStock($this->event))->seatTickets()->sum(fn ($ticket) => $ticket->soldCountFor($date));
        // ticketSale()'s state, for the three it can be once something is on sale.
        $state = function (string $date) use ($onSale, $opensLater, $inStock, $houseLeft) {
            $left = $houseLeft($date);
            $open = ($left === null || $left > 0) && $onSale->contains(fn ($ticket) => $inStock($ticket, $date));

            return $open ? 'open' : ($opensLater ? 'not_started' : 'sold_out');
        };

        $priced = $onSale;
        if ($oneDay) {
            if ($state($oneDay) === 'not_started') {
                return $none;
            }
            $buyable = $onSale->filter(fn ($ticket) => $inStock($ticket, $oneDay));
            $priced = $buyable->isNotEmpty() ? $buyable : $onSale;
            $dates = [$oneDay];
        } else {
            // A series: the days that have sold anything are the keys of the rows' own sold
            // counts, and a day nothing was sold for is neither sold out nor low.
            $today = Carbon::now($this->event->scheduleTimezone())->format('Y-m-d');
            $dates = (new EventStock($this->event))->seatTickets()
                ->flatMap(fn ($ticket) => array_keys((array) json_decode((string) $ticket->sold, true)))
                ->filter(fn ($key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $key) === 1 && $key >= $today)
                ->unique()->sort()->take(120)->values()->all();
        }

        $prices = $priced->map(fn ($ticket) => (float) $ticket->price);
        // priceWording(): the event page's price line and a newsletter's row ask the same rule.
        $says = self::priceWording($prices->min(), $prices->max());
        $free = $says === 'free';
        // A free type beside paid ones is "Free - lei 280" in the chip's plain style, never the
        // green Free entry, which would hide that the rest cost something.
        $from = self::priceText($says, $prices->min(), $prices->max(), $this->event->ticket_currency_code, false);

        $soldOut = [];
        $low = [];
        $few = $capacity === null ? 0 : min(10, max(2, (int) floor($capacity * 0.1)));
        foreach ($dates as $date) {
            $is = $state($date);
            if ($is === 'sold_out') {
                $soldOut[] = $date;
            } elseif ($is === 'open' && $capacity !== null) {
                // "Few left" is about what has gone: a room of two with nothing sold is not running out.
                $left = $houseLeft($date);
                if ($left > 0 && $left < $capacity && $left <= $few) {
                    $low[] = $date;
                }
            }
        }

        return [
            'ticket_free' => $free,
            'ticket_from' => $from,
            'sold_out_dates' => $soldOut,
            'low_stock_dates' => $low,
            'sells_after_start' => (bool) $this->event->sell_after_start,
            'zone' => $this->event->scheduleTimezone(),
        ];
    }

    /**
     * The coupon's discount formatted for display, with no surrounding words: '15%' for a
     * percentage, or the amount in the event's ticket currency for a fixed discount. Empty
     * when no discount is set. This is what {coupon_discount} substitutes.
     */
    public function getFormattedCouponDiscountAttribute(): string
    {
        // Covers null, '' and a stored 0 - "0% off" is noise, not information.
        if ($this->event->coupon_discount === null || (float) $this->event->coupon_discount <= 0) {
            return '';
        }

        // A null type means the row predates the column, or a client wrote the amount without
        // one; both read as a fixed amount, matching what the forms open on. ?: not ??, so an
        // empty string resolves the same way the blade seed already resolves it.
        if (($this->event->coupon_discount_type ?: Event::DEFAULT_COUPON_DISCOUNT_TYPE) === 'percentage') {
            // Cast first so the stored decimal(13,3) reads as '15' rather than '15.000'.
            return ((float) $this->event->coupon_discount).'%';
        }

        return MoneyUtils::format($this->event->coupon_discount, $this->event->ticket_currency_code);
    }

    /**
     * The same value as a display phrase ('15% off'), for the guest-facing surfaces that
     * show it beside the coupon code. Empty when no discount is set.
     */
    public function couponDiscountLabel(): string
    {
        $formatted = $this->event->formatted_coupon_discount;

        return $formatted === '' ? '' : __('messages.discount_off', ['amount' => $formatted]);
    }

    /**
     * The price the coupon comes off, or null when there is nothing to discount. Shared by
     * {discounted_price} and {original_price} so the pair can never name different bases.
     */
    private function couponDiscountBasePrice(): ?float
    {
        // The coupon points at an OUTSIDE ticket platform and nothing here redeems it -
        // internal discounts are the separate promo_codes table. The field is hidden but
        // never cleared when an owner switches to internal tickets or RSVP (the form uses
        // v-show, which still submits, and neither the watcher nor SaveEvent scrubs it), so
        // a stale value survives the switch. Quoting a discounted PRICE off that would put a
        // number on a flyer that our own checkout will not charge. Same condition the guest
        // page gates its coupon block on (event/show-guest.blade.php), so a graphic and the
        // event page can never disagree about the price.
        //
        // Deliberately narrower than {coupon_discount}, which is not mode-gated: changing
        // that would rewrite output for templates already in use, and "15% off" is a vague
        // claim where "119" is a specific one.
        if ($this->event->tickets_enabled || $this->event->rsvp_enabled) {
            return null;
        }

        // Nothing to take off, so there is no before-and-after to show.
        if ($this->event->formatted_coupon_discount === '') {
            return null;
        }

        // getLowestPrice() is the number {price} renders (a range typed under Tickets elsewhere
        // starts from it), so a was/now line can never contradict it. It returns '' for the free
        // cases it catches, but still returns 0.0 when a free ticket sits beside a paid one and
        // min() picks the zero - so test the number, not the empty string, or a free event with
        // a stale discount renders '0'.
        $base = (float) EventTextGenerator::getLowestPrice($this->event);

        return $base > 0 ? $base : null;
    }

    /**
     * The price after the coupon, rounded to the currency's decimals. Null when there is no
     * discount, or no price for it to come off.
     */
    private function couponDiscountedPrice(): ?float
    {
        $base = $this->couponDiscountBasePrice();

        if ($base === null) {
            return null;
        }

        $value = (float) $this->event->coupon_discount;

        // Must resolve the missing TYPE exactly as getFormattedCouponDiscountAttribute()
        // does. If the two ever drift, one token says '30 off' while the other subtracts
        // 30 percent, on the same line of the same post. They agree on the type only: the
        // clamp below has no counterpart there, so a legacy row storing 150 percent still
        // renders '150% off' beside a floored '0'. Validation blocks new rows like that.
        $isPercentage = ($this->event->coupon_discount_type ?: Event::DEFAULT_COUPON_DISCOUNT_TYPE) === 'percentage';

        // The validator already bounds a percentage at 100, but it keys off the request and
        // an older row may predate it; clamping here costs nothing and keeps the floor at 0.
        $off = $isPercentage ? $base * min(100, max(0, $value)) / 100 : $value;

        return round(max(0, $base - $off), MoneyUtils::decimalsFor($this->event->ticket_currency_code));
    }

    /**
     * The discounted price as a bare figure - '119', '126.65', '4,250' - with no currency
     * symbol, so a template can put its own wording around it. Empty when no discount
     * applies. This is what {discounted_price} substitutes.
     */
    public function getDiscountedPriceAttribute(): string
    {
        $price = $this->couponDiscountedPrice();

        return $price === null ? '' : MoneyUtils::formatNumber($price, $this->event->ticket_currency_code);
    }

    /**
     * The list price the discount comes off, formatted to match {discounted_price}. Empty
     * unless a discount actually applies, so a 'was/now' pair renders in full or collapses;
     * {price} is the unconditional one. Unrelated to Eloquent's getOriginal().
     */
    public function getOriginalPriceAttribute(): string
    {
        $base = $this->couponDiscountBasePrice();

        return $base === null ? '' : MoneyUtils::formatNumber($base, $this->event->ticket_currency_code);
    }
}
