<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;

/**
 * The scheduled newsletter to take back to a draft. The doors write it differently: the owner's
 * clears a repeat as well (with forceFill, because repeat is not fillable); the platform admin's,
 * which can never set a repeat, writes only the status and the time. Each door says which.
 */
final readonly class CancelNewsletterScheduleInput
{
    public function __construct(
        public Newsletter $newsletter,
        public bool $clearRepeat,
    ) {}
}
