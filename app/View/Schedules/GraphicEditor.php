<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Graphics\HeaderDesign;

/**
 * What the Events graphic page's own components (resources/js/pages/graphic/*.vue) are handed
 * through the page's data island: their words. Nothing the server prints is inside a template
 * they compile.
 */
final class GraphicEditor
{
    /** "Choose the events" (GraphicPosters.vue). */
    public static function posterWords(): array
    {
        return [
            'title' => __('messages.graphic_choose_events'),
            'count' => __('messages.graphic_choose_count'),
            'loading' => __('messages.loading'),
            'failed' => __('messages.graphic_choose_failed'),
            'again' => __('messages.try_again'),
            'empty' => __('messages.graphic_choose_none'),
            'series' => __('messages.recurring'),
            'no_room' => __('messages.graphic_choose_no_room'),
            'capped' => __('messages.graphic_choose_capped'),
            'over' => __('messages.graphic_choose_over'),
            'all' => __('messages.select_all'),
            'clear' => __('messages.graphic_choose_clear'),
            'help' => __('messages.graphic_choose_help'),
        ];
    }

    /** "Build it here" (GraphicHeader.vue): the design a new one starts from, and what its tag is given. */
    public static function header(Role $role): array
    {
        return [
            'start' => HeaderDesign::start($role),
            'tag' => self::headerTag($role),
        ];
    }

    private static function headerTag(Role $role): array
    {
        return [
            'dir' => content_dir($role),
            'tokens' => ['{date_dmy}', '{day_pad}', '{month_pad}', '{day_name}', '{month_name}', '{year}', '{first_event_date}', '{last_event_date}', '{schedule_name}'],
            'limits' => ['pictures' => HeaderDesign::MOST_PICTURES, 'texts' => HeaderDesign::MOST_TEXTS, 'length' => HeaderDesign::TEXT_LENGTH],
            'urls' => [
                'draw' => route('event.graphic_header_draw', ['subdomain' => $role->subdomain]),
                'logos' => route('event.graphic_header_logos', ['subdomain' => $role->subdomain]),
                'pictures' => route('event.graphic_header_pictures', ['subdomain' => $role->subdomain]),
            ],
            'words' => self::headerWords(),
        ];
    }

    private static function headerWords(): array
    {
        $own = ['edit', 'title', 'undo', 'discard_ask', 'keys', 'add_text', 'add_pictures', 'logos', 'color', 'height', 'background', 'background_help', 'selected', 'pick', 'empty', 'stars', 'second_color', 'band', 'band_width', 'faint', 'lettering', 'round', 'ring', 'across', 'down', 'size', 'center_across', 'center_down', 'space_out', 'front', 'back'];

        return array_combine($own, array_map(fn (string $word) => __('messages.graphic_header_'.$word), $own)) + [
            'picture' => __('messages.graphic_header_item'),
            'cancel' => __('messages.cancel'),
            'done' => __('messages.done'),
            'keep' => __('messages.keep_editing'),
            'discard' => __('messages.graphic_discard'),
            'add' => __('messages.add'),
            'uploading' => __('messages.uploading'),
            'header' => __('messages.graphic_banner'),
            'replace' => __('messages.graphic_replace'),
            'choose' => __('messages.graphic_choose_image'),
            'remove' => __('messages.remove'),
            'nothing' => __('messages.graphic_none'),
            'none' => __('messages.graphic_none'),
            'text' => __('messages.text'),
            'text_color' => __('messages.text_color'),
            'insert' => __('messages.graphic_insert'),
            'poster' => __('messages.graphic_date_style_poster'),
            'plain' => __('messages.graphic_date_style_plain'),
            'failed' => __('messages.something_went_wrong'),
        ];
    }
}
