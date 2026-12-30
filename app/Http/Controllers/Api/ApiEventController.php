<?php

namespace App\Http\Controllers\Api;

use App\Actions\Events\DeleteEvent;
use App\Actions\Events\DeleteEventInput;
use App\Actions\Events\DeleteEventOutcome;
use App\Actions\Events\DeleteEventRefused;
use App\Actions\Events\Save\FaqRows;
use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\EventUpdateWrite;
use App\Http\Requests\Api\ExternalIdAnswers;
use App\Http\Requests\Api\NewEventWrite;
use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\ApiEventList;
use App\Services\Events\Api\ExternalIdRefused;
use App\Services\Events\Api\ExternalIds;
use App\Services\Events\Api\FlyerByAddress;
use App\Services\Events\Api\KeptPassEvents;
use App\Services\Events\EventFlyer;
use App\Services\Events\EventLifecycleService;
use App\Services\Schedules\ScheduleCategories;
use App\Utils\UrlUtils;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class ApiEventController extends Controller
{
    protected const MAX_PER_PAGE = 500;

    protected const DEFAULT_PER_PAGE = 100;

    public function __construct(private EventFlyer $flyers, private SaveEvent $saveEvent) {}

    public function index(Request $request)
    {
        try {
            $request->validate([
                'starts_after' => 'nullable|date_format:Y-m-d',
                'starts_before' => 'nullable|date_format:Y-m-d',
                'subdomain' => 'nullable|string',
                'per_page' => 'nullable|integer|min:1|max:500',
                'venue_id' => 'nullable|string',
                'category_id' => 'nullable|integer',
                'name' => 'nullable|string',
                'schedule_type' => 'nullable|string|in:single,recurring',
                'tickets_enabled' => 'nullable|boolean',
                'group_id' => 'nullable|string',
                'external_id' => 'nullable|string|max:255',
                // Not `boolean`: that rule refuses the words "true" and "false", which is what a
                // query string carries.
                'is_cancelled' => 'nullable|in:0,1,true,false',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $perPage = min(
            (int) $request->input('per_page', self::DEFAULT_PER_PAGE),
            self::MAX_PER_PAGE
        );

        $events = ApiEventList::page(auth()->user(), $request->all(), $perPage);

        return response()->json([
            'data' => $events->map(function ($event) {
                return $event->toApiData();
            })->values(),
            'meta' => [
                'current_page' => $events->currentPage(),
                'from' => $events->firstItem(),
                'last_page' => $events->lastPage(),
                'per_page' => $events->perPage(),
                'to' => $events->lastItem(),
                'total' => $events->total(),
                'path' => $request->url(),
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function show(Request $request, $id)
    {
        $event = Event::with(['roles', 'tickets', 'addons', 'parts', 'faqs'])->find(UrlUtils::decodeId($id));

        if (! $event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        // Auth: user must own the event or be owner/admin on one of its roles
        if (! auth()->user()->canEditEvent($event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $event->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        return response()->json([
            'data' => $event->toApiData(),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function store(Request $request, $subdomain)
    {
        $role = Role::with('groups')->subdomain($subdomain)->where('is_deleted', false)->first();

        if (! $role) {
            return response()->json(['error' => 'Schedule not found'], 404);
        }

        // Check for owner/admin level
        $userRole = auth()->user()->roles()
            ->where('subdomain', $subdomain)
            ->wherePivotIn('level', ['owner', 'admin'])
            ->first();

        // On hosted a team belongs to the Enterprise plan, as on the web (User::isEditor()).
        if (! $userRole || ! auth()->user()->planAllowsTeamAccess($role)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $role->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        // The id the caller's own system knows this record by. Read here, after the caller is
        // known to be allowed on this schedule (or the answer below would tell a stranger which
        // ids exist) and before anything is created: an id this schedule already has an event
        // for is a conflict, with the event that holds it.
        $externalId = ExternalIds::externalIdFrom($request->input('external_id'));
        if ($externalId instanceof ExternalIdRefused) {
            return ExternalIdAnswers::refused($externalId);
        }

        // "upsert": true turns that conflict into an update of the event that holds the id. It is
        // decided HERE, before any step below: those steps are a new event's (required fields,
        // the schedule's default visibility, the default payment method, the daily cap), and run
        // on an event that exists they would republish a draft the owner is holding or reset
        // what the request never mentioned. The update runs under the rules of PUT, through the
        // schedule in the address, which owns the event.
        $upsert = ExternalIds::upsertAsked($request->input('upsert'), $externalId);
        if ($upsert instanceof ExternalIdRefused) {
            return ExternalIdAnswers::refused($upsert);
        }
        if ($externalId !== null && ($holder = ExternalIds::eventWithExternalId($role->id, $externalId))) {
            return $upsert ? $this->applyUpdate($request, $holder, $role, false) : ExternalIdAnswers::conflict($holder);
        }

        // What was sent, before the steps below rewrite it for a new event: a request that
        // loses the race for its id further down is answered from this.
        $sent = $request->all();

        $write = new NewEventWrite;

        if ($refusal = $write->read($request, $role)) {
            return $refusal;
        }

        if ($refusal = $this->createEvent($request, $role, $externalId, $write, $event, $holder)) {
            return $refusal;
        }

        // Another request made the event while this one waited. Without upsert that is the
        // conflict; with it, this request is the update it would have been a moment later, from
        // what was sent rather than from what the steps above turned it into.
        if ($holder) {
            if (! $upsert) {
                return ExternalIdAnswers::conflict($holder);
            }

            $request->replace($sent);

            return $this->applyUpdate($request, $holder, $role, false);
        }

        if ($write->flyer) {
            FlyerByAddress::rememberFlyerSource($event, $write->flyerUrl);
        }

        $event->load(['roles', 'tickets', 'addons', 'parts', 'faqs']);

        return response()->json([
            'data' => $event->toApiData(),
            'meta' => ['message' => 'Event created successfully'] + ($upsert ? ['created' => true] : []),
        ], 201, [], JSON_PRETTY_PRINT);
    }

    private function createEvent(Request $request, Role $role, $externalId, NewEventWrite $write, ?Event &$event, ?Event &$holder): ?JsonResponse
    {
        // Two requests carrying the same new id must not both pass the check above and both
        // create: the second waits for the first, then finds its event. The unique index is the
        // backstop, and it reads as the same conflict.
        $save = fn () => $this->saveEvent->handle(SaveEventInput::fromRequest($role, $request, null, true, $write->scheduleTz, externalId: $externalId, flyer: $write->flyer, faqs: FaqRows::fromApi($request->input('faqs'))))->event;

        $holder = null;

        try {
            if ($externalId === null) {
                $event = $save();
            } else {
                $event = Cache::lock(ExternalIds::externalIdLockKey($role->id, $externalId), 30)->block(10, function () use ($role, $externalId, $save) {
                    return ExternalIds::eventWithExternalId($role->id, $externalId) ?: $save();
                });

                if (! $event->wasRecentlyCreated) {
                    $holder = $event;
                }
            }
        } catch (LockTimeoutException $e) {
            return response()->json(['error' => 'Another request is writing an event with this external_id. Try again.'], 409);
        } catch (QueryException $e) {
            if (! ExternalIds::isDuplicateExternalId($e)) {
                throw $e;
            }

            $holder = ExternalIds::eventWithExternalId($role->id, (string) $externalId);

            if (! $holder) {
                return ExternalIdAnswers::conflict(null);
            }
        } catch (ValidationException $e) {
            return response()->json(['error' => 'Validation failed', 'errors' => $e->errors()], 422);
        } finally {
            FlyerByAddress::forgetFlyer($write->flyer);
        }

        return null;
    }

    public function update(Request $request, $id)
    {
        // roles.subscriptions: canEditEvent() asks each schedule's plan (planAllowsTeamAccess()).
        $event = Event::with(['roles.subscriptions', 'tickets', 'addons', 'parts', 'faqs'])->find(UrlUtils::decodeId($id));

        if (! $event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        if (! auth()->user()->canEditEvent($event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return $this->applyUpdate($request, $event);
    }

    /**
     * Everything an update is, once the caller is known to be allowed: PUT /api/events/{id}, and
     * a POST that names an external_id the schedule already has an event for and asks to upsert.
     *
     * $through is the schedule the save runs through when the caller named one (the upsert's
     * address, which is the event's owner). Without it, it is the first of the event's schedules
     * the caller runs, as it has always been for a PUT. It decides the timezone a start is read
     * in, the sub-schedules a `schedule` slug is looked up in, and whether `members` is the
     * caller's list or the schedule's own (a talent schedule is its own performer).
     *
     * $created is what an upsert reports under meta.created; null leaves the key out.
     */
    private function applyUpdate(Request $request, Event $event, ?Role $through = null, ?bool $created = null)
    {
        $event->loadMissing(['roles', 'tickets', 'addons', 'parts', 'faqs']);

        if (! $event->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        $write = new EventUpdateWrite;

        if ($refusal = $write->read($request, $event, $through)) {
            return $refusal;
        }

        try {
            $event = $this->saveEvent->handle(SaveEventInput::fromRequest($write->role, $request, $event, true, $write->scheduleTz, flyer: $write->flyer, keep: $write->keep, faqs: FaqRows::fromApi($request->input('faqs'))), function (Event $event) use ($write) {
                if ($write->removeFlyer) {
                    $this->flyers->remove($event);
                }

                KeptPassEvents::putBack($event, $write->passEventsKept);
            })->event;
        } catch (QueryException $e) {
            if (! ExternalIds::isDuplicateExternalId($e)) {
                throw $e;
            }

            return response()->json([
                'error' => 'Validation failed',
                'errors' => ['external_id' => ['Another event on the same schedule already has this external_id.']],
            ], 422);
        } catch (ValidationException $e) {
            return response()->json(['error' => 'Validation failed', 'errors' => $e->errors()], 422);
        } finally {
            FlyerByAddress::forgetFlyer($write->flyer);
        }

        if ($write->flyer) {
            FlyerByAddress::rememberFlyerSource($event->fresh() ?? $event, $write->flyerUrl);
        }

        $event->load(['roles', 'tickets', 'addons', 'parts', 'faqs']);

        return response()->json([
            'data' => $event->toApiData(),
            'meta' => ['message' => 'Event updated successfully'] + ($created === null ? [] : ['created' => $created]),
        ], 200, [], JSON_PRETTY_PRINT);
    }

    /**
     * Cancel an event: it keeps its row and its sales, stops being sold, leaves connected
     * calendars, and the people registered are told when the caller asks. An appointment booking
     * is cancelled through its sale, which frees the slot. EventLifecycleService::cancel() is the
     * whole of it, shared with the admin portal.
     */
    public function cancel(Request $request, $id)
    {
        [$event, $refusal] = $this->eventToActOn($id);
        if ($refusal) {
            return $refusal;
        }

        try {
            $request->validate([
                'notify_attendees' => 'nullable|boolean',
                'message' => 'nullable|string|max:'.EventLifecycleService::NOTE_LENGTH,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        $outcome = app(EventLifecycleService::class)->cancel(
            $event,
            auth()->id(),
            notifyAttendees: $request->boolean('notify_attendees'),
            note: $request->input('message'),
        );

        return $this->lifecycleReply($event, match ($outcome) {
            EventLifecycleService::ALREADY_CANCELLED => 'Event was already cancelled',
            EventLifecycleService::BOOKING_CANCELLED => 'Appointment cancelled',
            default => 'Event cancelled successfully',
        });
    }

    /**
     * Undo a cancellation. Nobody is emailed, and a boost or an installment plan that the
     * cancellation stopped stays stopped.
     */
    public function restore(Request $request, $id)
    {
        [$event, $refusal] = $this->eventToActOn($id);
        if ($refusal) {
            return $refusal;
        }

        // A cancelled booking has given its slot back, and somebody else may hold it by now.
        if ($event->appointment_type_id) {
            return response()->json([
                'error' => 'An appointment booking cannot be restored. Its slot was freed when it was cancelled.',
            ], 422);
        }

        $outcome = app(EventLifecycleService::class)->restore($event, auth()->id());

        return $this->lifecycleReply(
            $event,
            $outcome === EventLifecycleService::NOT_CANCELLED ? 'Event was not cancelled' : 'Event restored successfully'
        );
    }

    /**
     * The event an action endpoint is about, or the refusal: the same three answers show(),
     * update() and destroy() give.
     *
     * @return array{0: ?Event, 1: ?JsonResponse}
     */
    private function eventToActOn($id): array
    {
        $event = Event::with('roles')->find(UrlUtils::decodeId($id));

        if (! $event) {
            return [null, response()->json(['error' => 'Event not found'], 404)];
        }

        if (! auth()->user()->canEditEvent($event)) {
            return [null, response()->json(['error' => 'Unauthorized'], 403)];
        }

        // Cancelling stops an event's installments, cancels its boosts and can mail every
        // buyer the caller's own words, and restoring undoes somebody's cancellation. Editing
        // rights reach every schedule the event is listed on, and any schedule can list a
        // public event (EventListingController::curate()). So these two are for the event's own
        // people: whoever made it, or an owner or admin of the schedule that owns it.
        if (! $this->runsTheEvent($event)) {
            return [null, response()->json(['error' => 'Only the event\'s own schedule can cancel or restore it. A schedule that lists the event can take it off its own list instead.'], 403)];
        }

        if (! $event->isPro()) {
            return [null, response()->json(['error' => 'API usage is limited to Pro accounts'], 403)];
        }

        return [$event, null];
    }

    /** The caller made the event, or is an owner or admin of the schedule that owns it. */
    private function runsTheEvent(Event $event): bool
    {
        return auth()->user()->runsEvent($event);
    }

    private function lifecycleReply(Event $event, string $message)
    {
        $event = $event->fresh(['roles', 'tickets', 'addons', 'parts', 'faqs']);

        return response()->json([
            'data' => $event->toApiData(),
            'meta' => ['message' => $message],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function destroy(Request $request, $id)
    {
        $event = Event::with('roles')->find(UrlUtils::decodeId($id));

        if (! $event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        if (! auth()->user()->canEditEvent($event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // As cancelling is: for the event's own people.
        if (! auth()->user()->runsEvent($event)) {
            return response()->json(['error' => 'Only the event\'s own schedule can delete it. A schedule that lists the event can take it off its own list instead.'], 403);
        }

        if (! $event->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        // A booking is cancelled rather than deleted, an event with sales is refused, a feed's item
        // is dismissed: DeleteEvent holds the rules, and this door the strings it promises.
        $result = app(DeleteEvent::class)->handle(new DeleteEventInput(
            event: $event,
            actorUserId: auth()->id(),
        ));

        if ($result instanceof DeleteEventOutcome && $result->kind === DeleteEventOutcome::BOOKING_CANCELLED) {
            return response()->json(['message' => 'Appointment cancelled']);
        }

        if ($result instanceof DeleteEventRefused) {
            return response()->json([
                'error' => 'This event has sales and cannot be deleted. Cancel it instead with POST /api/events/{id}/cancel, so buyers keep their records and can be notified.',
            ], 422);
        }

        return response()->json([
            'data' => [
                'message' => 'Event deleted successfully',
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function categories($subdomain = null)
    {
        if ($subdomain) {
            $role = Role::subdomain($subdomain)->where('is_deleted', false)->first();
            if (! $role) {
                return response()->json(['error' => 'Schedule not found'], 404);
            }
            $data = array_map(
                fn ($entry) => ['id' => $entry['id'], 'name' => $entry['name']],
                (new ScheduleCategories($role))->getEventCategories()
            );

            return response()->json(['data' => $data], 200, [], JSON_PRETTY_PRINT);
        }

        $categories = config('app.event_categories', []);
        $data = [];
        foreach ($categories as $id => $name) {
            $data[] = ['id' => $id, 'name' => $name];
        }

        return response()->json([
            'data' => $data,
        ], 200, [], JSON_PRETTY_PRINT);
    }

    public function flyer(Request $request, $event_id)
    {
        $event = Event::with(['roles', 'tickets', 'addons', 'parts', 'faqs'])->find(UrlUtils::decodeId($event_id));

        if (! $event) {
            return response()->json(['error' => 'Event not found'], 404);
        }

        if (! auth()->user()->canEditEvent($event)) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        if (! $event->isPro()) {
            return response()->json(['error' => 'API usage is limited to Pro accounts'], 403);
        }

        try {
            $request->validate([
                'flyer_image' => 'required|file|mimes:jpg,jpeg,png,gif,webp|max:10240',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        // The same code the event form and a flyer given by address go through: the new file is
        // checked before the old one is deleted, and a poster larger than 2000px is resized.
        try {
            $this->flyers->store($event, $request->file('flyer_image'));
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'data' => $event->toApiData(),
            'meta' => [
                'message' => 'Flyer uploaded successfully',
            ],
        ], 200, [], JSON_PRETTY_PRINT);
    }
}
