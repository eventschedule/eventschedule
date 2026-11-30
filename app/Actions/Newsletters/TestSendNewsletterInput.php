<?php

namespace App\Actions\Newsletters;

use App\Models\Role;
use App\Models\User;

/**
 * Send a test, from either door. The newsletter is named by id and looked up by the Action,
 * inside $role's newsletters or, with no $role, the platform's, because the doors look it up at
 * different points: the owner's after the audience gates, the address and the rate limit, the
 * platform's first ($findsNewsletterFirst), so a wrong address answers 404 there and a gate's
 * message on the owner's.
 *
 * $toSchedule sends the test to the schedule's contact address instead of the person's own
 * (only an address the app already knows: a typed one would make Send a test a way to mail
 * anyone). $asksAudienceGates is the owner's door (mail pause, then verification for one
 * recipient); $rateKey is the key three tests a minute are counted under.
 */
final readonly class TestSendNewsletterInput
{
    /** @param  mixed  $newsletterId  as UrlUtils::decodeId() read it from the address (null for none) */
    public function __construct(
        public mixed $newsletterId,
        public ?Role $role,
        public User $user,
        public bool $toSchedule,
        public string $rateKey,
        public bool $asksAudienceGates,
        public bool $findsNewsletterFirst,
    ) {}
}
