<?php

namespace App\Actions\Participants;

use App\Models\ParticipantBookingItem;

/** A file's or a link's label, and whether viewers may see it. A photo has neither to change. */
final class UpdateBookingItem
{
    /** Null leaves that one as it is. */
    public function handle(ParticipantBookingItem $item, ?string $label, ?bool $viewersCanSee): void
    {
        if ($item->isPhoto()) {
            return;
        }

        $item->update(array_filter(['label' => $label, 'viewers_can_see' => $viewersCanSee], fn ($value) => $value !== null));
    }
}
