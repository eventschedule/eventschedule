<?php

namespace App\Services\Graphics;

/**
 * The bounds of what an Events graphic's settings may say, read from the request (the preview
 * takes them straight off its query string) or from the schedule's stored settings.
 */
final class GraphicSettings
{
    /** The border's colors; none is the default. 'accent' is the schedule's own. */
    public const BORDERS = ['black', 'white', 'accent'];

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
            return 20;
        }

        return min(20, max(1, (int) $value));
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
}
