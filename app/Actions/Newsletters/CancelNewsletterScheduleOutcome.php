<?php

namespace App\Actions\Newsletters;

/** A schedule taken back: whether the newsletter was a repeat (the owner's door says "repeat stopped"). */
final readonly class CancelNewsletterScheduleOutcome
{
    public function __construct(public bool $wasRepeating) {}
}
