<?php

namespace App\Actions\VendorMaps;

use App\Models\VendorMap;
use App\Services\VendorMaps\VendorMapOccupancy;
use Illuminate\Support\Facades\DB;

/** "Cancel this market day": the date leaves the season, with its reason for the visitors. */
final class CancelMarketDay
{
    /** The reasons kept: some sixty market days, a year and more of a weekly market's. */
    private const KEPT = 60;

    /** @return bool false where the market is not on that day, and nothing was written */
    public function handle(VendorMap $map, string $date, string $reason): bool
    {
        // Read again under the map's lock: both lists are written whole, and two days called off at
        // once (two tabs, two editors) each wrote back the list without the other's.
        return DB::transaction(function () use ($map, $date, $reason) {
            $map = VendorMap::whereKey($map->id)->lockForUpdate()->first();
            $event = $map?->event;

            if (! $event || ! VendorMapOccupancy::isOpenOn($map, $date)) {
                return false;
            }

            if ($event->days_of_week) {
                $excluded = (array) ($event->recurring_exclude_dates ?? []);
                $excluded[] = $date;
                $event->recurring_exclude_dates = array_values(array_unique($excluded));
                $event->save();
            }
            // An event that is not weekly (one day, or an expo over several) is called off on the map
            // alone (VendorMapOccupancy::isOpenOn reads it): the event's own Cancel, with its mail to
            // ticket buyers, stays the organizer's, and a day called off here can be opened again.

            // Why, for the visitors' "No market today (rain)". Kept on the map: the event's
            // excluded dates are a plain list.
            $cancelled = (array) ($map->cancelled_days ?? []);
            $cancelled[$date] = $reason;
            ksort($cancelled);
            $map->forceFill(['cancelled_days' => array_slice($cancelled, -self::KEPT, null, true)])->save();

            return true;
        });
    }
}
