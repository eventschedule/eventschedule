<?php

namespace App\Http\Controllers;

use App\Exceptions\ContentModerationException;
use App\Http\Controllers\Traits\DeletesEventRecords;
use App\Http\Requests\EventCreateRequest;
use App\Http\Requests\EventUpdateRequest;
use App\Jobs\SendQueuedEmail;
use App\Mail\EventAccepted;
use App\Mail\EventChanged;
use App\Mail\EventDeclined;
use App\Models\AnalyticsEventsDaily;
use App\Models\AppointmentType;
use App\Models\DismissedVenueMergeSuggestion;
use App\Models\Event;
use App\Models\EventFeedItem;
use App\Models\EventInterest;
use App\Models\EventPoll;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\DeletedEventNotification;
use App\Repos\EventRepo;
use App\Services\AppointmentService;
use App\Services\AuditService;
use App\Services\EmailService;
use App\Services\EventChangeNotifier;
use App\Services\EventLifecycleService;
use App\Services\OneSignalService;
use App\Services\Participants\ParticipantBookings;
use App\Services\Participants\ParticipantDirectory;
use App\Services\TicketPresets;
use App\Services\UsageTrackingService;
use App\Utils\AiImageIssuance;
use App\Utils\GalleryUtils;
use App\Utils\GeminiUtils;
use App\Utils\ImageUtils;
use App\Utils\ImportOptions;
use App\Utils\MoneyUtils;
use App\Utils\SetupGuide;
use App\Utils\UrlUtils;
use App\Utils\VenueUtils;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EventController extends Controller
{
    use DeletesEventRecords;

    protected $eventRepo;

    public function __construct(EventRepo $eventRepo)
    {
        $this->eventRepo = $eventRepo;
    }

    public function deleteImage(Request $request, $subdomain)
    {
        $event_id = UrlUtils::decodeId($request->hash);
        $event = Event::findOrFail($event_id);

        if ($request->user()->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if ($request->image_type == 'flyer') {
            if ($event->flyer_image_url) {
                $path = $event->getAttributes()['flyer_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $event->flyer_image_url = null;
                $event->save();
            }
        }

        if ($request->image_type == 'agenda') {
            if ($event->agenda_image_url) {
                $path = $event->getAttributes()['agenda_image_url'];
                if (config('filesystems.default') == 'local') {
                    $path = 'public/'.$path;
                }
                Storage::delete($path);

                $event->agenda_image_url = null;
                $event->save();
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('messages.deleted_image')]);
        }

        return redirect(route('event.edit', ['subdomain' => $subdomain, 'hash' => $request->hash]))
            ->with('message', __('messages.deleted_image'));
    }

    public function delete(Request $request, $subdomain, $hash)
    {
        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::findOrFail($event_id);

        if ($request->user()->cannot('delete', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Appointment bookings: hard-deleting would cascade-delete the Sale (refund trail). Cancel
        // the booking instead - it frees the slot and (Phase 6) notifies the guest.
        if ($event->appointment_type_id) {
            AuditService::log(AuditService::EVENT_CANCEL, $user->id, 'Event', $event->id, null, null, $event->name);
            app(EventLifecycleService::class)->cancelBooking($event);

            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'appointments']))
                ->with('message', __('messages.appointments_cancelled_message'));
        }

        // Same reasoning as the appointment branch above, for ticketed events: sales.event_id
        // cascades on delete, so this would destroy the buyers' sale rows outright - no refund
        // trail, no inventory release, no notice to anyone who paid. Cancelling the event keeps
        // the records and lets the owner notify attendees; deleting is for events nobody bought.
        //
        // Not just 'paid'. 'amount_mismatch' means money was taken and is waiting on an admin, and
        // an 'unpaid' leg may belong to a cart order whose Stripe session is still open - deleting
        // that event nulls the survivors' order_id (the new foreign key) and leaves the buyer able
        // to complete a payment for a sale row that no longer exists. Refunded and cancelled rows
        // are the refund trail this guard exists to keep.
        if ($event->sales()->exists()) {
            return redirect()->back()->with('error', __('messages.cannot_delete_event_with_sales'));
        }

        // Deleted on purpose: a feed that made it does not bring it back.
        EventFeedItem::dismissFor($event);
        $this->deleteEventRecord($event, $user);

        /*
        $role = $event->role;
        $venue = $event->venue;

        $roleEmails = $role->members()->pluck('email')->toArray();
        $venueEmails = $venue->members()->pluck('email')->toArray();
        $emails = array_unique(array_merge($roleEmails, $venueEmails));

        Notification::route('mail', $emails)->notify(new DeletedEventNotification($event, $user));
        */

        $data = [
            'subdomain' => $subdomain,
            'tab' => 'schedule',
        ];

        return redirect(route('role.view_admin', $data))
            ->with('message', __('messages.event_deleted'));
    }

    /**
     * Soft-cancel an event: retain the row (and its sales / refund trail), mark it cancelled, stop
     * advertising it, remove it from synced calendars, and optionally notify registered attendees.
     * What that involves, and in which order, is EventLifecycleService::cancel().
     */
    public function cancel(Request $request, $subdomain, $hash)
    {
        $user = $request->user();
        $event = Event::findOrFail(UrlUtils::decodeId($hash));

        if ($user->cannot('delete', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // An appointment booking is cancelled through its sale, so the slot frees and the guest is
        // emailed. An event that is already cancelled is left as it is. Both answer the same way.
        app(EventLifecycleService::class)->cancel(
            $event,
            $user->id,
            notifyAttendees: $request->boolean('notify_attendees'),
            note: $request->input('notify_message'),
        );

        return redirect()->back()->with('message', __('messages.event_cancelled_flash'));
    }

    /**
     * Restore a previously cancelled event: clear the cancelled state, re-open sales, and re-add it to
     * synced calendars. Does not re-email attendees (avoids a second surprise blast).
     */
    public function restore(Request $request, $subdomain, $hash)
    {
        $user = $request->user();
        $event = Event::findOrFail(UrlUtils::decodeId($hash));

        // Restore reverses a cancellation, so it requires the same authority as cancelling (delete).
        if ($user->cannot('delete', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (app(EventLifecycleService::class)->restore($event, $user->id) === EventLifecycleService::NOT_CANCELLED) {
            return redirect()->back();
        }

        return redirect()->back()->with('message', __('messages.event_restored'));
    }

    /**
     * Render the attendee change-notification email for the current (unsaved) form values so the
     * organizer can preview what attendees will receive before sending. Editor-only; the note is
     * length-capped and HTML-escaped in the email template.
     */
    public function notifyPreview(Request $request, $subdomain, $hash)
    {
        $user = $request->user();
        $event = Event::with(['roles'])->findOrFail(UrlUtils::decodeId($hash));

        if ($user->cannot('update', $event)) {
            abort(403);
        }

        // A cancelled event never sends change notifications, so there is nothing to preview.
        if ($event->is_cancelled) {
            abort(403);
        }

        $request->validate(['notify_message' => 'nullable|string|max:280', 'venue_id' => 'nullable|string']);

        $role = $event->getRoleWithEmailSettings();
        $note = $request->input('notify_message');
        $tz = $role && $role->timezone ? $role->timezone : $event->getEffectiveTimezone();

        // Build an unsaved "new" event from the submitted form values for a representative preview.
        $new = clone $event;
        if ($request->filled('name')) {
            $new->name = $request->input('name');
        }
        if ($request->filled('event_date') && $request->filled('start_time')) {
            try {
                $new->starts_at = Carbon::parse($request->input('event_date').' '.$request->input('start_time'), $tz)
                    ->utc()->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                // Leave the original start time if the submitted values can't be parsed.
            }
        }
        if ($request->filled('duration')) {
            $new->duration = (float) $request->input('duration');
        }
        if ($request->has('event_url')) {
            $new->event_url = $request->input('event_url');
        }

        $oldVenueName = optional($event->venue)->getDisplayName();

        // The preview form submits the encoded venue id (like the main form) so a venue change or an
        // in-person <-> online switch is reflected in the preview. A submitted venue_name with no id
        // means a brand-new, unsaved venue, so use a non-numeric 'new:' proxy that still differs from
        // the old id (detectMaterialChanges treats venue_id as a truthy boolean and a !== operand).
        $newInPerson = $request->filled('venue_name');
        $newVenueName = $newInPerson ? $request->input('venue_name') : null;
        $newVenueId = $newInPerson
            ? ($request->filled('venue_id') ? UrlUtils::decodeId($request->input('venue_id')) : 'new:'.$newVenueName)
            : null;

        $changes = EventRepo::detectMaterialChanges([
            'starts_at' => $event->starts_at,
            'duration' => $event->duration,
            'timezone' => $event->timezone,
            'days_of_week' => $event->days_of_week,
            'event_url' => $event->event_url,
            'venue_id' => optional($event->venue)->id,
            'venue_name' => $oldVenueName,
        ], [
            'starts_at' => $new->starts_at,
            'duration' => $new->duration,
            'days_of_week' => $new->days_of_week,
            'event_url' => $new->event_url,
            'venue_id' => $newVenueId,
            'venue_name' => $newVenueName,
        ]);

        $eventUrl = $event->getGuestUrl(false, null, true);
        $icalUrl = $event->getAppleCalendarUrl();

        $mailable = new EventChanged($new, $role, $changes, $eventUrl, $note, $icalUrl, $user->name);

        return response($mailable->render());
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
            if ($item->pivot->level == 'follower' && ! $item->acceptEventRequests()) {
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

    /**
     * After the event form saved: link this schedule's booking details (the Participants tab) to
     * the participants the save attached. A booking picked in the picker goes to whatever its row
     * became (EventRepo::memberKeyMap()); a participant new to the event that nobody runs takes
     * the one unlinked booking of its name. Here and never inside saveEvent(), which also serves
     * guest submissions, feeds, imports and the API. Never in the way of the save itself.
     *
     * @param  int[]  $talentBefore
     */
    private function linkParticipantBookings(Role $role, Event $event, array $talentBefore): void
    {
        try {
            if (! request()->user()?->isEditor($role->subdomain)) {
                return;
            }

            // A picked booking whose row became a participant this schedule already has booking
            // details about stays where it was; say so, or the second copy looks lost.
            $kept = ParticipantBookings::linkPicked($role, $this->eventRepo->memberKeyMap());
            if ($kept !== []) {
                session()->flash('warning', __('messages.participant_booking_kept_unlinked', ['name' => implode(', ', array_unique($kept))]));
            }

            $talentNow = $event->roles()->where('roles.type', 'talent')->pluck('roles.id')->all();
            ParticipantBookings::linkByName($role, array_diff($talentNow, $talentBefore));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function create(Request $request, $subdomain)
    {
        restore_pending_action();

        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $role = Role::subdomain($subdomain)->firstOrFail();

        $venue = $role->isVenue() ? $role : null;
        $schedule = $role->isTalent() ? $role : null;
        $curator = $role->isCurator() ? $role : null;

        if (! $role->isClaimed()) {
            return redirect()->back()->with('error', __('messages.email_not_verified'));
        }

        // Onboarding funnel stage 6 ("reached the add-event step"). First-touch stamp.
        // Base query builder + whereNull writes at most once and does not bump users.updated_at
        // (which the admin active-users metric keys off).
        //
        // Skipped when this visit is the redirect RoleController::store() performs after a first
        // schedule. That redirect would otherwise stamp every single person who saves one, making
        // reached_event exactly equal to saved_schedule and the stage a tautology - a 100% that
        // measures nothing and silently changes what the 75.9% below it is a fraction OF. The
        // stage keeps its meaning: opened the event form of their own accord, or made an event.
        if (! session('onboarding_event_redirect')) {
            DB::table('users')
                ->where('id', $user->id)
                ->whereNull('event_form_viewed_at')
                ->update(['event_form_viewed_at' => now()]);
        }

        // Whether this is the person's first event, which slims the form down to what a first
        // event needs. Worked out from the data rather than from the onboarding_event_redirect
        // flash above: a flash is consumed by the first GET, so a save the server refuses (the
        // FormRequest redirects back here) or a refresh would drop the step indicator and the
        // simpler form at exactly the moment someone is struggling with it. Same definition as
        // the funnel's saved_event stage (GrowthExportService, createdEvents).
        $isFirstEventRun = ! session('pending_request')
            && ! is_demo_mode()
            && $user->createdEvents()->doesntExist()
            // A team member the owner's preset switch binds adds events on the owner's account
            // (EventRepo::saveEvent()), so they would never stop counting as having made none.
            && ! TicketPresets::lockedFor($user, $role);

        $event = new Event;
        $event->user_id = $user->id;
        $event->setVisibilityState($role->defaultEventVisibility());
        $selectedMembers = [];
        $clonedFlyerImage = null;
        $clonedFlyerImageUrl = null;

        // Check if we're cloning an event
        $clonedData = session('cloned_event');
        if ($clonedData) {
            // Populate event with cloned data
            foreach ($clonedData['event'] as $key => $value) {
                $event->$key = $value;
            }
            $event->user_id = $user->id;
            $event->creator_role_id = $role->id;
            // A clone starts at the schedule's default visibility (same as a fresh event),
            // rather than inheriting the source event's visibility from the cloned payload.
            $event->setVisibilityState($role->defaultEventVisibility());

            // Set cloned tickets
            $event->tickets = collect(array_map(function ($ticketData) {
                $ticket = new Ticket;
                foreach ($ticketData as $key => $value) {
                    $ticket->$key = $value;
                }

                return $ticket;
            }, $clonedData['tickets']));

            // Set cloned add-ons
            if (! empty($clonedData['addons'])) {
                $event->addons = array_map(function ($addonData) {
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
            // is copied to a fresh file in EventRepo::saveEvent() on submit.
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

            // Clear cloned data from session
            session()->forget('cloned_event');
        } else {
            // Default behavior for new event: the schedule's default ticket preset, if it has one
            // (Tickets > Ticket presets, which took over from roles.default_tickets).
            $event->ticket_currency_code = MoneyUtils::getCurrencyForCountry($role->country_code);
            $event->payment_method = payment_gateways()->defaultMethodFor($user, $event->ticket_currency_code);
            $event->tickets = collect([new Ticket]);

            $defaultPreset = TicketPresets::defaultFor($role);
            if ($defaultPreset) {
                // The preset's own payment method wins: that is the owner's explicit choice.
                // DEFAULT_PAYMENT_METHOD only fills the gap where it does not name one.
                $defaultPromoCodes = TicketPresets::applyToModel($event, $defaultPreset);
            }

            // Set default category: prefer role's default (only if still enabled),
            // fall back to last event's category.
            if ($defaultCategoryId = EventRepo::resolveDefaultCategoryId($role)) {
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
        }

        // Pre-populate pending request talent as a member
        if (session('pending_request')) {
            $pendingRole = Role::whereSubdomain(session('pending_request'))->first();
            if ($pendingRole && $pendingRole->isTalent() && ! in_array($pendingRole->id, array_column($selectedMembers, 'id'))) {
                $selectedMembers[] = $pendingRole->toData();
            }
        }

        if ($request->date) {
            // Parse the date in the schedule's timezone and set default time to 20:00 so the
            // default matches how the time will be captured (schedule-anchored), not the editor's
            // personal account timezone.
            $defaultTz = $role->timezone ?? $user->timezone ?? config('app.timezone');
            $event->starts_at = Carbon::createFromFormat('Y-m-d', $request->date, $defaultTz)
                ->setTime(20, 0, 0)
                ->setTimezone('UTC')
                ->format('Y-m-d H:i:s');
        }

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

        // Prepare curator data for cloned event
        //
        // Not the source's venue or its performers. The payload's "curators" is every schedule the
        // source was on (Event::curators() has no type filter), and each one carried here is a
        // ticked box under "Also list on". The venue reaches the copy through the venue field and
        // the performers through the Participants tab, and those decide them: ticked here as
        // well, a copy given another venue was saved at both, and showed whichever of the two the
        // database returned first, and a performer removed from the copy stayed on it. Done here
        // and not in EventRepo::buildClonePayload(), because a stored template holds the old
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

        // Check if this is a cloned event
        $isCloned = $clonedData !== null;

        // Get cloned parts if available
        $clonedParts = ($clonedData && isset($clonedData['parts'])) ? $clonedData['parts'] : [];

        return view('event/edit', [
            'role' => $role,
            'effectiveRole' => $role,
            'user' => $user,
            'roles' => $roles,
            'event' => $event,
            'subdomain' => $subdomain,
            'title' => $isFirstEventRun ? __('messages.next_step_add_first_event') : __('messages.add_event'),
            'isFirstEventRun' => $isFirstEventRun,
            // The places events can be brought in from, above the form (<x-import-options>): on
            // someone's first event, on a schedule that has none, and not over a copy.
            'showImportBand' => $isFirstEventRun && ! $clonedData && ImportOptions::scheduleIsEmpty($role),
            'presetState' => TicketPresets::formState($role, $event, $user, $presetCopiedFrom ?? null),
            'selectedVenue' => $venue,
            'venues' => $venues,
            'recentVenueIds' => $this->recentVenueIds($role, $venues),
            'duplicateVenueGroupCount' => $duplicateVenueGroupCount,
            'selectedMembers' => $selectedMembers,
            'members' => $members,
            'participantBookingLinks' => $participantBookingLinks,
            'currencies' => $currencies,
            'event_categories' => get_translated_categories($role ?? null),
            'clonedCurators' => $clonedCurators,
            'clonedCuratorGroups' => $clonedCuratorGroups,
            'isCloned' => $isCloned,
            'clonedParts' => $clonedParts,
            'clonedFlyerImage' => $clonedFlyerImage,
            'clonedFlyerImageUrl' => $clonedFlyerImageUrl,
            'polls' => collect(),
            'defaultPromoCodes' => $defaultPromoCodes ?? [],
        ]);
    }

    public function editAdmin(Request $request, $hash)
    {
        $event = Event::findOrFail(UrlUtils::decodeId($hash));
        $subdomain = $this->resolveEditableSubdomain($request->user(), $event);

        if (! $subdomain) {
            abort(403);
        }

        return redirect(route('event.edit', ['subdomain' => $subdomain, 'hash' => $hash] + $this->monthOnScreen($request)));
    }

    /**
     * The calendar month an Edit link was pressed on, as the link carries it (the calendar's
     * editUrl()), for passing on through a redirect. Empty for anything that is not a month.
     */
    private function monthOnScreen(Request $request): array
    {
        $year = filter_var($request->query('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 2199]]);
        $month = filter_var($request->query('month'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 12]]);

        return $year !== false && $month !== false ? ['year' => $year, 'month' => $month] : [];
    }

    /**
     * The month the calendar showed when Edit was pressed, while the event as saved still falls
     * in it. A series is edited from whichever of its months the owner was looking at, and the
     * save used to send them to the month it began in. An event moved out of that month is
     * followed to its own, as before.
     */
    private function monthEditedFrom(Request $request, Event $event): ?Carbon
    {
        $value = $request->input('return_month');

        if (! is_string($value) || ! preg_match('/^(19|2[01])\d{2}-(0[1-9]|1[0-2])$/', $value)) {
            return null;
        }

        $first = Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();

        return $event->nextOccurrenceFrom($first->format('Y-m-d'), $first->daysInMonth - 1) ? $first : null;
    }

    /**
     * Find a schedule attached to the event that the user may edit (owner/admin).
     * Used to route the user to an editable schedule context when the requested
     * subdomain is one they don't manage (e.g. from a venue/curator guest page).
     */
    private function resolveEditableSubdomain(User $user, Event $event): ?string
    {
        foreach ($event->roles as $each) {
            if ($user->isEditor($each->subdomain)) {
                return $each->subdomain;
            }
        }

        return null;
    }

    public function clone(Request $request, $subdomain, $hash)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($hash);
        $event = Event::with(['tickets', 'addons', 'roles', 'creatorRole', 'curators', 'parts'])->findOrFail($event_id);
        $user = $request->user();

        if ($user->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isClaimed()) {
            return redirect()->back()->with('error', __('messages.email_not_verified'));
        }

        // Build the clone payload (shared with Event Templates) and stash it for the
        // create form to consume.
        //
        // A copy is listed where a new event is: on the schedule's default curators, which store()
        // adds through autoCurateEvent(), and not on every curator the source happened to be on.
        // A template keeps its curators, because somebody saved that listing on purpose.
        $payload = EventRepo::buildClonePayload($event);
        $payload['curators'] = [];
        $payload['curator_groups'] = [];
        session(['cloned_event' => $payload]);

        return redirect(route('event.create', ['subdomain' => $subdomain]));
    }

    public function edit(Request $request, $subdomain, $hash)
    {
        $user = $request->user();

        if (! $user->isEditor($subdomain)) {
            // The user may still be able to edit this event through a *different* schedule
            // attached to it (e.g. they are viewing it on a venue or curator guest portal
            // that they don't manage). Resolve a schedule they DO manage and redirect there,
            // rather than rejecting a legitimately editable event.
            $event = Event::findOrFail(UrlUtils::decodeId($hash));

            if ($editableSubdomain = $this->resolveEditableSubdomain($user, $event)) {
                return redirect(route('event.edit', ['subdomain' => $editableSubdomain, 'hash' => $hash] + $this->monthOnScreen($request)));
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($hash);
        $event = Event::with(['creatorRole', 'curators', 'parts', 'promoCodes', 'addons'])->findOrFail($event_id);

        if ($user->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Appointment bookings are managed from the Appointments tab, not the full event form
        // (which would clobber the auto-created inventory and demote is_private).
        if ($event->appointment_type_id) {
            return redirect(route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'appointments']))
                ->with('message', __('messages.appointments_edit_redirect'));
        }

        if ($event->tickets->count() == 0) {
            $event->tickets = collect([new Ticket]);
        }

        // Use the creator role's subdomain to determine the correct groups/sub-schedules
        $creatorRole = $event->creatorRole;
        $effectiveSubdomain = $creatorRole ? $creatorRole->subdomain : $subdomain;
        $effectiveRole = Role::subdomain($effectiveSubdomain)->firstOrFail();

        $role = Role::subdomain($subdomain)->firstOrFail();
        $venue = $event->venue;
        $selectedMembers = [];
        foreach ($event->roles as $each) {
            if ($each->isTalent()) {
                $selectedMembers[] = $each->toData();
            }
        }

        if (! $role->isClaimed()) {
            return redirect()->back()->with('error', __('messages.email_not_verified'));
        }

        $title = __('messages.edit_event');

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

        // Once the event has taken money its currency is locked (see update()). Both Currency
        // selects render disabled with a note, and a disabled select posts nothing, so the save
        // keeps the stored value.
        $currencyLocked = $event->exists && $event->hasSettledMoney();

        $onScreen = $this->monthOnScreen($request);

        return view('event/edit', [
            'presetState' => TicketPresets::formState($event->ticketingRole() ?? $role, $event, $user),
            'interestCount' => $interestCount,
            'currencyLocked' => $currencyLocked,
            // Posted back as return_month, for update() to come back to (monthEditedFrom()).
            'returnMonth' => $onScreen ? sprintf('%04d-%02d', $onScreen['year'], $onScreen['month']) : null,
            'role' => $role,
            'effectiveRole' => $effectiveRole,
            'user' => $user,
            'roles' => $roles,
            'event' => $event,
            'subdomain' => $subdomain,
            'title' => $title,
            'selectedVenue' => $venue,
            'venues' => $venues,
            'recentVenueIds' => $this->recentVenueIds($role, $venues),
            'duplicateVenueGroupCount' => $duplicateVenueGroupCount,
            'selectedMembers' => $selectedMembers,
            'members' => $members,
            'participantBookingLinks' => $participantBookingLinks,
            'currencies' => $currencies,
            'event_categories' => get_translated_categories($effectiveRole ?? $role),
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
        ]);
    }

    /**
     * The agenda tab's settings belong to the schedule, remembered for its next event.
     *
     * Only a setting the form sent. Read with boolean(), a save from a page that did not render
     * the inputs switched all three off for the whole schedule - which is every install with no
     * AI key, where they sat inside the import block and no control existed to bring them back.
     * And a targeted write, never a save(): these are an editor's preferences, and a save runs the
     * schedule's geocode hook and moves the updated_at its guest page publishes as <lastmod>, on
     * every event save. AgendaSettingsTest.
     */
    private function rememberAgendaSettings(Request $request, Role $role): void
    {
        $settings = [];

        foreach (['agenda_show_times' => 'agenda_show_times', 'agenda_show_description' => 'agenda_show_description', 'agenda_save_image' => 'save_agenda_image'] as $column => $input) {
            if ($request->has($input)) {
                $settings[$column] = $request->boolean($input);
            }
        }

        if ($settings) {
            $role->writeOperationalColumns($settings);
        }
    }

    public function update(EventUpdateRequest $request, $subdomain, $hash)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $event_id = UrlUtils::decodeId($hash);
        $event = Event::with(['creatorRole', 'curators'])->findOrFail($event_id);

        if ($request->user()->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // An event that has taken money keeps its currency: `sales` has no currency column, so a
        // new events.ticket_currency_code relabels every past sale and scales a later refund by
        // the wrong currency (the full reasoning sits at the same check in ApiEventController).
        // edit() disables both Currency selects in that state, so this catches a form opened
        // before the first sale landed, or a hand-built request. Same comparison as the API:
        // re-posting the stored code is not a change.
        if ($request->filled('ticket_currency_code')) {
            $requested = strtoupper((string) $request->input('ticket_currency_code'));
            $current = strtoupper((string) $event->ticket_currency_code);

            if ($current !== '' && $requested !== $current && $event->hasSettledMoney()) {
                return back()
                    ->withErrors(['ticket_currency_code' => __('messages.currency_locked_after_sales')])
                    ->withInput();
            }
        }

        $this->refuseUnsavablePreset($request, $event->ticketingRole() ?? $role);

        // Who was on the event before this save, so the Participants tab can tell who is new.
        $talentBefore = $event->roles()->where('roles.type', 'talent')->pluck('roles.id')->all();

        $this->eventRepo->saveEvent($role, $request, $event, true, $role->captureTimezone());

        $this->linkParticipantBookings($role, $event, $talentBefore);

        $gallery = $this->syncGallery($request, $role, $event);

        // Sync polls from form data
        if ($role->isPro() && $request->has('polls')) {
            $maxSort = $event->polls()->max('sort_order') ?? 0;
            foreach (array_slice($request->input('polls', []), 0, 5) as $pollData) {
                $question = trim($pollData['question'] ?? '');
                $options = json_decode($pollData['options'] ?? '[]', true);
                $options = array_values(array_filter(array_map('trim', $options ?: [])));
                $hash = $pollData['hash'] ?? '';

                if (! $question || count($options) < 2) {
                    continue;
                }

                $allowUserOptions = ! empty($pollData['allow_user_options']) && $pollData['allow_user_options'] !== '0';
                $requireOptionApproval = ! empty($pollData['require_option_approval']) && $pollData['require_option_approval'] !== '0';

                if ($hash) {
                    $poll = EventPoll::where('event_id', $event->id)
                        ->find(UrlUtils::decodeId($hash));
                    if ($poll) {
                        $data = [
                            'question' => Str::limit($question, 500),
                            'allow_user_options' => $allowUserOptions,
                            'require_option_approval' => $requireOptionApproval,
                        ];
                        if (! $poll->votes()->exists()) {
                            $data['options'] = array_slice($options, 0, 10);
                        }
                        $poll->update($data);
                    }
                } else {
                    EventPoll::create([
                        'event_id' => $event->id,
                        'question' => Str::limit($question, 500),
                        'options' => array_slice($options, 0, 10),
                        'sort_order' => ++$maxSort,
                        'allow_user_options' => $allowUserOptions,
                        'require_option_approval' => $requireOptionApproval,
                    ]);
                }
            }
        }

        // "Save these tickets as a preset" (Tickets tab, bottom). Written to the event's OWN schedule,
        // not the one in the address, and only by whoever may change that schedule's presets: its
        // owner, or an editor while the team does not pick from presets (TicketPresets::mayEdit()).
        if ($request->boolean('save_ticket_preset')) {
            $presetSchedule = $event->ticketingRole() ?? Role::subdomain($subdomain)->first();
            if ($presetSchedule && TicketPresets::mayEdit($request->user(), $presetSchedule)) {
                TicketPresets::saveFromEvent(
                    $presetSchedule,
                    $event->fresh(['tickets', 'addons', 'promoCodes']),
                    (string) $request->input('ticket_preset_name', ''),
                    $request->boolean('ticket_preset_default'),
                );
            }
        }

        if ($request->has('agenda_ai_prompt')) {
            $event->agenda_ai_prompt = $request->input('agenda_ai_prompt');
            $event->save();
        }
        $this->rememberAgendaSettings($request, $role);

        if ($request->input('save_ai_prompt_default')) {
            $role->agenda_ai_prompt = $request->input('agenda_ai_prompt');
            $role->save();
        }

        if ($from = $this->monthEditedFrom($request, $event)) {
            $date = $from;
        } elseif ($event->starts_at) {
            // Schedule-local date so the redirect opens the calendar month the event appears in.
            $date = Carbon::parse($event->saleEventDateFromStartsAt());
        } else {
            $date = Carbon::now();
        }

        // A user may be using a different subdomain to edit an event
        // if they clicked on the edit link from the guest view
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect(route('home'));
        }

        $data = [
            'subdomain' => $subdomain,
            'tab' => 'schedule',
            'month' => $date->month,
            'year' => $date->year,
        ];

        // Tell the organizer who was emailed about the change.
        //
        // "attendees" only holds when the recipients really are ticket holders. Somebody who left an
        // address on the public page is not an attendee, so a count including them uses the neutral
        // string - otherwise an event with an interest list and no sales reported "saved without
        // notifying" while the mail went out.
        $notified = $this->eventRepo->lastNotifiedCount;
        $interested = $this->eventRepo->lastNotifiedInterestCount ?? 0;

        $message = $notified
            ? ($interested > 0
                // trans_choice, not __(): __() does not pluralise, so the string rendered
                // literally as "5 person/people notified".
                ? trans_choice('messages.people_notified', $notified, ['count' => $notified])
                : __('messages.attendees_notified', ['count' => $notified]))
            : ($request->boolean('notify_attendees')
                ? __('messages.saved_without_notifying')
                : __('messages.event_updated'));

        // Only a save that went through whole: the layout toasts one message, and a refused flyer
        // or gallery is said on the schedule page below.
        if (! $this->eventRepo->aiImageRejected && ! GalleryUtils::errorMessage($gallery)
            && ($checkout = $this->subscribeAfterSave($request, $event))) {
            return $checkout->with('message', $message);
        }

        $redirect = redirect(route('role.view_admin', $data));
        $this->flashGalleryPublished($redirect, $gallery, $event, $subdomain);

        // Instead of the success toast, which the layout would show in its place: the event saved,
        // and the flyer did not (EventRepo::$aiImageRejected).
        if ($this->eventRepo->aiImageRejected) {
            return $redirect->with('error', __('messages.ai_image_not_applied'));
        }

        // The same: the layout toasts one message, and an error outranks a success.
        if ($galleryError = GalleryUtils::errorMessage($gallery)) {
            return $redirect->with('error', $galleryError);
        }

        return $redirect->with('message', $message);
    }

    /**
     * The paywall's "Save and start free trial" (then_subscribe): once the event is saved, go on
     * to checkout for the schedule whose plan decides its tickets, carrying the event so checkout
     * comes back to it (SubscriptionController::returnEvent()). Null, and the usual redirect, for
     * anyone who cannot check out there (only its owner can) or a schedule that already sells.
     */
    private function subscribeAfterSave(Request $request, Event $event): ?RedirectResponse
    {
        if (! $request->boolean('then_subscribe') || ! config('app.hosted') || ! config('cashier.key')) {
            return null;
        }

        $event->unsetRelation('creatorRole');
        $selling = $event->ticketingRole();

        if (! $selling || $selling->user_id !== $request->user()->id || $selling->canSellPaidTickets() || is_demo_role($selling)) {
            return null;
        }

        // The flag rides in a hidden field, so a price taken off after the button was pressed
        // must not still send the save to checkout.
        if (! $event->tickets_enabled || ! $event->tickets()->where('price', '>', 0)->where('is_addon', false)->exists()) {
            return null;
        }

        return redirect()->route('role.subscribe', [
            'subdomain' => $selling->subdomain,
            'tier' => 'pro',
            'source' => 'tickets',
            'event' => UrlUtils::encodeId($event->id),
        ]);
    }

    /**
     * Commit the edit form's gallery (GalleryUtils::sync()) against the event's owning schedule:
     * its plan decides whether guests see the gallery, and a new event is owned by the schedule it
     * is being created on.
     *
     * @return array<string, int|bool>|null
     */
    private function syncGallery(Request $request, Role $role, Event $event): ?array
    {
        if (! $request->has('gallery_images')) {
            return null;
        }

        $event->unsetRelation('creatorRole');
        $owner = $event->ticketingRole() ?? $role;

        return GalleryUtils::sync($owner, $event, $request->input('gallery_images'), $request->input('gallery_draft_token'), $request->user(), $request->input('gallery_known_ids'));
    }

    /**
     * The first time an event's gallery goes from empty to published, the schedule page shows a
     * panel with a link to see it, rather than only the save toast (the first_event_created
     * pattern). Later edits get the toast alone.
     */
    private function flashGalleryPublished($redirect, ?array $gallery, Event $event, string $subdomain): void
    {
        if (! $gallery || $gallery['before'] > 0 || $gallery['after'] === 0 || $event->is_internal) {
            return;
        }

        $event->load('galleryImages');
        $hidden = $event->is_draft || $event->is_private;

        $redirect->with('gallery_published', [
            'name' => $event->name,
            'count' => $gallery['after'],
            'is_hidden' => $hidden,
            'thumbs' => $event->galleryImages->take(4)->map(fn ($image) => $image->thumbUrl())->all(),
            'url' => $hidden ? null : $event->getUndatedGuestUrl($subdomain).'#gp-gallery',
            'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]).'#section-gallery',
        ]);
    }

    public function accept(Request $request, $subdomain, $hash)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();
        // Scoped to the schedule, not looked up by id alone: isEditor() only answers "do you run
        // THIS schedule", so an unscoped lookup let an editor act on any event whose hash they
        // could produce. Harmless while the only write was updateExistingPivot() (0 rows when the
        // event is not attached), but the appointment block below resolves the sale by event_id.
        $event = Event::with(['creatorRole', 'curators'])
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id))
            ->findOrFail($event_id);

        // Approving a booking whose time has already passed would mail the guest "You're booked!"
        // for a slot in the past. cancelBooking() has always guarded this; accept() did not, and the
        // one-click Approve on the bookings list makes it easy to hit.
        if ($event->appointment_type_id && $event->getStartDateTime()->isPast()) {
            return $this->redirectAfterRequestDecision($request, $subdomain)
                ->with('error', __('messages.appointments_cannot_approve_past'));
        }

        if ($user->isEditor($subdomain)) {
            $event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);
            $role->last_notified_request_count = 0;
            $role->save();

            $this->acceptThePlaceThatCameWith($event);
        }

        // Appointment bookings confirm on acceptance: calendar sync + guest AppointmentConfirmed.
        // Unpaid online payments (AppointmentType::paysOnline()) defer confirmation to the payment so
        // the guest never gets "Confirmed" for a booking that can still expire unpaid.
        if ($event->appointment_type_id) {
            $sale = Sale::where('event_id', $event->id)
                ->whereNotIn('status', ['cancelled', 'refunded', 'expired'])
                ->first();
            if ($sale && ($sale->status === 'paid' || ! AppointmentType::paysOnline($sale->payment_method))) {
                app(AppointmentService::class)->confirm($sale);
            }
        }

        // Tell whoever asked this schedule for a listing - if anybody actually did. Same rule as
        // decline(): events.user_id is the creator, not a record of who requested THIS schedule.
        if ($recipient = $this->requestDecisionRecipient($event, $role)) {
            $this->mailRequestDecision(new EventAccepted($event, $role, $recipient), $recipient);

            OneSignalService::pushToUser($recipient, [
                'title_key' => 'messages.push_event_accepted_title',
                'body_key' => 'messages.push_event_accepted_body',
                'body_params' => ['event' => $event->name],
                'url' => $event->getGuestUrl(false, null, true),
                'options' => ['icon' => $role->profile_image_url],
            ], $role);
        }

        AuditService::log(AuditService::EVENT_ACCEPT, $user->id, 'Event', $event->id, null, null, $role->name);

        return $this->redirectAfterRequestDecision($request, $subdomain)
            ->with('message', __('messages.request_accepted'));
    }

    /**
     * Where to land after accepting or declining a request.
     *
     * accept() used to hardcode the schedule tab and ignore `redirect_to` entirely, so an inline
     * Approve on the Appointments > Bookings list would bounce the owner out to the calendar.
     */
    protected function redirectAfterRequestDecision(Request $request, string $subdomain, string $default = 'schedule')
    {
        $target = $request->redirect_to ?: $default;
        // Unrecognised values fall back to the caller's default, which is what decline()'s original
        // if/else did - it treated anything that was not 'schedule' as the requests tab.
        if (! in_array($target, ['appointments', 'requests', 'schedule'], true)) {
            $target = $default;
        }

        return match ($target) {
            'appointments' => redirect()->route('role.view_admin', [
                'subdomain' => $subdomain,
                'tab' => 'appointments',
                'view' => 'bookings',
                'filter' => 'pending',
            ]),
            'requests' => redirect('/'.$subdomain.'/requests'),
            default => redirect('/'.$subdomain.'/schedule'),
        };
    }

    public function decline(Request $request, $subdomain, $hash)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();
        // Scoped to the schedule - see accept(). Declining reaches further than accepting: it
        // cancels the sale, frees the slot, drops the event from the owner's synced calendar and
        // mails their guest, so an unscoped lookup let any editor do that to another schedule.
        $event = Event::with(['creatorRole', 'curators'])
            ->whereHas('roles', fn ($q) => $q->where('roles.id', $role->id))
            ->findOrFail($event_id);

        if ($user->isEditor($subdomain)) {
            $event->roles()->updateExistingPivot($role->id, ['is_accepted' => false]);
            $role->last_notified_request_count = 0;
            $role->save();
        }

        // Appointment bookings: declining cancels the sale (frees the slot) and emails the guest.
        if ($event->appointment_type_id) {
            $sale = Sale::where('event_id', $event->id)
                ->whereNotIn('status', ['cancelled', 'refunded', 'expired'])
                ->first();
            if ($sale) {
                $wasPaid = $sale->status === 'paid';
                $wasPaidMoney = $wasPaid && (float) $sale->payment_amount > 0;
                $sale->status = 'cancelled';
                $sale->save();
                if ($wasPaid) {
                    AnalyticsEventsDaily::decrementSale($event->id, (float) $sale->payment_amount, $sale->created_at->toDateString());
                }
                app(EmailService::class)->sendAppointmentDeclinedEmail($sale);
                if ($wasPaidMoney) {
                    // Remind the owner to refund the paid booking (manual refund via Sales/Stripe).
                    app(EmailService::class)->sendAppointmentOwnerCancellation($sale, true);
                }
            }
        }

        // Tell whoever asked this schedule for a listing - if anybody actually did.
        if ($recipient = $this->requestDecisionRecipient($event, $role)) {
            $this->mailRequestDecision(new EventDeclined($event, $role, $recipient), $recipient);

            OneSignalService::pushToUser($recipient, [
                'title_key' => 'messages.push_event_declined_title',
                'body_key' => 'messages.push_event_declined_body',
                'body_params' => ['event' => $event->name],
                'url' => $event->getGuestUrl(false, null, true),
                'options' => ['icon' => $role->profile_image_url],
            ], $role);
        }

        AuditService::log(AuditService::EVENT_DECLINE, $user->id, 'Event', $event->id, null, null, $role->name);

        return $this->redirectAfterRequestDecision($request, $subdomain, 'requests')
            ->with('message', __('messages.request_declined'));
    }

    /**
     * Who to tell that $role accepted or declined this event, or null if nobody asked $role for
     * anything. One rule for both verbs deliberately: the question "did this person request a
     * listing here" has the same answer either way, and two copies would drift.
     *
     * events.user_id is the event's CREATOR, stamped once at creation (EventRepo::saveEvent, behind
     * an $isNewEvent guard) and never updated. It is NOT a record of who requested this schedule, so
     * "your event request at X has been accepted" (or declined) is only true for some of the rows
     * that reach here. Three shapes put a user in user_id who never made a request; each gets its
     * own skip.
     */
    private function requestDecisionRecipient(Event $event, Role $role): ?User
    {
        // The curator pulled this event in themselves via a source, so a decision on it is an edit
        // to their own listing, not an answer to anybody. uncurate() already makes the identical
        // pivot write silently - this is what keeps the two routes agreeing.
        //
        // Defensive today rather than a live path: CuratorSourceService::linkMissing() inserts
        // is_accepted = 1, so these rows miss the Requests tab (pending only), and the Schedule
        // tab's Unscheduled list is populated for non-curators only (RoleController) while
        // auto-sourced rows exist on curators only. This route is a plain isEditor()-gated POST
        // though, so it stays reachable outside those two buttons.
        //
        // Known trade-off of keying on the flag: a GENUINE request can be adopted as auto-sourced.
        // EventRepo's roles()->sync() detaches curators absent from the posted list, and the next
        // CuratorSourceService::linkMissing() pass re-inserts them with is_accepted, is_auto_sourced
        // = 1, 1 (EventRepo notes the same adoption path where it repairs those rows). Such a row
        // would be suppressed here. Exposure is small - it comes back accepted, so it leaves the
        // Requests queue - but it is a real edge, not an impossible one.
        $isAutoSourced = $event->roles()
            ->wherePivot('role_id', $role->id)
            ->wherePivot('is_auto_sourced', true)
            ->exists();

        if ($isAutoSourced) {
            return null;
        }

        // An appointment booking: the guest already got AppointmentConfirmed or AppointmentDeclined
        // from the branch above, and user_id here is the schedule's own owner (AppointmentService
        // sets it that way), so this would be a second mail with the wrong wording to the wrong
        // person. acceptAll() skips bookings before reaching here for the same reason.
        if ($event->appointment_type_id) {
            return null;
        }

        // An anonymous submission borrowed the receiving schedule owner's id to satisfy a NOT NULL
        // column. They are a stand-in, never a submitter.
        if ($event->is_guest_submission) {
            return null;
        }

        $user = $event->user;

        if (! $user || ! $user->email || is_demo_mode()) {
            return null;
        }

        // Somebody on the deciding schedule's own team: they can see the outcome in the UI.
        if ($user->isMember($role->subdomain)) {
            return null;
        }

        return $user;
    }

    /**
     * The email half of telling a submitter about a decision. The push that follows it at each
     * call site is gated separately, by push_settings inside OneSignalService.
     *
     * users.is_subscribed is the account-wide opt-out that the signed link in this email's footer
     * sets. A loose check, never `=== false`: the column has no cast, so MySQL hands back int 0 and
     * a strict comparison would never fire - which is the bug that kept these arriving after
     * somebody unsubscribed.
     */
    private function mailRequestDecision(Mailable $mail, User $recipient): void
    {
        if (! $recipient->is_subscribed) {
            return;
        }

        SendQueuedEmail::dispatch($mail, $recipient->email, null, $recipient->language_code);
    }

    public function publish(Request $request, $subdomain, $hash)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::with('roles')->findOrFail($event_id);

        if ($user->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Internal events are intentionally never public, so the quick-publish route must not flip one
        // (the UI never offers Publish for them; this also blocks crafted requests), and a cancelled
        // event is not put back on calendars by being published. Publishing means "make fully
        // public": EventLifecycleService::publish() normalizes the whole visibility state, pushes
        // to the calendars this schedule is connected to, and sends the webhook.
        $role = Role::subdomain($subdomain)->firstOrFail();

        if (app(EventLifecycleService::class)->publish($event, $user->id, $role) === EventLifecycleService::NOT_PUBLISHABLE) {
            return redirect()->back();
        }

        // The publish that takes a setup guide's schedule live lands on its Schedule tab, in the
        // event's month, where the "Your page" panel answers it. This action is reached from the
        // guest page, the guide and the draft panel; sent back to any of those, the one moment
        // the guide celebrates would be spent on a page that cannot show it.
        if (SetupGuide::shouldCelebrate($user, $role)) {
            $date = $event->starts_at ? Carbon::parse($event->saleEventDateFromStartsAt()) : Carbon::now();

            return redirect(route('role.view_admin', [
                'subdomain' => $subdomain,
                'tab' => 'schedule',
                'month' => $date->month,
                'year' => $date->year,
            ]))->with('message', __('messages.event_published'))
                // The panel says it; SetupGuide::speaksForToast() reads this to know the toast is its own.
                ->with('setup_guide_saved', true);
        }

        return redirect()->back()->with('message', __('messages.event_published'));
    }

    /**
     * A booking-form request brings its place with it: a venue nobody owns, attached as waiting so
     * that the request is not public before it is answered (see bookingRequest()). Nobody could
     * ever accept on that venue's behalf (Role::autoAcceptsEventFrom(), rule 2), so accepting the
     * request is what lists the event there. Venues only, and only ones with no owner: a waiting
     * link to a schedule somebody runs is theirs to answer.
     */
    private function acceptThePlaceThatCameWith(Event $event): void
    {
        $event->roles()->where('roles.type', 'venue')->whereNull('roles.user_id')->wherePivotNull('is_accepted')->get()
            ->each(fn (Role $place) => $event->roles()->updateExistingPivot($place->id, ['is_accepted' => true]));
    }

    public function acceptAll(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $role = Role::subdomain($subdomain)->firstOrFail();

        // Get all pending events for this role
        $pendingEvents = Event::with(['creatorRole'])
            ->whereHas('roles', function ($query) use ($role) {
                $query->where('role_id', $role->id)
                    ->whereNull('is_accepted');
            })
            ->get();

        $acceptedCount = 0;
        $skippedPastCount = 0;

        foreach ($pendingEvents as $event) {
            if ($user->isEditor($subdomain)) {
                // Same guard accept() carries, and it has to be here too: a booking that returned to
                // pending (a guest move on an approval-required type does that) can go stale in this
                // list, and confirming it would mail the guest "You're booked!" for a slot in the past
                // and create a calendar entry at that past time. Skip it rather than aborting the batch.
                if ($event->appointment_type_id && $event->getStartDateTime()->isPast()) {
                    $skippedPastCount++;

                    continue;
                }

                $event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);
                $this->acceptThePlaceThatCameWith($event);
                $acceptedCount++;

                // Appointment bookings confirm on acceptance (same branch as accept()): calendar
                // sync + guest AppointmentConfirmed. Unpaid online payments defer to the webhook.
                if ($event->appointment_type_id) {
                    $sale = Sale::where('event_id', $event->id)
                        ->where('is_deleted', false)
                        ->whereNotIn('status', ['cancelled', 'refunded', 'expired'])
                        ->first();
                    if ($sale && ($sale->status === 'paid' || ! AppointmentType::paysOnline($sale->payment_method))) {
                        app(AppointmentService::class)->confirm($sale);
                    }

                    continue; // the generic submitter email below never applies to bookings
                }

                // Same recipient rule as accept() and decline() - see requestDecisionRecipient().
                if ($recipient = $this->requestDecisionRecipient($event, $role)) {
                    $this->mailRequestDecision(new EventAccepted($event, $role, $recipient), $recipient);

                    OneSignalService::pushToUser($recipient, [
                        'title_key' => 'messages.push_event_accepted_title',
                        'body_key' => 'messages.push_event_accepted_body',
                        'body_params' => ['event' => $event->name],
                        'url' => $event->getGuestUrl(false, null, true),
                        'options' => ['icon' => $role->profile_image_url],
                    ], $role);
                }
            }
        }

        $role->last_notified_request_count = 0;
        $role->save();

        $redirect = redirect('/'.$subdomain.'/requests')
            ->with('message', __('messages.all_requests_accepted', ['count' => $acceptedCount]));

        // Say so rather than silently doing less than the button's count promised. trans_choice, not
        // __(): the string is pluralised, and __() would render the raw "{1} …|[2,*] …" syntax.
        if ($skippedPastCount > 0) {
            $redirect->with('error', trans_choice(
                'messages.appointments_skipped_past',
                $skippedPastCount,
                ['count' => $skippedPastCount]
            ));
        }

        return $redirect;
    }

    public function createDefault()
    {
        $user = auth()->user();

        if ($user->default_role_id) {
            $role = Role::where('id', $user->default_role_id)->where('is_deleted', false)->first();
            if ($role && $user->isEditor($role->subdomain)) {
                return redirect()->route('event.create', ['subdomain' => $role->subdomain]);
            }
        }

        // Fall back to single editor role
        $editorRoles = $user->editor()->get();
        if ($editorRoles->count() === 1) {
            return redirect()->route('event.create', ['subdomain' => $editorRoles->first()->subdomain]);
        }

        return redirect()->route('home')->with('error', __('messages.set_default_schedule'));
    }

    /**
     * "Save these tickets as a preset" that Tickets > Ticket presets could not hold is refused
     * before the event is saved, so nothing is half done (TicketPresets::assertSavable()).
     */
    private function refuseUnsavablePreset(Request $request, Role $presetSchedule): void
    {
        if ($request->boolean('save_ticket_preset') && TicketPresets::mayEdit($request->user(), $presetSchedule)) {
            TicketPresets::assertSavable($presetSchedule, $request);
        }
    }

    public function store(EventCreateRequest $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // Asked before the save, which is what makes it "first". Not the owner count: saveEvent()
        // can attach a new venue to this user as its owner.
        // A member the ticket preset switch binds adds events on the owner's account, so they never
        // stop counting as having made none (create() leaves them out of the first-event form too).
        $isFirstEvent = $request->user()->createdEvents()->doesntExist()
            && ! TicketPresets::lockedFor($request->user(), $role);

        $this->refuseUnsavablePreset($request, $role);

        $event = $this->eventRepo->saveEvent($role, $request, null, true, $role->captureTimezone());

        $this->linkParticipantBookings($role, $event, []);

        $gallery = $this->syncGallery($request, $role, $event);

        // Create polls from form data
        if ($role->isPro() && $request->has('polls')) {
            $sortOrder = 0;
            foreach (array_slice($request->input('polls', []), 0, 5) as $pollData) {
                $question = trim($pollData['question'] ?? '');
                $options = json_decode($pollData['options'] ?? '[]', true);
                $options = array_values(array_filter(array_map('trim', $options ?: [])));
                if ($question && count($options) >= 2) {
                    EventPoll::create([
                        'event_id' => $event->id,
                        'question' => Str::limit($question, 500),
                        'options' => array_slice($options, 0, 10),
                        'sort_order' => $sortOrder++,
                        'allow_user_options' => ! empty($pollData['allow_user_options']) && $pollData['allow_user_options'] !== '0',
                        'require_option_approval' => ! empty($pollData['require_option_approval']) && $pollData['require_option_approval'] !== '0',
                    ]);
                }
            }
        }

        // "Save these tickets as a preset" (Tickets tab, bottom). Written to the event's OWN schedule,
        // not the one in the address, and only by whoever may change that schedule's presets: its
        // owner, or an editor while the team does not pick from presets (TicketPresets::mayEdit()).
        if ($request->boolean('save_ticket_preset')) {
            $presetSchedule = $event->ticketingRole() ?? Role::subdomain($subdomain)->first();
            if ($presetSchedule && TicketPresets::mayEdit($request->user(), $presetSchedule)) {
                TicketPresets::saveFromEvent(
                    $presetSchedule,
                    $event->fresh(['tickets', 'addons', 'promoCodes']),
                    (string) $request->input('ticket_preset_name', ''),
                    $request->boolean('ticket_preset_default'),
                );
            }
        }

        if ($request->input('agenda_ai_prompt')) {
            $event->agenda_ai_prompt = $request->input('agenda_ai_prompt');
            $event->save();
        }
        // The photo an agenda scan on this create form kept (parseEventParts()), posted back by
        // name. Deleting the event's agenda image deletes the file it names, so only a name issued
        // to this schedule is taken (AiImageIssuance); the shape check alone took any schedule's
        // agenda file. Enterprise, as agenda scanning is: that endpoint is the only issuer, and
        // this covers a plan that lapsed between the scan and the save.
        $agendaImageRejected = false;
        if ($request->input('agenda_image_url') && $role->isEnterprise()) {
            $agendaUrl = AiImageIssuance::accept('agenda', $request->input('agenda_image_url'), $role);
            if ($agendaUrl) {
                $event->agenda_image_url = $agendaUrl;
                $event->save();

                // Used up right after the save that stores it, as a flyer is in saveEvent().
                AiImageIssuance::consume($agendaUrl);
            } else {
                $agendaImageRejected = true;
            }
        }
        $this->rememberAgendaSettings($request, $role);

        if ($request->input('save_ai_prompt_default')) {
            $role->agenda_ai_prompt = $request->input('agenda_ai_prompt');
            $role->save();
        }

        $role->autoCurateEvent($event, $request->user());

        session()->forget('pending_request');
        session()->forget('pending_request_allow_guest');
        session()->forget('pending_request_form');

        if ($event->starts_at) {
            // Schedule-local date so the redirect opens the calendar month the event appears in.
            $date = Carbon::parse($event->saleEventDateFromStartsAt());
        } else {
            $date = Carbon::now();
        }

        $data = [
            'subdomain' => $subdomain,
            'tab' => 'schedule',
            'month' => $date->month,
            'year' => $date->year,
        ];

        // As in update(): the event is created, without the flyer or agenda image the save refused.
        // The layout toasts a single error string, so a save that refused both says both in it; it
        // used to return on the flyer and never mention the agenda.
        $refused = array_filter([
            $this->eventRepo->aiImageRejected ? __('messages.ai_image_not_applied') : null,
            $agendaImageRejected ? __('messages.agenda_image_not_applied') : null,
        ]);

        if (! $refused && ! GalleryUtils::errorMessage($gallery) && ($checkout = $this->subscribeAfterSave($request, $event))) {
            return $checkout->with('message', __('messages.event_created'));
        }

        $redirect = redirect(route('role.view_admin', $data));
        $this->flashGalleryPublished($redirect, $gallery, $event, $subdomain);

        // The first event gets a panel on the schedule page with its link, instead of only a
        // toast: it is the moment the page first has something on it to share. Set on both
        // branches below - a refused flyer does not make the event any less created.
        //
        // An internal event has no public page, so there is nothing for the panel to say. A draft
        // is a 404 for guests until published, so it gets the panel without a link.
        // What the form most often leaves for later, so the page it lands on can offer it.
        $hasLocation = (bool) $event->event_url || $event->roles()->where('roles.type', 'venue')->exists();
        $hasTickets = $event->tickets_enabled || $event->rsvp_enabled || filled($event->registration_url);

        if (! $isFirstEvent && ! $event->is_internal) {
            // Every later event: one line with its link, instead of a toast that is gone before
            // the link can be copied.
            $redirect->with('event_created', [
                'name' => $event->name,
                'is_draft' => (bool) $event->is_draft,
                'url' => $event->is_draft ? null : $event->getUndatedGuestUrl($subdomain),
                'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
                'has_location' => $hasLocation,
                'has_tickets' => $hasTickets,
            ]);
        }

        if ($isFirstEvent && ! $event->is_internal) {
            $redirect->with('first_event_created', [
                'name' => $event->name,
                'has_location' => $hasLocation,
                'is_draft' => (bool) $event->is_draft,
                'url' => $event->is_draft ? null : $event->getUndatedGuestUrl($subdomain),
                'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
                // A draft's panel can publish it in place rather than only say "when you are ready".
                'publish_url' => $event->is_draft
                    ? route('event.publish', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)])
                    : null,
            ]);
        }

        // An event landing on the schedule a setup guide belongs to: the Schedule tab answers it
        // with the guide's "Your page" panel (SetupGuide::surface()). Only an event that is ON
        // the page: answering a draft with "is on your page" would name the last public event
        // instead, and take the toast that says the draft was saved.
        if (SetupGuide::belongsTo($request->user(), $role) && SetupGuide::onPage($event)) {
            $redirect->with('setup_guide_saved', true);
        }

        if ($galleryError = GalleryUtils::errorMessage($gallery)) {
            $refused[] = $galleryError;
        }

        if ($refused) {
            return $redirect->with('error', implode(' ', $refused));
        }

        return $redirect->with('message', __('messages.event_created'));
    }

    public function curate(Request $request, $subdomain, $hash)
    {
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::findOrFail($event_id);

        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does.
        $role = Role::findForGuestOrFail($subdomain);

        if ($event->isMembersOnly() || $event->is_private) {
            // Who may reach a hidden event here: a member of a schedule the event is ON, or an
            // admin. Membership of $subdomain says nothing about the event, since that is the
            // schedule it would be added TO. Asked that way, anybody who runs a curator could add
            // another schedule's draft, or a booking the API had listed, to it, and then see it
            // there as one of its members.
            $user = auth()->user();
            $isEventMemberOrAdmin = $user
                && ($user->isAdmin() || $event->roles->contains(fn ($r) => $user->isMember($r->subdomain)));

            // A draft or a booking answers as an unknown event does: this is the exception
            // findOrFail() above throws for an id that matches nothing, so the JSON the import page
            // reads is that one's too, where abort(404) sent a different body.
            if ($event->isMembersOnly() && ! $isEventMemberOrAdmin) {
                throw (new ModelNotFoundException)->setModel(Event::class, [$event->id]);
            }

            // An unlisted event only by its own people, and never onto another schedule.
            if ($event->is_private && (! $isEventMemberOrAdmin || ! $event->roles->contains('id', $role->id))) {
                abort(404);
            }
        }

        // Only a curator lists somebody else's event. A venue and a performer are put on an event
        // by the event's own people, in its form: attached here, any schedule could name itself
        // the venue or a performer of a stranger's event, and be treated as one from then on.
        if (! $role->isCurator()) {
            if ($request->ajax()) {
                return response()->json(['success' => false, 'message' => __('messages.not_authorized')], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Check if the user is authorized to curate events for this role
        if ((! auth()->user() || ! auth()->user()->isEditor($subdomain)) && ! $role->acceptEventRequests()) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.not_authorized'),
                ], 403);
            }

            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Check if the event is already curated by this role
        if ($role->events()->where('event_id', $event->id)->exists()) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => __('messages.event_already_curated'),
                ], 400);
            }

            return redirect()->back()->with('error', __('messages.event_already_curated'));
        }

        // Add the event to the curator's schedule.
        //
        // The editor test is kept as the rule for a CLAIMED curator, exactly as before: this
        // endpoint's own gate only requires acceptEventRequests(), so any signed-in visitor
        // reaches it, and routing that through autoAcceptsEventFrom() would auto-publish for a
        // mere `viewer` (isMember counts viewer, isEditor does not) and for any visitor at all
        // whenever require_approval is off. Those are somebody else's public pages.
        //
        // The one case the old inline rule got wrong was an OWNERLESS placeholder: it wrote
        // is_accepted = null there, and accept() requires isEditor(), which a role with no owner
        // has nobody to satisfy - a pending row no human could ever clear. An ownerless schedule
        // has no one to ask, so there is nothing to hold the event back for.
        $accepted = (auth()->user() && auth()->user()->isEditor($subdomain)) || ! $role->user_id;

        $role->events()->attach($event->id, [
            'is_accepted' => $accepted ?: null,
        ]);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.event_added_to_schedule'),
                'event_url' => $event->getGuestUrl($subdomain),
            ]);
        }

        return back()->with('message', __('messages.event_added_to_schedule'));
    }

    public function uncurate(Request $request, $subdomain, $hash)
    {
        $event_id = UrlUtils::decodeId($hash);
        $event = Event::findOrFail($event_id);

        if (! auth()->user()->isEditor($subdomain)) {
            return back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // An auto-sourced row would be relinked by the next app:sync-curator-sources pass, so
        // record the removal as a decline instead of detaching. is_accepted = false is already
        // the app's "declined" state and every read site honours it.
        $isAutoSourced = $role->events()
            ->wherePivot('event_id', $event->id)
            ->wherePivot('is_auto_sourced', true)
            ->exists();

        // Same reasoning for the schedule that CREATED the event. events.creator_role_id is
        // write-once, so detaching here strands it, and a missing event_role row is the one state
        // no arm of Event::scopeManagedThrough() can rescue: the schedule's own team silently
        // loses the event's sales and check-ins while the owner keeps them through
        // events.user_id. Decline it instead - the guest-side reads honour is_accepted = false,
        // so the listing still clears.
        $isCreator = $event->creator_role_id && (int) $event->creator_role_id === (int) $role->id;

        if ($isAutoSourced || $isCreator) {
            $role->events()->updateExistingPivot($event->id, ['is_accepted' => false]);
        } else {
            $role->events()->detach($event->id);
        }

        return back()->with('message', __('messages.uncurate_event'));
    }

    public function generateFlyer(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->canGenerateAiImage()) {
            return response()->json(['error' => __('messages.ai_daily_limit_reached', ['limit' => $role->aiImageDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! config('services.openai.api_key') && ! config('services.google.gemini_key')) {
            return response()->json(['error' => __('messages.openai_key_required')], 422);
        }

        $request->validate([
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
            'name' => 'nullable|string',
            'starts_at' => 'nullable|string',
            'duration' => 'nullable|numeric',
            'short_description' => 'nullable|string',
            'category_id' => 'nullable|integer',
            'venue_name' => 'nullable|string',
            'venue_address1' => 'nullable|string',
            'venue_city' => 'nullable|string',
        ]);

        $eventId = UrlUtils::decodeId($request->input('event_id'));

        if ($eventId) {
            $event = Event::with(['roles', 'tickets'])->findOrFail($eventId);

            if ($request->user()->cannot('update', $event)) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            if (! $event->roles()->wherePivot('role_id', $role->id)->wherePivot('is_accepted', true)->exists()) {
                return response()->json(['error' => __('messages.not_authorized')], 404);
            }
        } else {
            $event = new Event;
            $event->name = $request->input('name');
            $event->starts_at = $request->input('starts_at');
            $event->duration = $request->input('duration');
            $event->short_description = $request->input('short_description');
            $event->category_id = $request->input('category_id');
            $event->setRelation('roles', collect([]));
            $event->setRelation('tickets', collect([]));
        }

        if ($request->input('venue_name') || $request->input('venue_address1')) {
            $venueRole = new Role;
            $venueRole->type = 'venue';
            $venueRole->name = $request->input('venue_name', '');
            $venueRole->address1 = $request->input('venue_address1', '');
            $venueRole->city = $request->input('venue_city', '');
            $roles = $event->relationLoaded('roles') ? $event->roles->filter(fn ($r) => ! $r->isVenue()) : collect([]);
            $event->setRelation('roles', $roles->push($venueRole));
        }

        $requestId = Str::uuid()->toString();
        Cache::put("ai_flyer_{$requestId}", ['status' => 'processing'], 300);

        $styleInstructions = $request->input('style_instructions');
        $customPrompt = $request->input('custom_prompt');
        $roleId = $role->id;
        $userId = auth()->id();

        dispatch(function () use ($requestId, $event, $styleInstructions, $role, $customPrompt, $eventId, $roleId, $userId, $subdomain) {
            set_time_limit(120);

            try {
                $imageData = GeminiUtils::generateEventFlyer($event, $styleInstructions, $role, $customPrompt);

                if (! $imageData) {
                    \Log::warning('AI flyer generation returned no image data', [
                        'role_id' => $roleId,
                        'event_id' => $eventId,
                    ]);
                    Cache::put("ai_flyer_{$requestId}", ['status' => 'failed'], 300);

                    return;
                }

                $filename = ImageUtils::saveImageData($imageData, 'generated_flyer.png', 'flyer_');

                // Keyed to the schedule in the URL, which is the one EventRepo::saveEvent() checks
                // the posted ai_flyer_image against; the event may not exist yet.
                AiImageIssuance::record($filename, $roleId, $userId);

                UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_FLYER, $roleId);

                if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                    $flyerUrl = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                    $flyerUrl = url('/storage/'.$filename);
                } else {
                    $flyerUrl = $filename;
                }

                $result = [
                    'status' => 'completed',
                    'success' => true,
                    'flyer_image_url' => $flyerUrl,
                    'delete_url' => route('event.delete_image', ['subdomain' => $subdomain]),
                ];

                $result['flyer_image_filename'] = $filename;

                Cache::put("ai_flyer_{$requestId}", $result, 300);
            } catch (ContentModerationException $e) {
                Cache::put("ai_flyer_{$requestId}", ['status' => 'failed', 'error' => __('messages.ai_content_moderation_blocked')], 300);
            } catch (\Exception $e) {
                \Log::error('AI flyer generation failed: '.$e->getMessage(), [
                    'role_id' => $roleId,
                    'event_id' => $eventId,
                    'exception' => get_class($e),
                ]);
                report($e);
                Cache::put("ai_flyer_{$requestId}", ['status' => 'failed'], 300);
            }
        })->afterResponse();

        return response()->json(['request_id' => $requestId]);
    }

    public function pollFlyer($subdomain, $requestId)
    {
        if (! auth()->check() || ! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $data = Cache::get("ai_flyer_{$requestId}");

        if (! $data) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json($data);
    }

    public function getEventDetailsPrompt(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:category_id,short_description,description,flyer_image',
            'name' => 'required|string',
            'venue_name' => 'nullable|string',
            'venue_address1' => 'nullable|string',
            'venue_city' => 'nullable|string',
        ]);

        $elements = $request->input('elements');
        $textElements = array_values(array_filter($elements, fn ($el) => $el !== 'flyer_image'));

        $prompt = ! empty($textElements)
            ? GeminiUtils::buildEventDetailsPrompt(
                $request->input('name'),
                $request->input('short_description'),
                $request->input('schedule_name', $role->name),
                $request->input('schedule_type', $role->type),
                $textElements,
                $request->input('description')
            )
            : '';

        $response = ['success' => true, 'prompt' => $prompt];

        if (in_array('flyer_image', $elements)) {
            $event = new Event;
            $event->name = $request->input('name');
            $event->starts_at = $request->input('starts_at');
            $event->duration = $request->input('duration');
            $event->short_description = $request->input('short_description');
            $event->category_id = $request->input('category_id');
            $event->setRelation('roles', collect([]));
            $event->setRelation('tickets', collect([]));

            if ($request->input('venue_name') || $request->input('venue_address1')) {
                $venueRole = new Role;
                $venueRole->type = 'venue';
                $venueRole->name = $request->input('venue_name', '');
                $venueRole->address1 = $request->input('venue_address1', '');
                $venueRole->city = $request->input('venue_city', '');
                $event->setRelation('roles', collect([$venueRole]));
            }

            $styleDescription = GeminiUtils::buildStyleContext($role);
            $flyerPrompt = GeminiUtils::buildFlyerPrompt($event, $request->input('style_instructions'), $styleDescription, $role);
            $response['image_prompts'] = ['flyer_image' => $flyerPrompt];
        }

        return response()->json($response);
    }

    public function generateEventDetails(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! $role->canMakeAiContentRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => $role->aiContentDailyLimit()])], 422);
        }

        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $request->validate([
            'elements' => 'required|array|min:1',
            'elements.*' => 'in:category_id,short_description,description',
            'name' => 'required|string',
            'style_instructions' => 'nullable|string|max:500',
            'custom_prompt' => 'nullable|string|max:5000',
            'save_instructions' => 'nullable|boolean',
        ]);

        $elements = $request->input('elements');

        try {
            $results = GeminiUtils::generateEventDetails(
                $request->input('name'),
                $request->input('short_description'),
                $request->input('schedule_name', $role->name),
                $request->input('schedule_type', $role->type),
                $elements,
                $request->input('description'),
                $request->input('custom_prompt'),
                $request->input('style_instructions')
            );

            if (empty($results)) {
                return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
            }

            UsageTrackingService::track(UsageTrackingService::GEMINI_GENERATE_EVENT_DETAILS, $role->id);

            if ($request->input('save_instructions')) {
                $role->update(['ai_content_instructions' => $request->input('style_instructions', '')]);
            }

            $results['success'] = true;

            return response()->json($results);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        } catch (\Exception $e) {
            \Log::error('AI event details generation failed: '.$e->getMessage(), ['role_id' => $role->id]);

            return response()->json(['error' => __('messages.ai_details_generation_failed')], 500);
        }
    }

    public function uploadImage(Request $request, $subdomain)
    {
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction')], 403);
        }

        // The schedule's own editors. Any signed-in account could post here, to any schedule's
        // address, and the file is kept on the server.
        if (! $request->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $file = $request->file('image');

        if (! $file) {
            return response()->json(['success' => false, 'error' => 'No file uploaded'], 400);
        }

        // Validate file extension (whitelist only safe image extensions)
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedExtensions)) {
            return response()->json(['success' => false, 'error' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp'], 400);
        }

        // Validate MIME type
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $mimeType = $file->getMimeType();
        if (! in_array($mimeType, $allowedMimeTypes)) {
            return response()->json(['success' => false, 'error' => 'Invalid file type'], 400);
        }

        // Validate that it's actually an image
        $imageInfo = @getimagesize($file->getPathname());
        if ($imageInfo === false) {
            return response()->json(['success' => false, 'error' => 'File is not a valid image'], 400);
        }

        // Use Laravel's storage directory instead of /tmp for security
        $tempDir = storage_path('app/temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0700, true);
        }

        $basename = 'event_'.strtolower(Str::random(32)).'.'.$extension;
        $filename = $tempDir.'/'.$basename;
        move_uploaded_file($file->getPathname(), $filename);

        return response()->json(['success' => true, 'filename' => $basename]);
    }

    public function downloadIcal($subdomain, $slug, $id, $date = null)
    {
        $user = auth()->user();

        // The abort(404) a subdomain that matches nothing reaches below, for a deleted schedule
        // or an unpublished one to anybody outside it. Its events' .ics files used to be served.
        $role = Role::subdomain($subdomain)->first();

        if (! $role || ! $role->isVisibleToGuest($user)) {
            abort(404);
        }

        $isMemberOrAdmin = $user && ($user->isMember($subdomain) || $user->isAdmin());

        // Only an event this schedule's own page shows this visitor, and otherwise the 404 an
        // unknown event gets. This used to serve any event merely attached to the schedule, one
        // it had declined or not yet answered included, to answer a locked one with a 403 that
        // said it was there, and to refuse an unlisted one to the very people its page shows it
        // to, so the page's own Apple Calendar link 404'd for them. The page's rules:
        // - accepted on this schedule, as EventRepo::getEvent() asks; its own people also reach
        //   what is pending here, as they do on the page;
        // - not members-only (Event::isMembersOnly()): not a draft, and not an appointment
        //   booking, whose .ics goes out behind the booking's own secret instead
        //   (AppointmentController::ical());
        // - past any password: a member, an admin or a session that entered it, as
        //   RoleController::bypassesEventPassword() has it. Unlisted is no bar of its own, as it
        //   is none on the page: anybody holding the link may open it.
        $event = Event::whereHas('roles', fn ($q) => $q->where('roles.id', $role->id)
            ->when(! $isMemberOrAdmin, fn ($q) => $q->where('event_role.is_accepted', true)))
            ->find(UrlUtils::decodeId($id));

        if (! $event
            || ($event->isMembersOnly() && ! $isMemberOrAdmin)
            || ($event->isPasswordProtected() && ! $isMemberOrAdmin && ! session()->has('event_password_'.$event->id))) {
            abort(404);
        }

        // ?to=google and ?to=outlook: that calendar's own "new entry" address, for the month's
        // preview card, which holds what an entry needs only here, on the server. Behind the
        // gate above, so the link answers exactly where this event's .ics does. The address is
        // built here and nothing in it comes from the request but which of the two is wanted.
        // Its notes are the event's page, as in the mails: the description has no length cap
        // and would otherwise ride in the Location header.
        // The date in the address is used only where it is one of this event's own nights (a
        // one-off event has none, a series only the days it is on), the page it names is the
        // schedule's own domain where it has one, as in the mails, and a cancelled event is
        // left to the file, which says STATUS:CANCELLED: an entry made here could not.
        $to = request()->query('to');
        if (in_array($to, ['google', 'outlook'], true) && ! $event->is_cancelled) {
            // isOccurrenceDate() first: the route lets any eight digits through, and
            // matchesDate() parses what it is handed (2026-13-45 was a 500 here, where the
            // file itself ignores such a date).
            $night = ($date && $event->days_of_week && Event::isOccurrenceDate($date) && $event->matchesDate($date, $event->scheduleTimezone())) ? $date : null;
            // No night, no dated page: handed null, getGuestUrl() names the series' first date.
            $page = $event->getGuestUrl($role->subdomain, $night ?: false, true) ?: '';
            // Asked from the page's translation (?lang=), the entry links to that translation.
            $pageLang = request()->query('lang');
            if ($page !== '' && is_string($pageLang) && $pageLang === $role->translation_language_code) {
                $page .= $role->langQuerySuffix($pageLang);
            }
            $entryEvent = (is_string($pageLang) && $role->offersTranslation() && $pageLang === $role->translation_language_code) ? $event->readIn($pageLang) : $event;
            $entry = $to === 'google' ? $entryEvent->getGoogleCalendarUrl($night, $page) : $entryEvent->getMicrosoftCalendarUrl($night, $page);

            return redirect()->away($entry)->withHeaders([
                'Cache-Control' => 'no-store, private',
                'X-Robots-Tag' => 'noindex, nofollow',
            ]);
        }

        // Asked from the page's translation (?lang=, which the guest mails carry too), the entry is
        // named and described in it, as the page is.
        $fileLang = request()->query('lang');
        $read = (is_string($fileLang) && $role->offersTranslation() && $fileLang === $role->translation_language_code)
            ? $event->readIn($fileLang)
            : $event;
        $title = $read->getTitle();
        $description = $read->description_html ? strip_tags($read->description_html) : ($event->role() ? strip_tags($event->role()->description_html) : '');
        $location = $event->venue ? $event->venue->bestAddress() : '';
        $duration = $event->duration > 0 ? $event->duration : 2;
        // UTC stamp: rebuild a dated occurrence from the venue's time-of-day so this .ics agrees
        // with the subscription feed it shares a UID with (FeedController::buildVevent).
        $startAt = $date ? $event->occurrenceStartUtc($date) : $event->getStartDateTime();
        $startDate = $startAt->format('Ymd\THis\Z');
        $endDate = $startAt->addMinutes(Event::durationHoursToMinutes($duration))->format('Ymd\THis\Z');

        // Stable UID shared with the subscription feed (FeedController) so calendar clients update the
        // existing entry rather than creating a duplicate; SEQUENCE bumps whenever a material detail
        // changes (EventRepo), and STATUS:CANCELLED marks a cancelled occurrence.
        $domain = parse_url(config('app.url'), PHP_URL_HOST) ?: 'eventschedule.com';
        $uid = $date ? "event-{$event->id}-{$date}@{$domain}" : "event-{$event->id}@{$domain}";

        $ical = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Event Schedule//EN\r\nMETHOD:PUBLISH\r\nBEGIN:VEVENT\r\n";
        $ical .= 'UID:'.$uid."\r\n";
        $ical .= 'SEQUENCE:'.((int) $event->ical_sequence)."\r\n";
        $ical .= 'SUMMARY:'.$this->escapeIcalText($title)."\r\n";
        $ical .= 'DESCRIPTION:'.$this->escapeIcalText($description)."\r\n";
        $ical .= 'DTSTART:'.$startDate."\r\n";
        $ical .= 'DTEND:'.$endDate."\r\n";
        $ical .= 'LOCATION:'.$this->escapeIcalText($location)."\r\n";
        if ($event->is_cancelled) {
            $ical .= "STATUS:CANCELLED\r\n";
        }
        $ical .= "END:VEVENT\r\nEND:VCALENDAR";

        return response($ical, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="event.ics"',
        ]);
    }

    private function escapeIcalText(string $text): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\r", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'],
            $text
        );
    }
}
