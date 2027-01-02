<?php

namespace App\View\Setups;

use App\Models\SetupRequest;

/** What the mail about a schedule that is ready shows: the dates that come next, and what matters before it goes live. */
final class SetupMail
{
    private const ROWS = 3;

    /** @return array{photo: ?string, rows: list<string>, check: list<string>, leftOut: string} */
    public static function of(SetupRequest $request): array
    {
        $page = SetupProgress::of($request);
        $site = $page['site'] ?? ['photo' => null, 'rows' => []];

        return [
            'photo' => $site['photo'],
            'rows' => array_map(self::row(...), array_slice($site['rows'], 0, self::ROWS)),
            'check' => array_map(fn (array $check) => trim(($check['title'] ?? '').' '.$check['text']), $page['checks']),
            'leftOut' => implode(', ', array_column($page['topics'], 'title')),
        ];
    }

    private static function row(array $row): string
    {
        $when = "{$row['weekday']} {$row['day']} {$row['month']}";

        // The hour reads from left to right, and the name may be in other letters than the mail.
        return $when.($row['time'] === null ? '' : ", \u{2066}{$row['time']}\u{2069}").": \u{2068}{$row['name']}\u{2069}";
    }
}
