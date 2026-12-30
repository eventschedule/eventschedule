<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Models\Role;

/** An event's save as WriteEvent stored it, and what OutsideTheSave has to know of how it was before. */
final readonly class WrittenEvent
{
    /**
     * @param  list<Role>  $roles  the schedules the save put the event on
     * @param  array<string, int>  $memberKeyMap  posted performer key => the schedule id it became
     * @param  array  $changes  what a ticket holder would be told changed (EventChangeNotifier), empty for nothing
     */
    public function __construct(
        public Event $event,
        public array $roles,
        public array $memberKeyMap,
        public bool $isNew,
        public bool $wasDraft,
        public bool $wasUnpublished,
        public array $changes,
    ) {}
}
