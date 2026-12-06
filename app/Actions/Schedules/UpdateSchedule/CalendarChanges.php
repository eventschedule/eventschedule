<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Models\RoleUser;
use App\Services\Calendars\CalendarArrival;
use App\Services\Schedules\ScheduleCalendars;
use App\Services\Schedules\ScheduleCalendarSync;

/**
 * What a schedule save is about to do to its calendar syncs, read once before fill() replaces
 * the posted fields: for Google and Outlook, whether the owner's controls were on the form, the
 * stored and the new direction and calendar, and whether this save starts reading a calendar in;
 * and which calendar, if any, the Schedule tab is told it now reads from. The writes come after
 * the schedule is filled (UpdateSchedule), and the stored values here are what they compare with.
 */
final readonly class CalendarChanges
{
    public function __construct(
        public bool $googleSubmitted,
        public mixed $oldSyncDirection,
        public mixed $newSyncDirection,
        public ?RoleUser $ownerPivot,
        public mixed $oldCalendarId,
        public mixed $newCalendarId,
        public bool $googleStartsReading,
        public bool $microsoftSubmitted,
        public mixed $oldMicrosoftSyncDirection,
        public mixed $oldMicrosoftCalendarId,
        public mixed $newMicrosoftCalendarId,
        public bool $microsoftStartsReading,
        /** The calendar field a save must be refused on (it starts reading with no calendar chosen), or null. */
        public ?string $refusedField,
        public ?string $readingStarted,
    ) {}

    public static function read(UpdateScheduleInput $input, Role $role): self
    {
        // Handle sync_direction and calendar changes and webhook management.
        //
        // The schedule-level Google controls render only for the connected owner, beside a hidden
        // marker. Without that marker, or from anyone but the owner, this save must leave them
        // alone: an absent select used to read as "calendar cleared", which nulled the owner's
        // pivot, and ScheduleCalendars::getGoogleCalendarId() then fell back to 'primary' - so the standing
        // sync started pulling the owner's main calendar onto the public schedule.
        $googleSubmitted = $input->googleIntegrationSubmitted && $input->isOwner;
        $oldSyncDirection = $role->sync_direction;
        $newSyncDirection = $googleSubmitted
            ? ScheduleCalendarSync::googleDirectionFor($input->user, $input->syncDirection)
            : $oldSyncDirection;
        $ownerPivot = RoleUser::where('role_id', $role->id)->where('user_id', $role->user_id)->first();
        $oldCalendarId = $ownerPivot?->google_calendar_id;
        // An empty select is its placeholder or a list that had not loaded yet (the options
        // arrive by fetch after the page renders), never a choice, so it cannot clear the id.
        $newCalendarId = $googleSubmitted && $input->googleCalendarId !== null
            ? $input->googleCalendarId
            : $oldCalendarId;

        // Outlook / Microsoft sync direction + calendar changes. The new direction is read from
        // the model AFTER fill() (below), not the raw request, so a hand-crafted POST that sets
        // the marker but omits the direction radio can't spuriously null it and tear the sub down.
        //
        // Held to the owner and to a calendar that was really chosen, as Google's are above: the
        // select is empty until its list arrives (and after a failed load), so a save made in
        // that moment cleared the owner's calendar, and the marker posted by any other member
        // set it.
        $microsoftSubmitted = $input->microsoftIntegrationSubmitted && $input->isOwner;
        $oldMicrosoftSyncDirection = $role->microsoft_sync_direction;
        $oldMicrosoftCalendarId = $ownerPivot?->microsoft_calendar_id;
        $newMicrosoftCalendarId = $microsoftSubmitted && $input->microsoftCalendarId !== null
            ? $input->microsoftCalendarId
            : $oldMicrosoftCalendarId;

        $googleStartsReading = self::startsReading($oldSyncDirection, $newSyncDirection);
        $microsoftStartsReading = self::startsReading($oldMicrosoftSyncDirection, $input->microsoftSyncDirection);

        $refusedField = match (true) {
            $googleSubmitted && $googleStartsReading && ! $newCalendarId => 'google_calendar_id',
            $microsoftSubmitted && $microsoftStartsReading && ! $newMicrosoftCalendarId => 'microsoft_calendar_id',
            default => null,
        };

        // Said on the Schedule tab this save lands on: where the events will turn up, as drafts.
        // Only for a save that goes on, as it was asked only after the refusals above.
        $readingStarted = $refusedField !== null ? null : match (true) {
            $googleSubmitted && $googleStartsReading => CalendarArrival::GOOGLE,
            $microsoftSubmitted && $microsoftStartsReading => CalendarArrival::MICROSOFT,
            $input->isOwner && self::startsReading($role->caldav_sync_direction, $input->caldavSyncDirectionSent ? $input->caldavSyncDirection : $role->caldav_sync_direction) && (new ScheduleCalendars($role))->hasCalDAVSettings() => CalendarArrival::CALDAV,
            default => null,
        };

        return new self(
            googleSubmitted: $googleSubmitted,
            oldSyncDirection: $oldSyncDirection,
            newSyncDirection: $newSyncDirection,
            ownerPivot: $ownerPivot,
            oldCalendarId: $oldCalendarId,
            newCalendarId: $newCalendarId,
            googleStartsReading: $googleStartsReading,
            microsoftSubmitted: $microsoftSubmitted,
            oldMicrosoftSyncDirection: $oldMicrosoftSyncDirection,
            oldMicrosoftCalendarId: $oldMicrosoftCalendarId,
            newMicrosoftCalendarId: $newMicrosoftCalendarId,
            microsoftStartsReading: $microsoftStartsReading,
            refusedField: $refusedField,
            readingStarted: $readingStarted,
        );
    }

    /**
     * Starting to read a calendar needs one the owner chose. With none, the sync read the
     * account's main calendar (Google's 'primary', Outlook's default), which is how one schedule
     * published somebody's whole work calendar. A sync already reading is left as it is; the
     * row's main-calendar notice speaks to it.
     */
    private static function startsReading(mixed $old, mixed $new): bool
    {
        return in_array($new, ['from', 'both'], true) && ! in_array($old, ['from', 'both'], true);
    }
}
