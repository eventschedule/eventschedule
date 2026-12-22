<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Homepage event cache
    |--------------------------------------------------------------------------
    |
    | How long DiscoveryWalls::home() caches the events that stand on the
    | homepage ("Already in lights."). That query is five correlated subqueries, and picking
    | from its answer looks at the pictures, on the most-hit page on the site. It is invalidated
    | eagerly (Event's saved/deleted hooks call DiscoveryWalls::forget()), so the
    | TTL is only a backstop for the writes that go around Eloquent.
    |
    | Set to 0 to disable the cache entirely, which is what the test suite does: the `array`
    | store survives RefreshDatabase within a process, so a wall cached by one test would
    | otherwise render against the next test's wiped database.
    |
    | is_numeric() rather than the `?:` form used elsewhere in config/, because 0 is a MEANINGFUL
    | value here and `?:` would map it straight back to 600, breaking the pin phpunit.xml relies
    | on. A second argument to env() is wrong for the opposite reason: it never fires for a
    | present-but-empty var, and (int) '' is 0 - so a blank entry on a deployed app spec would
    | silently disable the cache and put five correlated subqueries on every origin hit of `/`.
    | is_numeric() is the only form that separates "unset or blank" from "deliberately zero":
    | null and '' fail it, '0' passes.
    |
    */

    'wall_cache_seconds' => is_numeric(env('MARKETING_WALL_CACHE_SECONDS'))
        ? (int) env('MARKETING_WALL_CACHE_SECONDS')
        : 600,

    /*
    |--------------------------------------------------------------------------
    | Flyers read on the homepage
    |--------------------------------------------------------------------------
    |
    | "Drop your flyer here" has an AI read the picture for somebody with no account yet, which
    | costs money each time. This is how many it reads in a day for everybody together
    | (App\Services\Events\FlyerReads, which also limits each visitor); after that the page takes the
    | flyer's colours as always and the visitor types the rest. 0 turns the reading off.
    |
    */

    'flyer_reads_per_day' => is_numeric(env('MARKETING_FLYER_READS_PER_DAY'))
        ? (int) env('MARKETING_FLYER_READS_PER_DAY')
        : 300,

];
