<?php

namespace App\Services\Graphics;

/**
 * A line of text in the order GD should draw it. GD writes every line from left to right and with
 * one font, so a line of Hebrew or Arabic with a number or a Latin name in it has to be put in
 * order first, and each part drawn in a font that has its letters: the Hebrew font holds no digits,
 * which is how "ג׳ 8/12" came out as four empty boxes.
 */
final class VisualText
{
    private const MIRROR = ['(' => ')', ')' => '(', '[' => ']', ']' => '[', '{' => '}', '}' => '{', '<' => '>', '>' => '<', '«' => '»', '»' => '«'];

    /**
     * The line as pieces of one font each ('latin', 'hebrew' or 'arabic'), left to right.
     *
     * A small form of the Unicode bidi rules: the first strong letter sets the line's direction,
     * spaces and punctuation take the direction of the letters around them (or the line's), a run
     * that reads from the right is reversed with its brackets mirrored, and numbers and Latin stay
     * as written.
     *
     * $marked names characters of the line as written, by their place in it (the words a header
     * sets in a second color): a piece then ends where the marking does, and says third whether
     * it is marked.
     *
     * @param  array<int, true>  $marked
     * @return array<int, array{0: string, 1: string, 2?: bool}>
     */
    public static function pieces(string $text, array $marked = []): array
    {
        // A letter and the marks on it (vowel points) are one, or reversing puts them on the next.
        preg_match_all('/\X/u', $text, $found);
        $chars = $found[0];
        if (! $chars) {
            return [];
        }

        $classes = self::directions($chars);
        $runs = [];
        foreach ($chars as $i => $char) {
            $last = array_key_last($runs);
            $letter = [$char, isset($marked[$i])];
            if ($last !== null && $runs[$last][0] === $classes[$i]) {
                $runs[$last][1][] = $letter;
            } else {
                $runs[] = [$classes[$i], [$letter]];
            }
        }

        foreach ($runs as $i => $run) {
            if ($run[0] === 'R') {
                $runs[$i][1] = array_map(fn ($letter) => [self::MIRROR[$letter[0]] ?? $letter[0], $letter[1]], array_reverse($run[1]));
            }
        }
        if (self::base($chars) === 'R') {
            $runs = array_reverse($runs);
        }

        $pieces = [];
        foreach ($runs as $run) {
            foreach ($run[1] as [$char, $isMarked]) {
                $script = self::script($char);
                $last = array_key_last($pieces);
                if ($last !== null && $pieces[$last][1] === $script && ($pieces[$last][2] ?? false) === $isMarked) {
                    $pieces[$last][0] .= $char;
                } else {
                    $pieces[] = $marked ? [$char, $script, $isMarked] : [$char, $script];
                }
            }
        }

        return $pieces;
    }

    /** Whether any of it reads from the right, which is when the order above matters. */
    public static function readsFromTheRight(string $text): bool
    {
        return preg_match('/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $text) === 1;
    }

    /** Each character's direction, with what has none of its own taking its neighbours'. */
    private static function directions(array $chars): array
    {
        $classes = array_map(self::direction(...), $chars);
        $base = self::base($chars);

        $count = count($classes);
        for ($i = 0; $i < $count; $i++) {
            if ($classes[$i] !== 'N') {
                continue;
            }
            $end = $i;
            while ($end < $count && $classes[$end] === 'N') {
                $end++;
            }
            $before = $i > 0 ? $classes[$i - 1] : $base;
            $after = $end < $count ? $classes[$end] : $base;
            for ($at = $i; $at < $end; $at++) {
                $classes[$at] = $before === $after ? $before : $base;
            }
            $i = $end - 1;
        }

        return $classes;
    }

    /** The line's own direction: that of its first letter, or number, from the left without either. */
    private static function base(array $chars): string
    {
        foreach ($chars as $char) {
            if (($direction = self::direction($char)) !== 'N') {
                return $direction;
            }
        }

        return 'L';
    }

    /** R from the right, L from the left (a number of any script is one), N neither. */
    private static function direction(string $char): string
    {
        if (preg_match('/\p{N}/u', $char) === 1) {
            return 'L';
        }

        return self::readsFromTheRight($char) ? 'R' : (preg_match('/\p{L}/u', $char) === 1 ? 'L' : 'N');
    }

    private static function script(string $char): string
    {
        return match (true) {
            preg_match('/[\x{0590}-\x{05FF}\x{FB1D}-\x{FB4F}]/u', $char) === 1 => 'hebrew',
            self::readsFromTheRight($char) => 'arabic',
            default => 'latin',
        };
    }
}
