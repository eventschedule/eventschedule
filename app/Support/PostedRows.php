<?php

namespace App\Support;

/**
 * The rows of an import, which its page posts as one field holding JSON: a field for each value would
 * be past what PHP reads of a form (CutOffForm) at some hundred and forty guests, where the import
 * takes five thousand.
 */
final class PostedRows
{
    /**
     * The rows as a form of separate fields gives them to a validator: trimmed, and null for an
     * empty one. Anything but JSON text is answered as it came.
     */
    public static function read(mixed $posted): mixed
    {
        if (! is_string($posted)) {
            return $posted;
        }

        $rows = json_decode($posted, true);

        if (! is_array($rows)) {
            return null;
        }

        array_walk_recursive($rows, function (mixed &$value): void {
            $value = is_string($value) ? trim($value) : $value;
            $value = $value === '' ? null : $value;
        });

        return $rows;
    }
}
