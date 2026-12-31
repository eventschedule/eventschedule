<?php

namespace App\Http\Controllers;

use App\Services\AppUpdateService;
use App\Services\Growth\ReleaseHistory;
use App\Services\Scheduler\HttpRail;
use App\Support\SiteDefaults;
use Illuminate\Support\Facades\Cache;

/**
 * The HTTP cron rail: one address, called by an install that cannot run a cron process, that runs
 * everything the scheduler does (App\Services\Scheduler\HttpRail, over routes/tasks.php).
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
            // automatic updates, and only as its very last step (HttpRail::runLast()).
            AppUpdateService::finishUpdate();

            // Everything of routes/tasks.php that is due.
            $rail = new HttpRail;
            $rail->run();

            // Only here, NOT in the finally: it says that the whole chain ran.
            $this->stampHeartbeat();

            // What follows the chain, the automatic update last of all (runAfterTheChain()).
            $this->runAfterTheChain($rail);
        } finally {
            $lock->release();
        }

        return response()->json(['success' => true]);
    }

    /**
     * Scheduler heartbeat, the same key AppServiceProvider writes on every schedule:run tick, so
     * AdminAlertService's scheduler_stalled row reads one signal whichever rail an install is on - or
     * both, mid-cutover. Stamped in a finally it would say "the scheduler is alive" for a request
     * that died on its very first statement, which is the outage it exists to report.
     */
    private function stampHeartbeat(): void
    {
        Cache::put('scheduler.last_run_at', now()->timestamp, now()->addDay());

        // Per-rail sibling key, so /admin can tell a live worker from a live HTTP cron. This
        // rail is always 'http'; the scheduler rail names itself via config('app.scheduler_rail').
        Cache::put('scheduler.last_run_at.http', now()->timestamp, now()->addDays(7));

        // Which PHP this rail runs on, for the self-updater (AppUpdateService::PHP_SEEN_KEY).
        AppUpdateService::recordPhp('http_cron');
    }

    /**
     * After every tier and the heartbeat: the release's date, the install's defaults, and then the
     * automatic update, which may install a release in this request and so comes last of all.
     */
    private function runAfterTheChain(HttpRail $rail): void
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

        // Last of all: it may install an update in this request.
        $rail->runLast();
    }
}
