<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Graphics\EventTextGenerator;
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
            'add_new' => __('messages.graphic_choose_add_new'),
            'no_flyer' => __('messages.graphic_choose_no_flyer'),
            'help_only' => __('messages.graphic_choose_help_only'),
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

    /**
     * The variables offered under a field of the header's or the footer's, each as what it writes
     * today: nobody knows a code by its name, and in Hebrew one reads backwards. The dates of the
     * first and the last event hang on the events chosen, so they come later (GraphicHeaderController::logos()).
     *
     * @return array<int, array{token: string, label: string, value: string}>
     */
    public static function tokens(Role $role): array
    {
        // Day before month, but for a schedule in the country that writes it the other way around.
        $today = strtolower((string) $role->country_code) === 'us' ? '{month_pad}/{day_pad}' : '{day_pad}/{month_pad}';
        $words = [
            $today => 'today', '{day_name}' => 'day', '{month_name}' => 'month', '{year}' => 'year',
            '{first_event_date}' => 'first', '{last_event_date}' => 'last', '{schedule_name}' => 'schedule',
        ];

        return array_map(fn (string $token, string $word) => [
            'token' => $token,
            'label' => __('messages.graphic_token_'.$word),
            'value' => in_array($word, ['first', 'last', 'schedule'], true) ? '' : (string) rescue(fn () => EventTextGenerator::parseScheduleVariables($role, $token), '', false),
        ], array_keys($words), $words);
    }

    private static function headerTag(Role $role): array
    {
        return [
            'dir' => content_dir($role),
            'accent' => HeaderDesign::color($role->accent_color),
            'tokens' => self::tokens($role),
            'limits' => ['pictures' => HeaderDesign::MOST_PICTURES, 'texts' => HeaderDesign::MOST_TEXTS, 'strips' => HeaderDesign::MOST_STRIPS, 'length' => HeaderDesign::TEXT_LENGTH],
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
        $own = [
            'edit', 'title', 'undo', 'leave', 'done', 'discard_ask', 'drag', 'touch', 'shortcuts', 'keys',
            'add', 'add_text', 'add_pictures', 'add_strip', 'add_all', 'adding', 'full_texts', 'full_pictures', 'full_strips', 'clear',
            'logos', 'logo_on', 'missing', 'no_logos', 'logos_failed',
            'selected', 'itself', 'color', 'height', 'background', 'background_help', 'remove',
            'sample', 'mark', 'stars', 'second_color', 'band', 'band_width', 'faint', 'lettering',
            'strip', 'strip_width', 'strip_height', 'ends', 'ends_round', 'ends_square',
            'round', 'ring', 'inside', 'fill', 'same_all',
            'exact', 'across', 'down', 'size', 'center_across', 'center_down', 'space_out', 'front', 'back',
        ];

        return array_combine($own, array_map(fn (string $word) => __('messages.graphic_header_'.$word), $own)) + [
            'picture' => __('messages.graphic_header_item'),
            'keep' => __('messages.keep_editing'),
            'discard' => __('messages.graphic_discard'),
            'replace' => __('messages.graphic_replace'),
            'choose' => __('messages.graphic_choose_image'),
            'none' => __('messages.graphic_none'),
            'text' => __('messages.text'),
            'text_color' => __('messages.text_color'),
            'poster' => __('messages.graphic_date_style_poster'),
            'plain' => __('messages.graphic_date_style_plain'),
            'again' => __('messages.try_again'),
            'failed' => __('messages.something_went_wrong'),
        ];
    }
}
