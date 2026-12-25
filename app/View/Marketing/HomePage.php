<?php

namespace App\View\Marketing;

/** Two facts of the marketing site that more than one of its pages prints. */
final class HomePage
{
    /** The film's id on YouTube. It is loaded from there only when somebody presses. */
    public const FILM = 'w1JLIvGmIjQ';

    /** The address a name becomes: this install's own domain, which a white-label one's is not ours. */
    public static function suffix(): string
    {
        $host = _base_domain();

        return '.'.(str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP) ? $host : 'eventschedule.com');
    }
}
