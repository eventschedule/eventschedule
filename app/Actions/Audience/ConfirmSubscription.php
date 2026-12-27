<?php

namespace App\Actions\Audience;

use App\Models\NewsletterUnsubscribe;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\User;
use App\Services\Outbound\ScheduleWebhooks;
use App\Services\Schedules\ScheduleAccess;
use Illuminate\Database\QueryException;

/**
 * Confirming a subscription, once somebody has pressed the button behind the mailed link: the link
 * is spent, an earlier opt-out from this schedule is lifted, and the subscriber has an account that
 * follows it, where the schedule gives one. Returns that account.
 */
final class ConfirmSubscription
{
    public function handle(Role $role, RoleSubscriber $subscriber): ?User
    {
        // Burn the token in the same write that confirms. Everything below is now unreachable by
        // a replay of this URL.
        $subscriber->forceFill([
            'confirmed_at' => $subscriber->confirmed_at ?: now(),
            'confirm_token' => null,
            // Confirmed is never also awaiting review, where Delete would remove a real subscriber.
            'held_at' => null,
        ])->save();

        // Confirming is an unambiguous affirmative act with proof of mailbox possession, so it
        // lifts a previous opt-out for THIS schedule. The public form never does. Reachable only
        // from the POST above, so "possession" now means a person pressed a button rather than
        // anything that merely dereferenced a URL.
        NewsletterUnsubscribe::where('role_id', $role->id)
            ->where('email', $subscriber->email)
            ->delete();

        ScheduleWebhooks::subscribed($role, $subscriber);

        return $this->linkAccount($role, $subscriber);
    }

    /**
     * Give a confirmed subscriber an account, and make that account follow the schedule.
     *
     * Runs on CONFIRM, never on submit. NewsletterSegment::resolveFollowers() and
     * NewsletterService::resolveRecipientsUncached() resolve followers with no confirmation filter
     * of their own, so a pivot written when the form was posted would put any address a stranger
     * typed into the owner's next newsletter with no opt-in at all. Confirmation is the proof of
     * mailbox possession that earns the row.
     *
     * The subscriber row is not replaced by this. It stays the mail-permission record - it carries
     * confirmed_at, the locale, the source and the permanent RFC 8058 unsubscribe token, and
     * EventAnnouncement takes a RoleSubscriber. The account is an identity layered on top of it.
     *
     * Modelled on NewsletterSegmentController::storeSegmentUser(), which has always created exactly this
     * shape (passwordless stub + follower pivot) for an owner-imported address.
     */
    private function linkAccount(Role $role, RoleSubscriber $subscriber): ?User
    {
        // Every failure here is swallowed. The subscription is already committed a few lines above,
        // so a throw would 500 a page whose actual work succeeded - and the repo's rule is that a
        // user-facing catch never shows the exception.
        try {
            // Demo, unclaimed, or registration closed. The reasoning for each lives on the method
            // - it is deliberately not inlined here, because the same three conditions decide
            // whether the guest surfaces SAY an account is coming, and two copies of a rule that
            // has to agree with itself is one copy too many. The role_subscribers row is written
            // either way, so an unclaimed schedule's audience waits for whoever claims it.
            if (! (new ScheduleAccess($role))->willCreateAccountOnConfirm()) {
                return null;
            }

            $user = User::where('email', $subscriber->email)->first();

            if (! $user) {
                try {
                    $user = User::create([
                        'email' => $subscriber->email,
                        'name' => $subscriber->name ?: '',
                        'is_subscribed' => true,
                        'language_code' => is_valid_language_code($subscriber->locale)
                            ? $subscriber->locale
                            : ($role->language_code ?: 'en'),
                        // Keeps them out of the organizer funnel: AdminUserController,
                        // GrowthExportService, SendOnboardingNudges and HomeController all scope
                        // that cohort to signup_intent null-or-organizer. email_verified_at stays
                        // null for the same reason - those counters also require a verified
                        // account, and auto-verifying every subscriber would inflate all of them.
                        'signup_intent' => 'subscriber',
                    ]);
                } catch (QueryException $e) {
                    // Lost a race with a signup on the same address.
                    if (($e->errorInfo[1] ?? null) != 1062) {
                        throw $e;
                    }

                    $user = User::where('email', $subscriber->email)->first();
                }
            }

            if (! $user) {
                return null;
            }

            // isConnected() is any role_user row at any level, which is the guard
            // FollowSchedule uses - so an owner or admin who subscribes to their own
            // schedule does not get a second pivot, and does not get demoted to follower.
            if (! $user->isConnected($role->subdomain)) {
                try {
                    $role->followers()->attach($user->id, ['level' => 'follower', 'created_at' => now()]);
                } catch (QueryException $e) {
                    if (($e->errorInfo[1] ?? null) != 1062) {
                        throw $e;
                    }
                }
            }

            return $user;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
