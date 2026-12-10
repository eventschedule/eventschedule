<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use Carbon\Carbon;

/**
 * The calendar side of a schedule save (CreateSchedule and UpdateSchedule): which way a Google
 * or Outlook sync may run, the webhook or subscription a change of direction or calendar needs, and
 * the publish-on-arrival switch beside each. Moved verbatim from RoleController (S2.3(b)), so the
 * webhook steps still ask auth() for the member whose Google token they use.
 */
final class ScheduleCalendarSync
{
    /**
     * The sync direction a Google connection can actually carry. One made from the import page
     * may only read, so "to Google" is dropped and "both ways" becomes "from Google". The
     * settings page disables those two choices and says how to allow them; this is what holds
     * when a request arrives anyway.
     */
    public static function googleDirectionFor($user, $direction): ?string
    {
        if (! in_array($direction, ['to', 'from', 'both'], true)) {
            return null;
        }

        if ($direction !== 'from' && ! $user?->googleCanWrite()) {
            return $direction === 'both' ? 'from' : null;
        }

        return $direction;
    }

    /**
     * The owner's "Publish new events automatically" for one calendar (CalendarArrival). Only
     * while the sync reads that calendar; turned on, it is bound to the calendar now chosen, so
     * choosing another one by any path falls back to drafts. Choosing a direction also answers
     * a pause or a change of owner that stopped the reading.
     */
    public static function savePublishOnArrival(Role $role, string $provider, ?string $direction, ?string $oldDirection, bool $wanted, ?string $rendered = null): void
    {
        $reads = in_array($direction, ['from', 'both'], true);

        if ($direction !== $oldDirection) {
            CalendarArrival::clearStopped($role, $provider);
        }

        // A sync that no longer reads takes the word given for its arrivals with it, whatever the
        // hidden switch still posts; so does a word given for another calendar (the binding no
        // longer matches), or it would hold again the day that calendar is chosen again.
        if (CalendarArrival::tablesReady() && CalendarArrival::settings($role)->{"{$provider}_publishes"}
            && (! $reads || ! CalendarArrival::publishes($role, $provider))) {
            CalendarArrival::setPublishing($role, $provider, false);
        }
        if (! $reads) {
            return;
        }

        // The switch as the page drew it: left as it was, it says nothing. Otherwise a tab opened
        // before the operator paused the sync (which takes the owner's word back) would give it
        // again with the next save. A page from before this was posted has no such field.
        if ($rendered !== null && (bool) $rendered === $wanted) {
            return;
        }

        // Only a CHANGE is the owner's word. The rows post on every save the owner makes, from any
        // tab, and a sync carried over from before drafts renders with the switch on: answering
        // here would quietly settle the Schedule tab's "keep publishing your main calendar?"
        // (publish_confirmed_at) for somebody who only fixed a typo.
        if ($wanted) {
            if (! CalendarArrival::publishes($role, $provider)) {
                CalendarArrival::setPublishing($role, $provider, true);
            }
        } elseif (CalendarArrival::publishes($role, $provider)) {
            CalendarArrival::setPublishing($role, $provider, false);
        }
    }

    /**
     * Handle sync direction and calendar changes and webhook management
     */
    public static function handleSyncAndCalendarChanges($role, $newSyncDirection, $oldSyncDirection, $newCalendarId = null, $oldCalendarId = null)
    {
        $user = auth()->user();

        if (! $user->google_token) {
            return; // No Google Calendar connected, skip webhook management
        }

        try {
            $googleCalendarService = app(GoogleCalendarService::class);

            // Check if we need to remove old webhook (calendar changed or sync direction changed)
            $shouldRemoveOldWebhook = ($oldCalendarId !== $newCalendarId) ||
                                    ($oldSyncDirection !== $newSyncDirection &&
                                     ($oldSyncDirection === 'from' || $oldSyncDirection === 'both'));

            if ($shouldRemoveOldWebhook && $role->google_webhook_id) {
                // Delete existing webhook
                if ($googleCalendarService->ensureValidToken($user)) {
                    $googleCalendarService->setAccessToken([
                        'access_token' => $user->fresh()->google_token,
                        'refresh_token' => $user->fresh()->google_refresh_token,
                        'expires_in' => self::calculateExpiresIn($user->fresh()->google_token_expires_at),
                    ]);

                    $googleCalendarService->deleteWebhook($role->google_webhook_id, $role->google_webhook_resource_id);
                }

                // Not update(): the google_webhook_* columns are not fillable, so update() dropped
                // them without a word, and the schedule went on naming a webhook Google had deleted.
                $role->writeOperationalColumns([
                    'google_webhook_id' => null,
                    'google_webhook_resource_id' => null,
                    'google_webhook_expires_at' => null,
                ]);
            }

            // Handle webhook management based on sync direction
            if ($newSyncDirection === 'from' || $newSyncDirection === 'both') {
                // Need webhook for syncing from Google
                if (! (new ScheduleCalendars($role))->hasActiveWebhook()) {
                    // Ensure user has valid token before creating webhook
                    if (! $googleCalendarService->ensureValidToken($user)) {
                        \Log::warning('Google Calendar token invalid and refresh failed during sync direction change', [
                            'user_id' => $user->id,
                            'role_id' => $role->id,
                        ]);

                        return;
                    }

                    $googleCalendarService->setAccessToken([
                        'access_token' => $user->fresh()->google_token,
                        'refresh_token' => $user->fresh()->google_refresh_token,
                        'expires_in' => self::calculateExpiresIn($user->fresh()->google_token_expires_at),
                    ]);

                    $calendarId = (new ScheduleCalendars($role))->getGoogleCalendarId();
                    $webhookUrl = route('google.calendar.webhook.handle');

                    $webhook = $googleCalendarService->createWebhook($calendarId, $webhookUrl);

                    // Not update(), for the reason above: the new webhook was never recorded, so
                    // Google's pings found no schedule (GoogleCalendarWebhookController looks the
                    // schedule up by this id) and every save made another one.
                    $role->writeOperationalColumns([
                        'google_webhook_id' => $webhook['id'],
                        'google_webhook_resource_id' => $webhook['resourceId'],
                        'google_webhook_expires_at' => Carbon::createFromTimestamp($webhook['expiration'] / 1000),
                    ]);
                }
            }

        } catch (\Exception $e) {
            \Log::error('Failed to handle sync and calendar changes', [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'old_sync_direction' => $oldSyncDirection,
                'new_sync_direction' => $newSyncDirection,
                'old_calendar_id' => $oldCalendarId,
                'new_calendar_id' => $newCalendarId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle Outlook / Microsoft sync direction and calendar changes and Graph subscription management
     */
    public static function handleMicrosoftSyncAndCalendarChanges($role, $newSyncDirection, $oldSyncDirection, $newCalendarId = null, $oldCalendarId = null)
    {
        $user = auth()->user();

        if (! $user->microsoft_token) {
            return; // No Outlook Calendar connected, skip subscription management
        }

        try {
            $microsoftCalendarService = app(MicrosoftCalendarService::class);

            // A deltaLink is scoped to a calendar, so a calendar switch invalidates the stored token.
            // forceFill: system-managed columns kept out of $fillable.
            if ($oldCalendarId !== $newCalendarId) {
                $role->forceFill(['microsoft_sync_token' => null, 'microsoft_last_sync_at' => null])->save();
            }

            $shouldRemoveOldSubscription = ($oldCalendarId !== $newCalendarId) ||
                                    ($oldSyncDirection !== $newSyncDirection &&
                                     ($oldSyncDirection === 'from' || $oldSyncDirection === 'both'));

            if ($shouldRemoveOldSubscription && $role->microsoft_webhook_id) {
                if ($microsoftCalendarService->ensureValidToken($user)) {
                    $microsoftCalendarService->deleteSubscription($user, $role->microsoft_webhook_id);
                }

                $role->forceFill([
                    'microsoft_webhook_id' => null,
                    'microsoft_webhook_expires_at' => null,
                ])->save();
            }

            if ($newSyncDirection === 'from' || $newSyncDirection === 'both') {
                if (! (new ScheduleCalendars($role))->hasActiveMicrosoftWebhook()) {
                    if (! $microsoftCalendarService->ensureValidToken($user)) {
                        \Log::warning('Outlook Calendar token invalid and refresh failed during sync direction change', [
                            'user_id' => $user->id,
                            'role_id' => $role->id,
                        ]);

                        return;
                    }

                    $webhook = $microsoftCalendarService->createSubscription(
                        $user,
                        (new ScheduleCalendars($role))->getMicrosoftCalendarId(),
                        route('microsoft.calendar.webhook.handle')
                    );

                    $role->forceFill([
                        'microsoft_webhook_id' => $webhook['id'],
                        'microsoft_webhook_expires_at' => $webhook['expiration'] ? Carbon::parse($webhook['expiration']) : null,
                    ])->save();
                }
            }

        } catch (\Exception $e) {
            \Log::error('Failed to handle Outlook sync and calendar changes', [
                'user_id' => $user->id,
                'role_id' => $role->id,
                'old_sync_direction' => $oldSyncDirection,
                'new_sync_direction' => $newSyncDirection,
                'old_calendar_id' => $oldCalendarId,
                'new_calendar_id' => $newCalendarId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Safely calculate expires_in seconds from google_token_expires_at
     */
    private static function calculateExpiresIn($expiresAt): int
    {
        if (! $expiresAt) {
            return 3600; // Default to 1 hour
        }

        if (is_string($expiresAt)) {
            $expiresAt = Carbon::parse($expiresAt);
        }

        return (int) now()->diffInSeconds($expiresAt);
    }
}
