<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\Role;

/**
 * A newsletter to write, as the builder posted it and its door validated and sanitized it
 * (the blocks through parseBlocks(), which on the platform admin's door also lets an offer block
 * through, and the design through sanitizeStyleSettings()).
 *
 * The two doors save differently, and each says which (the lane 4 map of 2026-11-30):
 *  - listsEvents: a schedule's newsletter keeps the event ids its event blocks pick (event_ids,
 *    which the send reads); a platform newsletter lists no events.
 *  - resetsApprovalOnChange: on a schedule's newsletter an operator's approval (AudienceMailGuard's
 *    review) holds only while what it says and who it goes to are what was approved.
 */
final readonly class SaveNewsletterInput
{
    public function __construct(
        /** The newsletter to update, or null to make one. */
        public ?Newsletter $newsletter,
        /** The schedule a new newsletter is for, or null for a platform newsletter. */
        public ?Role $role,
        /** Who writes a new one. */
        public int $authorUserId,
        public string $subject,
        public ?array $blocks,
        public string $template,
        public array $styleSettings,
        /** The segments it goes to, or null for everyone. */
        public ?array $segmentIds,
        public bool $listsEvents,
        public bool $resetsApprovalOnChange,
    ) {}
}
