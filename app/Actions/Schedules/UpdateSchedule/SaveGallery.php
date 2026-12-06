<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Media\GalleryUtils;

/**
 * A step of UpdateSchedule: the schedule's own gallery, the photos this form uploaded as drafts
 * committed in the order it posted and the ones it no longer lists removed. Answers what
 * GalleryUtils::sync() answered, or null when the form did not send the gallery.
 */
final class SaveGallery
{
    public function handle(UpdateScheduleInput $input, Role $role): ?array
    {
        // The schedule's own gallery (GalleryUtils::sync()): the photos this form uploaded as
        // drafts are committed in the order it posted, and the ones it no longer lists removed.
        $gallery = $input->galleryImagesSent
            ? GalleryUtils::sync($role, null, $input->galleryImages, $input->galleryDraftToken, $input->user, $input->galleryKnownIds)
            : null;

        return $gallery;
    }
}
