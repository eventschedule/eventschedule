<?php

namespace App\Actions\Newsletters;

use Carbon\Carbon;

/** A newsletter on the clock: the time as typed, on the clock it was read on, and its repeat if any. */
final readonly class NewsletterScheduled
{
    public function __construct(public Carbon $local, public ?string $every) {}
}
