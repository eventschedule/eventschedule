<?php

namespace App\Actions\Events;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Events\LinkRights;
use Illuminate\Support\Facades\DB;

/**
 * The event's own people give a schedule the event is on the rights its link was made without
 * (App\Services\Events\LinkRights): nobody ran that schedule when the event was put on it, somebody
 * does now. Who may ask is the door's question (EventRights::runsEvent()).
 */
final class GiveEventRights
{
    /** @return Role|null the schedule that has them now; null where there was nothing to give */
    public function handle(Event $event, int $scheduleId, User $by): ?Role
    {
        $schedule = LinkRights::withheldSchedules($event)->firstWhere('id', $scheduleId);

        if (! $schedule) {
            return null;
        }

        DB::table('event_role')->where('event_id', $event->id)->where('role_id', $schedule->id)
            ->update(['gives_rights' => LinkRights::AGREED]);

        AuditService::log(AuditService::EVENT_GIVE_RIGHTS, $by->id, 'Event', $event->id, null, ['schedule_id' => $schedule->id], $event->name);

        return $schedule;
    }
}
