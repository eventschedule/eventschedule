<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Mail\NotificationEmailService;
use App\Services\Schedules\NotificationEmails;

/**
 * A step of UpdateSchedule in three parts, at the three places the save has always done them:
 * the schedule's shared notification address and its toggles (before the schedule's own save),
 * the confirmation a new address is sent (right after it), and the saving member's own toggles
 * (on their row of the team).
 */
final class SaveNotificationSettings
{
    /**
     * The shared notification address. Not fillable, so fill() never touches it: a confirmation
     * can only come from the mailbox's own link. Only the toggles the form posted are written,
     * like the personal ones, so a greyed-out toggle keeps its value. Answers whether the address
     * changed.
     */
    public function fillSharedAddress(UpdateScheduleInput $input, Role $role): bool
    {
        $notificationEmailChanged = false;
        if (! $input->demoMode && $input->notificationEmailSent) {
            $notificationEmailChanged = (new NotificationEmails($role))->setNotificationEmail($input->notificationEmail);

            $notificationEmailSettings = (new NotificationEmails($role))->notificationEmailSettings();
            foreach ($input->notificationEmailToggles as $notificationType => $on) {
                $notificationEmailSettings[$notificationType] = $on;
            }
            $role->notification_email_settings = $notificationEmailSettings;
        }

        return $notificationEmailChanged;
    }

    /**
     * A new shared notification address gets its confirmation straight after the save that
     * stored it: an address saved with no email on its way would sit "waiting for confirmation"
     * for nothing. What NotificationEmailService answered, or null when nothing was sent.
     */
    public function confirmSharedAddress(UpdateScheduleInput $input, Role $role, bool $notificationEmailChanged): mixed
    {
        return ($notificationEmailChanged && $role->notification_email)
            ? app(NotificationEmailService::class)->sendVerification($role, $input->user)
            : null;
    }

    /**
     * Save notification preferences for the current user.
     *
     * Only the keys the request carries. A greyed-out toggle posts nothing at all (the toggle
     * component disables its hidden "0" along with the checkbox), so writing all six keys stored
     * every greyed-out preference as OFF on each save, including installment_due, which defaults
     * ON. A key the form did not post keeps its stored value, or stays absent so its default holds.
     */
    public function saveMembersOwn(UpdateScheduleInput $input, Role $role): void
    {
        // Nothing posted, nothing written (the API sends no toggles): rewriting the same settings
        // only bumped the team row and turned a NULL into '{}', which every reader takes alike.
        if ($input->notificationToggles === []) {
            return;
        }

        $notificationPivot = $role->users()->where('user_id', $input->user->id)->first()?->pivot;
        $notificationSettings = json_decode($notificationPivot?->notification_settings ?? '{}', true);
        if (! is_array($notificationSettings)) {
            $notificationSettings = [];
        }
        foreach ($input->notificationToggles as $notificationKey => $on) {
            $notificationSettings[$notificationKey] = $on;
        }
        $role->users()->updateExistingPivot($input->user->id, [
            'notification_settings' => json_encode((object) $notificationSettings),
        ]);
    }
}
