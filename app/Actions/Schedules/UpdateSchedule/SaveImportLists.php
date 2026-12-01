<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Outbound\SafeFetch;

/**
 * A step of UpdateSchedule: the addresses and cities the schedule imports events from, each address
 * one that is safe to fetch. Answers the error that refuses the save, or null.
 */
final class SaveImportLists
{
    public function handle(UpdateScheduleInput $input, Role $role): ?array
    {
        // The marker says both lists were on the page: with every row removed nothing else is
        // posted, and the last address or city could not be taken off.
        if ($input->importListsSent) {
            $importConfig = $role->import_config;
            $importUrls = array_map('strtolower', array_filter(array_map('trim', $input->importUrls)));
            foreach ($importUrls as $importUrl) {
                if (! SafeFetch::isUrlSafe($importUrl)) {
                    return ['import_urls' => __('messages.invalid_url')];
                }
            }
            $importConfig['urls'] = $importUrls;
            $importConfig['cities'] = array_map('strtolower', array_filter(array_map('trim', $input->importCities)));
            $role->import_config = $importConfig;
        }

        return null;
    }
}
