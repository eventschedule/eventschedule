<?php

use App\Jobs\ProcessScheduledNewsletters;
use App\Services\Promotions\AdsService;
use App\Services\Promotions\MetaAdsService;
use App\Services\Updates\BackgroundUpdate;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
 * Two conventions hold for every entry in this file, and both are enforced by
 * tests/Feature/SchedulerHealthTest.php.
 *
 * 1. Every entry has a ->name(). CallbackEvent::withoutOverlapping() throws a LogicException
 *    without one, and CallbackEvent::shouldSkipDueToOverlapping() short-circuits on the same
 *    property - so an unnamed entry cannot have overlap protection at all. That was survivable
 *    while hosted drove cron through AppController::translateData(), which serialises its whole
 *    chain under one lock. It is not survivable under schedule:work, which starts a fresh
 *    schedule:run every minute WITHOUT waiting for the previous one to finish.
 *
 * 2. Every withoutOverlapping() is given an explicit expiry in minutes. The default is 1440 - a
 *    full day - and the mutex is released in a finally block, which a SIGKILL or an OOM does not
 *    run. App Platform SIGTERMs the worker on every deploy, so one bad kill would otherwise stop
 *    that entry for 24 hours, silently.
 *
 *    Size it just above the entry's own worst-case runtime, then round up: a run that overruns its
 *    expiry lets a second copy start, which is the thing this prevents, so erring short is the
 *    dangerous direction. In practice that lands around twice the gap to the next run for the
 *    frequent entries, which is the cost of one or two skipped runs after a hard kill rather than
 *    a day of them. /admin/queue flags a skip streak that outlasts this number, so a stranded
 *    mutex is visible either way - /admin/queue calls a task never_finished once it has gone
 *    this long plus one interval without COMPLETING - which is what makes rounding up safe.
 */

// --sleep=0 because Worker::daemon() sleeps BEFORE stopIfNecessary() evaluates stopWhenEmpty, so
// the default of 3 burns three seconds of every tick on an empty queue - which is the normal state.
// Idle pacing is irrelevant here: the worker stops on its first empty poll either way.
//
// The overlap expiry is 5, not the 20 the rest of the frequent entries carry, because this one is
// different in kind: nothing else on the install drains the queue, so a stranded mutex here stops
// ALL queued work rather than one job. And it is genuinely reachable - a queue:work job timeout
// calls posix_kill(getmypid(), SIGKILL), and getmypid() is the schedule:run process itself, so
// Event::finish()'s finally never runs and the mutex sits for its full TTL. 5 is just above the
// entry's own --max-time=120 worst case, which is what the rule at the top of this file asks for.
Schedule::call(function () {
    Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--sleep' => 0,
        '--max-time' => 120,
        '--tries' => 3,
    ]);
})->everyMinute()->name('process-queue')->withoutOverlapping(5)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keep in sync with AppController::translateData(). The per-job cap, the cooldown and the
// per-job error handling live inside the command, so this rail's five-minute cadence and
// translateData's one-minute cadence produce identical retry behaviour.
Schedule::call(function () {
    Artisan::call('app:retry-failed-jobs');
})->everyFiveMinutes()->name('retry-failed-jobs')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

// The buyer's mail of a paid sale whose process was stopped before it was queued
// (App\Actions\Ticketing\QueueOwedMail): one read of an index when nobody is waiting. Ungated, on
// both rails; the mark on the sale, not this lock, is what keeps the two rails and a settlement
// from mailing anybody twice. It starts no sale after 120 seconds. Keep in sync with
// AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:queue-owed-mail');
})->everyFiveMinutes()->name('app-queue-owed-mail')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:release-tickets');
})->hourly()->name('app-release-tickets')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:expire-waitlist');
})->hourly()->name('app-expire-waitlist')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Every five minutes: this is what makes curator sources correct, rather than the single
// hook in SaveEvent which only makes them immediate. Two set queries over
// schedules that actually have sources, so a quiet install does almost no work.
Schedule::call(function () {
    Artisan::call('app:sync-curator-sources');
})->everyFiveMinutes()->name('app-sync-curator-sources')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

// The privacy policy promises /admin/realtime page views are deleted about an hour after the
// visitor's last activity; this is what keeps that true. Ungated: selfhost installs that turn
// realtime on rely on it as much as hosted does.
Schedule::call(function () {
    Artisan::call('realtime:prune');
})->everyFiveMinutes()->name('realtime-prune')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

// Every 15 minutes rather than hourly: the command stops cleanly at its budget and resumes with
// the longest-waiting rows, so more frequent short runs drain the queue faster than one long run
// that may be killed.
Schedule::call(function () {
    // A lock scoped to app:translate ALONE, shared with AppController::translateData(), because
    // withoutOverlapping() only serialises the scheduler against itself: an install running BOTH
    // a crontab schedule:run and an external cron against /translate_data ran two copies side by
    // side, and since both order rows longest-waiting first, every translation in the overlap was
    // bought from the AI provider twice.
    //
    // NOT translate_data_lock. That one is held by translateData() around its entire
    // once-a-minute chain - newsletters, queue:work, every reminder - so taking it here for a
    // 240s translation would stall all of that for minutes at a time on exactly the installs
    // this is meant to help. The TTL is a backstop for a hard-killed run, sized just above the
    // command's own budget rather than at a quarter of an hour.
    $lock = Cache::lock('app_translate_lock', 600);

    if (! $lock->get()) {
        return;
    }

    try {
        Artisan::call('app:translate', ['--max-seconds' => config('usage.translation_max_seconds', 240)]);
    } finally {
        $lock->release();
    }
})->everyFifteenMinutes()->name('app-translate')->withoutOverlapping(20)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keeps the cached "latest release" warm so the admin panel's App Update badge never has to
// make an outbound call to GitHub during a page render. Keep in sync with
// AppController::translateData(). No-ops on nexus.
Schedule::call(function () {
    Artisan::call('app:check-version');
})->daily()->name('app-check-version')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keeps the stored GitHub star count warm so the "star us" badges never make an outbound call
// during a page render - it used to fetch inline from nine call sites, which put a blocking
// five-second request on nearly every admin and marketing page. Keep in sync with
// AppController::translateData(). Runs on nexus ONLY (the gate is inside the command).
Schedule::call(function () {
    Artisan::call('app:check-github-stars');
})->daily()->name('app-check-github-stars')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Republish the admin translation manager's overrides from the database onto this
// container's disk. config('app.lang_overrides_path') defaults to storage/app/lang, which is
// per-container and does not survive a deploy - so on any host with more than one container,
// or any host that redeploys, a process that never republishes serves the base English strings
// instead of the operator's edits. Cheap and idempotent: it rewrites files from rows.
// Keep in sync with AppController::translateData().
// Passes --no-prune: publishAll()'s prune deletes any managed file not backed by a DB row, and
// adoptFileOverrides() swallows a parse error and creates none - so a hand-made override file
// with one typo would be deleted by cron within a day. Unattended runs write, never delete.
Schedule::call(function () {
    Artisan::call('translations:publish', ['--no-prune' => true]);
})->daily()->name('translations-publish')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('google:refresh-webhooks');
})->daily()->name('google-refresh-webhooks')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('microsoft:refresh-webhooks');
})->daily()->name('microsoft-refresh-webhooks')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    if (! config('app.hosted')) {
        Artisan::call('app:import-curator-events');
    }
})->daily()->name('app-import-curator-events')->withoutOverlapping(360)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:send-graphic-emails');
})->hourly()->name('app-send-graphic-emails')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:send-feedback-requests');
})->hourly()->name('send-feedback-requests')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:send-appointment-reminders');
})->hourly()->name('send-appointment-reminders')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keep in sync with AppController::translateData(). Deliberately NOT gated on config('app.hosted'):
// this keeps a promise made to a GUEST, and on selfhost the subscribe panel is the only capture
// surface a signed-out visitor ever sees, so selfhost is where an unkept promise is most visible.
//
// Hourly, but a schedule cannot be announced to more often than
// usage.audience_announcement_min_hours (72 by default) - the cadence floor is what makes
// subscription_confirm_cadence ("at most one email every few days") true, not this frequency.
// Hourly is what makes a same-day publish reach its audience the same day.
//
// Was hand-run only until the seven hazards in the command's docblock were closed; it claims each
// schedule's window with a conditional UPDATE before sending, so running on both rails at once
// cannot double-send.
Schedule::call(function () {
    Artisan::call('app:send-event-announcements', ['--apply' => true]);
})->hourly()->name('send-event-announcements')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keep in sync with AppController::translateData(). Ungated on config('app.hosted') for the same
// reason as its neighbour above: this keeps a promise made to a GUEST, who was told on a public
// event page that they would hear when tickets went on sale and if anything changed. On selfhost
// that promise is just as binding.
//
// Hourly because both sends are time-sensitive in opposite directions: "tickets are on sale" is
// worth least the longer it waits, and the reminder has a window it must land inside. What bounds
// the volume is usage.event_interest_recipient_batch, counted in recipients, not this frequency.
//
// Safe on both rails at once: each row is claimed with a conditional UPDATE before its message is
// dispatched, so exactly one runner transitions it.
Schedule::call(function () {
    Artisan::call('app:send-event-interest-mail', ['--apply' => true]);
})->hourly()->name('send-event-interest-mail')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keep in sync with AppController::translateData(). Every install: whoever signed up asked for it.
// One reminder a sign-up, claimed on role_subscribers.confirm_reminded_at before it is sent.
Schedule::call(function () {
    Artisan::call('app:remind-unconfirmed-subscribers', ['--apply' => true]);
})->hourly()->name('remind-unconfirmed-subscribers')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keep in sync with AppController::translateData(). Not gated on config('app.hosted'): a ticket
// holder's reminder is the same promise on every install. The claim on sales.reminder_sent_at is a
// conditional UPDATE, so the two rails cannot both send one (SendTicketReminders).
Schedule::call(function () {
    Artisan::call('app:send-ticket-reminders', ['--apply' => true]);
})->hourly()->name('send-ticket-reminders')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// withoutOverlapping() is not decoration here: this command initiates card charges, so two
// concurrent runs would attempt the same installment. The Stripe idempotency key is the second
// line of defence; this is the first.
Schedule::call(function () {
    // A lock scoped to app:charge-installments ALONE, shared with AppController::translateData(),
    // for the same reason app_translate_lock exists: withoutOverlapping() only serialises the
    // scheduler against itself, so an install running BOTH a crontab schedule:run and an external
    // cron against /translate_data ran two copies side by side. For translations that bought the
    // same work twice; here it is two charge loops against the same cards, which is worth a
    // stronger guard than the row claim and the idempotency key alone.
    //
    // The TTL is a backstop for a hard-killed run, sized above the command's own 120s budget and
    // well inside the hourly gap, so at worst one hour is skipped.
    $lock = Cache::lock('app_charge_installments_lock', 300);

    if (! $lock->get()) {
        return;
    }

    try {
        Artisan::call('app:charge-installments');
    } finally {
        $lock->release();
    }
})->hourly()->name('charge-installments')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('federation:push');
})->hourly()->name('federation-push')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('federation:maintain');
})->hourly()->name('federation-maintain')->withoutOverlapping(45)->appendOutputTo(storage_path('logs/scheduler.log'));

// Support chat for selfhost admins: looks for an answer while a question is open. Not on hosted,
// where there is no Event Schedule to ask; the command itself does nothing (and asks nothing)
// unless SELFHOST_SUPPORT_CHAT is on and an admin wrote in the last 14 days. Keep in sync with
// AppController::runEveryFifteenMinutes().
Schedule::call(function () {
    if (! config('app.hosted')) {
        Artisan::call('app:support-chat-sync');
    }
})->everyFifteenMinutes()->name('support-chat-sync')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('caldav:sync');
})->everyFifteenMinutes()->name('caldav-sync')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('microsoft:sync');
})->everyFifteenMinutes()->name('microsoft-sync')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('google:sync');
})->everyFifteenMinutes()->name('google-sync')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Schedules that look like somebody's private calendar, for /admin/private-calendars, and the
// venues calendar imports made out of meeting links. Each run reads one bounded window of ids.
Schedule::call(function () {
    Artisan::call('calendar:scan-exposures');
})->everyFifteenMinutes()->name('calendar-exposure-scan')->withoutOverlapping(20)->appendOutputTo(storage_path('logs/scheduler.log'));

// Nexus only: the blog is the marketing site's. Keep in sync with AppController::translateData().
Schedule::call(function () {
    if (config('app.is_nexus')) {
        Artisan::call('app:generate-sub-audience-blog');
    }
})->daily()->at('03:00')->name('app-generate-sub-audience-blog')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/sub-audience-blog.log'));

Schedule::call(new ProcessScheduledNewsletters)->everyMinute()->name('process-scheduled-newsletters')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('audit:prune');
})->daily()->name('audit-prune')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:cleanup-webhook-deliveries');
})->daily()->name('app-cleanup-webhook-deliveries')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:cleanup-backups');
})->daily()->name('app-cleanup-backups')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Unsaved gallery uploads (GalleryUtils::sync()). Keep in sync with AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:prune-gallery-drafts');
})->daily()->name('app-prune-gallery-drafts')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Personal data past its retention period (the periods the privacy policy states). Keep in sync
// with AppController::translateData(). Not hosted-gated: a selfhost install keeps the same data.
Schedule::call(function () {
    Artisan::call('app:prune-personal-data');
})->daily()->name('app-prune-personal-data')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Keep in sync with AppController::translateData(). Daily is plenty: a video having embedding
// switched off is not urgent, and the command no-ops without a YouTube key.
Schedule::call(function () {
    Artisan::call('app:recheck-video-embeds');
})->daily()->name('recheck-video-embeds')->withoutOverlapping(120)->appendOutputTo(storage_path('logs/scheduler.log'));

// The boost partners' monthly fee on actual ad spend. Daily, so a month closes in every ad
// account's timezone and a declined card is retried. Keep in sync with AppController::translateData().
Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('boost:charge-statements');
    }
})->daily()->name('boost-charge-statements')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    if (MetaAdsService::shouldSync()) {
        Artisan::call('boost:sync');
    }
})->everyFifteenMinutes()->name('boost-sync')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('boost:expire-pending');
})->everyFifteenMinutes()->name('boost-expire-pending')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Separate from boost-sync above: that one is gated on Meta being configured, so an
// operator running only the on-network promotions engine would never see it fire.
//
// Gated on the deploy-time master switch, NOT on PromotionService::isEnabled(). Campaigns
// are prepaid, and the command settles and refunds them; gating on "is the network serving"
// would mean switching the network off stops settlement and strands advertisers' money,
// which is exactly what SyncPromotions::handle() was written to prevent. handle() reads
// isEnabled() itself to decide which steps still apply.
Schedule::call(function () {
    if (AdsService::isEnabled()) {
        Artisan::call('promo:sync');
    }
})->everyFifteenMinutes()->name('promo-sync')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:sync-domain-statuses');
    }
})->everyFiveMinutes()->name('app-sync-domain-statuses')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:send-subscription-reminders');
    }
})->daily()->name('app-send-subscription-reminders')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));

// Hourly rather than daily: the first nudge is due one hour after signup, and 91% of the
// people who activate do so inside that first hour - a daily pass would reach the rest a day
// late, long after the moment has gone.
Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:send-onboarding-nudges', ['--apply' => true]);
    }
})->hourly()->name('send-onboarding-nudges')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// The two owner emails. Hourly, not daily, and neither passes --now: each command sends to an
// owner only inside their own local morning (OwnerLocalTime), so one fixed UTC hour would be
// midnight for someone. The nudges are paced to one per owner per week and none within two days
// of their digest; the digest claims the owner's local ISO week, so every hourly run inside
// Monday morning resolves to one send.
Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:send-activation-nudges', ['--apply' => true]);
    }
})->hourly()->name('app-send-activation-nudges')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:send-owner-digests', ['--apply' => true]);
    }
})->hourly()->name('app-send-owner-digests')->withoutOverlapping(45)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:notify-request-changes');
    Artisan::call('app:notify-fan-content-changes');
    Artisan::call('app:notify-poll-option-changes');
})->daily()->at('12:00')->name('app-notify-pending-changes')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:send-carpool-reminders');
})->hourly()->name('app-send-carpool-reminders')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Hosted only: today's MRR into mrr_snapshots for the dashboard's chart (RecurringRevenue). Hourly,
// overwriting the day's row, so a missed run leaves no hole. Keep in sync with
// AppController::translateData().
Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:record-mrr');
    }
})->hourly()->name('app-record-mrr')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

// Laravel's database cache never deletes an expired row unless the same key is read again, and the
// per-visitor daily counters and throttle keys never are, so on CACHE_STORE=database the `cache`
// table grew without bound. Ungated (a no-op on any other store), registered after the hourly mail
// so it never delays it, and bounded to 20 seconds by its own default. The 00:00 UTC run is the
// heavy one: every per-visitor daily key expires at end of day, and what does not fit is finished
// over the next few hours.
Schedule::call(function () {
    Artisan::call('app:prune-cache');
})->hourly()->name('app-prune-cache')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// The venue map's address lookups (App\Services\Venues\PlaceLookupService): at most four a run, which
// is the search service's limit for a script on a timer, and a no-op on an install with no
// address search configured. Ungated, on both rails. Registered after the mail and the queue so
// it never delays them. The rails and the queued job share one lock inside the service, because
// withoutOverlapping() only serialises this rail against itself. Keep in sync with
// AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:place-venues');
})->everyMinute()->name('app-place-venues')->withoutOverlapping(2)->appendOutputTo(storage_path('logs/scheduler.log'));

// The vendor map's mail (VendorClaimNotifier): new claims and "not coming" to the market's
// editors, at most once a quarter of an hour per map, and the organizer's answers to vendors,
// two minutes after they were given so Undo is real. Ungated, on both rails; the notifier's
// per-map lock keeps the two rails from mailing a row twice. Keep in sync with
// AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:send-vendor-map-notices');
})->everyFiveMinutes()->name('app-send-vendor-map-notices')->withoutOverlapping(10)->appendOutputTo(storage_path('logs/scheduler.log'));

// The vendor map's private pictures: AI photos after a day (the privacy policy's promise) and a
// declined vendor's photo after a month. Ungated. Keep in sync with AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:prune-vendor-map-drafts');
})->hourly()->name('app-prune-vendor-map-drafts')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// The flyers the flyer maker's Publish left waiting (FlyerHandoff), after their two hours. Ungated:
// an empty folder on an install without the tools. Keep in sync with AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:prune-tool-handoffs');
})->hourly()->name('app-prune-tool-handoffs')->withoutOverlapping(15)->appendOutputTo(storage_path('logs/scheduler.log'));

// Nexus only: the blog is the marketing site's. Keep in sync with AppController::translateData().
Schedule::call(function () {
    if (config('app.is_nexus')) {
        Artisan::call('app:generate-daily-blog-post');
    }
})->daily()->name('app-generate-daily-blog-post')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));

// Nexus only: sites that may be serving a copy of the marketing pages (MarketingCopyWatch). At
// most ten hosts, two pages each, 15 seconds a fetch. Keep in sync with AppController::translateData().
Schedule::call(function () {
    if (config('app.is_nexus')) {
        Artisan::call('app:check-marketing-copies');
    }
})->daily()->name('app-check-marketing-copies')->withoutOverlapping(15)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:process-referral-credits');
    }
})->daily()->name('app-process-referral-credits')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

Schedule::call(function () {
    Artisan::call('app:update-geoip');
})->monthly()->name('app-update-geoip')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));

// What an event counts beside its sales, compared with the sales (App\Services\Admin\SalesBooksWatch):
// it changes nothing, and what differs is a row on /admin. Reads every ticket type a few hundred at a
// time, so it stands down here with the long ones. Keep in sync with AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:check-data', ['check' => 'sales-books', '--keep' => true]);
})->daily()->name('app-check-sales-books')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));

// The demo reset: about three minutes and the most memory of anything here, since it drops and
// re-seeds every demo schedule. Near the END on purpose. Everything due in a minute runs in one
// schedule:run process, one task after another, so a task killed mid-run takes every task listed
// after it down with it, and a daily task is due in that one minute only. On 2026-11-01 and 11-02
// the worker was killed during this reset at midnight (exit 128, a restart three minutes later)
// while it sat in the middle of the file, and the ten daily tasks listed below it (audit and
// personal-data pruning, boost statements, subscription reminders, referral credits, the daily
// blog post) did not run either day. Down here a reset that dies costs only itself and what follows.
// SchedulerHealthTest keeps it here.
Schedule::call(function () {
    if (config('app.hosted')) {
        Artisan::call('app:setup-demo');
    }
})->hourly()->name('app-setup-demo')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// Feeds: the addresses schedules keep reading for events (App\Services\Feeds\FeedImporter).
// Every minute, though a feed is due about once an hour: its own next_check_at says when, so most
// runs are one query. Ungated, on both rails: whether a schedule's plan includes feeds is asked
// per feed inside the read. After everything but an app update on purpose. A read makes events, and making an
// event pushes it to connected calendars inline, so of everything here this is the one whose
// length depends on other people's servers: nothing that sends mail or moves money waits behind
// it. The command stops starting new work after 20 seconds, and the rails share one lock inside
// it, because withoutOverlapping() only serialises this rail against itself. Keep in sync with
// AppController::translateData().
Schedule::call(function () {
    Artisan::call('app:import-feeds');
})->everyMinute()->name('app-import-feeds')->withoutOverlapping(5)->appendOutputTo(storage_path('logs/scheduler.log'));

// Automatic updates, where an admin turned them on (App\Services\Updates\AutomaticUpdates): every
// hour it tells the admins how the last one ended, and in its hour of the night asks for the next.
// On this rail it only ASKS: the update is run by app-run-requested-update, the next and last entry,
// in the same run, because the process that copies a release in must have nothing after it to do.
// Right before it, with nothing between: asked high in this file, with every hourly entry below
// still to come, a long batch let the request lapse (BackgroundUpdate::SECONDS) before this process
// got to it, or another minute's process took it and copied the release in while this one went on
// on the old classes. SchedulerHealthTest keeps it here. Keep in sync with
// AppController::translateData() (runAutomaticUpdate(), the last thing it does). Never on hosted.
Schedule::call(function () {
    if (! config('app.hosted')) {
        Artisan::call('app:auto-update');
    }
})->hourly()->name('app-auto-update')->withoutOverlapping(30)->appendOutputTo(storage_path('logs/scheduler.log'));

// The app update somebody asked for on the App Update page, run here because the scheduler has no
// time limit and no proxy that gives up (App\Services\Updates\BackgroundUpdate); on any other minute,
// word that the scheduler runs here, so the page knows it can be asked. LAST in this file, and it
// must stay last: it replaces the app's files under this process, and a task after it would run
// half on the old classes and half on the new. Selfhost only. Not on the HTTP rail, on purpose: see
// AppController::translateData(). An hour, as an update's own lock (UPDATE_LOCK_SECONDS); written
// out, because an update's own process loads the NEW version of this file over the OLD version's
// classes, so nothing here may name a constant outside a closure.
Schedule::call(function () {
    if (! config('app.is_nexus')) {
        app()->call([app(BackgroundUpdate::class), 'run']);
    }
})->everyMinute()->name('app-run-requested-update')->withoutOverlapping(60)->appendOutputTo(storage_path('logs/scheduler.log'));
