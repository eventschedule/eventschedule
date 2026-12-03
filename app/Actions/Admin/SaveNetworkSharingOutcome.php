<?php

namespace App\Actions\Admin;

use Illuminate\Support\Collection;

/**
 * What saving the network card did, for the door to word: whether sharing was and is on, the
 * address saved, where the install stood with the network before and after, and the schedules
 * listed.
 */
final readonly class SaveNetworkSharingOutcome
{
    public function __construct(
        public bool $wasEnabled,
        public bool $nowEnabled,
        public string $newEmail,
        public string $statusBefore,
        public string $statusAfter,
        public Collection $listed,
    ) {}
}
