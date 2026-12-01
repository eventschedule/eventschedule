<?php

namespace App\Services\Schedules;

use App\Models\Role;

/**
 * A schedule's own mail server: whether one is set up, storing its settings, and the failure record
 * that pauses it for a day (marked, its notice recorded, cleared, and whether it is active), each failure
 * column written with a targeted update so a form's unsaved settings are never saved with it. The
 * encrypted settings' accessors and getEmailSettings() stay on the model, which reads its raw
 * attributes. Moved verbatim from App\Models\Role (REFACTOR_PLAN.md P-B); callers build it with the
 * schedule, except for hasEmailSettings(), which some fifty files ask and keeps its delegate.
 */
final class ScheduleMailServer
{
    public function __construct(private Role $role) {}

    /**
     * Check if role has email settings configured
     */
    public function hasEmailSettings(): bool
    {
        $settings = $this->role->getEmailSettings();

        return ! empty($settings) && ! empty($settings['host']) && ! empty($settings['username']);
    }

    /**
     * Set encrypted email settings from array
     */
    public function setEmailSettings(array $settings): void
    {
        $this->role->email_settings = $settings;
    }

    /**
     * Mark the role's custom SMTP credentials as having failed. Uses a
     * targeted UPDATE so callers that have unsaved attribute changes on the
     * model (e.g. RoleMailTestController::testEmail temporarily applying form data
     * via setEmailSettings) don't accidentally persist them.
     */
    public function markEmailSettingsFailed(?string $message): void
    {
        $now = now();
        $truncated = $message ? mb_substr($message, 0, 1000) : null;

        $this->role->writeOperationalColumns([
            'email_settings_failed_at' => $now,
            'email_settings_failed_message' => $truncated,
        ]);
    }

    /**
     * Record that schedule editors have been notified of the failure. Same
     * targeted-update pattern as markEmailSettingsFailed.
     */
    public function markEmailSettingsFailureNotified(): void
    {
        $now = now();

        $this->role->writeOperationalColumns([
            'email_settings_failure_notified_at' => $now,
        ]);
    }

    /**
     * Clear any previously recorded email-settings failure. Called from the
     * "Send Test Email" success path and after a successful retry through the
     * role's custom mailer. Uses a targeted UPDATE so an in-progress
     * pre-save test (which has unsaved email_settings on the model) does not
     * accidentally commit those settings here.
     */
    public function clearEmailSettingsFailure(): void
    {
        if ($this->role->email_settings_failed_at === null
            && $this->role->email_settings_failed_message === null
            && $this->role->email_settings_failure_notified_at === null) {
            return;
        }

        $this->role->writeOperationalColumns([
            'email_settings_failed_at' => null,
            'email_settings_failed_message' => null,
            'email_settings_failure_notified_at' => null,
        ]);
    }

    /**
     * True when a failure was recorded within the last 24 hours. While active,
     * the role's custom SMTP is skipped and its outgoing emails are not sent
     * (we do not fall back to the platform mailer); the custom SMTP is retried
     * automatically once this window expires.
     */
    public function isEmailSettingsFailureActive(): bool
    {
        return $this->role->email_settings_failed_at !== null
            && $this->role->email_settings_failed_at->gt(now()->subDay());
    }
}
