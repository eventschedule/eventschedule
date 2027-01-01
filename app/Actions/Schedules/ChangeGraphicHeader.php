<?php

namespace App\Actions\Schedules;

use App\Models\Role;
use App\Services\Graphics\GraphicLink;
use App\Services\Storage\StoredFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * The picture across the top of a schedule's Events graphic: a new one in place of the last, or
 * none. The door has decided the caller may edit the schedule and that the file is a picture.
 */
final class ChangeGraphicHeader
{
    /** The stored file's name, or null when the picture was taken off. */
    public function handle(Role $role, ?UploadedFile $file): ?string
    {
        $settings = $role->graphic_settings ?? [];
        $had = ! empty($settings['header_image_url']);

        if ($had) {
            StoredFiles::delete($settings['header_image_url']);
        }

        if (! $file && ! $had) {
            return null;
        }

        $filename = null;

        if ($file) {
            $filename = strtolower('graphic_header_'.Str::random(32).'.'.$file->getClientOriginalExtension());
            StoredFiles::store($file, $filename);
            $settings['header_image_url'] = $filename;
            // A new picture is there to be shown, whatever "None" had put away.
            unset($settings['header_hidden']);
        } else {
            unset($settings['header_image_url']);
        }

        $role->graphic_settings = $settings;
        $role->save();
        GraphicLink::redraw($role);

        return $filename;
    }
}
