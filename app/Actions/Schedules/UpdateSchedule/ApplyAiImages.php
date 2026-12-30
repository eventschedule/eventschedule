<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\ScheduleForm;
use App\Models\Role;
use App\Services\Ai\AiImageIssuance;
use App\Services\Storage\PendingFiles;

/** A step of UpdateSchedule: the pictures the AI generator made for this schedule, put on it when the form chose them; its own save writes them. */
final class ApplyAiImages
{
    /**
     * @return array{0: bool, 1: list<string>} whether one was refused, and the names it took, whose
     *                                         records are used up once the schedule holds them
     *                                         (AiImageIssuance::consume()): a save that fails can be posted again
     */
    public function handle(ScheduleForm $request, Role $role, PendingFiles $files): array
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

        foreach (array_filter($aiImages) as $slot => $filename) {
            $column = $slot.'_image_url';
            $files->replace($role->getAttributes()[$column] ?? null);
            $role->{$column} = $filename;

            if ($slot === 'background') {
                $role->background = 'image';
                $role->background_image = null;
            }
        }

        return [$aiImageRejected, array_values(array_filter($aiImages))];
    }
}
