<?php

namespace App\Actions\Newsletters;

use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use Illuminate\Support\Facades\DB;

/** A newsletter becomes variant A of a test, and a copy of it variant B, which is then changed. */
final class CreateAbTest
{
    /** @return Newsletter|NewsletterRefused variant B */
    public function handle(Newsletter $newsletter, CreateAbTestInput $input): Newsletter|NewsletterRefused
    {
        // Read again under its lock: two presses at once made two tests of one newsletter.
        return DB::transaction(function () use ($newsletter, $input) {
            $newsletter = Newsletter::whereKey($newsletter->id)->lockForUpdate()->firstOrFail();

            if ($newsletter->ab_test_id) {
                return new NewsletterRefused(NewsletterRefused::AB_TEST_EXISTS);
            }

            // Each run of a repeating newsletter is its own send; a test of it has nothing to pick
            // a winner for.
            if ($newsletter->isRepeating()) {
                return new NewsletterRefused(NewsletterRefused::REPEAT_AB_TEST);
            }

            if (! in_array($newsletter->status, ['draft', 'scheduled'])) {
                return new NewsletterRefused(NewsletterRefused::ALREADY_SENT);
            }

            $test = NewsletterAbTest::create([
                'role_id' => $newsletter->role_id,
                'name' => mb_substr($newsletter->subject, 0, 255 - mb_strlen(' - A/B Test')).' - A/B Test',
                'test_field' => $input->field,
                'sample_percentage' => $input->samplePercentage,
                'winner_criteria' => $input->winnerCriteria,
                'winner_wait_hours' => $input->waitHours,
                'status' => 'pending',
            ]);

            // A draft again if it was scheduled: a variant goes out with the test and never on its
            // own, and at its time it would have gone to everybody.
            $newsletter->update(['ab_test_id' => $test->id, 'ab_variant' => 'A', 'status' => 'draft', 'scheduled_at' => null]);

            $variantB = $newsletter->replicate(['repeat', 'repeat_parent_id', 'events_as_of', 'send_token']);
            $variantB->ab_variant = 'B';
            $variantB->save();

            return $variantB;
        });
    }
}
