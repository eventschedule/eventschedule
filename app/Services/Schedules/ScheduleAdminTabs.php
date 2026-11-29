<?php

namespace App\Services\Schedules;

use App\Models\User;

/**
 * Which tab of a schedule's admin page a member may open (RoleController::viewAdmin(), which
 * asks it after the tab checks and before any tab is loaded past them). The tab strip
 * (role/show-admin, $isEditorHere) hides the same tabs from a viewer; this is what refuses them.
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
        return in_array($tab, self::FOR_VIEWERS, true) || $user->isEditor($subdomain);
    }
}
