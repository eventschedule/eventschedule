<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\Role;
use App\Models\User;

/**
 * A newsletter put on the clock, from either door. $role is null for a platform newsletter.
 *
 * $typed is what the dialog posted (scheduled_at, and repeat where $offersRepeat), validated
 * by the Action at the point the doors validated it. $singleSendZone is the clock a single send
 * is typed in (the person's own, else the schedule's); a repeat is always read on the
 * schedule's (Newsletter::zoneOf()). $checks is the order of NewsletterSendGates the door asks:
 * the owner's Schedule asks the audience gates before the status, the platform's the status
 * alone. $offersRepeat is the owner's door: the platform's has no repeat and never writes one.
 */
final readonly class ScheduleNewsletterInput
{
    /**
     * @param  array<string, mixed>  $typed
     * @param  list<string>  $checks
     */
    public function __construct(
        public Newsletter $newsletter,
        public ?Role $role,
        public User $user,
        public array $typed,
        public string $singleSendZone,
        public array $checks,
        public bool $offersRepeat,
    ) {}
}
