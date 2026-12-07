<?php

namespace App\Actions\Audience;

use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\RoleUser;
use App\Models\User;

/**
 * An owner taking a subscriber off the list, with the follow that subscribing made.
 */
final class RemoveSubscriber
{
    public function handle(Role $role, RoleSubscriber $subscriber): void
    {
        $email = $subscriber->email;
        $confirmedAt = $subscriber->confirmed_at;
        $subscriber->delete();

        // Deleting the row stopped being the whole job the moment confirm() started creating an
        // account and attaching a follower pivot. resolveFollowers() and NewsletterService resolve
        // followers with no confirmation filter and no suppression of their own, and there is no
        // newsletter_unsubscribes row here because the person never unsubscribed - so leaving the
        // pivot meant the owner pressed Delete, was told the subscriber was removed, and carried on
        // mailing them, with the person reappearing in the Followers table on the next load.
        //
        // But ONLY the pivot this subscription created, which is what the two conditions below
        // establish. Without them a stranger could destroy a real follow: anybody can type a known
        // follower's address into the public panel, which writes an UNCONFIRMED row (confirm() and
        // therefore ConfirmSubscription never run), and the owner tidying that row away would delete a
        // Follow the person made themselves - the mirror image of the hazard
        // Role::accountOnlyFollowers() is scoped against, and strictly worse because it destroys
        // rather than hides. The created_at test covers the other order too: somebody who pressed
        // Follow first and confirmed later owns their pivot, and it predates the confirmation.
        //
        // Scoped to level 'follower' explicitly rather than using followers()->detach(): that
        // relation constrains the RELATED query, not the pivot, so detach() would happily delete an
        // owner's own row if the owner had ever subscribed to their own schedule.
        $user = $confirmedAt ? User::where('email', $email)->first() : null;

        if ($user) {
            RoleUser::where('role_id', $role->id)
                ->where('user_id', $user->id)
                ->where('level', 'follower')
                ->where('created_at', '>=', $confirmedAt)
                ->delete();
        }
    }
}
