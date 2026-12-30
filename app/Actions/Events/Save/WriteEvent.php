<?php

namespace App\Actions\Events\Save;

use App\Actions\Events\SaveEventInput;
use App\Actions\Events\SaveEventOutcome;
use App\Models\CalendarExposure;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Services\Admin\AuditService;
use App\Services\Admin\UsageTrackingService;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\CalendarExposureWatch;
use App\Services\Events\EventChangeNotifier;
use App\Services\Events\EventTranslations;
use App\Services\Events\Occurrences;
use App\Services\Seating\SeatingMapService;
use App\Services\Storage\PendingFiles;
use App\Services\Ticketing\TicketPresets;
use Illuminate\Support\Facades\DB;

/**
 * The rows of an event's save, from what SaveEvent prepared: the venue and the performers, the event,
 * the schedules it is on, its tickets, its FAQ and agenda, and what is worked out from all of them
 * once they are stored.
 */
final class WriteEvent
{
    public function __construct(
        private ResolveVenue $resolveVenue,
        private ResolveParticipants $resolveParticipants,
        private FillEvent $fill,
        private EventPictures $eventPictures,
        private SyncListings $syncListings,
        private SyncTicketSetup $syncTicketSetup,
        private OutsideTheSave $outside,
    ) {}

    public function handle(PreparedEvent $save, PendingFiles $files): SaveEventOutcome
    {
        [$input, $fields, $currentRole, $user] = [$save->input, $save->fields, $save->currentRole, $save->user];

        $venue = $this->resolveVenue->handle($save->venueChoice, $currentRole, $save->venue, $user, $input->followNewRoles, $save->captureTimezone, $save->postedVenueIsGone, $save->wantsClaim, $save->mayClaimExisting, $save->actor, $input->writesExistingSchedules);

        [$roles, $roleIds, $reusedMemberIds] = $this->resolveParticipants->handle($save->participants, $currentRole, $user, $save->isGuestSubmission, $input->followNewRoles, $save->captureTimezone, $save->event, $input->writesExistingSchedules);

        // Ensure current role is included if it's not already in the list
        if ($currentRole && ! in_array($currentRole->id, $roleIds)) {
            $roles[] = $currentRole;
            $roleIds[] = $currentRole->id;
        }

        $isNewEvent = ! $save->event;
        $event = $save->event ?? $this->newEvent($user, $save->isGuestSubmission, $currentRole?->id, $save->presetLocked, $save->presetOwningRole, $input->importSource, $input->importBatch, $input->externalId);

        $presetToConfirm = $this->fill->handle($save, $event, $isNewEvent, $venue);

        [$wasDraftBeforeSave, $wasJustUnpublished, $notifyOld, $notifyRequested] = $this->beforeSave($fields, $event, $isNewEvent);

        $this->saveTakingSeatMap($event);
        $this->eventPictures->stored($save->pictures, $files);

        // Anti-abuse: count this newly-created event toward the schedule's / user's daily cap.
        // Hosted-only and silent-fail inside track(); mirrors the enforcement guard in SaveEvent.
        if ($isNewEvent && $currentRole) {
            UsageTrackingService::track(UsageTrackingService::EVENT_CREATE, $currentRole->id);
        }

        $roles = $this->syncListings->handle($input->listing ?? ListingChoice::fromFields($fields), $event, $currentRole, $user, $venue, $roles, $roleIds, $reusedMemberIds, $save->keptNotNamed);

        $this->outside->inviteUnclaimedSchedules($fields, $event, $roles);

        $this->syncTicketSetup->handle($save->tickets, $event, $currentRole, $save->mayEditTickets, $save->ticketExtrasAllowed, $save->seatingAllowed, $save->addonPictures, $files);

        $this->confirmTicketPreset($presetToConfirm, $event);

        $this->syncParts($fields, $event, $input);

        [$notified, $notifiedInterest] = $this->afterSave($fields, $event, $currentRole, $user, $wasDraftBeforeSave, $wasJustUnpublished, $notifyOld, $notifyRequested);

        return new SaveEventOutcome($event, $notified, $notifiedInterest, $save->pictures->aiImageRejected, $this->resolveParticipants->memberKeyMap());
    }

    /**
     * A new event's row before the form is laid over it: whose account it is on, whether a guest
     * sent it, the schedule that owns it, and the import that made it.
     */
    private function newEvent($user, bool $isGuestSubmission, $creatorRoleId, bool $presetLocked, ?Role $presetOwningRole, ?string $importSource, ?string $importBatch, ?string $externalId): Event
    {
        $event = new Event;
        $event->user_id = $user->id;
        // A team member the owner's preset switch binds adds events on the owner's account:
        // payment gateways pay events.user_id (Stripe Connect, Invoice Ninja, a payment link),
        // and the prices are the owner's. TicketPresets::lockedFor().
        if ($presetLocked && $presetOwningRole?->user_id) {
            $event->user_id = $presetOwningRole->user_id;
        }
        $event->is_guest_submission = $isGuestSubmission;
        $event->creator_role_id = $creatorRoleId;
        // Which import made this event, and in which sitting. Stamped here, once, from what
        // the calling controller passed - neither column is fillable, so the fill() below
        // cannot write them from the request. Only when there is an import to name: an
        // event made by hand does not mention the columns at all.
        if (in_array($importSource, Event::IMPORT_SOURCES, true)) {
            $event->import_source = $importSource;
            $event->import_batch = $importBatch;
        }
        // The id the caller's own system knows this event by. Here rather than after the
        // save, so that the event.created webhook built further down already carries it.
        // Like the two above it is only mentioned when there is one: a new row that names
        // the column would fail on an install that has not run the migration yet.
        if ($externalId !== null && $externalId !== '') {
            $event->external_id = $externalId;
        }

        return $event;
    }

    /**
     * What afterSave() needs to know about the event as it was, read before save() resets the
     * dirty tracking: whether it leaves or enters draft, and what attendees would be told changed.
     *
     * @return array{0: bool, 1: bool, 2: ?array, 3: bool}
     */
    private function beforeSave(EventFields $fields, Event $event, bool $isNewEvent): array
    {
        // Capture draft transition before save() resets dirty tracking
        $wasDraftBeforeSave = $event->isDirty('is_draft') && $event->getOriginal('is_draft');
        $wasJustUnpublished = $event->isDirty('is_draft') && $event->getOriginal('is_draft') === false && $event->is_draft;

        // Snapshot OLD values for attendee change notifications + the iCal sequence bump (issue #94).
        // Captured for any existing, non-cancelled event update so a material change still advances the
        // iCal SEQUENCE even when the organizer chooses not to notify; the notification itself is
        // dispatched below only when notify_attendees was set. The venue is read here, before
        // roles()->sync() runs below, so $event->venue is still the OLD venue.
        $notifyRequested = $fields->boolean('notify_attendees');
        $notifyOld = null;
        if (! $isNewEvent && ! $event->is_cancelled) {
            $oldVenue = $event->venue;
            $notifyOld = [
                'starts_at' => $event->getOriginal('starts_at'),
                'duration' => $event->getOriginal('duration'),
                'timezone' => $event->getOriginal('timezone'),
                'days_of_week' => $event->getOriginal('days_of_week'),
                'event_url' => $event->getOriginal('event_url'),
                'venue_id' => $oldVenue?->id,
                'venue_name' => $oldVenue?->getDisplayName(),
            ];
        }

        return [$wasDraftBeforeSave, $wasJustUnpublished, $notifyOld, $notifyRequested];
    }

    private function saveTakingSeatMap(Event $event): void
    {
        // A one-time event that moves takes its seat map with it. Recurring events are excluded:
        // their occurrences are generated from the pattern and each date already has its own map,
        // so shifting starts_at is not a rename of a single occurrence.
        $seatingOldDate = ($event->seating_plan_id && empty($event->days_of_week) && $event->isDirty('starts_at'))
            ? (new Occurrences($event))->saleEventDateFor($event->getOriginal('starts_at'))
            : null;

        $event->save();

        if ($seatingOldDate) {
            app(SeatingMapService::class)
                ->rekeyOccurrence($event, $seatingOldDate, $event->saleEventDateFromStartsAt());
        }
    }

    private function confirmTicketPreset(?TicketPreset $presetToConfirm, Event $event): void
    {
        // The preset the form named is kept only if the tickets just saved still are that preset: a
        // chip left lit over a payment method this person's account could not take, or a change
        // the page did not see, would otherwise link the event to prices it does not have.
        if (! empty($presetToConfirm)) {
            $stillMatches = $presetToConfirm->matches($event->fresh(['tickets']));
            if (! $stillMatches) {
                DB::table('events')->where('id', $event->id)->update(['ticket_preset_id' => null]);
                $event->ticket_preset_id = null;
                $event->syncOriginalAttribute('ticket_preset_id');
            }
        }
    }

    private function syncParts(EventFields $fields, Event $event, SaveEventInput $input): void
    {
        // The FAQ is the agenda's neighbour: written only when a door sent it (Save\FaqRows).
        if ($input->faqs !== null) {
            app(SyncFaqs::class)->handle($input->faqs, $event, $input->actor);
        }

        // Save event parts
        $partsData = StoredRows::layOver($fields->input('event_parts', []), fn () => $event->parts()->get(), fn (EventPart $row) => StoredRows::part($row));
        $partIds = [];
        foreach ($partsData as $index => $partData) {
            if (empty($partData['name'])) {
                continue;
            }
            if (! empty($partData['id'])) {
                $part = EventPart::find($partData['id']);
                if ($part && $part->event_id == $event->id) {
                    $partFields = ['name' => $partData['name'], 'sort_order' => $index];
                    // Only what was sent. Read with "?? null", a field the form did not post was
                    // deleted - and the form left a part's times off the page whenever "Show times"
                    // was unticked, so hiding a column deleted its contents. A field sent empty is
                    // still cleared. AgendaSettingsTest.
                    foreach (['description', 'start_time', 'end_time'] as $optional) {
                        if (array_key_exists($optional, $partData)) {
                            $partFields[$optional] = $partData[$optional];
                        }
                    }
                    $part->update($partFields);
                    $partIds[] = $part->id;
                }
            } else {
                $part = EventPart::create([
                    'event_id' => $event->id,
                    'name' => $partData['name'],
                    'description' => $partData['description'] ?? null,
                    'start_time' => $partData['start_time'] ?? null,
                    'end_time' => $partData['end_time'] ?? null,
                    'sort_order' => $index,
                ]);
                $partIds[] = $part->id;
            }
        }
        // Delete removed parts
        $event->parts()->whereNotIn('id', $partIds)->delete();
    }

    /**
     * What is worked out once the event and everything beside it is stored.
     *
     * @return array{0: ?int, 1: ?int} how many attendees were told of a change, and how many of those are on the interest list
     */
    private function afterSave(EventFields $fields, Event $event, $currentRole, $user, bool $wasDraftBeforeSave, bool $wasJustUnpublished, ?array $notifyOld, bool $notifyRequested): array
    {
        $event->load(['tickets', 'addons', 'roles']);
        $notified = [null, null];

        // A draft a calendar sync was holding, published on the form: the owner's decision, which
        // the sync honours for the text it was made on (CalendarArrival).
        if ($wasDraftBeforeSave && ! $event->is_draft) {
            CalendarArrival::decide($event, auth()->id(), CalendarArrival::DECISION_PUBLISHED);
        }

        // An event the operator's page lists is read again when its text is saved, so taking the
        // passcode out here takes it off that list (CalendarExposureWatch). Only one already
        // listed: the sweep finds the rest.
        if (CalendarExposureWatch::tablesReady() && CalendarExposure::where('event_id', $event->id)->exists()) {
            CalendarExposureWatch::record($event);
        }

        $this->outside->announce($event, $currentRole, $wasDraftBeforeSave, $wasJustUnpublished);

        // Audit log: single chokepoint for every create/update path (web, API,
        // imports, webhooks). wasRecentlyCreated distinguishes insert from update.
        AuditService::log(
            $event->wasRecentlyCreated ? AuditService::EVENT_CREATE : AuditService::EVENT_UPDATE,
            $user?->id,
            'Event',
            $event->id,
            null,
            null,
            $event->name,
        );

        // Notify registered attendees of a material change (issue #94). $event is reloaded above, so
        // $event->venue reflects the NEW venue. Date changes only fire for non-recurring events; venue /
        // online-link changes fire for all (recurring scoped to upcoming occurrences in the notifier).
        if ($notifyOld && ! $event->is_draft && ! $wasDraftBeforeSave) {
            $changes = EventChangeNotifier::detectMaterialChanges($notifyOld, [
                'starts_at' => $event->starts_at,
                'duration' => $event->duration,
                'days_of_week' => $event->days_of_week,
                'event_url' => $event->event_url,
                'venue_id' => $event->venue?->id,
                'venue_name' => $event->venue?->getDisplayName(),
            ]);

            if (! empty($changes)) {
                // Bump the iCal sequence so subscribed calendars pick up the change.
                $event->forceFill(['ical_sequence' => (int) $event->ical_sequence + 1])->saveQuietly();

                if ($notifyRequested) {
                    $notified = $this->outside->notifyAttendees($event, $changes, $fields->input('notify_message'));
                }
            }
        }

        // The schedules are settled now: a correction written for another language than the one
        // the event is now translated into (it moved venue) is given back to app:translate.
        (new EventTranslations($event))->dropCorrectionsInAnotherLanguage();

        return $notified;
    }
}
