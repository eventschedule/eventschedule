<?php

namespace Tests\Support;

use Illuminate\Support\Facades\File;

/**
 * The PHP files that hold marketing copy: MarketingController, everything under
 * app/Services/Marketing and each comparison page's data file under resources/data/comparisons,
 * found by walking the directories rather than by name.
 *
 * The source-scanning tests (prices, Google Analytics, trial length, audience and tier claims)
 * read these. Until 2026-11 each test named the files itself, so moving copy out of the
 * controller (docs/REFACTOR_PLAN.md, P2) meant finding every list by hand, and a list that was
 * missed went on passing while it no longer read the copy. Copy moved into app/Services/Marketing
 * is now scanned without anyone touching a test (S0.5). Copy put anywhere else is not, which is
 * why the campaign's convention is that marketing copy lives in those folders.
 */
class MarketingSources
{
    /** @return list<string> absolute paths, the controller first */
    public static function php(): array
    {
        $services = array_map(
            fn (\SplFileInfo $file) => $file->getPathname(),
            array_filter(
                [...File::allFiles(app_path('Services/Marketing')), ...File::allFiles(resource_path('data/comparisons'))],
                fn (\SplFileInfo $file) => $file->getExtension() === 'php',
            ),
        );
        sort($services);

        return [app_path('Http/Controllers/MarketingController.php'), ...$services];
    }

    /** @return array<string, string> basename => absolute path */
    public static function byName(): array
    {
        $out = [];
        foreach (self::php() as $path) {
            $out[basename($path)] = $path;
        }

        return $out;
    }

    /** @return array<string, string> path from the repository root => absolute path */
    public static function byRelativePath(): array
    {
        $out = [];
        foreach (self::php() as $path) {
            $out[str_replace(base_path().'/', '', $path)] = $path;
        }

        return $out;
    }
}
