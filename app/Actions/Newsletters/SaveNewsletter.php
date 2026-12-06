<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Services\Newsletters\NewsletterService;

/**
 * Write a newsletter from the builder, new or existing, for both doors (NewsletterController and
 * AdminNewsletterController, store() and update()). Each door keeps what is its own: who may,
 * the newsletter it finds, the refusals it gives before validating (already sent; in review on a
 * schedule's), the validation and sanitizing, and the answer. docs/REFACTOR_PLAN.md, the
 * newsletter domain.
 */
final class SaveNewsletter
{
    public function __construct(private NewsletterService $service) {}

    public function handle(SaveNewsletterInput $input): Newsletter
    {
        $fields = [
            'subject' => $input->subject,
            'blocks' => $input->blocks,
            'template' => $input->template,
            'style_settings' => $input->styleSettings,
            'segment_ids' => $input->segmentIds,
        ];

        if ($input->newsletter === null) {
            $newsletter = Newsletter::create([
                'role_id' => $input->role?->id,
                'user_id' => $input->authorUserId,
                'type' => $input->role ? 'schedule' : 'admin',
            ] + $fields + ['status' => 'draft']);

            if ($input->listsEvents) {
                // Derive event_ids from blocks for the send pipeline
                $newsletter->event_ids = $this->service->deriveEventIds($newsletter);
                $newsletter->save();
            }

            return $newsletter;
        }

        $newsletter = $input->newsletter;

        // What an operator approved: its words and who it goes to. Read before the save.
        $approvedAs = fn (Newsletter $n) => json_encode([
            (string) $n->subject,
            (string) (($n->style_settings ?? [])['previewText'] ?? ''),
            $n->blocks ?? [],
            array_values(array_map('intval', $n->segment_ids ?? [])),
        ]);
        $before = $input->resetsApprovalOnChange && $newsletter->approved_at ? $approvedAs($newsletter) : null;

        $newsletter->update($fields);

        // An operator approved the newsletter they read: a change to what it says or who it goes
        // to is not that one. A save that changed neither (the design, a re-save) keeps it.
        if ($before !== null && $before !== $approvedAs($newsletter->fresh())) {
            $newsletter->approved_at = null;
        }

        if ($input->listsEvents) {
            // Derive event_ids from blocks
            $newsletter->event_ids = $this->service->deriveEventIds($newsletter);
        }

        if ($input->listsEvents || $input->resetsApprovalOnChange) {
            $newsletter->save();
        }

        return $newsletter;
    }
}
