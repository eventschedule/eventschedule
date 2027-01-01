<?php

namespace App\Services\Events;

use App\Jobs\SyncEventToCalDAV;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Jobs\SyncEventToMicrosoftCalendar;
use App\Models\CalendarSync;
use App\Models\Event;
use App\Models\MicrosoftCalendarSync;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleCalendars;

/**
 * An event and the calendars it is copied to: pushing a change out (dispatchCalendarSync() and the
 * three syncTo*() calls), the id each provider gave its copy on each schedule, whether a copy exists or
 * may be made, why Sync Now refuses (calendarSyncRefusal()), and what a deletion read in from a
 * calendar does here (applyInboundDeletion(), which never pushes back out). Moved verbatim from
 * App\Models\Event (REFACTOR_PLAN.md P-B); its callers build it with the event
 * (`new EventCalendarSync($event)`). The model keeps delegates only for
 * isSyncedToGoogleCalendarForRole() and getGoogleCalendarSyncStatus(), which the selfhost Google
 * Calendar guide shows developers as `$event->...`.
 */
final class EventCalendarSync
{
    public function __construct(private Event $event) {}

    /**
     * Whether what a schedule's calendar says about this event may be written to it: only where
     * the person whose calendar it is could type it into the event's own form. A curator's
     * calendar holds copies of events it merely lists, and a venue's of ones it turned down, and a
     * copy changed there is changed there alone.
     */
    public function takesChangesFrom(Role $role): bool
    {
        return (int) $this->event->creator_role_id === (int) $role->id
            || ($role->user && (new EventRights($role->user))->canEditEvent($this->event));
    }

    /** Whether a deletion in this schedule's calendar ends the event itself, or only takes it off the schedule. */
    private function endsWithCalendarOf(Role $role): bool
    {
        $owning = (int) $this->event->creator_role_id;

        if ($owning === (int) $role->id) {
            return true;
        }

        // Of an event with no owning schedule on record, the only one it is on is taken to be it.
        // Not where nobody ran it when the event was put there (LinkRights): the event is its maker's.
        if (! $owning && $this->event->roles()->count() <= 1
            && $this->event->roles()->where('roles.id', $role->id)->tap(fn ($links) => LinkRights::constrain($links))->exists()) {
            return true;
        }

        return $this->event->isOwnedByRole($role) && $role->user && (new EventRights($role->user))->runsEvent($this->event);
    }

    /**
     * Apply a remote calendar deletion to this event, honoring the schedule's calendar_delete_action.
     * Returns the outcome ('ignored', 'deleted', 'cancelled', or 'guarded_cancelled') so the caller
     * can audit-log it. Loop-safe: never dispatches an outbound calendar sync.
     *
     *  - 'ignore'  -> leaves the event untouched (caller drops the stale sync mapping).
     *  - 'delete'  -> hard delete, EXCEPT events with ticket sales or live ad spend, which are
     *                 hidden instead to protect revenue/refund data.
     *  - 'cancel'  -> hides the event via is_cancelled (reversible).
     */
    public function applyInboundDeletion(string $action, ?Role $triggeringRole = null): string
    {
        if ($action === 'ignore') {
            return 'ignored';
        }

        // A shared event (attached to several schedules) must not be destroyed or hidden for everyone
        // just because ONE schedule's calendar copy was removed. When the deletion is triggered by a
        // role that does not own the event, detach that role instead - the event stays intact for its
        // owner and the other schedules. Only the owner/creator role may delete or cancel it outright.
        // "Made by the schedule's owner" is owning it only while they still run the event's schedule.
        if ($triggeringRole && ! $this->endsWithCalendarOf($triggeringRole)) {
            $this->event->roles()->detach($triggeringRole->id);

            return 'detached';
        }

        // Guard events carrying revenue/spend history from a hard-delete cascade - hide them instead so
        // the sale/refund and ad-spend records survive. Covers refunded (soft-deleted) sales too, and
        // any boost that ever incurred spend (including completed/charged), not just cancelable ones.
        $guarded = Sale::where('event_id', $this->event->id)->exists()
            || $this->event->boostCampaigns()->whereIn('status', ['active', 'paused', 'pending_payment', 'completed'])->exists();

        if ($action === 'delete' && ! $guarded) {
            $this->event->skipOutboundCalendarSync = true;
            $this->event->delete();

            return 'deleted';
        }

        // 'cancel', or a guarded 'delete': hide the event without pushing the change back out.
        // The flag and nothing else: no sequence bump, no webhook, no boost or installment
        // unwinding, and the calendar services write the audit row once they have the outcome.
        app(EventLifecycleService::class)->cancel(
            $this->event,
            cancelBoosts: false,
            stopInstallments: false,
            pushToCalendars: false,
            webhook: false,
            bumpSequence: false,
            asBooking: false,
            audit: false,
        );

        return $action === 'delete' ? 'guarded_cancelled' : 'cancelled';
    }

    /**
     * Dispatch the given calendar-sync action ('create' / 'update' / 'delete' / 'cancel') to Google
     * Calendar and CalDAV for every role (and synced member) that has sync enabled. Shared by the delete
     * hook and by the soft-cancel / restore flows (cancel removes the entry this app pushed out, restore
     * re-creates it; 'cancel' leaves the owner's own entry a sync read the event in from).
     */
    public function dispatchCalendarSync(string $action): void
    {
        foreach ($this->event->roles as $role) {
            if ((new ScheduleCalendars($role))->syncsToGoogle()) {
                $user = $role->user;
                if ($user && $user->google_token) {
                    SyncEventToGoogleCalendar::dispatchSync($this->event, $role, $action);
                }
            }

            foreach ((new NotificationEmails($role))->getMembersWithCalendarSync() as $member) {
                if ($member->google_token) {
                    SyncEventToGoogleCalendar::dispatchSync(
                        $this->event, $role, $action, $member, $member->pivot->google_calendar_id
                    );
                }
            }

            if ((new ScheduleCalendars($role))->syncsToMicrosoft()) {
                $user = $role->user;
                if ($user && $user->microsoft_token) {
                    SyncEventToMicrosoftCalendar::dispatchSync($this->event, $role, $action);
                }
            }

            if ((new ScheduleCalendars($role))->syncsToCalDAV()) {
                SyncEventToCalDAV::dispatchSync($this->event, $role, $action);
            }
        }
    }

    /**
     * Whether sending the event out is what gives it its online address: an owner whose schedule makes a
     * Teams meeting of an event with no venue and no link (MicrosoftCalendarService::createEvent()).
     */
    public function makesTheMeetingLink(): bool
    {
        return empty($this->event->event_url) && ! $this->event->venue
            && $this->event->roles->contains(fn (Role $role) => $role->microsoft_create_teams_meetings
                && (new ScheduleCalendars($role))->syncsToMicrosoft() && $role->user?->microsoft_token);
    }

    /**
     * Why "Sync Now" will not copy this event to a calendar, or null when it may. A save pushes
     * only a published event that is not cancelled (SaveEvent), and the button
     * follows the same rule: a draft or internal event is not for guests, and cancelling took it
     * off the calendar until it is restored.
     */
    public function calendarSyncRefusal(): ?string
    {
        if ($this->event->is_draft || $this->event->is_internal) {
            return __('messages.calendar_not_synced_draft');
        }

        if ($this->event->is_cancelled) {
            return __('messages.calendar_not_synced_cancelled');
        }

        return null;
    }

    /**
     * Get Google event ID for a specific role (uses owner's sync record)
     */
    public function getGoogleEventIdForRole($roleId)
    {
        $role = $this->event->roles->first(function ($role) use ($roleId) {
            return $role->id == $roleId;
        });

        if (! $role) {
            return null;
        }

        return CalendarSync::where('user_id', $role->user_id)
            ->where('event_id', $this->event->id)
            ->where('role_id', $roleId)
            ->first()?->google_event_id;
    }

    /**
     * Get Google event ID for the role defined by subdomain
     */
    public function getGoogleEventIdForSubdomain($subdomain)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        return $role ? $this->getGoogleEventIdForRole($role->id) : null;
    }

    /**
     * Sync this event to Google Calendar for all connected users
     */
    public function syncToGoogleCalendar($action = 'create')
    {
        // Owner sync
        foreach ($this->event->roles as $role) {
            if ((new ScheduleCalendars($role))->syncsToGoogle()) {
                $user = $role->user;
                if ($user && $user->google_token) {
                    SyncEventToGoogleCalendar::dispatchSync($this->event, $role, $action);
                }
            }
        }

        // Member sync (admins/followers with personal calendar sync enabled)
        foreach ($this->event->roles as $role) {
            foreach ((new NotificationEmails($role))->getMembersWithCalendarSync() as $member) {
                if ($member->google_token) {
                    SyncEventToGoogleCalendar::dispatchSync(
                        $this->event, $role, $action, $member, $member->pivot->google_calendar_id
                    );
                }
            }
        }
    }

    /**
     * Check if this event is synced to Google Calendar for a specific role
     */
    public function isSyncedToGoogleCalendarForRole($roleId)
    {
        return ! is_null($this->getGoogleEventIdForRole($roleId));
    }

    /**
     * Check if this event is synced to Google Calendar for the role defined by subdomain
     */
    public function isSyncedToGoogleCalendarForSubdomain($subdomain)
    {
        return ! is_null($this->getGoogleEventIdForSubdomain($subdomain));
    }

    /**
     * Check if this event is synced to Google Calendar for the role defined by subdomain
     */
    public function canBeSyncedToGoogleCalendarForSubdomain($subdomain)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        return $role && (new ScheduleCalendars($role))->hasGoogleCalendarIntegration() && (new ScheduleCalendars($role))->syncsToGoogle();
    }

    /**
     * Get Google Calendar sync status for a specific user and role
     */
    public function getGoogleCalendarSyncStatus(User $user, $roleId = null)
    {
        if (! $user->google_token) {
            return 'not_connected';
        }

        if ($roleId && $this->isSyncedToGoogleCalendarForRole($roleId)) {
            return 'synced';
        }

        return 'not_synced';
    }

    /**
     * Get Outlook / Microsoft event ID for a specific role (uses owner's sync record)
     */
    public function getMicrosoftEventIdForRole($roleId)
    {
        $role = $this->event->roles->first(function ($role) use ($roleId) {
            return $role->id == $roleId;
        });

        if (! $role) {
            return null;
        }

        return MicrosoftCalendarSync::where('user_id', $role->user_id)
            ->where('event_id', $this->event->id)
            ->where('role_id', $roleId)
            ->first()?->microsoft_event_id;
    }

    /**
     * Get Outlook / Microsoft event ID for the role defined by subdomain
     */
    public function getMicrosoftEventIdForSubdomain($subdomain)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        return $role ? $this->getMicrosoftEventIdForRole($role->id) : null;
    }

    /**
     * Sync this event to Outlook / Microsoft calendar for the schedule owner
     */
    public function syncToMicrosoftCalendar($action = 'create')
    {
        foreach ($this->event->roles as $role) {
            if ((new ScheduleCalendars($role))->syncsToMicrosoft()) {
                $user = $role->user;
                if ($user && $user->microsoft_token) {
                    SyncEventToMicrosoftCalendar::dispatchSync($this->event, $role, $action);
                }
            }
        }
    }

    /**
     * Check if this event is synced to Outlook / Microsoft calendar for the role defined by subdomain
     */
    public function isSyncedToMicrosoftCalendarForSubdomain($subdomain)
    {
        return ! is_null($this->getMicrosoftEventIdForSubdomain($subdomain));
    }

    /**
     * Check if this event can be synced to Outlook / Microsoft calendar for the role defined by subdomain
     */
    public function canBeSyncedToMicrosoftCalendarForSubdomain($subdomain)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        return $role && (new ScheduleCalendars($role))->hasMicrosoftCalendarIntegration() && (new ScheduleCalendars($role))->syncsToMicrosoft();
    }

    /**
     * Get CalDAV event UID for a specific role
     */
    public function getCalDAVEventUidForRole($roleId)
    {
        $eventRole = $this->event->roles->first(function ($role) use ($roleId) {
            return $role->id == $roleId;
        });

        return $eventRole ? $eventRole->pivot->caldav_event_uid : null;
    }

    /**
     * Set CalDAV event UID for a specific role
     *
     * @return bool True if the pivot was updated, false if not found
     */
    public function setCalDAVEventUidForRole($roleId, $uid, $etag = null)
    {
        $pivotData = ['caldav_event_uid' => $uid];
        if ($etag !== null) {
            $pivotData['caldav_event_etag'] = $etag;
        }

        // Check if the pivot exists before updating
        $exists = $this->event->roles()->where('roles.id', $roleId)->exists();
        if (! $exists) {
            \Log::warning('Cannot set CalDAV UID: pivot record does not exist', [
                'event_id' => $this->event->id,
                'role_id' => $roleId,
                'uid' => $uid,
            ]);

            return false;
        }

        $this->event->roles()->updateExistingPivot($roleId, $pivotData);

        return true;
    }

    /**
     * Sync this event to CalDAV for all connected roles
     */
    public function syncToCalDAV($action = 'create')
    {
        foreach ($this->event->roles as $role) {
            if ((new ScheduleCalendars($role))->syncsToCalDAV()) {
                SyncEventToCalDAV::dispatchSync($this->event, $role, $action);
            }
        }
    }
}
