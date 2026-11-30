<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;

/**
 * Copy a newsletter as a new draft, for both doors (NewsletterController::cloneNewsletter() and
 * AdminNewsletterController::cloneNewsletter()): it does not repeat, is not a copy a repeat sent,
 * is on no A/B test and has sent nothing. docs/REFACTOR_PLAN.md, the newsletter domain.
 */
final class CloneNewsletter
{
    public function handle(CloneNewsletterInput $input): Newsletter
    {
        $newsletter = $input->newsletter;

        // A clone is a new draft: it does not repeat, and is not a copy a repeat sent.
        $copy = $newsletter->replicate(['repeat', 'repeat_parent_id', 'events_as_of']);
        if ($input->authorUserId !== null) {
            $copy->user_id = $input->authorUserId;
        }
        $copy->status = 'draft';
        $copy->scheduled_at = null;
        $copy->sent_at = null;
        $copy->sent_count = 0;
        $copy->open_count = 0;
        $copy->click_count = 0;
        $copy->ab_test_id = null;
        $copy->ab_variant = null;
        $copy->send_token = null;
        $copy->save();

        return $copy;
    }
}
