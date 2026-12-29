<?php

namespace App\Actions\Backups;

use App\Models\BackupJob;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The row the settings page watches while a backup is written, one is brought back, or everything the
 * account holds about its person is gathered. One of a kind runs at a time for each person; the door
 * starts the job itself, after this has let go of the lock (an import runs inside the request).
 */
final class OpenBackupJob
{
    /**
     * @param  array<string, mixed>  $with  what the job reads: role_ids, include_images, file_path
     * @param  CarbonInterface|null  $since  one opened before this no longer stands in the way
     * @return BackupJob|null null when one of this kind is running already
     */
    public function handle(User $user, string $type, array $with = [], ?CarbonInterface $since = null): ?BackupJob
    {
        return DB::transaction(function () use ($user, $type, $with, $since): ?BackupJob {
            // Two presses at once each found nothing running, and the same backup was brought back twice.
            User::whereKey($user->id)->lockForUpdate()->value('id');

            if (BackupJob::runningFor($user->id, $type)->when($since, fn ($query) => $query->where('created_at', '>', $since))->exists()) {
                return null;
            }

            return BackupJob::create(['user_id' => $user->id, 'type' => $type, 'status' => 'pending'] + $with);
        });
    }
}
