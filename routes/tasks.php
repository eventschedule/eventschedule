<?php

/*
 * Every scheduled task, once: routes/console.php registers them with Laravel's scheduler, and
 * App\Services\Scheduler\HttpRail runs the same ones for an install whose cron calls
 * /translate_data. The key is the entry's name, which /admin/queue shows and scheduled_task_runs is
 * keyed on.
 *
 *   run        what it runs: an Artisan command => its arguments, or a name => a closure
 *   every      the scheduler's own name for how often; `at` is its hour (UTC) when that matters
 *   overlap    minutes before a second copy may start, see below
 *   only       the kind of install it does anything on (ScheduledTask::isFor()), or a closure. Asked
 *              when the task runs, so an entry that is not for this install finishes at once
 *   lock       [name, seconds]: a lock both rails take, for what must not run twice at one moment.
 *              `overlap` only keeps the scheduler from itself, and an install may run both rails
 *   log        a log of its own, instead of scheduler.log
 *   http       another tier on the HTTP rail than `every` gives, or false for not at all
 *   http_last  true: after the rest of its tier on the HTTP rail; otherwise as listed here
 *
 * THE ORDER MATTERS. Everything due in a minute runs in one process, one task after another, so a
 * task killed on the way takes what is listed below it down with it, and a daily task is due in one
 * minute only. What is quick, or keeps a promise to somebody, comes first; what is slow, or depends on
 * somebody else's server, comes late; the last four are where SchedulerHealthTest wants them.
 *
 * OVERLAP. schedule:work starts a run every minute without waiting for the last one, so every task
 * says how long its lock may outlive it. A killed process never lets go of its lock, so this is also
 * how long a kill can cost: size it just above the task's own worst case and round up. Too short
 * lets a second copy start, which is what it is there to prevent. /admin/queue shows a task that has
 * been skipped for longer.
 *
 * A PLAIN FILE, and no class named outside a closure: an app update's own `migrate` loads the NEW
 * version of this file in a process that still holds the OLD version's classes.
 */

use App\Jobs\ProcessScheduledNewsletters;
use App\Services\Promotions\AdsService;
use App\Services\Promotions\MetaAdsService;
use App\Services\Updates\BackgroundUpdate;
use Illuminate\Support\Facades\Artisan;

return [
    // Before the queue, so the mail of a newsletter that is due leaves in the same run.
    'process-scheduled-newsletters' => [
        'run' => ['ProcessScheduledNewsletters' => fn () => (new ProcessScheduledNewsletters)()],
        'every' => 'everyMinute', 'overlap' => 10,
    ],

    // --sleep=0 because Worker::daemon() sleeps BEFORE it asks whether to stop on an empty queue, so
    // the default of 3 burns three seconds of every run on the normal state of things.
    //
    // An overlap of 5 is just above --max-time=120. Nothing else on the install drains the queue, so
    // a lock left behind stops all queued work, and it can be: a job that times out kills its own
    // process, which is the scheduler's.
    'process-queue' => [
        'run' => ['queue:work' => ['--stop-when-empty' => true, '--sleep' => 0, '--max-time' => 120, '--tries' => 3]],
        'every' => 'everyMinute', 'overlap' => 5,
    ],

    // The cap per job, the cooldown and the errors are the command's own, so the two rails give a job
    // the same number of tries though the HTTP rail asks at every call. It runs its own queue:work
    // when it pushed something.
    'retry-failed-jobs' => [
        'run' => ['app:retry-failed-jobs' => []],
        'every' => 'everyFiveMinutes', 'overlap' => 10, 'http' => 'everyMinute',
    ],

    // The buyer's mail of a paid sale whose process was stopped before it was queued
    // (App\Actions\Ticketing\QueueOwedMail): one read of an index when nobody is waiting. The mark on
    // the sale is what keeps anybody from being mailed twice. It starts no sale after 120 seconds.
    'app-queue-owed-mail' => ['run' => ['app:queue-owed-mail' => []], 'every' => 'everyFiveMinutes', 'overlap' => 10],

    'app-release-tickets' => ['run' => ['app:release-tickets' => []], 'every' => 'hourly', 'overlap' => 30],

    'app-expire-waitlist' => ['run' => ['app:expire-waitlist' => []], 'every' => 'hourly', 'overlap' => 30],

    // This is what makes curator sources correct; the hook in SaveEvent only makes them immediate.
    // Two set queries over the schedules that have sources, so a quiet install does almost no work.
    'app-sync-curator-sources' => ['run' => ['app:sync-curator-sources' => []], 'every' => 'everyFiveMinutes', 'overlap' => 10],

    // The privacy policy promises that realtime page views are deleted about an hour after a
    // visitor's last activity. On every install that turns realtime on.
    'realtime-prune' => ['run' => ['realtime:prune' => []], 'every' => 'everyFiveMinutes', 'overlap' => 10],

    // The slowest command here (an AI call and a pause per row). It stops at its budget and goes on
    // with the longest-waiting rows, so short runs often beat one long run that may be killed. Its
    // lock because two copies side by side bought every translation twice; not translate_data_lock,
    // which the HTTP rail holds around everything it does. A tier of its own there (HttpRail).
    'app-translate' => [
        'run' => ['app:translate' => fn () => Artisan::call('app:translate', ['--max-seconds' => config('usage.translation_max_seconds', 240)])],
        'every' => 'everyFifteenMinutes', 'overlap' => 20, 'lock' => ['app_translate_lock', 600], 'http' => 'translation',
    ],

    // Keeps "the latest release" known, so no admin page asks GitHub while it is drawn. Does nothing
    // on the nexus.
    'app-check-version' => ['run' => ['app:check-version' => []], 'every' => 'daily', 'overlap' => 30],

    // The same for the GitHub star count. On the nexus only; the command asks.
    'app-check-github-stars' => ['run' => ['app:check-github-stars' => []], 'every' => 'daily', 'overlap' => 30],

    // Writes the translation manager's texts from the database onto this container's disk, which a
    // deploy empties: a process that never does it serves the texts as they shipped. --no-prune,
    // because pruning deletes every file without a row, and a file made by hand with one typo in it
    // has none. What runs unattended writes and never deletes.
    'translations-publish' => ['run' => ['translations:publish' => ['--no-prune' => true]], 'every' => 'daily', 'overlap' => 30],

    'google-refresh-webhooks' => ['run' => ['google:refresh-webhooks' => []], 'every' => 'daily', 'overlap' => 60],

    'microsoft-refresh-webhooks' => ['run' => ['microsoft:refresh-webhooks' => []], 'every' => 'daily', 'overlap' => 60],

    // Reads other people's pages for as long as they take: last of the day on the HTTP rail, where a
    // request that is cut short would otherwise cost the day's upkeep below.
    'app-import-curator-events' => [
        'run' => ['app:import-curator-events' => []],
        'every' => 'daily', 'overlap' => 360, 'only' => 'not_hosted', 'http_last' => true,
    ],

    'app-send-graphic-emails' => ['run' => ['app:send-graphic-emails' => []], 'every' => 'hourly', 'overlap' => 30],

    'send-feedback-requests' => ['run' => ['app:send-feedback-requests' => []], 'every' => 'hourly', 'overlap' => 30],

    'send-appointment-reminders' => ['run' => ['app:send-appointment-reminders' => []], 'every' => 'hourly', 'overlap' => 30],

    // On every install: a promise to a GUEST, and on a selfhost the subscribe panel is the only place
    // a signed-out visitor can leave an address. Hourly is what lets an event published today reach
    // people today; how often anybody is mailed is usage.audience_announcement_min_hours. The command
    // claims a schedule's window before it sends.
    'send-event-announcements' => ['run' => ['app:send-event-announcements' => ['--apply' => true]], 'every' => 'hourly', 'overlap' => 30],

    // Also a promise to a guest, on every install: "tickets are on sale" is worth less by the hour,
    // and the reminder has a window to land in. usage.event_interest_recipient_batch bounds the
    // volume; each row is claimed before it is mailed.
    'send-event-interest-mail' => ['run' => ['app:send-event-interest-mail' => ['--apply' => true]], 'every' => 'hourly', 'overlap' => 30],

    // One reminder to confirm a sign-up, to somebody who asked for it.
    'remind-unconfirmed-subscribers' => ['run' => ['app:remind-unconfirmed-subscribers' => ['--apply' => true]], 'every' => 'hourly', 'overlap' => 30],

    // Ticket holders' reminders, on every install; each sale is claimed before it is mailed.
    'send-ticket-reminders' => ['run' => ['app:send-ticket-reminders' => ['--apply' => true]], 'every' => 'hourly', 'overlap' => 30],

    // Charges cards, so no two at one moment: the lock is the first guard, the claim on the row and
    // Stripe's idempotency key the next. 300 seconds is above the command's own budget of 120.
    'charge-installments' => [
        'run' => ['app:charge-installments' => []],
        'every' => 'hourly', 'overlap' => 30, 'lock' => ['app_charge_installments_lock', 300],
    ],

    'federation-push' => ['run' => ['federation:push' => []], 'every' => 'hourly', 'overlap' => 30],

    // Downloads pictures and deletes stored ones, so on the HTTP rail nothing of the hour waits for it.
    'federation-maintain' => ['run' => ['federation:maintain' => []], 'every' => 'hourly', 'overlap' => 45, 'http_last' => true],

    // Looks for an answer to a selfhost admin's question. The command does nothing unless
    // SELFHOST_SUPPORT_CHAT is on and an admin wrote in the last 14 days; on hosted there is nobody
    // to ask.
    'support-chat-sync' => ['run' => ['app:support-chat-sync' => []], 'every' => 'everyFifteenMinutes', 'overlap' => 10, 'only' => 'not_hosted'],

    'caldav-sync' => ['run' => ['caldav:sync' => []], 'every' => 'everyFifteenMinutes', 'overlap' => 30],

    'microsoft-sync' => ['run' => ['microsoft:sync' => []], 'every' => 'everyFifteenMinutes', 'overlap' => 30],

    'google-sync' => ['run' => ['google:sync' => []], 'every' => 'everyFifteenMinutes', 'overlap' => 30],

    // Schedules that look like somebody's private calendar, for /admin/private-calendars, and the
    // venues calendar imports made out of meeting links. Each run reads one bounded window of ids; on
    // the HTTP rail never in the request that ran the three syncs above (HttpRail).
    'calendar-exposure-scan' => [
        'run' => ['calendar:scan-exposures' => []],
        'every' => 'everyFifteenMinutes', 'overlap' => 20, 'http' => 'exposures',
    ],

    // The blog is the marketing site's, so it is written on the nexus only: a selfhosted SaaS is
    // hosted too. An AI's minute and a half, so late on the HTTP rail, where it has no hour of its own.
    'app-generate-sub-audience-blog' => [
        'run' => ['app:generate-sub-audience-blog' => []],
        'every' => 'daily', 'at' => '03:00', 'overlap' => 60, 'only' => 'nexus', 'log' => 'sub-audience-blog.log', 'http_last' => true,
    ],

    'audit-prune' => ['run' => ['audit:prune' => []], 'every' => 'daily', 'overlap' => 30],

    'app-cleanup-webhook-deliveries' => ['run' => ['app:cleanup-webhook-deliveries' => []], 'every' => 'daily', 'overlap' => 30],

    'app-cleanup-backups' => ['run' => ['app:cleanup-backups' => []], 'every' => 'daily', 'overlap' => 30],

    // Gallery uploads nobody saved (GalleryUtils::sync()).
    'app-prune-gallery-drafts' => ['run' => ['app:prune-gallery-drafts' => []], 'every' => 'daily', 'overlap' => 30],

    // Personal data past the periods the privacy policy states, on every install.
    'app-prune-personal-data' => ['run' => ['app:prune-personal-data' => []], 'every' => 'daily', 'overlap' => 30],

    // Videos whose embedding was switched off. Does nothing without a YouTube key.
    'recheck-video-embeds' => ['run' => ['app:recheck-video-embeds' => []], 'every' => 'daily', 'overlap' => 120],

    // The boost partners' monthly fee on what was really spent. Daily, so a month closes in every ad
    // account's timezone and a declined card is tried again.
    'boost-charge-statements' => ['run' => ['boost:charge-statements' => []], 'every' => 'daily', 'overlap' => 30, 'only' => 'hosted'],

    'boost-sync' => [
        'run' => ['boost:sync' => []],
        'every' => 'everyFifteenMinutes', 'overlap' => 30, 'only' => fn () => MetaAdsService::shouldSync(),
    ],

    'boost-expire-pending' => ['run' => ['boost:expire-pending' => []], 'every' => 'everyFifteenMinutes', 'overlap' => 30],

    // Apart from boost-sync, which wants Meta configured: an operator may run the on-network
    // promotions alone. Asks the master switch and NOT PromotionService::isEnabled(): campaigns are
    // prepaid and this settles and refunds them, so switching the network off must not strand
    // anybody's money. SyncPromotions::handle() decides which steps still apply.
    'promo-sync' => [
        'run' => ['promo:sync' => []],
        'every' => 'everyFifteenMinutes', 'overlap' => 30, 'only' => fn () => AdsService::isEnabled(),
    ],

    'app-sync-domain-statuses' => ['run' => ['app:sync-domain-statuses' => []], 'every' => 'everyFiveMinutes', 'overlap' => 10, 'only' => 'hosted'],

    'app-send-subscription-reminders' => ['run' => ['app:send-subscription-reminders' => []], 'every' => 'daily', 'overlap' => 60, 'only' => 'hosted'],

    // Hourly: the first nudge is due an hour after signing up, and 91% of the people who activate do
    // it inside that hour.
    'send-onboarding-nudges' => ['run' => ['app:send-onboarding-nudges' => ['--apply' => true]], 'every' => 'hourly', 'overlap' => 30, 'only' => 'hosted'],

    // The two mails to owners. Hourly, and never with --now: each goes out in the owner's own local
    // morning (OwnerLocalTime), and one fixed hour would be midnight for somebody. A nudge a week at
    // most and none within two days of the digest; the digest claims the owner's local week.
    'app-send-activation-nudges' => ['run' => ['app:send-activation-nudges' => ['--apply' => true]], 'every' => 'hourly', 'overlap' => 30, 'only' => 'hosted'],

    'app-send-owner-digests' => ['run' => ['app:send-owner-digests' => ['--apply' => true]], 'every' => 'hourly', 'overlap' => 45, 'only' => 'hosted'],

    'app-notify-pending-changes' => [
        'run' => ['app:notify-request-changes' => [], 'app:notify-fan-content-changes' => [], 'app:notify-poll-option-changes' => []],
        'every' => 'daily', 'at' => '12:00', 'overlap' => 60, 'http' => 'noon',
    ],

    'app-send-carpool-reminders' => ['run' => ['app:send-carpool-reminders' => []], 'every' => 'hourly', 'overlap' => 30],

    // Today's MRR for the dashboard's chart (RecurringRevenue). Hourly over the day's one row, so a
    // missed run leaves no hole.
    'app-record-mrr' => ['run' => ['app:record-mrr' => []], 'every' => 'hourly', 'overlap' => 10, 'only' => 'hosted'],

    // Laravel's database cache deletes an expired row only when its key is read again, and the
    // per-visitor daily keys never are, so the table grew without bound. After the hour's mail, and 20
    // seconds at most; what does not fit at midnight, when every daily key expires, is finished over
    // the next hours. Does nothing on another store.
    'app-prune-cache' => ['run' => ['app:prune-cache' => []], 'every' => 'hourly', 'overlap' => 30],

    // The venue map's address lookups (App\Services\Venues\PlaceLookupService): four a run at most,
    // which is the search service's limit for a script on a timer, and none where no address search is
    // configured. The lock it shares with the queued job is inside the service.
    'app-place-venues' => ['run' => ['app:place-venues' => []], 'every' => 'everyMinute', 'overlap' => 2],

    // The vendor map's mail (VendorClaimNotifier): new claims and "not coming" to the market's
    // editors, once a quarter of an hour per map at most, and the organizer's answers to vendors two
    // minutes after they were given, so Undo is real. The lock per map is the notifier's.
    'app-send-vendor-map-notices' => ['run' => ['app:send-vendor-map-notices' => []], 'every' => 'everyFiveMinutes', 'overlap' => 10],

    // The vendor map's private pictures: AI photos after a day (the privacy policy's promise) and a
    // declined vendor's photo after a month.
    'app-prune-vendor-map-drafts' => ['run' => ['app:prune-vendor-map-drafts' => []], 'every' => 'hourly', 'overlap' => 30],

    // "Describe it": a request whose worker was killed, or that nobody answered for three days, ends and
    // is mailed; then what people sent is let go of when its time is over (the privacy policy's).
    'app-finish-setups' => ['run' => ['app:finish-setups' => []], 'every' => 'everyMinute', 'overlap' => 5, 'only' => 'nexus'],
    'app-prune-setups' => ['run' => ['app:prune-setups' => []], 'every' => 'hourly', 'overlap' => 30, 'only' => 'nexus'],

    // The flyers the flyer maker's Publish left waiting (FlyerHandoff), after their two hours.
    'app-prune-tool-handoffs' => ['run' => ['app:prune-tool-handoffs' => []], 'every' => 'hourly', 'overlap' => 15],

    'app-generate-daily-blog-post' => ['run' => ['app:generate-daily-blog-post' => []], 'every' => 'daily', 'overlap' => 60, 'only' => 'nexus'],

    // Sites that may be serving a copy of the marketing pages (MarketingCopyWatch): ten hosts at
    // most, two pages each, 15 seconds a fetch.
    'app-check-marketing-copies' => ['run' => ['app:check-marketing-copies' => []], 'every' => 'daily', 'overlap' => 15, 'only' => 'nexus'],

    'app-process-referral-credits' => ['run' => ['app:process-referral-credits' => []], 'every' => 'daily', 'overlap' => 30, 'only' => 'hosted'],

    'app-update-geoip' => ['run' => ['app:update-geoip' => []], 'every' => 'monthly', 'overlap' => 60],

    // What an event counts beside its sales, compared with the sales (App\Services\Admin\SalesBooksWatch).
    // It changes nothing; what differs is a row on /admin. Reads every ticket type, so it stands down
    // here with the long ones.
    'app-check-sales-books' => ['run' => ['app:check-data' => ['check' => 'sales-books', '--keep' => true]], 'every' => 'daily', 'overlap' => 60],

    // The demo reset: about three minutes and the most memory of anything here, since it drops and
    // re-seeds every demo schedule. On 2026-11-01 and 11-02 the worker was killed inside it at
    // midnight while it stood in the middle of the list, and the ten daily tasks below it did not run
    // either day. Down here a reset that dies costs itself and what follows.
    'app-setup-demo' => ['run' => ['app:setup-demo' => []], 'every' => 'hourly', 'overlap' => 30, 'only' => 'hosted'],

    // The addresses schedules keep reading for events (App\Services\Feeds\FeedImporter). Every minute,
    // though a feed is due about once an hour: its next_check_at says when, so most runs are one
    // query. A read makes events, and making one pushes it to connected calendars there and then, so
    // its length depends on other people's servers: no mail and no money waits behind it. It starts
    // nothing new after 20 seconds, and its lock is inside the command.
    'app-import-feeds' => ['run' => ['app:import-feeds' => []], 'every' => 'everyMinute', 'overlap' => 5],

    // Automatic updates, where an admin turned them on (App\Services\Updates\AutomaticUpdates): tells
    // the admins how the last one ended, and in its hour of the night asks for the next. On the
    // scheduler it only ASKS; the entry below runs it, in the same process and with nothing between.
    // Asked at the top of the hour with every hourly task still to come, a long batch let the request
    // lapse (BackgroundUpdate::SECONDS), or another minute's process took it and copied the release
    // in while this one went on with the old classes. On the HTTP rail it may run the update in the
    // request, so it is the last thing translateData() does.
    'app-auto-update' => ['run' => ['app:auto-update' => []], 'every' => 'hourly', 'overlap' => 30, 'only' => 'not_hosted', 'http' => 'last'],

    // The update somebody asked for on the App Update page, run here because the scheduler has no
    // time limit and no proxy that gives up (App\Services\Updates\BackgroundUpdate); on any other
    // minute, word that the scheduler runs here, so the page knows it can be asked. LAST, and it must
    // stay last: it replaces the app's files under this process. Not on the HTTP rail, where the click
    // runs the update itself. An hour, as an update's own lock has.
    'app-run-requested-update' => [
        'run' => ['BackgroundUpdate' => fn () => app()->call([app(BackgroundUpdate::class), 'run'])],
        'every' => 'everyMinute', 'overlap' => 60, 'only' => 'not_nexus', 'http' => false,
    ],
];
