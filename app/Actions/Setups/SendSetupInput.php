<?php

namespace App\Actions\Setups;

use Illuminate\Http\UploadedFile;

/** What a visitor sent from the box: their words, their pictures and where to write to. */
final readonly class SendSetupInput
{
    /** @param  list<UploadedFile>  $pictures  each asked of SetupUploads::areFine() first */
    public function __construct(
        public string $email,
        public string $words,
        public array $pictures,
        public string $door,
        public string $language,
        public ?string $timezone,
        public ?string $address,
    ) {}
}
