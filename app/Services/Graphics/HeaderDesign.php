<?php

namespace App\Services\Graphics;

use App\Models\Role;
use App\Utils\ColorUtils;

/**
 * A header built on the Events graphic page (graphic_settings.header_design): a color or a picture
 * across the top, with pictures and lines of text on it. Every place and size is a share of the
 * header, so each layout and width draws it alike (HeaderDrawing).
 *
 * 'items' is one list, drawn in its order, so the last stands in front: pictures, lines of text, and
 * strips of color for the others to stand on. This is the one door to a
 * design: what the browser sent, and what is stored, is read through clean(), which knows only
 * these keys and lets a picture be named only when it is on the schedule's own shelf
 * (HeaderPictures).
 */
final class HeaderDesign
{
    public const MOST_PICTURES = 40;

    public const MOST_TEXTS = 6;

    public const MOST_STRIPS = 10;

    public const TEXT_LENGTH = 160;

    /** How tall the header may be, as a share of its width. */
    public const HEIGHTS = [0.04, 0.5];

    private const START_COLOR = '#1f2937';

    /**
     * The stored design when it is switched on, ready to draw; null when the header is the
     * uploaded picture, or nothing.
     */
    public static function saved(Role $role): ?array
    {
        return self::drawn($role, ($role->graphic_settings ?? [])['header_design'] ?? null);
    }

    /** A design to draw: one sent by the page, or the stored one. Null when it is off. */
    public static function drawn(Role $role, mixed $design): ?array
    {
        $design = self::clean($role, $design);

        return $design && $design['on'] ? $design : null;
    }

    /** What "Build it here" opens with: the schedule's color and its name in the middle. */
    public static function start(Role $role): array
    {
        $design = self::clean($role, ['on' => true]);
        $color = $design['color'];

        return ['items' => [self::text([
            'text' => '{schedule_name}', 'size' => 0.3,
            'color' => ColorUtils::getContrastRatio($color, '#ffffff') >= 3 ? '#ffffff' : '#000000',
        ])]] + $design;
    }

    /** $design as an array, or as the JSON a preview's request carries it in. */
    public static function clean(Role $role, mixed $design): ?array
    {
        $design = is_string($design) ? json_decode($design, true) : $design;
        if (! is_array($design)) {
            return null;
        }

        $shelf = HeaderPictures::shelf($role);
        $left = ['picture' => self::MOST_PICTURES, 'text' => self::MOST_TEXTS, 'strip' => self::MOST_STRIPS];
        $items = [];
        foreach (is_array($design['items'] ?? null) ? array_slice($design['items'], 0, 100) : [] as $item) {
            $item = is_array($item) ? match ($item['kind'] ?? '') {
                'text' => self::text($item),
                'strip' => self::strip($item),
                default => self::picture($item, $shelf),
            } : null;
            if ($item && $left[$item['kind']]-- > 0) {
                $items[] = $item;
            }
        }

        return [
            'on' => filter_var($design['on'] ?? false, FILTER_VALIDATE_BOOL),
            'height' => self::share($design['height'] ?? null, self::HEIGHTS[0], self::HEIGHTS[1], 0.14),
            'color' => self::color($design['color'] ?? null) ?: (self::color($role->accent_color) ?: self::START_COLOR),
            'picture' => self::file($design['picture'] ?? null, $shelf),
            'items' => $items,
        ];
    }

    /** @return array<int, string> the stored files a design names */
    public static function files(?array $design): array
    {
        $files = array_merge([$design['picture'] ?? null], array_column($design['items'] ?? [], 'file'));

        return array_values(array_unique(array_filter($files, 'is_string')));
    }

    /** A design whose files have other names now ($names: the old one => the new); one without a new name is left out. */
    public static function renamed(array $design, array $names): array
    {
        $new = fn (mixed $file) => is_string($file) ? ($names[$file] ?? null) : null;
        $design['picture'] = $new($design['picture'] ?? null);
        $design['items'] = array_map(
            fn (mixed $item) => is_array($item) && isset($item['file']) ? ['file' => $new($item['file'])] + $item : $item,
            is_array($design['items'] ?? null) ? $design['items'] : []
        );

        return $design;
    }

    /** '#rrggbb' in lower case, or '' for anything else. */
    public static function color(mixed $value): string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) === 1 ? strtolower($value) : '';
    }

    private static function picture(array $item, array $shelf): ?array
    {
        $file = self::file($item['file'] ?? null, $shelf);
        if (! $file) {
            return null;
        }

        return [
            'kind' => 'picture',
            'file' => $file,
            'name' => self::line($item['name'] ?? '', 80),
            'x' => self::share($item['x'] ?? null, 0, 1, 0.5),
            'y' => self::share($item['y'] ?? null, 0, 1, 0.5),
            'size' => self::share($item['size'] ?? null, 0.05, 1.5, 0.5),
            'round' => filter_var($item['round'] ?? false, FILTER_VALIDATE_BOOL),
            'ring' => self::color($item['ring'] ?? null),
            // Cut round, the logo stands in the circle on a color of its own: at 1 all of it is inside (LogoShape).
            'inside' => self::share($item['inside'] ?? null, 0.5, 3, 1),
            'fill' => self::color($item['fill'] ?? null) ?: '#ffffff',
            // One of the venues' logos, which the editor lays out together, and the schedule it is from.
            'row' => filter_var($item['row'] ?? false, FILTER_VALIDATE_BOOL),
            'from' => self::line($item['from'] ?? '', 64),
        ];
    }

    /** A bar of one color. Its 'size' is how tall it is, as with the others. */
    private static function strip(array $item): array
    {
        return [
            'kind' => 'strip',
            'x' => self::share($item['x'] ?? null, 0, 1, 0.5),
            'y' => self::share($item['y'] ?? null, 0, 1, 0.5),
            'width' => self::share($item['width'] ?? null, 0.02, 1, 0.9),
            'size' => self::share($item['size'] ?? null, 0.02, 1, 0.3),
            'color' => self::color($item['color'] ?? null) ?: '#000000',
            'round' => filter_var($item['round'] ?? true, FILTER_VALIDATE_BOOL),
        ];
    }

    private static function text(array $item): array
    {
        return [
            'kind' => 'text',
            'text' => self::line($item['text'] ?? '', self::TEXT_LENGTH),
            'x' => self::share($item['x'] ?? null, 0, 1, 0.5),
            'y' => self::share($item['y'] ?? null, 0, 1, 0.5),
            'size' => self::share($item['size'] ?? null, 0.04, 1, 0.2),
            'color' => self::color($item['color'] ?? null) ?: '#ffffff',
            // The color of the words between stars; '' leaves them the line's own.
            'mark' => self::color($item['mark'] ?? null),
            'band' => self::color($item['band'] ?? null),
            // 0 is as wide as the words need.
            'band_width' => self::share($item['band_width'] ?? null, 0, 1, 0),
            'style' => ($item['style'] ?? '') === 'plain' ? 'plain' : 'poster',
        ];
    }

    private static function file(mixed $file, array $shelf): ?string
    {
        return is_string($file) && isset($shelf[$file]) ? $file : null;
    }

    /** One line of plain text: no line breaks or other control characters. */
    private static function line(mixed $text, int $length): string
    {
        $text = is_string($text) ? (string) preg_replace('/[\p{Cc}\x{2028}\x{2029}]+/u', ' ', $text) : '';

        return mb_substr($text, 0, $length);
    }

    private static function share(mixed $value, float $least, float $most, float $start): float
    {
        return is_numeric($value) && is_finite((float) $value) ? round(min($most, max($least, (float) $value)), 4) : $start;
    }
}
