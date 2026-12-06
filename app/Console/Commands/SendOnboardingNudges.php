<?php

namespace App\Console\Commands;

use App\Jobs\SendQueuedEmail;
use App\Mail\OnboardingNudge;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Mail\OwnerLocalTime;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Emails accounts that signed up to run a schedule and never created one.
 *
 * More than half of all accounts never create a schedule, and activation is
 * first-session-or-never: 73.5% of first schedules happen within ten minutes of signup, 91%
 * within the hour, and only 5% after a day. Until now nothing at all reached the people who
 * dropped out - there was no welcome or onboarding email of any kind - so the entire tail was
 * unrecoverable by construction.
 *
 * Only organizer-intent accounts are nudged. Someone who signed up to follow a schedule or
 * buy a ticket did not fail to do anything, and telling them to "create your first schedule"
 * would be noise. That matches the cohort definition in GrowthExportService.
 */
class SendOnboardingNudges extends Command
{
    protected $signature = 'app:send-onboarding-nudges
        {--apply : Send the emails. Without this the command only reports.}
        {--now : Ignore the local-morning window for stages 2 and 3. For hand runs and tests; the scheduler never passes it.}';

    protected $description = 'Nudge verified accounts that never created their first schedule';

    /**
     * stage => hours since signup at which it becomes due.
     *
     * Stage 1 follows the signup session itself, while it is still fresh. The other two are spread
     * across the first week rather than packed into three days: the few late activators there are
     * arrive anywhere between day 1 and day 14, and three emails on three of the first four days
     * read as pressure, not help. With the local-morning gate no two of them land on consecutive
     * days.
     */
    private const STAGES = [1 => 1, 2 => 48, 3 => 168];

    /**
     * How many candidates each stage fetches. Larger than the send budget because the
     * local-morning gate runs after the fetch: fetching only as many as can be sent would let
     * accounts outside their morning (oldest first) hide the ones inside it.
     */
    private const CANDIDATE_LIMIT = 1000;

    /**
     * How old a signup may be and still be nudged.
     *
     * Load-bearing, not a tidy-up. Without an upper bound the due-query matches every account
     * ever created, and because the stages run in descending order the whole historical base
     * would receive the STAGE 3 copy - a "last note about your schedule ... this is the last
     * email we will send" to people who never got a first one. A per-run cap alone does not
     * fix that; it only spreads the same blast over more hours.
     *
     * The sequence ends at seven days, so anything much beyond that is already past the moment
     * this exists to catch. The margin is for a scheduler that was down for a while.
     */
    private const MAX_AGE_DAYS = 14;

    /**
     * Ceiling on one run, so a backlog drains over several passes instead of in one burst.
     * The command is scheduled hourly, so the remainder is picked up 60 minutes later.
     */
    private function batch(): int
    {
        return max(1, (int) config('usage.onboarding_nudge_batch', 500));
    }

    public function handle(): int
    {
        if (! config('app.hosted')) {
            $this->info('Skipping: not in hosted mode.');

            return 0;
        }

        $apply = (bool) $this->option('apply');
        $ignoreLocalTime = (bool) $this->option('now');
        $sent = 0;

        // ONE budget for the whole run, not one per stage.
        //
        // Per stage, a stage-3 overflow spilled straight into the stage-2 query in the same run:
        // with 1,500 due accounts, the 500 that missed the stage-3 cut were handed stage 2 and
        // the next 500 stage 1, so those cohorts received all three nudges - including the "last
        // email we will send" - inside three hours. It also made the dry run report 500 while
        // --apply sent 1,500, in the very number an operator reads to decide whether to enable
        // this. Draining in signup order across runs is the behaviour that was wanted.
        $budget = $this->batch();

        // Each account is handled at most once per run, whichever stage claims it first.
        $handled = [];

        // Descending, so an account that has been sitting for days receives the stage that
        // matches where it actually is rather than starting at stage 1 and taking a week to
        // catch up.
        foreach (array_reverse(self::STAGES, true) as $stage => $hours) {
            if ($budget <= 0) {
                break;
            }

            $users = $this->dueForStage($stage, $hours, self::CANDIDATE_LIMIT);

            foreach ($users as $user) {
                if ($budget <= 0) {
                    break;
                }

                if (isset($handled[$user->id])) {
                    continue;
                }

                // Marked BEFORE the morning check, deliberately. An account skipped here is still
                // due this stage, and the lower stages' queries match it too (its stage is below
                // theirs), so leaving it unmarked would hand a week-old account that never got
                // stage 1 the stage 1 copy tonight and "last note" tomorrow morning.
                $handled[$user->id] = true;

                // Stages 2 and 3 go out in the recipient's local morning (OwnerLocalTime), like the
                // activation nudges, rather than at whatever hour the stage fell due. Not claimed
                // outside it, so a run inside their morning picks it up. Stage 1 is exempt: it
                // follows the session they just had.
                if ($stage > 1 && ! $ignoreLocalTime && ! OwnerLocalTime::isMorning($user)) {
                    continue;
                }

                if (! $apply) {
                    $this->line("  would send stage {$stage} to {$user->email}");
                    $sent++;
                    $budget--;

                    continue;
                }

                // Claim the stage BEFORE sending, conditionally. The stage is the only thing
                // stopping a second send, and the two schedulers (routes/console.php and
                // AppController::translateData) hold different mutexes, so a concurrent run can
                // otherwise read the same rows and email everyone twice. A conditional UPDATE is
                // atomic, so exactly one runner claims each row.
                //
                // onboarding_nudge_sent_at rides the same UPDATE: SendActivationNudges reads it to
                // leave a few quiet days after an onboarding email.
                $claimed = User::where('id', $user->id)
                    ->where('onboarding_nudge_stage', '<', $stage)
                    ->update(['onboarding_nudge_stage' => $stage, 'onboarding_nudge_sent_at' => now()]);

                if ($claimed === 0) {
                    continue;
                }

                $budget--;

                try {
                    // Queued, and with the recipient's own language. Sending inline blocked the
                    // hourly chain (this also runs inside a web request), and Mail::to() with a
                    // bare address renders in the CLI locale - so every one of the translations
                    // added alongside this command went unused.
                    SendQueuedEmail::dispatch(
                        new OnboardingNudge($user, $stage),
                        $user->email,
                        null,
                        $user->language_code ?? app()->getLocale()
                    );

                    $this->info("Sent stage {$stage} nudge to {$user->email}.");
                    $sent++;
                } catch (\Exception $e) {
                    // The claim STANDS. Restoring the pre-claim value would move the column
                    // backwards, and it is the only record that a stage was sent: a concurrent
                    // runner that has already delivered stage 1 would have its record erased and
                    // send it again on the next tick. "Only ever moves forward" is the property
                    // that makes a double-fired scheduler safe, and it is worth more than
                    // retrying one nudge - the sequence simply continues at the next stage.
                    $this->error("Failed nudge for {$user->email}: {$e->getMessage()}");
                    Log::error('Failed to send onboarding nudge', [
                        'user_id' => $user->id,
                        'stage' => $stage,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $this->newLine();
        $this->info($apply ? "Onboarding nudges: {$sent} sent." : "DRY RUN - {$sent} would be sent. Re-run with --apply.");

        return 0;
    }

    /**
     * Verified organizer-intent accounts, old enough for this stage, young enough to still be
     * worth reaching, and still with no schedule.
     */
    private function dueForStage(int $stage, int $hours, int $limit)
    {
        return User::query()
            ->whereNotNull('email_verified_at')
            ->where('email', '!=', DemoService::DEMO_EMAIL)
            // An account an operator has shut out (/admin/blocked): its schedules were taken
            // down with it, so without this it reads as someone who never made one.
            ->whereNull('blocked_at')
            // Only ever moves forward, so a re-run or a double-fired scheduler cannot resend.
            ->where('onboarding_nudge_stage', '<', $stage)
            ->where('created_at', '<=', now()->subHours($hours))
            // See MAX_AGE_DAYS: the upper bound is what stops this sweeping the whole users
            // table, not the limit below.
            ->where('created_at', '>=', now()->subDays(self::MAX_AGE_DAYS))
            // Attendee signups (follow / request / ticket / team invite) are not failed
            // organizers; NULL predates intent tracking and is treated as organizer.
            ->where(function ($query) {
                $query->whereNull('signup_intent')->orWhere('signup_intent', 'organizer');
            })
            ->where('is_subscribed', true)
            // Any tie to a schedule at all counts as activated, including a claim that landed
            // them as a follower - matches post_signup_redirect_url()'s roles() check.
            ->whereDoesntHave('roles')
            ->whereDoesntHave('tickets')
            // Oldest first, so a backlog drains in signup order rather than leaving the
            // earliest stalled accounts at the back of every run.
            ->orderBy('created_at')
            ->limit($limit)
            ->get();
    }
}
