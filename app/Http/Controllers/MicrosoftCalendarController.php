<?php

namespace App\Http\Controllers;

use App\Actions\Calendars\ConnectOutlook;
use App\Actions\Calendars\CopyEventToOutlook;
use App\Actions\Calendars\DisconnectOutlook;
use App\Actions\Calendars\RemoveEventFromOutlook;
use App\Actions\Calendars\SetOutlookSyncDirection;
use App\Actions\Calendars\SyncScheduleWithOutlook;
use App\Http\Sessions\CalendarOAuthState;
use App\Models\Event;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Events\EventCalendarSync;
use App\Utils\UrlUtils;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class MicrosoftCalendarController extends Controller
{
    protected $microsoftCalendarService;

    public function __construct(MicrosoftCalendarService $microsoftCalendarService)
    {
        $this->microsoftCalendarService = $microsoftCalendarService;
    }

    /**
     * Redirect to Microsoft OAuth
     */
    public function redirect(): RedirectResponse
    {
        $user = Auth::user();

        $state = CalendarOAuthState::issue(request(), CalendarOAuthState::MICROSOFT);

        // If the user has tokens but no refresh token, force a fresh consent
        if ($user->microsoft_token && ! $user->microsoft_refresh_token) {
            $authUrl = $this->microsoftCalendarService->getAuthUrlWithForce($state);
        } else {
            $authUrl = $this->microsoftCalendarService->getAuthUrl($state);
        }

        return redirect($authUrl);
    }

    /**
     * Handle Microsoft OAuth callback
     */
    public function callback(Request $request): RedirectResponse
    {
        try {
            $code = $request->get('code');

            if (! $code) {
                return redirect()->to(route('profile.edit').'#section-microsoft-calendar')
                    ->with('error', 'Outlook authorization failed. Please try again.');
            }

            if (! CalendarOAuthState::matches($request, CalendarOAuthState::MICROSOFT)) {
                Log::warning('Microsoft OAuth state mismatch', ['user_id' => Auth::id()]);

                return redirect()->to(route('profile.edit').'#section-microsoft-calendar')
                    ->with('error', 'Outlook authorization failed. Please try again.');
            }

            $token = $this->microsoftCalendarService->getAccessToken($code);

            if (isset($token['error']) || empty($token['access_token'])) {
                Log::error('Microsoft OAuth error', ['error' => $token['error'] ?? 'no_access_token']);

                return redirect()->to(route('profile.edit').'#section-microsoft-calendar')
                    ->with('error', 'Outlook authorization failed: '.($token['error_description'] ?? 'Unknown error'));
            }

            (new ConnectOutlook)->handle(Auth::user(), $token);

            return redirect()->to(route('profile.edit').'#section-microsoft-calendar')
                ->with('message', 'Outlook Calendar connected successfully!');

        } catch (\Exception $e) {
            Log::error('Microsoft Calendar OAuth callback error', [
                'error' => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return redirect()->to(route('profile.edit').'#section-microsoft-calendar')
                ->with('error', 'Failed to connect Outlook Calendar. Please try again.');
        }
    }

    /**
     * Re-authorize Outlook Calendar (for users missing a refresh token)
     */
    public function reauthorize(): RedirectResponse
    {
        $user = Auth::user();

        if (! $user->microsoft_token) {
            return redirect()->to(route('profile.edit').'#section-microsoft-calendar')
                ->with('error', 'Outlook Calendar not connected. Please connect first.');
        }

        $authUrl = $this->microsoftCalendarService->getAuthUrlWithForce(CalendarOAuthState::issue(request(), CalendarOAuthState::MICROSOFT));

        return redirect($authUrl);
    }

    /**
     * Disconnect Outlook Calendar
     */
    public function disconnect(): RedirectResponse
    {
        (new DisconnectOutlook($this->microsoftCalendarService))->handle(Auth::user());

        return redirect()->to(route('profile.edit').'#section-microsoft-calendar')
            ->with('message', 'Outlook Calendar disconnected successfully.');
    }

    /**
     * Get the user's Outlook calendars
     */
    public function getCalendars(Request $request)
    {
        $user = Auth::user();

        if (! $user->microsoft_token) {
            return response()->json(['error' => 'Outlook Calendar not connected'], 400);
        }

        try {
            if (! $this->microsoftCalendarService->ensureValidToken($user)) {
                return response()->json(['error' => 'Outlook Calendar token invalid and refresh failed'], 401);
            }

            $calendars = $this->microsoftCalendarService->getCalendars($user);

            return response()->json(['calendars' => $calendars]);

        } catch (\Exception $e) {
            Log::error('Failed to get Outlook Calendars', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Failed to fetch calendars'], 500);
        }
    }

    /**
     * Sync a specific event to Outlook
     */
    public function syncEvent(Request $request, $subdomain, $eventId)
    {
        $user = Auth::user();

        if (! $user->microsoft_token) {
            return response()->json(['error' => 'Outlook Calendar not connected'], 400);
        }

        try {
            $event = Event::findOrFail(UrlUtils::decodeId($eventId));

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

            if (! $this->microsoftCalendarService->ensureValidToken($user)) {
                return response()->json(['error' => 'Outlook Calendar token invalid and refresh failed'], 401);
            }

            $subdomain = request()->subdomain;
            $role = Role::subdomain($subdomain)->first();

            if (! $role) {
                return response()->json(['error' => 'Role not found'], 404);
            }

            $microsoftEvent = (new CopyEventToOutlook($this->microsoftCalendarService))->handle($user, $event, $role);

            if ($microsoftEvent) {
                return response()->json([
                    'message' => 'Event synced successfully',
                    'microsoft_event_id' => $microsoftEvent['id'],
                ]);
            }

            return response()->json(['error' => 'Failed to sync event'], 500);

        } catch (\Exception $e) {
            Log::error('Failed to sync event to Outlook Calendar', [
                'user_id' => $user->id,
                'event_id' => $eventId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Failed to sync event'], 500);
        }
    }

    /**
     * Remove an event from Outlook
     */
    public function unsyncEvent(Request $request, $subdomain, $eventId)
    {
        $user = Auth::user();

        if (! $user->microsoft_token) {
            return response()->json(['error' => 'Outlook Calendar not connected'], 400);
        }

        try {
            $event = Event::findOrFail(UrlUtils::decodeId($eventId));

            // The schedule's own people, never a follower: Role::users() counts followers, so
            // anybody following a schedule could copy its drafts, unlisted events and bookings
            // into their own calendar.
            if (! $event->roles->contains(function ($role) use ($user) {
                return $user->isMember($role->subdomain);
            })) {
                return response()->json(['error' => 'Unauthorized'], 403);
            }

            $subdomain = request()->subdomain;
            $role = Role::subdomain($subdomain)->first();

            if (! $role) {
                return response()->json(['error' => 'Role not found'], 404);
            }

            if (! (new RemoveEventFromOutlook($this->microsoftCalendarService))->handle($user, $event, $role)) {
                return response()->json(['error' => 'Outlook Calendar token invalid and refresh failed'], 401);
            }

            return response()->json(['message' => 'Event removed from Outlook Calendar']);

        } catch (\Exception $e) {
            Log::error('Failed to remove event from Outlook Calendar', [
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

        if (! $user->microsoft_token) {
            return response()->json(['error' => 'Outlook Calendar not connected'], 400);
        }

        $syncDirection = null;

        try {
            $role = Role::subdomain($subdomain)->firstOrFail();

            // Owner only, as Google's sync is: this changes the schedule's sync direction and
            // pulls with the CALLER's token. Role::users() counts followers, so anybody following
            // the schedule could publish their own calendar onto it.
            if ((int) $user->id !== (int) $role->user_id) {
                return response()->json(['error' => __('messages.not_authorized')], 403);
            }

            $syncDirection = $request->input('sync_direction', $role->microsoft_sync_direction);

            if (! in_array($syncDirection, ['to', 'from', 'both'])) {
                return response()->json(['error' => 'Invalid sync direction. Must be "to", "from", or "both"'], 400);
            }

            if ($request->has('sync_direction')) {
                (new SetOutlookSyncDirection($this->microsoftCalendarService))->handle($user, $syncDirection, $role);
            }

            if (! $this->microsoftCalendarService->ensureValidToken($user)) {
                return response()->json(['error' => 'Outlook Calendar token invalid and refresh failed'], 401);
            }

            $results = (new SyncScheduleWithOutlook($this->microsoftCalendarService))->handle($user, $role, $syncDirection);

            AuditService::log(AuditService::MICROSOFT_CALENDAR_SYNC, $user->id, 'Role', $role->id, null, null, $syncDirection);

            return response()->json([
                'message' => __('messages.events_synced'),
                'sync_direction' => $syncDirection,
                'results' => $results,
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
}
