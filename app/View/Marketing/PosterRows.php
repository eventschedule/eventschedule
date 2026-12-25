<?php

namespace App\View\Marketing;

/**
 * Posters of any shape in rows of one height that end flush: each takes the share of its row its
 * shape asks for. The posters are shared out evenly, so no row is left holding one of them, and a row
 * that would still have to grow too tall to end flush is left short instead.
 */
final class PosterRows
{
    /** How wide a row is, in heights: the most it holds, what the free poster fills it to, and the least it is drawn at. */
    private const MOST = 5.2;

    private const AIM = 4.2;

    private const SHORT = 3.1;

    /** The free poster at the end takes the shape that brings its row to the aim, within these. */
    private const FREE = [0.75, 1.1];

    /**
     * @param  array<int, array<string, mixed>>  $posters  BrowseWall's tiles, each with its `ratio`
     * @param  bool  $free  end on the poster that is not printed yet
     * @return array<int, array{posters: array<int, array<string, mixed>>, free: ?float, pad: float, sum: float}>
     */
    public static function of(array $posters, bool $free = false): array
    {
        $width = array_sum(array_column($posters, 'ratio')) + ($free ? self::FREE[0] : 0);
        $count = max(1, (int) ceil($width / self::MOST));
        $each = $width / $count;
        $rows = array_fill(0, $count, []);
        $before = 0.0;

        // A poster belongs to the row its middle falls in when all of them stand in one line.
        foreach ($posters as $poster) {
            $rows[min($count - 1, (int) floor(($before + $poster['ratio'] / 2) / $each))][] = $poster;
            $before += $poster['ratio'];
        }

        return array_map(function (array $row, int $index) use ($free, $count) {
            $sum = (float) array_sum(array_column($row, 'ratio'));
            $shape = $free && $index === $count - 1 ? min(max(self::AIM - $sum, self::FREE[0]), self::FREE[1]) : null;
            $sum += $shape ?? 0;
            $pad = max(0, self::SHORT - $sum);

            return ['posters' => $row, 'free' => $shape, 'pad' => round($pad, 3), 'sum' => $sum + $pad];
        }, $rows, array_keys($rows));
    }
}
