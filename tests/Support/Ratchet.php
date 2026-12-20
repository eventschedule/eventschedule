<?php

namespace Tests\Support;

/**
 * The baseline files of the ratchets (docs/REFACTOR_PLAN.md, 0.1c, "The score, measured"): a PHP
 * file that returns `path => number`, one entry a line, each number the most that path may hold.
 * A path that is not listed may hold no more than the limit; a listed one may not pass its number.
 *
 * Two kinds. A COUNT (uses of the request below the controllers, side effects in models, writes
 * in controllers) is exact: when it falls, the entry is lowered in the same change, because a use
 * taken out of a file must not come back in another place of it without a word. A SIZE in lines
 * (models, pages) may shrink and keep its number, as CodeSizeBudgetTest's methods do, because a
 * long file is trimmed in passing by many hands at once and a line count that had to match would
 * make every one of them touch the baseline; lowering it is welcome. Either kind is removed when
 * the path falls within the limit, and its writer (the test's `*_WRITE=1`) only ever lowers.
 */
class Ratchet
{
    /**
     * @param  array<string, int>  $now  every path over the limit, with its number now
     * @param  array<string, int>  $baseline
     * @return list<string>
     */
    public static function problems(array $now, array $baseline, string $file, int $limit, bool $exact, string $unit, string $writer): array
    {
        $problems = [];

        foreach ($now as $path => $value) {
            $allowed = $baseline[$path] ?? $limit;
            if ($value > $allowed) {
                $problems[] = isset($baseline[$path])
                    ? "{$path} has {$value} {$unit}; it had {$allowed} and may only fall."
                    : "{$path} has {$value} {$unit}; a path not in {$file} may have at most {$limit}.";
            }
        }

        foreach ($baseline as $path => $allowed) {
            $value = $now[$path] ?? null;
            if ($value === null || $value <= $limit) {
                $problems[] = $value === null
                    ? "{$path} is listed in {$file} but is within the limit of {$limit} {$unit} now, or gone: remove its entry ({$writer}=1 does; if the file moved, move its key with it)."
                    : "{$path} is listed in {$file} but has {$value} {$unit} now, within the limit of {$limit}: remove its entry ({$writer}=1 does).";
            } elseif ($exact && $value < $allowed) {
                $problems[] = "{$path} has {$value} {$unit} now and is listed at {$allowed}: lower its entry ({$writer}=1 does), so what was taken out cannot come back.";
            }
        }

        return $problems;
    }

    /** Read fresh: opcache serves a file rewritten within the last two seconds from its old copy. */
    public static function read(string $path): array
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }

        return require $path;
    }

    /** PHP keeps the last of two equal keys without a word, so an entry added twice would hide one. */
    public static function duplicateKeys(string $path): array
    {
        preg_match_all("/^\s*'([^']+)' => /m", file_get_contents($path), $keys);

        return array_keys(array_filter(array_count_values($keys[1]), fn ($n) => $n > 1));
    }

    /**
     * Lower every listed number to the path's number now, and drop what fits within the limit.
     * Never raises one and never adds one: that is done by hand, with a comment saying why.
     *
     * @param  array<string, int>  $now
     */
    public static function tighten(string $path, array $now, int $limit): void
    {
        $source = file_get_contents($path);

        foreach (self::read($path) as $key => $allowed) {
            $value = $now[$key] ?? null;
            $quoted = preg_quote(var_export($key, true), '/');

            if ($value === null || $value <= $limit) {
                $source = preg_replace("/^[ \t]*{$quoted} => \d+,.*\n/m", '', $source);
            } elseif ($value < $allowed) {
                $source = preg_replace("/^([ \t]*{$quoted} => )\d+,/m", '${1}'.$value.',', $source);
            }
        }

        file_put_contents($path, $source);
    }
}
