<?php

namespace App\Actions\Seating;

/** Why the designer's Save changed nothing. */
enum SeatingDesignRefused
{
    /** Somebody else has saved since this drawing was opened. */
    case Stale;
    /** No drawing was sent. An empty one empties the plan, so it has to be said. */
    case NoDrawing;
}
