<?php

namespace App\View\Schedules;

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
}
