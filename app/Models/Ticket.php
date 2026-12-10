<?php

namespace App\Models;

use App\Queries\Events\EventStock;
use App\Services\Links\TextLinks;
use App\Services\Storage\StoredFiles;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\TicketVolumeDiscount;
use App\Utils\MarkdownUtils;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    protected static function boot()
    {
        parent::boot();

        static::saving(function ($model) {
            $model->description_html = MarkdownUtils::convertToHtml($model->description);
        });
    }

    protected $fillable = [
        'event_id',
        'type',
        'quantity',
        'max_per_order',
        // Without this, SaveEvent's Ticket::create()/update() silently DROP the band - mass
        // assignment ignores anything unlisted, so the column stayed null and every allocated
        // ticket quietly fell back to the quantity path.
        'seating_band',
        'sold',
        'price',
        'description',
        'sales_start_at',
        'sales_end_at',
        'custom_fields',
        'volume_discount',
        'is_addon',
        'is_pass',
        'pass_usage_type',
        'pass_max_uses',
        'pass_valid_days',
        'pass_scope',
        'pass_scope_group_id',
        'pass_event_ids',
        'pass_allow_booking',
        'pass_seats_per_occurrence',
        'pass_cancel_cutoff_hours',
        'pass_late_cancel_policy',
        'pass_admits_per_event',
        'image_url',
        'url',
    ];

    protected $casts = [
        'custom_fields' => 'array',
        'volume_discount' => 'array',
        'sales_start_at' => 'datetime',
        'sales_end_at' => 'datetime',
        'is_addon' => 'boolean',
        'is_pass' => 'boolean',
        'pass_max_uses' => 'integer',
        'pass_valid_days' => 'integer',
        'pass_scope_group_id' => 'integer',
        'pass_event_ids' => 'array',
        'pass_allow_booking' => 'boolean',
        'pass_seats_per_occurrence' => 'integer',
        'pass_cancel_cutoff_hours' => 'integer',
        'pass_admits_per_event' => 'integer',
    ];

    /**
     * How many people this pass admits at each event (including the holder),
     * resolved to at least 1. A value above 1 lets the holder bring guests, so
     * the QR may be scanned that many times per event. Independent of the visit
     * allowance - each event still counts as a single use.
     */
    public function admitsPerEvent(): int
    {
        return max(1, (int) ($this->pass_admits_per_event ?: 1));
    }

    /**
     * The instant until which an advance booking for $date on $event may be
     * cancelled with the visit credited back. Null = no deadline configured
     * (a cancellation is always credited). After this instant the ticket's
     * pass_late_cancel_policy applies: 'forfeit' or 'block'.
     */
    public function passCancelDeadlineUtc(Event $event, string $date): ?Carbon
    {
        // A time-less event (days_of_week with no starts_at) or an all-day
        // event (date-only starts_at) has no reliable occurrence instant to
        // measure against - a date-only start would anchor the deadline to
        // midnight UTC, often the previous evening in the schedule's timezone.
        // Treat both as having no deadline.
        if ($this->pass_cancel_cutoff_hours === null
            || ! $event->starts_at
            || strlen((string) $event->starts_at) === 10) {
            return null;
        }

        return $event->occurrenceStartUtc($date)->subHours((int) $this->pass_cancel_cutoff_hours);
    }

    /**
     * The late-cancellation policy, normalized to a known value.
     */
    public function passLateCancelPolicy(): string
    {
        return $this->pass_late_cancel_policy === 'block' ? 'block' : 'forfeit';
    }

    /**
     * The id-less field payload used to seed a new event's ticket from this one
     * (event clone and default templates). Single source of truth: a ticket
     * column missing here silently drops on clone/template. sold and id are
     * intentionally not carried. Coverage ids are encoded for the edit form's
     * pass_coverage fallback, which id-less tickets rely on.
     */
    public function toClonePayload(): array
    {
        return [
            'type' => $this->type,
            'quantity' => $this->quantity,
            'seating_band' => $this->seating_band,
            'price' => $this->price,
            'description' => $this->description,
            'custom_fields' => $this->custom_fields,
            'volume_discount' => $this->volume_discount,
            'is_pass' => $this->is_pass,
            'pass_usage_type' => $this->pass_usage_type,
            'pass_max_uses' => $this->pass_max_uses,
            'pass_valid_days' => $this->pass_valid_days,
            'pass_scope' => $this->pass_scope,
            'pass_allow_booking' => $this->pass_allow_booking,
            'pass_seats_per_occurrence' => $this->pass_seats_per_occurrence,
            'pass_cancel_cutoff_hours' => $this->pass_cancel_cutoff_hours,
            'pass_late_cancel_policy' => $this->pass_late_cancel_policy,
            'pass_admits_per_event' => $this->pass_admits_per_event,
            'pass_coverage' => [
                'group' => $this->pass_scope_group_id ? UrlUtils::encodeId($this->pass_scope_group_id) : '',
                'events' => collect($this->pass_event_ids ?? [])->map(fn ($id) => UrlUtils::encodeId($id))->values()->all(),
            ],
        ];
    }

    /**
     * Whether this ticket sells specific seats rather than a quantity.
     *
     * Both halves are required: a band with no plan attached to the event has nothing to resolve
     * against, and a plan with no band on this ticket means the ticket is general admission or
     * standing. Passes and add-ons draw on their own pool and are never seat-allocated.
     */
    public function isAllocated(?string $date = null): bool
    {
        if ($this->is_pass || $this->is_addon || empty($this->seating_band)) {
            return false;
        }

        $event = $this->event;
        if (! $event || ! $event->seating_plan_id) {
            return false;
        }

        // Standing bands are excluded: they carry a band and a ticket so the map can price them,
        // but they hold no seat rows, so they keep the quantity path.
        return in_array($this->seating_band, (new EventStock($event))->seatedBands($date), true);
    }

    public function isSalesNotStarted()
    {
        return $this->sales_start_at && $this->sales_start_at->isFuture();
    }

    public function isSalesEnded()
    {
        return $this->sales_end_at && $this->sales_end_at->isPast();
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Whether this specific ticket may be sold right now, given the schedule's plan.
     *
     * Event::canSellTickets() answers "is this event selling at all"; this answers it per row, which
     * an event mixing free and paid tiers needs: on a free plan the $0 tier keeps selling while the
     * paid ones stop, instead of the guest being shown a paid tier that only fails at submit.
     *
     * Add-ons are a Pro feature in their own right, but they resolve through the SAME schedule the
     * paid-ticket gate uses. Event::isPro() ORs over every attached role without filtering the
     * is_accepted pivot, so keying add-ons on it let a free creator attach any Pro venue and sell an
     * arbitrarily priced add-on beside a $0 admission row - the exact hole canSellPaidTickets()
     * exists to close.
     */
    public function isSellable(): bool
    {
        $event = $this->event;

        if (! $event) {
            return false;
        }

        if ($this->is_addon) {
            return (new EventSelling($event))->canSellAddons();
        }

        // Free registration is unlimited on every plan and never consults the paid-ticket gate.
        if ((float) $this->price <= 0) {
            return true;
        }

        return $event->canSellPaidTickets();
    }

    /**
     * Resolve the set of event IDs a subscription/pass covers, within its home
     * schedule. `all_events`/`sub_schedule` are resolved dynamically so events
     * created after the pass was sold are covered automatically; `specific_events`
     * is the fixed list the owner picked.
     */
    public function coveredEventIds(?Role $schedule = null): array
    {
        switch ($this->pass_scope) {
            case 'all_events':
                return $schedule
                    ? $schedule->events()->pluck('events.id')->map(fn ($id) => (int) $id)->all()
                    : [];
            case 'sub_schedule':
                if (! $schedule || ! $this->pass_scope_group_id) {
                    return [];
                }

                return $schedule->events()
                    ->wherePivot('group_id', $this->pass_scope_group_id)
                    ->pluck('events.id')->map(fn ($id) => (int) $id)->all();
            case 'specific_events':
                $ids = array_map('intval', $this->pass_event_ids ?? []);

                // Without a home schedule there is nothing to intersect against, so the stored
                // ids cannot be trusted - deny, as `all_events` and `sub_schedule` already do.
                // Returning them raw would cover any event id in the system, and would let a
                // reservation be written for an event outside the pass's schedules, where
                // EventStock::computePassReservedSeats() cannot see it.
                if (! $schedule || empty($ids)) {
                    return [];
                }

                // Intersect with the home schedule's events so a stale or forged id
                // belonging to another tenant can never be reported as covered.
                return $schedule->events()
                    ->whereIn('events.id', $ids)
                    ->pluck('events.id')->map(fn ($id) => (int) $id)->all();
            case 'this_event':
            default:
                return [(int) $this->event_id];
        }
    }

    /**
     * Whether this pass can be redeemed at the given event. Coverage always
     * resolves within the pass's own schedule, so a covered event must belong
     * to $schedule (cross-tenant safety).
     */
    public function covers(Event $event, ?Role $schedule = null): bool
    {
        switch ($this->pass_scope) {
            case 'all_events':
                return $schedule
                    ? $schedule->events()->where('events.id', $event->id)->exists()
                    : false;
            case 'sub_schedule':
                return $schedule && $this->pass_scope_group_id
                    ? $schedule->events()
                        ->wherePivot('group_id', $this->pass_scope_group_id)
                        ->where('events.id', $event->id)->exists()
                    : false;
            case 'specific_events':
                if (! in_array((int) $event->id, array_map('intval', $this->pass_event_ids ?? []), true)) {
                    return false;
                }

                // Even when the id is in the stored list, require the event to
                // belong to the pass's home schedule (defends against a stale or
                // forged cross-tenant id). With no schedule to check against, deny -
                // matching all_events / sub_schedule above.
                return $schedule
                    ? $schedule->events()->where('events.id', $event->id)->exists()
                    : false;
            case 'this_event':
            default:
                return (int) $event->id === (int) $this->event_id;
        }
    }

    public function getImageUrlAttribute($value)
    {
        if (! $value) {
            return '';
        }

        return StoredFiles::url($value);
    }

    /**
     * The key under which this ticket's sold count is tracked. Passes are not
     * per-date (one QR covers the whole recurring series), so their inventory
     * lives in a single bucket rather than per occurrence date.
     */
    public function soldKey($date)
    {
        return $this->is_pass ? 'pass' : $date;
    }

    /**
     * Number sold for a given occurrence date (or the whole pass pool for passes).
     */
    public function soldCountFor($date): int
    {
        $sold = $this->sold ? json_decode($this->sold, true) : [];

        return (int) ($sold[$this->soldKey($date)] ?? 0);
    }

    public function updateSold($date, $quantity)
    {
        \DB::transaction(function () use ($date, $quantity) {
            $ticket = Ticket::lockForUpdate()->find($this->id);
            $key = $ticket->soldKey($date);
            $sold = $ticket->sold ? json_decode($ticket->sold, true) : [];
            $sold[$key] = max(0, ($sold[$key] ?? 0) + $quantity);
            $ticket->sold = json_encode($sold);
            $ticket->save();
        });
    }

    public function lineGrossSubtotal(int $quantity): float
    {
        return (float) $this->price * max(0, $quantity);
    }

    public function volumeDiscountAmountForQuantity(int $quantity): float
    {
        if ($this->is_addon) {
            return 0.0;
        }

        return TicketVolumeDiscount::volumeDiscountAmount(
            $this->volume_discount,
            (float) $this->price,
            $quantity,
            TicketVolumeDiscount::decimalsForTicket($this)
        );
    }

    public function lineSubtotalAfterVolumeDiscount(int $quantity): float
    {
        if ($this->is_addon) {
            return $this->lineGrossSubtotal($quantity);
        }

        return TicketVolumeDiscount::lineSubtotalAfterVolume(
            $this->volume_discount,
            (float) $this->price,
            $quantity,
            TicketVolumeDiscount::decimalsForTicket($this)
        );
    }

    public function toData($date = null)
    {
        $data = [];
        $data['id'] = UrlUtils::encodeId($this->id);
        $data['event_id'] = UrlUtils::encodeId($this->event_id);
        $data['type'] = $this->type;
        $data['is_addon'] = (bool) $this->is_addon;
        $data['is_pass'] = (bool) $this->is_pass;
        if ($this->is_pass) {
            $data['pass_usage_type'] = $this->pass_usage_type;
            $data['pass_max_uses'] = $this->pass_max_uses ?: null;
            $data['pass_valid_days'] = $this->pass_valid_days ?: null;
            $data['pass_scope'] = $this->pass_scope;
            $data['pass_allow_booking'] = (bool) $this->pass_allow_booking;
            $data['pass_cancel_cutoff_hours'] = $this->pass_cancel_cutoff_hours;
            $data['pass_late_cancel_policy'] = $this->pass_cancel_cutoff_hours !== null ? $this->passLateCancelPolicy() : null;
            $data['pass_admits_per_event'] = $this->admitsPerEvent();
            $data['pass_covered_count'] = $this->pass_scope === 'specific_events'
                ? count($this->pass_event_ids ?? [])
                : null;
        }
        // Keeps the key's place in the payload; availableQuantity() fills in the real bound below.
        $data['quantity'] = $this->quantity;
        $data['seating_band'] = $this->seating_band ?: null;
        // The guest form swaps the quantity dropdown for the seat picker on this flag.
        $data['is_allocated'] = $this->isAllocated($date);
        $data['max_per_order'] = $this->max_per_order ?: null;
        $data['price'] = $this->price;
        // Never the raw text: a ticket from before description_html has none stored, and this goes to v-html.
        $data['description'] = $this->description ? TextLinks::convertUrlsToLinks($this->description_html ?? MarkdownUtils::convertToHtml($this->description)) : null;
        $data['image_url'] = $this->image_url ?: null;
        $data['url'] = $this->url ?: null;
        $data['quantity'] = $this->availableQuantity($date);
        $data['volume_discount'] = TicketVolumeDiscount::toGuestPayload($this->volume_discount);

        return $data;
    }

    /**
     * How many of this ticket one order may take for the occurrence on $date: the guest form's
     * quantity dropdown, which prints "Sold out" at 0. The event's JSON-LD reads the same number
     * (EventSchema::schemaNode()), so the two cannot disagree about a sell-out.
     *
     * Set the event relation first when calling it for several rows (setRelation('event', ...)):
     * the house bound below reads it.
     *
     * @return int
     */
    public function availableQuantity($date = null)
    {
        $sold = $this->soldCountFor($date);

        // ?: 20 as well as the clamp in config/app.php: an install that caches its config
        // and upgrades without clearing it resolves the new key to null, and a null cap
        // reads through to "Sold Out" on every ticket of every event.
        $perOrderCap = $this->max_per_order ?: (config('app.max_tickets_per_order') ?: 20);

        // This is the bound for THIS row only. The shared per-occurrence house is passed to
        // the guest form separately (Event::seatsRemainingForSale) - deriving it from any one
        // ticket's number here is what let a single ticket's max_per_order become the whole
        // event's ceiling in combined mode.
        //
        // Passes and add-ons use only their own pool. A regular seat ticket is bounded
        // by both its own pool AND the shared per-occurrence house (which subtracts pass
        // advance-bookings): for combined mode the house is always the tighter bound, for
        // individual mode both apply, and for non-pass events the house never binds
        // tighter than the per-ticket limit (so behavior is unchanged there).
        if ($this->is_pass || $this->is_addon || ! $this->event) {
            return $this->quantity > 0 ? max(0, min($perOrderCap, $this->quantity - $sold)) : $perOrderCap;
        }

        if ($this->isAllocated($date)) {
            // An allocated ticket's inventory is rows in the seat map, not quantity minus sold, so
            // the JSON sold-count map does not enter into it - a seat that was refunded is back in
            // the map the moment its status flips, with no counter to keep in step. The number is
            // still clamped to the per-order cap because it drives the picker's selectable maximum.
            $available = (new EventStock($this->event))->allocatedSeatsRemaining($date, $this);

            return $available === null ? $perOrderCap : max(0, min($perOrderCap, $available));
        }

        $houseRemaining = (new EventStock($this->event))->occurrenceSeatsRemaining($date);
        $ownRemaining = $this->quantity > 0 ? max(0, $this->quantity - $sold) : null;
        $bounds = array_filter([$ownRemaining, $houseRemaining], fn ($v) => $v !== null);

        return empty($bounds) ? $perOrderCap : max(0, min($perOrderCap, min($bounds)));
    }
}
