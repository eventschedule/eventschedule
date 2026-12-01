<?php

namespace App\Queries\Schedules;

use App\Models\User;

/**
 * The schedules a person may put an event on, as the event form's "Also list on" and the schedule
 * form's default curators offer them: allCurators() (curators they own or administer, and curators
 * they follow that take requests) and availableEventSchedules() (any schedule somebody runs and has
 * verified, where they are an owner, admin or viewer, or that they follow and that takes requests).
 * Both start from User::roles(), so a deleted schedule is never offered and the list is by name.
 * Built with the person. Moved verbatim from App\Models\User (REFACTOR_PLAN.md P-B).
 */
final class ListingTargets
{
    public function __construct(private User $user) {}

    public function allCurators()
    {
        return $this->user->roles()
            ->where('type', 'curator')
            ->where(function ($query) {
                $query->whereIn('roles.id', function ($subquery) {
                    $subquery->select('role_id')
                        ->from('role_user')
                        ->where('user_id', $this->user->id)
                        ->whereIn('level', ['owner', 'admin']);
                })
                    ->orWhere(function ($q) {
                        $q->whereIn('roles.id', function ($subquery) {
                            $subquery->select('role_id')
                                ->from('role_user')
                                ->where('user_id', $this->user->id)
                                ->where('level', 'follower');
                        })
                            ->where('accept_requests', true);
                    });
            })
            ->orderBy('name')
            ->get();
    }

    public function availableEventSchedules()
    {
        return $this->user->roles()
            ->whereNotNull('roles.user_id')
            ->where(function ($q) {
                $q->whereNotNull('roles.email_verified_at')
                    ->orWhereNotNull('roles.phone_verified_at');
            })
            ->where(function ($query) {
                $query->whereIn('roles.id', function ($subquery) {
                    $subquery->select('role_id')
                        ->from('role_user')
                        ->where('user_id', $this->user->id)
                        ->whereIn('level', ['owner', 'admin', 'viewer']);
                })
                    ->orWhere(function ($q) {
                        $q->whereIn('roles.id', function ($subquery) {
                            $subquery->select('role_id')
                                ->from('role_user')
                                ->where('user_id', $this->user->id)
                                ->where('level', 'follower');
                        })
                            ->where('accept_requests', true);
                    });
            })
            ->orderBy('name')
            ->get();
    }
}
