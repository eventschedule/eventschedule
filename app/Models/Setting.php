<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Global, platform-wide key/value settings configured by a super-admin
 * in the /admin panel (e.g. custom header/footer code). This is operator-only
 * data, never editable by individual schedule owners.
 */
class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    private const CACHE_KEY = 'site_settings';

    /**
     * Get a setting value by key. Reads from a single cached key => value map,
     * so a request needs at most one cache hit (one query on a cold cache).
     */
    public static function get(string $key, $default = null)
    {
        try {
            $map = Cache::rememberForever(self::CACHE_KEY, function () {
                return static::query()->pluck('value', 'key')->all();
            });
        } catch (\Throwable $e) {
            // Settings table or cache backend unavailable (e.g. during a deploy
            // before migrations run). Fail open so public pages still render.
            return $default;
        }

        return $map[$key] ?? $default;
    }

    /**
     * Store a setting only if it has never been stored: decided by the database, because get()
     * answers its default when the cache cannot be read, and a value written once (the day
     * something began) must not be written again on the strength of that.
     */
    public static function setOnce(string $key, string $value): void
    {
        static::query()->insertOrIgnore([['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]]);

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Create or update a setting and invalidate the cached map.
     */
    public static function set(string $key, ?string $value): void
    {
        // One write, no read first: settings.key is unique. Federation writes a few settings after
        // every batch it sends, and updateOrCreate() asked for each before writing it.
        static::query()->upsert([['key' => $key, 'value' => $value]], ['key'], ['value']);

        Cache::forget(self::CACHE_KEY);
    }
}
