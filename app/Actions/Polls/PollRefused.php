<?php

namespace App\Actions\Polls;

/** Why a vote, a suggestion or an answer to one changed nothing. The door words each. */
enum PollRefused
{
    /** Closed, or deleted, while the guest was reading it. */
    case Closed;
    /** It takes no suggestions any more, or it is gone. */
    case NotTaken;
    case NoSuchOption;
    /** Ten choices, those waiting for an answer among them. */
    case TooManyOptions;
    case SameOption;
    /** A series, and the event is not on that day. */
    case NotItsDate;
}
