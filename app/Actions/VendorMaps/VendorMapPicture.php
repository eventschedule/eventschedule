<?php

namespace App\Actions\VendorMaps;

/** What a save of the designer says about the picture behind the drawing. */
final readonly class VendorMapPicture
{
    public function __construct(
        /** One of an AI draft's photos, to be kept: "{draft}:{index}", the draft's id encoded. */
        public ?string $fromDraft = null,
        public bool $clear = false,
        /** Under the shoppers' map too. Null is a save that says nothing about it. */
        public ?bool $public = null,
    ) {}
}
