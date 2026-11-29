<?php

namespace App\View\ScheduleAdmin;

use App\Models\Event;
use App\Models\Role;
use App\Models\RoleUser;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * The Schedule and Availability tabs: the month's events for ?graphic=1, the events with no date,
 * and the days the team and the viewer cannot make. A page view-model of the schedule admin page
 * (RoleController::viewAdmin(), role/show-admin).
 *
 * Moved verbatim from viewAdmin() (S2.4), so it still reads `request()` itself; passing them in is
 * the Stage 4 pass (A1).
 */
final class CalendarTab
{
    public function load(Request $request, Role $role, $tab, $month, $year, $members, $events, $unscheduled, $datesUnavailable, $unavailableMembers): array
    {
        // The schedule's timezone bounds the query because the schedule's timezone renders it.
        $timezone = $role->timezone ?: config('app.timezone');

        // Calculate calendar grid start (including overflow days from previous month)
        $firstDayOfWeek = $role->first_day_of_week ?? 0;
        $startOfGrid = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth()->startOfWeek($firstDayOfWeek);
        $startOfGridUtc = $startOfGrid->copy()->setTimezone('UTC');
        $endOfGridUtc = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->endOfMonth()->endOfWeek(($firstDayOfWeek + 6) % 7)->addDays(2)->setTimezone('UTC');

        if ($tab == 'schedule') {
            if ($role->isCurator()) {
                $events = Event::with('roles')
                    ->inMonth($startOfGridUtc, $endOfGridUtc)
                    ->whereIn('id', function ($query) use ($role) {
                        $query->select('event_id')
                            ->from('event_role')
                            ->where('role_id', $role->id)
                            ->where('is_accepted', true);
                    })
                    ->orderBy('starts_at')
                    ->get();
            } else {
                $events = Event::with('roles')
                    ->where(function ($query) use ($role) {
                        $query->whereHas('roles', function ($query) use ($role) {
                            $query->where('role_id', $role->id)
                                ->where('is_accepted', true);
                        });
                    })
                    ->inMonth($startOfGridUtc, $endOfGridUtc)
                    ->orderBy('starts_at')
                    ->get();

                $unscheduled = Event::with('roles')
                    ->where(function ($query) use ($role) {
                        $query->whereHas('roles', function ($query) use ($role) {
                            $query->where('role_id', $role->id)
                                ->where('is_accepted', true);
                        });
                    })
                    ->whereNull('starts_at')
                    ->orderBy('created_at', 'desc')
                    ->get();

                foreach ($members as $member) {
                    if ($member->pivot->dates_unavailable) {
                        // For the month, which prints a name as text: the name as it is
                        // written, and one entry a member (two members can share a name).
                        $unavailableMembers[] = ['name' => (string) $member->name, 'dates' => (array) json_decode($member->pivot->dates_unavailable)];
                    }
                }
            }

            // Events will be loaded via Ajax in the calendar partial
            if (! request()->graphic) {
                $events = collect();
            }
        } elseif ($tab == 'availability') {
            $user = $request->user();
            $roleUser = RoleUser::where('user_id', $user->id)
                ->where('role_id', $role->id)
                ->first();

            if ($roleUser && $roleUser->dates_unavailable) {
                $datesUnavailable = json_decode($roleUser->dates_unavailable);
            }
        }

        return ['events' => $events, 'unscheduled' => $unscheduled, 'datesUnavailable' => $datesUnavailable, 'unavailableMembers' => $unavailableMembers];
    }
}
