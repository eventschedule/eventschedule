<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Schedules\ScheduleCalendars;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class GoogleCalendarWebhookController extends Controller
{
    protected $googleCalendarService;

    public function __construct(GoogleCalendarService $googleCalendarService)
    {
        $this->googleCalendarService = $googleCalendarService;
    }

    /**
     * Safely calculate expires_in seconds from google_token_expires_at
     */
    private function calculateExpiresIn($expiresAt): int
    {
        if (! $expiresAt) {
            return 3600; // Default to 1 hour
        }

        if (is_string($expiresAt)) {
            $expiresAt = Carbon::parse($expiresAt);
        }

        return (int) now()->diffInSeconds($expiresAt);
    }

    /**
     * Handle Google Calendar webhook notifications
     */
    public function handle(Request $request)
    {
        try {
            // Verify the webhook token
            $token = $request->header('X-Goog-Channel-Token');

            if (! $token || ! hash_equals(config('services.google.webhook_secret') ?? '', $token)) {
                Log::warning('Invalid Google Calendar webhook token', [
                    'token' => $token,
                    'ip' => $request->ip(),
                ]);

                return response('Unauthorized', 401);
            }

            $channelId = $request->header('X-Goog-Channel-ID');
            $resourceId = $request->header('X-Goog-Resource-ID');
            $resourceState = $request->header('X-Goog-Resource-State');

            // Find the role with this webhook
            $role = Role::where('google_webhook_id', $channelId)
                ->where('google_webhook_resource_id', $resourceId)
                ->first();

            if (! $role) {
                Log::warning('No role found for webhook', [
                    'channel_id' => $channelId,
                    'resource_id' => $resourceId,
                ]);

                return response('Role not found', 404);
            }

            // Check if sync from Google is enabled
            if (! (new ScheduleCalendars($role))->syncsFromGoogle()) {
                return response('Sync from Google not enabled', 200);
            }

            // The owner, whose pivot holds the calendar id and whose token google:sync uses.
            // Role::users() is every pivot ordered by name, followers included, so its first row
            // was whoever sorted first alphabetically: a pull with the wrong account's token.
            $user = $role->user;
            if (! $user || ! $user->google_token) {
                Log::warning('No user with Google token found for role', [
                    'role_id' => $role->id,
                ]);

                return response('User not found or not connected', 404);
            }

            // Ensure user has valid Google token (with automatic refresh)
            if (! $this->googleCalendarService->ensureValidToken($user)) {
                Log::error('Failed to refresh Google token for webhook', [
                    'role_id' => $role->id,
                    'user_id' => $user->id,
                ]);

                return response('User token invalid and refresh failed', 401);
            }

            // Sync from Google Calendar to EventSchedule
            $this->syncFromGoogleCalendar($role, $user);

            return response('OK', 200);

        } catch (\Exception $e) {
            Log::error('Google Calendar webhook error', [
                'error' => $e->getMessage(),
                'channel_id' => $request->header('X-Goog-Channel-ID'),
            ]);

            return response('Internal Server Error', 500);
        }
    }

    /**
     * Sync events from Google Calendar to EventSchedule
     */
    private function syncFromGoogleCalendar(Role $role, $user)
    {
        try {
            // Ensure token is valid before proceeding
            if (! $this->googleCalendarService->ensureValidToken($user)) {
                Log::error('Token validation failed during webhook sync', [
                    'role_id' => $role->id,
                    'user_id' => $user->id,
                ]);

                return;
            }

            // Set the validated token
            $this->googleCalendarService->setAccessToken([
                'access_token' => $user->fresh()->google_token,
                'refresh_token' => $user->fresh()->google_refresh_token,
                'expires_in' => $this->calculateExpiresIn($user->fresh()->google_token_expires_at),
            ]);

            $calendarId = (new ScheduleCalendars($role))->getGoogleCalendarId();
            $results = $this->googleCalendarService->syncFromGoogleCalendar($user, $role, $calendarId);

        } catch (\Exception $e) {
            Log::error('Failed to sync from Google Calendar via webhook', [
                'role_id' => $role->id,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle webhook verification (GET request)
     */
    public function verify(Request $request)
    {
        $challenge = $request->get('challenge');

        if ($challenge) {
            return response($challenge, 200);
        }

        return response('Bad Request', 400);
    }
}
