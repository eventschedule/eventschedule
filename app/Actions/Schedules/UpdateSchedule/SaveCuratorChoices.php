<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Queries\Schedules\ListingTargets;

/**
 * A step of UpdateSchedule: who may list the schedule without asking (the approved schedules) and
 * the curators its new events go to by default, each only from a page that showed it.
 */
final class SaveCuratorChoices
{
    public function handle(UpdateScheduleInput $input, Role $role, $storedCuratorIds): void
    {
        // Gated on the sentinel, not on the values: role/edit.blade.php renders this list only for
        // a non-talent schedule, so an unconditional write nulled the column on every talent save.
        // A claim pre-approves the schedules already listing the act (AccountClaims::preserveExistingListers)
        // and the act's first visit to their own settings page used to throw that away silently.
        if ($input->approvedSubdomainsSubmitted) {
            $approvedSubdomains = array_filter(array_map('trim', $input->approvedSubdomains));
            $role->approved_subdomains = ! empty($approvedSubdomains) ? array_values($approvedSubdomains) : null;
        }

        // Handle default curator schedules
        if ($input->defaultCuratorIdsSent && ! $role->isCurator()) {
            $curatorIds = array_filter(array_map('intval', $input->defaultCuratorIds));
            $allowedCuratorIds = (new ListingTargets($input->user))->allCurators()->pluck('id')->toArray();
            // The picker lists the curators of whoever is saving, so their save decides those and
            // no others: a curator another member chose was never on this page, and its absence
            // from the post used to take it off the schedule. Kept only while some OTHER member
            // can still manage it, though: a curator nobody on the schedule can reach any more
            // (unfollowed, or no longer taking requests) is on nobody's page, so nobody could
            // ever untick it, and every new event would go on being sent there.
            // "Member" here is one who can open this form (an owner or an admin, as edit() and
            // update() ask): someone with view access never sees the picker. And they are only
            // asked about when the schedule holds a curator that is not the saver's own.
            $notOnThisPage = array_diff(array_map('intval', $storedCuratorIds ?? []), $allowedCuratorIds);
            $othersCuratorIds = $notOnThisPage ? $role->members()
                ->wherePivotIn('level', ['owner', 'admin'])
                ->where('users.id', '!=', $input->user->id)
                ->get()
                ->flatMap(fn ($member) => (new ListingTargets($member))->allCurators()->pluck('id'))
                ->map(fn ($id) => (int) $id)
                ->all() : [];
            $validCuratorIds = array_values(array_intersect($notOnThisPage, $othersCuratorIds));
            foreach ($curatorIds as $curatorId) {
                if (in_array($curatorId, $allowedCuratorIds) && ! in_array($curatorId, $validCuratorIds)) {
                    $validCuratorIds[] = $curatorId;
                }
            }
            $role->default_curator_ids = ! empty($validCuratorIds) ? $validCuratorIds : null;
        }
    }
}
