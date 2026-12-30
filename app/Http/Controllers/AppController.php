<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessScheduledNewsletters;
use App\Services\AppUpdateService;
use App\Services\Growth\ReleaseHistory;
use App\Services\Promotions\AdsService;
use App\Services\Promotions\MetaAdsService;
use App\Support\SiteDefaults;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The HTTP cron rail: one address, called by an install that cannot run a cron process, that runs
 * everything routes/console.php schedules. The tiers are the private methods after translateData().
 */
class AppController extends Controller
{
    public function translateData()
    {
        $requestSecret = request()->get('secret');
        $serverSecret = config('app.cron_secret');

        // is_string matters: request()->get() hands back whatever the query string parsed to, so
        // ?secret[]=x yields an ARRAY. An array is truthy, so it sails past the emptiness check and
        // hash_equals() then throws a TypeError - an uncaught 500, from anyone, no secret needed.
        if (! $serverSecret || ! is_string($requestSecret) || $requestSecret === ''
            || ! hash_equals($serverSecret, $requestSecret)) {
            return response()->json(['error' => __('messages.unauthorized')], 403);
        }

        // The default max_execution_time is far shorter than this chain needs, so raise it to match
        // the lock below. Deliberately not 0: many PHP-FPM pools leave request_terminate_timeout
        // unset, so "no limit" really would mean a stuck request pinning a worker forever. This is
        // only a backstop either way - PHP-FPM and the web server's proxy read timeout can still cut
        // the request short, which is why every long-running command carries its own budget.
        @set_time_limit(900);

        // Must outlive the slowest tier below (app:translate is budgeted at 240s) or the next
        // minute's cron tick acquires the lock and runs a second copy alongside this one.
        $lock = Cache::lock('translate_data_lock', 900);
        if (! $lock->get()) {
            return response()->json(['message' => 'Already running'], 200);
        }

        try {
            // An update whose migrations did not run in the process that copied it is finished
            // before any tier runs, so they meet the new schema (AppUpdateService::finishUpdate(),
            // once per installed state; it never raises). An update asked for from the page is the
            // scheduler's alone (App\Services\Updates\BackgroundUpdate); this rail runs one only for
            // automatic updates, and only as its very last step (runAutomaticUpdate()).
            AppUpdateService::finishUpdate();

            // Every catch below is \Throwable, not \Exception.
            //
            // Each tier claims its cache key BEFORE running its commands, so an escaping error does
            // not just fail one command - it skips every command below it in that tier until the
            // key expires. A fatal \Error (a TypeError from a malformed API response, say) is
            // deterministic, so on the daily tier that means the same block silently skipped every
            // day, forever. It would also escape past the heartbeat at the end of this method,
            // which is stamped last precisely so it means "the whole chain ran".
            //
            // === EVERY CALL (every minute) ===
            $this->runEveryCall();

            // === EVERY 5 MINUTES ===
            $this->runEveryFiveMinutes();

            // === EVERY 15 MINUTES ===
            $calendarSyncsRan = $this->runEveryFifteenMinutes();

            // === EVERY 15 MINUTES, A TIER OF ITS OWN ===
            $this->runPrivateCalendarSweep($calendarSyncsRan);

            // === HOURLY ===
            $this->runHourly();

            // === TRANSLATION (every 15 minutes) ===
            $this->runTranslation();

            // === DAILY ===
            $this->runDaily();

            // === DAILY AT 12:00 PM UTC ===
            $this->runDailyAtNoon();

            // === MONTHLY ===
            $this->runMonthly();

            // Scheduler heartbeat, the same key AppServiceProvider writes on every schedule:run
            // tick, so AdminAlertService's scheduler_stalled row reads one signal whichever rail
            // an install is on - or both, mid-cutover.
            //
            // Deliberately the last statement of the try, NOT the finally. The try opens right
            // after the lock is taken, so a finally would stamp "the scheduler is alive" for a
            // request that died on its very first statement - which is precisely the outage a
            // dead-man's switch exists to report. Reaching this line means the whole chain ran.
            Cache::put('scheduler.last_run_at', now()->timestamp, now()->addDay());

            // Per-rail sibling key, so /admin can tell a live worker from a live HTTP cron. This
            // rail is always 'http'; the scheduler rail names itself via config('app.scheduler_rail').
            Cache::put('scheduler.last_run_at.http', now()->timestamp, now()->addDays(7));

            // Which PHP this rail runs on, for the self-updater (AppUpdateService::PHP_SEEN_KEY).
            AppUpdateService::recordPhp('http_cron');

            // What follows the chain, the automatic update last of all (runAfterTheChain()).
            $this->runAfterTheChain();
        } finally {
            $lock->release();
        }

        return response()->json(['success' => true]);
    }

    private function runEveryCall(): void
    {
        // Process scheduled newsletters BEFORE queue:work so newly dispatched
        // SendNewsletterBatch jobs get processed by the queue:work below
        try {
            (new ProcessScheduledNewsletters)();
        } catch (\Throwable $e) {
            $this->commandFailed('ProcessScheduledNewsletters', $e);
        }

        // Process queued jobs (emails, etc.). --sleep=0: Worker::daemon() sleeps BEFORE
        // stopIfNecessary() evaluates stopWhenEmpty, so the default of 3 burns three seconds of
        // every cron request on an empty queue. Keep in sync with routes/console.php.
        try {
            \Artisan::call('queue:work', [
                '--stop-when-empty' => true,
                '--sleep' => 0,
                '--max-time' => 120,
                '--tries' => 3,
            ]);

            // Retry failed jobs. The per-job cap, the cooldown and the per-job error
            // handling all live in the command, shared with the crontab rail in
            // routes/console.php, so this rail's one-minute cadence and that rail's
            // five-minute cadence cannot produce two different retry budgets. Keep the
            // two callers in sync. The command runs its own queue:work when it actually
            // pushed something.
            \Artisan::call('app:retry-failed-jobs');
        } catch (\Throwable $e) {
            // error + report, like every other catch on this rail. This one covers the two
            // commands that run every single minute, so a persistent failure here is the most
            // consequential of the lot - and at warning level with no report() it never
            // reached Sentry at all.
            \Log::error('Queue processing failed: '.$e->getMessage());
            report($e);
        }

        // The venue map's address lookups: at most four a call, a no-op with no address
        // search configured. After the queue, so it never delays mail. Keep in sync with
        // routes/console.php; the lock the two rails share is inside the service.
        try {
            \Artisan::call('app:place-venues');
        } catch (\Throwable $e) {
            $this->commandFailed('app:place-venues', $e);
        }

        // Feeds: the addresses schedules keep reading for events. A feed is due about once
        // an hour, so most calls are one query; a read stops starting new work after 20
        // seconds. On this rail it runs inside this request's own lock, so a read can wait
        // behind a slow tier above it. Keep in sync with routes/console.php; the lock the
        // two rails share is inside the command.
        try {
            \Artisan::call('app:import-feeds');
        } catch (\Throwable $e) {
            $this->commandFailed('app:import-feeds', $e);
        }
    }

    private function runEveryFiveMinutes(): void
    {
        if (! Cache::has('td_5min')) {
            Cache::put('td_5min', true, now()->addMinutes(5));

            // The buyer's mail of a paid sale whose process was stopped before it was queued. First,
            // because somebody who has paid is waiting. Keep in sync with routes/console.php.
            try {
                \Artisan::call('app:queue-owed-mail');
            } catch (\Throwable $e) {
                $this->commandFailed('app:queue-owed-mail', $e);
            }

            if (config('app.hosted')) {
                try {
                    \Artisan::call('app:sync-domain-statuses');
                } catch (\Throwable $e) {
                    $this->commandFailed('app:sync-domain-statuses', $e);
                }
            }

            try {
                \Artisan::call('app:sync-curator-sources');
            } catch (\Throwable $e) {
                $this->commandFailed('app:sync-curator-sources', $e);
            }

            try {
                \Artisan::call('realtime:prune');
            } catch (\Throwable $e) {
                $this->commandFailed('realtime:prune', $e);
            }

            // The vendor map's mail. Keep in sync with routes/console.php; the per-map lock
            // the two rails share is inside VendorClaimNotifier.
            try {
                \Artisan::call('app:send-vendor-map-notices');
            } catch (\Throwable $e) {
                $this->commandFailed('app:send-vendor-map-notices', $e);
            }
        }
    }

    private function runEveryFifteenMinutes(): bool
    {
        $calendarSyncsRan = false;
        if (! Cache::has('td_15min')) {
            Cache::put('td_15min', true, now()->addMinutes(15));
            $calendarSyncsRan = true;

            try {
                \Artisan::call('caldav:sync');
            } catch (\Throwable $e) {
                $this->commandFailed('caldav:sync', $e);
            }

            // Keep in sync with routes/console.php: not on hosted.
            if (! config('app.hosted')) {
                try {
                    \Artisan::call('app:support-chat-sync');
                } catch (\Throwable $e) {
                    $this->commandFailed('app:support-chat-sync', $e);
                }
            }

            try {
                \Artisan::call('microsoft:sync');
            } catch (\Throwable $e) {
                $this->commandFailed('microsoft:sync', $e);
            }

            try {
                \Artisan::call('google:sync');
            } catch (\Throwable $e) {
                $this->commandFailed('google:sync', $e);
            }

            if (MetaAdsService::shouldSync()) {
                try {
                    \Artisan::call('boost:sync');
                } catch (\Throwable $e) {
                    $this->commandFailed('boost:sync', $e);
                }
            }
            try {
                \Artisan::call('boost:expire-pending');
            } catch (\Throwable $e) {
                $this->commandFailed('boost:expire-pending', $e);
            }

            // Gated separately from boost:sync: an operator can run the on-network
            // promotions engine without configuring Meta at all.
            //
            // The gate is the deploy-time master switch, NOT PromotionService::isEnabled().
            // The command settles and refunds prepaid campaigns, so gating it on "is the
            // network serving" would let switching the network off strand advertisers'
            // money. SyncPromotions::handle() reads isEnabled() itself to decide which
            // steps still apply.
            if (AdsService::isEnabled()) {
                try {
                    \Artisan::call('promo:sync');
                } catch (\Throwable $e) {
                    $this->commandFailed('promo:sync', $e);
                }
            }
        }

        return $calendarSyncsRan;
    }

    private function runPrivateCalendarSweep(bool $calendarSyncsRan): void
    {
        // The private-calendar sweep reads a window of event text. In its own tier, and it
        // waits for the next request (the cron calls every minute) when this one already ran
        // the three calendar syncs above, so the two never share a request's time.
        if (! Cache::has('td_exposures') && ! $calendarSyncsRan) {
            Cache::put('td_exposures', true, now()->addMinutes(15));

            try {
                \Artisan::call('calendar:scan-exposures');
            } catch (\Throwable $e) {
                $this->commandFailed('calendar:scan-exposures', $e);
            }
        }
    }

    private function runHourly(): void
    {
        if (! Cache::has('td_hourly')) {
            Cache::put('td_hourly', true, now()->addHour());

            // Catch \Throwable (not just \Exception) so a fatal \Error in one
            // command cannot abort the rest of the hourly block. td_hourly is set
            // up-front, so a mid-chain kill skips everything after it until the next
            // hour - which is why the slow external-API-bound commands run last, and
            // why app:translate has its own tier below rather than sitting in here.
            $this->runHourlyTicketsAndMail();
            $this->runHourlyMoneyAndUpkeep();
        }
    }

    private function runHourlyTicketsAndMail(): void
    {
        try {
            \Artisan::call('app:release-tickets');
        } catch (\Throwable $e) {
            $this->commandFailed('app:release-tickets', $e);
        }
        try {
            \Artisan::call('app:expire-waitlist');
        } catch (\Throwable $e) {
            $this->commandFailed('app:expire-waitlist', $e);
        }
        try {
            \Artisan::call('app:send-graphic-emails');
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-graphic-emails', $e);
        }
        // In the hourly block, not the daily one: the first nudge is due an hour
        // after signup and the window it targets closes fast.
        //
        // Hosted-gated to match routes/console.php. Without the gate a plain selfhost
        // driving cron through this endpoint mails onboarding nudges that the crontab rail
        // deliberately suppresses - and mail cannot be recalled.
        try {
            if (config('app.hosted')) {
                \Artisan::call('app:send-onboarding-nudges', ['--apply' => true]);
            }
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-onboarding-nudges', $e);
        }
        // Keep in sync with routes/console.php, hosted-gated like the onboarding nudges.
        // Hourly because each sends in the owner's own local morning; never --now.
        try {
            if (config('app.hosted')) {
                \Artisan::call('app:send-activation-nudges', ['--apply' => true]);
            }
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-activation-nudges', $e);
        }
        try {
            if (config('app.hosted')) {
                \Artisan::call('app:send-owner-digests', ['--apply' => true]);
            }
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-owner-digests', $e);
        }
        try {
            \Artisan::call('app:send-feedback-requests');
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-feedback-requests', $e);
        }
        // Keep in sync with routes/console.php. Not gated on config('app.hosted'): this
        // keeps a promise made to a guest, and on selfhost the subscribe panel is the only
        // capture surface a signed-out visitor sees. The per-schedule cadence floor
        // (usage.audience_announcement_min_hours) is what bounds how often anyone is
        // mailed; this tier only decides how soon a same-day publish is noticed.
        try {
            \Artisan::call('app:send-event-announcements', ['--apply' => true]);
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-event-announcements', $e);
        }
        // Keep in sync with routes/console.php. Ungated for the same reason as the
        // announcement above: it keeps a promise made to a guest on a public event page,
        // and selfhost is where an unkept one is most visible. Volume is bounded by
        // usage.event_interest_recipient_batch, not by this tier's frequency.
        try {
            \Artisan::call('app:send-event-interest-mail', ['--apply' => true]);
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-event-interest-mail', $e);
        }
        // Keep in sync with routes/console.php: one reminder to confirm a sign-up, every install.
        try {
            \Artisan::call('app:remind-unconfirmed-subscribers', ['--apply' => true]);
        } catch (\Throwable $e) {
            $this->commandFailed('app:remind-unconfirmed-subscribers', $e);
        }
        // Keep in sync with routes/console.php: ticket holders' reminders, every install.
        try {
            \Artisan::call('app:send-ticket-reminders', ['--apply' => true]);
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-ticket-reminders', $e);
        }
        try {
            \Artisan::call('app:send-carpool-reminders');
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-carpool-reminders', $e);
        }
        try {
            \Artisan::call('app:send-appointment-reminders');
        } catch (\Throwable $e) {
            $this->commandFailed('app:send-appointment-reminders', $e);
        }
    }

    private function runHourlyMoneyAndUpkeep(): void
    {
        try {
            // Shared with the crontab scheduler in routes/console.php. That entry point
            // has withoutOverlapping(), but it only serialises the scheduler against
            // itself - an install running both rails would otherwise have two charge
            // loops against the same cards at once. Deliberately not translate_data_lock,
            // which this method already holds around its whole chain.
            $chargeLock = Cache::lock('app_charge_installments_lock', 300);

            if ($chargeLock->get()) {
                try {
                    // Bounded explicitly: this whole hourly block shares one 900s budget,
                    // and a synchronous run of Stripe charges is the one thing here that
                    // can consume it all and starve the commands queued behind. It
                    // resumes next hour.
                    // Budget comes from the signature's own {--max-seconds=120}, on both
                    // rails. Passing it here too was the one argument that differed.
                    \Artisan::call('app:charge-installments');
                } finally {
                    $chargeLock->release();
                }
            }
        } catch (\Throwable $e) {
            $this->commandFailed('app:charge-installments', $e);
        }
        try {
            \Artisan::call('federation:push');
        } catch (\Throwable $e) {
            $this->commandFailed('federation:push', $e);
        }

        if (config('app.hosted')) {
            try {
                \Artisan::call('app:setup-demo');
            } catch (\Throwable $e) {
                $this->commandFailed('app:setup-demo', $e);
            }
        }

        if (config('app.hosted')) {
            try {
                \Artisan::call('app:record-mrr');
            } catch (\Throwable $e) {
                $this->commandFailed('app:record-mrr', $e);
            }
        }

        // After the mail and money commands, so its 20-second budget never pushes them
        // toward the request timeout; see routes/console.php for why it exists.
        try {
            \Artisan::call('app:prune-cache');
        } catch (\Throwable $e) {
            $this->commandFailed('app:prune-cache', $e);
        }

        // The vendor map's private pictures (AI photos after a day). Keep in sync with
        // routes/console.php.
        try {
            \Artisan::call('app:prune-vendor-map-drafts');
        } catch (\Throwable $e) {
            $this->commandFailed('app:prune-vendor-map-drafts', $e);
        }

        // The flyers the flyer maker's Publish left waiting (FlyerHandoff). Keep in sync with
        // routes/console.php.
        try {
            \Artisan::call('app:prune-tool-handoffs');
        } catch (\Throwable $e) {
            $this->commandFailed('app:prune-tool-handoffs', $e);
        }

        // Run the slow one last: federation:maintain downloads images and deletes
        // from object storage, so a timeout in it must not starve the commands above.
        try {
            \Artisan::call('federation:maintain');
        } catch (\Throwable $e) {
            $this->commandFailed('federation:maintain', $e);
        }
    }

    private function runTranslation(): void
    {
        // Its own tier, not part of the hourly block: app:translate is the slowest command
        // here (an AI call plus a cooldown per row) and it used to sit near the end of the
        // hourly chain, so any request killed earlier in that chain silently skipped
        // translation for a whole hour - long enough that newer schedules were never reached.
        //
        // Claim a short window up-front so concurrent minute-ticks cannot double-run, then
        // extend it to the full interval only once the command actually returns. A run killed
        // mid-flight therefore retries on the next tick instead of losing the interval, and
        // because the command orders rows longest-waiting first, each partial run still
        // advances the queue.
        if (! Cache::has('td_translate')) {
            Cache::put('td_translate', true, now()->addMinutes(5));

            // A lock scoped to app:translate ALONE, shared with the crontab scheduler in
            // routes/console.php. An install that runs both entry points otherwise buys every
            // translation in the overlap twice, because both order rows longest-waiting first.
            // Deliberately not translate_data_lock, which this method already holds around
            // its whole once-a-minute chain: borrowing that one would let a 240s translation
            // run block newsletters, queue:work and every reminder.
            $translateLock = Cache::lock('app_translate_lock', 600);

            if ($translateLock->get()) {
                try {
                    \Artisan::call('app:translate', ['--max-seconds' => config('usage.translation_max_seconds', 240)]);
                    Cache::put('td_translate', true, now()->addMinutes(15));
                } catch (\Throwable $e) {
                    $this->commandFailed('app:translate', $e);
                } finally {
                    $translateLock->release();
                }
            }
        }
    }

    private function runDaily(): void
    {
        if (! Cache::has('td_daily')) {
            Cache::put('td_daily', true, now()->endOfDay());

            $this->runDailyUpkeep();
            $this->runDailyByInstallKind();
        }
    }

    private function runDailyUpkeep(): void
    {
        // Keep in sync with routes/console.php. No-ops on nexus, where there is
        // nothing to self-update; it matters on a self-hosted SaaS that drives its
        // cron through this endpoint rather than through schedule:run.
        try {
            \Artisan::call('app:check-version');
        } catch (\Throwable $e) {
            $this->commandFailed('app:check-version', $e);
        }

        // Keeps the stored GitHub star count warm so the "star us" badges never make an
        // outbound call during a page render. Keep in sync with routes/console.php. Runs
        // on nexus ONLY, and that gate lives inside the command rather than here.
        try {
            \Artisan::call('app:check-github-stars');
        } catch (\Throwable $e) {
            $this->commandFailed('app:check-github-stars', $e);
        }

        // Republish the admin translation manager's overrides from the database onto this
        // container's disk. config('app.lang_overrides_path') defaults to storage/app/lang, which is
        // per-container and does not survive a deploy - so on any host with more than one container,
        // or any host that redeploys, a process that never republishes serves the base English strings
        // instead of the operator's edits. Cheap and idempotent: it rewrites files from rows.
        // Keep in sync with routes/console.php.
        // Passes --no-prune: publishAll()'s prune deletes any managed file not backed by a DB row, and
        // adoptFileOverrides() swallows a parse error and creates none - so a hand-made override file
        // with one typo would be deleted by cron within a day. Unattended runs write, never delete.
        try {
            \Artisan::call('translations:publish', ['--no-prune' => true]);
        } catch (\Throwable $e) {
            $this->commandFailed('translations:publish', $e);
        }
        try {
            \Artisan::call('google:refresh-webhooks');
        } catch (\Throwable $e) {
            $this->commandFailed('google:refresh-webhooks', $e);
        }
        try {
            \Artisan::call('microsoft:refresh-webhooks');
        } catch (\Throwable $e) {
            $this->commandFailed('microsoft:refresh-webhooks', $e);
        }
        try {
            \Artisan::call('audit:prune');
        } catch (\Throwable $e) {
            $this->commandFailed('audit:prune', $e);
        }
        try {
            \Artisan::call('app:cleanup-webhook-deliveries');
        } catch (\Throwable $e) {
            $this->commandFailed('app:cleanup-webhook-deliveries', $e);
        }
        try {
            \Artisan::call('app:cleanup-backups');
        } catch (\Throwable $e) {
            $this->commandFailed('app:cleanup-backups', $e);
        }
        // Unsaved gallery uploads. Keep in sync with routes/console.php.
        try {
            \Artisan::call('app:prune-gallery-drafts');
        } catch (\Throwable $e) {
            $this->commandFailed('app:prune-gallery-drafts', $e);
        }
        // Personal data past its retention period. Keep in sync with routes/console.php.
        try {
            \Artisan::call('app:prune-personal-data');
        } catch (\Throwable $e) {
            $this->commandFailed('app:prune-personal-data', $e);
        }
        // Not hosted-gated: a selfhost install with a YouTube key gets the same rot.
        try {
            \Artisan::call('app:recheck-video-embeds');
        } catch (\Throwable $e) {
            $this->commandFailed('app:recheck-video-embeds', $e);
        }
    }

    private function runDailyByInstallKind(): void
    {
        // The boost partners' monthly fee. Keep in sync with routes/console.php.
        if (config('app.hosted')) {
            try {
                \Artisan::call('boost:charge-statements');
            } catch (\Throwable $e) {
                $this->commandFailed('boost:charge-statements', $e);
            }
        }

        // The blog is the marketing site's, so it is written on the nexus only: a
        // selfhosted SaaS is hosted too, and these were publishing Event Schedule's SEO
        // posts to its own blog on its own AI key.
        if (config('app.is_nexus')) {
            try {
                \Artisan::call('app:generate-sub-audience-blog');
            } catch (\Throwable $e) {
                $this->commandFailed('app:generate-sub-audience-blog', $e);
            }
            try {
                \Artisan::call('app:generate-daily-blog-post');
            } catch (\Throwable $e) {
                $this->commandFailed('app:generate-daily-blog-post', $e);
            }
        }

        // Sites that may be serving a copy of the marketing pages. Keep in sync with
        // routes/console.php.
        if (config('app.is_nexus')) {
            try {
                \Artisan::call('app:check-marketing-copies');
            } catch (\Throwable $e) {
                $this->commandFailed('app:check-marketing-copies', $e);
            }
        }

        if (config('app.hosted')) {
            try {
                \Artisan::call('app:send-subscription-reminders');
            } catch (\Throwable $e) {
                $this->commandFailed('app:send-subscription-reminders', $e);
            }
            try {
                \Artisan::call('app:process-referral-credits');
            } catch (\Throwable $e) {
                $this->commandFailed('app:process-referral-credits', $e);
            }
        }

        if (! config('app.hosted')) {
            try {
                \Artisan::call('app:import-curator-events');
            } catch (\Throwable $e) {
                $this->commandFailed('app:import-curator-events', $e);
            }
        }

        // What an event counts beside its sales, compared with the sales. The last of the day's: it reads
        // every ticket type. Keep in sync with routes/console.php.
        try {
            \Artisan::call('app:check-data', ['check' => 'sales-books', '--keep' => true]);
        } catch (\Throwable $e) {
            $this->commandFailed('app:check-data', $e);
        }
    }

    private function runDailyAtNoon(): void
    {
        if (now()->hour >= 12 && ! Cache::has('notified_pending_today')) {
            try {
                \Artisan::call('app:notify-request-changes');
            } catch (\Throwable $e) {
                $this->commandFailed('app:notify-request-changes', $e);
            }
            try {
                \Artisan::call('app:notify-fan-content-changes');
            } catch (\Throwable $e) {
                $this->commandFailed('app:notify-fan-content-changes', $e);
            }
            try {
                \Artisan::call('app:notify-poll-option-changes');
            } catch (\Throwable $e) {
                $this->commandFailed('app:notify-poll-option-changes', $e);
            }
            Cache::put('notified_pending_today', true, now()->endOfDay());
        }
    }

    private function runMonthly(): void
    {
        if (! Cache::has('td_monthly')) {
            Cache::put('td_monthly', true, now()->addMonth());

            try {
                \Artisan::call('app:update-geoip');
            } catch (\Throwable $e) {
                $this->commandFailed('app:update-geoip', $e);
            }
        }
    }

    /**
     * After every tier and the heartbeat: the release's date, the install's defaults, and then the
     * automatic update, which may install a release in this request and so comes last of all.
     */
    private function runAfterTheChain(): void
    {
        // Dates the release, as the scheduler rail's heartbeat does (growth meta.releases).
        try {
            ReleaseHistory::touch();
        } catch (\Throwable $e) {
            report($e);
        }

        // A selfhost install's defaults, as the scheduler rail's start does (App\Support\SiteDefaults).
        try {
            SiteDefaults::tick();
        } catch (\Throwable $e) {
            report($e);
        }

        // Last of all: it may install an update in this request (runAutomaticUpdate()).
        $this->runAutomaticUpdate();
    }

    /**
     * Automatic updates (App\Services\Updates\AutomaticUpdates), hourly. Where no scheduler runs here
     * to hand it to, the update runs in this request, as the Update button's does, so this is the last
     * thing translateData() does: the process that copies a release in still holds the old classes.
     * Keep in sync with routes/console.php. Never on hosted.
     */
    private function runAutomaticUpdate(): void
    {
        if (! Cache::has('td_auto_update')) {
            Cache::put('td_auto_update', true, now()->addHour());

            if (! config('app.hosted')) {
                try {
                    \Artisan::call('app:auto-update');
                } catch (\Throwable $e) {
                    $this->commandFailed('app:auto-update', $e);
                }
            }
        }
    }

    /** One scheduled command failing is recorded, and never stops the ones after it. */
    private function commandFailed(string $command, \Throwable $e): void
    {
        \Log::error('Scheduled command '.$command.' failed: '.$e->getMessage());
        report($e);
    }
}
