<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Models\Role;

/** What WriteSchedule wrote, for what follows the commit and for the page the save lands on. */
final readonly class WrittenSchedule
{
    /**
     * @param  Role  $role  the schedule as it is stored now, which is not the instance the save was given
     * @param  array<int, array{term: string, before: array{translation: ?string}|null, after: array{translation: ?string}|null}>  $glossaryChanges
     * @param  array<string, mixed>|null  $gallery  what GalleryUtils::sync() answered
     * @param  array<string, mixed>  $galleryPanel  what the page is told of its first photos
     */
    public function __construct(
        public Role $role,
        public array $glossaryChanges,
        public int $renamedEventCount,
        public bool $sourcesSubmitted,
        public ?array $gallery,
        public array $galleryPanel,
        public bool $venueMapWasOn,
    ) {}
}
