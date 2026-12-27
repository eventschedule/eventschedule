<?php

namespace App\Models;

use App\Utils\UrlUtils;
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
        'event.requested',
        'ticket.scanned',
        'ticket.booked',
        'ticket.booking_cancelled',
        'feedback.submitted',
        'follower.created',
        'subscriber.confirmed',
    ];

    /**
     * The types as they are stored: null, which means all of them and any added later, when none
     * or every one is chosen.
     *
     * @param  list<string>|null  $types
     * @return list<string>|null
     */
    public static function typesToStore(?array $types): ?array
    {
        $types = array_values(array_unique($types ?? []));

        return $types === [] || count($types) === count(self::EVENT_TYPES) ? null : $types;
    }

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

    /**
     * As the API returns it. Never the secret: that is answered once, by the call that makes it.
     *
     * @return array<string, mixed>
     */
    public function toApiData(): array
    {
        return [
            'id' => UrlUtils::encodeId($this->id),
            'url' => $this->url,
            'description' => $this->description,
            'event_types' => $this->event_types ?: self::EVENT_TYPES,
            'all_events' => empty($this->event_types),
            'is_active' => (bool) ($this->is_active ?? true),
            'last_triggered_at' => $this->last_triggered_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function subscribesTo(string $eventType): bool
    {
        if (empty($this->event_types)) {
            return true;
        }

        return in_array($eventType, $this->event_types);
    }
}
