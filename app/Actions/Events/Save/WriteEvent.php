<?php

namespace App\Actions\Events\Save;

use App\Actions\Events\SaveEventInput;
use App\Models\CalendarExposure;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\Role;
use App\Models\TicketPreset;
use App\Services\Admin\AuditService;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\CalendarExposureWatch;
use App\Services\Events\EventChangeNotifier;
use App\Services\Events\EventTranslations;
use App\Services\Events\Occurrences;
use App\Services\Seating\SeatingMapService;
use App\Services\Storage\PendingFiles;
use App\Services\Ticketing\EventTickets;
use App\Services\Ticketing\TicketPresets;
use App\Support\ModelsAsTheyWere;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The rows of an event's save, all of them or none, in one transaction: the venue and the performers,
 * the event, the schedules it is on, its tickets, its FAQ and agenda, and what is worked out from all
 * of them once they are stored. Nothing in it may leave the machine or touch a stored file. Those are
 * asked before it (SaveEvent::prepare()) or done after it (OutsideTheSave, and what the models' hooks
 * hand to AfterCommit), so a buyer waits for the event's rows as long as the database takes and no
 * longer, and a rollback takes everything back.
 *
 * The order of the locks is a checkout's, because the two meet on every busy event (lockRows()).
 */
final class WriteEvent
{
    /** A deadlock with somebody else's transaction is tried again, from everything as it was prepared. */
    private const ATTEMPTS = 3;

    public function __construct(
        private ResolveVenue $resolveVenue,
        private ResolveParticipants $resolveParticipants,
        private FillEvent $fill,
        private EventPictures $eventPictures,
        private SyncListings $syncListings,
        private SyncTicketSetup $syncTicketSetup,
    ) {}

    /**
     * @param  ?Closure(Event, array<string, int>): void  $beside  what the door writes in the same transaction (SaveEvent::handle())
     *
     * @throws Throwable when nothing was written, and only then
     */
    public function handle(PreparedEvent $save, PendingFiles $files, ?Closure $beside = null): WrittenEvent
    {
        $written = null;
        $committed = false;
        $tries = 0;
        $before = new ModelsAsTheyWere($save->event, $save->venue, $save->currentRole, $save->actor, $save->user);
        $sales = $this->salesThatMove($save);

        try {
            DB::transaction(function () use ($save, $files, $beside, $before, $sales, &$written, &$committed, &$tries) {
                DB::afterCommit(function () use (&$committed) {
                    $committed = true;
                });

                if ($tries++) {
                    $before->restore();
                }

                $this->lockRows($save->event, $sales);
                $written = $this->write($save, $files);

                if ($beside) {
                    $beside($written->event, $written->memberKeyMap);
                }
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

    /**
     * The sales a one-time event takes with it when it moves to another time, read ahead of the
     * transaction: a plain read inside it, before its locks, would make every later one see the
     * event as it was before them.
     *
     * @return list<int>
     */
    private function salesThatMove(PreparedEvent $save): array
    {
        $event = $save->event;
        $startsAt = $event && $save->fields->has('starts_at') ? $save->fields->input('starts_at') : $event?->starts_at;

        if (! $event || $event->days_of_week || ! $startsAt) {
            return [];
        }

        try {
            $timezone = $save->captureTimezone ?? $save->venue->timezone ?? $save->user->timezone ?? config('app.timezone');
            $stays = FillEvent::inUtc($startsAt, $timezone) === $event->starts_at;
        } catch (InvalidFormatException) {
            // No time at all, which the save refuses where it reads it.
            $stays = true;
        }

        return $stays ? [] : $event->sales()->orderBy('id')->pluck('id')->all();
    }

    /**
     * The rows a save shares with the people buying from the event, in the order they take them. A
     * payment, a refund and a cancelled order lock the sale and then its ticket; a checkout, a pass
     * booking and the box office lock every ticket of the event and then, for the sale they write,
     * the event itself. In another order the two would each hold what the other waits for, and the
     * database would end one of them: the save, which is tried again, or somebody's order. The
     * schedules come after them, as in WriteSchedule.
     *
     * The sales one by one, each found by its id, though in one statement. A list of ids is read as a
     * walk over the table when it names much of it, and that locks the place after the last sale,
     * where the next one is written: every buyer then waited for the save while it waited for them.
     *
     * @param  list<int>  $sales
     */
    private function lockRows(?Event $event, array $sales): void
    {
        if (! $event) {
            return;
        }

        foreach (array_chunk($sales, 500) as $ids) {
            DB::select('select `sales`.`id` from (select '.implode(' as `id` union all select ', $ids).' as `id`) as `moved` straight_join `sales` on `sales`.`id` = `moved`.`id` for update');
        }

        EventTickets::lock($event->id);
        Event::whereKey($event->id)->lockForUpdate()->value('id');
    }

    private function write(PreparedEvent $save, PendingFiles $files): WrittenEvent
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

        [$wasDraftBeforeSave, $wasJustUnpublished, $notifyOld] = $this->beforeSave($event, $isNewEvent);

        $this->saveTakingSeatMap($event);
        $this->eventPictures->stored($save->pictures, $files);

        $roles = $this->syncListings->handle($input->listing ?? ListingChoice::fromFields($fields), $event, $currentRole, $user, $venue, $roles, $roleIds, $reusedMemberIds, $save->keptNotNamed);

        $this->syncTicketSetup->handle($save->tickets, $event, $currentRole, $save->mayEditTickets, $save->ticketExtrasAllowed, $save->seatingAllowed, $save->addonPictures, $files);

        $this->confirmTicketPreset($presetToConfirm, $event);

        $this->syncParts($fields, $event, $input);

        $changes = $this->afterSave($event, $user, $wasDraftBeforeSave, $notifyOld);

        return new WrittenEvent($event, $roles, $this->resolveParticipants->memberKeyMap(), $isNewEvent, $wasDraftBeforeSave, $wasJustUnpublished, $changes);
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
     * @return array{0: bool, 1: bool, 2: ?array}
     */
    private function beforeSave(Event $event, bool $isNewEvent): array
    {
        // Capture draft transition before save() resets dirty tracking
        $wasDraftBeforeSave = $event->isDirty('is_draft') && $event->getOriginal('is_draft');
        $wasJustUnpublished = $event->isDirty('is_draft') && $event->getOriginal('is_draft') === false && $event->is_draft;

        // Snapshot OLD values for attendee change notifications + the iCal sequence bump (issue #94).
        // Captured for any existing, non-cancelled event update so a material change still advances the
        // iCal SEQUENCE even when the organizer chooses not to notify; the notification itself is
        // sent only when notify_attendees was set (OutsideTheSave). The venue is read here, before
        // roles()->sync() runs below, so $event->venue is still the OLD venue.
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

        return [$wasDraftBeforeSave, $wasJustUnpublished, $notifyOld];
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
        // An API update has read the parts it is laid over, and the webhook would tell those.
        $event->unsetRelation('parts');
    }

    /**
     * What is worked out once the event and everything beside it is stored.
     *
     * @return array what a ticket holder would be told changed, empty for nothing
     */
    private function afterSave(Event $event, $user, bool $wasDraftBeforeSave, ?array $notifyOld): array
    {
        $event->load(['tickets', 'addons', 'roles']);
        $changes = [];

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

        // What registered attendees may be told of a material change (issue #94). $event is reloaded above, so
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
            }
        }

        // The schedules are settled now: a correction written for another language than the one
        // the event is now translated into (it moved venue) is given back to app:translate.
        (new EventTranslations($event))->dropCorrectionsInAnotherLanguage();

        return $changes;
    }
}
