<?php

namespace App\Actions\Events;

/**
 * Why AddFanContent stored nothing. Each door words a duplicate: the event page as an error, the post
 * after sign-in as "submitted". A dropped comment every door answers as one that waits for approval.
 */
final readonly class AddFanContentRefused
{
    /** The event already has this video (by its YouTube id) on the same part, and on a series the same date. */
    public const DUPLICATE = 'duplicate';

    /** A comment that carries a link beside a watched word or the payment-proof sign (SpamWatch::commentSpamRule()). */
    public const DROPPED = 'dropped';

    public function __construct(public string $code) {}
}
