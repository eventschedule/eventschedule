<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Webhook extends Model
{
    protected $hidden = ['secret'];

    protected $fillable = [
        'user_id',
        'url',
        'secret',
        'event_types',
        'is_active',
        'description',
        'last_triggered_at',
    ];

    protected $casts = [
        'event_types' => 'array',
        'is_active' => 'boolean',
        'secret' => 'encrypted',
        'last_triggered_at' => 'datetime',
    ];

    public const EVENT_TYPES = [
        'sale.created',
        'sale.paid',
        'sale.refunded',
        'sale.cancelled',
        'installment.paid',
        'installment.failed',
        'event.created',
        'event.updated',
        'event.deleted',
        'event.cancelled',
        'ticket.scanned',
        'ticket.booked',
        'ticket.booking_cancelled',
        'feedback.submitted',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WebhookDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function subscribesTo(string $eventType): bool
    {
        if (empty($this->event_types)) {
            return true;
        }

        return in_array($eventType, $this->event_types);
    }
}
