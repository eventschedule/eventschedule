<?php

namespace App\Actions\Schedules\Guest;

/**
 * What a guest address asks besides its path, read by the door (RoleGuestController::viewGuest()) with
 * the accessor each value always had, for ResolveGuestPage::address(): ?date= and ?id= (the old
 * query forms of the path's date and event id), ?month= and ?year=, whether the address ended in a
 * slash (DetectTrailingSlash), ?schedule= (a sub-schedule) and the query string a redirect keeps.
 * Values are as the request gave them: an array where the visitor sent one.
 */
final readonly class GuestAddressQuery
{
    public function __construct(
        public mixed $date,
        public mixed $id,
        public mixed $month,
        public mixed $year,
        public mixed $trailingSlash,
        public bool $hasSchedule,
        public mixed $schedule,
        public ?string $queryString,
    ) {}
}
