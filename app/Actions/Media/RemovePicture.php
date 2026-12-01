<?php

namespace App\Actions\Media;

use App\Services\Storage\StoredFiles;
use Illuminate\Database\Eloquent\Model;

/**
 * The Remove button beside a stored picture: its file is deleted and the column cleared, and the
 * row saved, only when the column is set. Shared by the doors that remove one picture by hand: a
 * schedule's profile, header and background (RoleController::deleteImage()), and meant for an
 * event's flyer and agenda (EventController::deleteImage(), which still carries its own two
 * copies). Each door has decided the caller may edit the row, and maps the picture the page names
 * to its column.
 *
 * Until 2026-12 this was written out once per picture: five copies, the same but for the column.
 */
final class RemovePicture
{
    public function handle(Model $model, string $column): void
    {
        if ($model->{$column}) {
            StoredFiles::forget($model, $column);

            $model->save();
        }
    }
}
