<?php

namespace App\Models;

use App\Utils\MoneyUtils;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromoCode extends Model
{
    protected $fillable = [
        'event_id',
        'code',
        'type',
        'value',
        'max_uses',
        'times_used',
        'expires_at',
        'is_active',
        'ticket_ids',
    ];

    protected $casts = [
        'ticket_ids' => 'array',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function isValid()
    {
        // Promo codes are Pro. This is the shared chokepoint for both the guest validate endpoint
        // and the apply step in checkout, so one gate covers both. It needed none while only Pro
        // schedules could sell; now the free plan can, and a lapsed Pro schedule still owns real
        // promo-code rows that would otherwise keep discounting.
        if (! $this->event || ! $this->event->isPro()) {
            return false;
        }

        if (! $this->is_active) {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        if ($this->max_uses !== null && $this->times_used >= $this->max_uses) {
            return false;
        }

        return true;
    }

    public function appliesToTicket($ticketId)
    {
        if (empty($this->ticket_ids)) {
            return true;
        }

        return in_array($ticketId, $this->ticket_ids);
    }

    public function calculateDiscount($saleTickets)
    {
        $eligibleSubtotal = 0;

        foreach ($saleTickets as $saleTicket) {
            if ($saleTicket->ticket && $saleTicket->ticket->is_addon) {
                continue;
            }
            if ($this->appliesToTicket($saleTicket->ticket_id)) {
                $qty = (int) $saleTicket->quantity;
                $eligibleSubtotal += $saleTicket->ticket->lineSubtotalAfterVolumeDiscount($qty);
            }
        }

        if ($eligibleSubtotal <= 0) {
            return 0;
        }

        $value = max(0, $this->value);
        if ($this->type === 'percentage') {
            $value = min($value, 100);
            $discount = $eligibleSubtotal * ($value / 100);
        } else {
            $discount = $value;
        }

        $decimals = MoneyUtils::decimalsFor($this->event?->ticket_currency_code);

        return round(min($discount, $eligibleSubtotal), $decimals);
    }
}
