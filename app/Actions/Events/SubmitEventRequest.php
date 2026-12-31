<?php

namespace App\Actions\Events;

use App\Actions\Events\Save\EventFields;
use App\Actions\Schedules\AutoCurateEvent;
use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Services\Accounts\GuestAccountService;
use App\Services\Demo\DemoService;
use App\Services\Events\PendingRequestNotice;
use App\Services\Outbound\ScheduleWebhooks;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Storage\StoredFiles;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * File an event a visitor sent a schedule from its "Submit your event" or import request page.
 * Where the schedule requires an account, the event is saved on the submitter's own schedule (one
 * made for them if they have none) and linked to this one; otherwise it is saved on this schedule.
 * Either way the owners are told when it waits for their answer.
 *
 * The door (EventSubmissionController::guestImport()) keeps what only it knows: the honeypot, the
 * schedule's gates, the validation, the cap and the demo refusal, the account and the sign-in
 * (GuestAccountService, with its two-factor and waiting-account rules), the session, the funnel
 * counter and the answer. Moved out of guestImport() and guestImportWithAccount() as it was
 * (docs/REFACTOR_PLAN.md, Stage 4 for events), reading the page's own values from its input and
 * the event's fields from the EventFields the door took from its request.
 */
final class SubmitEventRequest
{
    /**
     * What the two pages ask of an event, which is what is saved of one. A field added to either
     * page is added here (GuestSubmitFieldsTest reads both pages and fails otherwise).
     */
    public const FIELDS = [
        'name', 'name_en', 'short_name', 'short_name_en', 'short_description', 'short_description_en', 'description',
        'starts_at', 'duration', 'event_url', 'registration_url', 'category_id', 'custom_field_values', 'current_role_group_id',
        'ticket_price', 'ticket_price_max', 'ticket_price_from', 'ticket_currency_code', 'external_sale_state',
        'coupon_code', 'coupon_discount', 'coupon_discount_type',
        'venue_id', 'venue_name', 'venue_name_en', 'venue_address1', 'venue_address1_en', 'venue_address2',
        'venue_city', 'venue_city_en', 'venue_state', 'venue_state_en', 'venue_postal_code', 'venue_country_code',
        'venue_language_code', 'claim_venue_ownership', 'members',
    ];

    /** What the import page sends of each performer. */
    private const PERFORMER_FIELDS = ['name', 'name_en', 'email', 'website', 'youtube_url', 'language_code'];

    public function __construct(private SaveEvent $saveEvent) {}

    public function handle(SubmitEventRequestInput $input): SubmitEventRequestOutcome|SubmitEventRequestRefused
    {
        $this->keepWhatThePagesAsk($input->eventFields);

        // The door took the same branch (it asks for the account first where this is true).
        return $input->role->require_account
            ? $this->onSubmittersSchedule($input)
            : $this->onTheSchedule($input);
    }

    /** The fields of the two pages, with a venue for the venue and performers for the performers. */
    private function keepWhatThePagesAsk(EventFields $fields): void
    {
        $fields->keepOnly(self::FIELDS);

        if ($fields->filled('venue_id') && ! $this->isOfType($fields->input('venue_id'), 'venue')) {
            $fields->merge(['venue_id' => null]);
        }

        if ($fields->has('members')) {
            $performers = array_filter(
                (array) $fields->input('members'),
                fn ($id) => str_starts_with((string) $id, 'new_') || $this->isOfType($id, 'talent'),
                ARRAY_FILTER_USE_KEY,
            );
            $fields->merge(['members' => array_map(
                fn ($performer) => array_intersect_key((array) $performer, array_flip(self::PERFORMER_FIELDS)),
                $performers,
            )]);
        }
    }

    private function isOfType(mixed $encodedId, string $type): bool
    {
        return Role::whereKey(UrlUtils::decodeId($encodedId))->where('type', $type)->exists();
    }

    /** A schedule that does not require an account: the event is its own. */
    private function onTheSchedule(SubmitEventRequestInput $input): SubmitEventRequestOutcome
    {
        $role = $input->role;
        $fields = $input->eventFields;

        $event = $this->saveEvent->handle(new SaveEventInput($role, $fields, $input->submitter, null, false, $role->captureTimezone(), writesExistingSchedules: $this->runs($input)))->event;

        $this->attachGuestFlyerImage($input->socialImage, $event);

        app(AutoCurateEvent::class)->handle($role, $event, $input->submitter);

        // A request still waiting for approval has no public page on this schedule yet: the
        // event's own URL answers 404 to everyone outside it, the person who just sent it included.
        $isAccepted = (bool) $event->roles()->where('roles.id', $role->id)->first()?->pivot?->is_accepted;

        if (! $isAccepted) {
            PendingRequestNotice::tell($role);
            ScheduleWebhooks::requested($role, $event);
        }

        return new SubmitEventRequestOutcome($event, null, $isAccepted);
    }

    /**
     * A schedule that requires an account: the event is saved on the submitter's own talent
     * schedule and linked to this one (pending its approval unless auto-accepted).
     */
    private function onSubmittersSchedule(SubmitEventRequestInput $input): SubmitEventRequestOutcome|SubmitEventRequestRefused
    {
        $role = $input->role;
        $fields = $input->eventFields;
        $user = $input->submitter;

        // Tag the auto-created talent/venue with the language the event is actually written in, not
        // the submitter's UI/account language. Only a clearly non-Latin script overrides; Latin
        // content keeps the account language. Without this, an English-account guest posting Hebrew
        // gets getLanguageCode() == target so the name never translates. The user's own account
        // language_code is intentionally left untouched.
        $contentLang = detect_content_language($fields->input('name'), $fields->input('short_description'));

        // Resolve the submitter's talent schedule (reuse, or auto-create from the page name).
        if ($input->selectedTalentId !== null) {
            $talent = $user->talents()->where('roles.id', UrlUtils::decodeId($input->selectedTalentId))->first();
        } else {
            $talent = $user->talents()->first();
        }

        if (! $talent) {
            if (config('app.hosted') && $user->owner()->count() >= 50) {
                return new SubmitEventRequestRefused(SubmitEventRequestRefused::SCHEDULE_LIMIT);
            }

            $name = trim((string) $input->scheduleName) ?: $user->name;

            // A schedule created solely to post to this curator inherits the curator's timezone, not
            // the guest's browser timezone: its events are entered as curator-local times, and the
            // talent's own guest page renders them in its own timezone (Event::getStartDateTime()
            // resolves creatorRole->timezone for every viewer). The form warns the guest
            // when their device timezone differs. The user *account* still keeps the browser value.
            $talent = app(GuestAccountService::class)->createTalentSchedule($user, $name, $role->timezone, $contentLang ?: $user->language_code);
        }

        // Auto-follow the curator (the form discloses this). Demo users never follow.
        if (! DemoService::isDemoUser($user) && ! $user->isConnected($role->subdomain)) {
            $user->roles()->attach($role->id, ['level' => 'follower', 'created_at' => now()]);
            ScheduleWebhooks::followed($role, $user);
        }
        if (! $user->follow_consent_dismissed) {
            $user->follow_consent_dismissed = true;
            $user->saveQuietly();
        }

        // The one acceptance rule (ScheduleAccess::autoAcceptsEventFrom()), not a copy of half of it. The
        // copy that was here knew "approval is off" and "pre-approved" and nothing else, so a
        // schedule nobody owns told the submitter it would review their event and email them,
        // with no one who ever could.
        $isAccepted = (new ScheduleAccess($role))->autoAcceptsEventFrom($user, $talent);

        // Tag the auto-created venue with the event's content language too (the venue wins in
        // Event::getLanguageCode()), so translation also works when an existing talent is reused.
        if ($contentLang && ! $fields->filled('venue_language_code')) {
            $fields->merge(['venue_language_code' => $contentLang]);
        }

        // The answers belong to the CURATOR's fields, but saveEvent() below runs against the
        // talent schedule and would whitelist them against the talent's own field definitions -
        // dropping them. Sanitize here and reapply after the save instead.
        $curatorCustomFields = $role->isPro() ? (new ScheduleCustomFields($role))->getRequestFormCustomFields() : [];
        $curatorCustomFieldValues = $curatorCustomFields
            ? (new ScheduleCustomFields($role))->sanitizeCustomFieldValues($fields->input('custom_field_values', []), $curatorCustomFields)
            : [];

        // Same two-bag removal as in guestImport(): this endpoint receives JSON, so the json bag is
        // what saveEvent() will read.
        $fields->removeFromJson('custom_field_values');
        $fields->removeFromBody('custom_field_values');

        try {
            // The event saves onto the submitter's talent schedule, but the time they typed is the
            // event's local time on the curator's page, so anchor the capture to the curator. Without
            // the override an existing talent schedule in another timezone shifts the published time.
            // captureTimezone() rather than ->timezone: a curator with no timezone of its own used
            // to pass null here, which fell through to saveEvent()'s venue-first chain and shifted
            // the time it was meant to pin.
            $event = $this->saveEvent->handle(new SaveEventInput($talent, $fields, $input->submitter, null, false, $role->captureTimezone(), writesExistingSchedules: $this->runs($input)))->event;

            if (! empty($curatorCustomFieldValues)) {
                $event->custom_field_values = $curatorCustomFieldValues;
                // Keyed by the curator's fields, not the talent that created the event.
                $event->custom_field_values_role_id = $role->id;
                $event->save();
            }

            $this->attachGuestFlyerImage($input->socialImage, $event);

            // Link the event to the curator. saveEvent()'s sync() only manages the talent's
            // own schedules, so attach here (after the save).
            if (! $event->roles()->where('roles.id', $role->id)->exists()) {
                $pivot = ['is_accepted' => $isAccepted ?: null];

                // Only honor a sub-schedule that actually belongs to this curator.
                if ($input->curatorGroupId !== null) {
                    $groupId = UrlUtils::decodeId($input->curatorGroupId);
                    if ($groupId && Group::where('id', $groupId)->where('role_id', $role->id)->exists()) {
                        $pivot['group_id'] = $groupId;
                    }
                }

                $event->roles()->attach($role->id, $pivot);

                if (! $isAccepted) {
                    ScheduleWebhooks::requested($role, $event);
                }
            }

            // Cascade to the talent's own default curators, matching the other import paths.
            app(AutoCurateEvent::class)->handle($talent, $event, $user);
        } catch (QueryException $e) {
            report($e);

            return new SubmitEventRequestRefused(SubmitEventRequestRefused::SAVE_FAILED);
        }

        // Waiting for the owner: tell them now, as a booking request does, and not at the next
        // noon run. The page has just told the submitter their event will be reviewed.
        if (! $isAccepted) {
            PendingRequestNotice::tell($role);
        }

        return new SubmitEventRequestOutcome($event, $talent, $isAccepted);
    }

    /**
     * Whether the event is sent in by somebody who runs the schedule it is sent to: they write to a
     * performer or a venue nobody runs as they do from the event form, and a visitor does not.
     */
    private function runs(SubmitEventRequestInput $input): bool
    {
        return (bool) $input->submitter?->isEditor($input->role->subdomain);
    }

    private function attachGuestFlyerImage(mixed $socialImage, Event $event): void
    {
        if (! $socialImage) {
            return;
        }

        $tempDir = storage_path('app/temp');
        $imagePath = $tempDir.'/'.basename($socialImage);
        $realPath = realpath($imagePath);
        if ($realPath && str_starts_with($realPath, $tempDir.DIRECTORY_SEPARATOR) && file_exists($realPath)) {
            $file = new UploadedFile($realPath, basename($realPath));
            $filename = strtolower('flyer_'.Str::random(32).'.'.$file->getClientOriginalExtension());
            StoredFiles::store($file, $filename);

            $event->flyer_image_url = $filename;
            $event->save();
        }
    }
}
