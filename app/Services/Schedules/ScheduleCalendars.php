<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Models\RoleUser;

/**
 * The calendars a schedule is connected to and which way each syncs: the owner's Google and Outlook
 * calendars (googleCalendarIds() for many schedules in one query), the sync directions, whether a push
 * channel or subscription is still live, what a deletion in a connected calendar does here, and whether
 * CalDAV is set up. The encrypted settings' accessors and getCalDAVSettings() stay on the model, which
 * reads its raw attributes. The save side is ScheduleCalendarSync. Moved verbatim from App\Models\Role
 * (REFACTOR_PLAN.md P-B); callers build it with the schedule, or call googleCalendarIds().
 */
final class ScheduleCalendars
{
    public function __construct(private Role $role) {}

    /**
     * Get the Google Calendar ID for this role
     * Returns the role's specific calendar or the primary calendar
     */
    public function getGoogleCalendarId()
    {
        return self::googleCalendarIds([$this->role])[$this->role->id];
    }

    /**
     * getGoogleCalendarId() for many roles in one query (google:sync walks every syncing role).
     *
     * @param  iterable<Role>  $roles
     * @return array<int, string> role id => the calendar to read
     */
    public static function googleCalendarIds(iterable $roles): array
    {
        $roles = collect($roles);
        // Only the owners' rows: role_user also holds every follower.
        $pivots = RoleUser::query()->whereIn('role_id', $roles->pluck('id')->all())->whereIn('user_id', $roles->pluck('user_id')->filter()->unique()->all())
            ->get(['role_id', 'user_id', 'google_calendar_id'])
            ->keyBy(fn (RoleUser $pivot): string => $pivot->role_id.'|'.$pivot->user_id);

        return $roles->mapWithKeys(fn (Role $role): array => [
            $role->id => $pivots->get($role->id.'|'.$role->user_id)?->google_calendar_id ?: 'primary',
        ])->all();
    }

    /**
     * Check if this role has Google Calendar integration enabled
     */
    public function hasGoogleCalendarIntegration()
    {
        $pivot = RoleUser::where('role_id', $this->role->id)
            ->where('user_id', $this->role->user_id)
            ->first();

        return ! is_null($pivot?->google_calendar_id);
    }

    /**
     * Check if this role syncs to Google Calendar
     */
    public function syncsToGoogle()
    {
        return in_array($this->role->sync_direction, ['to', 'both']);
    }

    /**
     * Check if this role syncs from Google Calendar
     */
    public function syncsFromGoogle()
    {
        return in_array($this->role->sync_direction, ['from', 'both']);
    }

    /**
     * Check if webhook is active and not expired
     */
    public function hasActiveWebhook()
    {
        return $this->role->google_webhook_id &&
               $this->role->google_webhook_expires_at &&
               $this->role->google_webhook_expires_at->isFuture();
    }

    /**
     * Get the Outlook / Microsoft calendar ID for this role.
     * Returns the owner's selected calendar, or null for the default calendar.
     * Unlike Google there is no 'primary' alias in Graph - null routes to /me/events.
     */
    public function getMicrosoftCalendarId(): ?string
    {
        $pivot = RoleUser::where('role_id', $this->role->id)
            ->where('user_id', $this->role->user_id)
            ->first();

        return $pivot?->microsoft_calendar_id ?: null;
    }

    /**
     * Check if this role has Outlook / Microsoft calendar integration enabled
     */
    public function hasMicrosoftCalendarIntegration()
    {
        $pivot = RoleUser::where('role_id', $this->role->id)
            ->where('user_id', $this->role->user_id)
            ->first();

        return ! is_null($pivot?->microsoft_calendar_id);
    }

    /**
     * Check if this role syncs to Outlook / Microsoft calendar
     */
    public function syncsToMicrosoft()
    {
        return in_array($this->role->microsoft_sync_direction, ['to', 'both']);
    }

    /**
     * Check if this role syncs from Outlook / Microsoft calendar
     */
    public function syncsFromMicrosoft()
    {
        return in_array($this->role->microsoft_sync_direction, ['from', 'both']);
    }

    /**
     * How an event deleted in a connected calendar (Google / Microsoft) should be handled here:
     * 'ignore' (keep it), 'cancel' (hide via is_cancelled), or 'delete' (remove). Shared across
     * providers; defaults to 'ignore' when unset.
     */
    public function calendarDeleteAction(): string
    {
        return in_array($this->role->calendar_delete_action, ['cancel', 'delete'], true)
            ? $this->role->calendar_delete_action
            : 'ignore';
    }

    /**
     * Check if the Microsoft Graph subscription is active and not expired
     */
    public function hasActiveMicrosoftWebhook()
    {
        return $this->role->microsoft_webhook_id &&
               $this->role->microsoft_webhook_expires_at &&
               $this->role->microsoft_webhook_expires_at->isFuture();
    }

    /**
     * Check if role has CalDAV settings configured
     */
    public function hasCalDAVSettings(): bool
    {
        $settings = $this->role->getCalDAVSettings();

        return ! empty($settings) && ! empty($settings['server_url']) && ! empty($settings['username']);
    }

    /**
     * Set encrypted CalDAV settings from array
     */
    public function setCalDAVSettings(array $settings): void
    {
        $this->role->caldav_settings = $settings;
    }

    /**
     * Check if this role syncs to CalDAV
     */
    public function syncsToCalDAV(): bool
    {
        return in_array($this->role->caldav_sync_direction, ['to', 'both']);
    }

    /**
     * Check if this role syncs from CalDAV
     */
    public function syncsFromCalDAV(): bool
    {
        return in_array($this->role->caldav_sync_direction, ['from', 'both']);
    }
}
