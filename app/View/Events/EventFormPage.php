<?php

namespace App\View\Events;

use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\EventInterest;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Events\EventStock;
use App\Services\Events\DefaultCategory;
use App\Services\Events\EventChangeNotifier;
use App\Services\Events\EventRights;
use App\Services\Events\LinkRights;
use App\Services\Events\PerformerAdding;
use App\Services\Events\ToolHandoff;
use App\Services\Imports\ImportOptions;
use App\Services\Participants\ParticipantDirectory;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\SchedulePlan;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\TicketPresets;
use App\Services\Venues\VenueUtils;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use App\View\RefusedPost;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The event form's page (event/edit), new or open: a page view-model for EventController's create()
 * and edit(), which keep the doors (who may open it, which schedule, the onboarding stamp) and hand
 * the view what this returns.
 */
final class EventFormPage
{
    /**
     * A new event's form (EventController::create()): a blank event on the schedule's defaults, or
     * the copy a Clone or a template left ($clonedData, the session's `cloned_event`).
     *
     * @param  mixed  $pendingRequest  the session's `pending_request`: the schedule a visitor was asking
     * @param  mixed  $date  the day pressed on the calendar (the address's `date`)
     * @param  array|null  $handoff  an agenda or a flyer from a free tool (ToolHandoff::forForm()), never with a copy
     */
    public function forNew(User $user, Role $role, $subdomain, ?array $clonedData, $pendingRequest, $date, RefusedPost $refused, ?array $handoff = null): array
    {
        $venue = $role->isVenue() ? $role : null;

        // Whether this is the person's first event, which slims the form down to what a first
        // event needs. Worked out from the data rather than from the onboarding_event_redirect
        // flash EventController::create() reads: a flash is consumed by the first GET, so a save
        // the server refuses (the FormRequest redirects back here) or a refresh would drop the step
        // indicator and the simpler form at exactly the moment someone is struggling with it. Same
        // definition as the funnel's saved_event stage (GrowthExportService, createdEvents).
        $isFirstEventRun = ! $pendingRequest
            && ! is_demo_mode()
            && $user->createdEvents()->doesntExist()
            // A team member the owner's preset switch binds adds events on the owner's account
            // (SaveEvent), so they would never stop counting as having made none.
            && ! TicketPresets::lockedFor($user, $role);

        $event = new Event;
        $event->user_id = $user->id;
        $event->setVisibilityState((new SchedulePlan($role))->defaultEventVisibility());
        $selectedMembers = [];
        $clonedFlyerImage = null;
        $clonedFlyerImageUrl = null;
        $presetCopiedFrom = null;
        $defaultPromoCodes = [];

        if ($clonedData) {
            [$venue, $selectedMembers, $clonedFlyerImage, $clonedFlyerImageUrl, $presetCopiedFrom, $defaultPromoCodes]
                = $this->fillFromCopy($event, $clonedData, $user, $role);
        } else {
            [$selectedMembers, $defaultPromoCodes] = $this->fillWithDefaults($event, $user, $role, $isFirstEventRun);
        }

        // "Add performers to events" off (PerformerAdding): a copy or a template carries no
        // performers, the schedule itself aside, and a visitor's request adds none.
        $addingPerformersOff = PerformerAdding::isOffFor($role);
        if ($addingPerformersOff) {
            $selectedMembers = $this->onlyTheSchedule($selectedMembers, $role);
        }

        // Pre-populate pending request talent as a member
        if ($pendingRequest && ! $addingPerformersOff) {
            $pendingRole = Role::whereSubdomain($pendingRequest)->first();
            if ($pendingRole && $pendingRole->isTalent() && ! in_array($pendingRole->id, array_column($selectedMembers, 'id'))) {
                $selectedMembers[] = $pendingRole->toData();
            }
        }

        if ($date) {
            // Parse the date in the schedule's timezone and set default time to 20:00 so the
            // default matches how the time will be captured (schedule-anchored), not the editor's
            // personal account timezone.
            $defaultTz = $role->timezone ?? $user->timezone ?? config('app.timezone');
            $event->starts_at = Carbon::createFromFormat('Y-m-d', $date, $defaultTz)
                ->setTime(20, 0, 0)
                ->setTimezone('UTC')
                ->format('Y-m-d H:i:s');
        }

        // Get cloned parts if available
        $clonedParts = ($clonedData && isset($clonedData['parts'])) ? $clonedData['parts'] : [];

        // A free tool's work (ToolHandoff): the agenda maker's name, times and items as the agenda's
        // parts, or the flyer maker's details, venue and picture, with a short guide above the form
        // (event/partials/handoff-guide).
        $filled = $handoff && ! $clonedData ? ToolHandoff::fillNewEvent($event, $handoff, $role, $user) : [];
        $clonedParts = $filled['parts'] ?? $clonedParts;

        return $this->pickers($user, $role, $event, $venue) + $this->curatorsOfCopy($clonedData) + [
            'role' => $role,
            'effectiveRole' => $role,
            'user' => $user,
            'event' => $event,
            'subdomain' => $subdomain,
            'title' => $isFirstEventRun ? __('messages.next_step_add_first_event') : __('messages.add_event'),
            'isFirstEventRun' => $isFirstEventRun,
            // The places events can be brought in from, above the form (<x-import-options>): on
            // someone's first event, on a schedule that has none, and not over a copy.
            'showImportBand' => $isFirstEventRun && ! $clonedData && ! $filled && ImportOptions::scheduleIsEmpty($role),
            'handoffGuide' => $filled['guide'] ?? null,
            // The flyer maker's venue for the form's new venue fields, where it happens, and its picture.
            'handoffVenue' => $venue ? null : ($filled['venue'] ?? null),
            'handoffWhere' => $filled['where'] ?? null,
            'handoffFlyer' => $filled['flyer'] ?? null,
            'presetState' => TicketPresets::formState($role, $event, $user, $presetCopiedFrom),
            'selectedVenue' => $venue,
            'selectedMembers' => $selectedMembers,
            'event_categories' => get_translated_categories($role),
            'isCloned' => $clonedData !== null,
            'copiedLineup' => $addingPerformersOff ? null : $this->copiedLineup($clonedData, $role),
            'addingPerformersOff' => $addingPerformersOff,
            'clonedParts' => $clonedParts,
            // The FAQ row (event/partials/faq-editor): a copy's questions, or none.
            'refusedPost' => $refused,
            'faqEditor' => (new FaqEditor($user, $role, $event, $refused, $isFirstEventRun))->state($clonedData['faqs'] ?? null),
            'clonedFlyerImage' => $clonedFlyerImage,
            'clonedFlyerImageUrl' => $clonedFlyerImageUrl,
            'polls' => collect(),
            'defaultPromoCodes' => $defaultPromoCodes,
        ];
    }

    /**
     * The source of a Duplicate and the performers it carried over, or null: the form says so
     * when the copy is renamed and still lists them (event-edit.js, copiedLineupNotice). An
     * organiser who made each week's show from last week's credited one band on five events.
     * Null for a template and for a copy with no performers but the schedule itself.
     *
     * @return array{name: string, ids: array<int, string>}|null
     */
    private function copiedLineup(?array $clonedData, Role $role): ?array
    {
        $name = $clonedData['copied_from']['name'] ?? null;

        if (! is_string($name) || trim($name) === '') {
            return null;
        }

        $own = UrlUtils::encodeId($role->id);
        $ids = collect($clonedData['selected_members'] ?? [])
            ->pluck('id')
            ->filter(fn ($id) => is_string($id) && $id !== '' && $id !== $own)
            ->values()
            ->all();

        return $ids === [] ? null : ['name' => $name, 'ids' => $ids];
    }

    /**
     * The performers a new event keeps when its schedule has adding them off: none but the
     * schedule itself (an event schedule is on its own events).
     */
    private function onlyTheSchedule(array $selectedMembers, Role $role): array
    {
        $own = UrlUtils::encodeId($role->id);

        return array_values(array_filter($selectedMembers, fn ($member) => (string) ($member['id'] ?? '') === $own));
    }

    /**
     * A copy's form: the event as the payload left it (a Clone, or a template), on this schedule.
     * Hands back, in this order, the venue, the performers, the flyer's file and its address, the
     * name of the source when a bound member's copy fell back to the default preset, and that
     * preset's promo codes.
     */
    private function fillFromCopy(Event $event, array $clonedData, User $user, Role $role): array
    {
        $presetCopiedFrom = null;
        $defaultPromoCodes = [];

        // Populate event with cloned data
        foreach ($clonedData['event'] as $key => $value) {
            $event->$key = $value;
        }
        $event->user_id = $user->id;
        $event->creator_role_id = $role->id;
        // A clone starts at the schedule's default visibility (same as a fresh event),
        // rather than inheriting the source event's visibility from the cloned payload.
        $event->setVisibilityState((new SchedulePlan($role))->defaultEventVisibility());

        // Set cloned tickets
        $event->tickets = collect(array_map(function ($ticketData) { // @phpstan-ignore assign.propertyReadOnly (an attribute laid over the relation for the form, never saved)
            $ticket = new Ticket;
            foreach ($ticketData as $key => $value) {
                $ticket->$key = $value;
            }

            return $ticket;
        }, $clonedData['tickets']));

        // Set cloned add-ons
        if (! empty($clonedData['addons'])) {
            $event->addons = array_map(function ($addonData) { // @phpstan-ignore assign.propertyReadOnly (an attribute laid over the relation for the form, never saved)
                $addon = new Ticket;
                foreach ($addonData as $key => $value) {
                    $addon->$key = $value;
                }
                $addon->is_addon = true;

                return $addon;
            }, $clonedData['addons']);
        }

        // Set cloned venue
        if ($clonedData['venue_id']) {
            $venueId = UrlUtils::decodeId($clonedData['venue_id']);
            $venue = Role::find($venueId);
        } else {
            $venue = null;
        }

        // Set cloned members
        $selectedMembers = $clonedData['selected_members'] ?? [];

        // Resolve the cloned flyer for preview. The new event keeps a null
        // flyer_image_url; the raw filename rides along in clone_flyer_image and
        // is copied to a fresh file in SaveEvent on submit.
        $clonedFlyerImage = $clonedData['flyer_image_filename'] ?? null;
        $clonedFlyerImageUrl = $clonedFlyerImage ? $event->getFlyerImageUrlAttribute($clonedFlyerImage) : null;

        // The source's preset, only if it is this schedule's own (a copy can be made through
        // another schedule, and a template can outlive its preset). A team member the preset
        // switch binds starts from that preset, or from the default with a word about why.
        $clonedPreset = TicketPresets::find($role, $clonedData['event']['ticket_preset_id'] ?? null);
        $event->ticket_preset_id = $clonedPreset?->id;
        if (TicketPresets::lockedFor($user, $role)) {
            if (! $clonedPreset) {
                $presetCopiedFrom = $clonedData['event']['name'] ?? null;
                $clonedPreset = TicketPresets::defaultFor($role);
            }
            if ($clonedPreset) {
                $defaultPromoCodes = TicketPresets::applyToModel($event, $clonedPreset);
            }
            // A preset's ticket types carry no seating bands.
            $event->seating_plan_id = null;
        } elseif ($clonedPreset && ! $clonedPreset->matches($event)) {
            // The copy has the source's tickets, which are not the preset's any more (it changed
            // since, or the source was edited by hand): its chip lit over them would name prices
            // the copy does not have.
            $event->ticket_preset_id = null;
        }

        return [$venue, $selectedMembers, $clonedFlyerImage, $clonedFlyerImageUrl, $presetCopiedFrom, $defaultPromoCodes];
    }

    /**
     * A blank event's form: the schedule's currency, payment method, default preset and category,
     * and the way people signed up to its last event. Hands back the performers (an event
     * schedule's own) and the default preset's promo codes.
     */
    private function fillWithDefaults(Event $event, User $user, Role $role, bool $isFirstEventRun): array
    {
        $schedule = $role->isTalent() ? $role : null;
        $selectedMembers = [];
        $defaultPromoCodes = [];

        // Default behavior for new event: the schedule's default ticket preset, if it has one
        // (Tickets > Ticket presets, which took over from roles.default_tickets).
        $event->ticket_currency_code = MoneyUtils::getCurrencyForCountry($role->country_code);
        $event->payment_method = payment_gateways()->defaultMethodFor($user, $event->ticket_currency_code);
        $event->tickets = collect([new Ticket]); // @phpstan-ignore assign.propertyReadOnly (an attribute laid over the relation for the form, never saved)

        $defaultPreset = TicketPresets::defaultFor($role);
        if ($defaultPreset) {
            // The preset's own payment method wins: that is the owner's explicit choice.
            // DEFAULT_PAYMENT_METHOD only fills the gap where it does not name one.
            $defaultPromoCodes = TicketPresets::applyToModel($event, $defaultPreset);
        }

        // Set default category: prefer role's default (only if still enabled),
        // fall back to last event's category.
        if ($defaultCategoryId = DefaultCategory::idFor($role)) {
            $event->category_id = $defaultCategoryId;
        } else {
            $lastEvent = Event::where('user_id', $user->id)
                ->whereNotNull('category_id')
                ->orderBy('id', 'desc')
                ->first();
            if ($lastEvent) {
                $event->category_id = $lastEvent->category_id;
            }
        }

        // Start a new event in whatever mode this SCHEDULE last used.
        //
        // The mode radio defaults to "external" (a registration URL somewhere else), so a
        // venue that sells tickets every week had to flip it on every single event, and
        // nothing on a first visit suggested selling here was possible at all. Only 144 of
        // the 438 schedules that publish an event have ever created a ticket type.
        //
        // Read off the schedule's own last event rather than flipped on by type, so it can
        // only ever turn on for someone who has already done it once. A schedule that has
        // never sold is untouched, which is what keeps this from creating a stray ticket
        // type on every new event in the app.
        $lastMode = Event::whereHas('roles', fn ($q) => $q->where('roles.id', $role->id))
            ->orderBy('id', 'desc')
            ->first(['id', 'tickets_enabled', 'rsvp_enabled']);

        // A default preset that says how people sign up decides it instead; the one copied
        // from the old single default never said, and keeps this rule.
        if ($lastMode && ! $defaultPreset?->kind) {
            $event->tickets_enabled = (bool) $lastMode->tickets_enabled;
            $event->rsvp_enabled = (bool) $lastMode->rsvp_enabled;
        }

        // The seller fast lane: somebody who signed up from a page about selling starts their
        // first event on Sell tickets, the tile they would otherwise have to find. Only where
        // nothing else has said how people sign up (no earlier event, no preset that says).
        // A schedule that cannot sell priced tickets yet still gets the tile: typing a price
        // then shows the paywall and its "Save and start free trial", which is the way in.
        if ($isFirstEventRun && ! $lastMode && ! $defaultPreset?->kind && $user->arrivedToSell()) {
            $event->tickets_enabled = true;
            $event->rsvp_enabled = false;
        }

        if ($schedule) {
            $selectedMembers = [$schedule->toData()];
        }

        return [$selectedMembers, $defaultPromoCodes];
    }

    /** Asked of the event first: hardly any has one, and then who is asking is no query. */
    private function withheldSchedules(User $user, Event $event): Collection
    {
        $withheld = LinkRights::withheldSchedules($event);

        return $withheld->isNotEmpty() && (new EventRights($user))->runsEvent($event) ? $withheld : collect();
    }

    /**
     * An event's form (EventController::edit()), on the schedule it is opened from ($role) and the
     * one that made it ($effectiveRole, whose sub-schedules and categories it offers).
     *
     * @param  array  $onScreen  the calendar month the Edit link was pressed on (monthOnScreen())
     */
    public function forOpen(User $user, Role $role, Role $effectiveRole, Event $event, $subdomain, array $onScreen, RefusedPost $refused): array
    {
        if ($event->tickets->count() == 0) {
            $event->tickets = collect([new Ticket]); // @phpstan-ignore assign.propertyReadOnly (an attribute laid over the relation for the form, never saved)
        }

        $venue = $event->venue;
        $selectedMembers = [];
        foreach ($event->roles as $each) {
            if ($each->isTalent()) {
                $selectedMembers[] = $each->toData();
            }
        }

        $title = __('messages.edit_event');

        $pendingVideos = $event->exists ? $event->pendingVideos()->with(['eventPart', 'user'])->get() : collect();
        $approvedVideos = $event->exists ? $event->approvedVideos()->with(['eventPart', 'user'])->get() : collect();
        $pendingComments = $event->exists ? $event->pendingComments()->with(['eventPart', 'user'])->get() : collect();
        $approvedComments = $event->exists ? $event->approvedComments()->with(['eventPart', 'user'])->get() : collect();
        $pendingPhotos = $event->exists ? $event->pendingPhotos()->with(['eventPart', 'user'])->get() : collect();
        $approvedPhotos = $event->exists ? $event->approvedPhotos()->with(['eventPart', 'user'])->get() : collect();
        $polls = $event->exists ? $event->polls()->withCount('votes')->get() : collect();

        // How many people asked to be told when this event sells tickets. Shown on the Tickets
        // panel, where it is an argument for adding a ticket type rather than a statistic: a
        // generic "add a ticket type" nudge cannot say that anyone is waiting, and this can.
        // Distinct on email, so somebody who asked about three occurrences of a recurring event
        // counts once.
        $interestCount = $event->exists
            ? EventInterest::where('event_id', $event->id)->confirmed()->distinct()->count('email')
            : 0;

        // Once the event has taken money its currency is locked (see EventController::update()). Both Currency
        // selects render disabled with a note, and a disabled select posts nothing, so the save
        // keeps the stored value.
        $currencyLocked = $event->exists && (new EventStock($event))->hasSettledMoney();

        return $this->pickers($user, $role, $event, $venue) + [
            'presetState' => TicketPresets::formState((new EventSelling($event))->ticketingRole() ?? $role, $event, $user),
            'interestCount' => $interestCount,
            'currencyLocked' => $currencyLocked,
            // Posted back as return_month, for EventController::update() to come back to (monthEditedFrom()).
            'returnMonth' => $onScreen ? sprintf('%04d-%02d', $onScreen['year'], $onScreen['month']) : null,
            'role' => $role,
            'effectiveRole' => $effectiveRole,
            'user' => $user,
            'event' => $event,
            'subdomain' => $subdomain,
            'title' => $title,
            'selectedVenue' => $venue,
            'selectedMembers' => $selectedMembers,
            // Schedules it was put on before anybody ran them, for the event's own people alone.
            'withheldSchedules' => $this->withheldSchedules($user, $event),
            // The event's own schedule has adding performers off: the tab only takes them off.
            'addingPerformersOff' => PerformerAdding::isOffForEvent($event, $effectiveRole),
            'event_categories' => get_translated_categories($effectiveRole),
            'pendingVideos' => $pendingVideos,
            'approvedVideos' => $approvedVideos,
            'pendingComments' => $pendingComments,
            'approvedComments' => $approvedComments,
            'pendingPhotos' => $pendingPhotos,
            'approvedPhotos' => $approvedPhotos,
            'polls' => $polls,
            // Attendee change-notification UX (issue #94): the confirm dialog only appears when the
            // event has registrants and the schedule can actually send email.
            'registrantCount' => EventChangeNotifier::recipientCount($event),
            // Counted separately, never folded into registrantCount: that number is labelled
            // "registered attendees" in the confirm dialog, and somebody who left an address on a
            // public page is not one. It gates the prompt so an event with an interest list and no
            // sales is still offered the notification - which, before this, it never was.
            'interestedCount' => EventChangeNotifier::interestedCount($event),
            'scheduleHasEmailSettings' => EventChangeNotifier::canMailBuyers($event),
            'attendeesNotifiedAt' => optional($event->attendees_notified_at)->toIso8601String(),
            // The FAQ row (event/partials/faq-editor); a booking has none.
            'refusedPost' => $refused,
            'faqEditor' => $event->isAppointment() ? null : (new FaqEditor($user, $role, $event, $refused))->state(),
        ];
    }

    /**
     * What the venue and performer pickers offer, the same on a new and an open event.
     */
    private function pickers(User $user, Role $role, Event $event, ?Role $venue): array
    {
        $roles = $user->roles()->get();

        [$venues, $duplicateVenueGroupCount] = $this->venueOptions($roles, $venue);

        $members = $roles->filter(function ($item) {
            return $item->isTalent();
        })->map(function ($item) {
            return $item->toData();
        });

        $members = array_values($members->sortBy('name')->toArray());

        // The Participants tab's side of this form: its bookings not on an event yet join the
        // picker, and each saved Lineup row links to the schedule's booking details about them.
        // Editors only: a booking is the team's.
        $participantBookingLinks = [];
        if ($user->isEditor($role->subdomain)) {
            $members = array_merge($members, ParticipantDirectory::pickerBookings($role));
            $participantBookingLinks = ParticipantDirectory::bookingLinksForEvent($role, $event);
        }

        $currencies = file_get_contents(base_path('storage/currencies.json'));
        $currencies = json_decode($currencies);

        return [
            'roles' => $roles,
            'venues' => $venues,
            'recentVenueIds' => $this->recentVenueIds($role, $venues),
            'duplicateVenueGroupCount' => $duplicateVenueGroupCount,
            'members' => $members,
            'participantBookingLinks' => $participantBookingLinks,
            'currencies' => $currencies,
        ];
    }

    /**
     * The curator schedules a copy is ticked to be listed on, with their sub-schedules.
     */
    private function curatorsOfCopy(?array $clonedData): array
    {
        // Prepare curator data for cloned event
        //
        // Not the source's venue or its performers. The payload's "curators" is every schedule the
        // source was on (Event::curators() has no type filter), and each one carried here is a
        // ticked box under "Also list on". The venue reaches the copy through the venue field and
        // the performers through the Participants tab, and those decide them: ticked here as
        // well, a copy given another venue was saved at both, and showed whichever of the two the
        // database returned first, and a performer removed from the copy stayed on it. Done here
        // and not in ClonePayload::of(), because a stored template holds the old
        // payload and comes through this loop too.
        $clonedCurators = collect([]);
        $clonedCuratorGroups = [];
        if ($clonedData && isset($clonedData['curators'])) {
            foreach ($clonedData['curators'] as $curatorId) {
                $curatorIdDecoded = UrlUtils::decodeId($curatorId);
                $curator = Role::find($curatorIdDecoded);
                if ($curator && ! $curator->isVenue() && ! $curator->isTalent()) {
                    $clonedCurators->push($curator);
                    if (isset($clonedData['curator_groups'][$curatorId])) {
                        $clonedCuratorGroups[$curatorId] = $clonedData['curator_groups'][$curatorId];
                    }
                }
            }
        }

        return [
            'clonedCurators' => $clonedCurators,
            'clonedCuratorGroups' => $clonedCuratorGroups,
        ];
    }

    /**
     * The venue schedules the event form's picker offers, plus how many duplicate groups were
     * collapsed out of it.
     *
     * Imports and calendar sync invent venue schedules, so the same room routinely appears
     * several times - and two rows with the same name and no email render as byte-identical
     * options, which is what users report as "the venue is listed twice". VenueUtils collapses
     * a group only when every loser is an empty shell, so two genuinely different venues that
     * share a name and city both survive.
     *
     * $selected is appended back if the collapse dropped it: the picker is hidden while a venue
     * is chosen, but Remove reveals it against this same server-rendered list, and the venue
     * just removed has to still be re-pickable.
     *
     * @return array{0: array, 1: int}
     */
    private function venueOptions($roles, ?Role $selected): array
    {
        $venues = $roles->filter(function ($item) {
            if ($item->pivot->level == 'follower' && ! (new ScheduleAccess($item))->acceptEventRequests()) {
                return false;
            }

            return $item->isVenue();
        });

        // Groups the user marked "Not duplicates" on the merge page stay expanded here, or we
        // would keep hiding a venue they explicitly kept - and the merge page has stopped
        // offering it, so they would have no way to get it back.
        $dismissedHashes = DismissedVenueMergeSuggestion::where('user_id', auth()->id())
            ->whereNull('role_id')
            ->pluck('venue_ids_hash')
            ->all();

        [$venues, $duplicateGroupCount] = VenueUtils::collapseDuplicates($venues, $dismissedHashes);

        // Never re-offer a venue that has been merged away or deleted: Event::venue() has no
        // is_deleted filter, so $selected can be a dead row on the edit form.
        if ($selected && ! $selected->is_deleted && ! $venues->contains('id', $selected->id)) {
            $venues->push($selected);
        }

        $venues = array_values(
            $venues->map(fn ($item) => $item->toData())->sortBy('name')->toArray()
        );

        return [$venues, $duplicateGroupCount];
    }

    /**
     * The venues this schedule's newest events were at, newest first, as the ids the picker's own
     * rows carry. The form offers them above the full list: someone who plays the same three
     * rooms should not scroll an alphabetical list of forty for each event.
     *
     * Empty when the list is short enough to be its own shortcut, and for a venue schedule,
     * whose venue is fixed.
     *
     * @param  array<int, array<string, mixed>>  $venues  what venueOptions() returned
     * @return array<int, string>
     */
    private function recentVenueIds(Role $role, array $venues): array
    {
        $ids = collect($venues)->pluck('id')->map(fn ($id) => UrlUtils::decodeId($id))->filter()->values();

        if ($role->isVenue() || $ids->count() < 4) {
            return [];
        }

        return DB::table('event_role as venue_link')
            ->join('event_role as own_link', 'own_link.event_id', '=', 'venue_link.event_id')
            ->where('own_link.role_id', $role->id)
            ->whereIn('venue_link.role_id', $ids)
            ->groupBy('venue_link.role_id')
            ->selectRaw('venue_link.role_id as venue_id, MAX(venue_link.event_id) as latest_event_id')
            ->orderByDesc('latest_event_id')
            ->limit(3)
            ->pluck('venue_id')
            ->map(fn ($id) => UrlUtils::encodeId($id))
            ->all();
    }
}
