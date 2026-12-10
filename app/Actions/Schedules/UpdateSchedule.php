<?php

namespace App\Actions\Schedules;

use App\Actions\Schedules\UpdateSchedule\ApplyAiImages;
use App\Actions\Schedules\UpdateSchedule\ApplyCustomBackground;
use App\Actions\Schedules\UpdateSchedule\CalendarChanges;
use App\Actions\Schedules\UpdateSchedule\FillSchedule;
use App\Actions\Schedules\UpdateSchedule\ForgetRenamedDomain;
use App\Actions\Schedules\UpdateSchedule\LandingNotices;
use App\Actions\Schedules\UpdateSchedule\NormaliseEventCategories;
use App\Actions\Schedules\UpdateSchedule\ProvisionCustomDomain;
use App\Actions\Schedules\UpdateSchedule\RecordEventCategoryChanges;
use App\Actions\Schedules\UpdateSchedule\RenameSchedule;
use App\Actions\Schedules\UpdateSchedule\SaveCalendarSync;
use App\Actions\Schedules\UpdateSchedule\SaveCuratorChoices;
use App\Actions\Schedules\UpdateSchedule\SaveCustomFields;
use App\Actions\Schedules\UpdateSchedule\SaveCustomLabels;
use App\Actions\Schedules\UpdateSchedule\SaveGallery;
use App\Actions\Schedules\UpdateSchedule\SaveGlossary;
use App\Actions\Schedules\UpdateSchedule\SaveGuestPageSettings;
use App\Actions\Schedules\UpdateSchedule\SaveImportLists;
use App\Actions\Schedules\UpdateSchedule\SaveLinks;
use App\Actions\Schedules\UpdateSchedule\SaveLogoWallOrder;
use App\Actions\Schedules\UpdateSchedule\SaveMailSettings;
use App\Actions\Schedules\UpdateSchedule\SaveNewEventSettings;
use App\Actions\Schedules\UpdateSchedule\SaveNotificationSettings;
use App\Actions\Schedules\UpdateSchedule\SaveSponsors;
use App\Actions\Schedules\UpdateSchedule\SaveSubSchedules;
use App\Actions\Schedules\UpdateSchedule\SaveTicketPresets;
use App\Actions\Schedules\UpdateSchedule\SaveUploadedImages;
use App\Actions\Schedules\UpdateSchedule\VerifyPhone;
use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Schedules\ScheduleFormFields;
use App\Services\Schedules\ScheduleSaveGuard;
use App\View\Schedules\ScheduleLook;
use Illuminate\Support\Facades\Cache;

/**
 * Save a schedule: from its settings form (RoleController::update()) and from the API
 * (ApiScheduleController::update(), S2.10), docs/REFACTOR_PLAN.md S2.3(b). Each door has authorised
 * the member and built the input through ScheduleSaveGuard; this is the save, as the list of its
 * steps (each a class under Actions\Schedules\UpdateSchedule) in the order it has always run: what
 * is read before anything is written and the refusals that come first, the fill and the steps that
 * change the schedule in memory (the calendar steps save as they go), the schedule's own save, the
 * lists and tables beside it, the pictures, which can still refuse after the rest is saved
 * (UpdateScheduleRefused::$afterSave), and what the page the save lands on is told.
 *
 * Everything it reads comes with the input (A3): who is saving and whether it is the demo
 * account, never auth(); each field it acts on as a typed field, null when the form did not
 * send it. What it still reads from $input->form is what fill() takes, the uploaded files, and
 * what Aurora, three ScheduleFormFields helpers and the picture and sponsor steps read.
 */
final class UpdateSchedule
{
    /** @var list<array{0: string, 1: mixed}> flashes a step asked for, in order; the door flashes them */
    private array $notices = [];

    /** The steps of the save, each a class of its own under Actions\Schedules\UpdateSchedule. */
    public function __construct(
        private readonly SaveGlossary $glossary,
        private readonly SaveTicketPresets $ticketPresets,
        private readonly SaveNewEventSettings $newEventSettings,
        private readonly SaveGuestPageSettings $guestPageSettings,
        private readonly SaveNotificationSettings $notifications,
        private readonly SaveCustomFields $customFields,
        private readonly SaveCustomLabels $customLabels,
        private readonly NormaliseEventCategories $normaliseCategories,
        private readonly RecordEventCategoryChanges $recordCategoryChanges,
        private readonly SaveSubSchedules $subSchedules,
        private readonly ProvisionCustomDomain $customDomain,
        private readonly SaveUploadedImages $uploadedImages,
        private readonly ApplyAiImages $aiImages,
        private readonly SaveSponsors $sponsors,
        private readonly SaveCalendarSync $calendarSync,
        private readonly FillSchedule $fill,
        private readonly SaveLinks $links,
        private readonly SaveLogoWallOrder $logoWall,
        private readonly RenameSchedule $rename,
        private readonly ApplyCustomBackground $customBackground,
        private readonly SaveImportLists $importLists,
        private readonly SaveCuratorChoices $curatorChoices,
        private readonly VerifyPhone $phone,
        private readonly SaveMailSettings $mailSettings,
        private readonly ForgetRenamedDomain $forgetRenamedDomain,
        private readonly SaveGallery $gallery,
        private readonly LandingNotices $landing,
    ) {}

    public function handle(UpdateScheduleInput $input): UpdateScheduleOutcome|UpdateScheduleRefused
    {
        $this->notices = [];
        $request = $input->form;
        $role = $input->role;

        // Track custom domain changes for DO API
        $oldCustomDomainMode = $role->custom_domain_mode;
        $oldCustomDomainHost = $role->custom_domain_host;
        $oldCustomDomainStatus = $role->custom_domain_status;

        $existingSettings = $role->getEmailSettings();

        // Asked here, before the calendar blocks below, which save as they go: a refusal after
        // them would leave a half-saved form behind.
        if (ScheduleSaveGuard::mailServerMovedWithoutPassword($existingSettings, $input->emailSettingsSent)) {
            return $this->refused(['email_settings.password' => __('messages.email_settings_password_again')]);
        }

        // What this save does to the calendar syncs, read before fill() (CalendarChanges). Starting
        // to read a calendar in needs one the owner chose: with none, the sync read the account's
        // main calendar.
        $calendar = CalendarChanges::read($input, $role);
        if ($calendar->refusedField !== null) {
            return $this->refused([$calendar->refusedField => __('messages.calendar_sync_choose_calendar')]);
        }

        // Capture old category state for rename detection.
        $oldEventCategories = $role->event_categories;
        $eventCategoriesSubmitted = $input->eventCategories !== null;

        // Compared after the save: picking a new event animation earns a "share it" card.
        $oldListAnimation = (new ScheduleLook($role))->listAnimation();

        // Read before the fill replaces them with what was posted.
        $storedCuratorIds = $role->default_curator_ids;
        // The same for the custom fields: further down, "is this field new?" and "have its
        // options changed?" are questions about what is SAVED. getOriginal() cannot answer
        // them there either, because a calendar-sync change saves the model on the way.
        $storedCustomFields = (array) $role->event_custom_fields;
        $storedCustomLabels = (array) $role->custom_labels;

        // The schedule filled from the form (FillSchedule).
        $this->fill->handle($input, $role, $calendar);

        $this->links->handle($input, $role);

        $this->logoWall->handle($input, $role);

        // The calendar syncs, from what was read before fill() (SaveCalendarSync).
        $this->calendarSync->handle($input, $role, $calendar);

        // Read before the rename, for the custom domain's cache after the save.
        $storedSubdomain = $role->getOriginal('subdomain');
        if ($errors = $this->rename->handle($input, $role)) {
            return $this->refused($errors);
        }

        $this->customBackground->handle($input, $role);

        if ($errors = $this->importLists->handle($input, $role)) {
            return $this->refused($errors);
        }

        ScheduleFormFields::applyImportFormFields($request, $role);
        ScheduleFormFields::applyBookingFormConfig($request, $role);

        array_push($this->notices, ...$this->customFields->handle($input, $role, $storedCustomFields));

        $this->customLabels->handle($input, $role, $storedCustomLabels);

        $this->curatorChoices->handle($input, $role, $storedCuratorIds);

        $this->phone->handle($input, $role);

        $this->mailSettings->handle($input, $role, $existingSettings);

        array_push($this->notices, ...$this->normaliseCategories->handle($input, $role, $eventCategoriesSubmitted, $oldEventCategories));

        // The shared notification address and its toggles, onto the schedule before its save.
        $notificationEmailChanged = $this->notifications->fillSharedAddress($input, $role);

        $role->save();

        // The translation glossary (SaveGlossary). A failure there must not stop the rest of this
        // save, which has already begun.
        if (! $this->glossary->handle($input, $role)) {
            $this->notices[] = ['error', __('messages.an_error_occurred')];
        }

        $this->forgetRenamedDomain->handle($role, $storedSubdomain, $oldCustomDomainHost);

        // The ticket presets (SaveTicketPresets), before the image checks below can return early.
        $this->ticketPresets->handle($input, $role);
        $this->newEventSettings->handle($input, $role);

        // A new shared address is sent its confirmation now, before the image checks below can
        // return early; the result is flashed at the end, in place of the success toast.
        $notificationEmailResult = $this->notifications->confirmSharedAddress($input, $role, $notificationEmailChanged);

        $renamedEventCount = $this->recordCategoryChanges->handle($input, $role, $eventCategoriesSubmitted, $oldEventCategories);
        array_push($this->notices, ...RecordEventCategoryChanges::notices($renamedEventCount));

        // The member's own notification toggles, on their own row.
        $this->notifications->saveMembersOwn($input, $role);

        if ($input->customDomainShown) {
            $this->customDomain->handle($role, $oldCustomDomainHost, $oldCustomDomainMode, $oldCustomDomainStatus);
        }

        $this->subSchedules->handle($input, $role);

        // After the group sync on purpose: a source can be filed under a sub-schedule created
        // in this same save, and role_sources.group_id is ON DELETE SET NULL, so running before
        // the delete above would hand back a group id that is about to disappear.
        ScheduleFormFields::saveEventSources($role, $request);

        if ($errors = $this->uploadedImages->handle($request, $role)) {
            return $this->refused($errors, withInput: false, afterSave: true);
        }

        $aiImageRejected = $this->aiImages->handle($request, $role);

        $this->sponsors->handle($input, $request, $role);

        $gallery = $this->gallery->handle($input, $role);

        AuditService::log(AuditService::SCHEDULE_UPDATE, $input->user->id, 'Role', $role->id, null, null, $role->name);

        // What the page the save lands on is told (LandingNotices): the gallery's panel is built
        // before the guest page settings, which can move the address it links to.
        $with = $this->landing->galleryPanel($role, $gallery);
        $venueMapWasOn = $this->guestPageSettings->handle($input, $role);
        $with += $this->landing->afterSettings($input, $role, $calendar, $venueMapWasOn, $oldListAnimation);

        [$flashKey, $flashMessage] = $this->landing->flash($role, $aiImageRejected, $gallery, $notificationEmailResult, $renamedEventCount);

        return $this->saved($role, $with, $flashKey, $flashMessage);
    }

    private function refused(array $errors, bool $withInput = true, bool $afterSave = false): UpdateScheduleRefused
    {
        return new UpdateScheduleRefused($errors, $withInput, $afterSave, $this->notices);
    }

    private function saved(Role $role, array $with, string $flashKey, mixed $flashMessage): UpdateScheduleOutcome
    {
        return new UpdateScheduleOutcome($role, $with, $flashKey, $flashMessage, $this->notices);
    }
}
