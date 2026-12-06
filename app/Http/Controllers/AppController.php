<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessScheduledNewsletters;
use App\Models\Role;
use App\Models\User;
use App\Services\AdsService;
use App\Services\AppUpdateService;
use App\Services\MetaAdsService;
use App\Services\Schedules\ScheduleAccess;
use App\Support\SiteDefaults;
use App\Utils\ReleaseHistory;
use App\Utils\UrlUtils;
use App\View\Schedules\ScheduleLook;
use Codedge\Updater\UpdaterManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AppController extends Controller
{
    /** Under storage/app; app:prune-personal-data deletes files older than the TTL. */
    public const YOUTUBE_THUMB_CACHE_DIR = 'youtube_thumb_cache';

    public const YOUTUBE_THUMB_TTL_DAYS = 30;

    /**
     * The Settings > App Update action.
     *
     * The route is registered on every install and authorized here instead, so a route-cached
     * selfhost cannot freeze a stale registration and so the section stays renderable under
     * phpunit (which pins IS_NEXUS=true). On a multi-tenant self-hosted SaaS the route also
     * carries the 'admin' middleware.
     *
     * Every exit lands back on Settings. The admin panel has its own action,
     * AdminAppUpdateController::appUpdateRun(), because an operator who started in /admin should not be
     * thrown out to their profile.
     */
    public function update(Request $request, UpdaterManager $updater, AppUpdateService $appUpdate)
    {
        if (! can_self_update()) {
            abort(404);
        }

        if (is_demo_mode()) {
            return redirect()->to(route('profile.edit').'#section-app')->with('error', __('messages.demo_mode_restriction'));
        }

        $result = $appUpdate->startUpdate($updater);

        // The page that is watching asks how it is going (updateStatus()), and loads again when it ends.
        if ($request->expectsJson()) {
            // An error it has no record of (one is already running, a lock that cannot be taken).
            if ($result['status'] === 'error' && $appUpdate->progressForPage() === null) {
                session()->flash('error', $result['message']);
            }

            return response()->json(['status' => $result['status']]);
        }

        // Files it cannot write: the section says so, with the commands, in place of the button.
        if (isset($result['blocked'])) {
            return redirect()->to(route('profile.edit').'#section-app')->with(AppUpdateService::BLOCKED_FLASH, $result['blocked']);
        }

        return redirect()->to(route('profile.edit').'#section-app')
            ->with(in_array($result['status'], ['updated', 'queued'], true) ? 'message' : 'error', $result['message']);
    }

    /**
     * How the update is going, for whichever App Update page is watching it. It changes nothing but
     * what opening the page would: an update whose files are in is finished (finishUpdate()).
     */
    public function updateStatus(AppUpdateService $appUpdate)
    {
        if (! can_self_update()) {
            abort(404);
        }

        $appUpdate->readNewFiles();
        $status = $appUpdate->progressForPage();

        if (($status['step'] ?? null) === 'finishing') {
            AppUpdateService::finishUpdate(fromPage: true);
            $status = $appUpdate->progressForPage();
        }

        return response()->json(['status' => $status === null ? null : array_intersect_key($status, array_flip(['active', 'label', 'detail', 'percent']))]);
    }

    /**
     * Check again, from either App Update page: forget the pages' walk of the files, so a fix made
     * on the server shows now and not when the walk runs out, and go back to the page it came from.
     */
    public function checkFilesAgain(Request $request, AppUpdateService $appUpdate)
    {
        if (! can_self_update()) {
            abort(404);
        }

        $appUpdate->forgetFilesCheck();

        return $request->input('from') === 'admin' && auth()->user()->isAdmin()
            ? redirect()->route('admin.app_update')
            : redirect()->to(route('profile.edit').'#section-app');
    }

    /**
     * The dashboard's update card, hidden by this person for the version it showed: only that
     * version, and only while it is the one waiting, so a release that came out after the page was
     * drawn is still announced.
     */
    public function hideUpdateCard(Request $request, AppUpdateService $appUpdate)
    {
        if (! can_self_update()) {
            abort(404);
        }

        $version = (string) $request->input('version');

        if ($appUpdate->isUpdateAvailable() && $version === (string) $appUpdate->cachedVersionAvailable()) {
            $appUpdate->hideCardFor($request->user(), $version);
        }

        return redirect()->route('home');
    }

    public function setup()
    {
        return view('setup');
    }

    public function testDatabase(Request $request)
    {
        // This endpoint is only available for self-hosted setups (not on hosted platform)
        // and should only be used during initial configuration
        if (config('app.hosted')) {
            return response()->json(['success' => false, 'error' => 'Not available'], 403);
        }

        // Only the setup wizard asks this, and only before the install has an account. Open to
        // every signed-in person after that, it had the server open a connection to any host and
        // port they named, on a route that is outside the CSRF check.
        try {
            $hasUsers = User::exists();
        } catch (\Throwable $e) {
            // Table may not exist yet during initial setup
            $hasUsers = false;
        }
        if ($hasUsers) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        $host = $request->input('host');
        $port = $request->input('port');
        $database = $request->input('database');
        $username = $request->input('username');
        $password = $request->input('password');

        try {
            $connection = @mysqli_connect($host, $username, $password, $database, (int) $port);
            if (! $connection) {
                // Don't expose detailed MySQL errors - they can reveal server information
                \Log::warning('Database connection test failed', ['host' => $host, 'error' => mysqli_connect_error()]);

                return response()->json(['success' => false, 'error' => 'Unable to connect to database. Please check your credentials.']);
            }

            // After successful connection, check for existing users
            try {
                $result = mysqli_query($connection, 'SELECT COUNT(*) as count FROM users');
                if ($result) {
                    $row = mysqli_fetch_assoc($result);
                    if ($row && (int) $row['count'] > 0) {
                        mysqli_close($connection);

                        return response()->json(['success' => true, 'has_existing_user' => true]);
                    }
                }
            } catch (\Exception $e) {
                // Table doesn't exist - that's fine, it's a fresh database
            }

            mysqli_close($connection);
        } catch (\Exception $e) {
            \Log::warning('Database connection test exception', ['host' => $host, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => 'Unable to connect to database. Please check your credentials.']);
        }

        return response()->json(['success' => true]);
    }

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
            // once per installed state; it never raises). The update itself is never run here: this
            // is a web request, as short-lived as the page's own, so an install with only this rail
            // updates from the page (App\Services\Updates\BackgroundUpdate, the scheduler's alone).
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
            \Log::error('Scheduled command ProcessScheduledNewsletters failed: '.$e->getMessage());
            report($e);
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
            \Log::error('Scheduled command app:place-venues failed: '.$e->getMessage());
            report($e);
        }

        // Feeds: the addresses schedules keep reading for events. A feed is due about once
        // an hour, so most calls are one query; a read stops starting new work after 20
        // seconds. On this rail it runs inside this request's own lock, so a read can wait
        // behind a slow tier above it. Keep in sync with routes/console.php; the lock the
        // two rails share is inside the command.
        try {
            \Artisan::call('app:import-feeds');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:import-feeds failed: '.$e->getMessage());
            report($e);
        }
    }

    private function runEveryFiveMinutes(): void
    {
        if (! Cache::has('td_5min')) {
            Cache::put('td_5min', true, now()->addMinutes(5));

            if (config('app.hosted')) {
                try {
                    \Artisan::call('app:sync-domain-statuses');
                } catch (\Throwable $e) {
                    \Log::error('Scheduled command app:sync-domain-statuses failed: '.$e->getMessage());
                    report($e);
                }
            }

            try {
                \Artisan::call('app:sync-curator-sources');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:sync-curator-sources failed: '.$e->getMessage());
                report($e);
            }

            try {
                \Artisan::call('realtime:prune');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command realtime:prune failed: '.$e->getMessage());
                report($e);
            }

            // The vendor map's mail. Keep in sync with routes/console.php; the per-map lock
            // the two rails share is inside VendorClaimNotifier.
            try {
                \Artisan::call('app:send-vendor-map-notices');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:send-vendor-map-notices failed: '.$e->getMessage());
                report($e);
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
                \Log::error('Scheduled command caldav:sync failed: '.$e->getMessage());
                report($e);
            }

            // Keep in sync with routes/console.php: not on hosted.
            if (! config('app.hosted')) {
                try {
                    \Artisan::call('app:support-chat-sync');
                } catch (\Throwable $e) {
                    \Log::error('Scheduled command app:support-chat-sync failed: '.$e->getMessage());
                    report($e);
                }
            }

            try {
                \Artisan::call('microsoft:sync');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command microsoft:sync failed: '.$e->getMessage());
                report($e);
            }

            try {
                \Artisan::call('google:sync');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command google:sync failed: '.$e->getMessage());
                report($e);
            }

            if (MetaAdsService::shouldSync()) {
                try {
                    \Artisan::call('boost:sync');
                } catch (\Throwable $e) {
                    \Log::error('Scheduled command boost:sync failed: '.$e->getMessage());
                    report($e);
                }
            }
            try {
                \Artisan::call('boost:expire-pending');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command boost:expire-pending failed: '.$e->getMessage());
                report($e);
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
                    \Log::error('Scheduled command promo:sync failed: '.$e->getMessage());
                    report($e);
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
                \Log::error('Scheduled command calendar:scan-exposures failed: '.$e->getMessage());
                report($e);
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
            \Log::error('Scheduled command app:release-tickets failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('app:expire-waitlist');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:expire-waitlist failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('app:send-graphic-emails');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-graphic-emails failed: '.$e->getMessage());
            report($e);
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
            \Log::error('Scheduled command app:send-onboarding-nudges failed: '.$e->getMessage());
            report($e);
        }
        // Keep in sync with routes/console.php, hosted-gated like the onboarding nudges.
        // Hourly because each sends in the owner's own local morning; never --now.
        try {
            if (config('app.hosted')) {
                \Artisan::call('app:send-activation-nudges', ['--apply' => true]);
            }
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-activation-nudges failed: '.$e->getMessage());
            report($e);
        }
        try {
            if (config('app.hosted')) {
                \Artisan::call('app:send-owner-digests', ['--apply' => true]);
            }
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-owner-digests failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('app:send-feedback-requests');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-feedback-requests failed: '.$e->getMessage());
            report($e);
        }
        // Keep in sync with routes/console.php. Not gated on config('app.hosted'): this
        // keeps a promise made to a guest, and on selfhost the subscribe panel is the only
        // capture surface a signed-out visitor sees. The per-schedule cadence floor
        // (usage.audience_announcement_min_hours) is what bounds how often anyone is
        // mailed; this tier only decides how soon a same-day publish is noticed.
        try {
            \Artisan::call('app:send-event-announcements', ['--apply' => true]);
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-event-announcements failed: '.$e->getMessage());
            report($e);
        }
        // Keep in sync with routes/console.php. Ungated for the same reason as the
        // announcement above: it keeps a promise made to a guest on a public event page,
        // and selfhost is where an unkept one is most visible. Volume is bounded by
        // usage.event_interest_recipient_batch, not by this tier's frequency.
        try {
            \Artisan::call('app:send-event-interest-mail', ['--apply' => true]);
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-event-interest-mail failed: '.$e->getMessage());
            report($e);
        }
        // Keep in sync with routes/console.php: ticket holders' reminders, every install.
        try {
            \Artisan::call('app:send-ticket-reminders', ['--apply' => true]);
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-ticket-reminders failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('app:send-carpool-reminders');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-carpool-reminders failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('app:send-appointment-reminders');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:send-appointment-reminders failed: '.$e->getMessage());
            report($e);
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
            \Log::error('Scheduled command app:charge-installments failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('federation:push');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command federation:push failed: '.$e->getMessage());
            report($e);
        }

        if (config('app.hosted')) {
            try {
                \Artisan::call('app:setup-demo');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:setup-demo failed: '.$e->getMessage());
                report($e);
            }
        }

        if (config('app.hosted')) {
            try {
                \Artisan::call('app:record-mrr');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:record-mrr failed: '.$e->getMessage());
                report($e);
            }
        }

        // After the mail and money commands, so its 20-second budget never pushes them
        // toward the request timeout; see routes/console.php for why it exists.
        try {
            \Artisan::call('app:prune-cache');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:prune-cache failed: '.$e->getMessage());
            report($e);
        }

        // The vendor map's private pictures (AI photos after a day). Keep in sync with
        // routes/console.php.
        try {
            \Artisan::call('app:prune-vendor-map-drafts');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:prune-vendor-map-drafts failed: '.$e->getMessage());
            report($e);
        }

        // Run the slow one last: federation:maintain downloads images and deletes
        // from object storage, so a timeout in it must not starve the commands above.
        try {
            \Artisan::call('federation:maintain');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command federation:maintain failed: '.$e->getMessage());
            report($e);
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
                    \Log::error('Scheduled command app:translate failed: '.$e->getMessage());
                    report($e);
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
            \Log::error('Scheduled command app:check-version failed: '.$e->getMessage());
            report($e);
        }

        // Keeps the stored GitHub star count warm so the "star us" badges never make an
        // outbound call during a page render. Keep in sync with routes/console.php. Runs
        // on nexus ONLY, and that gate lives inside the command rather than here.
        try {
            \Artisan::call('app:check-github-stars');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:check-github-stars failed: '.$e->getMessage());
            report($e);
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
            \Log::error('Scheduled command translations:publish failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('google:refresh-webhooks');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command google:refresh-webhooks failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('microsoft:refresh-webhooks');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command microsoft:refresh-webhooks failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('audit:prune');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command audit:prune failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('app:cleanup-webhook-deliveries');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:cleanup-webhook-deliveries failed: '.$e->getMessage());
            report($e);
        }
        try {
            \Artisan::call('app:cleanup-backups');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:cleanup-backups failed: '.$e->getMessage());
            report($e);
        }
        // Unsaved gallery uploads. Keep in sync with routes/console.php.
        try {
            \Artisan::call('app:prune-gallery-drafts');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:prune-gallery-drafts failed: '.$e->getMessage());
            report($e);
        }
        // Personal data past its retention period. Keep in sync with routes/console.php.
        try {
            \Artisan::call('app:prune-personal-data');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:prune-personal-data failed: '.$e->getMessage());
            report($e);
        }
        // Not hosted-gated: a selfhost install with a YouTube key gets the same rot.
        try {
            \Artisan::call('app:recheck-video-embeds');
        } catch (\Throwable $e) {
            \Log::error('Scheduled command app:recheck-video-embeds failed: '.$e->getMessage());
            report($e);
        }
    }

    private function runDailyByInstallKind(): void
    {
        // The boost partners' monthly fee. Keep in sync with routes/console.php.
        if (config('app.hosted')) {
            try {
                \Artisan::call('boost:charge-statements');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command boost:charge-statements failed: '.$e->getMessage());
                report($e);
            }
        }

        // The blog is the marketing site's, so it is written on the nexus only: a
        // selfhosted SaaS is hosted too, and these were publishing Event Schedule's SEO
        // posts to its own blog on its own AI key.
        if (config('app.is_nexus')) {
            try {
                \Artisan::call('app:generate-sub-audience-blog');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:generate-sub-audience-blog failed: '.$e->getMessage());
                report($e);
            }
            try {
                \Artisan::call('app:generate-daily-blog-post');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:generate-daily-blog-post failed: '.$e->getMessage());
                report($e);
            }
        }

        // Sites that may be serving a copy of the marketing pages. Keep in sync with
        // routes/console.php.
        if (config('app.is_nexus')) {
            try {
                \Artisan::call('app:check-marketing-copies');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:check-marketing-copies failed: '.$e->getMessage());
                report($e);
            }
        }

        if (config('app.hosted')) {
            try {
                \Artisan::call('app:send-subscription-reminders');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:send-subscription-reminders failed: '.$e->getMessage());
                report($e);
            }
            try {
                \Artisan::call('app:process-referral-credits');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:process-referral-credits failed: '.$e->getMessage());
                report($e);
            }
        }

        if (! config('app.hosted')) {
            try {
                \Artisan::call('app:import-curator-events');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:import-curator-events failed: '.$e->getMessage());
                report($e);
            }
        }
    }

    private function runDailyAtNoon(): void
    {
        if (now()->hour >= 12 && ! Cache::has('notified_pending_today')) {
            try {
                \Artisan::call('app:notify-request-changes');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:notify-request-changes failed: '.$e->getMessage());
                report($e);
            }
            try {
                \Artisan::call('app:notify-fan-content-changes');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:notify-fan-content-changes failed: '.$e->getMessage());
                report($e);
            }
            try {
                \Artisan::call('app:notify-poll-option-changes');
            } catch (\Throwable $e) {
                \Log::error('Scheduled command app:notify-poll-option-changes failed: '.$e->getMessage());
                report($e);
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
                \Log::error('Scheduled command app:update-geoip failed: '.$e->getMessage());
                report($e);
            }
        }
    }

    /**
     * App routes a crawler has no business in, for the hosts that serve them (see robots()).
     *
     * Each is written three ways - /x$, /x/ and /x? - rather than as the bare prefix /x, which is
     * a PREFIX match: on selfhost every schedule lives at /{subdomain}, so /events also blocked
     * /eventsnyc and /login blocked /login-lounge. Google and Bing both honour $.
     */
    private const ROBOTS_APP_PATHS = [
        'login', 'sign_up', 'reset-password', 'update-password', 'confirm-password', 'verify-email',
        'two-factor-challenge', 'events', 'settings', 'checkout', 'admin',
    ];

    /**
     * Prefixes blocked on every host that serves them. Each carries a secret in the path, so it
     * must never be fetched, whatever the page says about indexing:
     *  - /appointment/view/, /cancel/, /pay/, /checkout/, /ical/ and /reschedule/: a booking's
     *    manage page, its cancel and pay actions, its payment return, its calendar file and its
     *    reschedule page;
     *  - /gift-card/view/ and /installment/view/: a gift card and a payment plan;
     *  - /ticket/view/, /ticket/status/, /ticket/qr_code/, /ticket/wallet/ and /ticket/order/: a ticket, its QR
     *    code, its wallet pass and an order;
     *  - /sub/c/, /sub/m/, /sub/u/ and /int/u/: an audience subscription's confirm, manage and
     *    unsubscribe links, and an event-interest unsubscribe;
     *  - /nl/o/, /nl/c/ and /nl/u/: a newsletter's open pixel, click redirect and unsubscribe;
     *  - /ne/c/ and /ne/u/: a schedule's shared notification address, its confirm and remove links.
     *
     * Every host, because these routes answer on every host: an emailed link names the base URL,
     * and /sub/c/ and /int/u/ redirect to app., so a rule on only one of them misses where a
     * crawler lands. And the full prefix each time, never /appointment/, /ticket/ or /sub/ alone:
     * on a schedule's own host an event page is /{slug}/{id}, so an event slugged "ticket" lives
     * at /ticket/{id}.
     *
     * /promo/ is a click-counting redirect: a crawler following it would spend an advertiser's
     * budget on traffic that was never a person.
     */
    private const ROBOTS_SECRET_PATHS = [
        '/appointment/view/', '/appointment/cancel/', '/appointment/pay/', '/appointment/checkout/',
        '/appointment/ical/', '/appointment/reschedule/',
        '/gift-card/view/', '/installment/view/',
        '/ticket/view/', '/ticket/status/', '/ticket/qr_code/', '/ticket/wallet/', '/ticket/order/',
        '/sub/c/', '/sub/m/', '/sub/u/', '/int/u/',
        '/nl/o/', '/nl/c/', '/nl/u/',
        '/ne/c/', '/ne/u/',
        '/promo/',
    ];

    /**
     * Secret-bearing links that a rule can name exactly only off a schedule's own host: on the
     * apex, www., blog., app. and selfhost. Each first segment is a reserved schedule name, so on
     * selfhost no schedule made today lives under one.
     *  - /feedback/{event_id}/{secret}: a buyer's feedback form;
     *  - /schedule-transfer/{token}: a schedule's ownership handover;
     *  - /user/unsubscribe: a signed per-person link. The GET only renders a confirm button now
     *    (the POST acts), but it still names an address and has no business in an index.
     *
     * Not on a schedule's own host. There /feedback/ is also where an event slugged "feedback"
     * lives (/feedback/{id}, /feedback/{id}/{date}), so the feedback page's own noindex is what
     * covers it. The other two never reach their pages there: the schedule's /{slug}/{id} route
     * answers first.
     */
    private const ROBOTS_APP_SECRET_PATHS = ['/feedback/', '/schedule-transfer/', '/user/unsubscribe'];

    /**
     * The checkout, payment and gift-card return pages under a schedule's own address, each with
     * a sale's or a gift card's id in the path. A tenant host serves them at its root; selfhost
     * serves them under /{subdomain}/, which robots() writes as a /* wildcard.
     *
     * The return prefix each time, never /checkout/ or /payment/ alone. Those words are an event's
     * slug too: one slugged before such words gained "-event" (EventUrls::storableSlug()) keeps it,
     * and its page is /checkout/{id} on its schedule's host, or /{subdomain}/checkout/{id} on
     * selfhost.
     */
    private const ROBOTS_TENANT_RETURN_PATHS = [
        '/checkout/success/', '/checkout/cancel/', '/payment/success/', '/payment/cancel/',
        '/gift-cards/success/', '/gift-cards/cancel/', '/gift-cards/payment/',
    ];

    /**
     * Crawl paths on a schedule's own host that hold nothing an index wants and that crawlers
     * walked without end, on a web container with four PHP workers:
     *  - /{slug}/{id}/ical and /{slug}/{id}/{date}/ical: an event's calendar file, one per date.
     *    Two segments before it, so the subscription feed (/feed/ical) stays open to calendar apps.
     *  - ?month= on any page: the calendar's month arrows. Each month is a page whose canonical is
     *    the schedule's own, and each lists that month's dates of every series, so a crawler
     *    following "next month" reached occurrence pages in 2099 and 2120.
     *  - .../POLL_HASH: the placeholder the event page's poll script fills in before it posts.
     *    Crawlers read it out of the script and asked for it, 490 times in those two hours, and
     *    the POST-only routes answered 405.
     * In a two-hour runtime log of 2026-11-19, these and the demo schedules (below) were about
     * 3,000 of 19,400 dynamic requests, nearly all from Meta's and Amazon's crawlers, and Search
     * Console was reporting 5xx on such URLs while the container was saturated.
     */
    private const ROBOTS_TENANT_CRAWL_TRAPS = ['/*/*/ical$', '/*?month=', '/*&month=', '/*/POLL_HASH$'];

    /**
     * robots.txt, which differs by host.
     *
     * A tenant host (hosted: a custom domain, or a schedule's subdomain) blocks only its checkout,
     * payment and gift-card returns and the secret-bearing paths. It used to get the apex's body,
     * whose app rules (/events, /admin, /login and friends) mean nothing there and whose bare
     * prefixes also matched the schedule's own event slugs. Never /api/: the calendar renders from
     * it.
     *
     * The apex, www., blog. and every selfhost install keep the app rules. app. is the same without
     * the Sitemap line: it serves no page the sitemap lists. Selfhost also serves every schedule's
     * own returns and promo clicks, one segment down at /{subdomain}/..., so it adds them as /*
     * wildcards, which Google and Bing both honour (RFC 9309).
     *
     * sitemap_url() is host-aware: a custom domain points at its own sitemap, because Google
     * rejects a third-party host inside the global one ("URL not allowed") whatever robots.txt
     * says. The same helper builds the <link rel="sitemap"> tag in layouts/app.blade.php, so the
     * two can never disagree on a page served from this host.
     */
    public function robots(Request $request)
    {
        $host = strtolower($request->getHost());
        $base = strtolower(_base_domain());
        $label = str_ends_with($host, '.'.$base) ? explode('.', $host)[0] : null;

        $isTenantHost = config('app.hosted')
            && ($request->attributes->get('custom_domain_host')
                || ($label !== null && ! in_array($label, ['www', 'app', 'blog'], true)));

        if ($isTenantHost) {
            // A schedule whose pages all answer noindex (ScheduleAccess::isIndexableHost(): a demo, one with
            // no verified contact, a deleted one) is closed to crawlers but for its home page,
            // where they can still read that noindex. The demo schedules, re-seeded every hour,
            // were the largest single share of crawler traffic. A subdomain that names no
            // schedule keeps the ordinary body.
            $role = $label !== null ? Role::where('subdomain', $label)->first() : null;
            $closed = $role !== null && ! (new ScheduleAccess($role))->isIndexableHost();

            $content = "User-agent: *\n"
                .($closed ? "Allow: /$\nDisallow: /\n" : '')
                .collect(self::ROBOTS_TENANT_RETURN_PATHS)
                    ->merge(self::ROBOTS_SECRET_PATHS)
                    ->merge(self::ROBOTS_TENANT_CRAWL_TRAPS)
                    ->map(fn ($path) => 'Disallow: '.$path."\n")
                    ->implode('')
                ."\nSitemap: ".sitemap_url()."\n";
        } else {
            // A hosted install serves a schedule's returns and promo clicks on the schedule's own
            // host, above; only selfhost has them under this one.
            $scheduleRules = config('app.hosted')
                ? []
                : array_map(fn ($path) => '/*'.$path, ['/promo/', ...self::ROBOTS_TENANT_RETURN_PATHS]);

            $appRules = collect(self::ROBOTS_APP_PATHS)
                ->flatMap(fn ($path) => ["/{$path}$", "/{$path}/", "/{$path}?"])
                ->merge(['/auth/', '/admin-edit-event/'])
                ->merge(self::ROBOTS_SECRET_PATHS)
                ->merge(self::ROBOTS_APP_SECRET_PATHS)
                ->merge($scheduleRules)
                ->map(fn ($path) => 'Disallow: '.$path."\n")
                ->implode('');

            $content = "User-agent: *\n".$appRules;

            if (! (config('app.hosted') && $label === 'app')) {
                $content .= "\nSitemap: ".sitemap_url()."\n# AI/LLM-friendly docs: ".config('app.url')."/llms.txt\n";
            }
        }

        return response($content, 200)
            ->header('Content-Type', 'text/plain')
            // Outside the web group (routes/web.php), so no session cookie stops the CDN caching it.
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * The web app manifest, which is per host rather than per install.
     *
     * Served from a route rather than as public/manifest.webmanifest because it cannot be one
     * file: layouts/app.blade.php is the shell for the guest portal as well as the admin portal,
     * so a single static manifest naming "Event Schedule" with our logo turned every schedule's
     * site into an installable app branded as OURS. Android honours that - once a visitor adds
     * the schedule to their home screen, every link they open on that host is handed to the
     * installed app, which shows its launch splash first: our 512px logo on white, for a couple
     * of seconds, every time. A schedule owner's audience has no idea who we are.
     *
     * The historic /manifest.webmanifest path is kept on purpose. Home-screen apps installed
     * while the static file was live keep polling that URL, so they re-brand themselves to the
     * schedule on their next update check instead of carrying our logo indefinitely. A new path
     * would leave every existing install exactly as it is today.
     *
     * $subdomain is bound by the guest routes only. A custom domain reaches them too, because
     * ResolveCustomDomain rewrites the host to {subdomain}.{base} before routing.
     */
    public function manifest(?string $subdomain = null)
    {
        $manifest = $subdomain
            ? $this->scheduleManifest($subdomain)
            : $this->platformManifest();

        return response()->json($manifest, 200, [
            // Set before JsonResponse would apply its own, so this wins.
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The manifest for one schedule's guest portal.
     *
     * start_url and scope are relative so the same document works on all three URL shapes
     * without knowing which it is on: resolved against the manifest's own URL they give "/" on a
     * subdomain and on a custom domain, and "/{subdomain}/" on a path-routed selfhost install.
     * An absolute URL would have to be rewritten per host, and ResolveCustomDomain only rewrites
     * text/html and application/json bodies - not application/manifest+json.
     */
    private function scheduleManifest(string $subdomain): array
    {
        // Filtered like its siblings in this route group: SitemapController uses
        // claimed()->where('is_deleted', false) and RoleGuestController::viewGuest redirects an
        // unclaimed schedule away. Unfiltered, a placeholder a curator created - which has no
        // guest page at all - still answered 200 with its name and logo URL, cached publicly
        // for an hour and enumerable by subdomain.
        $role = Role::subdomain($subdomain)
            ->claimed()
            ->where('is_deleted', false)
            ->first();

        if (! $role) {
            abort(404);
        }

        $name = $role->translatedName() ?: $subdomain;

        $themeColor = (new ScheduleLook($role))->manifestThemeColor();

        $manifest = [
            'name' => $name,
            'short_name' => Str::limit($name, 12, ''),
            'start_url' => './',
            'scope' => './',
            // Advertised but deliberately NOT installable. Chrome only offers an install, and
            // only mints a WebAPK, when the effective display mode is fullscreen, standalone,
            // minimal-ui or window-controls-overlay - and it resolves that from the first
            // supported entry in display_override BEFORE it looks at display. 'browser' there
            // fails the check, so no home-screen app is created, which is what actually matters:
            // a WebAPK claims every link on the host and shows its launch splash before the page.
            // Chrome's plain "Add to Home screen" shortcut still works and opens in a tab.
            //
            // display stays 'standalone' because Safari ignores display_override and reads this:
            // iOS only exposes the Push API inside a Home Screen web app, and the ticket
            // confirmation page offers exactly that opt-in (partials/push-optin). Setting
            // display itself to 'browser' would silently kill push for iPhone ticket buyers,
            // and iOS was never the problem - it does no link capturing, which is why the splash
            // only ever showed on Android.
            //
            // Nothing may add another entry to display_override: a 'minimal-ui' in front of this
            // would re-open the hole with display untouched. GuestManifestTest pins both halves.
            'display' => 'standalone',
            'display_override' => ['browser'],
            // The ground a launch splash paints its icon on. That reaches stale Android WebAPKs
            // from before v1.0.124, and new iOS installs, which the display above deliberately
            // still allows. White is what made it read as a blank page that had failed to load,
            // which is how the owner who reported this described it.
            //
            // Unconditional, because the icon standing on it can no longer be ours: every
            // schedule now advertises either its own logo or the neutral mark below. This was
            // briefly gated on the schedule having a logo, since painting OUR mark onto THEIR
            // accent is a stranger artifact than our mark on white - but that gate only ever
            // described the bug rather than fixing it, and it made the change a no-op on exactly
            // the logo-less schedules that were still showing our mark. Removing the possibility
            // is what retires the gate. accent_color is NOT NULL with a '#007bff' default, so it
            // is a colour they chose only when they chose one.
            'background_color' => $themeColor ?: '#ffffff',
            'lang' => $role->language_code,
            'dir' => $role->isRtl() ? 'rtl' : 'ltr',
        ];

        // Omitted rather than defaulted: falling back to our brand blue would tint the mobile
        // address bar on a page that is meant to carry no branding of ours. The matching
        // <meta name="theme-color"> in partials/web-app-manifest.blade.php reads the same
        // accessor, so the tag and this document cannot disagree - they used to.
        if ($themeColor) {
            $manifest['theme_color'] = $themeColor;
        }

        // The schedule's own logo, or a neutral mark - never /images/logo.png, which is the whole
        // bug. ALWAYS present, and that is the fix rather than a detail: an Android WebAPK
        // re-brands itself by re-reading this document on its next update check, so omitting the
        // key is not "no icon". It leaves an install minted while the static manifest was live
        // holding OUR mark with nothing to replace it with, which is how a schedule owner's
        // audience kept seeing our logo full screen for months after that file was deleted. You
        // cannot uninstall an app from someone's home screen remotely, and an Android launch
        // splash always paints something, so the only lever that removes our logo is handing it a
        // different one. A logo-less schedule therefore advertises schedule-icon.png - a plain
        // calendar glyph carrying no wordmark and none of the brand blue.
        //
        // An upload is stored as-is (RoleController::update does no resizing), so its real
        // dimensions are unknown and "any" is the only honest value; schedule-icon.png is ours to
        // generate, so its size is declared exactly. Root-relative for the same reason start_url
        // and scope are relative - resolved against this document's own URL it is same-origin on
        // a subdomain, a custom domain and a path-routed selfhost alike, where asset() would emit
        // the app host and point a tenant's icon off-origin.
        //
        // Do not rely on either entry to prevent an install: Chromium treats "any" as satisfying
        // every size requirement, so the earlier hope here that a browser would "decline to treat
        // the page as installable" was never true. display_override above is what does that, and
        // nothing in this block affects it - GuestManifestTest pins that they stay independent.
        $manifest['icons'] = [
            $role->profile_image_url
                ? [
                    'src' => $role->profile_image_url,
                    'sizes' => 'any',
                    'purpose' => 'any',
                ]
                : [
                    'src' => '/images/schedule-icon.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
        ];

        return $manifest;
    }

    /**
     * The manifest for the platform's own surfaces - the admin portal, and the apex.
     *
     * This is where the Event Schedule identity belongs. On a selfhost or a self-hosted SaaS the
     * install is the operator's, so it carries their name and logo from config, the same way the
     * rest of the app does.
     */
    private function platformManifest(): array
    {
        $isNexus = config('app.is_nexus');

        return [
            'name' => $isNexus ? 'Event Schedule' : config('app.name'),
            'short_name' => Str::limit($isNexus ? 'Schedule' : config('app.name'), 12, ''),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#4E81FA',
            'icons' => $isNexus
                ? [
                    ['src' => '/images/apple-touch-icon.png', 'sizes' => '180x180', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/images/logo.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/images/logo.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ]
                : [
                    ['src' => config('app.logo_light'), 'sizes' => 'any', 'purpose' => 'any'],
                ],
        ];
    }

    /**
     * A YouTube video's thumbnail, fetched by this server and cached, so a schedule page that
     * lists videos does not send every visitor's IP address to Google before anyone has chosen
     * to play one. Only the 11-character video id is accepted (the route constrains it), so this
     * cannot be pointed at anything else.
     *
     * Like mapImage(), it only fetches for content this install actually shows: a signed-out
     * request must name a video some schedule, event or newsletter links to, so the route cannot be
     * used to fill the disk with arbitrary thumbnails or to make this server fetch on demand. A
     * signed-in organizer may preview any id (the newsletter editor shows a video before it is
     * saved). Cached files are pruned by app:prune-personal-data.
     */
    public function youtubeThumbnail(Request $request)
    {
        // By name, never by position: on a schedule's own host this route sits inside the
        // Route::domain('{subdomain}...') group, whose {subdomain} would otherwise arrive as the id.
        $id = (string) $request->route('id');

        // mqdefault (320x180) for cards; hqdefault (480x360) where it is shown large, as in emails.
        $quality = $request->query('q') === 'hq' ? 'hq' : 'mq';
        // play=1 is the same thumbnail with a play mark drawn INTO it, for a newsletter: nothing
        // layered over a picture survives Outlook, and a bare thumbnail reads as one more photo.
        $play = $request->query('play') === '1';
        $cacheDir = storage_path('app/'.self::YOUTUBE_THUMB_CACHE_DIR);
        $cachePath = $cacheDir.'/'.$id.'_'.$quality.'.jpg';
        $playPath = $cacheDir.'/'.$id.'_'.$quality.'_play.jpg';
        $headers = ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400'];
        $fresh = fn (string $path) => is_file($path) && time() - filemtime($path) < self::YOUTUBE_THUMB_TTL_DAYS * 24 * 60 * 60;

        if ($fresh($play ? $playPath : $cachePath)) {
            return response()->file($play ? $playPath : $cachePath, $headers);
        }

        // The marked variant is drawn from the plain one, which may already be here.
        $body = $fresh($cachePath) ? (string) file_get_contents($cachePath) : null;

        if ($body === null) {
            $missingKey = 'yt-thumb-missing:'.$id.':'.$quality;

            if (Cache::has($missingKey) || (! auth()->check() && ! $this->youtubeIdIsReferenced($id))) {
                abort(404);
            }

            try {
                $response = Http::timeout(10)->get('https://i.ytimg.com/vi/'.$id.'/'.$quality.'default.jpg');
            } catch (\Exception $e) {
                report($e);
                abort(404);
            }

            if (! $response->successful() || ! str_starts_with((string) $response->header('Content-Type'), 'image/')) {
                // Only ids that passed the check above get here, so this key set is bounded by content.
                Cache::put($missingKey, true, now()->addDay());
                abort(404);
            }

            $body = $response->body();
            $this->cacheYoutubeThumbnail($cacheDir, $cachePath, $body);
        }

        if (! $play) {
            return response($body, 200, $headers);
        }

        // A thumbnail that cannot be drawn on is still a thumbnail: the plain one is sent, and not
        // cached under the marked name, so the next request tries again.
        $marked = $this->youtubeThumbnailWithPlayMark($body);

        if ($marked === null) {
            return response($body, 200, $headers);
        }

        $this->cacheYoutubeThumbnail($cacheDir, $playPath, $marked);

        return response($marked, 200, $headers);
    }

    /**
     * Written beside the target and renamed into place, so a concurrent request for the same
     * video is served the old file or the new one, never half of one.
     */
    private function cacheYoutubeThumbnail(string $cacheDir, string $path, string $body): void
    {
        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        $tmpPath = $path.'.'.Str::random(8).'.tmp';

        if (@file_put_contents($tmpPath, $body) !== false && ! @rename($tmpPath, $path)) {
            @unlink($tmpPath);
        }
    }

    /**
     * $jpeg with a play mark in its centre: a dark disc, a white ring, a white triangle. Null when
     * the picture cannot be read or GD is not there.
     *
     * The mark is drawn four times its size and resampled down, because GD's own ellipse has no
     * anti-aliasing and a jagged disc is the first thing a reader would see.
     */
    private function youtubeThumbnailWithPlayMark(string $jpeg): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! ($image = @imagecreatefromstring($jpeg))) {
            return null;
        }

        $size = (int) round(min(imagesx($image), imagesy($image)) * 0.3);
        $big = $size * 4;
        $mark = imagecreatetruecolor($big, $big);
        imagealphablending($mark, false);
        imagesavealpha($mark, true);
        imagefilledrectangle($mark, 0, 0, $big, $big, imagecolorallocatealpha($mark, 0, 0, 0, 127));
        imagealphablending($mark, true);

        $centre = intdiv($big, 2);
        imagefilledellipse($mark, $centre, $centre, $big - 4, $big - 4, imagecolorallocatealpha($mark, 255, 255, 255, 8));
        imagefilledellipse($mark, $centre, $centre, (int) round($big * 0.9), (int) round($big * 0.9), imagecolorallocatealpha($mark, 15, 23, 42, 30));
        imagefilledpolygon($mark, [
            (int) round($big * 0.41), (int) round($big * 0.30),
            (int) round($big * 0.41), (int) round($big * 0.70),
            (int) round($big * 0.72), $centre,
        ], imagecolorallocate($mark, 255, 255, 255));

        imagealphablending($image, true);
        imagecopyresampled($image, $mark, intdiv(imagesx($image) - $size, 2), intdiv(imagesy($image) - $size, 2), 0, 0, $size, $size, $big, $big);

        ob_start();
        imagejpeg($image, null, 88);

        return ob_get_clean() ?: null;
    }

    /**
     * Whether any stored content links to this video: a schedule's videos, a fan or performer
     * video on an event, or a newsletter's video block. Only reached on a cache miss.
     */
    private function youtubeIdIsReferenced(string $id): bool
    {
        // The id may contain "_", a LIKE wildcard.
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $id).'%';

        return DB::table('event_videos')->where('youtube_url', 'like', $like)->exists()
            || DB::table('roles')->where('youtube_links', 'like', $like)->exists()
            || DB::table('newsletters')->where('blocks', 'like', $like)->exists();
    }

    public function mapImage(Request $request)
    {
        $id = $request->route('id');

        $apiKey = config('services.google.backend');
        if (! $apiKey) {
            abort(404);
        }

        $roleId = UrlUtils::decodeIdOrFail($id);
        $role = Role::find($roleId);

        if (! $role || ! $role->geo_lat || ! $role->geo_lon) {
            abort(404);
        }

        $allowedSizes = ['600x200', '600x400'];
        $size = request('size', '600x200');
        if (! in_array($size, $allowedSizes)) {
            $size = '600x200';
        }

        $cacheDir = storage_path('app/map_cache');
        $cachePath = $cacheDir.'/'.$roleId.'_'.$size.'.png';
        $cacheTtl = 30 * 24 * 60 * 60; // 30 days

        if (file_exists($cachePath) && (time() - filemtime($cachePath)) < $cacheTtl) {
            return response()->file($cachePath, [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }

        $url = 'https://maps.googleapis.com/maps/api/staticmap?'.http_build_query([
            'center' => $role->geo_lat.','.$role->geo_lon,
            'zoom' => 15,
            'size' => $size,
            'scale' => 2,
            'markers' => 'color:red|'.$role->geo_lat.','.$role->geo_lon,
            'key' => $apiKey,
        ]);

        try {
            $response = Http::timeout(10)->get($url);

            if (! $response->successful()) {
                abort(404);
            }

            if (! is_dir($cacheDir)) {
                mkdir($cacheDir, 0755, true);
            }

            file_put_contents($cachePath, $response->body());

            return response($response->body(), 200, [
                'Content-Type' => 'image/png',
                'Cache-Control' => 'public, max-age=86400',
            ]);
        } catch (\Exception $e) {
            report($e);
            abort(404);
        }
    }

    public function tempEventImage($filename = null)
    {
        if (! $filename) {
            abort(404);
        }

        $filename = basename($filename);

        if (! preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
            abort(404);
        }

        if (! str_starts_with($filename, 'event_')) {
            abort(404);
        }

        $path = storage_path('app/temp/'.$filename);

        if (file_exists($path)) {
            return response()->file($path);
        }

        abort(404);
    }
}
