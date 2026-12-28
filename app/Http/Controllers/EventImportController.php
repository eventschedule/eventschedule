<?php

namespace App\Http\Controllers;

use App\Actions\Events\DeleteEvent;
use App\Actions\Events\DeleteEventInput;
use App\Actions\Events\DeleteEventOutcome;
use App\Actions\Events\DeleteEventRefused;
use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Actions\Schedules\AutoCurateEvent;
use App\Exceptions\LinkImportException;
use App\Http\Requests\Concerns\ValidatesCouponDiscount;
use App\Http\Requests\EventParseRequest;
use App\Http\Requests\EventPartsSaveRequest;
use App\Http\Sessions\ImportRunSession;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\Role;
use App\Queries\Schedules\ScheduleConnections;
use App\Services\Ai\AiImageIssuance;
use App\Services\Ai\EventParser;
use App\Services\Events\EventUrls;
use App\Services\Events\PerformerAdding;
use App\Services\Imports\LinkImportService;
use App\Services\Media\ImageUtils;
use App\Services\Schedules\ScheduleAccess;
use App\Services\Schedules\ScheduleLimits;
use App\Services\Storage\StoredFiles;
use App\Services\Ticketing\ElsewherePrice;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The import pages of a schedule (the hub, the AI import and its parse, Done and Undo) and the
 * agenda scan.
 *
 * Moved verbatim out of EventController (docs/REFACTOR_PLAN.md, S2.8).
 */
class EventImportController extends Controller
{
    use ValidatesCouponDiscount;

    public function showImportHub(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            abort(403, __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // This was a page listing the ways to import, one click away from the import page
        // behind "More Options". They are on the import page itself now; the address stays so
        // old links and bookmarks land somewhere.
        return redirect()->route('event.show_import_ai', ['subdomain' => $role->subdomain]);
    }

    public function showImport(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            abort(403, __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $venues = [];

        if ($user = $request->user()) {
            $roles = $user->roles()->get();
            $venueRoles = $roles->filter(function ($item) {
                if ($item->pivot->level == 'follower' && ! (new ScheduleAccess($item))->acceptEventRequests()) {
                    return false;
                }

                return $item->isVenue();
            });

            // Venues connected to this schedule through past events (e.g. created by a
            // previous AI import, by another admin of the schedule, or via calendar sync
            // under another user) have no role_user pivot for this user but are still
            // "existing" venues to the curator. Skipped for venue schedules: the AI
            // parser pins events to the venue itself there. Claimed venues that do not
            // accept requests are excluded, mirroring the pivot-list rule above.
            $connectedVenues = collect();
            if (! $role->isVenue()) {
                $connectedIds = (new ScheduleConnections($role))->connectedRoleIds('venue')->diff($venueRoles->pluck('id'));
                if ($connectedIds->isNotEmpty()) {
                    $connectedVenues = Role::whereIn('id', $connectedIds)
                        ->get()
                        ->filter(fn ($item) => (new ScheduleAccess($item))->acceptEventRequests())
                        ->values();
                }
            }

            // Sort venues by most-recently-used in this curator's events first,
            // then alphabetically. The recently-picked venue is far more likely
            // to be the right choice than the alphabetical first.
            $venueIds = $venueRoles->pluck('id')->merge($connectedVenues->pluck('id'));
            $latestEventByVenue = [];
            if ($venueIds->isNotEmpty()) {
                $latestEventByVenue = \DB::table('event_role')
                    ->join('events', 'events.id', '=', 'event_role.event_id')
                    ->whereIn('event_role.role_id', $venueIds)
                    ->groupBy('event_role.role_id')
                    ->selectRaw('event_role.role_id as id, MAX(events.starts_at) as latest_at')
                    ->pluck('latest_at', 'id')
                    ->all();
            }

            $allVenueRoles = $venueRoles->concat($connectedVenues)->sortBy([
                fn ($a, $b) => strcmp($latestEventByVenue[$b->id] ?? '', $latestEventByVenue[$a->id] ?? ''), // @phpstan-ignore property.nonObject (sortBy() with a list of comparisons passes two rows)
                fn ($a, $b) => strcasecmp($a->name ?? '', $b->name ?? ''), // @phpstan-ignore property.nonObject (sortBy() with a list of comparisons passes two rows)
            ]);

            // Only the fields the venue dropdown consumes. Never the full toData(): connected
            // venues have no relationship to this user, so their contact email, phone, and
            // billing columns must not be serialized into the page.
            $venues = array_values($allVenueRoles->map(function ($item) {
                return [
                    'id' => UrlUtils::encodeId($item->id),
                    'name' => $item->name,
                    'address1' => $item->address1,
                    'city' => $item->city,
                    'is_member' => $item->pivot && in_array($item->pivot->level, ['owner', 'admin', 'viewer'], true),
                    'is_connected' => $item->pivot === null,
                    // Whether the page may offer "I manage this venue, make me the owner".
                    // user_id, not isClaimed(), so it matches ResolveVenue::claimVenueOwnership()'s
                    // guard exactly - anything laxer offers a checkbox the server would refuse.
                    'is_claimable' => $item->user_id === null,
                ];
            })->toArray());
        }

        $currencies = json_decode(file_get_contents(base_path('storage/currencies.json')));

        // A run left with events in it (the page was left without going through "done") is
        // closed here, so it can be undone, and this visit starts a batch of its own.
        $open = ImportRunSession::batch($role);
        if ($open && $this->importedEvents($role, $request->user(), $open)->exists()) {
            ImportRunSession::finish($role);
        }
        $last = ImportRunSession::last($role);

        // The events saved from this visit share a batch (events.import_batch).
        ImportRunSession::begin($role);

        return view('event.admin-import', [
            'lastImportCount' => $last ? $this->importedEvents($role, $request->user(), $last)->count() : 0,
            'role' => $role,
            'venues' => $venues,
            'currencies' => $currencies,
            'defaultCurrency' => MoneyUtils::getCurrencyForCountry($role->country_code),
        ]);
    }

    /** The events one person added to one schedule in one sitting on an import page. */
    private function importedEvents(Role $role, $user, string $batch)
    {
        return Event::where('import_batch', $batch)
            ->where('creator_role_id', $role->id)
            ->where('user_id', $user->id);
    }

    /**
     * Where an import ends: the schedule, with a panel saying what was added. The count comes from
     * the database, by the batch in the session. Nothing the browser says is taken for it.
     */
    public function importDone(Request $request, $subdomain)
    {
        if (! $request->user()->isEditor($subdomain)) {
            abort(403, __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $redirect = redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']));

        // Only a sitting that added something is an import to announce. With nothing added the
        // one before it stays exactly as it was, its Undo included: this used to fall back to
        // that earlier import and show its count again as though it had just happened.
        $open = ImportRunSession::batch($role);
        if ($open === null || ! $this->importedEvents($role, $request->user(), $open)->exists()) {
            ImportRunSession::abandon($role);

            return $redirect;
        }

        $batch = ImportRunSession::finish($role);
        $events = $this->importedEvents($role, $request->user(), $batch);
        $count = $events->count();

        return $redirect->with('events_imported', [
            'count' => $count,
            'names' => (clone $events)->orderBy('starts_at')->limit(3)->pluck('name')->all(),
        ]);
    }

    /**
     * Take back the last import: every event it added that nobody holds a ticket or a booking
     * for. Which events is decided by the batch in the session, never by the request.
     */
    public function importUndo(Request $request, $subdomain)
    {
        if (! $request->user()->isEditor($subdomain)) {
            abort(403, __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();
        $redirect = redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']));

        $batch = ImportRunSession::last($role);
        if ($batch === null) {
            return $redirect;
        }

        $removed = 0;
        $kept = 0;
        $deleteEvent = app(DeleteEvent::class);
        // Deleting one reads its schedules, its parts and its owner for the webhook and the calendars.
        foreach ($this->importedEvents($role, $request->user(), $batch)->with(['roles', 'parts', 'faqs', 'creatorRole'])->get() as $event) {
            if ($request->user()->cannot('delete', $event)) {
                $kept++;

                continue;
            }

            // The same rules as deleting one by hand. A booking is cancelled, not deleted, and so is
            // kept: "someone has a booking for it".
            $result = $deleteEvent->handle(new DeleteEventInput(
                event: $event,
                actorUserId: $request->user()->id,
            ));

            if ($result instanceof DeleteEventRefused || $result->kind === DeleteEventOutcome::BOOKING_CANCELLED) {
                $kept++;

                continue;
            }

            $removed++;
        }

        ImportRunSession::forgetLast($role);

        return $redirect->with('import_undone', ['removed' => $removed, 'kept' => $kept]);
    }

    public function parse(EventParseRequest $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $details = request()->input('event_details');
        $file = null;

        // Handle image data if provided
        if ($request->hasFile('details_image')) {
            $file = $request->file('details_image');
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // A link instead of text or a flyer. Before the AI allowance check: a calendar feed or a
        // page's own event data costs no AI request, and works with the allowance used up.
        if ($request->filled('source_url')) {
            return $this->parseLink($request, $role);
        }

        if (! (new ScheduleLimits($role))->canMakeAiParseRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => (new ScheduleLimits($role))->aiParseDailyLimit()])], 422);
        }

        try {
            $parsed = EventParser::parseEvent($role, $details, $file);

            // A schedule with adding performers off is shown none to link (PerformerAdding).
            return response()->json(PerformerAdding::isOffFor($role) ? PerformerAdding::withoutPerformers($parsed) : $parsed);
        } catch (\Exception $e) {
            // Log the full error server-side but return generic message to user
            \Log::error('Event parsing failed: '.$e->getMessage(), [
                'role_id' => $role->id,
            ]);

            return response()->json(['error' => __('messages.event_parsing_failed')], 500);
        }
    }

    /**
     * The link half of parse(): fetch what an editor pasted and answer with a preview of the
     * events behind it. See LinkImportService for what is read and in what order.
     */
    private function parseLink(EventParseRequest $request, Role $role)
    {
        // The demo signs every visitor into an editor account, which would make this a way for
        // anyone at all to have the server fetch an address of their choosing.
        if (is_demo_mode()) {
            return response()->json(['error' => __('messages.demo_mode_restriction'), 'reason' => 'demo'], 422);
        }

        // A feed read costs no AI request, so the AI allowance does not slow these down. This does.
        $limiter = 'link-import:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($limiter, 10)) {
            return response()->json(['error' => __('messages.link_import_too_many'), 'reason' => 'too_many'], 429);
        }
        RateLimiter::hit($limiter, 60);

        try {
            $preview = app(LinkImportService::class)->preview(
                $role,
                (string) $request->input('source_url'),
                $request->input('source_mode') === 'page'
            );

            return response()->json(PerformerAdding::isOffFor($role) ? PerformerAdding::withoutPerformers($preview) : $preview);
        } catch (LinkImportException $e) {
            // Written for the person, already translated, and says nothing of what the server saw.
            return response()->json(['error' => $e->getMessage(), 'reason' => $e->reason()], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => __('messages.link_import_failed'), 'reason' => 'failed'], 422);
        }
    }

    public function parseEventParts(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        if (! (new ScheduleLimits($role))->canMakeAiAgendaRequest()) {
            return response()->json(['error' => __('messages.ai_text_daily_limit_reached', ['limit' => (new ScheduleLimits($role))->aiAgendaDailyLimit()])], 422);
        }

        $request->validate([
            'ai_prompt' => 'nullable|string|max:500',
        ]);

        $imageData = null;
        $textDescription = $request->input('parts_text');
        $aiPrompt = $request->input('ai_prompt');

        if ($request->hasFile('parts_image')) {
            $file = $request->file('parts_image');
            ImageUtils::validateUploadedFile($file);
            $imageData = file_get_contents($file->getRealPath());
        }

        if (! $imageData && ! $textDescription) {
            return response()->json(['error' => __('messages.provide_image_or_text')], 422);
        }

        try {

            if ($request->input('save_ai_prompt_default')) {
                $role->agenda_ai_prompt = $aiPrompt;
                $role->agenda_save_image = $request->boolean('save_agenda_image');
                $role->save();
            }

            if ($request->input('event_id')) {
                $event = Event::findOrFail(UrlUtils::decodeId($request->input('event_id')));

                if ($request->user()->cannot('update', $event)) {
                    return response()->json(['error' => __('messages.not_authorized')], 403);
                }

                $event->agenda_ai_prompt = $aiPrompt;
                $event->save();
            }

            $parts = EventParser::parseEventParts($imageData, $textDescription, $aiPrompt, $role->id);

            $agendaImageUrl = null;
            $agendaImageFullUrl = null;

            if ($request->input('save_agenda_image') && $imageData && $request->hasFile('parts_image')) {
                $file = $request->file('parts_image');
                $extension = strtolower($file->getClientOriginalExtension());
                $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                if (! in_array($extension, $allowedExtensions)) {
                    return response()->json(['error' => __('messages.invalid_image')], 422);
                }
                $filename = strtolower('agenda_'.Str::random(32).'.'.$extension);

                if (isset($event)) {
                    // Delete old agenda image
                    StoredFiles::delete($event->getAttributes()['agenda_image_url']);
                }

                StoredFiles::store($file, $filename);
                $agendaImageUrl = $filename;

                $agendaImageFullUrl = StoredFiles::url($filename);

                if (isset($event)) {
                    $event->agenda_image_url = $filename;
                    $event->save();
                } else {
                    // The create form keeps the name and posts it with the new event, so store()
                    // takes it only for this schedule. An existing event was given it just above,
                    // and a record for it would let a second event claim the same file.
                    AiImageIssuance::record($filename, $role->id, auth()->id());
                }
            }

            return response()->json([
                'parts' => $parts,
                'agenda_image_url' => $agendaImageUrl,
                'agenda_image_full_url' => $agendaImageFullUrl,
            ]);
        } catch (\Exception $e) {
            \Log::error('Event parts parsing failed: '.$e->getMessage());

            return response()->json(['error' => __('messages.event_parsing_failed')], 500);
        }
    }

    public function import(Request $request, SaveEvent $saveEvent, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        // An event needs a name; reject empty/null before it reaches the typed
        // SlugPatternUtils::generateSlug(string $eventName) inside saveEvent() (TypeError otherwise).
        $request->validate(array_merge(
            ['name' => ['required', 'string', 'max:255']],
            $this->couponDiscountRules($request->input('coupon_discount_type'))
        ));
        // The top of a price range ("60 - 80"): a number, beside a price, and not below it.
        ElsewherePrice::validate($request->all());

        // Attach newly created / safety-net-matched venues to the importing user as
        // follower so they appear in the venue dropdowns on future visits, matching
        // manual create, calendar sync, and the automated curator import.
        //
        // This is the only endpoint whose UI offers "I manage this venue" for a venue that
        // already exists, and the isEditor() check above is what earns it that capability.
        $event = $saveEvent->handle(SaveEventInput::fromRequest(
            $role, $request, null, true, $role->captureTimezone(),
            allowExistingVenueClaim: true,
            // Which import the row came from: the token a link preview handed the page, and
            // "ai" (text or a flyer) for anything without a valid one.
            importSource: LinkImportService::sourceFromToken($request->input('import_token'), $role, (int) $request->user()->id),
            // A page can outlive its run: a second tab, or one the browser restored after the
            // run was closed. What it saves then starts a run of its own instead of belonging
            // to none, which left it uncounted and beyond Undo.
            importBatch: ImportRunSession::batch($role) ?? ImportRunSession::begin($role),
        ))->event;

        if ($request->social_image) {
            $tempDir = storage_path('app/temp');
            $imagePath = $tempDir.'/'.basename($request->social_image);
            $realPath = realpath($imagePath);
            if ($realPath && str_starts_with($realPath, $tempDir.DIRECTORY_SEPARATOR) && file_exists($realPath)) {
                $file = new UploadedFile($realPath, basename($realPath));
                $filename = strtolower('flyer_'.Str::random(32).'.'.$file->getClientOriginalExtension());
                StoredFiles::store($file, $filename);

                $event->flyer_image_url = $filename;
                $event->save();
            }
        }

        app(AutoCurateEvent::class)->handle($role, $event, $request->user());

        // Get venue data to return to client for future imports
        $venueData = null;
        $venue = $event->venue;
        if ($venue) {
            $isMember = false;
            $hasPivot = false;
            if ($user = $request->user()) {
                $isMember = $user->member()->where('roles.id', $venue->id)->exists();
                $hasPivot = $isMember || $user->roles()->where('roles.id', $venue->id)->exists();
            }
            // Only the fields the venue dropdown consumes (the client pushes this into the
            // same venues list). Never the full toData(): a connection-only matched venue has
            // no relationship to this user, so its email, phone, and billing columns must not
            // be serialized into the response. Matches the projection in showImport().
            $venueData = [
                'id' => UrlUtils::encodeId($venue->id),
                'name' => $venue->name,
                'address1' => $venue->address1,
                'city' => $venue->city,
                'is_member' => $isMember,
                'is_connected' => ! $hasPivot,
                // Read back from the DB rather than the in-memory instance: a venue this very
                // request just claimed must come back non-claimable so the next event in the
                // session does not re-offer the checkbox.
                'is_claimable' => Role::whereKey($venue->id)->whereNull('user_id')->exists(),
            ];
        }

        return response()->json([
            'success' => true,
            'event' => [
                'view_url' => $event->getGuestUrl($subdomain),
                'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
            ],
            'venue' => $venueData,
        ]);
    }

    public function scanAgenda(Request $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Auto-select event: most recent event in past month with no parts
        $selectedEvent = Event::whereHas('roles', function ($query) use ($role) {
            $query->where('role_id', $role->id);
        })
            ->where('starts_at', '>=', now()->subMonth())
            ->where('starts_at', '<=', now())
            ->whereDoesntHave('parts')
            ->orderBy('starts_at', 'desc')
            ->first();

        // Fallback: next upcoming event with no parts
        if (! $selectedEvent) {
            $selectedEvent = Event::whereHas('roles', function ($query) use ($role) {
                $query->where('role_id', $role->id);
            })
                ->where('starts_at', '>', now())
                ->whereDoesntHave('parts')
                ->orderBy('starts_at', 'asc')
                ->first();
        }

        // Load all recent events for manual selection
        $events = Event::with(['creatorRole', 'roles'])->whereHas('roles', function ($query) use ($role) {
            $query->where('role_id', $role->id);
        })
            ->whereDoesntHave('parts')
            ->orderBy('starts_at', 'desc')
            ->limit(50)
            ->get();

        $eventsData = $events->map(function ($e) use ($subdomain) {
            return [
                'id' => UrlUtils::encodeId($e->id),
                'name' => $e->name,
                'starts_at' => $e->starts_at ? $e->getShortDateRangeDisplay('D, M j, Y') : null,
                'image_url' => $e->getImageUrl(),
                'view_url' => route('event.view_guest_with_id', ['subdomain' => $subdomain, 'slug' => EventUrls::guestUrlSlug($e->slug), 'id' => UrlUtils::encodeId($e->id)]),
            ];
        });

        return view('event.scan-agenda', [
            'role' => $role,
            'subdomain' => $subdomain,
            'selectedEventId' => $selectedEvent ? UrlUtils::encodeId($selectedEvent->id) : null,
            'eventsData' => $eventsData,
            'aiPrompt' => $selectedEvent->agenda_ai_prompt ?? $role->agenda_ai_prompt ?? '',
        ]);
    }

    public function saveEventParts(EventPartsSaveRequest $request, $subdomain)
    {
        if (! auth()->user()->isEditor($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $role = Role::subdomain($subdomain)->firstOrFail();

        if (! $role->isEnterprise()) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $eventId = UrlUtils::decodeId($request->input('event_id'));
        $event = Event::findOrFail($eventId);

        if ($request->user()->cannot('update', $event)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        // Delete existing parts
        $event->parts()->delete();

        // Create new parts
        foreach ($request->input('parts') as $index => $partData) {
            EventPart::create([
                'event_id' => $event->id,
                'name' => $partData['name'],
                'description' => $partData['description'] ?? null,
                'start_time' => $partData['start_time'] ?? null,
                'end_time' => $partData['end_time'] ?? null,
                'sort_order' => $index,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => __('messages.agenda_saved'),
            'edit_url' => route('event.edit', ['subdomain' => $subdomain, 'hash' => UrlUtils::encodeId($event->id)]),
            'view_url' => route('event.view_guest_with_id', ['subdomain' => $subdomain, 'slug' => EventUrls::guestUrlSlug($event->slug), 'id' => UrlUtils::encodeId($event->id)]),
        ]);
    }
}
