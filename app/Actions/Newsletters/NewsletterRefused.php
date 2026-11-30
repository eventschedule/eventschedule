<?php

namespace App\Actions\Newsletters;

/** Why a newsletter Action did nothing, as a code each door words (docs/REFACTOR_PLAN.md 6.2). */
final readonly class NewsletterRefused
{
    /** Cancel: the newsletter is not scheduled. */
    public const NOT_SCHEDULED = 'not_scheduled';

    public function __construct(public string $code) {}
}
