<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Whom a schedule's notices go to: the team members with a calendar sync, the editors who want a
 * given notice, and the shared notification address (its per-type toggles, its confirmation, the
 * token in its links, setting and clearing it, and whether it is sent a copy). NOTIFICATION_EMAIL_TYPES
 * stays on the model, which the schedule form's request reads. Moved verbatim from App\Models\Role
 * (REFACTOR_PLAN.md P-B); callers build it with the schedule.
 */
final class NotificationEmails
{
    public function __construct(private Role $role) {}

    /**
     * Get non-owner members who have Google Calendar sync enabled
     */
    public function getMembersWithCalendarSync()
    {
        return $this->role->belongsToMany(User::class)
            ->withPivot('level', 'google_calendar_id')
            ->whereNotNull('role_user.google_calendar_id')
            // Team members: a follower's row could carry a calendar until 2026-10.
            ->whereNotIn('level', ['owner', 'follower'])
            ->get();
    }

    public function getEditorsWantingNotification(string $type): Collection
    {
        return $this->role->belongsToMany(User::class)
            ->withPivot('level', 'notification_settings')
            ->whereIn('level', ['owner', 'admin'])
            ->get()
            ->filter(function ($user) use ($type) {
                $settings = json_decode($user->pivot->notification_settings ?? '{}', true);

                // new_request, installment_due, weekly_digest and feed default to opt-in when the
                // user has not explicitly set a preference (RoleController::edit() renders them on).
                if (in_array($type, ['new_request', 'installment_due', 'weekly_digest', 'feed'], true) && ! array_key_exists($type, $settings)) {
                    return true;
                }

                return ! empty($settings[$type]);
            });
    }

    private const NOTIFICATION_EMAIL_DEFAULTS = [
        'new_request' => true,
        'new_sale' => false,
        'new_feedback' => false,
        'new_poll_option' => false,
        'installment_due' => false,
        // What a feed needs somebody for (FeedNotifier): on, like requests, because nothing
        // else tells a team that drafts are waiting or that a feed stopped being read.
        'feed' => true,
    ];

    /**
     * The shared notification address's per-type toggles: the defaults, overlaid with whatever
     * was saved, known keys only.
     *
     * @return array<string, bool>
     */
    public function notificationEmailSettings(): array
    {
        $stored = is_array($this->role->notification_email_settings) ? $this->role->notification_email_settings : [];
        $settings = self::NOTIFICATION_EMAIL_DEFAULTS;

        foreach (Role::NOTIFICATION_EMAIL_TYPES as $type) {
            if (array_key_exists($type, $stored)) {
                $settings[$type] = (bool) $stored[$type];
            }
        }

        return $settings;
    }

    public function hasVerifiedNotificationEmail(): bool
    {
        return filled($this->role->notification_email) && $this->role->notification_email_verified_at !== null;
    }

    /**
     * The token in the confirm and unsubscribe links. It is derived from the address, so a link
     * sent to a previous address can neither confirm nor remove the current one.
     */
    public function notificationEmailHash(): ?string
    {
        if (blank($this->role->notification_email)) {
            return null;
        }

        return substr(hash_hmac('sha256', $this->role->id.'|'.mb_strtolower(trim($this->role->notification_email)), (string) config('app.key')), 0, 40);
    }

    /**
     * Set the shared notification address. A different address (ignoring case) starts
     * unconfirmed; the same one keeps its confirmation. Returns whether it changed.
     */
    public function setNotificationEmail(?string $email): bool
    {
        $email = trim((string) $email);
        $email = $email === '' ? null : $email;

        $current = $this->role->notification_email;
        $changed = mb_strtolower((string) $current) !== mb_strtolower((string) $email);

        if ($changed) {
            $this->role->notification_email = $email;
            $this->role->notification_email_verified_at = null;
        } elseif ($email !== null && $current !== $email) {
            // Same mailbox, different case: keep the confirmation, store what was typed.
            $this->role->notification_email = $email;
        }

        return $changed;
    }

    /**
     * Stop sending to the shared notification address. The toggles are kept, so an address
     * added later starts from the choices the owner already made.
     */
    public function clearNotificationEmail(): void
    {
        $this->role->notification_email = null;
        $this->role->notification_email_verified_at = null;
    }

    /**
     * The shared notification address, if it should receive this notification: it is confirmed,
     * one of $types is switched on for it, and it is not the account email of an editor who is
     * already being sent this same notice (so a shared inbox that is also an editor's login does
     * not get it twice). Pass the editors actually being notified, not every editor: one who
     * opted out must not suppress the shared copy.
     *
     * @param  string|array<int, string>  $types  any of them switched on
     * @param  iterable<User>  $notifiedEditors
     */
    public function getNotificationEmailWanting(string|array $types, iterable $notifiedEditors = []): ?string
    {
        if (is_demo_role($this->role) || ! $this->hasVerifiedNotificationEmail()) {
            return null;
        }

        $settings = $this->notificationEmailSettings();
        $wanted = false;
        foreach ((array) $types as $type) {
            if (! empty($settings[$type])) {
                $wanted = true;
                break;
            }
        }

        if (! $wanted) {
            return null;
        }

        $address = trim($this->role->notification_email);

        foreach ($notifiedEditors as $editor) {
            if ($editor->email && strcasecmp(trim($editor->email), $address) === 0) {
                return null;
            }
        }

        return $address;
    }
}
