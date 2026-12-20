<?php

namespace Tests\Support;

use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Finds the calls and class references the architecture ratchets count (docs/REFACTOR_PLAN.md,
 * 0.1a and "The score, measured"), with PHP's own tokenizer: a name inside a comment or a string
 * never counts, a method of the same name (`$query->update()` is not `update()`) is told apart from
 * a function, and a class is resolved through the file's own `use` lines, so an import counts by
 * what it names and not by how it is spelled.
 *
 * Every finding is `['line' => int, 'what' => string]`, keyed by the file's path from the root.
 * Used by LayerBoundaryTest (A1), ModelSideEffectsTest (A7), ControllerWritesTest (A2/A6) and
 * QualityScore.
 */
class CodeScan
{
    /** What nothing below a controller may reach for (A1): the request, the session, a response. */
    public const A1_FUNCTIONS = ['request', 'session', 'redirect', 'back', 'response'];

    /** The same reached through a class: the request object, and the three facades over it. */
    public const A1_CLASSES = [
        'Illuminate\\Http\\Request',
        'Illuminate\\Support\\Facades\\Request',
        'Illuminate\\Support\\Facades\\Session',
        'Illuminate\\Support\\Facades\\Redirect',
        // The global aliases of the three facades (config/app.php's aliases).
        'Request',
        'Session',
        'Redirect',
    ];

    /** Facades a model must not call (A7): a side effect belongs to the Action that caused it. */
    public const A7_FACADES = [
        'Illuminate\\Support\\Facades\\Mail',
        'Illuminate\\Support\\Facades\\Http',
        'Illuminate\\Support\\Facades\\Notification',
    ];

    /** A job or a notification sent from a model. */
    public const A7_FUNCTIONS = ['dispatch', 'dispatch_sync'];

    public const A7_METHODS = ['notify', 'notifyNow'];

    public const A7_STATIC = ['dispatch', 'dispatchSync', 'dispatchIf', 'dispatchUnless', 'dispatchAfterResponse'];

    /** A model written from a controller (A2, A6): one model's row saved, created, changed or removed. */
    public const WRITE_METHODS = ['save', 'saveQuietly', 'update', 'updateQuietly', 'delete', 'deleteQuietly', 'forceDelete', 'increment', 'decrement', 'touch'];

    public const WRITE_STATIC = ['create', 'createQuietly', 'forceCreate', 'updateOrCreate', 'firstOrCreate', 'insert', 'upsert', 'destroy'];

    /**
     * Uses of the request, the session or a response below the controllers (A1).
     *
     * @return array<string, list<array{line: int, what: string}>>
     */
    public static function layerBoundary(string $root, array $directories): array
    {
        return self::scan($root, $directories, self::layerFinder());
    }

    /** The finder behind layerBoundary(), for CodeScan::inSource(). */
    public static function layerFinder(): \Closure
    {
        return function (array $tokens, array $uses) {
            $found = [];
            $count = count($tokens);

            foreach ($tokens as $i => $t) {
                if (self::isFunctionCall($tokens, $i, self::A1_FUNCTIONS)) {
                    $found[] = ['line' => $t->line, 'what' => strtolower(ltrim($t->text, '\\')).'()'];

                    continue;
                }

                // app('request'), resolve('session'): the container's names for the same objects.
                if (self::isFunctionCall($tokens, $i, ['app', 'resolve']) && $i + 3 < $count
                    && $tokens[$i + 2]->is(T_CONSTANT_ENCAPSED_STRING)
                    && in_array(trim($tokens[$i + 2]->text, '\'"'), ['request', 'session', 'redirect'], true)
                    && $tokens[$i + 3]->text === ')') {
                    $found[] = ['line' => $t->line, 'what' => strtolower($t->text).'('.$tokens[$i + 2]->text.')'];

                    continue;
                }

                $class = self::classAt($tokens, $i, $uses);
                if ($class !== null && in_array($class, self::A1_CLASSES, true)) {
                    $found[] = ['line' => $t->line, 'what' => $class];
                }
            }

            return array_merge($found, self::unusedImports($tokens, $uses, self::A1_CLASSES));
        };
    }

    /**
     * Mail, HTTP calls, notifications and jobs started from inside a model (A7).
     *
     * @return array<string, list<array{line: int, what: string}>>
     */
    public static function modelSideEffects(string $root, array $directories): array
    {
        return self::scan($root, $directories, self::sideEffectFinder());
    }

    /** The finder behind modelSideEffects(), for CodeScan::inSource(). */
    public static function sideEffectFinder(): \Closure
    {
        return function (array $tokens, array $uses) {
            $found = [];

            foreach ($tokens as $i => $t) {
                $after = $tokens[$i + 1] ?? null;

                if (self::isFunctionCall($tokens, $i, self::A7_FUNCTIONS)) {
                    $found[] = ['line' => $t->line, 'what' => strtolower($t->text).'()'];

                    continue;
                }

                if (self::isMethodCall($tokens, $i, self::A7_METHODS)) {
                    $found[] = ['line' => $t->line, 'what' => '->'.$t->text.'()'];

                    continue;
                }

                $class = self::classAt($tokens, $i, $uses);
                if ($class === null || ! $after || ! $after->is(T_DOUBLE_COLON)) {
                    continue;
                }
                if (in_array($class, self::A7_FACADES, true)) {
                    $found[] = ['line' => $t->line, 'what' => class_basename($class).'::'];
                } elseif (self::isStaticCall($tokens, $i + 1, self::A7_STATIC)) {
                    $found[] = ['line' => $t->line, 'what' => class_basename($class).'::'.$tokens[$i + 2]->text.'()'];
                }
            }

            return $found;
        };
    }

    /**
     * Rows written straight from a controller: an instance's save, update, delete (and their
     * quiet and forced forms), and a model class's create, updateOrCreate, insert, destroy...
     * A static write counts only on a class of App\Models (Carbon::create() and Stripe's
     * Session::create() are not rows); an instance write counts on any receiver but a file
     * system's or the cache's (Storage::disk()->delete() removes a file), because which model a
     * variable holds is not in the source.
     *
     * @return array<string, list<array{line: int, what: string}>>
     */
    public static function controllerWrites(string $root, array $directories): array
    {
        return self::scan($root, $directories, self::writeFinder());
    }

    /** The finder behind controllerWrites(), for CodeScan::inSource(). */
    public static function writeFinder(): \Closure
    {
        return function (array $tokens, array $uses) {
            $found = [];

            foreach ($tokens as $i => $t) {
                if (self::isMethodCall($tokens, $i, self::WRITE_METHODS)) {
                    $start = self::chainStart($tokens, $i - 1);
                    $receiver = self::classAt($tokens, $start, $uses) ?? $tokens[$start]->text;
                    if (in_array($receiver, ['Illuminate\\Support\\Facades\\Storage', 'Illuminate\\Support\\Facades\\File', 'Illuminate\\Support\\Facades\\Cache', 'Illuminate\\Support\\Facades\\Redis'], true)) {
                        continue;
                    }
                    if (in_array($t->text, ['increment', 'decrement', 'touch'], true) && ! str_starts_with((string) $receiver, '$') && ! str_starts_with((string) $receiver, 'App\\Models\\')) {
                        continue;
                    }
                    $found[] = ['line' => $t->line, 'what' => '->'.$t->text.'()'];

                    continue;
                }

                $class = self::classAt($tokens, $i, $uses);
                if ($class !== null && str_starts_with($class, 'App\\Models\\') && self::isStaticCall($tokens, $i + 1, self::WRITE_STATIC)) {
                    $found[] = ['line' => $t->line, 'what' => class_basename($class).'::'.$tokens[$i + 2]->text.'()'];
                }
            }

            return $found;
        };
    }

    /**
     * Run a finder over every PHP file under the directories.
     *
     * @param  callable(list<PhpToken>, array<string, string>): list<array{line: int, what: string}>  $finder
     * @return array<string, list<array{line: int, what: string}>>
     */
    public static function scan(string $root, array $directories, callable $finder): array
    {
        $found = [];

        foreach ($directories as $directory) {
            $path = $root.'/'.$directory;
            if (! is_dir($path)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($root) + 1);
                $found[$relative] = self::inSource(file_get_contents($file->getPathname()), $finder);
                if ($found[$relative] === []) {
                    unset($found[$relative]);
                }
            }
        }

        ksort($found);

        return $found;
    }

    /** @return list<array{line: int, what: string}> */
    public static function inSource(string $source, callable $finder): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            fn (PhpToken $t) => ! $t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML]),
        ));

        $found = $finder($tokens, self::imports($tokens));
        usort($found, fn ($a, $b) => [$a['line'], $a['what']] <=> [$b['line'], $b['what']]);

        return $found;
    }

    /**
     * The first and last line of a method of the source, by its name, or null when it has none.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function methodLines(string $source, string $method): ?array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            fn (PhpToken $t) => ! $t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML]),
        ));

        foreach ($tokens as $i => $t) {
            if (! $t->is(T_FUNCTION) || ($tokens[$i + 1] ?? null)?->text !== $method) {
                continue;
            }

            $depth = 0;
            for ($j = $i + 2, $count = count($tokens); $j < $count; $j++) {
                $text = $tokens[$j]->text;
                if ($text === ';' && $depth === 0) {
                    return null; // abstract: no body
                }
                if ($text === '{' || $tokens[$j]->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                    $depth++;
                } elseif ($text === '}' && --$depth === 0) {
                    return [$t->line, $tokens[$j]->line];
                }
            }
        }

        return null;
    }

    /** @param  array<string, list<array{line: int, what: string}>>  $found @return array<string, int> */
    public static function counts(array $found): array
    {
        return array_map('count', $found);
    }

    /**
     * The file's imports of classes, by the name the file uses: `use A\B;` and `use A\B as C;`
     * at the top level (a trait's `use` inside a class body and a closure's `use (...)` are not
     * imports).
     *
     * @return array<string, string>
     */
    private static function imports(array $tokens): array
    {
        $uses = [];
        $depth = 0;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            if ($t->text === '{' || $t->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;

                continue;
            }
            if ($t->text === '}') {
                $depth--;

                continue;
            }
            if ($depth !== 0 || ! $t->is(T_USE)) {
                continue;
            }

            $next = $tokens[$i + 1] ?? null;
            if ($next && ($next->is(T_FUNCTION) || $next->is(T_CONST))) {
                continue;
            }

            // use A\B, C\D as E;  (a group `use A\{B, C}` is read as its prefix plus each name)
            $prefix = '';
            $j = $i + 1;
            while ($j < $count && $tokens[$j]->text !== ';') {
                $name = $tokens[$j];
                if ($name->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                    if (($tokens[$j + 1] ?? null)?->is(T_NS_SEPARATOR) && ($tokens[$j + 2] ?? null)?->text === '{') {
                        $prefix = ltrim($name->text, '\\').'\\';
                        $j += 3;

                        continue;
                    }
                    $full = $prefix.ltrim($name->text, '\\');
                    $alias = substr($full, (int) strrpos('\\'.$full, '\\'));
                    if (($tokens[$j + 1] ?? null)?->is(T_AS)) {
                        $alias = $tokens[$j + 2]->text;
                        $j += 2;
                    }
                    $uses[$alias] = $full;
                }
                $j++;
            }
            $i = $j;
        }

        return $uses;
    }

    /**
     * The class a name token refers to, or null when the token is no class name: resolved through
     * the imports, a fully qualified name taken as written. An unqualified name that is not
     * imported is a class of the file's own namespace, never one of ours to count, so null.
     */
    private static function classAt(array $tokens, int $i, array $uses): ?string
    {
        $t = $tokens[$i] ?? null;
        if (! $t) {
            return null;
        }
        $before = $tokens[$i - 1] ?? null;
        if ($before && ($before->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST, T_USE, T_NAMESPACE, T_AS]) || $before->text === '\\')) {
            return null;
        }

        if ($t->is(T_NAME_FULLY_QUALIFIED)) {
            return ltrim($t->text, '\\');
        }
        if ($t->is(T_NAME_QUALIFIED)) {
            [$first, $rest] = explode('\\', $t->text, 2);

            return isset($uses[$first]) ? $uses[$first].'\\'.$rest : null;
        }
        if ($t->is(T_STRING) && isset($uses[$t->text])) {
            $after = $tokens[$i + 1] ?? null;
            if ($after && $after->text === '(') {
                return null; // a function of the same name
            }

            return $uses[$t->text];
        }

        return null;
    }

    /** An import of a counted class that the file never names again still ties the file to it. */
    private static function unusedImports(array $tokens, array $uses, array $classes): array
    {
        $found = [];
        foreach ($uses as $alias => $class) {
            if (! in_array($class, $classes, true)) {
                continue;
            }
            $named = false;
            foreach ($tokens as $i => $t) {
                if ($t->is(T_STRING) && $t->text === $alias && self::classAt($tokens, $i, $uses) === $class) {
                    $named = true;
                    break;
                }
                if ($t->is(T_NAME_QUALIFIED) && str_starts_with($t->text, $alias.'\\')) {
                    $named = true;
                    break;
                }
            }
            if (! $named) {
                foreach ($tokens as $t) {
                    if ($t->is(T_USE)) {
                        $found[] = ['line' => $t->line, 'what' => 'use '.$class];
                        break;
                    }
                }
            }
        }

        return $found;
    }

    /** `name(` as a call of the global function, not a method, a declaration or `new name(`. */
    private static function isFunctionCall(array $tokens, int $i, array $names): bool
    {
        $t = $tokens[$i];
        if (! $t->is([T_STRING, T_NAME_FULLY_QUALIFIED])) {
            return false;
        }
        if (! in_array(strtolower(ltrim($t->text, '\\')), $names, true)) {
            return false;
        }
        if (($tokens[$i + 1] ?? null)?->text !== '(') {
            return false;
        }
        $before = $tokens[$i - 1] ?? null;

        return ! ($before && ($before->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST]) || $before->text === '&'));
    }

    /** `->name(` or `?->name(`. */
    private static function isMethodCall(array $tokens, int $i, array $names): bool
    {
        $t = $tokens[$i];

        return $t->is(T_STRING) && in_array($t->text, $names, true)
            && ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
            && ($tokens[$i + 1] ?? null)?->text === '(';
    }

    /** `::name(`, with $i on the `::`. */
    private static function isStaticCall(array $tokens, int $i, array $names): bool
    {
        return ($tokens[$i] ?? null)?->is(T_DOUBLE_COLON)
            && ($tokens[$i + 1] ?? null)?->is(T_STRING) && in_array($tokens[$i + 1]->text, $names, true)
            && ($tokens[$i + 2] ?? null)?->text === '(';
    }

    /**
     * The first token of the chain a method call ends: from `->x(` back over `->y(...)`, `::z(...)`,
     * `[...]` and `(...)` to the variable, class name or call it starts at.
     */
    private static function chainStart(array $tokens, int $i): int
    {
        // $i is the `->` before the method name.
        $j = $i - 1;
        while ($j >= 0) {
            $t = $tokens[$j];
            if ($t->text === ')' || $t->text === ']') {
                $close = $t->text;
                $open = $close === ')' ? '(' : '[';
                $depth = 0;
                for (; $j >= 0; $j--) {
                    if ($tokens[$j]->text === $close) {
                        $depth++;
                    } elseif ($tokens[$j]->text === $open && --$depth === 0) {
                        break;
                    }
                }
                $j--;

                continue;
            }
            $before = $tokens[$j - 1] ?? null;
            if ($before && $before->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
                $j -= 2;

                continue;
            }

            return max($j, 0);
        }

        return 0;
    }
}
