<?php

namespace App\Actions\Calendars;

use App\Jobs\SendQueuedEmail;
use App\Models\CalendarExposureReview;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalendarPrivacyNotice;

/**
 * Mails a schedule's owner that a sync made it into their private calendar, and what was done about
 * it. Once a week at most.
 */
final class TellOwnerOfPrivateCalendar
{
    /** Days before the owner may be emailed again. */
    public const COOLDOWN_DAYS = 7;

    /** @return bool false when they were told less than a week ago */
    public function handle(Role $role, int $byUserId): bool
    {
        // Claimed in one statement, so a double press sends one mail.
        CalendarExposureReview::firstOrCreate(['role_id' => $role->id]);
        $claimed = CalendarExposureReview::where('role_id', $role->id)
            ->where(fn ($q) => $q->whereNull('emailed_at')->orWhere('emailed_at', '<', now()->subDays(self::COOLDOWN_DAYS)))
            ->update(['emailed_at' => now(), 'emailed_by' => $byUserId, 'updated_at' => now()]);

        if (! $claimed) {
            return false;
        }

        $mail = CalendarPrivacyNotice::mail($role);
        CalendarExposureReview::where('role_id', $role->id)->update(['emailed_kinds' => json_encode($mail->kinds)]);

        // A null schedule id: this is the platform writing, never through the schedule's own SMTP.
        SendQueuedEmail::dispatch($mail, $role->user->email, null, CalendarPrivacyNotice::locale($role));

        AuditService::log(AuditService::ADMIN_CALENDAR_PRIVACY_EMAIL, $byUserId, 'App\\Models\\Role', $role->id, null,
            ['kinds' => $mail->kinds, 'hidden' => $mail->hidden, 'paused' => $mail->paused], "Told the owner of {$role->subdomain}");

        return true;
    }
}
