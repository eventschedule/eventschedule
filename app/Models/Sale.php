<?php

namespace App\Models;

use App\Observers\SaleObserver;
use App\Services\Appointments\AppointmentTimeUtils;
use App\Utils\UrlUtils;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * Columns Larastan's migration reader misses: status and payment_method are enums widened by raw
 * ALTER TABLE statements, and origin is added in a loop over table names (2026_11_18_100000).
 *
 * @property string $status
 * @property string|null $payment_method
 * @property string|null $origin
 */
#[ObservedBy([SaleObserver::class])]
class Sale extends Model
{
    protected $fillable = [
        'event_id',
        'user_id',
        'name',
        'email',
        'phone',
        'secret',
        'event_date',
        'subdomain',
        'status',
        'payment_method',
        'payment_amount',
        'transaction_reference',
        'custom_value1',
        'custom_value2',
        'custom_value3',
        'custom_value4',
        'custom_value5',
        'custom_value6',
        'custom_value7',
        'custom_value8',
        'custom_value9',
        'custom_value10',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'boost_campaign_id',
        'newsletter_id',
        'promo_code_id',
        'discount_amount',
        'gift_card_id',
        'gift_card_amount',
        'volume_discount_amount',
        'feedback_sent_at',
        'group_id',
        'order_id',
        'guest_timezone',
        'reminder_sent_at',
        'paypal_order_id',
        'paypal_pending_at',
        'confirmed_at',
    ];

    protected $casts = [
        'feedback_sent_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'paypal_pending_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * The promoter link the buyer arrived through (the schedule's Promoters tab), if any.
     *
     * @return BelongsTo<PromoterLink, $this>
     */
    public function promoterLink(): BelongsTo
    {
        return $this->belongsTo(PromoterLink::class);
    }

    /** @return HasMany<SaleRefund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(SaleRefund::class);
    }

    /** @return HasMany<SaleTicket, $this> */
    public function saleTickets(): HasMany
    {
        return $this->hasMany(SaleTicket::class);
    }

    /**
     * Which physical seats this sale holds, on an allocated-seating occurrence.
     *
     * NOTE the near-miss in naming: sale_tickets.seats is a JSON map of admission slot to
     * check-in timestamp and carries no location at all. Seat LOCATION only ever lives
     * here, on seating_seats.sale_id.
     *
     * @return HasMany<SeatingSeat, $this>
     */
    public function seatAssignments(): HasMany
    {
        return $this->hasMany(SeatingSeat::class);
    }

    /**
     * Whether this sale includes a season-pass ticket (valid for all dates of
     * a recurring event, scanned once per occurrence).
     */
    public function isPass(): bool
    {
        $this->loadMissing('saleTickets.ticket');

        return $this->saleTickets->contains(fn ($saleTicket) => $saleTicket->ticket?->is_pass);
    }

    /**
     * The booking guest's own timezone, when a recognised one was captured - otherwise null so
     * callers fall back to the schedule's zone.
     *
     * Validated on read as well as on write: SaleRestore restores this column straight from the
     * archive, so a legacy or hand-edited row can still hold anything.
     */
    public function guestTimezone(): ?string
    {
        return AppointmentTimeUtils::resolveTimezone($this->guest_timezone);
    }

    /**
     * The language the guest read the event in when they bought or registered (the schedule's own
     * or its translation, guestReads()), or null when nobody recorded one: a sale from
     * before the column, an import, the box office. Null means "as it always was": the mail goes
     * out in the language the caller would have used, with the event's stored name.
     *
     * Validated on read as well as on write, as guestTimezone() is: a backup restores the column
     * as it finds it.
     */
    public function guestLanguage(): ?string
    {
        return is_valid_language_code($this->language_code) ? $this->language_code : null;
    }

    /** The locale a mail to this guest renders in: the language they bought in, else $fallback. */
    public function mailLocale(?string $fallback): ?string
    {
        return $this->guestLanguage() ?? $fallback;
    }

    /**
     * The event as this guest read it: its name and descriptions in their language where the
     * event has them (Event::readIn()), and the event itself when no language was recorded.
     */
    public function eventAsRead(Event $event): Event
    {
        return $event->readIn($this->guestLanguage());
    }

    /**
     * The ?lang= a link in this guest's mail carries to their ticket, the event page or its .ics:
     * their language when it is not the one the schedule is written in, so the page opens as they
     * read it. Null otherwise, and for a sale with no language, whose links stay as they were.
     */
    public function linkLanguage(?Role $role, ?Event $event = null): ?string
    {
        $lang = $this->guestLanguage();

        if ($lang === null) {
            return null;
        }

        $authored = $role?->language_code ?: ($event ?? $this->event)?->getLanguageCode();

        return $lang !== $authored ? $lang : null;
    }

    /** $url with ?lang=$lang added, or $url as it is when there is no language to add. */
    public static function withLanguage(string $url, ?string $lang): string
    {
        if (! $lang || $url === '') {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'lang='.rawurlencode($lang);
    }

    /**
     * The language a guest buying or registering on $role's page was reading it in, for
     * sales.language_code: the `lang` the event page's forms post (and the cart's, the waitlist's,
     * the booking form's), taken only when it is one of the two languages that page offers, the
     * schedule's own and its translation. Anything else is ignored rather than trusted, since a
     * crafted post could otherwise pick any language for the mail.
     *
     * Without a usable post (a page cached from before the field, a script), the page's own
     * translate flag answers for the translation and nothing is recorded for the authored
     * language, which leaves the mail as it was. A door asks App\Support\GuestLanguage.
     *
     * @param  mixed  $posted  the form's `lang`, as it came
     * @param  bool  $translating  the visit has the page's translation on
     */
    public static function guestReads(?Role $role, mixed $posted, bool $translating): ?string
    {
        if (! $role) {
            return null;
        }

        $authored = is_valid_language_code($role->language_code) ? $role->language_code : null;
        $target = $role->offersTranslation() && is_valid_language_code($role->translation_language_code)
            ? $role->translation_language_code
            : null;

        if (is_string($posted) && $posted !== '' && in_array($posted, array_filter([$authored, $target]), true)) {
            return $posted;
        }

        return $translating ? $target : null;
    }

    /** @return BelongsTo<BoostCampaign, $this> */
    public function boostCampaign(): BelongsTo
    {
        return $this->belongsTo(BoostCampaign::class);
    }

    /** @return BelongsTo<PromoCode, $this> */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /** @return BelongsTo<GiftCard, $this> */
    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    /** @return HasOne<EventFeedback, $this> */
    public function feedback(): HasOne
    {
        return $this->hasOne(EventFeedback::class);
    }

    /** @return HasOne<SaleInstallmentPlan, $this> */
    public function installmentPlan(): HasOne
    {
        return $this->hasOne(SaleInstallmentPlan::class);
    }

    /**
     * Whether this sale is being paid off over time. The sale itself is `paid` from the first
     * installment, so status alone cannot tell you.
     */
    public function hasInstallmentPlan(): bool
    {
        return $this->installmentPlan()->exists();
    }

    /**
     * The one place that decides a ticket has stopped being valid for non-payment.
     *
     * Kept off `status` deliberately: flipping the sale out of `paid` would take the seat back
     * out of inventory, break the check-in counts and un-book the revenue, for what is really
     * just an unpaid balance. Read by the scanner and the buyer's ticket page.
     */
    public function isInstallmentDelinquent(): bool
    {
        return $this->installmentPlan?->isDelinquent() ?? false;
    }

    /**
     * Why the door must turn this sale away, or null when it may come in.
     *
     * An allowlist, not a list of known-bad statuses: only `paid` admits. The scanner used to name
     * unpaid/cancelled/refunded and let everything else through, so an EXPIRED sale scanned in -
     * and expiry releases the seats for resale (SaleObserver decrements updateSold) while leaving
     * is_deleted false and the secret working, so the original buyer's QR still opened a seat
     * somebody else had since bought. The pass scanner kept its own copy of that old list, and
     * redeemed expired and amount_mismatch passes, until both callers shared this one.
     *
     * amount_mismatch gets its own message on purpose: the money really was captured, it is a
     * site admin who has not reconciled it yet, and telling the door "not paid" would turn an
     * internal backlog into a guest being turned away.
     *
     * Installment arrears are not decided here: the sale is still `paid`, and the single-ticket
     * scanner handles them after this check (isInstallmentDelinquent()).
     */
    public function scanRefusalMessage(): ?string
    {
        return match ($this->status) {
            'paid' => null,
            'unpaid' => __('messages.this_ticket_is_not_paid'),
            'cancelled' => __('messages.this_ticket_is_cancelled'),
            'refunded' => __('messages.this_ticket_is_refunded'),
            'expired' => __('messages.this_ticket_is_expired'),
            'amount_mismatch' => __('messages.this_ticket_is_pending_review'),
            default => __('messages.this_ticket_is_not_valid'),
        };
    }

    /** @return HasMany<Sale, $this> */
    public function groupedSales(): HasMany
    {
        return $this->hasMany(Sale::class, 'group_id', 'group_id');
    }

    /** @return HasMany<Sale, $this> */
    public function guestSales(): HasMany
    {
        return $this->hasMany(Sale::class, 'group_id', 'id')
            ->whereColumn('sales.id', '!=', 'sales.group_id');
    }

    public function isPrimarySale()
    {
        return $this->group_id && $this->group_id === $this->id;
    }

    /**
     * Every row a buyer paid for in one checkout, across all of its events.
     *
     * Guest rows carry order_id too, not just the leg primaries, so this is the complete set and
     * never needs a second hop through group_id.
     *
     * @return HasMany<Sale, $this>
     */
    public function orderSales(): HasMany
    {
        return $this->hasMany(Sale::class, 'order_id', 'order_id');
    }

    /** The row that anchors a multi-event order: same self-referencing idiom as isPrimarySale(). */
    public function isOrderPrimary(): bool
    {
        return $this->order_id && $this->order_id === $this->id;
    }

    /**
     * One row per EVENT this checkout covered: the leg primaries of the order, or just this sale
     * when it does not anchor one.
     *
     * This is the set every per-EVENT side effect has to walk once a single payment can span
     * several events. Analytics, confirmation emails and sale.* webhooks are each attributed to one
     * event, so driving them from the order primary alone credits one event with the whole order
     * and leaves the rest with nothing.
     *
     * Guest rows are excluded on purpose - a guest's money already sits inside its leg primary's
     * legTotal*() - which makes summing legTotalPayment() over this set exactly orderTotalPayment().
     * Same primaries-and-ungrouped predicate TicketHolderController::viewOrder() uses.
     *
     * $includeDeleted exists for the one caller that runs AFTER the rows are flagged: the
     * sale.deleted webhook. Live-rows-only there would deliver nothing at all.
     */
    public function orderLegs(bool $includeDeleted = false): Collection
    {
        if (! $this->isOrderPrimary()) {
            return collect([$this]);
        }

        return static::where('order_id', $this->order_id)
            ->when(! $includeDeleted, fn ($query) => $query->where('is_deleted', false))
            ->where(fn ($query) => $query->whereNull('group_id')->orWhereColumn('group_id', 'id'))
            ->orderBy('id')
            // Every per-event side effect reads the leg's event, and its link and dates read the
            // event's owning schedule, so both come in one query each.
            ->with('event.creatorRole')
            ->get();
    }

    /**
     * The rows a status change on this sale carries with it, or null when it drives no cascade.
     *
     * The order branch deliberately selects the whole order in ONE flat query rather than walking
     * leg primaries and letting each cascade its own guests. Guest rows carry order_id, so they are
     * already in this set - and the nested alternative does not work: SaleObserver::$cascadingGroup is a
     * single process-global flag, so the inner group cascades would be suppressed by the outer
     * order one and those rows would never change status.
     *
     * A leg primary that is not the order primary still cascades its own guests, which is what
     * makes cancelling one leg of an order work.
     *
     * With order_id null everywhere - every sale written before this feature - this returns exactly
     * what the old `group_id && isPrimarySale()` condition did.
     *
     * @return Builder<Sale>|null
     */
    public function statusCascadeQuery(): ?Builder
    {
        if ($this->isOrderPrimary()) {
            return static::where('order_id', $this->order_id)->where('id', '!=', $this->id);
        }

        if ($this->group_id && $this->isPrimarySale()) {
            return static::where('group_id', $this->group_id)->where('id', '!=', $this->id);
        }

        return null;
    }

    /*
     * Order totals. Use these only where the money genuinely spans events - what the buyer was
     * charged in one Stripe session, and the reconciliation that checks it. Anything attributed to
     * a single event (analytics, a schedule's revenue) wants legTotal*() instead, or one event's
     * figures end up carrying another's.
     */

    public function orderTotalPayment(): float
    {
        if (! $this->order_id) {
            return $this->legTotalPayment();
        }

        return (float) Sale::where('order_id', $this->order_id)
            ->where('is_deleted', false)
            ->sum('payment_amount');
    }

    public function orderTotalDiscount(): float
    {
        if (! $this->order_id) {
            return $this->legTotalDiscount();
        }

        return (float) Sale::where('order_id', $this->order_id)
            ->where('is_deleted', false)
            ->sum('discount_amount');
    }

    public function orderTotalGiftCard(): float
    {
        if (! $this->order_id) {
            return $this->legTotalGiftCard();
        }

        return (float) Sale::where('order_id', $this->order_id)
            ->where('is_deleted', false)
            ->sum('gift_card_amount');
    }

    /*
     * groupTotal*() vs legTotal*(): read this before using either.
     *
     * groupTotal*() is the sum over a whole group. Calling it on a GUEST row returns the whole
     * group's total, which is almost never what a caller wants - add it up across the group and
     * you count the money once per row.
     *
     * legTotal*() is "the amount this row is answerable for", which is what nearly every call site
     * actually means: the group total on a primary, its own value on a guest row or an ungrouped
     * sale. It is the concept the `isPrimarySale() ? groupTotalX() : own_value` ternary used to
     * spell out by hand at twenty-odd sites.
     *
     * The distinction only earns its keep once a sale can also belong to a multi-event ORDER, at
     * which point "the group total" and "what the buyer paid" stop being the same number. Reach for
     * legTotal*() by default; a site that genuinely means the whole order should say so explicitly.
     */

    public function legTotalPayment(): float
    {
        return $this->isPrimarySale()
            ? $this->groupTotalPayment()
            : (float) $this->payment_amount;
    }

    /**
     * What the gateway actually took for this sale, and therefore the most that can be refunded.
     *
     * NOT payment_amount. On a group or order primary that column is deliberately left as the
     * PER-SEAT figure so orderTotalPayment(), the sales table and revenue do not count every other
     * leg twice - see SaleSettlementService's comment where it declines to overwrite it. Capping a
     * refund on it would limit a six-seat order to one seat's price.
     *
     * This is the same expression settlement reconciles the incoming payment against, which is
     * what makes it the charged amount by construction. It is net of any gift card and discount,
     * and that is load-bearing: a $100 sale paid with a $30 gift card only put $70 through the
     * gateway, and SaleObserver credits the $30 back to the card separately on a full refund.
     * Refunding the gross would hand the buyer $130.
     */
    public function chargedTotal(): float
    {
        return $this->isOrderPrimary()
            ? $this->orderTotalPayment()
            : $this->legTotalPayment();
    }

    /**
     * Sum of every refund row that still holds its claim - everything except `failed`.
     *
     * Uses the eager-loaded relation when the caller has one, so the sales table does not fire a
     * query per row; falls back to SQL otherwise. SaleRefundService always lands on the SQL path
     * because it re-reads the sale under lockForUpdate, which is what makes the ceiling check
     * inside the claim transaction see other claims rather than a collection loaded before them.
     */
    public function refundedTotal(): float
    {
        if ($this->relationLoaded('refunds')) {
            return (float) $this->refunds
                ->whereIn('status', SaleRefund::CLAIMING_STATUSES)
                ->sum('amount');
        }

        return (float) $this->refunds()
            ->whereIn('status', SaleRefund::CLAIMING_STATUSES)
            ->sum('amount');
    }

    /**
     * Money we have actually seen leave, for DISPLAY.
     *
     * Deliberately narrower than refundedTotal(). The ceiling has to count `pending` and
     * `awaiting_reconciliation` rows so the same money cannot be claimed twice, but showing those
     * to an owner as "refunded" would tell them a customer has been paid when the gateway never
     * confirmed it - and an `awaiting_reconciliation` row exists precisely because we do not know.
     */
    public function refundedConfirmedTotal(): float
    {
        if ($this->relationLoaded('refunds')) {
            return (float) $this->refunds->where('status', 'succeeded')->sum('amount');
        }

        return (float) $this->refunds()->where('status', 'succeeded')->sum('amount');
    }

    /**
     * Is there a claim whose outcome we have not confirmed?
     *
     * Such a row holds its amount against the ceiling, so it also removes the Refund control. The
     * owner needs to be told that rather than watching the button vanish.
     */
    public function hasUnconfirmedRefund(): bool
    {
        $unconfirmed = ['pending', 'awaiting_reconciliation'];

        if ($this->relationLoaded('refunds')) {
            return $this->refunds->whereIn('status', $unconfirmed)->isNotEmpty();
        }

        return $this->refunds()->whereIn('status', $unconfirmed)->exists();
    }

    /**
     * How much of this sale may still be sent back.
     *
     * Floored at zero rather than allowed to go negative: an over-refund recorded by hand at the
     * gateway would otherwise read as headroom here.
     */
    public function refundableRemaining(): float
    {
        return max(0.0, round($this->chargedTotal() - $this->refundedTotal(), 3));
    }

    public function legTotalDiscount(): float
    {
        return $this->isPrimarySale()
            ? $this->groupTotalDiscount()
            : (float) ($this->discount_amount ?? 0);
    }

    public function legTotalGiftCard(): float
    {
        return $this->isPrimarySale()
            ? $this->groupTotalGiftCard()
            : (float) ($this->gift_card_amount ?? 0);
    }

    public function legTotalQuantity(): int
    {
        return $this->isPrimarySale()
            ? $this->groupTotalQuantity()
            : (int) $this->quantity();
    }

    public function groupTotalPayment()
    {
        if (! $this->group_id) {
            return (float) $this->payment_amount;
        }

        return (float) Sale::where('group_id', $this->group_id)
            ->where('is_deleted', false)
            ->sum('payment_amount');
    }

    public function groupTotalQuantity()
    {
        if (! $this->group_id) {
            return $this->quantity();
        }

        return (int) Sale::where('sales.group_id', $this->group_id)
            ->where('sales.is_deleted', false)
            ->join('sale_tickets', 'sales.id', '=', 'sale_tickets.sale_id')
            ->join('tickets', 'sale_tickets.ticket_id', '=', 'tickets.id')
            ->where('tickets.is_addon', false)
            ->sum('sale_tickets.quantity');
    }

    public function groupTotalDiscount()
    {
        if (! $this->group_id) {
            return (float) ($this->discount_amount ?? 0);
        }

        return (float) Sale::where('group_id', $this->group_id)
            ->where('is_deleted', false)
            ->sum('discount_amount');
    }

    public function groupTotalGiftCard()
    {
        if (! $this->group_id) {
            return (float) ($this->gift_card_amount ?? 0);
        }

        return (float) Sale::where('group_id', $this->group_id)
            ->where('is_deleted', false)
            ->sum('gift_card_amount');
    }

    public function isRsvp()
    {
        return $this->payment_method === 'rsvp';
    }

    public function calculateTotal()
    {
        $this->loadMissing('saleTickets.ticket');

        return $this->saleTickets->sum(function ($saleTicket) {
            return $saleTicket->ticket->price * $saleTicket->quantity;
        });
    }

    public function quantity()
    {
        return $this->saleTickets->sum(function ($saleTicket) {
            if ($saleTicket->ticket && $saleTicket->ticket->is_addon) {
                return 0;
            }

            return $saleTicket->quantity;
        });
    }

    public function getEventUrl()
    {
        $event = $this->event;

        return $event->getGuestUrl($this->subdomain, $this->event_date);
    }

    /**
     * The schedule this ticket was bought on: whose name, logo and colours its ticket page wears.
     *
     * The sale records it (subdomain is the schedule the buyer was on). The pages used to be
     * handed Event::role(), which is the event's performer and nothing else, so a ticket sold by a
     * venue or a curator had no schedule at all and showed no logo. The event's own schedule, then
     * its performer, are the fallbacks for a sale whose schedule has since been renamed or removed.
     *
     * The name on the sale is the one the buyer was on that day and is never rewritten, and a
     * schedule that renames itself frees its old name for anyone. So the name alone proves
     * nothing: it is taken only while the schedule holding it still has this event on it.
     * Otherwise a stranger who registered the old name would be on every ticket sold under it,
     * in the tab, the logo, the colours and "Contact ...".
     */
    public function sellingRole(): ?Role
    {
        $event = $this->event;
        $role = $this->subdomain ? Role::where('subdomain', $this->subdomain)->where('is_deleted', false)->first() : null;

        if ($role && $event && $role->id !== $event->creator_role_id && ! $event->roles->contains('id', $role->id)) {
            $role = null;
        }

        return $role ?? $event->creatorRole ?? $event?->role();
    }

    public function toApiData($includeSecret = false)
    {
        $data = new \stdClass;

        $data->id = UrlUtils::encodeId($this->id);
        $data->event_id = UrlUtils::encodeId($this->event_id);
        $data->event_name = $this->event?->name;
        $data->subdomain = $this->subdomain;
        $data->name = $this->name;
        $data->email = $this->email;
        $data->phone = $this->phone;
        $data->event_date = $this->event_date;
        $data->status = $this->status;
        $data->payment_method = $this->payment_method;
        // Webhook contract: primary holds the group totals; guest rows zero them out so external subscribers
        // iterating a group don't double-count. Standalone (non-grouped) sales report their own values.
        if ($this->isPrimarySale()) {
            $data->payment_amount = $this->groupTotalPayment();
            $groupVolume = (float) Sale::where('group_id', $this->group_id)
                ->where('is_deleted', false)
                ->sum('volume_discount_amount');
            $data->volume_discount_amount = $groupVolume > 0 ? $groupVolume : null;
            $groupDiscount = $this->groupTotalDiscount();
            $data->discount_amount = $groupDiscount > 0 ? $groupDiscount : null;
            $groupGiftCard = $this->groupTotalGiftCard();
            $data->gift_card_amount = $groupGiftCard > 0 ? $groupGiftCard : null;
        } elseif ($this->group_id) {
            $data->payment_amount = 0.0;
            $data->volume_discount_amount = null;
            $data->discount_amount = null;
            $data->gift_card_amount = null;
        } else {
            $data->payment_amount = (float) $this->payment_amount;
            $data->volume_discount_amount = $this->volume_discount_amount !== null ? (float) $this->volume_discount_amount : null;
            $data->discount_amount = $this->discount_amount !== null ? (float) $this->discount_amount : null;
            $data->gift_card_amount = $this->gift_card_amount !== null ? (float) $this->gift_card_amount : null;
        }
        // The buyer's donation, already inside payment_amount. Only the primary of a group ever
        // carries one, so a guest row reports none and nobody counts it twice.
        $data->donation_amount = $this->donation_amount !== null && (! $this->group_id || $this->isPrimarySale())
            ? (float) $this->donation_amount
            : null;
        // The promoter link the buyer arrived through, as the id the Promoters tab knows it by.
        $data->promoter_link_id = $this->promoter_link_id ? UrlUtils::encodeId($this->promoter_link_id) : null;
        // Rows a buyer paid for in one checkout that spanned several events share this. Exposed as
        // its own field rather than by widening payment_amount: the primary/guest contract above
        // is what stops a subscriber double-counting, and inflating a leg primary's total to the
        // order's would break it for anyone summing across an order.
        $data->order_id = $this->order_id ? UrlUtils::encodeId($this->order_id) : null;
        $data->is_order_primary = $this->isOrderPrimary();

        $data->transaction_reference = $this->transaction_reference;

        // Include secret when explicitly requested (e.g. webhook payloads) or when the authenticated user is authorized
        if ($includeSecret) {
            $data->secret = $this->secret;
        } else {
            $authUser = auth()->user();
            if ($authUser && ($authUser->id === $this->user_id || $authUser->id === $this->event?->user_id)) {
                $data->secret = $this->secret;
            }
        }

        $data->created_at = $this->created_at ? $this->created_at->toIso8601String() : null;
        $data->updated_at = $this->updated_at ? $this->updated_at->toIso8601String() : null;

        // Include tickets
        $data->tickets = $this->saleTickets->filter(fn ($saleTicket) => $saleTicket->ticket !== null)
            ->map(function ($saleTicket) {
                $row = [
                    'ticket_id' => UrlUtils::encodeId($saleTicket->ticket_id),
                    'quantity' => $saleTicket->quantity,
                    'price' => (float) $saleTicket->ticket->price,
                    'type' => $saleTicket->ticket->type,
                    'is_addon' => (bool) $saleTicket->ticket->is_addon,
                    'is_pass' => (bool) $saleTicket->ticket->is_pass,
                ];

                if ($saleTicket->ticket->is_pass) {
                    $row['pass_usage_type'] = $saleTicket->ticket->pass_usage_type;
                    $row['pass_visits_used'] = $saleTicket->passUsageCount();
                    $row['pass_max_uses'] = $saleTicket->ticket->pass_max_uses;
                    $row['pass_expires_at'] = $saleTicket->pass_expires_at?->toIso8601String();
                }

                // Allocated events only. A subscriber printing its own tickets or seating a party
                // has no other way to learn which seats the sale actually took.
                if ($saleTicket->ticket->isAllocated($this->event_date)) {
                    $row['seats'] = $saleTicket->seatLabels();
                }

                return $row;
            })->values();

        // total_quantity stays per-row (same as before Fix 1 — primary's SaleTicket was already qty=1 then);
        // subscribers can still sum across the group to get the group total, matching the old contract.
        $data->total_quantity = $this->quantity();
        $data->group_id = $this->group_id ? UrlUtils::encodeId($this->group_id) : null;
        $data->is_primary = $this->isPrimarySale();

        return $data;
    }

    public function scopeExcludeTestEmails($query)
    {
        $testDomains = [
            '@example.com', '@example.org', '@example.net',
            '@test.com', '@test.org', '@test.net', '@localhost',
        ];

        foreach ($testDomains as $domain) {
            $query->where('email', 'not like', '%'.$domain);
        }

        return $query->whereNotNull('email')->where('email', '!=', '');
    }
}
