<?php

namespace App\Http\Controllers;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventFormExtras;
use App\Actions\Events\SaveEventFormExtrasInput;
use App\Actions\Events\SaveEventFormExtrasOutcome;
use App\Actions\Events\SaveEventOutcome;
use App\Actions\Media\RemovePicture;
use App\Http\Requests\EventCreateRequest;
use App\Http\Requests\EventUpdateRequest;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Queries\Events\EventStock;
use App\Services\Dashboard\SetupGuide;
use App\Services\Events\ClonePayload;
use App\Services\Events\EventUrls;
use App\Services\Events\FlyerHandoff;
use App\Services\Events\ToolHandoff;
use App\Services\Media\GalleryUtils;
use App\Services\Media\WaitingImage;
use App\Services\Schedules\SchedulePlan;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\TicketPresets;
use App\Support\RefusedPosts;
use App\Utils\UrlUtils;
use App\View\Events\ChangeNoticePreview;
use App\View\Events\EventFormPage;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The event form: opening it, saving it, copying an event into it, and the small things it asks for
 * while it is open. What becomes of an event afterwards is EventLifecycleController's, which events
 * a schedule lists EventListingController's, and what AI writes for the form EventAiController's.
 */
class EventController extends Controller
{
    /** The pictures deleteImage() removes, by the name the edit page gives them, in the order it asks. */
    private const PICTURES = [
        'flyer' => 'flyer_image_url',
        'agenda' => 'agenda_image_url',
    ];

    public function deleteImage(Request $request, $subdomain, RemovePicture $removePicture)
    {
        $event_id = UrlUtils::decodeId($request->hash);
        $event = Event::findOrFail($event_id);

        if ($request->user()->cannot('update', $event)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Every picture whose name the request gives, compared loosely as the two separate checks
        // this replaces did, so a JSON `true` (equal to both names) still removes both.
        foreach (self::PICTURES as $type => $column) {
            if ($request->image_type == $type) {
                $removePicture->handle($event, $column);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('messages.deleted_image')]);
        }

        return redirect(route('event.edit', ['subdomain' => $subdomain, 'hash' => $request->hash]))
            ->with('message', __('messages.deleted_image'));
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

        $mailable = ChangeNoticePreview::of($event, $user, $request->only([
            'name', 'event_date', 'start_time', 'duration', 'event_url', 'venue_id', 'venue_name', 'notify_message',
        ]));

        return response($mailable->render());
    }

    public function create(Request $request, $subdomain)
    {
        restore_pending_action();

        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $user = $request->user();
        $role = Role::subdomain($subdomain)->firstOrFail();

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

        $clonedData = session('cloned_event');
        // An agenda or a flyer from a free tool's "Publish as a live event" (ToolHandoff): read, never
        // stored, so a refresh or a refused save opens it again. A copy in progress comes first.
        $handoff = $clonedData ? null : ToolHandoff::forForm($request->query());
        $page = (new EventFormPage)->forNew($user, $role, $subdomain, $clonedData, session('pending_request'), $request->date, RefusedPosts::read(), $handoff);

        if ($clonedData) {
            // Clear cloned data from session
            session()->forget('cloned_event');
        }

        return view('event/edit', $page);
    }

    /**
     * Records that the viewer pressed Save on their first event's form. Fired once by the form's
     * script on the first submit or the first field the browser refuses, so it is stamped even
     * when nothing reaches store() (a required field left empty) and before a server refusal.
     *
     * Per USER and first-touch only, like SubscriptionController::paywallSeen(), and only while
     * the caller has made no event: the server decides what "first" is, not the page. Hosted
     * only, because only the hosted install's numbers are ever read (the growth export).
     */
    public function firstEventTried(Request $request, $subdomain)
    {
        $user = auth()->user();

        if (! config('app.hosted') || ! $user->isEditor($subdomain)) {
            return response()->json(['ok' => false], 403);
        }

        // Base query builder + whereNull: writes at most once and leaves users.updated_at alone,
        // which the admin active-users metric keys off.
        if ($user->createdEvents()->doesntExist()) {
            DB::table('users')
                ->where('id', $user->id)
                ->whereNull('first_event_tried_at')
                ->update(['first_event_tried_at' => now()]);
        }

        return response()->json(['ok' => true]);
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
        // adds through AutoCurateEvent, and not on every curator the source happened to be on.
        // A template keeps its curators, because somebody saved that listing on purpose.
        $payload = ClonePayload::of($event);
        $payload['curators'] = [];
        $payload['curator_groups'] = [];
        // What the copy came from, for the form's word when it is renamed and still lists the
        // source's performers (EventFormPage::copiedLineup()). Never on a template, which is
        // saved on purpose with its lineup.
        $payload['copied_from'] = ['name' => (string) $event->name];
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

        // Use the creator role's subdomain to determine the correct groups/sub-schedules
        $creatorRole = $event->creatorRole;
        $effectiveSubdomain = $creatorRole ? $creatorRole->subdomain : $subdomain;
        $effectiveRole = Role::subdomain($effectiveSubdomain)->firstOrFail();

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isClaimed()) {
            return redirect()->back()->with('error', __('messages.email_not_verified'));
        }

        return view('event/edit', (new EventFormPage)->forOpen($user, $role, $effectiveRole, $event, $subdomain, $this->monthOnScreen($request), RefusedPosts::read()));
    }

    public function update(EventUpdateRequest $request, SaveEvent $saveEvent, SaveEventFormExtras $saveExtras, $subdomain, $hash)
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

            if ($current !== '' && $requested !== $current && (new EventStock($event))->hasSettledMoney()) {
                return back()
                    ->withErrors(['ticket_currency_code' => __('messages.currency_locked_after_sales')])
                    ->withInput();
            }
        }

        $this->refuseUnsavablePreset($request, (new EventSelling($event))->ticketingRole() ?? $role);

        // Who was on the event before this save, so the Participants tab can tell who is new.
        $talentBefore = $event->roles()->where('roles.type', 'talent')->pluck('roles.id')->all();

        $saved = $saveEvent->handle($input = $request->toInput($role, $event));

        $extras = $saveExtras->handle(new SaveEventFormExtrasInput($role, $event, $input->fields, $input->actor, false, $talentBefore, $saved->memberKeyMap));
        $this->warnOfBookingsKeptUnlinked($extras);
        $gallery = $extras->gallery;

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
        if (! auth()->user()->isEditor($subdomain)) { // @phpstan-ignore booleanNot.alwaysFalse (asked again after the save, as before it)
            return redirect(route('home'));
        }

        $data = [
            'subdomain' => $subdomain,
            'tab' => 'schedule',
            'month' => $date->month,
            'year' => $date->year,
        ];

        $message = $this->updatedMessage($request, $saved);

        // Only a save that went through whole: the layout toasts one message, and a refused flyer
        // or gallery is said on the schedule page below.
        if (! $saved->aiImageRejected && ! GalleryUtils::errorMessage($gallery)
            && ($checkout = $this->subscribeAfterSave($request, $event))) {
            return $checkout->with('message', $message);
        }

        $redirect = redirect(route('role.view_admin', $data));
        $this->flashGalleryPublished($redirect, $gallery, $event, $subdomain);

        // Instead of the success toast, which the layout would show in its place: the event saved,
        // and the flyer did not (SaveEventOutcome::$aiImageRejected).
        if ($saved->aiImageRejected) {
            return $redirect->with('error', __('messages.ai_image_not_applied'));
        }

        // The same: the layout toasts one message, and an error outranks a success.
        if ($galleryError = GalleryUtils::errorMessage($gallery)) {
            return $redirect->with('error', $galleryError);
        }

        return $redirect->with('message', $message);
    }

    /**
     * What the toast says after an update: who was told about the change, if anybody.
     */
    private function updatedMessage(Request $request, SaveEventOutcome $saved): string
    {
        // Tell the organizer who was emailed about the change.
        //
        // "attendees" only holds when the recipients really are ticket holders. Somebody who left an
        // address on the public page is not an attendee, so a count including them uses the neutral
        // string - otherwise an event with an interest list and no sales reported "saved without
        // notifying" while the mail went out.
        $notified = $saved->notifiedCount;
        $interested = $saved->notifiedInterestCount ?? 0;

        $message = $notified
            ? ($interested > 0
                // trans_choice, not __(): __() does not pluralise, so the string rendered
                // literally as "5 person/people notified".
                ? trans_choice('messages.people_notified', $notified, ['count' => $notified])
                : __('messages.attendees_notified', ['count' => $notified]))
            : ($request->boolean('notify_attendees')
                ? __('messages.saved_without_notifying')
                : __('messages.event_updated'));

        return $message;
    }

    /**
     * A picked booking whose row became a participant this schedule already has booking details
     * about stays where it was (SaveEventFormExtras); say so, or the second copy looks lost.
     */
    private function warnOfBookingsKeptUnlinked(SaveEventFormExtrasOutcome $extras): void
    {
        if ($extras->bookingsKeptUnlinked !== []) {
            session()->flash('warning', __('messages.participant_booking_kept_unlinked', ['name' => implode(', ', array_unique($extras->bookingsKeptUnlinked))]));
        }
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
        $selling = (new EventSelling($event))->ticketingRole();

        if (! $selling || $selling->user_id !== $request->user()->id || (new SchedulePlan($selling))->canSellPaidTickets() || is_demo_role($selling)) {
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
            'url' => $hidden ? null : (new EventUrls($event))->getUndatedGuestUrl($subdomain).'#gp-gallery',
            'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]).'#section-gallery',
        ]);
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

    public function store(EventCreateRequest $request, SaveEvent $saveEvent, SaveEventFormExtras $saveExtras, $subdomain)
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

        $event = ($saved = $saveEvent->handle($input = $request->toInput($role)))->event;

        $extras = $saveExtras->handle(new SaveEventFormExtrasInput($role, $event, $input->fields, $input->actor, true, [], $saved->memberKeyMap));
        $this->warnOfBookingsKeptUnlinked($extras);
        $gallery = $extras->gallery;
        $agendaImageRejected = $extras->agendaImageRejected;

        session()->forget(['pending_request', 'pending_request_allow_guest', 'pending_request_form']);
        FlyerHandoff::afterSave($request->input('handoff_flyer'), $input->flyer);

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
            $saved->aiImageRejected ? __('messages.ai_image_not_applied') : null,
            $agendaImageRejected ? __('messages.agenda_image_not_applied') : null,
        ]);

        if (! $refused && ! GalleryUtils::errorMessage($gallery) && ($checkout = $this->subscribeAfterSave($request, $event))) {
            return $checkout->with('message', __('messages.event_created'));
        }

        $redirect = redirect(route('role.view_admin', $data));
        $this->flashGalleryPublished($redirect, $gallery, $event, $subdomain);

        $this->flashCreated($redirect, $request, $role, $event, $isFirstEvent, $subdomain);

        if ($galleryError = GalleryUtils::errorMessage($gallery)) {
            $refused[] = $galleryError;
        }

        if ($refused) {
            return $redirect->with('error', implode(' ', $refused));
        }

        return $redirect->with('message', __('messages.event_created'));
    }

    /**
     * The panels a new event is answered with on the schedule page, beside the toast.
     */
    private function flashCreated(RedirectResponse $redirect, Request $request, Role $role, Event $event, bool $isFirstEvent, string $subdomain): void
    {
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
                'url' => $event->is_draft ? null : (new EventUrls($event))->getUndatedGuestUrl($subdomain),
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
                'url' => $event->is_draft ? null : (new EventUrls($event))->getUndatedGuestUrl($subdomain),
                'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
                // A draft's panel can publish it in place rather than only say "when you are ready".
                'publish_url' => $event->is_draft
                    ? route('event.publish', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)])
                    : null,
            ]);
        }

        // An event landing on the schedule a setup guide belongs to: the Schedule tab answers it
        // with the guide's "Your page" panel (SetupGuideOnPage::surface()). Only an event that is ON
        // the page: answering a draft with "is on your page" would name the last public event
        // instead, and take the toast that says the draft was saved.
        if (SetupGuide::belongsTo($request->user(), $role) && SetupGuide::onPage($event)) {
            $redirect->with('setup_guide_saved', true);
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

        if ($refused = WaitingImage::refuses($file)) {
            return response()->json(['success' => false, 'error' => $refused], 400);
        }

        $basename = WaitingImage::keep($file);

        return response()->json(['success' => true, 'filename' => $basename]);
    }
}
