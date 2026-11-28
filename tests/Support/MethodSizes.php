<?php

namespace Tests\Support;

use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The length of every function with a body under the given directories, in lines from its
 * `function` keyword to its closing brace (docblocks and attributes not counted), keyed by
 * `Fully\Qualified\Class::method`. A closure counts toward the method it is written in; a method
 * of an anonymous class is keyed `File.php@anonymous::method`.
 *
 * Read with PHP's own tokenizer, so a brace inside a string or a comment never counts.
 * Used by tests/Unit/CodeSizeBudgetTest.php.
 */
class MethodSizes
{
    /** @return array<string, int> */
    public static function under(string $root, array $directories): array
    {
        $sizes = [];

        foreach ($directories as $directory) {
            $path = $root.'/'.$directory;
            if (! is_dir($path)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() === 'php') {
                    $sizes += self::inFile($file->getPathname());
                }
            }
        }

        ksort($sizes);

        return $sizes;
    }

    /** @return array<string, int> */
    public static function inFile(string $path): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize(file_get_contents($path)),
            fn (PhpToken $t) => ! $t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));

        $sizes = [];
        $namespace = '';
        $depth = 0;
        $classes = [];       // stack of [name, depth its body opened at]
        $pendingClass = null;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];

            if ($t->is(T_NAMESPACE) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is([T_STRING, T_NAME_QUALIFIED])) {
                $namespace = $tokens[$i + 1]->text;

                continue;
            }

            if ($t->is([T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM])) {
                $before = $tokens[$i - 1] ?? null;
                if ($before && $before->is(T_DOUBLE_COLON)) {
                    continue; // Foo::class
                }
                $pendingClass = $before && $before->is(T_NEW)
                    ? basename($path).'@anonymous'
                    : ltrim($namespace.'\\'.$tokens[$i + 1]->text, '\\');

                continue;
            }

            if ($t->text === '{' || $t->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
                if ($pendingClass !== null) {
                    $classes[] = [$pendingClass, $depth];
                    $pendingClass = null;
                }

                continue;
            }

            if ($t->text === '}') {
                if ($classes && end($classes)[1] === $depth) {
                    array_pop($classes);
                }
                $depth--;

                continue;
            }

            if (! $t->is(T_FUNCTION)) {
                continue;
            }

            $next = $tokens[$i + 1] ?? null;
            if ($next && $next->text === '&') {
                $next = $tokens[$i + 2] ?? null;
            }
            if (! $next || $next->text === '(') {
                continue; // a closure: it belongs to the method around it
            }
            $name = $next->text;

            // The body opens at the first brace outside the parameter list; `;` means no body.
            $parens = 0;
            for ($j = $i + 1; $j < $count; $j++) {
                $text = $tokens[$j]->text;
                if ($text === '(') {
                    $parens++;
                } elseif ($text === ')') {
                    $parens--;
                } elseif ($parens === 0 && ($text === '{' || $text === ';')) {
                    break;
                }
            }
            if ($j >= $count || $tokens[$j]->text === ';') {
                $i = $j;

                continue;
            }

            $open = 0;
            for ($k = $j; $k < $count; $k++) {
                $u = $tokens[$k];
                if ($u->text === '{' || $u->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                    $open++;
                } elseif ($u->text === '}' && --$open === 0) {
                    break;
                }
            }

            $owner = $classes ? end($classes)[0] : $namespace;
            $sizes[ltrim($owner.'::'.$name, ':')] = $tokens[$k]->line - $t->line + 1;
            $i = $k;
        }

        return $sizes;
    }
}
