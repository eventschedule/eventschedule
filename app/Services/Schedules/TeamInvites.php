<?php

namespace App\Services\Schedules;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\RoleTransfer;
use App\Models\Sale;
use App\Models\User;
use App\Services\Admin\AuditService;
use Illuminate\Support\Facades\Password;

/**
 * What may be done to the waiting account an invite made, by the schedule that made it.
 */
final class TeamInvites
{
    /**
     * Whether this is a waiting account that an invite of this schedule made, that nobody has opened
     * and that is on no other schedule. The add's own audit row says who made it: no row (an older
     * invite, or one past the log's 90 days) means it is not ours to change.
     */
    public static function isOurOwnUnopened(User $user, Role $role): bool
    {
        return $user->isStub()
            && $user->roles()->where('roles.id', '!=', $role->id)->doesntExist()
            && AuditLog::where('action', AuditService::SCHEDULE_MEMBER_ADD)
                ->where('model_type', 'Role')->where('model_id', $role->id)
                ->latest('id')->get(['new_values'])
                ->contains(fn (AuditLog $add) => ($add->new_values['account_made'] ?? false) && (int) $add->new_values['user_id'] === (int) $user->id);
    }

    /**
     * The link that gives an invited member their first password, for the person who invites them to
     * pass on where no mail leaves; null when it is not theirs to hold.
     *
     * Whoever holds it can sign in as that account, so it is made only for an account this schedule's
     * own invite made, that nobody has opened, and that nothing but this schedule belongs to: not an
     * account somebody has, and not one with a ticket, a schedule or a transfer waiting for its
     * address. The same link the forgotten-password mail carries, good once and for an hour.
     */
    public static function linkToPassOn(User $user, Role $role, User $inviter): ?string
    {
        if (! self::isOurOwnUnopened($user, $role) || self::somethingWaitsFor($user)) {
            return null;
        }

        AuditService::log(AuditService::SCHEDULE_INVITE_LINK, $inviter->id, 'Role', $role->id, null, ['user_id' => $user->id], $user->name);

        return app_url(route('password.reset', [
            'token' => Password::createToken($user),
            'email' => $user->email,
        ], false));
    }

    private static function somethingWaitsFor(User $user): bool
    {
        return Sale::where('email', $user->email)->orWhere('user_id', $user->id)->exists()
            || Role::where('email', $user->email)->orWhere('user_id', $user->id)->exists()
            || RoleTransfer::where('to_email', $user->email)->open()->exists();
    }
}
