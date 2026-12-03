<?php

namespace App\Actions\Events;

/**
 * What SaveEventFormExtras tells the door: the picked bookings it kept where they were, what the
 * gallery sync counted (GalleryUtils::sync(), null when the form sent no gallery), and whether the
 * agenda scan's photo was refused.
 */
final readonly class SaveEventFormExtrasOutcome
{
    /**
     * @param  string[]  $bookingsKeptUnlinked
     * @param  array<string, int|bool>|null  $gallery
     */
    public function __construct(
        public array $bookingsKeptUnlinked,
        public ?array $gallery,
        public bool $agendaImageRejected,
    ) {}
}
