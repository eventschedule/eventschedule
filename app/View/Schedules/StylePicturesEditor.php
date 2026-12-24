<?php

namespace App\View\Schedules;

/**
 * What the schedule form says about the pictures of its Style tab (role/edit.blade.php,
 * resources/js/pages/role-edit/style-pictures.js): a file that is too large, a logo that is not a square, a background too
 * small or too tall for a wide window, the question before a stored picture is deleted, and that it could not be.
 */
final class StylePicturesEditor
{
    /** @return array{t: array<string, string>} */
    public function setup(): array
    {
        return [
            't' => [
                'image_size_warning_u' => __('messages.image_size_warning'),
                'image_not_square_u' => __('messages.image_not_square'),
                'background_too_narrow_u' => __('messages.background_too_narrow'),
                'background_portrait_u' => __('messages.background_portrait'),
                'are_you_sure_u' => __('messages.are_you_sure'),
                'failed_to_delete_image' => __('messages.failed_to_delete_image'),
            ],
        ];
    }
}
