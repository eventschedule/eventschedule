<?php

namespace App\Services\Setups;

/**
 * Where the pieces of a person's own sentence stand in it, for the progress page, which prints their
 * words once and lights these up. A model proposed them, so nothing is taken on trust: a piece is kept
 * only where it stands in the words letter for letter, no two share a letter, and they come back in the
 * order of the text, so the page can walk the words once from left to right.
 */
final class SetupPhrases
{
    public const MAX = 40;

    /**
     * A piece that overlaps one before it in the list is looked for further on, and left out when it
     * is nowhere else.
     *
     * @param  list<array{quote: string, ref: string}>  $pieces
     * @return list<array{quote: string, ref: string}>
     */
    public static function inOrder(string $words, array $pieces): array
    {
        $placed = [];

        foreach ($pieces as $piece) {
            $length = mb_strlen($piece['quote']);
            $at = trim($piece['quote']) === '' ? false : mb_strpos($words, $piece['quote']);

            while ($at !== false && self::overlaps($placed, $at, $at + $length)) {
                $at = mb_strpos($words, $piece['quote'], $at + 1);
            }

            if ($at !== false && count($placed) < self::MAX) {
                $placed[$at] = ['quote' => $piece['quote'], 'ref' => $piece['ref']];
            }
        }

        ksort($placed);

        return array_values($placed);
    }

    /** @param  array<int, array{quote: string, ref: string}>  $placed  by where each starts */
    private static function overlaps(array $placed, int $from, int $to): bool
    {
        foreach ($placed as $start => $piece) {
            if ($from < $start + mb_strlen($piece['quote']) && $start < $to) {
                return true;
            }
        }

        return false;
    }
}
