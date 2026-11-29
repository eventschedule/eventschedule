<?php

namespace App\Http\Controllers\Traits;

use App\Models\Event;
use App\Services\EventLifecycleService;

/**
 * Deleting an event row, shared by deleting one by hand (EventController::delete()) and taking back
 * an import (EventImportController::importUndo()), which were one EventController until
 * docs/REFACTOR_PLAN.md S2.8 split it. Moved verbatim.
 */
trait DeletesEventRecords
{
    /**
     * Delete an event nobody holds a ticket or booking for (EventLifecycleService::delete(): the
     * audit row, its boosts stopped, the webhook, then the row). The caller has already decided
     * this event may go.
     */
    private function deleteEventRecord(Event $event, $user): void
    {
        app(EventLifecycleService::class)->delete($event, $user->id);
    }
}
