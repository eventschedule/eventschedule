<?php

namespace App\Actions\VendorMaps;

use App\Models\VendorMap;
use Illuminate\Support\Facades\DB;

/** A day called off by mistake, or the rain stopped: the market is on that day again. */
final class ReopenMarketDay
{
    public function handle(VendorMap $map, string $date): void
    {
        // Under the map's lock, as CancelMarketDay: both lists are written whole.
        DB::transaction(function () use ($map, $date) {
            $map = VendorMap::whereKey($map->id)->lockForUpdate()->first();
            $event = $map?->event;

            if (! $event) {
                return;
            }

            if ($event->days_of_week) {
                $event->recurring_exclude_dates = array_values(array_diff((array) ($event->recurring_exclude_dates ?? []), [$date]));
                $event->save();
            }

            $cancelled = (array) ($map->cancelled_days ?? []);
            unset($cancelled[$date]);
            $map->forceFill(['cancelled_days' => $cancelled])->save();
        });
    }
}
