<?php

namespace App\Actions\Calendars;

use App\Models\CalendarExposureReview;
use App\Models\CalendarImportHold;
use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\CalendarExposureWatch;

/**
 * Undoes HidePrivateCalendar for the events the operator hid and the owner has not decided about.
 * A venue taken down stays down.
 */
final class PutBackPrivateCalendar
{
    /** @return int how many events are public again */
    public function handle(Role $role, int $byUserId): int
    {
        $restored = 0;

        foreach (CalendarImportHold::where('role_id', $role->id)->whereNotNull('held_by')->whereNull('decided_at')->get() as $hold) {
            $event = Event::find($hold->event_id);
            if ($event && CalendarArrival::restore($event, $hold, $hold->held_by)) {
                $restored++;
            }
        }

        CalendarExposureReview::where('role_id', $role->id)->update([
            'hidden_at' => null, 'hidden_by' => null, 'hidden_count' => 0, 'kept_count' => 0, 'updated_at' => now(),
        ]);
        CalendarExposureWatch::flushCount();

        AuditService::log(AuditService::ADMIN_CALENDAR_PRIVACY_PUT_BACK, $byUserId, 'App\\Models\\Role', $role->id, null,
            ['restored' => $restored], "Put back {$restored} events of {$role->subdomain}");

        return $restored;
    }
}
