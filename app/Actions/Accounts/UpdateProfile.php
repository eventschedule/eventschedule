<?php

namespace App\Actions\Accounts;

use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Services\Dashboard\SetupGuide;
use App\Services\Mail\InstallMail;
use App\Services\Storage\StoredFiles;
use Illuminate\Support\Str;

/**
 * A person saves their profile on the settings page (ProfileController::update(), the only door;
 * the request's half is ProfileUpdateRequest::toInput()). The door refuses the demo account and
 * words the answer; this keeps a default schedule only when the person edits it, stores the
 * fields (a new email address needs verifying again), sets the suggestions switch, stores the
 * picture and writes the audit row.
 *
 * A picture of a type the settings page does not take is refused AFTER the fields are saved, with
 * no audit row, as it always was: the form's other changes are kept.
 */
final class UpdateProfile
{
    public function handle(UpdateProfileInput $input): ?UpdateProfileRefused
    {
        $user = $input->user;
        $validated = $input->fields;

        // Validate default_role_id - user must be editor of the selected role
        if (! empty($validated['default_role_id'])) {
            $role = Role::where('id', $validated['default_role_id'])->where('is_deleted', false)->first();
            if (! $role || ! $user->isEditor($role->subdomain)) {
                unset($validated['default_role_id']);
            }
        }

        $user->fill($validated);

        $newAddress = $user->isDirty('email');
        if ($newAddress) {
            $user->email_verified_at = null;
        }

        $user->save();

        // On hosted the account's observer mails the link; off hosted it was asked for and never sent.
        if ($newAddress && ! config('app.hosted') && InstallMail::sends()) {
            $user->sendEmailVerificationNotification();
        }

        // The "Suggestions" toggle. Read only when the form posted it (other forms post to this
        // action without it), and written through the switch's one writer, which is what marks
        // a guide that went live in the meantime as already celebrated. Here, before the photo
        // upload below, which can return early.
        if ($input->showSuggestions !== null) {
            SetupGuide::suggest($user, $input->showSuggestions, $input->visit);
        }

        if ($input->profileImage) {
            $file = $input->profileImage;

            // Validate file extension and MIME type
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
                return new UpdateProfileRefused(UpdateProfileRefused::INVALID_PROFILE_IMAGE);
            }

            StoredFiles::delete($user->getAttributes()['profile_image_url'] ?? null);

            $filename = strtolower('profile_'.Str::random(32).'.'.$extension);
            StoredFiles::store($file, $filename);

            $user->profile_image_url = $filename;
            $user->save();
        }

        AuditService::log(AuditService::PROFILE_UPDATE, $user->id, 'User', $user->id);

        return null;
    }
}
