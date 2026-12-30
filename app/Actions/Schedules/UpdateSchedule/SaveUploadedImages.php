<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\ScheduleForm;
use App\Models\Role;
use App\Services\Storage\StoredFiles;
use Illuminate\Support\Str;

/**
 * A step of UpdateSchedule: the profile image, header and background uploaded with the form, stored
 * on the schedule's disk. In two parts: whether one of them refuses the save, asked before anything
 * is written, and the storing.
 */
final class SaveUploadedImages
{
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /**
     * The error that refuses the save, or null: a type the form request's image rule lets through
     * and this app does not store.
     */
    public function refusal(ScheduleForm $request, Role $role): ?array
    {
        foreach ($this->uploads($request, $role) as [$input]) {
            $file = $request->file($input);

            if (! in_array($this->extension($request, $input), self::EXTENSIONS) || ! in_array($file->getMimeType(), self::MIME_TYPES)) {
                return [$input => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp'];
            }
        }

        return null;
    }

    public function handle(ScheduleForm $request, Role $role): void
    {
        foreach ($this->uploads($request, $role) as [$input, $column, $prefix]) {
            StoredFiles::delete($role->getAttributes()[$column] ?? null);

            $filename = strtolower($prefix.'_'.Str::random(32).'.'.$this->extension($request, $input));
            StoredFiles::store($request->file($input), $filename);

            $role->{$column} = $filename;

            $role->save();
        }

        if ($role->background == 'image' && $request->background_image) {
            $role->background_image = $request->background_image;
            $role->save();
        }
    }

    /**
     * The pictures this save uploads, as [field, column, prefix of the stored name]. A background
     * counts only for a picture background with none chosen from the list, so it is asked once the
     * schedule is filled.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function uploads(ScheduleForm $request, Role $role): array
    {
        return array_values(array_filter([
            ['profile_image', 'profile_image_url', 'profile'],
            ['header_image_url', 'header_image_url', 'header'],
            $role->background == 'image' && ! $request->background_image ? ['background_image_url', 'background_image_url', 'background'] : null,
        ], fn ($upload) => $upload && $request->hasFile($upload[0])));
    }

    private function extension(ScheduleForm $request, string $input): string
    {
        return strtolower($request->file($input)->getClientOriginalExtension());
    }
}
