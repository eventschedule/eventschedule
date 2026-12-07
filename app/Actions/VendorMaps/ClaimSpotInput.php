<?php

namespace App\Actions\VendorMaps;

use App\Models\User;

/** A stall a signed-in vendor asks for: as the door validated it, and perhaps held it since. */
final readonly class ClaimSpotInput
{
    public function __construct(
        public User $user,
        public int $mapId,
        /** The vendor link's, which the organizer may have replaced meanwhile. */
        public string $token,
        public int $spotId,
        /** One of the person's pages, encoded; `new`; or nothing, for one of theirs by that name. */
        public ?string $page,
        /** name, categories, sells, phone, dates (null for every one) and photo_path */
        public array $details,
    ) {}
}
