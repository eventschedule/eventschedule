<?php

namespace App\Actions\Participants;

use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Participants\ParticipantFiles;
use Illuminate\Support\Facades\DB;

/** Takes a file, a photo or a link away. The bytes go once the row's delete is certain. */
final class RemoveBookingItem
{
    public function handle(Role $schedule, ParticipantBookingItem $item, int $byUserId): void
    {
        $item->delete();
        DB::afterCommit(fn () => ParticipantFiles::deleteItems([$item]));

        if (! $item->isLink()) {
            AuditService::log(AuditService::PARTICIPANT_FILE_REMOVE, $byUserId, 'Role', $schedule->id, null, null,
                $item->booking->name.': '.($item->label ?: $item->original_name));
        }
    }
}
