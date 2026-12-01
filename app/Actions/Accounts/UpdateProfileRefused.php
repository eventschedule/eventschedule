<?php

namespace App\Actions\Accounts;

/**
 * Why UpdateProfile stopped before the picture: the fields are saved by then. The door words it
 * as an error on the picture field.
 */
final readonly class UpdateProfileRefused
{
    /** The picture's name or content is not one of jpg, jpeg, png, gif, webp. */
    public const INVALID_PROFILE_IMAGE = 'invalid_profile_image';

    public function __construct(public string $code) {}
}
