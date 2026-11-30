<?php

namespace App\View\ScheduleAdmin;

use App\Models\Role;
use App\Models\VendorMap;
use App\Models\VendorMapOccupant;

/**
 * The Vendor map tab's count: the vendors waiting for an answer. A page view-model of the schedule
 * admin page (RoleAdminController::viewAdmin(), role/show-admin).
 */
final class VendorMapCount
{
    public function load(Role $role): array
    {
        // The Vendor map tab's count: the vendors waiting for an answer, on a venue that has a map.
        $vendorMapWaiting = null;
        if ($role->isVenue()) {
            $vendorMapId = VendorMap::where('role_id', $role->id)->value('id');
            if ($vendorMapId) {
                $vendorMapWaiting = VendorMapOccupant::where('vendor_map_id', $vendorMapId)->where('status', 'pending')->count();
            }
        }

        return ['vendorMapWaiting' => $vendorMapWaiting];
    }
}
