<?php

namespace App\Services\Schedules;

use App\Models\User;

/**
 * Which tab of a schedule's admin page a member may open (RoleAdminController::viewAdmin(), which
 * asks it after the tab checks and before any tab is loaded past them), and the tab strip
 * (role/show-admin, through opener()), so a tab a member may not open is neither shown nor opened.
 */
final class ScheduleAdminTabs
{
    /** The tabs a viewer opens. Every other tab is for an owner or an admin. */
    public const FOR_VIEWERS = ['schedule', 'availability', 'participants'];

    // This page admits viewers, for the calendar and their own days. Every other tab is for
    // the people who run the schedule: followers, bookings and requests hold names, emails and
    // phone numbers, the plan its card, and feeds the addresses the schedule reads. Asked
    // here, because the tab strip alone used to hide only two of them.
    //
    // Participants is the third a viewer may open: the person running the sound needs
    // tonight's rider. Their view of it holds no contacts and no notes, and the files and
    // links only an owner or admin marked "Viewers can see it" (ParticipantBookingController).
    public static function mayOpen(User $user, $subdomain, $tab): bool
    {
        return self::opener($user, $subdomain)($tab);
    }

    /**
     * The same question for every tab of one page: isEditor() is a query, so it is asked once,
     * the first time a tab outside FOR_VIEWERS is, and never for a tab a viewer opens.
     *
     * @return \Closure(mixed): bool
     */
    public static function opener(User $user, $subdomain): \Closure
    {
        $editor = null;

        return function ($tab) use ($user, $subdomain, &$editor): bool {
            return in_array($tab, self::FOR_VIEWERS, true) || ($editor ??= $user->isEditor($subdomain));
        };
    }
}
