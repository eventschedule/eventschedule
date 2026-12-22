<?php

namespace App\Services\GuestPages;

use App\Models\Event;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Utils\ColorUtils;

/**
 * What the "Lights" design works out (Bold in Style > Page design; its views are
 * resources/views/designs/lights): the colours its sign stands in, how a name breaks over it, the
 * shape of a poster. The homepage shows a visitor this page with their own name on it, and a
 * schedule started from there begins in it (NewSchedulePage).
 */
final class LightsDesign
{
    public const KEY = 'lights';

    /** The page style (GuestPageSetting::MODES) of a schedule started from the homepage while that was light. */
    public const DAY = 'mist';

    /** Posters under the sign where they are the whole programme, and where the list follows them. */
    public const POSTERS = 8;

    public const POSTERS_ABOVE_LIST = 4;

    /** A poster this many times as wide as it is tall, or fewer, stands at the row's full height. */
    private const FULL = 0.75;

    /**
     * The third light of a palette whose own is violet: the homepage's rule for its colours, kept
     * here so the page somebody is given is the page they were shown.
     */
    private const THIRD = ['glacier' => '#4E81FA', 'lagoon' => '#22D3EE'];

    /** @return array{string, string, string} the three lights of a curated palette */
    public static function palette(string $palette): array
    {
        $lights = Aurora::PALETTES[$palette]['colors'];
        $lights[2] = self::THIRD[$palette] ?? $lights[2];

        return $lights;
    }

    /**
     * The three lights a schedule's sign stands in: its Aurora palette, or its accent with a
     * neighbour on either side. None is so dark that the sign would go out.
     *
     * @return array{string, string, string}
     */
    public static function lights(Role $role): array
    {
        $palette = $role->background === 'aurora' ? $role->auroraSetting?->palette : null;

        if ($palette && isset(Aurora::PALETTES[$palette])) {
            return array_map(self::bright(...), self::palette($palette));
        }
        // Three of the owner's own, or of their flyer (FlyerPage).
        if ($palette === 'custom' && count($own = Aurora::colorList($role->auroraSetting->colors)) === 3) {
            return array_map(self::bright(...), $own);
        }

        $accent = ColorUtils::normalizeHex($role->accent_color) ?? GuestTheme::DEFAULT_ACCENT;
        [$hue, $saturation, $lightness] = ColorUtils::toHsl($accent);

        if ($saturation < 0.12) {
            return ['#94a3b8', '#e2e8f0', '#cbd5e1'];
        }

        return array_map(self::bright(...), [
            $accent,
            ColorUtils::fromHsl(fmod($hue + 0.05, 1), $saturation, min(0.68, $lightness + 0.12)),
            ColorUtils::fromHsl(fmod($hue + 0.95, 1), $saturation, $lightness),
        ]);
    }

    /**
     * A name in one or two lines, broken where the longer line is shortest, for the size the sign
     * has until its script measures the letters (resources/js/pages/guest-lights.js).
     *
     * @return array{lines: list<string>, longest: int}
     */
    public static function sign(string $name): array
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [$name];
        $lines = [implode(' ', $words)];

        if (mb_strwidth($lines[0]) > 13) {
            for ($i = 1; $i < count($words); $i++) {
                $pair = [implode(' ', array_slice($words, 0, $i)), implode(' ', array_slice($words, $i))];
                if (self::longest($pair) < self::longest($lines)) {
                    $lines = $pair;
                }
            }
        }

        return ['lines' => $lines, 'longest' => max(4, self::longest($lines))];
    }

    /**
     * How a poster stands: the shape of its flyer, and how tall it is as a share of the row, so a
     * wide one covers no more of the street than a tall one.
     *
     * @return array{ratio: float, tall: float, known: bool} known: false for a flyer whose size was
     *                                                       never recorded, which the page's script measures
     */
    public static function shape(Event $event): array
    {
        $size = $event->flyer_image_url ? $event->imageSourceDimensions() : null;
        $ratio = $size ? min(2.2, max(0.5, $size[0] / $size[1])) : 0.75;

        return ['ratio' => round($ratio, 3), 'tall' => round(max(0.62, min(1, sqrt(self::FULL / $ratio))), 3), 'known' => $size || ! $event->flyer_image_url];
    }

    /**
     * Whether the page's list holds anything these posters do not, and so has to follow them: a
     * series' other dates, or any other event accepted here, whatever keeps it off a poster (it has
     * been, it is on now, it waits for a password, only the team sees it, it is months away).
     *
     * @param  list<array{event: Event, date: string}>  $rows  the posters
     */
    public static function listAdds(Role $role, array $rows): bool
    {
        $shown = array_column($rows, 'event');

        return collect($shown)->contains(fn (Event $event) => (bool) $event->days_of_week)
            || $role->events()->wherePivot('is_accepted', true)->whereNotIn('events.id', array_column($shown, 'id'))->exists();
    }

    private static function bright(string $colour): string
    {
        [$hue, $saturation, $lightness] = ColorUtils::toHsl($colour);

        return $lightness < 0.42 ? ColorUtils::fromHsl($hue, $saturation, 0.5) : $colour;
    }

    /** @param  list<string>  $lines */
    private static function longest(array $lines): int
    {
        return max(array_map(mb_strwidth(...), $lines));
    }
}
