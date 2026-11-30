<?php

namespace App\Actions\Events;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * An event a visitor sent a schedule from its "Submit your event" or import request page, as
 * EventSubmissionController::guestImport() has checked it: the door has already turned a bot away
 * (the honeypot), checked that the schedule takes requests, validated the fields (the schedule's
 * own required fields and sub-schedule included), refused what the schedule's cap or a demo
 * forbids, and made or signed in the account (two-factor and a waiting account are the door's
 * GuestAccountService calls).
 *
 * `eventFields` is the one exception to 6.2's "never a Request" (T3): the event itself is saved by
 * SaveEvent, whose input still carries the Request it fills from, so its fields travel as the request
 * that carried them, and the Action adjusts it as the door did (the venue's language, the custom
 * field answers it keeps for the curator). It goes when SaveEventInput stops carrying the Request. The other
 * values are the page's own, not the event's, and are carried as posted (or null when not filled).
 */
final readonly class SubmitEventRequestInput
{
    public function __construct(
        public Role $role,
        /** Who is signed in once the door's account step is done; never null where the schedule requires an account. */
        public ?User $submitter,
        public Request $eventFields,
        /** The submitter's schedule they picked to post as (encoded id), only when filled. */
        public mixed $selectedTalentId,
        /** The name for the schedule made for a submitter who has none (the page's "your name or group"). */
        public ?string $scheduleName,
        /** The curator's sub-schedule the submitter picked (encoded id), only when filled. */
        public mixed $curatorGroupId,
        /** The flyer the page read, a file name in storage/app/temp. */
        public mixed $socialImage,
    ) {}
}
