<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Utils\UrlUtils;

/**
 * The "Remove from schedule" of a curator's own calendar: the address that takes an event the curator
 * only lists off its list (EventListingController::uncurate()), or null where the button is not offered.
 * An event the curator made is its own, and is edited, cancelled or deleted instead.
 */
final class RemoveFromSchedule
{
    /**
     * @param  int[]  $manages  The schedules this person may edit on, the plan included.
     * @param  bool  $canEdit  Stands in for "whose is it" on an event from before creator_role_id.
     */
    public static function url(Event $event, ?Role $role, array $manages, bool $canEdit): ?string
    {
        if (! $role?->isCurator() || ! in_array($role->id, $manages)) {
            return null;
        }

        $own = $event->creator_role_id ? (int) $event->creator_role_id === (int) $role->id : $canEdit;

        return $own ? null : route_path('event.uncurate', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]);
    }
}
