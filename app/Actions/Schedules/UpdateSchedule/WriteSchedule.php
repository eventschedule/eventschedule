<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\SaveSubSchedules;
use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Schedules\ScheduleFormFields;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The rows of a schedule save, all of them or none: the schedule's own and every list and table
 * beside it, in one transaction. Nothing in it may leave the machine or touch a stored file. Those
 * are asked before it (UpdateSchedule) or done after it (OutsideTheSave, and what the models' hooks
 * hand to AfterCommit), so the schedule's row is locked for as long as the database takes and no
 * longer, and a rollback takes everything back.
 *
 * The order of the locks: the events a renamed category moves, then the schedule's row, then what
 * hangs from it. A sale's settlement and a calendar sync lock an event and then the schedule its new
 * rows point to; the other way round, a rename and a sale would each wait for the other. The row is
 * locked outright before the first row that points to it is written, because each of those takes a
 * shared lock on it, and two saves holding one each could neither go on to write it.
 */
final class WriteSchedule
{
    /** A deadlock with somebody else's transaction is tried again, from the schedule as it was prepared. */
    private const ATTEMPTS = 3;

    public function __construct(
        private readonly RecordEventCategoryChanges $recordCategoryChanges,
        private readonly SaveCalendarSync $calendarSync,
        private readonly SaveGlossary $glossary,
        private readonly SaveTicketPresets $ticketPresets,
        private readonly SaveNewEventSettings $newEventSettings,
        private readonly SaveNotificationSettings $notifications,
        private readonly SaveSubSchedules $subSchedules,
        private readonly SaveGallery $gallery,
        private readonly SaveGuestPageSettings $guestPageSettings,
        private readonly LandingNotices $landing,
    ) {}

    /**
     * @param  Role  $prepared  filled and not saved; it is left as it is
     * @param  array<string, string>  $groupNames  the new sub-schedules' names, translated
     * @param  array{palette: string, colors: ?string, seed: ?int, motion: bool}|null  $aurora
     *
     * @throws Throwable when nothing was written, and only then
     */
    public function handle(UpdateScheduleInput $input, Role $prepared, StoredSchedule $stored, CalendarChanges $calendar, array $groupNames, ?array $aurora): WrittenSchedule
    {
        $written = null;
        $committed = false;

        try {
            DB::transaction(function () use ($input, $prepared, $stored, $calendar, $groupNames, $aurora, &$written, &$committed) {
                DB::afterCommit(function () use (&$committed) {
                    $committed = true;
                });

                $written = $this->write($input, clone $prepared, $stored, $calendar, $groupNames, $aurora);
            }, self::ATTEMPTS);
        } catch (Throwable $e) {
            // Something else that waited for the commit failed (a queue that is away). The rows are
            // stored, so the save has not failed.
            if (! $committed || ! $written) {
                throw $e;
            }

            report($e);
        }

        return $written;
    }

    private function write(UpdateScheduleInput $input, Role $role, StoredSchedule $stored, CalendarChanges $calendar, array $groupNames, ?array $aurora): WrittenSchedule
    {
        $renamedEventCount = $this->recordCategoryChanges->handle($input, $role, $stored->eventCategories);

        Role::whereKey($role->id)->lockForUpdate()->value('id');

        $this->calendarSync->write($input, $role, $calendar);

        $role->save();

        // Ahead of the sub-schedules, whose new names were translated by the glossary as it is stored here.
        $glossaryChanges = $this->glossary->handle($input, $role);

        $this->ticketPresets->handle($input, $role);
        $this->newEventSettings->handle($input, $role);

        // The member's own notification toggles, on their own row.
        $this->notifications->saveMembersOwn($input, $role);

        $this->subSchedules->handle($role, $input->groups, $input->groupsSubmitted, $groupNames);

        // After the group sync on purpose: a source can be filed under a sub-schedule created
        // in this same save, and role_sources.group_id is ON DELETE SET NULL, so running before
        // the delete above would hand back a group id that is about to disappear.
        $sourcesSubmitted = ScheduleFormFields::saveEventSources($role, $input->form);

        $gallery = $this->gallery->handle($input, $role);

        AuditService::log(AuditService::SCHEDULE_UPDATE, $input->user->id, 'Role', $role->id, null, null, $role->name);

        // The gallery's panel is built before the guest page settings, which can move the address it
        // links to.
        $galleryPanel = $this->landing->galleryPanel($role, $gallery);
        $venueMapWasOn = $this->guestPageSettings->handle($input, $role, $aurora);

        return new WrittenSchedule($role, $glossaryChanges, $renamedEventCount, $sourcesSubmitted, $gallery, $galleryPanel, $venueMapWasOn);
    }
}
