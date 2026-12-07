<?php

namespace App\Actions\Carpools;

/** Why a ride, or a place in one, was left as it was. The door words it. */
final readonly class RideRefused
{
    /** The driver already offers a ride that way, that night. */
    public const ALREADY_OFFERED = 'already_offered';

    /** The ride was cancelled. */
    public const NOT_ACTIVE = 'not_active';

    /** Every place in it is taken. */
    public const FULL = 'full';

    /** More riders are approved than would fit. */
    public const BELOW_APPROVED = 'below_approved';

    /** This person has asked for it already. */
    public const ALREADY_REQUESTED = 'already_requested';

    /** The request has been answered, or withdrawn. */
    public const NOT_PENDING = 'not_pending';

    /** The database refused it. */
    public const FAILED = 'failed';

    public function __construct(public string $code) {}
}
