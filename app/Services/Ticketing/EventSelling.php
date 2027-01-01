<?php

namespace App\Services\Ticketing;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\EventStock;
use App\Services\Mail\InstallMail;
use App\Services\Schedules\SchedulePlan;
use App\Utils\MoneyUtils;
use Carbon\Carbon;

/**
 * Whether, and what, an event may sell: the plan question asked of the schedule that owns the
 * event (ticketingRole()), the date and selling-window rules (canSellTickets()), what a visitor can do
 * about its tickets on a date (ticketSale()), RSVP, the waitlist, add-ons, donations and the "Notify
 * me" card. Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B). The model keeps one-line
 * delegates for canSellTickets() and canSellPaidTickets(), the plan and selling rules some fifty
 * files read; the other methods' callers build this class with the event (`new EventSelling($event)`).
 */
final class EventSelling
{
    public function __construct(private Event $event) {}

    /**
     * Whether a gift card could be redeemed at this event's checkout. Matches the
     * redemption guard: the card's schedule must belong to the event's owner
     * (cards are sold on the schedule owner's payment rails but redemption
     * reduces the event owner's payout).
     */
    public function acceptsGiftCards(): bool
    {
        return $this->event->roles->contains(
            fn ($role) => $role->user_id === $this->event->user_id && $role->hasRedeemableGiftCards()
        );
    }

    public function hasActivePromoCodes(): bool
    {
        return $this->event->promoCodes()->where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->where(function ($q) {
                $q->whereNull('max_uses')->orWhereColumn('times_used', '<', 'max_uses');
            })
            ->exists();
    }

    /**
     * Why a guest may not buy or see this event on $role's schedule, or null if they may.
     *
     * The one rule for every door a guest spends from or signs up at: checkout (single and cart),
     * registration, the seat map and its holds, the waitlist and the ride board. It is the event
     * page's own rule, so a page that opens never leads to a door that answers 404:
     * - Draft, Internal and an appointment booking are the schedule's own people's (isMembersOnly());
     * - a password holds back everyone else until it has been entered, whatever the visibility;
     * - Unlisted without one is open to whoever has the link. Until 2026-12 it was shut here like a
     *   draft, on a page that showed its buy button to everybody. What an unlisted event is never
     *   part of (lists, feeds, mail to people who do not have its link) asks isListedOn() or its
     *   own query instead.
     *
     * Returns a reason rather than a bool so checkout can keep telling 403 (not on this schedule)
     * apart from 404 (hidden).
     *
     * @param  bool  $passwordGiven  whether this visitor has typed the event's password (App\Http\Sessions\EventPasswords)
     * @return null|'not_on_schedule'|'hidden'
     */
    public function guestVisibilityFailure(Role $role, bool $isMemberOrAdmin, bool $passwordGiven): ?string
    {
        if (! $this->event->roles()->wherePivot('role_id', $role->id)->exists()) {
            return 'not_on_schedule';
        }

        if ($isMemberOrAdmin) {
            return null;
        }

        if ($this->event->isMembersOnly()) {
            return 'hidden';
        }

        if ($this->event->isPasswordProtected() && ! $passwordGiven) {
            return 'hidden';
        }

        return null;
    }

    /**
     * Whether anybody may come upon this event on $role's schedule, link or no link: what a guest
     * may open, less an unlisted event and one behind a password, whether or not this visit has
     * typed it. The "Notify me" list asks it, because its mail goes to people who asked while the
     * event was public and the owner has since taken it out of sight.
     */
    public function isListedOn(Role $role): bool
    {
        return ! $this->event->is_private && $this->guestVisibilityFailure($role, false, passwordGiven: false) === null;
    }

    /**
     * Whether this event offers the "Notify me" card ("Tell me when tickets go on sale") at all.
     *
     * The one rule for the card, its Add to Calendar and buy-button links
     * (event/show-guest.blade.php) and EventInterestController::store(). Those used to keep
     * separate copies that had already drifted: the page refused every private and every
     * password-protected event while a direct POST did not, so rows were created for events whose
     * page never offered the form - and some of them were then mailed.
     *
     * The switch that counts is the CREATOR's (roles.show_event_interest, off by default), not the
     * switch of whichever schedule's page is showing the event. An interest row belongs to the
     * event, and SendEventInterestMail and EventChangeNotifier write to the list as
     * $event->creatorRole - so a curator or talent that turned the card on must not be able to
     * start a list the creator will then email. The reverse matters as much: an event's canonical,
     * share and Boost URLs resolve to a claimed talent's subdomain (getGuestUrlData()), so a
     * page-schedule rule would hide the card from a venue that switched it on.
     *
     * Visitor-side conditions (embeds, the graphic render, the page schedule being a demo) and the
     * date check stay with the callers, which know the request and the occurrence.
     */
    public function offersInterestCapture(): bool
    {
        $creator = $this->event->creatorRole;

        // An event sold on another site offers the card only while its organizer says tickets are
        // not on sale yet (ElsewhereSaleState): on sale, the visitor's next step is the other site,
        // and sold out, there is nothing to be told about. Every other event is as it always was.
        $elsewhere = $this->elsewhereSaleState();

        return ($elsewhere === null || $elsewhere === ElsewhereSaleState::NOT_STARTED)
            && ! $this->event->is_draft
            && ! $this->event->is_private
            && ! $this->event->is_cancelled
            && ! $this->event->is_hidden_from_discovery
            && ! $this->event->isPasswordProtected()
            && $creator
            && $creator->show_event_interest
            // Everything the card promises is an email.
            && InstallMail::sends()
            && ! is_demo_role($creator);
    }

    /**
     * Whether the event is in "Tickets elsewhere" mode: a link to the other site, no tickets sold
     * here and no sign-up. The only mode in which its ticket status (ElsewhereSaleState) means
     * anything.
     */
    public function soldElsewhere(): bool
    {
        return (bool) $this->event->registrationHref() && ! $this->event->tickets_enabled && ! $this->event->rsvp_enabled;
    }

    /**
     * The ticket status its organizer set for an event sold elsewhere: ElsewhereSaleState::ON_SALE,
     * NOT_STARTED or SOLD_OUT. Null for an event in any other mode, which ignores the column. The
     * one reader for the card (offersInterestCapture()), the page's labels, the list, JSON-LD and
     * the "tickets are on sale" mail.
     */
    public function elsewhereSaleState(): ?string
    {
        if (! $this->soldElsewhere()) {
            return null;
        }

        $state = $this->event->external_sale_state;

        return in_array($state, ElsewhereSaleState::STORED, true) ? $state : ElsewhereSaleState::ON_SALE;
    }

    /**
     * Sold on another site, said to be On sale, and the occurrence not begun: what makes the
     * "tickets are on sale" mail due for an event that never canSellTickets() here.
     */
    public function onSaleElsewhere($date = null): bool
    {
        return $this->elsewhereSaleState() === ElsewhereSaleState::ON_SALE && $this->passesSellingWindow($date);
    }

    public function canSellTickets($date = null)
    {
        // Two questions, deliberately separated. passesSellingWindow() is the date, window and
        // cancellation half and carries no plan logic; canOfferTickets() is the plan half and
        // carries no date logic. blockedByPlanOnly() is the complement of this method built from
        // the same two pieces, so the guest page cannot disagree with the write path about why an
        // event is not selling.
        return $this->passesSellingWindow($date)
            && $this->event->tickets_enabled
            && $this->canOfferTickets();
    }

    /**
     * Whether the PLAN is the only thing stopping this event from selling.
     *
     * Same date, window and cancellation checks as canSellTickets(), with canOfferTickets()
     * inverted. Exists so the guest page can offer an external registration_url to an event that
     * would be selling on Pro, WITHOUT also offering it for an event that has simply finished -
     * canOfferTickets() deliberately carries no date logic, so asking it alone cannot tell those
     * two apart.
     */
    public function blockedByPlanOnly($date = null): bool
    {
        return $this->event->tickets_enabled
            && ! $this->canOfferTickets()
            && $this->passesSellingWindow($date);
    }

    /** The date, window and cancellation half of canSellTickets(), with no plan question. */
    public function passesSellingWindow($date = null): bool
    {
        if ($this->event->is_cancelled) {
            return false;
        }

        $hasPassTicket = $this->event->tickets->contains(fn ($t) => $t->is_pass);

        if ($this->event->days_of_week && $date) {
            $tz = $this->event->scheduleTimezone();
            if ($this->event->sell_after_start) {
                if ($this->event->getEndDateTime($date, true, $tz)->isPast()) {
                    return false;
                }
            } elseif ($this->event->getStartDateTime($date, true, $tz)->isPast()) {
                return false;
            }
        }

        if (! $this->event->days_of_week && $this->event->starts_at && ! $hasPassTicket) {
            if ($this->event->sell_after_start) {
                if ($this->event->getEndDateTime(null, true)->isPast()) {
                    return false;
                }
            } elseif ($this->event->is_multi_day) {
                if ($this->event->getEndDateTime(null, true)->isPast()) {
                    return false;
                }
            } elseif (Carbon::parse($this->event->starts_at)->isPast()) {
                return false;
            }
        }

        if ($this->event->tickets->isNotEmpty() && $this->allTicketSalesEnded() && ! $this->event->show_unavailable_tickets) {
            return false;
        }

        return ! ($this->event->tickets->isNotEmpty() && $this->allTicketSalesNotStarted() && ! $this->event->show_unavailable_tickets);
    }

    /**
     * Whether this event may sell ANYTHING right now.
     *
     * Two ways this is true:
     *   - The event still has a sellable FREE ticket. Load-bearing: show-guest.blade.php gates the
     *     whole buy CTA on canSellTickets(), so without this an event mixing a $0 tier with paid
     *     ones would lose its buy button and take its free tier down with it - breaking the promise
     *     that free registration is unlimited on every plan.
     *   - Its paid rows may be sold, per canSellPaidTickets().
     */
    public function canOfferTickets(): bool
    {
        // A surviving free tier is enough, so the buy button and the ticket form keep rendering
        // even where every paid row is gated. It deliberately does NOT imply the paid rows are
        // sellable - that is canSellPaidTickets(), which Ticket::isSellable() asks per row.
        if ($this->event->tickets->contains(fn ($ticket) => ! $ticket->is_addon && (float) $ticket->price <= 0)) {
            return true;
        }

        return $this->canSellPaidTickets();
    }

    /** Suggested amounts where the owner has typed none, by currency; anything else uses USD's. */
    private const DONATION_DEFAULTS = [
        'USD' => [5, 10, 20], 'EUR' => [5, 10, 20], 'GBP' => [5, 10, 20], 'CAD' => [5, 10, 20],
        'AUD' => [5, 10, 20], 'NZD' => [5, 10, 20], 'CHF' => [5, 10, 20],
        'JPY' => [500, 1000, 3000], 'INR' => [100, 250, 500], 'ILS' => [20, 50, 100],
        'HUF' => [1000, 2500, 5000], 'ZAR' => [50, 100, 200], 'KRW' => [5000, 10000, 20000],
        'SEK' => [50, 100, 200], 'NOK' => [50, 100, 200], 'DKK' => [50, 100, 200],
        'PLN' => [20, 50, 100], 'CZK' => [100, 250, 500], 'RON' => [20, 50, 100], 'BRL' => [20, 50, 100],
        'MXN' => [100, 200, 500], 'HKD' => [50, 100, 200], 'SGD' => [5, 10, 20], 'MYR' => [20, 50, 100],
        'PHP' => [200, 500, 1000], 'THB' => [200, 500, 1000], 'TRY' => [100, 250, 500],
        'IDR' => [50000, 100000, 200000],
    ];

    /**
     * Whether a buyer may add a donation at this event's checkout: the owner asked for one, the
     * event sells tickets here (free ones count: a free ticket with a donation is pay what you want),
     * its schedule may take money, and its gateway charges the total online and is set up.
     */
    public function offersDonations(): bool
    {
        if (! $this->event->donations_enabled || ! $this->event->tickets_enabled || $this->event->rsvp_enabled || $this->event->appointment_type_id) {
            return false;
        }

        // Pro, as add-ons and installments are: hasProTicketingPlan() and not canSellPaidTickets(),
        // whose grandfather stamp and selling trial would keep a lapsed schedule taking donations.
        if (! in_array($this->event->payment_method, Event::DONATION_GATEWAYS, true) || ! $this->hasProTicketingPlan()) {
            return false;
        }

        return (bool) payment_gateways()->get($this->event->payment_method)?->isConfiguredFor($this->event->user);
    }

    /** The suggested amounts a buyer is offered: the owner's, or the currency's defaults. */
    public function donationAmounts(): array
    {
        $amounts = array_values(array_unique(array_filter(array_map('floatval', (array) ($this->event->donation_amounts ?? [])), fn ($amount) => $amount > 0), SORT_REGULAR));

        return array_slice($amounts ?: self::defaultDonationAmounts($this->event->ticket_currency_code), 0, 3);
    }

    /**
     * An amount as an owner types it, read the way the checkout reads a buyer's (parseDonation() in
     * event/tickets): spaces and apostrophes are grouping; with one separator followed by exactly
     * three digits it is grouping too ("1,000" and "1.000" are a thousand), otherwise the LAST
     * separator is the decimal point ("5,50", "1.500,50"). A currency with no minor unit reads every
     * separator as grouping. Null when it is not a number.
     */
    public static function parseMoneyText(mixed $text, int $decimals): ?float
    {
        // Text before and after the number is dropped, never text inside it, and a separator that
        // belongs to a word ("kr. 50") is not a decimal point; "5,-" is five. As on the checkout.
        $value = preg_replace('/[.,]-$/', '', trim((string) $text));
        if (str_contains($value, '-')) {
            return null;
        }
        preg_match('/^[^0-9]*/u', $value, $lead);
        $lead = $lead[0] ?? '';
        $keep = preg_match('/[.,]$/', $lead) && ! preg_match('/\p{L}[.,]$/u', $lead) ? substr($lead, -1) : '';
        $value = $keep.substr($value, strlen($lead));
        $value = preg_replace("/[\\s\x{00a0}']/u", '', preg_replace('/[^0-9]+$/u', '', $value));
        if ($value === '' || preg_match('/[^0-9.,]/', $value) || ! preg_match('/^\d[\d.,]*\d$|^\d$|^[.,]\d+$/', $value)) {
            return null;
        }

        $decimalAt = max((int) strrpos($value, ','), (int) strrpos($value, '.'));
        $hasSeparator = strpbrk($value, '.,') !== false;
        if ($hasSeparator) {
            $tail = strlen($value) - $decimalAt - 1;
            $single = preg_match_all('/[.,]/', $value) === 1;
            if ($decimals === 0 || ($single && $tail === 3)) {
                $value = str_replace([',', '.'], '', $value);
            } else {
                $value = str_replace([',', '.'], '', substr($value, 0, $decimalAt)).'.'.substr($value, $decimalAt + 1);
            }
        }

        return is_numeric($value) ? round((float) $value, $decimals) : null;
    }

    /** @return array<string, array<int, int|float>> every currency's default amounts, for the event form */
    public static function allDefaultDonationAmounts(): array
    {
        return self::DONATION_DEFAULTS;
    }

    public static function defaultDonationAmounts(?string $currency): array
    {
        return self::DONATION_DEFAULTS[strtoupper((string) $currency)] ?? self::DONATION_DEFAULTS['USD'];
    }

    /**
     * The smallest and largest donation one order may carry, in the event's currency. At least the
     * gateway's own minimum charge when the tickets themselves cost nothing (a 20-cent donation on
     * free tickets would fail at Stripe; beside a priced ticket the order is over it anyway), and at
     * most two thousand times the currency's first suggested amount (10,000 in dollars or euros,
     * 1,000,000 in yen) or ten times the owner's largest, whichever is more, so a slip of the
     * keyboard is caught before a card is charged and none of the owner's own amounts is refused.
     *
     * @return array{0: float, 1: float}
     */
    public function donationLimits(float $ticketsTotal = 0.0): array
    {
        $currency = $this->event->ticket_currency_code ?: 'USD';
        $smallest = 1 / max(1, MoneyUtils::getSmallestUnitMultiplier($currency));
        $gatewayMinimum = $ticketsTotal > 0 ? 0.0 : (float) (payment_gateways()->get($this->event->payment_method)?->amountLimits($currency)[0] ?? 0);
        $ownLargest = max(array_merge([0], array_map('floatval', (array) ($this->event->donation_amounts ?? []))));

        return [max($smallest, $gatewayMinimum), max((float) self::defaultDonationAmounts($currency)[0] * 2000, $ownLargest * 10)];
    }

    /**
     * Whether a PAID ticket on this event may be sold right now. Pro/Enterprise, or a schedule
     * on the selling trial (SchedulePlan::onTicketTrial()).
     *
     * Separate from canOfferTickets() on purpose: an event that keeps selling because it has a free
     * tier must not carry its paid tiers through with it.
     *
     * Whose plan decides is ticketingRole() - the event's CREATOR schedule - NOT Event::isPro(),
     * which ORs over every attached role and does not filter the is_accepted pivot. Using that
     * would mean a free organizer could attach any Pro venue or talent and open paid selling on
     * their own subdomain, and a Pro curator auto-sourcing events would silently grant it to every
     * free schedule it sources from. It would also disagree with the grandfather arm below, which
     * is stamped per creator. Money already works this way: Stripe Connect routes by events.user_id.
     */
    public function canSellPaidTickets(): bool
    {
        // Selfhost resolves to the top tier, so it short-circuits before anything can deny it.
        // Every other gate in the codebase opens this way; without it an event with no pivot rows
        // would be refused on a selfhosted install, where there is no plan to sell.
        if (! config('app.hosted')) {
            return true;
        }

        $role = $this->planRole();

        // Column reads, no query - canSellTickets() runs about seven times per guest render and
        // Ticket::isSellable() calls it once per row. The grandfather is a one-time stamp (see the
        // 2026_09_20 migration) rather than a live "has this event sold?" lookup, because a
        // restored backup carries paid sales. SchedulePlan::canSellPaidTickets() is isPro() or a running
        // selling trial; an event that sold during a trial is NOT grandfathered when it ends,
        // or a seven-day trial would be permanent free selling on that event.
        if (($role && (new SchedulePlan($role))->canSellPaidTickets()) || $this->event->tickets_grandfathered_at !== null) {
            return true;
        }

        // The demo schedule sits on the FREE plan and is seeded with paid sales precisely to show
        // ticketing working. Live rather than stamped, because reseeding the demo creates new
        // events. Checked last: is_demo_role() short-circuits on a subdomain compare for the demo
        // itself but lazy-loads $role->user for everyone else.
        return is_demo_role($role);
    }

    /**
     * The schedule whose plan decides whether a sale of this event may happen.
     *
     * The event's OWNING schedule, not whichever subdomain the guest happened to buy through.
     * Attributing to the storefront let a free account create events on one schedule, list them on
     * a curator schedule, and sell through the curator. It also let the guest page and the checkout
     * guard disagree, rendering a buy button that the write path then refused.
     *
     * Money already works this way: Stripe Connect routes by events.user_id, not by subdomain.
     */
    public function ticketingRole(): ?Role
    {
        // Memoized: canOfferTickets() runs several times per guest page render, and
        // Ticket::isSellable() calls it once per ticket row, so an unmemoized lookup here is a
        // query per row.
        if ($this->event->ticketingRoleCache !== false) {
            return $this->event->ticketingRoleCache;
        }

        if ($this->event->creator_role_id) {
            $role = $this->event->relationLoaded('creatorRole') && $this->event->creatorRole
                ? $this->event->creatorRole
                : $this->event->creatorRole()->first();

            return $this->event->ticketingRoleCache = $role;
        }

        // creator_role_id is backfilled but still nullable on older rows. CheckData REPORTS those
        // (CheckData::225-233 collects them and continues, with "Do not add a heuristic here") - it
        // does not repair them - so this fallback is load-bearing rather than transitional.
        //
        // Ordered, because roles() carries no orderBy: for a legacy event listed on both a Pro and a
        // free schedule an unordered first() can return either, and the gate would flip between
        // requests. Lowest id is the earliest attachment, which is the closest thing to "whose
        // event this is" available once creator_role_id is gone.
        return $this->event->ticketingRoleCache = $this->event->roles->sortBy('id')->first();
    }

    /**
     * Whether an ADD-ON on this event may be sold. Add-ons are a Pro feature in their own right.
     *
     * Resolved through ticketingRole(), the same schedule canSellPaidTickets() uses, and NOT
     * Event::isPro(): that ORs over every attached role without filtering the is_accepted pivot, so
     * keying add-ons on it let a free creator attach any Pro venue and sell an arbitrarily priced
     * add-on beside a $0 admission row.
     *
     * Deliberately does NOT honour tickets_grandfathered_at. That stamp restores paid TICKET
     * selling to events that were already doing it; add-ons have been Pro throughout, including
     * during the free-allowance era, so there is nothing to restore. The consequence is real and
     * intended: a grandfathered event on a lapsed schedule keeps selling its tickets while its
     * add-on rows stop, which reads as a partial outage from the organizer's seat.
     */
    /**
     * The plan question the Pro ticketing EXTRAS share: add-ons, the waitlist, the ticket embed.
     *
     * One definition on purpose. Each of these was separately keyed on something looser at some
     * point - Event::isPro() (which ORs over every attached role) or canSellTickets() (which
     * short-circuits true on any surviving $0 row) - and each time that handed a Pro feature to a
     * free schedule. Resolved through ticketingRole(), the same schedule canSellPaidTickets() uses.
     *
     * Deliberately does NOT honour tickets_grandfathered_at: that stamp restores paid TICKET
     * selling to events that were already doing it, and these extras have been Pro throughout.
     */
    public function hasProTicketingPlan(): bool
    {
        if (! config('app.hosted')) {
            return true;
        }

        return (bool) $this->planRole()?->isPro();
    }

    /**
     * ticketingRole(), for the two plan questions asked of it on hosted (canSellPaidTickets(),
     * hasProTicketingPlan()), with its subscriptions loaded: Role::isPro() reads them first thing
     * on hosted, so this is the query it would have made, asked as a load of its own. Asked
     * lazily, it counted as an N+1 whenever the schedule came from the event's list of schedules
     * (an event from before creator_role_id), once per event.
     */
    private function planRole(): ?Role
    {
        $role = $this->ticketingRole();
        $role?->loadMissing('subscriptions');

        return $role;
    }

    /** Whether the ticket WAITLIST may be offered. Pair with canSellTickets() at call sites. */
    public function canOfferWaitlist(): bool
    {
        return $this->hasProTicketingPlan();
    }

    public function canSellAddons(): bool
    {
        return $this->hasProTicketingPlan();
    }

    /**
     * What a visitor can do about this event's tickets on $date.
     *
     * canSellTickets() cannot answer this. It is deliberately blind to stock, and while "show
     * unavailable tickets" is on it is blind to the per-ticket sales windows too, so an event can
     * be "selling" with nothing to sell. The guest page used to offer Buy tickets in all of those
     * cases and open a form with nothing to choose.
     *
     * The answer is worked out from the SAME rows and the same stock the form is built from
     * (event/tickets: the rows this plan may sell, each row's availableQuantity(), the shared
     * house), which is what keeps the page and the form from disagreeing. The first version asked
     * two coarser questions (is every row outside its window, is the house full) and said 'open'
     * where the only row on sale had sold out and another had not opened yet.
     *
     *  - state:    'open' when at least one ticket can be bought now. Otherwise why not:
     *              'not_started' when a ticket will go on sale (the most useful thing to be told,
     *              so it wins over the other two), 'sold_out' when tickets are on sale and none
     *              are left, 'ended' when every sales window has closed.
     *  - waitlist: nothing can be bought because it SOLD, the plan has a waitlist, and
     *              WaitlistController would accept a join (it asks allTicketsSoldOut(), the house,
     *              which is not the same question: a full house whose sales have ended is 'ended'
     *              here, and a waitlist for it would lead nowhere).
     *  - rows:     nothing can be bought, but the form still has something to show: the owner
     *              chose "show unavailable tickets", and a ticket outside its window is listed
     *              greyed with its price.
     *
     * @return array{state: string, waitlist: bool, rows: bool}
     */
    public function ticketSale($date = null): array
    {
        $key = (string) $date;

        if (isset($this->event->ticketSaleMemo[$key])) {
            return $this->event->ticketSaleMemo[$key];
        }

        // What this plan lets the event sell: a free schedule keeps its $0 rows and loses the paid ones.
        $rows = $this->event->tickets->filter(fn ($ticket) => $ticket->setRelation('event', $this->event)->isSellable());
        $onSale = $rows->filter(fn ($ticket) => ! $ticket->isSalesEnded() && ! $ticket->isSalesNotStarted());
        $outside = $rows->count() - $onSale->count();

        $houseFull = (new EventStock($this->event))->allTicketsSoldOut($date);
        $house = (new EventStock($this->event))->seatsRemainingForSale($date);

        // The form's own bound for a row with nothing chosen yet: its pool, and for a seat (not a
        // pass, which draws on its own pool) the shared house as well.
        $open = ! $houseFull && $onSale->contains(function ($ticket) use ($date, $house) {
            $left = (int) $ticket->availableQuantity($date);

            return ($ticket->is_pass || $house === null ? $left : min($left, $house)) > 0;
        });

        $state = match (true) {
            $open => 'open',
            $rows->contains(fn ($ticket) => $ticket->isSalesNotStarted()) => 'not_started',
            $onSale->isNotEmpty() => 'sold_out',
            default => 'ended',
        };

        return $this->event->ticketSaleMemo[$key] = [
            'state' => $state,
            'waitlist' => $state === 'sold_out' && $houseFull && $this->canOfferWaitlist(),
            'rows' => $state !== 'open' && (bool) $this->event->show_unavailable_tickets && $outside > 0,
        ];
    }

    /**
     * 'open', 'sold_out', 'not_started' or 'ended': see ticketSale().
     */
    public function ticketSaleState($date = null): string
    {
        return $this->ticketSale($date)['state'];
    }

    public function allTicketSalesEnded()
    {
        if ($this->event->tickets->isEmpty()) {
            return false;
        }

        return $this->event->tickets->every(function ($ticket) {
            return $ticket->sales_end_at && $ticket->sales_end_at->isPast();
        });
    }

    public function allTicketSalesNotStarted()
    {
        if ($this->event->tickets->isEmpty()) {
            return false;
        }

        return $this->event->tickets->every(function ($ticket) {
            return $ticket->sales_start_at && $ticket->sales_start_at->isFuture();
        });
    }

    public function areTicketsFree()
    {
        return $this->event->tickets->every(function ($ticket) {
            return $ticket->price == 0;
        });
    }

    public function isFree()
    {
        if ($this->event->rsvp_enabled) {
            return true;
        }

        if ($this->event->tickets_enabled) {
            return $this->areTicketsFree();
        }

        // Free only where nothing costs anything: "Free - ₪80" typed under Tickets elsewhere is not.
        return $this->event->ticket_price !== null && $this->event->ticket_price == 0 && ! ($this->event->ticket_price_max > 0);
    }

    public function canAcceptRsvp($date = null)
    {
        if ($this->event->is_cancelled) {
            return false;
        }

        if (! $this->event->rsvp_enabled) {
            return false;
        }

        // Check if event is past
        if ($this->event->recurring_frequency) {
            // End of the occurrence's day AT THE VENUE. Carbon::parse($date) would use the app
            // timezone, closing RSVP at UTC midnight - an hour before doors for a 9pm New York
            // show, and nine hours into the next venue day for Tokyo.
            // A malformed date skips the check rather than throwing, same as the null case.
            if (Event::isOccurrenceDate($date) && Carbon::parse($date, $this->event->scheduleTimezone())->endOfDay()->isPast()) {
                return false;
            }
        } else {
            if ($this->event->getEndDateTime(null, true)->endOfDay()->isPast()) {
                return false;
            }
        }

        return true;
    }
}
