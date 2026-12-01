<?php

namespace App\Actions\Schedules;

/** Why DeleteSchedule left a schedule as it was. Each door words it: the form as a flash, the API as a 502. */
final readonly class DeleteScheduleRefused
{
    /** Stripe would not cancel the schedule's subscription, so nothing was torn down. */
    public const BILLING_NOT_CANCELLED = 'billing_not_cancelled';

    public function __construct(public string $code) {}
}
