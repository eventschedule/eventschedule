<?php

namespace App\Http\Controllers;

use App\Actions\Calendars\CopyEventToGoogle;
use App\Actions\Calendars\RemoveEventFromGoogle;
use App\Actions\Calendars\SetGoogleSyncDirection;
use App\Actions\Calendars\StopMemberSync;
use App\Actions\Calendars\SyncScheduleWithGoogle;
use App\Exceptions\LinkImportException;
use App\Http\Sessions\CalendarOAuthState;
use App\Jobs\ForceResyncGoogleCalendar;
use App\Models\Event;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\GoogleGrant;
use App\Services\Events\EventCalendarSync;
use App\Services\Imports\GoogleImportUtils;
use App\Services\Imports\IcsImportUtils;
use App\Services\Imports\LinkImportService;
use App\Services\Schedules\ScheduleCalendars;
use App\Utils\UrlUtils;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class GoogleCalendarController extends Controller
{
    protected $googleCalendarService;

    public function __construct(GoogleCalendarService $googleCalendarService)
    {
        $this->googleCalendarService = $googleCalendarService;
    }

    /** Where a connection may be started from, other than account settings. */
    private const RETURN_TARGETS = ['import', 'settings'];

    /**
     * Redirect to Google OAuth.
     *
     * From the import page (?from=import&subdomain=...) the request is for read access only, and
     * the person comes back to that page. From a schedule's settings (?from=settings) it is the
     * full request, which is how a read-only connection gains the right to send events to
     * Google. What is remembered for the way back is the schedule's id and one of two words,
     * never an address: callback() builds the address itself.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $user = Auth::user();

        session()->forget('google_oauth_return');
        $from = null;
        if (in_array($request->query('from'), self::RETURN_TARGETS, true)) {
            $role = Role::subdomain((string) $request->query('subdomain'))->first();
            // The owner's alone: a schedule's Google connection is its owner's.
            if ($role && (int) $role->user_id === (int) $user->id) {
                $from = $request->query('from');
                session(['google_oauth_return' => ['role_id' => $role->id, 'from' => $from, 'at' => now()->getTimestamp()]]);
            }
        }

        // The Google account already connected, if there is one. Google is told which it is, so
        // that with several accounts signed in it does not offer another by default.
        $account = $user->google_token && $user->google_id ? (string) $user->google_id : null;

        $state = CalendarOAuthState::issue($request, CalendarOAuthState::GOOGLE);

        if ($from === 'import') {
            // Another account would take over the token every synced schedule of this person
            // runs on, so the choice is only offered while nothing is synced.
            $chooseAccount = $request->boolean('choose') && ! $this->hasSyncedSchedule($user);

            return redirect($this->googleCalendarService->getAuthUrl($state, true, $chooseAccount, $account));
        }

        // If user has tokens but no refresh token, force re-authorization
        if ($user->google_token && ! $user->google_refresh_token) {
            $authUrl = $this->googleCalendarService->getAuthUrlWithForce($state);
        } else {
            $authUrl = $this->googleCalendarService->getAuthUrl($state, false, false, $account);
        }

        return redirect($authUrl);
    }

    private function hasSyncedSchedule($user): bool
    {
        return Role::where('user_id', $user->id)->whereNotNull('sync_direction')->exists();
    }

    /**
     * Where the person started, as [address, target]. Read once: the session entry is single use.
     * Anything stale, unknown or about a schedule that is not theirs lands in account settings,
     * where a connection has always landed.
     *
     * @return array{0: string, 1: ?string}
     */
    private function returnTarget(): array
    {
        $return = session()->pull('google_oauth_return');
        $settings = [route('profile.edit').'#section-google-calendar', null];

        if (! is_array($return) || ($return['at'] ?? 0) < now()->subMinutes(30)->getTimestamp()) {
            return $settings;
        }

        $role = Role::find($return['role_id'] ?? 0);
        if (! $role || (int) $role->user_id !== (int) Auth::id()) {
            return $settings;
        }

        return match ($return['from'] ?? null) {
            'import' => [route('event.show_import_ai', ['subdomain' => $role->subdomain, 'source' => 'google']), 'import'],
            'settings' => [route('role.edit', ['subdomain' => $role->subdomain]).'#integration-tab-google', 'settings'],
            default => $settings,
        };
    }

    /**
     * Back to where the connection was started, with what happened. The import page shows a
     * failure in place, beside the button that failed, so it gets its own flash key and no toast.
     */
    private function backWith(array $target, string $key, string $message): RedirectResponse
    {
        [$url, $from] = $target;

        if ($from === 'import') {
            return $key === 'error'
                ? redirect()->to($url)->with('google_import_error', $message)
                : redirect()->to($url);
        }

        return redirect()->to($url)->with($key, $message);
    }

    /**
     * Handle Google OAuth callback
     */
    public function callback(Request $request): RedirectResponse
    {
        $target = $this->returnTarget();

        try {
            $code = $request->get('code');

            if (! $code) {
                // No code is the person pressing Cancel on Google's screen, or Google refusing.
                return $this->backWith($target, 'error', __('messages.google_connect_cancelled'));
            }

            if (! CalendarOAuthState::matches($request, CalendarOAuthState::GOOGLE)) {
                Log::warning('Google OAuth state mismatch', ['user_id' => Auth::id()]);

                return $this->backWith($target, 'error', __('messages.google_connect_failed'));
            }

            $token = $this->googleCalendarService->getAccessToken($code);

            if (isset($token['error'])) {
                // Google's own description stays in the log: it is written for a developer.
                Log::error('Google OAuth error', ['error' => $token['error'], 'description' => $token['error_description'] ?? null]);

                return $this->backWith($target, 'error', __('messages.google_connect_failed'));
            }

            // Google lets a person untick a permission on its screen. Without the one this
            // connection was started for there is nothing it can do, and nothing to replace a
            // working one with.
            $granted = isset($token['scope']) ? (string) $token['scope'] : null;
            if ($granted !== null && ! GoogleGrant::covers($granted, $target[1])) {
                return $this->backWith($target, 'error', __('messages.google_connect_no_calendar_access'));
            }

            // Store tokens in user record
            $user = Auth::user();
            $user->update([
                'google_id' => ! empty($token['id_token']) ? GoogleGrant::accountId($token['id_token']) : null,
                'google_token' => $token['access_token'],
                'google_refresh_token' => $token['refresh_token'] ?? null,
                'google_token_expires_at' => now()->addSeconds($token['expires_in']),
            ]);
            // What was granted, so the app knows whether it may write to the calendar
            // (User::googleCanWrite()). Not mass-assignable. Skipped for the moment of a deploy
            // in which the column is not there yet: the connection then reads as one made
            // before grants were recorded, which is how every existing one reads.
            if (User::googleScopesColumnReady()) {
                $user->forceFill(['google_token_scopes' => $granted])->save();
            }

            AuditService::log(AuditService::GOOGLE_CALENDAR_CONNECT, $user->id, 'User', $user->id);

            return $this->backWith($target, 'message', __('messages.google_connect_done'));

        } catch (\Exception $e) {
            Log::error('Google Calendar OAuth callback error', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return $this->backWith($target, 'error', __('messages.google_connect_failed'));
        }
    }

    /**
     * Re-authorize Google Calendar (for users missing refresh token)
     */
    public function reauthorize(): RedirectResponse
    {
        $user = Auth::user();

        if (! $user->google_token) {
            return redirect()->to(route('profile.edit').'#section-google-calendar')
                ->with('error', 'Google Calendar not connected. Please connect first.');
        }

        // Force re-authorization to get refresh token
        $authUrl = $this->googleCalendarService->getAuthUrlWithForce(CalendarOAuthState::issue(request(), CalendarOAuthState::GOOGLE));

        return redirect($authUrl);
    }

    /**
     * Disconnect Google Calendar
     */
    public function disconnect(): RedirectResponse
    {
        $user = Auth::user();

        // Stops the webhooks, revokes the grant at Google and forgets every token, cursor and sync
        // record (GoogleCalendarService::forgetAuthorization).
        try {
            $this->googleCalendarService->forgetAuthorization($user, true);
        } catch (\Exception $e) {
            Log::warning('Failed to clean up during Google Calendar disconnect', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        $user->update([
            'google_id' => null,
            'google_token' => null,
            'google_refresh_token' => null,
            'google_token_expires_at' => null,
        ]);

        AuditService::log(AuditService::GOOGLE_CALENDAR_DISCONNECT, $user->id, 'User', $user->id);

        return redirect()->to(route('profile.edit').'#section-google-calendar')
            ->with('message', 'Google Calendar disconnected successfully.');
    }

    /**
     * What a refusal from Google's API means to the person, as [reason, message]. Three of them
     * are not "try again in a moment": a grant that was withdrawn (401), one that does not
     * cover what was asked (403, insufficientPermissions), and a calendar that is gone or no
     * longer shared with this account (404, 410, or 403 for the calendar itself).
     *
     * @return array{0: string, 1: string}
     */
    private function googleRefusal(GoogleServiceException $e): array
    {
        $reasons = array_column($e->getErrors() ?: [], 'reason');

        if ($e->getCode() === 401) {
            return ['reconnect', __('messages.google_import_reconnect')];
        }
        if ($e->getCode() === 403 && in_array('insufficientPermissions', $reasons, true)) {
            return ['reconnect', __('messages.google_connect_no_calendar_access')];
        }
        if (in_array($e->getCode(), [404, 410], true) || ($e->getCode() === 403 && in_array('forbidden', $reasons, true))) {
            return ['calendar_gone', __('messages.google_import_calendar_gone')];
        }

        return ['failed', __('messages.google_import_load_failed')];
    }

    /**
     * The schedule an import is for, when the person asking owns it. A schedule's Google
     * connection is its owner's, and the demo's shared account must not connect anything.
     */
    private function importSchedule(string $subdomain): ?Role
    {
        $role = Role::subdomain($subdomain)->first();

        if (! $role || (int) $role->user_id !== (int) Auth::id() || is_demo_mode()) {
            return null;
        }

        return $role;
    }

    /**
     * The calendars to choose from on the import page, and whose they are. A connection that is
     * missing or no longer works answers "not connected" so the page offers the button; Google
     * failing answers with an error, so it is never mistaken for "you have no calendars".
     */
    public function importCalendars(Request $request, string $subdomain)
    {
        if (! $this->importSchedule($subdomain)) {
            return response()->json(['error' => __('messages.not_authorized')], 403);
        }

        $user = Auth::user();

        if (! $user->google_token) {
            return response()->json(['connected' => false]);
        }

        try {
            if (! $this->googleCalendarService->ensureValidToken($user)) {
                return response()->json(['connected' => false, 'error' => __('messages.google_import_reconnect')]);
            }

            $calendars = $this->googleCalendarService->listImportCalendars();

            return response()->json([
                'connected' => true,
                'account' => GoogleImportUtils::accountOf($calendars),
                'calendars' => GoogleImportUtils::calendarChoices($calendars),
                'can_switch_account' => ! $this->hasSyncedSchedule($user),
            ]);
        } catch (GoogleServiceException $e) {
            [$reason, $message] = $this->googleRefusal($e);
            // A grant that is gone, or never covered the calendars, gets the button back.
            if ($reason === 'reconnect') {
                return response()->json(['connected' => false, 'error' => $message]);
            }
            report($e);

            return response()->json(['connected' => true, 'error' => __('messages.google_import_load_failed')], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['connected' => true, 'error' => __('messages.google_import_load_failed')], 422);
        }
    }

    /**
     * One calendar's upcoming events, as the same preview a pasted calendar link gives. Read
     * with the owner's own token, so the calendar is one Google lets them see; nothing is
     * changed there, and nothing is added here until they choose.
     */
    public function importEvents(Request $request, string $subdomain)
    {
        $role = $this->importSchedule($subdomain);
        if (! $role) {
            return response()->json(['error' => __('messages.not_authorized'), 'reason' => 'forbidden'], 403);
        }

        $request->validate(['calendar_id' => ['required', 'string', 'max:255']]);
        $user = Auth::user();

        // The same allowance as reading a link: both are a preview that costs a round trip.
        $limiter = 'link-import:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiter, 10)) {
            return response()->json(['error' => __('messages.link_import_too_many'), 'reason' => 'too_many'], 429);
        }
        RateLimiter::hit($limiter, 60);

        if (! $user->google_token || ! $this->googleCalendarService->ensureValidToken($user)) {
            return response()->json(['error' => __('messages.google_import_reconnect'), 'reason' => 'reconnect'], 422);
        }

        $listed = [];

        try {
            $from = now($role->captureTimezone())->startOfDay();
            $listed = $this->googleCalendarService->listUpcomingEvents(
                (string) $request->input('calendar_id'),
                $from,
                $from->copy()->addDays(IcsImportUtils::WINDOW_DAYS)
            );

            $preview = app(LinkImportService::class)->previewCalendar(
                $role,
                GoogleImportUtils::toCalendarText($listed['events'], $listed['timezone']),
                Event::IMPORT_GOOGLE,
                (string) ($listed['name'] ?? ''),
                ! empty($listed['truncated'])
            );

            return response()->json($preview);
        } catch (LinkImportException $e) {
            // A read that was cut short and has no events in it (none at all, or none but
            // declined invitations and the like) is not "no upcoming events": it is not known.
            if ($e->reason() === 'calendar_empty' && ! empty($listed['truncated'])) { // @phpstan-ignore empty.offset, booleanAnd.alwaysFalse ($listed is read when previewCalendar() throws, after it was filled)
                return response()->json(['error' => __('messages.google_import_load_failed'), 'reason' => 'failed'], 422);
            }

            return response()->json(['error' => $e->getMessage(), 'reason' => $e->reason()], 422);
        } catch (GoogleServiceException $e) {
            [$reason, $message] = $this->googleRefusal($e);
            if ($reason === 'failed') {
                report($e);
            }

            return response()->json(['error' => $message, 'reason' => $reason], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => __('messages.google_import_load_failed'), 'reason' => 'failed'], 422);
        }
    }

    /**
     * Get user's Google Calendars
     */
    public function getCalendars(Request $request)
    {
        $user = Auth::user();

        if (! $user->google_token) {
            return response()->json(['error' => 'Google Calendar not connected'], 400);
        }

        try {
            // Ensure user has valid token before getting calendars
            if (! $this->googleCalendarService->ensureValidToken($user)) {
                return response()->json(['error' => 'Google Calendar token invalid and refresh failed'], 401);
            }

            $calendars = $this->googleCalendarService->getCalendars();

            return response()->json(['calendars' => $calendars]);

        } catch (\Exception $e) {
            Log::error('Failed to get Google Calendars', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Failed to fetch calendars'], 500);
        }
    }

    /**
     * Sync a specific event to Google Calendar
     */
    public function syncEvent(Request $request, $subdomain, $eventId)
    {
        $user = Auth::user();

        if (! $user->google_token) {
            return response()->json(['error' => 'Google Calendar not connected'], 400);
        }

        // A read-only connection cannot add anything to a Google calendar: say so rather than
        // answer "synced" for an event the job behind this will not send.
        if (! $user->googleCanWrite()) {
            return response()->json(['error' => __('messages.google_needs_edit_access')], 422);
        }

        try {
            $event = Event::findOrFail(UrlUtils::decodeId($eventId));

            // Check if user has permission to sync this event
            // The schedule's own people, never a follower: Role::users() counts followers, so
            // anybody following a schedule could copy its drafts, unlisted events and bookings
            // into their own calendar.
            if (! $event->roles->contains(function ($role) use ($user) {
                return $user->isMember($role->subdomain);
            })) {
                return response()->json(['error' => 'Unauthorized'], 403);
            }

            // Only what guests can see goes to a calendar, as on save (SaveEvent):
            // a draft or internal event stays off it, and a cancelled one was taken off it.
            if ($notSynced = (new EventCalendarSync($event))->calendarSyncRefusal()) {
                return response()->json(['error' => $notSynced], 422);
            }

            // Ensure user has valid token before syncing
            if (! $this->googleCalendarService->ensureValidToken($user)) {
                return response()->json(['error' => 'Google Calendar token invalid and refresh failed'], 401);
            }

            // Get the role from the subdomain in the request
            $subdomain = request()->subdomain;
            $role = Role::subdomain($subdomain)->first();

            if (! $role) {
                return response()->json(['error' => 'Role not found'], 404);
            }

            $googleEvent = (new CopyEventToGoogle($this->googleCalendarService))->handle($user, $event, $role);

            if ($googleEvent) {
                return response()->json([
                    'message' => 'Event synced successfully',
                    'google_event_id' => $googleEvent->getId(),
                ]);
            } else {
                return response()->json(['error' => 'Failed to sync event'], 500);
            }

        } catch (\Exception $e) {
            Log::error('Failed to sync event to Google Calendar', [
                'user_id' => $user->id,
                'event_id' => $eventId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Failed to sync event'], 500);
        }
    }

    /**
     * Remove event from Google Calendar
     */
    public function unsyncEvent(Request $request, $subdomain, $eventId)
    {
        $user = Auth::user();

        if (! $user->google_token) {
            return response()->json(['error' => 'Google Calendar not connected'], 400);
        }

        try {
            $event = Event::findOrFail(UrlUtils::decodeId($eventId));

            // Check if user has permission to unsync this event
            // The schedule's own people, never a follower: Role::users() counts followers, so
            // anybody following a schedule could copy its drafts, unlisted events and bookings
            // into their own calendar.
            if (! $event->roles->contains(function ($role) use ($user) {
                return $user->isMember($role->subdomain);
            })) {
                return response()->json(['error' => 'Unauthorized'], 403);
            }

            // Get the role from the subdomain in the request
            $subdomain = request()->subdomain;
            $role = Role::subdomain($subdomain)->first();

            if (! $role) {
                return response()->json(['error' => 'Role not found'], 404);
            }

            if (! (new RemoveEventFromGoogle($this->googleCalendarService))->handle($user, $event, $role)) {
                return response()->json(['error' => 'Google Calendar token invalid and refresh failed'], 401);
            }

            return response()->json(['message' => 'Event removed from Google Calendar']);

        } catch (\Exception $e) {
            Log::error('Failed to remove event from Google Calendar', [
                'user_id' => $user->id,
                'event_id' => $eventId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Failed to remove event'], 500);
        }
    }

    /**
     * Unified sync method that handles 'to', 'from', and 'both' directions
     */
    public function sync(Request $request, $subdomain)
    {
        $user = Auth::user();

        if (! $user->google_token) {
            return response()->json(['error' => 'Google Calendar not connected'], 400);
        }

        try {
            $role = Role::subdomain($subdomain)->firstOrFail();

            // Owner only. This endpoint changes the schedule's sync direction and pulls with the
            // CALLER's token, and the calendar id it pulls ('primary' by default) resolves against
            // that token's account. Role::users() includes followers, so the old membership check
            // let anyone following the schedule publish their own calendar onto it. The standing
            // sync (google:sync, the webhook) runs as the owner; a member's own calendar goes
            // through memberSync() instead.
            if ((int) $user->id !== (int) $role->user_id) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            // Get sync direction from request, default to role's current setting
            $syncDirection = $request->input('sync_direction', $role->sync_direction);

            // Validate sync direction
            if (! in_array($syncDirection, ['to', 'from', 'both'])) {
                return response()->json(['error' => 'Invalid sync direction. Must be "to", "from", or "both"'], 400);
            }

            // Sending events to Google needs more than a read-only connection holds.
            if (in_array($syncDirection, ['to', 'both'], true) && ! $user->googleCanWrite()) {
                return response()->json(['error' => __('messages.google_needs_edit_access')], 422);
            }

            // Update the role's sync_direction if provided
            if ($request->has('sync_direction')) {
                (new SetGoogleSyncDirection($this->googleCalendarService))->handle($user, $syncDirection, $role);
            }

            // Persist the deletion policy if provided (shared across providers; also saved via the
            // main schedule form). Validated to the allowed set before writing.
            if ($request->has('delete_action') && in_array($request->input('delete_action'), ['ignore', 'cancel', 'delete'], true)) {
                $role->update(['calendar_delete_action' => $request->input('delete_action')]);
            }

            // Ensure user has valid token before syncing
            if (! $this->googleCalendarService->ensureValidToken($user)) {
                return response()->json(['error' => 'Google Calendar token invalid and refresh failed'], 401);
            }

            $results = (new SyncScheduleWithGoogle($this->googleCalendarService))->handle($user, $role, $syncDirection);

            AuditService::log(AuditService::GOOGLE_CALENDAR_SYNC, $user->id, 'Role', $role->id, null, null, $syncDirection);

            // What was read in now waits on the Schedule tab, which the page reloads to show;
            // the count says where to look (CalendarArrival).
            $reload = isset($results['from']);
            if ($reload) {
                $created = (int) ($results['from']['created'] ?? 0);
                session()->flash('message', trans_choice('messages.calendar_sync_now_waiting', $created, ['count' => number_format($created)]));
            }

            return response()->json([
                'message' => __('messages.events_synced'),
                'sync_direction' => $syncDirection,
                'results' => $results,
                'reload' => $reload,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to sync events', [
                'user_id' => $user->id,
                'subdomain' => $subdomain,
                'sync_direction' => $syncDirection ?? 'unknown',
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Failed to sync events'], 500);
        }
    }

    /**
     * Clear owner outbound Google sync mappings for this schedule, then push all events to Google again (Event Schedule to Google only; never imports from Google).
     */
    public function forceSyncToGoogle(Request $request, string $subdomain)
    {
        $user = Auth::user();

        try {
            $role = Role::subdomain($subdomain)->firstOrFail();

            if (! $role->users->contains($user)) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            if ($user->id !== $role->user_id) {
                return response()->json(['error' => __('messages.google_force_resync_owner_only')], 403);
            }

            $owner = $role->user;
            if (! $owner || ! $owner->google_token) {
                return response()->json(['error' => __('messages.google_calendar_not_connected')], 400);
            }

            if (! (new ScheduleCalendars($role))->syncsToGoogle()) {
                return response()->json(['error' => __('messages.google_force_resync_requires_push')], 400);
            }

            if (! $this->googleCalendarService->ensureValidToken($owner)) {
                return response()->json(['error' => __('messages.google_calendar_token_refresh_failed')], 401);
            }

            // Run the actual sync on the queue — pushing every event to Google
            // can take minutes for large schedules and would otherwise time out
            // at the gateway.
            ForceResyncGoogleCalendar::dispatch($owner, $role);

            AuditService::log(AuditService::GOOGLE_CALENDAR_SYNC, $user->id, 'Role', $role->id, null, null, 'force_to');

            return response()->json([
                'message' => __('messages.google_force_resync_queued'),
            ], 202);
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => __('messages.sync_error')], 500);
        } catch (\Throwable $e) {
            report($e);
            Log::error('Failed to force sync events to Google Calendar', [
                'user_id' => $user?->id,
                'subdomain' => $subdomain,
                'exception_class' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'error' => $e->getMessage(),
            ]);

            $payload = ['error' => __('messages.sync_error')];
            if (config('app.debug')) {
                $payload['debug'] = get_class($e).': '.$e->getMessage();
            }

            return response()->json($payload, 500);
        }
    }

    /**
     * Enable or disable member calendar sync for the current user
     */
    public function memberSync(Request $request, $subdomain)
    {
        $user = Auth::user();

        if (! $user->google_token) {
            return response()->json(['error' => __('messages.google_calendar_not_connected')], 400);
        }

        try {
            $role = Role::subdomain($subdomain)->firstOrFail();

            // Must be a member but not the owner
            if ($role->user_id == $user->id) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            // A team member. A follower's row is a link too, and with a calendar on it every
            // event saved here was pushed to them, unlisted and password events included.
            $roleUser = RoleUser::where('user_id', $user->id)
                ->where('role_id', $role->id)
                ->where('level', '!=', 'follower')
                ->first();

            if (! $roleUser) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            $googleCalendarId = $request->input('google_calendar_id');

            if ($googleCalendarId) {
                // Their calendar is written to from here on, which a read-only connection
                // cannot do. Turning it off (below) stays possible either way.
                if (! $user->googleCanWrite()) {
                    return response()->json(['error' => __('messages.google_needs_edit_access')], 422);
                }

                // Enable sync
                $roleUser->update(['google_calendar_id' => $googleCalendarId]);

                AuditService::log(AuditService::GOOGLE_CALENDAR_MEMBER_SYNC, $user->id, 'Role', $role->id, null, null, 'enabled');

                return response()->json([
                    'message' => __('messages.member_sync_enabled'),
                ]);
            } else {
                // Disable sync - delete synced events from Google Calendar
                (new StopMemberSync($this->googleCalendarService))->handle($user, $role, $roleUser);

                AuditService::log(AuditService::GOOGLE_CALENDAR_MEMBER_SYNC, $user->id, 'Role', $role->id, null, null, 'disabled');

                return response()->json([
                    'message' => __('messages.member_sync_disabled'),
                ]);
            }

        } catch (\Exception $e) {
            Log::error('Failed to update member calendar sync', [
                'user_id' => $user->id,
                'subdomain' => $subdomain,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => __('messages.sync_error')], 500);
        }
    }
}
