<?php

namespace App\Models;

use App\Services\Analytics\CounterUtils;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsEventsDaily extends Model
{
    public $timestamps = false;

    protected $table = 'analytics_events_daily';

    protected $fillable = [
        'event_id',
        'date',
        'desktop_views',
        'mobile_views',
        'tablet_views',
        'unknown_views',
        'sales_count',
        'revenue',
        'promo_sales_count',
        'promo_discount_total',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Increment view count for an event/date combination using upsert
     */
    public static function incrementView(int $eventId, string $deviceType): void
    {
        $column = match ($deviceType) {
            'desktop' => 'desktop_views',
            'mobile' => 'mobile_views',
            'tablet' => 'tablet_views',
            default => 'unknown_views',
        };

        $date = now()->toDateString();

        CounterUtils::statement(
            "INSERT INTO analytics_events_daily (event_id, date, {$column})
             VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE {$column} = {$column} + 1",
            [$eventId, $date]
        );
    }

    /**
     * Increment sale count and revenue for an event/date combination using upsert
     */
    public static function incrementSale(int $eventId, float $amount): void
    {
        $date = now()->toDateString();

        CounterUtils::statement(
            'INSERT INTO analytics_events_daily (event_id, date, sales_count, revenue)
             VALUES (?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE sales_count = sales_count + 1, revenue = revenue + ?',
            [$eventId, $date, $amount, $amount]
        );
    }

    /**
     * Increment promo sale count and discount total for an event/date combination using upsert
     */
    public static function incrementPromoSale(int $eventId, float $discountAmount): void
    {
        $date = now()->toDateString();

        CounterUtils::statement(
            'INSERT INTO analytics_events_daily (event_id, date, promo_sales_count, promo_discount_total)
             VALUES (?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE promo_sales_count = promo_sales_count + 1, promo_discount_total = promo_discount_total + ?',
            [$eventId, $date, $discountAmount, $discountAmount]
        );
    }

    /**
     * Decrement promo sale count and discount total for an event when a sale is refunded or cancelled
     */
    public static function decrementPromoSale(int $eventId, float $discountAmount, ?string $date = null): void
    {
        $date = $date ?? now()->toDateString();

        CounterUtils::statement(
            'UPDATE analytics_events_daily
             SET promo_sales_count = IF(promo_sales_count > 0, promo_sales_count - 1, 0),
                 promo_discount_total = IF(promo_discount_total > ?, promo_discount_total - ?, 0)
             WHERE event_id = ? AND date = ?',
            [$discountAmount, $discountAmount, $eventId, $date]
        );
    }

    /**
     * Decrement sale count and revenue for an event when a sale is refunded or cancelled
     */
    public static function decrementSale(int $eventId, float $amount, ?string $date = null): void
    {
        $date = $date ?? now()->toDateString();

        CounterUtils::statement(
            'UPDATE analytics_events_daily
             SET sales_count = IF(sales_count > 0, sales_count - 1, 0),
                 revenue = IF(revenue > ?, revenue - ?, 0)
             WHERE event_id = ? AND date = ?',
            [$amount, $amount, $eventId, $date]
        );
    }

    /**
     * Scope to filter by event
     */
    public function scopeByEvent($query, int $eventId)
    {
        return $query->where('event_id', $eventId);
    }

    /**
     * Scope to filter by multiple events
     */
    public function scopeForEvents($query, $eventIds)
    {
        return $query->whereIn('event_id', $eventIds);
    }

    /**
     * Scope to filter by date range
     */
    public function scopeInDateRange($query, $start, $end)
    {
        return $query->whereBetween('date', [
            $start->toDateString(),
            $end->toDateString(),
        ]);
    }

    /**
     * Get total views (sum of all device types)
     */
    public function getTotalViewsAttribute(): int
    {
        return $this->desktop_views + $this->mobile_views + $this->tablet_views + $this->unknown_views;
    }
}
