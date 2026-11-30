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
use App\Services\EventLifecycleService;

/**
 * An event and the calendars it is copied to: pushing a change out (dispatchCalendarSync() and the
 * three syncTo*() calls), the id each provider gave its copy on each schedule, whether a copy exists or
 * may be made, why Sync Now refuses (calendarSyncRefusal()), and what a deletion read in from a
 * calendar does here (applyInboundDeletion(), which never pushes back out). Moved verbatim from
 * App\Models\Event (REFACTOR_PLAN.md P-B); the model keeps one-line delegates for the methods
 * other code calls.
 */
final class EventCalendarSync
{
    public function __construct(private Event $event) {}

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
        if ($triggeringRole && ! $this->event->isOwnedByRole($triggeringRole) && $this->event->roles()->count() > 1) {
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
            if ($role->syncsToGoogle()) {
                $user = $role->user;
                if ($user && $user->google_token) {
                    SyncEventToGoogleCalendar::dispatchSync($this->event, $role, $action);
                }
            }

            foreach ($role->getMembersWithCalendarSync() as $member) {
                if ($member->google_token) {
                    SyncEventToGoogleCalendar::dispatchSync(
                        $this->event, $role, $action, $member, $member->pivot->google_calendar_id
                    );
                }
            }

            if ($role->syncsToMicrosoft()) {
                $user = $role->user;
                if ($user && $user->microsoft_token) {
                    SyncEventToMicrosoftCalendar::dispatchSync($this->event, $role, $action);
                }
            }

            if ($role->syncsToCalDAV()) {
                SyncEventToCalDAV::dispatchSync($this->event, $role, $action);
            }
        }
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
     * Set Google event ID for a specific role (uses owner's sync record)
     */
    public function setGoogleEventIdForRole($roleId, $googleEventId)
    {
        $role = $this->event->roles->first(function ($role) use ($roleId) {
            return $role->id == $roleId;
        });

        if (! $role) {
            return;
        }

        if ($googleEventId) {
            CalendarSync::updateOrCreate(
                ['user_id' => $role->user_id, 'event_id' => $this->event->id, 'role_id' => $roleId],
                ['google_event_id' => $googleEventId]
            );
        } else {
            CalendarSync::where('user_id', $role->user_id)
                ->where('event_id', $this->event->id)
                ->where('role_id', $roleId)
                ->delete();
        }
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
     * Set Google event ID for the role defined by subdomain
     */
    public function setGoogleEventIdForSubdomain($subdomain, $googleEventId)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        if ($role) {
            $this->setGoogleEventIdForRole($role->id, $googleEventId);
        }
    }

    /**
     * Sync this event to Google Calendar for all connected users
     */
    public function syncToGoogleCalendar($action = 'create')
    {
        // Owner sync
        foreach ($this->event->roles as $role) {
            if ($role->syncsToGoogle()) {
                $user = $role->user;
                if ($user && $user->google_token) {
                    SyncEventToGoogleCalendar::dispatchSync($this->event, $role, $action);
                }
            }
        }

        // Member sync (admins/followers with personal calendar sync enabled)
        foreach ($this->event->roles as $role) {
            foreach ($role->getMembersWithCalendarSync() as $member) {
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

        return $role && $role->hasGoogleCalendarIntegration() && $role->syncsToGoogle();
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
     * Set Outlook / Microsoft event ID for a specific role (uses owner's sync record)
     */
    public function setMicrosoftEventIdForRole($roleId, $microsoftEventId)
    {
        $role = $this->event->roles->first(function ($role) use ($roleId) {
            return $role->id == $roleId;
        });

        if (! $role) {
            return;
        }

        if ($microsoftEventId) {
            MicrosoftCalendarSync::updateOrCreate(
                ['user_id' => $role->user_id, 'event_id' => $this->event->id, 'role_id' => $roleId],
                ['microsoft_event_id' => $microsoftEventId]
            );
        } else {
            MicrosoftCalendarSync::where('user_id', $role->user_id)
                ->where('event_id', $this->event->id)
                ->where('role_id', $roleId)
                ->delete();
        }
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
            if ($role->syncsToMicrosoft()) {
                $user = $role->user;
                if ($user && $user->microsoft_token) {
                    SyncEventToMicrosoftCalendar::dispatchSync($this->event, $role, $action);
                }
            }
        }
    }

    /**
     * Check if this event is synced to Outlook / Microsoft calendar for a specific role
     */
    public function isSyncedToMicrosoftCalendarForRole($roleId)
    {
        return ! is_null($this->getMicrosoftEventIdForRole($roleId));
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

        return $role && $role->hasMicrosoftCalendarIntegration() && $role->syncsToMicrosoft();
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
     * Get CalDAV event UID for the role defined by subdomain
     */
    public function getCalDAVEventUidForSubdomain($subdomain)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        return $role ? $this->getCalDAVEventUidForRole($role->id) : null;
    }

    /**
     * Set CalDAV event UID for the role defined by subdomain
     */
    public function setCalDAVEventUidForSubdomain($subdomain, $uid, $etag = null)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        if ($role) {
            $this->setCalDAVEventUidForRole($role->id, $uid, $etag);
        }
    }

    /**
     * Sync this event to CalDAV for all connected roles
     */
    public function syncToCalDAV($action = 'create')
    {
        foreach ($this->event->roles as $role) {
            if ($role->syncsToCalDAV()) {
                SyncEventToCalDAV::dispatchSync($this->event, $role, $action);
            }
        }
    }

    /**
     * Check if this event is synced to CalDAV for a specific role
     */
    public function isSyncedToCalDAVForRole($roleId)
    {
        return ! is_null($this->getCalDAVEventUidForRole($roleId));
    }

    /**
     * Check if this event is synced to CalDAV for the role defined by subdomain
     */
    public function isSyncedToCalDAVForSubdomain($subdomain)
    {
        return ! is_null($this->getCalDAVEventUidForSubdomain($subdomain));
    }

    /**
     * Check if this event can be synced to CalDAV for the role defined by subdomain
     */
    public function canBeSyncedToCalDAVForSubdomain($subdomain)
    {
        $role = $this->event->roles->first(function ($role) use ($subdomain) {
            return $role->subdomain == $subdomain;
        });

        return $role && $role->hasCalDAVSettings() && $role->syncsToCalDAV();
    }
}
