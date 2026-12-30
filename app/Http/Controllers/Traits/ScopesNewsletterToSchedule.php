<?php

namespace App\Http\Controllers\Traits;

use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * Which schedule a newsletter page is about, and whether the person may run its newsletters: an
 * owner or admin of it on a plan that lets the team in, or a platform admin. Shared by the owner's
 * newsletter controllers, which were one NewsletterController until docs/REFACTOR_PLAN.md's
 * newsletter split. Moved verbatim.
 */
trait ScopesNewsletterToSchedule
{
    protected function authorizeAccess()
    {
        if (auth()->user()->isAdmin()) {
            return;
        }

        // The people who run a schedule. A viewer used to pass here, and with it could write and
        // send a newsletter, import ten thousand addresses and read every recipient list.
        $hasRole = $this->getRoles()->isNotEmpty();

        if (! $hasRole) {
            abort(403, __('messages.not_authorized'));
        }
    }

    protected function getRoles()
    {
        $user = auth()->user();

        return $user->roles()->wherePivotIn('level', ['owner', 'admin'])->with('subscriptions')->get()
            ->filter(fn ($role) => $user->planAllowsTeamAccess($role))
            ->values();
    }

    protected function getRole(Request $request)
    {
        $roleId = $request->role_id ? UrlUtils::decodeId($request->role_id) : null;
        if (! $roleId) {
            abort(404);
        }

        $role = auth()->user()->roles()->where('roles.id', $roleId)->first();
        if (! $role) {
            abort(404);
        }

        if (! auth()->user()->isAdmin()) {
            if (! in_array($role->pivot->level, ['owner', 'admin'], true) || ! auth()->user()->planAllowsTeamAccess($role)) {
                abort(403);
            }
        }

        return $role;
    }

    protected function roleIdParam($role)
    {
        return ['role_id' => UrlUtils::encodeId($role->id)];
    }
}
