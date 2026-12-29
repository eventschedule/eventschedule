<?php

namespace App\Actions\Newsletters;

/** Why UpdateSegment changed nothing. */
enum SegmentRefused
{
    case NotYourEvent;
    case NotYourSubSchedule;
}
