<?php

namespace App\Services\Setups;

/** A setup that is fine and cannot be made: `why` is one of our own words, for the row and the log. */
final class SetupCannotApply extends \RuntimeException
{
    public const NO_ACCOUNT = 'no_account';

    public const SCHEDULE_LIMIT = 'schedule_limit';

    public const SCHEDULE_GONE = 'schedule_gone';

    public const NOT_PRIVATE = 'not_private';

    /** PutLive and ChangeSetup: not in a state to, or the account behind it is not the one. */
    public const NOT_READY = 'not_ready';

    /** The address on the schedule is not one the account has proven. */
    public const NOT_VERIFIED = 'not_verified';

    /** More than a request may say, or no more changes are taken for it. */
    public const TOO_LONG = 'too_long';

    public const CLOSED = 'closed';

    /** People have signed up for an event the change would move or take away. */
    public const HAS_GUESTS = 'has_guests';

    /** What was asked for would take an event away that nobody asked to take away: no day of it is left, or no name. */
    public const LOSES_EVENT = 'loses_event';

    public function __construct(public readonly string $why)
    {
        parent::__construct('The setup cannot be applied: '.$why);
    }
}
