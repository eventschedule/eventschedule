<?php

namespace App\Actions\Schedules;

use App\Http\Requests\RoleUpdateRequest;
use App\Jobs\PlaceScheduleVenues;
use App\Jobs\RetranslateGlossaryTerms;
use App\Models\CustomDomainSetting;
use App\Models\Event;
use App\Models\Group;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\TicketReminderSetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CalendarArrival;
use App\Services\DigitalOceanService;
use App\Services\NotificationEmailService;
use App\Services\Schedules\ScheduleCalendarSync;
use App\Services\Schedules\ScheduleFormFields;
use App\Services\Schedules\ScheduleSaveGuard;
use App\Services\TicketPresets;
use App\Services\TranslationGlossary;
use App\Services\VenueMap;
use App\Utils\AiImageIssuance;
use App\Utils\Aurora;
use App\Utils\CustomFieldUtils;
use App\Utils\GalleryUtils;
use App\Utils\GeminiUtils;
use App\Utils\SponsorUtils;
use App\Utils\UrlUtils;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Save a schedule from its settings form (RoleController::update(), docs/REFACTOR_PLAN.md S2.3(b)).
 * The door has authorised the member and applied ScheduleSaveGuard; this is the save, in the order
 * it has always run: the refusals that come before anything is written, the calendar blocks that
 * save as they go, the schedule's own save, the lists and tables beside it, and the pictures, which
 * can still refuse after the rest is saved (UpdateScheduleRefused::$afterSave).
 *
 * Moved verbatim from the controller, so it still asks auth() and is_demo_mode() itself; the form's
 * fields are read from a ScheduleForm with the request's own semantics. Turning those into the
 * explicit fields of UpdateScheduleInput is the next step (A3).
 */
final class UpdateSchedule
{
    /** @var list<array{0: string, 1: mixed}> flashes a step asked for, in order; the door flashes them */
    private array $notices = [];

    public function handle(UpdateScheduleInput $input): UpdateScheduleOutcome|UpdateScheduleRefused
    {
        $this->notices = [];
        $request = $input->form;
        $role = $input->role;
        $isOwner = $input->isOwner;

        // Track custom domain changes for DO API
        $oldCustomDomain = $role->custom_domain;
        $oldCustomDomainMode = $role->custom_domain_mode;
        $oldCustomDomainHost = $role->custom_domain_host;
        $oldCustomDomainStatus = $role->custom_domain_status;

        $existingSettings = $role->getEmailSettings();

        // Asked here, before the calendar blocks below, which save as they go: a refusal after
        // them would leave a half-saved form behind.
        if (ScheduleSaveGuard::mailServerMovedWithoutPassword($existingSettings, (array) $request->input('email_settings', []))) {
            return $this->refused(['email_settings.password' => __('messages.email_settings_password_again')]);
        }

        // Handle sync_direction and calendar changes and webhook management.
        //
        // The schedule-level Google controls render only for the connected owner, beside a hidden
        // marker. Without that marker, or from anyone but the owner, this save must leave them
        // alone: an absent select used to read as "calendar cleared", which nulled the owner's
        // pivot, and Role::getGoogleCalendarId() then fell back to 'primary' - so the standing
        // sync started pulling the owner's main calendar onto the public schedule.
        $googleSubmitted = $request->has('google_integration_submitted') && $isOwner;
        $oldSyncDirection = $role->sync_direction;
        $newSyncDirection = $googleSubmitted
            ? ScheduleCalendarSync::googleDirectionFor($input->user, $request->input('sync_direction'))
            : $oldSyncDirection;
        $ownerPivot = RoleUser::where('role_id', $role->id)->where('user_id', $role->user_id)->first();
        $oldCalendarId = $ownerPivot?->google_calendar_id;
        // An empty select is its placeholder or a list that had not loaded yet (the options
        // arrive by fetch after the page renders), never a choice, so it cannot clear the id.
        $newCalendarId = $googleSubmitted && $request->filled('google_calendar_id')
            ? $request->input('google_calendar_id')
            : $oldCalendarId;

        // Outlook / Microsoft sync direction + calendar changes. The new direction is read from
        // the model AFTER fill() (below), not the raw request, so a hand-crafted POST that sets
        // the marker but omits the direction radio can't spuriously null it and tear the sub down.
        //
        // Held to the owner and to a calendar that was really chosen, as Google's are above: the
        // select is empty until its list arrives (and after a failed load), so a save made in
        // that moment cleared the owner's calendar, and the marker posted by any other member
        // set it.
        $microsoftSubmitted = $request->has('microsoft_integration_submitted') && $isOwner;
        $oldMicrosoftSyncDirection = $role->microsoft_sync_direction;
        $oldMicrosoftCalendarId = $ownerPivot?->microsoft_calendar_id;
        $newMicrosoftCalendarId = $microsoftSubmitted && $request->filled('microsoft_calendar_id')
            ? $request->input('microsoft_calendar_id')
            : $oldMicrosoftCalendarId;

        // Starting to read a calendar needs one the owner chose. With none, the sync read the
        // account's main calendar (Google's 'primary', Outlook's default), which is how one
        // schedule published somebody's whole work calendar. A sync already reading is left as
        // it is; the row's main-calendar notice speaks to it.
        $startsReading = fn ($old, $new) => in_array($new, ['from', 'both'], true) && ! in_array($old, ['from', 'both'], true);
        if ($googleSubmitted && $startsReading($oldSyncDirection, $newSyncDirection) && ! $newCalendarId) {
            return $this->refused(['google_calendar_id' => __('messages.calendar_sync_choose_calendar')]);
        }
        if ($microsoftSubmitted && $startsReading($oldMicrosoftSyncDirection, $request->input('microsoft_sync_direction')) && ! $newMicrosoftCalendarId) {
            return $this->refused(['microsoft_calendar_id' => __('messages.calendar_sync_choose_calendar')]);
        }
        // Said on the Schedule tab this save lands on: where the events will turn up, as drafts.
        $readingStarted = match (true) {
            $googleSubmitted && $startsReading($oldSyncDirection, $newSyncDirection) => CalendarArrival::GOOGLE,
            $microsoftSubmitted && $startsReading($oldMicrosoftSyncDirection, $request->input('microsoft_sync_direction')) => CalendarArrival::MICROSOFT,
            $isOwner && $startsReading($role->caldav_sync_direction, $request->input('caldav_sync_direction', $role->caldav_sync_direction)) && $role->hasCalDAVSettings() => CalendarArrival::CALDAV,
            default => null,
        };

        // Capture old category state for rename detection.
        $oldEventCategories = $role->event_categories;
        $eventCategoriesSubmitted = $request->boolean('event_categories_submitted');

        // Compared after the save: picking a new event animation earns a "share it" card.
        $oldListAnimation = $role->listAnimation();

        // Read before the fill replaces them with what was posted.
        $storedCuratorIds = $role->default_curator_ids;
        // The same for the custom fields: further down, "is this field new?" and "have its
        // options changed?" are questions about what is SAVED. getOriginal() cannot answer
        // them there either, because a calendar-sync change saves the model on the way.
        $storedCustomFields = (array) $role->event_custom_fields;

        // Not the columns only the server writes (SERVER_OWNED_FIELDS), and not the type: what kind
        // of schedule this is was decided when it was made.
        $role->fill($request->except([...ScheduleSaveGuard::SERVER_OWNED_FIELDS, 'type']));
        ScheduleFormFields::applyListWording($role, $request);

        // sync_direction is fillable, so undo it when the Google controls were not submitted,
        // and hold it to what the connection may do when they were.
        $role->sync_direction = $googleSubmitted ? $newSyncDirection : $oldSyncDirection;
        if (! $microsoftSubmitted) {
            $role->microsoft_sync_direction = $oldMicrosoftSyncDirection;
        }

        // The "offer a second language" toggle maps onto the target column: when it is off (or the
        // submitted target is blank), the target equals the authored language = "no translation".
        // Skipped in demo mode, where the controls are disabled and frozen to current values above,
        // and on a save that did not carry the toggle at all: absent is not "off", and reading it
        // as off discarded the translations the schedule already had.
        // Fall back to 'en' so a request that also omits language_code can't null this NOT NULL column.
        if (! is_demo_mode() && $request->has('translation_enabled') && ! $request->boolean('translation_enabled')) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }
        if (! $role->translation_language_code) {
            $role->translation_language_code = $role->language_code ?: 'en';
        }

        if ($request->has('youtube_links')) {
            $role->youtube_links = ScheduleFormFields::sanitizeLinksJson($request->input('youtube_links'));
        }
        if ($request->has('social_links')) {
            $role->social_links = ScheduleFormFields::sanitizeLinksJson($request->input('social_links'), true);
        }
        if ($request->has('payment_links')) {
            $role->payment_links = ScheduleFormFields::sanitizeLinksJson($request->input('payment_links'));
        }

        // Logo wall order: hidden input holds encoded role IDs in drag order; it is
        // only populated when the owner actually dragged, so an untouched save
        // leaves the stored order alone.
        if ($request->filled('logo_wall_order')) {
            $orderedIds = collect(json_decode($request->input('logo_wall_order'), true) ?: [])
                ->map(fn ($id) => UrlUtils::decodeId($id))
                ->filter()
                ->values();
            $validIds = $role->logoWallRoles()->pluck('id');
            $role->logo_wall_order = $orderedIds->intersect($validIds)->values()->toJson();
        }

        // Save calendar ID to owner's pivot
        if ($oldCalendarId !== $newCalendarId) {
            $ownerPivot?->update(['google_calendar_id' => $newCalendarId ?: null]);
        }

        // Before the webhook below is made: Google's first ping pulls inside this request, and
        // what it reads in must arrive the way this save says.
        // Only from a page that drew the switch: one opened before it existed posts the row's
        // marker and no switch, which would read as "off" and quietly stop a sync that publishes.
        if ($googleSubmitted && ! is_demo_mode() && $request->has('google_publish_on_arrival')) {
            ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::GOOGLE, $newSyncDirection, $oldSyncDirection, $request->boolean('google_publish_on_arrival'), $request->input('google_publish_rendered'));
        }

        // If sync_direction or calendar changed, handle webhook management
        if (($newSyncDirection && $oldSyncDirection !== $newSyncDirection) ||
            ($oldCalendarId !== $newCalendarId)) {
            ScheduleCalendarSync::handleSyncAndCalendarChanges($role, $newSyncDirection, $oldSyncDirection, $newCalendarId, $oldCalendarId);
        }

        // The whole Outlook tab (Teams toggle, calendar select, direction radios) only renders
        // for the connected owner. Gate every Outlook write on the hidden marker so a save that
        // did NOT render the tab (a non-owner editor, or the owner while disconnected) cannot
        // clobber the owner's calendar selection or tear down their Graph subscription with the
        // wrong account's token. NOTE: microsoft_sync_direction is fillable, so when the tab is
        // absent fill() simply leaves it unchanged.
        if ($microsoftSubmitted) {
            $role->microsoft_create_teams_meetings = $request->boolean('microsoft_create_teams_meetings');

            // Read the new direction from the model post-fill (fillable), not the raw request.
            $newMicrosoftSyncDirection = $role->microsoft_sync_direction;

            // Save Outlook calendar ID to owner's pivot
            if ($oldMicrosoftCalendarId !== $newMicrosoftCalendarId) {
                $ownerPivot?->update(['microsoft_calendar_id' => $newMicrosoftCalendarId ?: null]);
            }

            if (! is_demo_mode() && $request->has('microsoft_publish_on_arrival')) {
                ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::MICROSOFT, $newMicrosoftSyncDirection, $oldMicrosoftSyncDirection, $request->boolean('microsoft_publish_on_arrival'), $request->input('microsoft_publish_rendered'));
            }

            // Handle subscription management whenever the direction (incl. to "no sync") or the
            // calendar changed. The direction condition must NOT require a truthy new value, or
            // switching to "no sync" would leave the subscription live until it auto-expires.
            if (($oldMicrosoftSyncDirection !== $newMicrosoftSyncDirection) ||
                ($oldMicrosoftCalendarId !== $newMicrosoftCalendarId)) {
                ScheduleCalendarSync::handleMicrosoftSyncAndCalendarChanges($role, $newMicrosoftSyncDirection, $oldMicrosoftSyncDirection, $newMicrosoftCalendarId, $oldMicrosoftCalendarId);
            }
        }

        // CalDAV's direction is a field of this form (its connection is made on the page by
        // CalDAVController); the switch beside it is saved here, behind its own marker.
        if ($isOwner && $request->has('caldav_integration_submitted') && $request->has('caldav_publish_on_arrival') && ! is_demo_mode()) {
            ScheduleCalendarSync::savePublishOnArrival($role, CalendarArrival::CALDAV, $role->caldav_sync_direction, $role->getOriginal('caldav_sync_direction'), $request->boolean('caldav_publish_on_arrival'), $request->input('caldav_publish_rendered'));
        }

        // Only a CHANGE is cleaned, and the outer guard is load-bearing now that cleanSubdomain()
        // applies its reserved list on selfhost too. new_subdomain is rendered on every settings
        // page and posted on every save, so running the list over an ALREADY-STORED reserved value
        // would replace it with a random string - silently renaming a live schedule on a save that
        // never touched the field, breaking every link to it. Grandfathering the stored value is
        // the same call the custom_domain rule in RoleUpdateRequest makes, for the same reason.
        //
        // Compared with the STORED name, not the URL's: the lookup above matches case-blind, so a
        // /Demo-Night/update path would otherwise send an untouched demo-night through
        // cleanSubdomain(), which now rewrites the demo- prefix, and rename the schedule.
        $storedSubdomain = $role->getOriginal('subdomain');

        if ($request->new_subdomain !== $storedSubdomain) {
            $newSubdomain = Role::cleanSubdomain($request->new_subdomain);
            if ($newSubdomain != $storedSubdomain) {
                if (Role::subdomain($newSubdomain)->first()) {
                    return $this->refused(['new_subdomain' => __('messages.subdomain_taken')]);
                }
                $role->subdomain = $newSubdomain;
            }
        }

        // "Custom" is an empty select with two colours beside it. A save that sent none of the
        // three did not show the background at all, and used to store ", " in its place.
        if (! $request->background_colors && ($request->has('background_colors') || $request->has('custom_color1'))) {
            $role->background_colors = $request->custom_color1.', '.$request->custom_color2;
        }

        // The marker says both lists were on the page: with every row removed nothing else is
        // posted, and the last address or city could not be taken off.
        if ($request->has('import_urls') || $request->has('import_cities') || $request->boolean('import_lists_submitted')) {
            $importConfig = $role->import_config;
            $importUrls = array_map('strtolower', array_filter(array_map('trim', $request->input('import_urls', []))));
            foreach ($importUrls as $importUrl) {
                if (! UrlUtils::isUrlSafe($importUrl)) {
                    return $this->refused(['import_urls' => __('messages.invalid_url')]);
                }
            }
            $importConfig['urls'] = $importUrls;
            $importConfig['cities'] = array_map('strtolower', array_filter(array_map('trim', $request->input('import_cities', []))));
            $role->import_config = $importConfig;
        }

        ScheduleFormFields::applyImportFormFields($request, $role);
        ScheduleFormFields::applyBookingFormConfig($request, $role);

        $this->applyCustomFields($request, $role, $storedCustomFields);

        $this->applyCustomLabels($request, $role);

        // Gated on the sentinel, not on the values: role/edit.blade.php renders this list only for
        // a non-talent schedule, so an unconditional write nulled the column on every talent save.
        // A claim pre-approves the schedules already listing the act (User::preserveExistingListers)
        // and the act's first visit to their own settings page used to throw that away silently.
        if ($request->boolean('approved_subdomains_submitted')) {
            $approvedSubdomains = array_filter(array_map('trim', $request->input('approved_subdomains', [])));
            $role->approved_subdomains = ! empty($approvedSubdomains) ? array_values($approvedSubdomains) : null;
        }

        // Handle default curator schedules
        if ($request->has('default_curator_ids') && ! $role->isCurator()) {
            $curatorIds = array_filter(array_map('intval', $request->input('default_curator_ids', [])));
            $allowedCuratorIds = auth()->user()->allCurators()->pluck('id')->toArray();
            // The picker lists the curators of whoever is saving, so their save decides those and
            // no others: a curator another member chose was never on this page, and its absence
            // from the post used to take it off the schedule. Kept only while some OTHER member
            // can still manage it, though: a curator nobody on the schedule can reach any more
            // (unfollowed, or no longer taking requests) is on nobody's page, so nobody could
            // ever untick it, and every new event would go on being sent there.
            // "Member" here is one who can open this form (an owner or an admin, as edit() and
            // update() ask): someone with view access never sees the picker. And they are only
            // asked about when the schedule holds a curator that is not the saver's own.
            $notOnThisPage = array_diff(array_map('intval', $storedCuratorIds ?? []), $allowedCuratorIds);
            $othersCuratorIds = $notOnThisPage ? $role->members()
                ->wherePivotIn('level', ['owner', 'admin'])
                ->where('users.id', '!=', auth()->id())
                ->get()
                ->flatMap(fn ($member) => $member->allCurators()->pluck('id'))
                ->map(fn ($id) => (int) $id)
                ->all() : [];
            $validCuratorIds = array_values(array_intersect($notOnThisPage, $othersCuratorIds));
            foreach ($curatorIds as $curatorId) {
                if (in_array($curatorId, $allowedCuratorIds) && ! in_array($curatorId, $validCuratorIds)) {
                    $validCuratorIds[] = $curatorId;
                }
            }
            $role->default_curator_ids = ! empty($validCuratorIds) ? $validCuratorIds : null;
        }

        // Auto-verify phone for selfhost, or if it matches the user's verified phone
        if (! config('app.hosted') && $role->phone && $role->isDirty('phone')) {
            $role->phone_verified_at = now();
        }
        $user = auth()->user();
        if (config('app.hosted') && $role->phone && $user->phone === $role->phone && $user->hasVerifiedPhone()) {
            $role->phone_verified_at = now();
        }

        // Handle email settings
        if ($request->filled('email_settings')) {
            $submittedSettings = $request->input('email_settings', []);

            // If password is all bullets, use the old value
            if (isset($submittedSettings['password'])) {
                $passwordValue = trim($submittedSettings['password']);
                if ($passwordValue === '••••••••••' || $passwordValue === str_repeat('•', 10)) {
                    // Use existing password instead
                    if (isset($existingSettings['password'])) {
                        $submittedSettings['password'] = $existingSettings['password'];
                    } else {
                        // No existing password, remove it
                        unset($submittedSettings['password']);
                    }
                }
            }

            // Merge with existing settings to preserve values not being updated
            $emailSettings = array_merge($existingSettings, $submittedSettings);
            $role->setEmailSettings($emailSettings);
        }

        $this->normaliseEventCategories($request, $role, $eventCategoriesSubmitted, $oldEventCategories);

        // The shared notification address. Not fillable, so fill() above never touches it: a
        // confirmation can only come from the mailbox's own link. Only the toggles the form posted
        // are written, like the personal ones below, so a greyed-out toggle keeps its value.
        $notificationEmailChanged = false;
        if (! is_demo_mode() && $request->has('notification_email')) {
            $notificationEmailChanged = $role->setNotificationEmail($request->input('notification_email'));

            $notificationEmailSettings = $role->notificationEmailSettings();
            foreach (Role::NOTIFICATION_EMAIL_TYPES as $notificationType) {
                if ($request->has('notification_email_'.$notificationType)) {
                    $notificationEmailSettings[$notificationType] = $request->boolean('notification_email_'.$notificationType);
                }
            }
            $role->notification_email_settings = $notificationEmailSettings;
        }

        $role->save();

        // Details > Translation glossary, a table of its own (roles is at its row limit). Only on a
        // save whose form drew the list: absent is not empty. After the schedule's own save, so a
        // save refused above (a taken subdomain) changes no glossary either, and ahead of the
        // sub-schedule names translated below, which then use it. What a change touches is handed
        // back to the translator (TranslationGlossary::requeue()), on the queue.
        // Only the rows the page showed are its to remove (glossary_seen[]), as with ticket presets:
        // a term added from another tab since stays. A failure here must not stop the rest of
        // this save, which has already begun (the schedule is saved above).
        if (! is_demo_mode() && $request->boolean('glossary_submitted')) {
            try {
                $glossaryChanges = TranslationGlossary::save(
                    $role,
                    (array) $request->input('glossary', []),
                    $request->boolean('glossary_seen_submitted') ? (array) $request->input('glossary_seen', []) : null
                );
                if ($glossaryChanges) {
                    RetranslateGlossaryTerms::dispatch($role, $glossaryChanges);
                }
            } catch (\Throwable $e) {
                report($e);
                $this->notices[] = ['error', __('messages.an_error_occurred')];
            }
        }

        // ResolveCustomDomain keeps a custom host's row for ten minutes, subdomain included, and
        // the custom domain block below forgets it only when the host or the mode changes. After a
        // rename (the field is shown in Direct mode when the subdomain is the main address), the
        // domain would route to the old name: a 404, or the schedule of whoever claims it next.
        // After the save, so a request in between cannot cache the old row again.
        if ($role->subdomain !== $storedSubdomain) {
            foreach (array_unique(array_filter([$oldCustomDomainHost, $role->custom_domain_host])) as $host) {
                Cache::forget("custom_domain:{$host}");
            }
        }

        // Tickets > Ticket presets, right after the schedule's own save and before the image
        // checks below can return early. Only from a page that showed the list, and only by whoever
        // may change it (the owner, or an editor while the team does not pick from presets); the
        // switch is the owner's alone and is offered where a schedule can have a team.
        if ($request->has('ticket_presets_submitted') && TicketPresets::mayEdit(auth()->user(), $role)) {
            TicketPresets::saveFromSchedule(
                $role,
                (array) $request->input('ticket_presets', []),
                // What the page showed. None posted (a page opened with no presets, or one from before
                // the list was sent) removes nothing.
                (array) $request->input('ticket_presets_seen', []),
                $request->input('ticket_presets_default_seen'),
            );

            if ($isOwner && TicketPresets::teamSwitchOffered($role)) {
                TicketPresets::setTeamUsesPresets($role, $request->boolean('ticket_presets_team') && TicketPresets::for($role)->isNotEmpty());
            } elseif ($isOwner && ! $request->boolean('ticket_presets_team') && TicketPresets::teamUsesPresets($role)) {
                // A plan that no longer offers the switch (a hosted downgrade) still lets the owner
                // turn it off; never on.
                TicketPresets::setTeamUsesPresets($role, false);
            }
        }

        // A new shared notification address gets its confirmation straight after the save that
        // stored it, before the image checks below can return early: an address saved with no
        // email on its way would sit "waiting for confirmation" for nothing. The result is
        // flashed at the end, in place of the success toast.
        $notificationEmailResult = ($notificationEmailChanged && $role->notification_email)
            ? app(NotificationEmailService::class)->sendVerification($role, auth()->user())
            : null;

        $this->recordEventCategoryChanges($role, $eventCategoriesSubmitted, $oldEventCategories);

        // Save notification preferences for the current user.
        //
        // Only the keys the request carries. A greyed-out toggle posts nothing at all (<x-toggle>
        // disables its hidden "0" along with the checkbox), so writing all six keys stored every
        // greyed-out preference as OFF on each save, including installment_due, which defaults ON.
        // A key the form did not post keeps its stored value, or stays absent so its default holds.
        $notificationPivot = $role->users()->where('user_id', auth()->id())->first()?->pivot;
        $notificationSettings = json_decode($notificationPivot?->notification_settings ?? '{}', true);
        if (! is_array($notificationSettings)) {
            $notificationSettings = [];
        }
        foreach (['new_sale', 'new_request', 'new_fan_content', 'new_feedback', 'new_poll_option', 'installment_due', 'weekly_digest', 'feed'] as $notificationKey) {
            if ($request->has('notification_'.$notificationKey)) {
                $notificationSettings[$notificationKey] = $request->boolean('notification_'.$notificationKey);
            }
        }
        $role->users()->updateExistingPivot(auth()->id(), [
            'notification_settings' => json_encode((object) $notificationSettings),
        ]);

        $this->provisionCustomDomain($role, $oldCustomDomainHost, $oldCustomDomainMode, $oldCustomDomainStatus);

        $this->syncGroups($request, $role);

        // After the group sync on purpose: a source can be filed under a sub-schedule created
        // in this same save, and role_sources.group_id is ON DELETE SET NULL, so running before
        // the delete above would hand back a group id that is about to disappear.
        ScheduleFormFields::saveEventSources($role, $request);

        if ($errors = $this->saveUploadedImages($request, $role)) {
            return $this->refused($errors, withInput: false, afterSave: true);
        }

        $aiImageRejected = $this->applyAiImages($request, $role);

        $this->saveSponsors($request, $role);

        // The schedule's own gallery (GalleryUtils::sync()): the photos this form uploaded as
        // drafts are committed in the order it posted, and the ones it no longer lists removed.
        $gallery = $request->has('gallery_images')
            ? GalleryUtils::sync($role, null, $request->input('gallery_images'), $request->input('gallery_draft_token'), $input->user, $request->input('gallery_known_ids'))
            : null;

        AuditService::log(AuditService::SCHEDULE_UPDATE, auth()->id(), 'Role', $role->id, null, null, $role->name);

        // What the page the save lands on is told, in the order the redirect was given it.
        $with = [];

        // First photos published: a panel with a link to see them, as for an event's gallery.
        if ($gallery && $gallery['before'] === 0 && $gallery['after'] > 0) {
            $role->load('galleryImages');
            $with['gallery_published'] = [
                'name' => $role->translatedName(),
                'count' => $gallery['after'],
                'is_hidden' => ! $role->getGuestUrl(),
                'thumbs' => $role->galleryImages->take(4)->map(fn ($image) => $image->thumbUrl())->all(),
                'url' => $role->getGuestUrl() ? $role->getGuestUrl().'#gp-gallery' : null,
                'edit_url' => route('role.edit', ['subdomain' => $role->subdomain]).'#page-tab-gallery',
            ];
        }

        // Aurora's palette, arrangement and motion, which live beside the schedule
        // (aurora_settings) as the map's switches below do. Only on a save whose form drew the
        // Background row (aurora_submitted), and after the header pictures above, so Match header
        // samples the header this save leaves the schedule with.
        if ($request->boolean('aurora_submitted')) {
            Aurora::saveFromRequest($role, $request);
        }

        // What the guest page shows (guest_page_settings), beside the schedule for the reason
        // Aurora's settings are. Only on a save that carries the switch: absent is not off.
        if ($request->has('show_next_event')) {
            GuestPageSetting::store($role, ['show_next_event' => $request->boolean('show_next_event')]);
        }

        // When ticket holders are reminded (ticket_reminder_settings), beside the schedule for the
        // same reason. Only fields the save carried: absent is not off. A switch left as the page
        // showed it, on a schedule whose owner has never chosen, is not stored: the schedule keeps
        // following Role::optionalMailOnByDefault(), which moves with its plan. Compared with what
        // the page SHOWED (ticket_reminders_shown), not with the default now, because this same save
        // may have added the schedule's own email settings and moved the default under it.
        $reminders = [];
        if ($request->has('ticket_reminders_enabled')) {
            $on = $request->boolean('ticket_reminders_enabled');
            $untouched = $request->has('ticket_reminders_shown') && $on === $request->boolean('ticket_reminders_shown');

            if (! $untouched || ! is_null($role->ticketReminderSetting->enabled)) {
                $reminders['enabled'] = $on;
            }
        }
        if ($request->filled('ticket_reminders_hours')) {
            $reminders['hours_before'] = (int) $request->input('ticket_reminders_hours');
        }
        TicketReminderSetting::store($role, $reminders);

        // The main address of a schedule served directly on its own domain, which lives beside
        // the schedule (custom_domain_settings) as Aurora's settings do. Only on a save that drew
        // the choice, for Direct mode, and on Enterprise, where every custom domain field is
        // frozen otherwise (the guard above).
        if ($request->boolean('custom_domain_main_address_submitted')
            && $role->isEnterprise()
            && $role->custom_domain_mode === 'direct'
            && in_array($request->input('custom_domain_main_address'), CustomDomainSetting::VALUES, true)) {
            CustomDomainSetting::store($role, $request->input('custom_domain_main_address'));
        }

        // A venue map that has not had its first pass: note its venues' addresses now, and give
        // them a head start from the queue (a dozen or so, a second apart). The timer does the
        // rest at four a minute, so a map of thirty venues is on the page in about five minutes.
        // Never inside this request: on the sync driver the job would run right here, and the
        // every-minute app:place-venues does the same work four addresses at a time.
        //
        // The page style (Style > Background), in a table of its own as the map's switches are:
        // only on a save that carries it.
        if (in_array($request->input('page_mode'), GuestPageSetting::MODES, true)) {
            GuestPageSetting::store($role, ['page_mode' => $request->input('page_mode')]);
        }
        if (in_array($request->input('list_image_size'), GuestPageSetting::LIST_IMAGE_SIZES, true)) {
            GuestPageSetting::store($role, ['list_image_size' => $request->input('list_image_size')]);
        }

        // The two switches are stored here and not by the fill above: the map's settings have a
        // table of their own, because `roles` cannot take another column. Only on a save that
        // carries the switch, so a save from anywhere else leaves the map as it was.
        $venueMapWasOn = VenueMap::enabledFor($role);

        if ($request->has('show_venues_map') && VenueMap::offeredTo($role)) {
            // "Open on arrival" only when its switch was on the form: it is not drawn on an
            // install where nobody can allow cookies, and absent is not off.
            VenueMap::saveSettings(
                $role,
                $request->boolean('show_venues_map'),
                $request->has('venues_map_open') ? $request->boolean('venues_map_open') : VenueMap::startsOpen($role)
            );
        }

        // Nothing is looked up here: the addresses are noted, and asked about by the queued job
        // (one a second) or, where the queue runs inline, by app:place-venues on the timer. A map
        // whose addresses are all known already is ready on the spot.
        if (VenueMap::enabledFor($role) && ! VenueMap::refreshReady($role)) {
            if (config('queue.default') !== 'sync') {
                PlaceScheduleVenues::dispatch($role->id);
            }
        }

        if ($readingStarted && ! is_demo_mode()) {
            $with['calendar_reading_started'] = $readingStarted;
        }

        // The owner lands on the schedule's admin page, so that is where a map just switched on,
        // or still being prepared, says how far it is (role/show-admin-schedule).
        if (VenueMap::enabledFor($role) && (! $venueMapWasOn || ! VenueMap::ready($role))) {
            $with['venue_map_saved'] = true;
        }

        // A new event animation is the moment the page looks its best, so the schedule tab opens
        // with an invitation to share it. Only for a schedule with a public page to share.
        if ($role->listAnimation() !== 'none' && $role->listAnimation() !== $oldListAnimation && $role->getGuestUrl()) {
            $with['list_animation_saved'] = $role->listAnimation();
        }

        // Instead of the success toast, which the layout would show in its place: the rest of the
        // save went through, and the owner needs to know to generate the image again. A genuine
        // name is refused only once its record is gone, which a deploy or a day does.
        if ($aiImageRejected) {
            return $this->saved($role, $with, 'error', __('messages.ai_image_not_applied'));
        }

        if ($galleryError = GalleryUtils::errorMessage($gallery)) {
            return $this->saved($role, $with, 'error', $galleryError);
        }

        // Replaces the success toast: "saved" is implied either way, and a confirmation that did
        // not go out is something the owner has to act on.
        if ($notificationEmailResult) {
            [$flashKey, $flashMessage] = NotificationEmailService::verificationFlash($notificationEmailResult, $role);

            return $this->saved($role, $with, $flashKey, $flashMessage);
        }

        return $this->saved($role, $with, 'message', __('messages.updated_schedule'));
    }

    private function refused(array $errors, bool $withInput = true, bool $afterSave = false): UpdateScheduleRefused
    {
        return new UpdateScheduleRefused($errors, $withInput, $afterSave, $this->notices);
    }

    private function saved(Role $role, array $with, string $flashKey, mixed $flashMessage): UpdateScheduleOutcome
    {
        return new UpdateScheduleOutcome($role, $with, $flashKey, $flashMessage, $this->notices);
    }

    private function applyCustomFields(ScheduleForm $request, Role $role, array $storedCustomFields): void
    {
        // Handle event custom fields (Pro feature)
        if ($request->has('event_custom_fields_submitted') && $role->isPro()) {
            $existingCustomFields = $role->event_custom_fields ?? [];
            // A field new to this save never takes a key some event still holds an answer under:
            // CustomFieldUtils::withUnusedKeys() says how that happens and what it would print.
            // "New" is against what was SAVED ($storedCustomFields): the fill() above has put the
            // posted list on the model, so $existingCustomFields is the post itself by now.
            $submittedFields = CustomFieldUtils::withUnusedKeys($role, (array) $request->input('event_custom_fields', []), $storedCustomFields);
            $eventCustomFields = [];
            $fieldsNeedingTranslation = [];

            // Collect indices already used by existing (persisted) fields
            $usedIndices = [];
            foreach ($submittedFields as $fieldKey => $fieldData) {
                if (! empty($fieldData['name'])) {
                    if (isset($existingCustomFields[$fieldKey]['index'])) {
                        $usedIndices[] = $existingCustomFields[$fieldKey]['index'];
                    }
                }
            }

            foreach ($submittedFields as $fieldKey => $fieldData) {
                // Skip fields without a name
                if (empty($fieldData['name'])) {
                    continue;
                }

                // Preserve existing index or assign next available (1-10)
                $fieldIndex = $existingCustomFields[$fieldKey]['index'] ?? null;
                if (! $fieldIndex) {
                    // Try client-submitted index
                    if (! empty($fieldData['index'])) {
                        $submittedIndex = (int) $fieldData['index'];
                        if ($submittedIndex >= 1 && $submittedIndex <= 10 && ! in_array($submittedIndex, $usedIndices)) {
                            $fieldIndex = $submittedIndex;
                            $usedIndices[] = $submittedIndex;
                        }
                    }
                    // Fall back to next available
                    if (! $fieldIndex) {
                        for ($i = 1; $i <= 10; $i++) {
                            if (! in_array($i, $usedIndices)) {
                                $fieldIndex = $i;
                                $usedIndices[] = $i;
                                break;
                            }
                        }
                    }
                }

                $fieldType = $fieldData['type'] ?? 'string';
                // A pattern only makes sense on free text; the other types are already constrained
                // by their own widget, so drop a stale pattern when the type is switched.
                $acceptsRegex = in_array($fieldType, ['string', 'multiline_string'], true);

                $eventCustomFields[$fieldKey] = [
                    'name' => $fieldData['name'],
                    'type' => $fieldType,
                    'required' => ! empty($fieldData['required']),
                    'private' => ! empty($fieldData['private']),
                    // Missing means an older row that predates the checkbox, which has always been
                    // shown on the request form - the editor posts a paired hidden 0 for new rows.
                    'show_on_request' => (bool) ($fieldData['show_on_request'] ?? true),
                    'show_on_event' => ! empty($fieldData['show_on_event']),
                    // "Show as filter". Missing falls back to the type's default (every dropdown and
                    // multiselect was a filter before the flag existed); the editor posts a paired
                    // hidden 0. Stored false for types that cannot filter, whatever was posted.
                    'filter' => in_array($fieldType, Role::FILTERABLE_CUSTOM_FIELD_TYPES, true)
                        && (bool) ($fieldData['filter'] ?? Role::customFieldFilterDefault($fieldType)),
                    'regex' => $acceptsRegex ? trim($fieldData['regex'] ?? '') : '',
                    'regex_hint' => $acceptsRegex ? trim($fieldData['regex_hint'] ?? '') : '',
                    'options' => implode(',', array_map('trim', explode(',', $fieldData['options'] ?? ''))),
                    'ai_prompt' => $fieldData['ai_prompt'] ?? '',
                    'index' => $fieldIndex,
                ];

                // Preserve options_en if dropdown options haven't changed. Against the stored
                // field: read from the post, it was never there to preserve, and every save of
                // the schedule dropped the options' translations until the next translation run.
                $existingField = $storedCustomFields[$fieldKey] ?? null;
                if ($existingField && ! empty($existingField['options_en'])
                    && implode(',', array_map('trim', explode(',', $existingField['options'] ?? ''))) === $eventCustomFields[$fieldKey]['options']) {
                    $eventCustomFields[$fieldKey]['options_en'] = $existingField['options_en'];
                }

                // Handle name_en - preserve manually entered value or check if translation needed
                if (! empty($fieldData['name_en'])) {
                    // User provided a manual English name
                    $eventCustomFields[$fieldKey]['name_en'] = $fieldData['name_en'];
                } elseif ($role->offersTranslation()) {
                    // Check if name changed or name_en is missing
                    $existingField = $existingCustomFields[$fieldKey] ?? null;
                    $existingName = $existingField['name'] ?? null;
                    $existingNameEn = $existingField['name_en'] ?? null;

                    if ($existingNameEn && $existingName === $fieldData['name']) {
                        // Name unchanged, keep existing translation
                        $eventCustomFields[$fieldKey]['name_en'] = $existingNameEn;
                    } else {
                        // Name changed or no translation exists - mark for translation
                        $fieldsNeedingTranslation[$fieldKey] = $fieldData['name'];
                    }
                }
            }

            // Batch translate field names that need translation
            if (! empty($fieldsNeedingTranslation)) {
                $translations = [];
                try {
                    $translations = GeminiUtils::translateCustomFieldNames(
                        array_values($fieldsNeedingTranslation),
                        $role->language_code,
                        $role->translation_language_code,
                        TranslationGlossary::relevant(TranslationGlossary::forRole($role), array_values($fieldsNeedingTranslation))
                    );

                    foreach ($fieldsNeedingTranslation as $fieldKey => $fieldName) {
                        if (isset($translations[$fieldName])) {
                            $eventCustomFields[$fieldKey]['name_en'] = $translations[$fieldName];
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Failed to translate custom field names: '.$e->getMessage());
                    // Continue without translations if API fails
                }

                // Warn user if translation failed
                if (empty($translations)) {
                    $this->notices[] = ['warning', __('messages.translation_failed_warning')];
                }
            }

            // De-duplicate indices as a safety net
            $usedIndices = [];
            foreach ($eventCustomFields as $fieldKey => $fieldData) {
                $index = $fieldData['index'] ?? null;
                if ($index && ! in_array($index, $usedIndices)) {
                    $usedIndices[] = $index;
                } elseif ($index) {
                    for ($i = 1; $i <= 10; $i++) {
                        if (! in_array($i, $usedIndices)) {
                            $eventCustomFields[$fieldKey]['index'] = $i;
                            $usedIndices[] = $i;
                            break;
                        }
                    }
                }
            }

            $role->event_custom_fields = ! empty($eventCustomFields) ? $eventCustomFields : null;
        }
    }

    private function applyCustomLabels(ScheduleForm $request, Role $role): void
    {
        // Handle custom labels (Pro feature)
        if ($request->has('custom_labels_submitted') && $role->isPro()) {
            $submittedLabels = $request->input('custom_labels', []);
            $existingLabels = $role->custom_labels ?? [];
            $validKeys = array_keys(Role::getCustomizableLabels());
            $customLabels = [];

            foreach ($submittedLabels as $key => $labelData) {
                if (! in_array($key, $validKeys) || empty($labelData['value'])) {
                    continue;
                }

                $customLabels[$key] = ['value' => $labelData['value']];

                if (! empty($labelData['value_en'])) {
                    $customLabels[$key]['value_en'] = $labelData['value_en'];
                } elseif ($role->offersTranslation()) {
                    // Preserve existing translation if value unchanged, otherwise null out for re-translation
                    $existingLabel = $existingLabels[$key] ?? null;
                    if ($existingLabel && ($existingLabel['value'] ?? null) === $labelData['value'] && ! empty($existingLabel['value_en'])) {
                        $customLabels[$key]['value_en'] = $existingLabel['value_en'];
                    }
                }
            }

            $role->custom_labels = ! empty($customLabels) ? $customLabels : null;
        }
    }

    private function normaliseEventCategories(ScheduleForm $request, Role $role, bool $eventCategoriesSubmitted, $oldEventCategories): void
    {
        // Normalise event_categories: ensure stable structure, drop legacy `disabled`
        // entries from the v1 phase, sort alphabetically by name, auto-null orphaned default_category_id.
        if ($eventCategoriesSubmitted) {
            $submitted = $request->input('event_categories', []);
            if (! is_array($submitted)) {
                $submitted = [];
            }

            // Belt-and-braces: prevent a submitted custom id (>= 100) from colliding with an id
            // that was previously used under this role but is no longer in the saved JSON. The
            // Blade `data-next-id` is set from `nextCustomCategoryId()` which already considers
            // history, but a stale client tab or hand-crafted POST could still send a colliding id.
            $previousJsonIds = collect($oldEventCategories ?? [])->pluck('id')->filter()->all();
            $historicalCustomIds = Event::where('creator_role_id', $role->id)
                ->where('category_id', '>=', 100)
                ->distinct()
                ->pluck('category_id')
                ->all();
            $reservedIds = array_unique(array_merge($previousJsonIds, $historicalCustomIds));
            $nextSafeId = (int) max([99, ...$reservedIds]) + 1;
            $usedInPayload = [];

            // Lookup of the OLD entries by id, used to preserve `name_en` across saves when the
            // source `name` is unchanged. Skip any legacy `disabled` entries.
            $oldEntriesById = [];
            foreach (($oldEventCategories ?? []) as $old) {
                if (is_array($old) && isset($old['id']) && empty($old['disabled'])) {
                    $oldEntriesById[(int) $old['id']] = $old;
                }
            }

            $normalised = [];
            foreach ($submitted as $entry) {
                if (! is_array($entry) || ! isset($entry['id'], $entry['name'])) {
                    continue;
                }
                // Backward-compat: legacy v1 entries marked disabled are treated as removed.
                if (! empty($entry['disabled'])) {
                    continue;
                }
                $id = (int) $entry['id'];
                $name = trim((string) $entry['name']);
                if ($name === '') {
                    continue;
                }

                // Reassign any custom id that would collide with a historical id not in the payload's
                // previously-saved list, or with another payload entry's id.
                if ($id >= 100 && ! in_array($id, $previousJsonIds, true)) {
                    while (in_array($nextSafeId, $usedInPayload, true) || in_array($nextSafeId, $historicalCustomIds, true)) {
                        $nextSafeId++;
                    }
                    if (in_array($id, $historicalCustomIds, true)) {
                        $id = $nextSafeId;
                        $nextSafeId++;
                    }
                }
                $usedInPayload[] = $id;

                $row = ['id' => $id, 'name' => $name];
                if (array_key_exists('name_en', $entry)) {
                    // Form submitted name_en (possibly empty) — user has explicit control.
                    // Empty = clear so Translate.php regenerates next nightly run.
                    $nameEn = trim((string) $entry['name_en']);
                    if ($nameEn !== '') {
                        $row['name_en'] = $nameEn;
                    }
                } elseif (isset($oldEntriesById[$id]) && ($oldEntriesById[$id]['name'] ?? null) === $name) {
                    // No name_en key submitted (e.g. English-only schedule whose UI hides the field, or API client).
                    // Source name unchanged — preserve the existing English translation.
                    if (! empty($oldEntriesById[$id]['name_en'])) {
                        $row['name_en'] = $oldEntriesById[$id]['name_en'];
                    }
                }
                // else: rename or brand-new with no submitted name_en — leave absent so Translate regenerates it.

                // Color is independent of name_en: an empty/missing color in the submitted payload
                // means the user cleared it, so do NOT inherit from $oldEntriesById.
                $color = trim((string) ($entry['color'] ?? ''));
                if ($color !== '' && preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
                    $row['color'] = $color;
                }

                $normalised[] = $row;
            }
            usort($normalised, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $role->event_categories = $normalised ?: null;

            // If the default_category_id is no longer present in the list, auto-null with a flash.
            if ($role->default_category_id) {
                $enabledIds = collect($role->getEventCategories())->pluck('id')->all();
                if (! in_array((int) $role->default_category_id, $enabledIds, true)) {
                    $role->default_category_id = null;
                    $this->notices[] = ['warning', __('messages.default_category_disabled_warning')];
                }
            }
        }
    }

    private function recordEventCategoryChanges(Role $role, bool $eventCategoriesSubmitted, $oldEventCategories): void
    {
        // Bulk-update events.category_name for renames (always — no toggle) and
        // emit audit log entries for adds / renames / removes.
        if ($eventCategoriesSubmitted) {
            $oldMap = [];
            foreach (($oldEventCategories ?? []) as $entry) {
                if (is_array($entry) && isset($entry['id']) && empty($entry['disabled'])) {
                    $oldMap[(int) $entry['id']] = $entry;
                }
            }
            $newMap = [];
            foreach (($role->event_categories ?? []) as $entry) {
                if (is_array($entry) && isset($entry['id'])) {
                    $newMap[(int) $entry['id']] = $entry;
                }
            }

            $renamedEventCount = 0;
            foreach ($newMap as $id => $entry) {
                $old = $oldMap[$id] ?? null;
                $name = $entry['name'] ?? null;
                if (! $old) {
                    AuditService::log('category.added', auth()->id(), 'Role', $role->id, null, ['id' => $id, 'name' => $name]);
                } elseif (($old['name'] ?? null) !== $name) {
                    $renamedEventCount += Event::where('creator_role_id', $role->id)
                        ->where('category_id', $id)
                        ->update(['category_name' => $name]);
                    AuditService::log('category.renamed', auth()->id(), 'Role', $role->id, ['name' => $old['name'] ?? null], ['name' => $name]);
                }
            }
            foreach ($oldMap as $id => $entry) {
                if (! isset($newMap[$id])) {
                    AuditService::log('category.removed', auth()->id(), 'Role', $role->id, ['id' => $id, 'name' => $entry['name'] ?? null], null);
                }
            }

            if ($renamedEventCount > 0) {
                $this->notices[] = ['message', __('messages.categories_updated_with_events', ['count' => $renamedEventCount])];
            }
        }
    }

    private function provisionCustomDomain(Role $role, $oldCustomDomainHost, $oldCustomDomainMode, $oldCustomDomainStatus): void
    {
        // Handle DigitalOcean custom domain provisioning
        $newCustomDomainHost = $role->custom_domain_host;
        $newCustomDomainMode = $role->custom_domain_mode;
        $doService = app(DigitalOceanService::class);

        if ($doService->isConfigured()) {
            try {
                // Remove the old domain from DO if it was direct mode and the domain/mode changed
                $removeHost = ($oldCustomDomainMode === 'direct' && $oldCustomDomainHost &&
                    ($oldCustomDomainHost !== $newCustomDomainHost || $newCustomDomainMode !== 'direct'))
                    ? $oldCustomDomainHost
                    : null;

                // Add the new domain to DO if direct mode
                $addHost = ($newCustomDomainMode === 'direct' && $newCustomDomainHost &&
                    ($oldCustomDomainHost !== $newCustomDomainHost || $oldCustomDomainMode !== 'direct'
                     || $oldCustomDomainStatus === 'failed'))
                    ? $newCustomDomainHost
                    : null;

                // Both sides go in one spec write. Two separate calls would redeploy the App
                // Platform app twice on a single domain change, with the owner's request held open
                // across both of them.
                if ($removeHost || $addHost) {
                    // Clear any stale cache for the new domain (e.g., previously assigned to a different schedule)
                    foreach (array_filter([$removeHost, $addHost]) as $host) {
                        Cache::forget("custom_domain:{$host}");
                    }

                    $success = $doService->syncDomains(
                        $addHost ? [$addHost] : [],
                        $removeHost ? [$removeHost] : [],
                    );

                    if ($addHost) {
                        $role->update([
                            'custom_domain_status' => $success ? 'pending' : 'failed',
                            'custom_domain_error' => $success ? null : $doService->lastError(),
                        ]);
                    } elseif (! $success) {
                        // Remove-only. Nothing above records the outcome in that case, so a
                        // failed removal was silent: the hostname stayed in the DO app spec
                        // while the owner saw a successful save.
                        \Log::error('Custom domain left in the DO app spec after a remove', [
                            'role_id' => $role->id,
                            'hostname' => $removeHost,
                            'error' => $doService->lastError(),
                        ]);
                    }

                    foreach (array_filter([$removeHost, $addHost]) as $host) {
                        Cache::forget("custom_domain:{$host}");
                    }
                }

                // Clear status and cache if switching away from direct mode
                if ($newCustomDomainMode !== 'direct' && $oldCustomDomainMode === 'direct') {
                    $role->update(['custom_domain_status' => null, 'custom_domain_error' => null]);
                    if ($oldCustomDomainHost) {
                        Cache::forget("custom_domain:{$oldCustomDomainHost}");
                    }
                }
            } catch (\Exception $e) {
                \Log::error('Failed to manage custom domain in DO', [
                    'role_id' => $role->id,
                    'error' => $e->getMessage(),
                ]);
                report($e);
                $role->update([
                    'custom_domain_status' => 'failed',
                    'custom_domain_error' => Str::limit($e->getMessage(), 240),
                ]);
                if ($newCustomDomainHost) {
                    Cache::forget("custom_domain:{$newCustomDomainHost}");
                }
            }
        }
    }

    private function syncGroups(ScheduleForm $request, Role $role): void
    {
        // Sync groups
        $existingGroupIds = $role->groups()->pluck('id')->toArray();
        $submittedGroups = $request->input('groups', []);
        $submittedIds = [];

        // Collect new group names for translation
        $newGroupNames = [];
        foreach ($submittedGroups as $key => $groupData) {
            if (isset($groupData['name']) && $groupData['name'] && ! is_numeric($key) && empty($groupData['name_en'])) {
                $newGroupNames[] = $groupData['name'];
            }
        }

        // Translate new group names if role is not in English
        $translations = [];
        if (! empty($newGroupNames) && $role->language_code !== $role->translation_language_code) {
            try {
                $translations = GeminiUtils::translateGroupNames($newGroupNames, $role->language_code, $role->translation_language_code, TranslationGlossary::relevant(TranslationGlossary::forRole($role), $newGroupNames));
            } catch (\Exception $e) {
                \Log::error('Failed to translate group names: '.$e->getMessage());
                // Continue without translations if API fails
            }
        }

        foreach ($submittedGroups as $key => $groupData) {
            if (isset($groupData['name']) && $groupData['name']) {
                if (is_numeric($key) && in_array($key, $existingGroupIds)) {
                    // Update existing
                    $updateData = [
                        'name' => $groupData['name'],
                        'color' => $groupData['color'] ?? null,
                    ];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $updateData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $updateData['name_en'] = $translations[$groupData['name']];
                    }

                    // A slug the user typed is honoured but still cleaned - it was stored raw
                    // before, so a non-Latin one persisted unusable.
                    $updateData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $updateData['name_en'] ?? null,
                        $groupData['slug'] ?? null,
                        (int) $key
                    );

                    $role->groups()->where('id', $key)->update($updateData);
                    $submittedIds[] = $key;
                } else {
                    // New group
                    $createData = [
                        'name' => $groupData['name'],
                        'color' => $groupData['color'] ?? null,
                    ];

                    // Preserve manually entered English name or add automatic translation
                    if (isset($groupData['name_en'])) {
                        $createData['name_en'] = $groupData['name_en'];
                    } elseif (isset($translations[$groupData['name']])) {
                        $createData['name_en'] = $translations[$groupData['name']];
                    }

                    $createData['slug'] = Group::cleanSlug(
                        $role->id,
                        $groupData['name'],
                        $createData['name_en'] ?? null,
                        $groupData['slug'] ?? null
                    );

                    $newGroup = $role->groups()->create($createData);
                    $submittedIds[] = $newGroup->id;
                }
            }
        }

        // Delete removed groups, when the list was on the page (it posts groups_submitted beside
        // itself). Absent is not empty: a save that never showed the list used to delete every
        // sub-schedule the schedule had.
        $toDelete = array_diff($existingGroupIds, $submittedIds);
        if (! empty($toDelete) && $request->boolean('groups_submitted')) {
            $role->groups()->whereIn('id', $toDelete)->delete();
        }
    }

    private function saveUploadedImages(ScheduleForm $request, Role $role): ?array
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

            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('profile_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->profile_image_url = $filename;

            $role->save();
        }

        if ($request->hasFile('header_image_url')) {
            $file = $request->file('header_image_url');

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return ['header_image_url' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp'];
            }

            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('header_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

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

            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $filename = strtolower('background_'.Str::random(32).'.'.$extension);
            $path = $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

            $role->background_image_url = $filename;

            $role->save();
        }

        return null;
    }

    private function applyAiImages(ScheduleForm $request, Role $role): bool
    {
        // AI-generated images. generateStyle() and generateStyleImage() already wrote the file, and
        // the form posts back its bare name, which is stored and the image it replaces deleted. So
        // it has to be a name this app issued to THIS schedule (AiImageIssuance); any other value
        // is ignored - never stored, and never a reason to delete the current image. The name the
        // column already holds is the same form posted again, and needs nothing.
        $aiImages = [];
        $aiImageRejected = false;
        foreach ([
            'profile' => ['ai_profile_image', 'profile_image', 'profile_image_url'],
            'header' => ['ai_header_image', 'header_image_url', 'header_image_url'],
            'background' => ['ai_background_image', 'background_image_url', 'background_image_url'],
        ] as $slot => [$input, $upload, $column]) {
            $value = $request->input($input);

            if (! $value || $request->hasFile($upload) || $value === ($role->getAttributes()[$column] ?? null)) {
                continue;
            }

            $aiImages[$slot] = AiImageIssuance::accept($slot, $value, $role);
            $aiImageRejected = $aiImageRejected || $aiImages[$slot] === null;
        }

        if (! empty($aiImages['profile'])) {
            if ($role->profile_image_url) {
                $path = $role->getAttributes()['profile_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
            $role->profile_image_url = $aiImages['profile'];

            $role->save();
        }

        if (! empty($aiImages['header'])) {
            if ($role->header_image_url) {
                $path = $role->getAttributes()['header_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
            $role->header_image_url = $aiImages['header'];

            $role->save();
        }

        if (! empty($aiImages['background'])) {
            if ($role->background_image_url) {
                $path = $role->getAttributes()['background_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }
            $role->background_image_url = $aiImages['background'];
            $role->background = 'image';
            $role->background_image = null;

            $role->save();
        }

        // Used up only now that the schedule holds them, so a save that failed before this point
        // can be posted again (AiImageIssuance::consume()).
        AiImageIssuance::consume(...array_values(array_filter($aiImages)));

        return $aiImageRejected;
    }

    private function saveSponsors(ScheduleForm $request, Role $role): void
    {
        // Handle sponsor logos (Pro feature). Only on a save that carries the sponsor list: the
        // block rebuilds the stored list from existing_sponsors and deletes every logo file the
        // rebuilt list drops, so read with a default of '[]' a save from anywhere else - an API
        // client, a form that never drew the Sponsors row - deleted every sponsor and its files.
        if ($role->isPro() && ! is_demo_mode() && $request->has('existing_sponsors')) {
            $oldSponsors = json_decode($role->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
            $oldLogoFiles = array_filter(array_column($oldSponsors, 'logo'));

            // Process existing sponsors (reordered via drag-and-drop). The browser builds this
            // list, so a logo in it is kept only when this schedule already holds it.
            $existingSponsorsJson = $request->input('existing_sponsors', '[]');
            $sponsors = SponsorUtils::keepStoredLogos(json_decode($existingSponsorsJson, true), $oldLogoFiles);

            // Process new sponsor uploads
            $newFiles = $request->file('new_sponsor_logos', []);
            $newNames = $request->input('new_sponsor_names', []);
            $newUrls = $request->input('new_sponsor_urls', []);
            $newTiers = $request->input('new_sponsor_tiers', []);

            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

            $maxSponsors = config('app.max_sponsors');

            foreach ($newFiles as $index => $file) {
                if (count($sponsors) >= $maxSponsors) {
                    break;
                }

                $extension = strtolower($file->getClientOriginalExtension());
                if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                    continue;
                }

                $filename = strtolower('sponsor_'.Str::random(32).'.'.$extension);
                $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

                $sponsors[] = [
                    'name' => $newNames[$index] ?? '',
                    'logo' => $filename,
                    'url' => ! empty($newUrls[$index]) ? $newUrls[$index] : null,
                    'tier' => $newTiers[$index] ?? '',
                ];
            }

            $sponsors = array_slice($sponsors, 0, $maxSponsors);

            // Delete orphaned logo files
            $currentLogoFiles = array_filter(array_column($sponsors, 'logo'));
            $orphanedFiles = array_diff($oldLogoFiles, $currentLogoFiles);
            foreach ($orphanedFiles as $orphanedFile) {
                $path = $orphanedFile;
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);
            }

            $role->sponsor_logos = ! empty($sponsors) ? json_encode(array_values($sponsors)) : null;

            // "Hidden" is about sponsors that exist. With none left the switch is no longer drawn
            // (role/edit), so left off it stayed off unseen: the next sponsors an owner added were
            // saved hidden, the row said "2", and nothing on the form said they were not showing.
            if (empty($sponsors)) {
                $role->show_sponsors = true;
            }

            $role->save();
        }
    }
}
