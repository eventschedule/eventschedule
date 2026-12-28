<?php

namespace App\Actions\Accounts;

use App\Models\User;
use App\Services\Dashboard\SetupGuideVisit;
use Illuminate\Http\UploadedFile;

/**
 * What UpdateProfile is asked to store, as ProfileUpdateRequest::toInput() read the settings
 * page's profile form.
 */
final readonly class UpdateProfileInput
{
    public function __construct(
        public User $user,
        /** the validated fields as the account takes them; a key that is absent is left alone */
        public array $fields,
        /** the suggestions switch, or null when the form did not post it */
        public ?bool $showSuggestions,
        /** the uploaded picture, or null */
        public ?UploadedFile $profileImage,
        /** where the switch was turned: turning it back on asks what the setup guide says */
        public SetupGuideVisit $visit = new SetupGuideVisit,
    ) {}
}
