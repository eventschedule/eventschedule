<?php

namespace App\Actions\Calendars;

use App\Models\CalendarExposureReview;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalendarArrival;

/**
 * Undoes PauseCalendarReading, for the calendars the owner has not chosen a direction for since.
 */
final class ResumeCalendarReading
{
    /** @return list<string> the calendars it reads again */
    public function handle(Role $role, int $byUserId): array
    {
        $resumed = CalendarArrival::resumeReading($role, 'admin');

        CalendarExposureReview::where('role_id', $role->id)->update(['paused_at' => null, 'paused_by' => null, 'updated_at' => now()]);

        AuditService::log(AuditService::ADMIN_CALENDAR_PRIVACY_RESUME, $byUserId, 'App\\Models\\Role', $role->id, null,
            ['providers' => $resumed], "Resumed calendar reading for {$role->subdomain}");

        return $resumed;
    }
}
