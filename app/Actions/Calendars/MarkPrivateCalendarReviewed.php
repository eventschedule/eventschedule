<?php

namespace App\Actions\Calendars;

use App\Models\CalendarExposureReview;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalendarExposureWatch;

/**
 * The operator is done with a schedule: it is listed again only for a match newer than this.
 */
final class MarkPrivateCalendarReviewed
{
    public function handle(Role $role, int $byUserId): void
    {
        CalendarExposureReview::updateOrCreate(['role_id' => $role->id], [
            'reviewed_at' => now(),
            'reviewed_by' => $byUserId,
        ]);
        CalendarExposureWatch::flushCount();

        AuditService::log(AuditService::ADMIN_CALENDAR_PRIVACY_REVIEWED, $byUserId, 'App\\Models\\Role', $role->id, null, null,
            "Marked {$role->subdomain} reviewed");
    }
}
