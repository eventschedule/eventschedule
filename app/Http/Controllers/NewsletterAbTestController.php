<?php

namespace App\Http\Controllers;

use App\Jobs\EvaluateAbTestWinner;
use App\Jobs\SendNewsletterBatch;
use App\Models\Newsletter;
use App\Models\NewsletterAbTest;
use App\Models\NewsletterRecipient;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Newsletters\NewsletterService;
use App\Services\Schedules\ScheduleLimits;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A schedule newsletter's A/B test: making the second variant, and sending the test.
 *
 * Moved verbatim out of NewsletterController (docs/REFACTOR_PLAN.md, the newsletter split).
 */
class NewsletterAbTestController extends Controller
{
    use Traits\ChecksNewsletterSends;
    use Traits\ScopesNewsletterToSchedule;

    public function createAbTest(Request $request, string $hash)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if ($newsletter->ab_test_id) {
            return back()->with('error', __('messages.ab_test_already_exists'));
        }

        // Each run of a repeating newsletter is its own send; a test of it has nothing to pick
        // a winner for.
        if ($newsletter->isRepeating()) {
            return back()->with('error', __('messages.newsletter_repeat_no_ab_test'));
        }

        $validated = $request->validate([
            'test_field' => 'required|in:subject,blocks',
            'sample_percentage' => 'required|integer|min:5|max:50',
            'winner_criteria' => 'required|in:open_rate,click_rate',
            'winner_wait_hours' => 'required|integer|min:1|max:72',
        ]);

        $abTest = NewsletterAbTest::create([
            'role_id' => $role->id,
            'name' => $newsletter->subject.' - A/B Test',
            'test_field' => $validated['test_field'],
            'sample_percentage' => $validated['sample_percentage'],
            'winner_criteria' => $validated['winner_criteria'],
            'winner_wait_hours' => $validated['winner_wait_hours'],
            'status' => 'pending',
        ]);

        // Set the original as variant A
        $newsletter->update([
            'ab_test_id' => $abTest->id,
            'ab_variant' => 'A',
        ]);

        // Create variant B as a copy
        $variantB = $newsletter->replicate(['repeat', 'repeat_parent_id', 'events_as_of']);
        $variantB->ab_test_id = $abTest->id;
        $variantB->ab_variant = 'B';
        $variantB->status = 'draft';
        $variantB->send_token = null;
        $variantB->save();

        return redirect()->route('newsletter.edit', [
            'hash' => UrlUtils::encodeId($variantB->id),
            'role_id' => UrlUtils::encodeId($role->id),
        ])->with('status', __('messages.ab_test_created'));
    }

    public function sendAbTest(Request $request, string $hash, NewsletterService $service)
    {
        $this->authorizeAccess();
        $role = $this->getRole($request);

        if (! (new ScheduleLimits($role))->canSendNewsletter()) {
            $limit = (new ScheduleLimits($role))->newsletterLimit();
            $used = (new ScheduleLimits($role))->newslettersSentThisMonth();

            return back()->with('error', __('messages.newsletter_limit_reached', ['used' => $used, 'limit' => $limit]));
        }

        $newsletter = Newsletter::where('role_id', $role->id)
            ->where('id', UrlUtils::decodeId($hash))
            ->firstOrFail();

        if (! in_array($newsletter->status, ['draft', 'scheduled'])) {
            return back()->with('error', __('messages.newsletter_already_sent'));
        }

        if (! $newsletter->ab_test_id) {
            return back()->with('error', __('messages.no_ab_test'));
        }

        if ($this->mailPaused($role)) {
            return back()->with('error', __('messages.mail_paused_send'));
        }

        $abTest = $newsletter->abTest;

        if (! $abTest) {
            return back()->with('error', __('messages.no_ab_test'));
        }

        // EvaluateAbTestWinner waits hours for opens and clicks; the sync driver ignores the delay
        // and would pick a winner from a sample nobody has had time to open.
        if (config('queue.default') === 'sync') {
            return back()->with('error', __('messages.ab_test_needs_queue'));
        }

        $updated = NewsletterAbTest::where('id', $abTest->id)
            ->where('status', 'pending')
            ->update(['status' => 'sending']);

        if ($updated === 0) {
            return back()->with('error', __('messages.ab_test_already_sent'));
        }

        $abTest->refresh();
        // A variant that was deleted is not one of the two any more.
        $variants = $abTest->newsletters->where('status', '!=', 'cancelled')->values();

        // Every refusal from here on gives the test back, or it stayed "sending" with nothing sent
        // and could never be sent again.
        if ($variants->whereIn('ab_variant', ['A', 'B'])->count() < 2) {
            $abTest->update(['status' => 'pending']);

            return back()->with('error', __('messages.ab_test_needs_variants'));
        }

        // Resolve full recipient list: variant A's audience, whichever variant the test was sent
        // from. Variant B's builder does not offer its own (a copy of A's from when it was made).
        $variantA = $variants->firstWhere('ab_variant', 'A') ?? $newsletter;
        $allRecipients = $service->resolveRecipients($role, $variantA->segment_ids ?? []);

        if ($refusal = $this->onlyUnsolicited($role, $variantA->segment_ids ?? [], $allRecipients->count(), $service)) {
            $abTest->update(['status' => 'pending']);

            return back()->with('error', $refusal);
        }

        if ($allRecipients->isEmpty()) {
            $abTest->update(['status' => 'pending']);

            return back()->with('error', __('messages.newsletter_no_recipients'));
        }

        // A test is two newsletters and a winner sent hours later, which a review cannot hold
        // in one piece: while either variant would be held (AudienceMailGuard, rule B), it is
        // refused, and the first newsletter goes as a plain one.
        foreach ($variants->whereIn('ab_variant', ['A', 'B']) as $variant) {
            $variant->setRelation('role', $role);
            if (AudienceMailGuard::reviewReason($variant, $allRecipients->count(), auth()->user())) {
                $abTest->update(['status' => 'pending']);

                return back()->with('error', __('messages.ab_test_needs_review'));
            }
        }

        // Scaled to the audience, exactly like send() and schedule(). Checked here rather than up
        // front because the recipient count is what decides it - leaving this one on the strict
        // gate meant an unverified schedule with eight subscribers could send a normal newsletter
        // but was hard-refused on an A/B test, with no explanation and no path forward.
        if ($this->requiresNewsletterVerification($role, $allRecipients->count())) {
            $abTest->update(['status' => 'pending']);

            return back()->with('error', __('messages.newsletter_requires_verification', ['limit' => (int) config('usage.audience_mail_unverified_max_recipients', 50)]));
        }

        // Check if total recipients would exceed the email limit
        $limit = (new ScheduleLimits($role))->newsletterLimit();
        if ($limit !== null) {
            $used = (new ScheduleLimits($role))->newslettersSentThisMonth();
            if ($used + $allRecipients->count() > $limit) {
                $abTest->update(['status' => 'pending']);
                $remaining = max(0, $limit - $used);

                return back()->with('error', __('messages.newsletter_email_limit_exceeded', [
                    'count' => $allRecipients->count(),
                    'remaining' => $remaining,
                ]));
            }
        }

        $sampleSize = (int) ceil($allRecipients->count() * ($abTest->sample_percentage / 100));
        $sample = $allRecipients->random(min($sampleSize, $allRecipients->count()));

        // Split sample between variants
        $halfSize = (int) ceil($sample->count() / 2);
        $sampleA = $sample->slice(0, $halfSize)->values();
        $sampleB = $sample->slice($halfSize)->values();

        // Send each variant to its sample
        $variantData = [
            ['newsletter' => $variants->where('ab_variant', 'A')->first(), 'recipients' => $sampleA],
            ['newsletter' => $variants->where('ab_variant', 'B')->first(), 'recipients' => $sampleB],
        ];

        // One instant for both variants, which the remainder inherits (replicate()): an Events
        // block with a date range lists the same events to every reader of the test.
        $eventsAsOf = now()->format('Y-m-d H:i:s');

        DB::beginTransaction();
        try {
            foreach ($variantData as $variant) {
                $vn = $variant['newsletter'];

                // Atomic status update to prevent double-send on double-click
                $updated = Newsletter::where('id', $vn->id)
                    ->whereIn('status', ['draft', 'scheduled'])
                    ->whereNull('repeat')
                    ->update(['status' => 'sending', 'send_token' => Str::random(64), 'events_as_of' => $eventsAsOf]);

                if ($updated === 0) {
                    continue;
                }

                $vn->refresh();

                $chunk = [];
                foreach ($variant['recipients'] as $recipient) {
                    $chunk[] = [
                        'newsletter_id' => $vn->id,
                        'user_id' => $recipient->user_id,
                        'email' => $recipient->email,
                        'name' => $recipient->name,
                        'token' => Str::random(64),
                        'status' => 'pending',
                    ];
                    if (count($chunk) >= 500) {
                        NewsletterRecipient::insert($chunk);
                        $chunk = [];
                    }
                }
                if (! empty($chunk)) {
                    NewsletterRecipient::insert($chunk);
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            // Reset variant statuses
            foreach ($variantData as $variant) {
                $variant['newsletter']?->update(['status' => 'draft', 'send_token' => null]);
            }
            $abTest->update(['status' => 'pending']);
            report($e);

            return back()->with('error', __('messages.newsletter_send_failed'));
        }

        // Dispatch batch jobs outside the transaction
        foreach ($variantData as $variant) {
            $vn = $variant['newsletter'];
            if ($vn->status !== 'sending') {
                continue;
            }

            $batchIndex = 0;
            NewsletterRecipient::where('newsletter_id', $vn->id)
                ->where('status', 'pending')
                ->chunkById(50, function ($recipientChunk) use ($vn, &$batchIndex) {
                    SendNewsletterBatch::dispatch($vn->id, $recipientChunk->pluck('id')->toArray())
                        ->delay(now()->addSeconds($batchIndex * 15));
                    $batchIndex++;
                });
        }

        // Schedule winner evaluation
        EvaluateAbTestWinner::dispatch($abTest->id)
            ->delay(now()->addHours($abTest->winner_wait_hours));

        return redirect()->route('newsletter.index', $this->roleIdParam($role))
            ->with('status', __('messages.ab_test_sending'));
    }
}
