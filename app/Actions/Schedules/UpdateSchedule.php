<?php

namespace App\Actions\Schedules;

use App\Actions\Schedules\UpdateSchedule\ApplyAiImages;
use App\Actions\Schedules\UpdateSchedule\ApplyCustomBackground;
use App\Actions\Schedules\UpdateSchedule\CalendarChanges;
use App\Actions\Schedules\UpdateSchedule\FillSchedule;
use App\Actions\Schedules\UpdateSchedule\GlossaryNotSaved;
use App\Actions\Schedules\UpdateSchedule\LandingNotices;
use App\Actions\Schedules\UpdateSchedule\NormaliseEventCategories;
use App\Actions\Schedules\UpdateSchedule\OutsideTheSave;
use App\Actions\Schedules\UpdateSchedule\RecordEventCategoryChanges;
use App\Actions\Schedules\UpdateSchedule\RenameSchedule;
use App\Actions\Schedules\UpdateSchedule\SaveCalendarSync;
use App\Actions\Schedules\UpdateSchedule\SaveCuratorChoices;
use App\Actions\Schedules\UpdateSchedule\SaveCustomFields;
use App\Actions\Schedules\UpdateSchedule\SaveCustomLabels;
use App\Actions\Schedules\UpdateSchedule\SaveGlossary;
use App\Actions\Schedules\UpdateSchedule\SaveGuestPageSettings;
use App\Actions\Schedules\UpdateSchedule\SaveImportLists;
use App\Actions\Schedules\UpdateSchedule\SaveLinks;
use App\Actions\Schedules\UpdateSchedule\SaveLogoWallOrder;
use App\Actions\Schedules\UpdateSchedule\SaveMailSettings;
use App\Actions\Schedules\UpdateSchedule\SaveNotificationSettings;
use App\Actions\Schedules\UpdateSchedule\SaveSponsors;
use App\Actions\Schedules\UpdateSchedule\SaveUploadedImages;
use App\Actions\Schedules\UpdateSchedule\StoredSchedule;
use App\Actions\Schedules\UpdateSchedule\VerifyPhone;
use App\Actions\Schedules\UpdateSchedule\WriteSchedule;
use App\Actions\Schedules\UpdateSchedule\WrittenSchedule;
use App\Models\Role;
use App\Observers\RoleObserver;
use App\Services\Schedules\ScheduleFormFields;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Services\Storage\PendingFiles;
use Throwable;

/**
 * Save a schedule: from its settings form (RoleController::update()) and from the API
 * (ApiScheduleController::update(), S2.10), docs/REFACTOR_PLAN.md S2.3(b). Each door has authorised
 * the member and built the input through ScheduleSaveGuard.
 *
 * A save happens whole or not at all, in three parts, each a list of steps (classes under
 * Actions\Schedules\UpdateSchedule):
 *
 * - what can refuse it is asked (UpdateScheduleRefused) and the schedule is filled, in memory; what
 *   has to be asked outside is asked (the translator, Google for the address), and the new pictures
 *   are stored under names nothing knows yet;
 * - every row is written in one transaction (WriteSchedule);
 * - once that is committed, everything outside the database follows (OutsideTheSave): the pictures
 *   that were replaced, the calendars, the custom domain, the mail.
 *
 * So a step belongs to the first or the last part if it leaves the machine or touches a file, and to
 * the middle one if it writes a row. WholeScheduleSaveTest breaks the save at each of them.
 *
 * Everything it reads comes with the input (A3): who is saving and whether it is the demo
 * account, never auth(); each field it acts on as a typed field, null when the form did not
 * send it. What it still reads from $input->form is what fill() takes, the uploaded files, and
 * what Aurora, three ScheduleFormFields helpers and the picture and sponsor steps read.
 */
final class UpdateSchedule
{
    public function __construct(
        private readonly FillSchedule $fill,
        private readonly SaveLinks $links,
        private readonly SaveLogoWallOrder $logoWall,
        private readonly RenameSchedule $rename,
        private readonly ApplyCustomBackground $customBackground,
        private readonly SaveImportLists $importLists,
        private readonly SaveCustomFields $customFields,
        private readonly SaveCustomLabels $customLabels,
        private readonly SaveCuratorChoices $curatorChoices,
        private readonly VerifyPhone $phone,
        private readonly SaveMailSettings $mailSettings,
        private readonly NormaliseEventCategories $normaliseCategories,
        private readonly SaveNotificationSettings $notifications,
        private readonly SaveCalendarSync $calendarSync,
        private readonly SaveUploadedImages $uploadedImages,
        private readonly ApplyAiImages $aiImages,
        private readonly SaveSponsors $sponsors,
        private readonly SaveGlossary $glossary,
        private readonly SaveSubSchedules $subSchedules,
        private readonly SaveGuestPageSettings $guestPageSettings,
        private readonly WriteSchedule $write,
        private readonly OutsideTheSave $outside,
        private readonly LandingNotices $landing,
    ) {}

    public function handle(UpdateScheduleInput $input): UpdateScheduleOutcome|UpdateScheduleRefused
    {
        $role = $input->role;
        $stored = StoredSchedule::read($role);

        if (ScheduleSaveGuard::mailServerMovedWithoutPassword($stored->emailSettings, $input->emailSettingsSent)) {
            return new UpdateScheduleRefused(['email_settings.password' => __('messages.email_settings_password_again')]);
        }

        // What this save does to the calendar syncs, read before fill() (CalendarChanges). Starting
        // to read a calendar in needs one the owner chose: with none, the sync read the account's
        // main calendar.
        $calendar = CalendarChanges::read($input, $role);
        if ($calendar->refusedField !== null) {
            return new UpdateScheduleRefused([$calendar->refusedField => __('messages.calendar_sync_choose_calendar')]);
        }

        if ($errors = $this->fillOrRefuse($input, $role, $calendar)) {
            return new UpdateScheduleRefused($errors);
        }

        ScheduleFormFields::applyImportFormFields($input->form, $role);
        ScheduleFormFields::applyBookingFormConfig($input->form, $role);
        $this->calendarSync->fill($input, $role, $calendar);
        $notices = $this->customFields->handle($input, $role, $stored->customFields);
        $this->customLabels->handle($input, $role, $stored->customLabels);
        $this->curatorChoices->handle($input, $role, $stored->curatorIds);
        $this->phone->handle($input, $role);
        $this->mailSettings->handle($input, $role, $stored->emailSettings);
        array_push($notices, ...$this->normaliseCategories->handle($input, $role, $input->eventCategories !== null, $stored->eventCategories));

        // The shared notification address and its toggles, onto the schedule before its save.
        $notificationEmailChanged = $this->notifications->fillSharedAddress($input, $role);

        $files = new PendingFiles;

        try {
            $errors = $this->uploadedImages->handle($input->form, $role, $files)
                ?? $this->sponsors->handle($input, $input->form, $role, $files);

            if ($errors) {
                $files->discard();

                return new UpdateScheduleRefused($errors);
            }

            [$aiImageRejected, $aiImages] = $this->aiImages->handle($input->form, $role, $files);

            $written = $this->write($input, $role, $stored, $calendar);
        } catch (Throwable $e) {
            // Nothing is stored, so nothing names the new pictures.
            $files->discard();

            if ($e instanceof GlossaryNotSaved) {
                report($e);

                return new UpdateScheduleRefused(['glossary' => __('messages.an_error_occurred')]);
            }

            throw $e;
        }

        $confirmation = $this->outside->handle($input, $written, $stored, $calendar, $files, $aiImages, $notificationEmailChanged);

        return $this->saved($input, $written, $stored, $calendar, $notices, $aiImageRejected, $confirmation);
    }

    /** The schedule filled from the form, and the steps of that which can refuse the save. */
    private function fillOrRefuse(UpdateScheduleInput $input, Role $role, CalendarChanges $calendar): ?array
    {
        $this->fill->handle($input, $role, $calendar);
        $this->links->handle($input, $role);
        $this->logoWall->handle($input, $role);

        if ($errors = $this->rename->handle($input, $role)) {
            return $errors;
        }

        $this->customBackground->handle($input, $role);

        return $this->importLists->handle($input, $role)
            ?? $this->uploadedImages->refusal($input->form, $role);
    }

    /**
     * What the rows need from outside, asked while nothing is locked, and then the rows. The
     * sub-schedules' new names are translated by the glossary as this save leaves it.
     */
    private function write(UpdateScheduleInput $input, Role $role, StoredSchedule $stored, CalendarChanges $calendar): WrittenSchedule
    {
        $groupNames = $this->subSchedules->translate($this->glossary->preview($input, $role), $input->groups);
        $aurora = $this->guestPageSettings->aurora($input, $role);
        RoleObserver::geocodeAhead($role);

        return $this->write->handle($input, $role, $stored, $calendar, $groupNames, $aurora);
    }

    /** What the page the save lands on is told (LandingNotices). */
    private function saved(UpdateScheduleInput $input, WrittenSchedule $written, StoredSchedule $stored, CalendarChanges $calendar, array $notices, bool $aiImageRejected, ?string $confirmation): UpdateScheduleOutcome
    {
        array_push($notices, ...RecordEventCategoryChanges::notices($written->renamedEventCount));

        $with = $written->galleryPanel
            + $this->landing->afterSettings($input, $written->role, $calendar, $written->venueMapWasOn, $stored->listAnimation);

        [$flashKey, $flashMessage] = $this->landing->flash($written->role, $aiImageRejected, $written->gallery, $confirmation, $written->renamedEventCount);

        return new UpdateScheduleOutcome($written->role, $with, $flashKey, $flashMessage, $notices);
    }
}
