<?php

namespace App\Actions\VendorMaps;

use App\Models\Event;
use App\Models\VendorMap;
use App\Services\VendorMaps\VendorMapLayouts;
use Illuminate\Support\Facades\DB;

/** The map's kind, the event it serves, on or off. */
final class UpdateVendorMapSettings
{
    public function handle(VendorMap $map, VendorMapSettingsInput $input): void
    {
        DB::transaction(function () use ($map, $input) {
            $map = VendorMap::whereKey($map->id)->lockForUpdate()->first();

            if ($input->sendsEvent) {
                if ($input->event && (int) $input->event->id !== (int) $map->event_id) {
                    $this->leaveTheLastEvent($map, $input->event, $input->clearVendors);
                }
                $map->event_id = $input->event?->id;
            }
            if ($input->kind !== null) {
                $map->kind = $input->kind;
            }
            if ($input->enabled !== null) {
                $map->enabled = $input->enabled;
            }
            $map->save();
        });
    }

    private function leaveTheLastEvent(VendorMap $map, Event $event, bool $clearVendors): void
    {
        if ($clearVendors) {
            VendorMapLayouts::clearVendors($map);
        }

        // A day called off stays only where the new event is on that day: the last event's would
        // open the shoppers' map on a closed day that is not this one's.
        if ($map->cancelled_days) {
            $tz = $event->scheduleTimezone();
            $kept = array_filter((array) $map->cancelled_days, fn ($date) => $event->matchesDate($date, $tz), ARRAY_FILTER_USE_KEY);
            $map->cancelled_days = $kept ?: null;
        }
    }
}
