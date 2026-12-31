<?php

namespace App\Support;

/**
 * Whether PHP read only a part of the form this request posted.
 *
 * PHP keeps `max_input_vars` fields (1000 unless the server says otherwise) and `max_file_uploads`
 * files, drops the rest and raises a warning before a line of the app runs. A dropped row looks to a
 * save like a row that was removed. That warning is the only sure sign: what arrived cannot be
 * counted against the limit, because two fields of one name (a switch and the hidden 0 beside it) are
 * two to PHP and one in $_POST. bootstrap/app.php hands the warning over at the start of every
 * request, before anything the app does can raise one of its own; RefuseCutOffForm asks.
 */
final class CutOffForm
{
    /** The setting's name for the first two (its value stands in both), PHP's own sentence for files. */
    private const WARNINGS = '/max_input_vars|max_multipart_body_parts|allowable file uploads has been exceeded/';

    private static bool $happened = false;

    /** @param  array{message?: string}|null  $warning  what error_get_last() answers */
    public static function read(?array $warning): void
    {
        self::$happened = preg_match(self::WARNINGS, $warning['message'] ?? '') === 1;
    }

    public static function happened(): bool
    {
        return self::$happened;
    }
}
