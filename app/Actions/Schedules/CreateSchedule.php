<?php

namespace App\Actions\Schedules;

use App\Models\Group;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Queries\Schedules\ListingTargets;
use App\Services\Admin\AuditService;
use App\Services\Ai\Translator;
use App\Services\Dashboard\SetupGuide;
use App\Services\Events\FlyerPage;
use App\Services\GuestPages\Aurora;
use App\Services\GuestPages\PageDesign;
use App\Services\Outbound\SafeFetch;
use App\Services\Plans\GrantedNewSchedules;
use App\Services\Schedules\ScheduleCalendarSync;
use App\Services\Schedules\ScheduleFormFields;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Services\Schedules\Subdomains;
use App\Services\Storage\StoredFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A person makes a schedule they will own, for the two doors that do: the new-schedule page
 * (RoleController::store()) and the API (ApiScheduleController::store()). Each door has validated
 * what it was sent; this is the rest of what the form's store() did, its blocks verbatim, in its
 * order: the hosted limit of 50, the fill and the sections that set the row before it is saved,
 * the save, the owner, the audit row, the onboarding, the calendars, the sub-schedules, the
 * default schedule, the pictures (a refused one stops after the save, as it always has), Aurora,
 * and the verification mail last, once the schedule is whole.
 *
 * What the doors did differently is in CreateScheduleInput, each a field the door sets: the API
 * gives only the fields it accepts, with its defaults filled in at the door (the account's
 * timezone and language, on hosted the account's address, a random gradient and Aurora), so none
 * of the page's own sections runs for it; it is not onboarding (no claimed name from the
 * account, no pending choice cleared, no setup guide); its Aurora is picked at the door
 * ($auroraStart) where the page posts its own; and while testing its schedule starts on Free
 * ($enterpriseWhileTesting). The page's answer (where it goes next) stays at its door.
 */
final class CreateSchedule
{
    public function handle(CreateScheduleInput $input): Role|CreateScheduleRefused
    {
        $request = $input->form;
        $user = $input->user;

        if (config('app.hosted') && $user->owner()->count() >= 50) {
            return new CreateScheduleRefused(CreateScheduleRefused::SCHEDULE_LIMIT);
        }

        $firstSchedule = ! $user->owner()->exists();

        $role = $this->build($input, $firstSchedule);
        if ($role instanceof CreateScheduleRefused) {
            return $role;
        }

        $role->save();

        // Attach owner with calendar ID before handling sync
        $user->roles()->attach($role->id, [
            'created_at' => now(),
            'level' => 'owner',
            'google_calendar_id' => $request->input('google_calendar_id'),
            'microsoft_calendar_id' => $request->input('microsoft_calendar_id'),
        ]);

        AuditService::log(AuditService::SCHEDULE_CREATE, $user->id, 'Role', $role->id, null, null, $role->name);

        $this->finishOnboarding($input, $role, $firstSchedule);
        $this->connectCalendars($input, $role);
        $this->saveGroups($request, $role);

        if (! $user->default_role_id) {
            $user->default_role_id = $role->id;
            $user->save();
        }

        $errors = $this->storeUploads($request, $role);
        if ($errors) {
            return new CreateScheduleRefused(CreateScheduleRefused::INVALID_PICTURE, $errors, afterSave: true);
        }

        // Aurora's own settings, which live beside the schedule (aurora_settings) and need its id.
        // The first-schedule form posts a random palette and arrangement as hidden fields
        // (role/partials/create-form); the full form posts what its Background row shows.
        if ($request->boolean('aurora_submitted')) {
            Aurora::saveFromRequest($role, $request);
        } elseif ($input->auroraStart) {
            Aurora::saveSettings($role, $input->auroraStart['palette'], null, $input->auroraStart['seed'], true);
        }

        // The page's design and its style, beside the schedule too (guest_page_settings): the first-schedule form
        // carries the ones its owner was shown on the homepage. The defaults are not written: they are
        // what a schedule with no row has.
        GuestPageSetting::store($role, array_diff_assoc(array_filter([
            'page_design' => PageDesign::exists($request->input('page_design')) ? $request->input('page_design') : null,
            'page_mode' => in_array($request->input('page_mode'), GuestPageSetting::MODES, true) ? $request->input('page_mode') : null,
        ]), GuestPageSetting::DEFAULTS));

        if (! $role->email_verified_at) {
            $role->sendEmailVerificationNotification();
        }

        return $role;
    }

    /** The row as it is saved: the fill, the sections that set it, its address, owner and verification. */
    private function build(CreateScheduleInput $input, bool $firstSchedule): Role|CreateScheduleRefused
    {
        $request = $input->form;
        $user = $input->user;

        $role = new Role;
        // Not the columns only the server writes: see SERVER_OWNED_FIELDS. Nor two lists that are
        // fillable and that update() rebuilds for itself. No form posts sponsor_logos: a file name
        // stored from the request is deleted as an orphan the next time the schedule is saved or
        // removed, and it can be the name of another schedule's logo. The default curators are
        // held, below, to the ones the picker offered the person making the schedule.
        // A custom domain is set on the schedule's own form, where the plan and the address are checked.
        $role->fill($request->except([...ScheduleSaveGuard::SERVER_OWNED_FIELDS, 'sponsor_logos', 'default_curator_ids', 'custom_domain', 'custom_domain_mode']));
        ScheduleFormFields::applyListWording($role, $request);
        // sync_direction is fillable: hold it to what the person's Google connection may do.
        $role->sync_direction = ScheduleCalendarSync::googleDirectionFor($user, $request->input('sync_direction'));

        // The "offer a second language" toggle maps onto the target column: when it is off (or the
        // submitted target is blank), the target equals the authored language = "no translation".
        // Mirrors update(); without it the create form's <select> submits a bogus first option.
        // Fall back to 'en' so a request that also omits language_code can't null this NOT NULL column.
        if ($input->translationEnabled !== null && (! $input->translationEnabled || ! $role->translation_language_code)) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }

        $role->subdomain = Subdomains::generateSubdomain($request->name);

        // The address the homepage's claim box promised ("blue-room.eventschedule.com"), while the
        // name still spells it. generateSubdomain() hands out the shortest free prefix, so "Blue
        // Room" would get "blue" - not what the visitor typed. Compared as slugs, not as the exact
        // prefill: create() can only guess the casing and punctuation ("Dj Mc", "Oreillys Bar"),
        // and fixing that ("DJ MC", "O'Reilly's Bar") is the likeliest edit anyone makes - it must
        // not cost them the address, while a real rename ("Green Hall") does drop the claim. A
        // claim that is taken, reserved or too short keeps the generated one.
        //
        // The copy kept on the account (users.pending_schedule_name) stands in when the session one
        // is gone, but only for a FIRST schedule, checked here before the owner pivot below exists.
        // The session copy is safe without that check because create() drops it for an existing
        // owner; the column is not dropped until a first schedule is saved, so without the guard a
        // second schedule that happened to share the name would inherit the address.
        $claimed = $input->signupScheduleName ?? ($input->onboarding && $firstSchedule ? $user->pending_schedule_name : null);
        if (is_string($claimed)
            && in_array($claimed, [Str::slug((string) $request->name), FlyerPage::slugOf((string) $request->name)], true)
            && Subdomains::isCleanSubdomain($claimed)
            && ! Role::where('subdomain', $claimed)->exists()) {
            $role->subdomain = $claimed;
        }

        $role->user_id = $user->id;

        if (! config('app.hosted')) {
            $role->email_verified_at = now();
            if ($role->phone) {
                $role->phone_verified_at = now();
            }
        } elseif ($role->email == $user->email) {
            $role->email_verified_at = $user->email_verified_at;
        }

        if (config('app.hosted') && $role->phone && $user->phone === $role->phone && $user->hasVerifiedPhone()) {
            $role->phone_verified_at = now();
        }

        // As in update(): "Custom" is an empty select with two colours beside it, and the short
        // form a first schedule is made on shows none of the three. It used to store ", ".
        if (! $request->background_colors && ($request->has('background_colors') || $request->has('custom_color1'))) {
            $role->background_colors = $request->custom_color1.', '.$request->custom_color2;
        }

        // The curators a new schedule sends its events to: only ones the picker offered this
        // person, and none for a curator schedule, as update() holds them. A posted id was stored
        // as it came, and every new event then went to that curator as a request.
        if ($request->has('default_curator_ids') && ! $role->isCurator()) {
            $offeredCuratorIds = (new ListingTargets($user))->allCurators()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $chosenCuratorIds = array_values(array_intersect(
                array_unique(array_filter(array_map('intval', (array) $request->input('default_curator_ids', [])))),
                $offeredCuratorIds
            ));
            $role->default_curator_ids = $chosenCuratorIds ?: null;
        }

        if ($request->has('import_urls') || $request->has('import_cities')) {
            $importConfig = $role->import_config;
            $importUrls = array_map('strtolower', array_filter(array_map('trim', $request->input('import_urls', []))));
            foreach ($importUrls as $importUrl) {
                if (! SafeFetch::isUrlSafe($importUrl)) {
                    return new CreateScheduleRefused(CreateScheduleRefused::INVALID_IMPORT_URL, ['import_urls' => __('messages.invalid_url')]);
                }
            }
            $importConfig['urls'] = $importUrls;
            $importConfig['cities'] = array_map('strtolower', array_filter(array_map('trim', $request->input('import_cities', []))));
            $role->import_config = $importConfig;
        }

        // The new-schedule page renders both of these sections too, so saving has to read them
        // here as well as in update() - the import toggles used to be dropped on create.
        ScheduleFormFields::applyImportFormFields($request, $role);
        ScheduleFormFields::applyBookingFormConfig($request, $role);

        if ($input->enterpriseWhileTesting && config('app.is_testing')) {
            $role->plan_type = 'enterprise';
            $role->plan_expires = '2099-01-01';
        }

        // An account a platform admin gave free new schedules: this one starts on that plan.
        GrantedNewSchedules::applyTo($role, $user);

        return $role;
    }

    /** The account's pending choice cleared, and a first own schedule starts the setup guide: the new-schedule page's alone. */
    private function finishOnboarding(CreateScheduleInput $input, Role $role, bool $firstSchedule): void
    {
        if (! $input->onboarding) {
            return;
        }

        $user = $input->user;

        // The schedule they were setting up now exists. Base query, so updated_at is untouched.
        if ($firstSchedule && ($user->pending_schedule_type || $user->pending_schedule_name)) {
            DB::table('users')->where('id', $user->id)->update([
                'pending_schedule_type' => null,
                'pending_schedule_name' => null,
            ]);
        }

        // A first own schedule saved here is what starts the setup guide, and the only thing
        // that does. Not in the guest-submit flow: that visitor came to send an event to
        // somebody else's schedule, and keeps the step band that flow has always shown.
        if ($firstSchedule && ! $input->pendingRequest) {
            SetupGuide::start($user, $role);
        }
    }

    /** The Google and Outlook calendars the page chose, set up for the new schedule. */
    private function connectCalendars(CreateScheduleInput $input, Role $role): void
    {
        $request = $input->form;

        // Handle sync direction and calendar setup for new role
        $syncDirection = ScheduleCalendarSync::googleDirectionFor($input->user, $request->input('sync_direction'));
        $calendarId = $request->input('google_calendar_id');
        if ($syncDirection || $calendarId) {
            ScheduleCalendarSync::handleSyncAndCalendarChanges($role, $syncDirection, null, $calendarId, null);
        }

        // Handle Outlook / Microsoft sync direction and calendar setup for new role
        $microsoftSyncDirection = $request->input('microsoft_sync_direction');
        $microsoftCalendarId = $request->input('microsoft_calendar_id');
        if ($microsoftSyncDirection || $microsoftCalendarId) {
            ScheduleCalendarSync::handleMicrosoftSyncAndCalendarChanges($role, $microsoftSyncDirection, null, $microsoftCalendarId, null);
        }
    }

    /** The sub-schedules the page listed, their English names translated where the schedule is not in English. */
    private function saveGroups(ScheduleForm $request, Role $role): void
    {
        // Save groups
        if ($request->has('groups')) {
            $groupsData = $request->input('groups', []);
            $groupNames = [];

            // Collect all group names for translation if needed
            foreach ($groupsData as $groupData) {
                if (! empty($groupData['name'])) {
                    $groupNames[] = $groupData['name'];
                }
            }

            // Translate names if role is not in English
            $translations = [];
            if (! empty($groupNames) && $role->language_code !== $role->translation_language_code) {
                try {
                    $translations = Translator::translateGroupNames($groupNames, $role->language_code, $role->translation_language_code);
                } catch (\Exception $e) {
                    \Log::error('Failed to translate group names: '.$e->getMessage());
                    // Continue without translations if API fails
                }
            }

            // Create groups with translations
            foreach ($groupsData as $groupData) {
                if (! empty($groupData['name'])) {
                    $groupCreateData = ['name' => $groupData['name']];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $groupCreateData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $groupCreateData['name_en'] = $translations[$groupData['name']];
                    }

                    // Prefers the English name, then the original, then romanizes - never "".
                    $groupCreateData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $groupCreateData['name_en'] ?? null
                    );

                    $role->groups()->create($groupCreateData);
                }
            }
        }
    }

    /**
     * The profile, header and background pictures uploaded with the page, stored on the schedule's
     * disk. Answers the field messages that refuse a picture, or null.
     *
     * @return array<string, string>|null
     */
    private function storeUploads(ScheduleForm $request, Role $role): ?array
    {
        if ($request->hasFile('profile_image')) {
            $file = $request->file('profile_image');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return ['profile_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp'];
            }

            StoredFiles::delete($role->getAttributes()['profile_image_url'] ?? null);

            $filename = strtolower('profile_'.Str::random(32).'.'.$extension);
            StoredFiles::store($file, $filename);

            $role->profile_image_url = $filename;

            $role->save();
        }

        if ($request->hasFile('header_image')) {
            $file = $request->file('header_image');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return ['header_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp'];
            }

            StoredFiles::delete($role->getAttributes()['header_image_url'] ?? null);

            $filename = strtolower('header_'.Str::random(32).'.'.$extension);
            StoredFiles::store($file, $filename);

            $role->header_image_url = $filename;

            $role->save();
        }

        if ($role->background == 'image' && $request->background_image) {
            $role->background_image = $request->background_image;
            $role->save();
        } elseif ($role->background == 'image' && $request->hasFile('background_image_url')) {
            $file = $request->file('background_image_url');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return ['background_image_url' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp'];
            }

            StoredFiles::delete($role->getAttributes()['background_image_url'] ?? null);

            $filename = strtolower('background_'.Str::random(32).'.'.$extension);
            StoredFiles::store($file, $filename);

            $role->background_image_url = $filename;

            $role->save();
        }

        return null;
    }
}
