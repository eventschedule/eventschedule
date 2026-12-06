<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Ticketing\TicketPresets;

/** A step of UpdateSchedule: the schedule's ticket presets and the team switch, right after its own save. */
final class SaveTicketPresets
{
    public function handle(UpdateScheduleInput $input, Role $role): void
    {
        // Tickets > Ticket presets, right after the schedule's own save and before the image
        // checks below can return early. Only from a page that showed the list, and only by whoever
        // may change it (the owner, or an editor while the team does not pick from presets); the
        // switch is the owner's alone and is offered where a schedule can have a team.
        if ($input->ticketPresets !== null && TicketPresets::mayEdit($input->user, $role)) {
            TicketPresets::saveFromSchedule(
                $role,
                $input->ticketPresets,
                // What the page showed. None posted (a page opened with no presets, or one from before
                // the list was sent) removes nothing.
                $input->ticketPresetsSeen,
                $input->ticketPresetsDefaultSeen,
            );

            if ($input->isOwner && TicketPresets::teamSwitchOffered($role)) {
                TicketPresets::setTeamUsesPresets($role, $input->ticketPresetsTeam && TicketPresets::for($role)->isNotEmpty());
            } elseif ($input->isOwner && ! $input->ticketPresetsTeam && TicketPresets::teamUsesPresets($role)) {
                // A plan that no longer offers the switch (a hosted downgrade) still lets the owner
                // turn it off; never on.
                TicketPresets::setTeamUsesPresets($role, false);
            }
        }
    }
}
