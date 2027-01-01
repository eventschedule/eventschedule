<?php

namespace App\Services\Graphics;

use App\Utils\UrlUtils;

/**
 * The bounds of what an Events graphic's settings may say, read from the request (the preview
 * takes them straight off its query string) or from the schedule's stored settings.
 */
final class GraphicSettings
{
    /** The border's colors; none is the default. 'accent' is the schedule's own. */
    public const BORDERS = ['black', 'white', 'accent'];

    /** The most events one graphic holds. */
    public const MOST_EVENTS = 20;

    /** What stands first in 'events_off' when it lists the events that are ON the graphic, and no others are. */
    public const ONLY = 'only';

    /** The most events that can be off the graphic at once. */
    public const MOST_LEFT_OUT = 200;

    /** A color of the owner's own as '#rrggbb' in small letters, or null for anything else. */
    public static function resolveColor(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : null;
    }

    /** The border: one of the named colors, any other as '#rrggbb', or null for none. */
    public static function resolveBorder(mixed $value): ?string
    {
        return in_array($value, self::BORDERS, true) ? $value : self::resolveColor($value);
    }

    /** The layouts there are; anything else is the grid. */
    public static function resolveLayout(mixed $layout): mixed
    {
        // Validate layout parameter
        if (! in_array($layout, ['grid', 'list', 'row'])) {
            $layout = 'grid';
        }

        return $layout;
    }

    /**
     * Cap for flyer/text event limits on the Event Graphics page (matches UI dropdown).
     */
    public static function resolveGraphicEventLimit(mixed $value): int
    {
        if ($value === null || $value === '') {
            return self::MOST_EVENTS;
        }

        return min(self::MOST_EVENTS, max(1, (int) $value));
    }

    /**
     * How many events a single talent/venue schedule may contribute (matches UI dropdown).
     * Null means no cap, which is the default and leaves selection unchanged.
     */
    public static function resolveMaxPerSchedule(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? min(20, $value) : null;
    }

    /**
     * Flyers per row (matches the UI dropdown). Null means auto-balance.
     *
     * The preview endpoint takes this straight off the query string, so clamp it to the
     * same range saveSettings() validates - otherwise the preview can render a shape the
     * save path would reject. A no-op on the saved-settings paths, which are validated
     * on the way in; used there anyway so the bound is explicit at the point of use.
     */
    public static function resolveMaxPerRow(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? min(20, $value) : null;
    }

    /**
     * The events chosen by hand: from encoded ids in a list (what is stored) or in one string with
     * commas (the preview's query string). They are the ones taken OFF, unless the first entry is
     * the word 'only': then they are the ones that are on. Either way an id only ever picks from a
     * list that is already the schedule's own, so another schedule's changes nothing.
     */
    public static function resolveLeftOut(mixed $value): EventChoice
    {
        $given = array_values(is_string($value) ? explode(',', $value) : (is_array($value) ? $value : []));
        $only = ($given[0] ?? null) === self::ONLY;
        $given = $only ? array_slice($given, 1) : $given;
        $ids = array_map(fn ($id) => is_string($id) ? (int) UrlUtils::decodeId(trim($id)) : 0, array_slice($given, 0, self::MOST_LEFT_OUT));

        return new EventChoice(array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0))), $only);
    }
}
