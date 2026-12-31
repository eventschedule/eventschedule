<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Cache;

/**
 * A choice that is slow to make and that everybody is shown: what a page's wall is chosen from.
 *
 * Nobody waits for a new one while there is an old one. When the kept list is out of date the
 * visitor is given it as it is, and the new one is made after their page has gone out, by one
 * process: whoever takes the mark that says "current". So a list may be old, and holds ids and counts
 * only: the page reads the rows again, through its own rules.
 *
 * `marketing.wall_cache_seconds` is how long a list is current; 0 (the test default) keeps none.
 */
final class KeptList
{
    /** How old a list may be before a visitor waits for a new one instead. */
    private const KEPT_SECONDS = 86400;

    /** @param  \Closure(): array<string, mixed>  $make */
    public static function read(string $key, \Closure $make): array
    {
        $seconds = (int) config('marketing.wall_cache_seconds');

        if ($seconds <= 0) {
            return $make();
        }

        $kept = Cache::many([$key, self::list($key)]);

        if (! is_array($kept[self::list($key)])) {
            Cache::put($key, true, $seconds);

            return self::keep($key, $make);
        }

        if (! $kept[$key]) {
            // The mark is taken BEFORE the list is made: a save in the meantime takes it away again,
            // and the list, which may lack that save, is made once more for the next visitor.
            defer(fn () => Cache::add($key, true, $seconds) && self::keep($key, $make));
        }

        return $kept[self::list($key)];
    }

    /** The list may lack something by now: the next visitor still gets it, and has a new one made. */
    public static function outdate(string $key): void
    {
        Cache::forget($key);
    }

    /** The next visitor sees a new list, and waits for it. */
    public static function forget(string $key): void
    {
        Cache::forget($key);
        Cache::forget(self::list($key));
    }

    private static function keep(string $key, \Closure $make): array
    {
        $list = $make();
        Cache::put(self::list($key), $list, self::KEPT_SECONDS);

        return $list;
    }

    private static function list(string $key): string
    {
        return $key.'.list';
    }
}
