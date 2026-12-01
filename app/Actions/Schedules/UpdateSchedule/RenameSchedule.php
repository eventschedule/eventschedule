<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Schedules\Subdomains;

/**
 * A step of UpdateSchedule: the schedule's new address, cleaned and taken only when it is free.
 * Answers the error that refuses the save, or null.
 */
final class RenameSchedule
{
    public function handle(UpdateScheduleInput $input, Role $role): ?array
    {
        // Only a CHANGE is cleaned, and the outer guard is load-bearing now that cleanSubdomain()
        // applies its reserved list on selfhost too. new_subdomain is rendered on every settings
        // page and posted on every save, so running the list over an ALREADY-STORED reserved value
        // would replace it with a random string - silently renaming a live schedule on a save that
        // never touched the field, breaking every link to it. Grandfathering the stored value is
        // the same call the custom_domain rule in RoleUpdateRequest makes, for the same reason.
        //
        // Compared with the STORED name, not the URL's: the lookup above matches case-blind, so a
        // /Demo-Night/update path would otherwise send an untouched demo-night through
        // cleanSubdomain(), which now rewrites the demo- prefix, and rename the schedule.
        $storedSubdomain = $role->getOriginal('subdomain');

        if ($input->newSubdomain !== null && $input->newSubdomain !== $storedSubdomain) {
            $newSubdomain = Subdomains::cleanSubdomain($input->newSubdomain);
            if ($newSubdomain != $storedSubdomain) {
                if (Role::subdomain($newSubdomain)->first()) {
                    return ['new_subdomain' => __('messages.subdomain_taken')];
                }
                $role->subdomain = $newSubdomain;
            }
        }

        return null;
    }
}
