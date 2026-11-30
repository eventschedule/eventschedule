<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Models\Role;
use Illuminate\Support\Facades\Cache;

/**
 * A step of UpdateSchedule: after a rename, the custom domain's cached row forgotten, so the domain routes to the new name.
 */
final class ForgetRenamedDomain
{
    public function handle(Role $role, $storedSubdomain, $oldCustomDomainHost): void
    {
        // ResolveCustomDomain keeps a custom host's row for ten minutes, subdomain included, and
        // the custom domain block below forgets it only when the host or the mode changes. After a
        // rename (the field is shown in Direct mode when the subdomain is the main address), the
        // domain would route to the old name: a 404, or the schedule of whoever claims it next.
        // After the save, so a request in between cannot cache the old row again.
        if ($role->subdomain !== $storedSubdomain) {
            foreach (array_unique(array_filter([$oldCustomDomainHost, $role->custom_domain_host])) as $host) {
                Cache::forget("custom_domain:{$host}");
            }
        }
    }
}
