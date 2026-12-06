<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\ScheduleForm;
use App\Models\Role;
use App\Services\Ai\AiImageIssuance;
use App\Services\Storage\StoredFiles;

/** A step of UpdateSchedule: the pictures the AI generator made for this schedule, put in place when the form chose them. Answers whether one was refused. */
final class ApplyAiImages
{
    public function handle(ScheduleForm $request, Role $role): bool
    {
        // AI-generated images. generateStyle() and generateStyleImage() already wrote the file, and
        // the form posts back its bare name, which is stored and the image it replaces deleted. So
        // it has to be a name this app issued to THIS schedule (AiImageIssuance); any other value
        // is ignored - never stored, and never a reason to delete the current image. The name the
        // column already holds is the same form posted again, and needs nothing.
        $aiImages = [];
        $aiImageRejected = false;
        foreach ([
            'profile' => ['ai_profile_image', 'profile_image', 'profile_image_url'],
            'header' => ['ai_header_image', 'header_image_url', 'header_image_url'],
            'background' => ['ai_background_image', 'background_image_url', 'background_image_url'],
        ] as $slot => [$input, $upload, $column]) {
            $value = $request->input($input);

            if (! $value || $request->hasFile($upload) || $value === ($role->getAttributes()[$column] ?? null)) {
                continue;
            }

            $aiImages[$slot] = AiImageIssuance::accept($slot, $value, $role);
            $aiImageRejected = $aiImageRejected || $aiImages[$slot] === null;
        }

        if (! empty($aiImages['profile'])) {
            StoredFiles::delete($role->getAttributes()['profile_image_url'] ?? null);
            $role->profile_image_url = $aiImages['profile'];

            $role->save();
        }

        if (! empty($aiImages['header'])) {
            StoredFiles::delete($role->getAttributes()['header_image_url'] ?? null);
            $role->header_image_url = $aiImages['header'];

            $role->save();
        }

        if (! empty($aiImages['background'])) {
            StoredFiles::delete($role->getAttributes()['background_image_url'] ?? null);
            $role->background_image_url = $aiImages['background'];
            $role->background = 'image';
            $role->background_image = null;

            $role->save();
        }

        // Used up only now that the schedule holds them, so a save that failed before this point
        // can be posted again (AiImageIssuance::consume()).
        AiImageIssuance::consume(...array_values(array_filter($aiImages)));

        return $aiImageRejected;
    }
}
