<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Route;

/**
 * The free tools /tools lists, from config/marketing_tools.php.
 *
 * A tool is listed only while its route exists, so the list can name tools that are still being
 * built: each one turns up on the hub the day its route is added, and none is ever a dead link.
 */
class FreeTools
{
    /**
     * The tools whose pages exist, in the configured order, each with its key and its address.
     *
     * @return list<array{key: string, route: string, title: string, description: string, icon: string, preview: string, url: string}>
     */
    public static function available(): array
    {
        $tools = [];

        foreach (config('marketing_tools', []) as $key => $tool) {
            if (! Route::has($tool['route'])) {
                continue;
            }

            $tools[] = array_merge($tool, ['key' => $key, 'url' => route($tool['route'])]);
        }

        return $tools;
    }

    /**
     * Whether $route is the page of one of the tools, listed or not yet: the marketing layout
     * reads it to put the hub between Home and the tool in the page's BreadcrumbList.
     */
    public static function isTool(?string $route): bool
    {
        return $route !== null && in_array($route, array_column(config('marketing_tools', []), 'route'), true);
    }

    /**
     * The tools a tool's own page offers next (components/marketing/more-tools): every one the hub
     * lists, in its order, except the one whose page this is.
     *
     * @return list<array{key: string, route: string, title: string, description: string, icon: string, preview: string, url: string}>
     */
    public static function others(?string $route): array
    {
        return array_values(array_filter(self::available(), fn (array $tool) => $tool['route'] !== $route));
    }

    /**
     * The hub's grid for $count cards: the column count at each width, and how many of the first
     * cards span two columns so that every row is full (the house rule for a bento grid). From a
     * tablet up the grid has two columns, and from a laptop up three, or two for four cards.
     *
     * @return array{lg: int, spanSm: int, spanLg: int}
     */
    public static function grid(int $count): array
    {
        $lg = match (true) {
            $count <= 3 => max($count, 1),
            $count === 4 => 2,
            default => 3,
        };

        // Cards that span two columns, taken from the front, to make up the missing cells.
        $spanSm = $count > 1 && $count % 2 === 1 ? 1 : 0;
        $spanLg = $lg === 3 ? (3 - $count % 3) % 3 : 0;

        return ['lg' => $lg, 'spanSm' => $spanSm, 'spanLg' => $spanLg];
    }
}
