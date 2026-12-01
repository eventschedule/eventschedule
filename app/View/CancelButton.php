<?php

namespace App\View;

/**
 * Where the cancel button falls back to when there is no history to go back through: the previous
 * address without its edit, add and update steps.
 */
final class CancelButton
{
    public static function getBackUrl()
    {
        $previous = url()->previous();

        while (strpos($previous, 'edit') || strpos($previous, 'add') || strpos($previous, 'update')) {
            $parts = explode('/', $previous);
            array_pop($parts);
            $previous = implode('/', $parts);
        }

        return $previous;
    }
}
