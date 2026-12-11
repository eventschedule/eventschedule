<?php

namespace App\Services\Backups;

use App\Services\Schedules\ScheduleTypeLabel;
use Carbon\Carbon;

/**
 * An uploaded backup before anything is restored from it: whether it is a file this install can
 * read, and what it holds, for the confirmation page (BackupController).
 */
final class BackupValidator
{
    private const MAX_SCHEDULES = 50;

    public function validateBackupJson(array $data): array
    {
        $errors = [];

        if (! isset($data['meta']) || ! isset($data['schedules'])) {
            return ['Invalid backup file structure.'];
        }

        $meta = $data['meta'];
        if (! isset($meta['version']) || ! in_array($meta['version'], ['1.0'])) {
            $errors[] = 'Unsupported backup version.';
        }

        if (! is_array($data['schedules']) || empty($data['schedules'])) {
            $errors[] = 'No schedules found in backup.';
        }

        if (count($data['schedules']) > self::MAX_SCHEDULES) {
            $errors[] = 'Too many schedules in backup (max '.self::MAX_SCHEDULES.').';
        }

        foreach ($data['schedules'] as $i => $schedule) {
            if (! isset($schedule['role']) || ! is_array($schedule['role'])) {
                $errors[] = 'Schedule #'.($i + 1).' is missing role data.';

                continue;
            }
            if (empty($schedule['role']['name'])) {
                $errors[] = 'Schedule #'.($i + 1).' is missing a name.';
            }
            if (empty($schedule['role']['type']) || ! in_array($schedule['role']['type'], ['talent', 'venue', 'curator'])) {
                $errors[] = 'Schedule #'.($i + 1).' has an invalid type.';
            }
        }

        return $errors;
    }

    public function getImportPreview(array $data): array
    {
        $preview = [];
        foreach ($data['schedules'] as $schedule) {
            $role = $schedule['role'] ?? [];
            $events = $schedule['events'] ?? [];

            $ticketCount = 0;
            $salesCount = 0;
            $dates = [];

            foreach ($events as $event) {
                $ticketCount += count($event['tickets'] ?? []);
                $salesCount += count($event['sales'] ?? []);
                if (! empty($event['starts_at'])) {
                    $dates[] = $event['starts_at'];
                }
            }

            sort($dates);
            $dateRange = '';
            if (! empty($dates)) {
                $first = Carbon::parse($dates[0])->format('M Y');
                $last = Carbon::parse(end($dates))->format('M Y');
                $dateRange = $first === $last ? $first : $first.' - '.$last;
            }

            $preview[] = [
                'subdomain' => $role['subdomain'] ?? 'unknown',
                'name' => $role['name'] ?? __('messages.unknown'),
                'type' => $role['type'] ?? 'talent',
                'type_label' => ScheduleTypeLabel::for($role['type'] ?? 'talent'),
                'events' => count($events),
                'tickets' => $ticketCount,
                'sales' => $salesCount,
                'newsletters' => count($schedule['newsletters'] ?? []),
                'date_range' => $dateRange,
            ];
        }

        return $preview;
    }
}
