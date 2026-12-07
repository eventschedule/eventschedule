<?php

namespace App\Actions\Audience;

use App\Models\NewsletterUnsubscribe;
use App\Models\RoleSubscriber;
use App\Models\User;

/**
 * Stopping the mail a subscriber gets: from the one schedule, or from every schedule the address
 * hears from.
 */
final class StopAudienceMail
{
    public function handle(RoleSubscriber $subscriber, bool $everywhere): void
    {
        $role = $subscriber->role;

        // Any confirmation link still sitting in an inbox dies here, so it cannot be replayed -
        // by the person or by their mail scanner - to undo what they just asked for.
        $subscriber->forceFill(['confirm_token' => null])->save();

        if ($everywhere) {
            $this->unsubscribeEverywhere($subscriber->email);
        } elseif ($role) {
            $this->suppress($role->id, $subscriber->email);
        }
    }

    /** The one suppression list, shared with the newsletter composer. */
    private function suppress(int $roleId, string $email): void
    {
        NewsletterUnsubscribe::firstOrCreate(
            ['role_id' => $roleId, 'email' => strtolower($email)],
            ['unsubscribed_at' => now()],
        );
    }

    /**
     * Stop everything for this address, across every schedule it reaches.
     *
     * Without this a fan following six venues needs six links, and what they will actually do is
     * press Report spam once - against a From address shared by every schedule on the platform.
     */
    private function unsubscribeEverywhere(string $email): void
    {
        $email = strtolower($email);

        RoleSubscriber::where('email', $email)
            ->pluck('role_id')
            ->each(fn ($roleId) => $this->suppress($roleId, $email));

        $user = User::where('email', $email)->first();

        if ($user) {
            $user->roles()->wherePivot('level', 'follower')
                ->pluck('roles.id')
                ->each(fn ($roleId) => $this->suppress($roleId, $email));
        }
    }

    /*
     * Two things this deliberately does NOT do, both of which look like obvious improvements and
     * were briefly implemented here before being taken back out.
     *
     * It does not set users.is_subscribed = false. That flag is not a bigger version of the
     * suppression list: User::sendEmailVerificationNotification() refuses to send while it is
     * false, so it reaches a transactional path; AudienceResolver folds it in platform-wide while
     * confirm() only ever clears the PER-SCHEDULE newsletter_unsubscribes row - so somebody who
     * stops everything here and later deliberately subscribes to a DIFFERENT schedule would
     * confirm, be told they are on the list, and then receive nothing, for ever, with no signal;
     * and nothing anywhere in the app sets it back to true for an existing user, so there is no
     * way out of it. The button says "Stop emails from every schedule I follow", present tense,
     * and the loop above is exactly that.
     *
     * It does not delete a passwordless stub either, tempting though that is: a stub cannot sign
     * in, so ProfileController::destroy() is unreachable for them and this link is their only
     * control. But User has no SoftDeletes and the schema has 28 user_id foreign keys, 20 of them
     * cascading, so a delete here is a HARD delete triggered from an unauthenticated link in an
     * email, behind whatever guard list happened to be written that day. Erasure for account-less
     * subscribers is worth doing and needs its own pass: a complete FK audit plus a test that
     * fails when a new user_id foreign key appears. And the status quo is not "the address is
     * retained because of this feature" - a role_subscribers row carrying the same name and email
     * already survived an unsubscribe-all long before any account existed.
     */
}
