<?php

namespace Tests\Support;

/**
 * The inline scripts of resources/views: every `<script>` with no `src` whose type a browser runs
 * (none, text/javascript, module), with where it starts and how many lines it holds between its
 * tags. A data block (application/json, application/ld+json, a text/template) is not a script and
 * is left out. Blade comments are blanked first, line for line, so a tag written inside one is not
 * counted and every line number stays the file's own.
 */
class InlineScripts
{
    /** @var list<string> */
    public const RUNNABLE_TYPES = ['', 'text/javascript', 'application/javascript', 'module'];

    /**
     * @return list<array{path: string, line: int, lines: int}> path relative to $root
     */
    public static function under(string $root, string $dir = 'resources/views'): array
    {
        $found = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = substr($file->getPathname(), strlen($root) + 1);
            foreach (self::inSource(file_get_contents($file->getPathname())) as $block) {
                $found[] = ['path' => $path] + $block;
            }
        }

        usort($found, fn ($a, $b) => [$a['path'], $a['line']] <=> [$b['path'], $b['line']]);

        return $found;
    }

    /**
     * @return list<array{line: int, lines: int}>
     */
    public static function inSource(string $source): array
    {
        // A Blade comment becomes as many newlines as it held.
        $source = preg_replace_callback('/\{\{--.*?--\}\}/s', fn ($m) => str_repeat("\n", substr_count($m[0], "\n")), $source);

        // The attributes may hold Blade (`{!! nonce_attr() !!}`, `{{ $x->y }}`), so `->` and `=>` are not the tag's end.
        preg_match_all('/<script\b((?:->|=>|[^>])*)>(.*?)<\/script>/is', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $blocks = [];
        foreach ($matches as $match) {
            $attributes = $match[1][0];
            if (preg_match('/(?<![\w-])src\s*=/i', $attributes)) {
                continue;
            }
            $type = preg_match('/(?<![\w-])type\s*=\s*["\']?([^"\'\s>]*)/i', $attributes, $t) ? strtolower($t[1]) : '';
            if (! in_array($type, self::RUNNABLE_TYPES, true)) {
                continue;
            }

            $body = trim($match[2][0]);
            $blocks[] = [
                'line' => substr_count($source, "\n", 0, $match[0][1]) + 1,
                // The lines of code between the tags, from its first to its last: `<script>x()</script>` is 1.
                'lines' => $body === '' ? 0 : substr_count($body, "\n") + 1,
            ];
        }

        return $blocks;
    }
}
