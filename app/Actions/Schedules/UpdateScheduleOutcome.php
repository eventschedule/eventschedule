<?php

namespace App\Actions\Schedules;

use App\Models\Role;

/**
 * A schedule save that went through: what the page it lands on is told ($with, in the order the
 * save gave it), the one message that answers the save ($flashKey, $flashMessage: the success
 * line, or what the member still has to act on in its place), and what a step asked to flash on
 * the way ($notices, in order). The web door words none of it: the messages are already the ones
 * the page shows.
 */
final readonly class UpdateScheduleOutcome
{
    /**
     * @param  array<string, mixed>  $with
     * @param  list<array{0: string, 1: mixed}>  $notices
     */
    public function __construct(
        public Role $role,
        public array $with,
        public string $flashKey,
        public mixed $flashMessage,
        public array $notices = [],
    ) {}
}
