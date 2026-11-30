<?php

namespace App\Actions\Newsletters;

/**
 * Take a scheduled newsletter back to a draft, for both doors (NewsletterSendController::cancel()
 * and AdminNewsletterSendController::cancel()). Refused for one that is not scheduled; otherwise
 * the outcome says whether it was a repeat, which the owner's door words as "repeat stopped".
 * docs/REFACTOR_PLAN.md, the newsletter domain.
 */
final class CancelNewsletterSchedule
{
    public function handle(CancelNewsletterScheduleInput $input): CancelNewsletterScheduleOutcome|NewsletterRefused
    {
        $newsletter = $input->newsletter;

        if ($newsletter->status !== 'scheduled') {
            return new NewsletterRefused(NewsletterRefused::NOT_SCHEDULED);
        }

        $wasRepeating = $newsletter->isRepeating();

        if ($input->clearRepeat) {
            // forceFill: repeat is not fillable, and update() would leave it set without a word.
            $newsletter->forceFill([
                'status' => 'draft',
                'scheduled_at' => null,
                'repeat' => null,
            ])->save();
        } else {
            $newsletter->update([
                'status' => 'draft',
                'scheduled_at' => null,
            ]);
        }

        return new CancelNewsletterScheduleOutcome($wasRepeating);
    }
}
