<?php

namespace App\Actions\Calendars;

use App\Models\CalendarExposureReview;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\CalendarExposureWatch;
use App\Services\Calendars\CalendarPrivacy;
use App\Services\Venues\MeetingLinkVenues;

/**
 * The operator's first step with a schedule a sync made into somebody's private calendar: what is
 * public of it goes to drafts (never an event people hold a ticket to), and the venues made out of
 * meeting links go.
 */
final class HidePrivateCalendar
{
    /** @return array{hidden: int, kept: int, venues: int} what this press did */
    public function handle(Role $role, int $byUserId): array
    {
        $done = ['hidden' => 0, 'kept' => 0, 'venues' => 0];
        $events = CalendarExposureWatch::eventsFor($role, true);

        foreach ($events as $item) {
            $reason = CalendarPrivacy::holdReason($item['findings']) ?? CalendarPrivacy::HOLD_MEETING_DETAILS;
            $done[CalendarArrival::hide($item['event'], $role, $reason, $byUserId) ? 'hidden' : 'kept']++;
        }

        foreach (MeetingLinkVenues::among($events->pluck('event')) as $venue) {
            if (MeetingLinkVenues::takeDown($venue, $byUserId)) {
                $done['venues']++;
            }
        }

        // Added to what earlier presses hid, until it is put back: the owner's mail says how many.
        $review = CalendarExposureReview::firstOrCreate(['role_id' => $role->id]);
        CalendarExposureReview::whereKey($review->id)->incrementEach(['hidden_count' => $done['hidden'], 'venue_count' => $done['venues']], [
            'hidden_at' => now(),
            'hidden_by' => $byUserId,
            'kept_count' => $done['kept'],
        ]);
        CalendarExposureWatch::flushCount();

        AuditService::log(AuditService::ADMIN_CALENDAR_PRIVACY_HIDE, $byUserId, 'App\\Models\\Role', $role->id, null,
            $done, "Hid {$done['hidden']} events of {$role->subdomain}");

        return $done;
    }
}
