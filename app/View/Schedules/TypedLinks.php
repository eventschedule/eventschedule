<?php

namespace App\View\Schedules;

use App\Models\Role;

/**
 * The schedule whose links the schedule form draws (Page content in role/edit.blade.php): the saved one, or, after a
 * refused save, the same schedule holding the links that were posted, so that the rows are what the next Save
 * sends: a link just added is among them, and one just removed is not. A copy, never saved: the rest of the page goes
 * on reading the schedule itself.
 */
final class TypedLinks
{
    public static function on(Role $role): Role
    {
        $typed = array_filter(['social_links' => old('social_links'), 'youtube_links' => old('youtube_links')], 'is_string');

        return $typed ? (clone $role)->forceFill($typed) : $role;
    }
}
