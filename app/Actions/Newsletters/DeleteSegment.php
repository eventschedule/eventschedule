<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterSegment;

/** Deletes a newsletter segment, a schedule's or the platform's, unless a newsletter still to go out uses it. */
final class DeleteSegment
{
    /** @return bool false when it is in use, and is kept */
    public function handle(NewsletterSegment $segment): bool
    {
        $inUse = Newsletter::query()
            ->when($segment->role_id, fn ($q) => $q->where('role_id', $segment->role_id), fn ($q) => $q->admin())
            ->whereIn('status', ['draft', 'scheduled'])
            ->whereJsonContains('segment_ids', $segment->id)
            ->exists();

        if ($inUse) {
            return false;
        }

        $segment->delete();

        return true;
    }
}
