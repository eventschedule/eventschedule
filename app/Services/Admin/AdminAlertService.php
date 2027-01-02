<?php

namespace App\Services\Admin;

use App\Models\BlogPost;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\BoostStatement;
use App\Models\EventFeed;
use App\Models\FederatedInstance;
use App\Models\LegalDocument;
use App\Models\Newsletter;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleRefund;
use App\Models\SetupRequest;
use App\Models\SupportMessage;
use App\Models\TranslationOverride;
use App\Models\TranslationSuggestion;
use App\Services\Accounts\SpamWatch;
use App\Services\AppUpdateService;
use App\Services\Audience\AudienceMailGuard;
use App\Services\Calendars\CalendarExposureWatch;
use App\Services\Marketing\MarketingCopyWatch;
use App\Services\Plans\PlanPriceUtils;
use App\Services\Promotions\PromotionService;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Scheduler\SchedulerHealth;
use App\Services\Venues\PlaceLookupService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Aggregates every queue in /admin that is waiting on a site admin into a single
 * sorted list of to-do rows, so the admin dashboard can show them in one panel and
 * the admin nav can badge the sections they live under.
 *
 * Rows are shaped like Dashboard\PendingActions::items() output (type, count,
 * title, subtitle, url, color) so both dashboards share the needs-attention
 * component, plus two keys only the nav reads: 'nav' (which dropdown) and 'tab'
 * (which item inside it).
 *
 * Each count deliberately reuses the query the destination page already runs, so a
 * badge and the page it links to can never disagree.
 */
class AdminAlertService
{
    /**
     * Ordered alert definitions. Position in this array is the sort priority:
     * breakage and held-up money first, then the review queues.
     *
     * Every row here must be something a site admin can actually act on. A count that
     * is really waiting on someone else - a schedule owner who never verified, a
     * referred user who never converted - is a metric, not a queue: it never drains,
     * it inflates the panel's header total (which is a plain sum of counts) and it
     * pins a permanent nav badge, which is exactly the signal SEVERITY exists to
     * protect. Those belong on their own admin page as a stat, not in here.
     */
    private const DEFINITIONS = [
        // First, because nothing else in this list is more broken. Every other row is a queue
        // someone has to work through; this one means the thing that drains those queues - and
        // sends every reminder, charges every installment and syncs every calendar - is not
        // running at all.
        'scheduler_stalled',
        // Above jobs_failed: a queue that has stopped draining is a worse condition than one job
        // that broke, and it is the failure the /admin/queue banner already warns about without
        // ever reaching the dashboard panel or the nav badge.
        'jobs_stalled',
        'jobs_failed',
        // Amber, first of the amber rows: the PHP this install runs on is older than the release
        // that fixed PHP2Shell (CVE-2026-109618 and CVE-2026-109619), a remote code execution flaw.
        // Amber and not red because a version number cannot see a fix a distribution backported
        // (Debian and Ubuntu patch their packages and keep the old number), so on those the row
        // asks the operator to check. Nothing in the app can fix it; upgrading PHP clears it.
        'php_vulnerable',
        // Amber, beside the queue rows: nothing is broken for visitors, but the privacy policy
        // promises realtime page views are deleted about an hour after last activity, and rows
        // twice that old mean neither cron rail is running realtime:prune.
        'realtime_prune_stalled',
        // Amber, beside it: no page is broken, but owners who switched a venue map on are
        // waiting for one that cannot be finished while the address search does not answer.
        'venue_map_lookups_failing',
        // Amber, with the other things of ours that stopped: half of all feeds failing at once
        // is not each source having a bad day. While it shows, no owner is mailed that their
        // feed is broken and none is paused for it (FeedImporter::failed()).
        'feeds_failing',
        // Above subscriptions_unrecognized: that customer at least still has the schedule they
        // are paying for. This one is being charged for a schedule that no longer exists, and
        // nothing left in the app lets them stop it.
        'subscriptions_orphaned',
        // Above every review queue below it: this is money moving against a customer who is
        // simultaneously losing the tier they are paying for, and nothing else reports it.
        'subscriptions_unrecognized',
        'domains_failed',
        'boosts_stuck',
        'boosts_failed',
        'sales_mismatch',
        // Above the review queues below it for the same reason as sales_mismatch: a refund whose
        // outcome the gateway never confirmed may ALREADY have moved the buyer's money, and
        // nothing else in the app reports it. The claim also holds its amount against the sale's
        // refundable balance, so until a person resolves it the owner's Refund control is gone.
        'refunds_unconfirmed',
        'boosts_mismatch',
        // Amber, after the money a person has to settle: the nightly look found an event whose count
        // of tickets, registrations or revenue is not what its sales add up to (SalesBooksWatch).
        // Nobody is out of pocket, but a count that is too low sells a place twice.
        'sales_books_differ',
        'promos_pending',
        // Boost partners: a partner share waiting for the one-time confirmation, a partner boost
        // that has sat approved and paid without reaching Meta, and a monthly fee that failed.
        'boost_partners_waiting',
        'boost_partner_launches_stuck',
        'boost_statements_failed',
        // Amber, a queue to work through: accounts with a watched word ("paypal", "bitcoin") in a
        // schedule they own or an event they made, or in their own name once they own a schedule
        // (SpamWatch). Above the review queues of
        // our own, because a spam schedule is a public page under our name until someone looks.
        //
        // Just above it, amber: schedules a calendar sync made into somebody's private calendar,
        // meeting passcodes and email threads on a public page (CalendarExposureWatch). A person's
        // own details in public until someone looks, which is the more urgent of the two.
        'calendar_exposures',
        'spam_suspects',
        // Amber: a schedule's newsletter held for review (AudienceMailGuard) is an owner waiting
        // to reach their audience, and a paused account that asked for its email back is too.
        'newsletters_review',
        'mail_access_requests',
        // A paying account a watched word or a shared card would have paused: nothing stopped.
        'mail_flagged',
        // Amber: a site serving a copy of the marketing pages (MarketingCopyWatch). Drains when
        // the operator marks it contacted or not a copy.
        'marketing_copies',
        // Amber: somebody waits for the schedule they described, because the check was not sure
        // (SetupScreen). Drains by the operator's answer, or after three days by itself (EndSetup).
        'setups_held',
        'federation_flagged',
        'federation',
        'translation_suggestions',
        'support_unread',
        // Blue, a queue to read: posts the blog's writer finished and its check would not
        // publish (BlogWriter::store()). Until 2026-10 a post that failed was thrown away.
        'blog_posts_held',
        'boosts_disapproved',
        'domains_pending',
        'translations_unshared',
        // A selfhosted install that collects personal data but still points its visitors at
        // eventschedule.com's privacy policy, which names our company, our providers and our
        // retention - none of it theirs. Amber: nothing is broken, but the operator owes their
        // visitors their own notice (GDPR Art. 13), and the built-in one is not it.
        'privacy_policy_missing',
        // Last: informational, and unlike every other row above it does not drain by the
        // operator clearing a queue, only by them choosing to update.
        'app_update_available',
    ];

    /**
     * How far back a boost failure or ad rejection still counts as actionable.
     * Nothing ever transitions a campaign out of 'failed', and Meta's DISAPPROVED
     * is never cleared, so an unbounded count would pin a permanent badge.
     * Public because App\View\Admin\BoostPage::alerts() windows its lists to match.
     */
    public const BOOST_ALERT_DAYS = 30;

    /**
     * How long a refund claim may sit unconfirmed before it is a person's problem rather than
     * latency. Public because AdminRevenueController::revenue() windows its list to match.
     */
    public const REFUND_GRACE_MINUTES = 15;

    /**
     * How long a DUE job may sit before the queue counts as stalled. Matches the threshold the
     * /admin/queue banner renders, so the badge and the page it links to cannot disagree.
     */
    public const JOBS_STALLED_MINUTES = 60;

    /**
     * Nav badge colour precedence. A group's badge takes the highest severity it
     * contains, so a red badge keeps meaning "something is broken" even when
     * informational rows are counted alongside it.
     */
    private const SEVERITY = ['red' => 3, 'amber' => 2, 'blue' => 1];

    /**
     * The first release of each PHP branch with the PHP2Shell fixes (2026-10-21). A branch
     * not listed (7.x, 8.0, 8.1) has no fixed release and counts as vulnerable.
     */
    private const PHP_FIXED_RELEASES = ['8.2' => '8.2.35', '8.3' => '8.3.36', '8.4' => '8.4.27', '8.5' => '8.5.12'];

    /**
     * Memoized for the request: the nav composer and the dashboard controller both
     * ask for this, and it is a dozen COUNT queries.
     */
    private static ?Collection $cache = null;

    /**
     * Both `roles` counts resolved in one pass. `custom_domain_status` is unindexed
     * and the nav composer runs on every admin page, so two separate COUNTs meant two
     * full scans of the tenant table per render.
     */
    private static ?object $roleCounts = null;

    private static ?bool $schedulerStalled = null;

    /**
     * Every pending admin action, highest priority first. Rows with a zero count are
     * omitted, so an empty collection means there is nothing to do.
     */
    public static function items(): Collection
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $isNexus = config('app.is_nexus');
        $isHosted = config('app.hosted');

        // Each step hands back its rows' counts uncounted, keyed by type; the loop below runs them,
        // in DEFINITIONS order.
        $counts = self::operationsCounts($isNexus)
            + self::moneyCounts($isHosted)
            + self::nexusQueues($isNexus)
            + self::reviewQueues($isHosted)
            + self::remainingQueues($isHosted, $isNexus);

        $items = collect();

        foreach (self::DEFINITIONS as $type) {
            $count = (int) $counts[$type]();

            if ($count > 0 && $row = self::row($type, $count)) {
                $items->push($row);
            }
        }

        return self::$cache = $items;
    }

    /**
     * Things of ours that stopped or are out of date: the scheduler, the PHP this runs on, the queue,
     * the privacy notice an install that collects data owes, realtime pruning, the venue map's
     * address search and the feeds.
     *
     * @return array<string, \Closure>
     */
    private static function operationsCounts($isNexus): array
    {
        return [
            // Both cron rails write scheduler.last_run_at once a tick, even on the minutes when
            // nothing was due, so a missing or stale key means the scheduler itself stopped.
            //
            // Suppressed under APP_TESTING because the key is never written in a test run and an
            // always-on row would break every assertion that the panel is empty. The alert's own
            // coverage lives in tests/Feature/SchedulerHealthTest.php, which overrides the flag.
            //
            // Reads the shared cache store. On a multi-container install with CACHE_STORE=file
            // this would fire permanently - which is the correct signal that the deployment is
            // misconfigured, since every scheduler mutex is equally per-container there.
            'scheduler_stalled' => function () {
                if (config('app.is_testing')) {
                    return 0;
                }

                return self::schedulerIsStalled() ? 1 : 0;
            },

            // Suppressed under APP_TESTING for the same reason as the row above: a developer's own
            // PHP decides it, so it would break every assertion that the panel is empty.
            'php_vulnerable' => fn () => (! config('app.is_testing') && self::phpIsVulnerable(PHP_VERSION)) ? 1 : 0,

            // Jobs that are DUE and still waiting. available_at, not created_at: a delayed
            // dispatch (ReconcileBoostCampaign is +24h) is written with created_at = now, so
            // keying on created_at would pin a permanent badge on a perfectly healthy queue -
            // exactly the "never drains" shape this class's docblock forbids.
            //
            // Suppressed while the scheduler is stalled: nothing drains the queue then, so a
            // backlog is a symptom of the row above, and two red rows for one cause drains the
            // signal.
            'jobs_stalled' => function () {
                if (config('app.is_testing') || self::schedulerIsStalled()) {
                    return 0;
                }

                // exists(), not count(). Two reasons, and both matter.
                //
                // jobs is indexed on queue only, so a COUNT over available_at has to read every
                // row. exists() adds a LIMIT 1 and stops at the first match - which is the case
                // that matters, because it is the one where the table is big. With no match it
                // still scans, so this stays cheap only while a healthy queue stays near-empty,
                // which is the design: the schedule drains it every minute.
                //
                // And this class's own docblock forbids a row whose count inflates the panel's
                // header total: a backlog of 8,000 jobs would add 8,000 to a to-do list whose
                // other rows are single digits. It is one condition, so it counts as one.
                return DB::table('jobs')
                    ->where('available_at', '<=', now()->subMinutes(self::JOBS_STALLED_MINUTES)->timestamp)
                    ->exists() ? 1 : 0;
            },

            'jobs_failed' => fn () => DB::table('failed_jobs')->count(),

            // A flag. Not on the nexus, whose built-in pages ARE its policy. Only where the install
            // collects something from people other than its operator: consent-gated tracking, open
            // registration, or sales.
            'privacy_policy_missing' => function () use ($isNexus) {
                if ($isNexus) {
                    return 0;
                }

                $privacy = LegalDocument::index()['privacy'] ?? null;

                if ($privacy && ($privacy['url'] || $privacy['has_content'])) {
                    return 0;
                }

                return (consent_required() || public_registration_enabled() || Sale::query()->exists()) ? 1 : 0;
            },

            // A flag, not a count: one stale row is as much of a broken promise as a thousand.
            // Guarded because the table is new and a selfhost install may not have migrated yet.
            'realtime_prune_stalled' => function () {
                try {
                    return DB::table('realtime_hits')
                        ->where('last_seen_at', '<', RealtimeTracker::ts(RealtimeTracker::now()->subHours(2)))
                        ->exists() ? 1 : 0;
                } catch (\Throwable) {
                    return 0;
                }
            },

            // A flag: the venue map's address search (PlaceLookupService) has not given an answer
            // for an hour. The mark is set by the first failure in transit and cleared by the next
            // answer, so a single timeout never shows here.
            'venue_map_lookups_failing' => function () {
                if (! PlaceLookupService::enabled()) {
                    return 0;
                }

                $since = Cache::get(PlaceLookupService::FAILING_SINCE_KEY);

                return is_numeric($since) && $since <= now()->subHour()->timestamp ? 1 : 0;
            },

            // How many feeds are failing, when that is many at once (EventFeed::manyFailing()):
            // one feed that cannot be read is its schedule's news, not ours.
            'feeds_failing' => function () {
                if (! EventFeed::tablesReady() || ! EventFeed::manyFailing()) {
                    return 0;
                }

                return EventFeed::whereNull('paused_at')->where('failure_count', '>', 0)->count();
            },
        ];
    }

    /**
     * Money held up or moving the wrong way: subscriptions on a price the app cannot resolve or for
     * a deleted schedule, custom domains that failed, boosts stuck, failed or mismatched, sales and
     * refunds a person has to settle, and paid promotions waiting for review.
     *
     * @return array<string, \Closure>
     */
    private static function moneyCounts($isHosted): array
    {
        return [
            // A live subscription whose stripe_price is none of the four configured IDs.
            //
            // PlanPriceUtils resolves a tier ONLY by exact match against those four, so an
            // unrecognized ID means hasActiveEnterpriseSubscription() returns false while Stripe
            // keeps charging the Enterprise rate, both webhook handlers decline to write, and
            // RecurringRevenue (the dashboard's ARR, the growth page's MRR) books that customer
            // at zero - with nothing but a Log::warning to announce any of it. See
            // PlanPriceUtils::tierFor().
            //
            // Reads the four through PlanPriceUtils rather than re-listing the config keys, so
            // this row cannot disagree with the recognition the rest of the app performs.
            // past_due is live on purpose: Stripe is still retrying and the role keeps access
            // through the dunning window, so a stranded past_due subscriber has exactly the
            // problem being looked for.
            'subscriptions_unrecognized' => function () {
                $configured = self::configuredPriceIds();

                // Nothing configured means no Stripe plans on this install, not that every
                // subscription is stranded - counting them all would badge a selfhost install
                // that never sold a plan.
                if ($configured === []) {
                    return 0;
                }

                return DB::table('subscriptions')
                    ->where('type', 'default')
                    ->whereIn('stripe_status', ['active', 'trialing', 'past_due'])
                    ->where(fn ($q) => self::unrecognizedPrice($q, $configured))
                    ->count();
            },

            // Still billing, but the schedule it pays for is gone - hard-deleted (the row is
            // missing: subscriptions.role_id has no foreign key) or soft-deleted. Every delete path
            // now cancels first (CancelBillingForDeletion::handle()), so this is the backlog from
            // before that, plus anything a future delete path forgets.
            'subscriptions_orphaned' => fn () => self::orphanedBilling()->count(),

            'domains_failed' => fn () => $isHosted ? (int) self::roleCounts()->domains_failed : 0,

            // "pending_payment" is normal for a few minutes; past that the Stripe
            // callback never arrived and someone has to look. Mirrors App\View\Admin\BoostPage::alerts().
            'boosts_stuck' => fn () => BoostCampaign::where('status', 'pending_payment')
                ->where('created_at', '<', now()->subMinutes(30))
                ->count(),

            'boosts_failed' => fn () => BoostCampaign::where('status', 'failed')
                ->where('created_at', '>=', now()->subDays(self::BOOST_ALERT_DAYS))
                ->count(),

            'sales_mismatch' => fn () => Sale::where('status', 'amount_mismatch')->count(),
            // The grace window keeps a refund that is merely in flight out of the list; a claim
            // still unresolved after it is one a person has to settle against the dashboard,
            // because nothing here will ever retry it. Shares its predicate with the panel on
            // /admin/revenue that lists them, so the badge and the table cannot disagree.
            'refunds_unconfirmed' => fn () => self::unconfirmedRefunds()->count(),

            // One condition however many counts are off, like the jobs that wait: the card lists them.
            'sales_books_differ' => fn () => SalesBooksWatch::found() ? 1 : 0,

            'boosts_mismatch' => fn () => BoostCampaign::where('billing_status', 'amount_mismatch')->count(),

            // Approve-before-serve: a paid campaign sitting here is an advertiser who has
            // been charged and is waiting, so it is queued as actionable rather than
            // informational. Gated on the operator switch so an instance that never enabled
            // the network cannot accrue a queue it has no screen for.
            'promos_pending' => fn () => PromotionService::isEnabled()
                ? BoostCampaign::awaitingReview()->count()
                : 0,
        ];
    }

    /**
     * The nexus's own queues: instances flagged or waiting, translation suggestions, held blog posts.
     *
     * @return array<string, \Closure>
     */
    private static function nexusQueues($isNexus): array
    {
        return [
            // Nexus-only: AdminFederationController and the suggestion endpoints abort
            // at runtime on the wrong install type, so counting there would badge a 404.
            //
            // An instance whose site_url stops matching is flagged. ApiFederationController
            // downgrades it to pending only when the change arrives on the register
            // endpoint; the sync path flags an approved instance and leaves it approved,
            // where the queue's default status=pending filter hides it. Scoped to
            // approved on purpose: a flagged *suspended* instance is already dealt with,
            // and surfacing it would undo "no escape from moderation".
            'federation_flagged' => fn () => $isNexus
                ? FederatedInstance::whereNotNull('flagged_at')
                    ->where('status', FederatedInstance::STATUS_APPROVED)
                    ->count()
                : 0,

            'federation' => fn () => $isNexus ? FederatedInstance::pending()->count() : 0,

            'translation_suggestions' => fn () => $isNexus ? TranslationSuggestion::pending()->count() : 0,

            'blog_posts_held' => fn () => $isNexus ? BlogPost::heldForReview()->count() : 0,

            'setups_held' => function () use ($isNexus) {
                try {
                    return $isNexus ? SetupRequest::where('status', SetupRequest::HELD)->count() : 0;
                } catch (QueryException $e) {
                    if ($e->getCode() !== '42S02') {
                        report($e);
                    }

                    return 0;
                }
            },
        ];
    }

    /**
     * What a person has to look at: private calendars made public, accounts that may be spam, held
     * newsletters, senders asking for their email back or flagged, and copies of the marketing pages.
     *
     * @return array<string, \Closure>
     */
    private static function reviewQueues($isHosted): array
    {
        return [
            // Guarded because spam_clearances is new and a selfhost install may not have
            // migrated yet: the nav must not 500 in the middle of an update. Only a missing
            // table is quiet; anything else is reported, or the row would vanish for good.
            // Guarded as spam_suspects is, for the same reason: new tables on an install that may
            // not have migrated yet.
            'calendar_exposures' => function () {
                try {
                    return CalendarExposureWatch::count();
                } catch (QueryException $e) {
                    if ($e->getCode() !== '42S02') {
                        report($e);
                    }

                    return 0;
                }
            },

            'spam_suspects' => function () {
                try {
                    return SpamWatch::count();
                } catch (QueryException $e) {
                    if ($e->getCode() !== '42S02') {
                        report($e);
                    }

                    return 0;
                }
            },

            // Hosted only, as the guard is. Guarded as spam_suspects is: new columns on an
            // install that may not have migrated yet.
            'newsletters_review' => function () use ($isHosted) {
                if (! $isHosted) {
                    return 0;
                }

                try {
                    return AudienceMailGuard::heldQuery()->count();
                } catch (QueryException $e) {
                    if (! in_array($e->getCode(), ['42S02', '42S22'], true)) {
                        report($e);
                    }

                    return 0;
                }
            },

            'mail_access_requests' => function () use ($isHosted) {
                if (! $isHosted) {
                    return 0;
                }

                try {
                    return AudienceMailGuard::openRequests()->count();
                } catch (QueryException $e) {
                    if (! in_array($e->getCode(), ['42S02', '42S22'], true)) {
                        report($e);
                    }

                    return 0;
                }
            },

            'mail_flagged' => function () use ($isHosted) {
                if (! $isHosted) {
                    return 0;
                }

                try {
                    return AudienceMailGuard::flagged()->count();
                } catch (QueryException $e) {
                    if (! in_array($e->getCode(), ['42S02', '42S22'], true)) {
                        report($e);
                    }

                    return 0;
                }
            },

            'marketing_copies' => function () {
                try {
                    return MarketingCopyWatch::count();
                } catch (QueryException $e) {
                    if ($e->getCode() !== '42S02') {
                        report($e);
                    }

                    return 0;
                }
            },
        ];
    }

    /**
     * Boost partners, the support inbox, Meta's disapprovals, domains waiting, translation fixes
     * not shared yet, and an update.
     *
     * @return array<string, \Closure>
     */
    private static function remainingQueues($isHosted, $isNexus): array
    {
        return [
            'boost_partners_waiting' => fn () => $isHosted
                ? BoostPartner::whereNotNull('enabled_at')->where('connection_method', 'partner_share')
                    ->whereNotNull('ad_account_id')->whereNull('confirmed_at')->whereNull('connection_error')->count()
                : 0,
            'boost_partner_launches_stuck' => fn () => BoostCampaign::whereNotNull('boost_partner_id')->where('status', 'in_review')
                ->whereNull('meta_campaign_id')->where('updated_at', '<=', now()->subMinutes(30))->count(),
            'boost_statements_failed' => fn () => BoostStatement::whereIn('status', ['failed', 'action_required'])->count(),

            'support_unread' => fn () => $isHosted
                ? SupportMessage::where('is_from_admin', false)->whereNull('read_at')->count()
                : 0,

            // Meta's verdict lands in boost_ads.meta_status; boost_ads.status is a
            // separate lowercase app enum that is never set to DISAPPROVED. Matching on
            // `status` here would be a permanently dead alert.
            'boosts_disapproved' => fn () => BoostCampaign::where('created_at', '>=', now()->subDays(self::BOOST_ALERT_DAYS))
                ->whereHas('ads', function ($query) {
                    $query->where('meta_status', 'DISAPPROVED');
                })->count(),

            'domains_pending' => fn () => $isHosted ? (int) self::roleCounts()->domains_pending : 0,

            // The mirror image of translation_suggestions: on a selfhosted install
            // these are local fixes that have not been offered back to the nexus yet.
            'translations_unshared' => fn () => $isNexus ? 0 : TranslationOverride::unshared()->count(),

            // A pure cache read. This composer runs on EVERY admin page render, and
            // getVersionAvailable() is an outbound call to GitHub - which allows 60 an hour
            // unauthenticated - so a cold cache must read "no update", not block the nav on a
            // network round trip. The daily app:check-version command is what keeps it warm.
            'app_update_available' => fn () => (! $isNexus && app(AppUpdateService::class)->isUpdateAvailable()) ? 1 : 0,
        ];
    }

    /**
     * Badge data for the admin nav, keyed by dropdown and by item:
     * ['nav' => [dropdown => ['count' => int, 'color' => string]], 'tab' => [item => ...]].
     *
     * Each group carries the highest severity it contains. Without this a slow-moving
     * blue review queue would paint the nav the same red as a failed job and drain the
     * signal from both.
     */
    public static function badges(): array
    {
        $items = self::items();

        $group = fn (string $key) => $items->groupBy($key)->map(fn ($rows) => [
            'count' => $rows->sum('count'),
            'color' => $rows->sortByDesc(fn ($row) => self::SEVERITY[$row['color']] ?? 0)->first()['color'],
        ])->all();

        return [
            'nav' => $group('nav'),
            'tab' => $group('tab'),
        ];
    }

    /**
     * Drop the memoized counts. Only needed in tests, which seed rows after a page
     * render has already primed the cache.
     */
    public static function flush(): void
    {
        self::$cache = null;
        self::$roleCounts = null;
        self::$schedulerStalled = null;
    }

    /**
     * Both `roles` tallies in one scan, memoized for the request.
     *
     * The predicates mirror AdminDomainController::domains() exactly - base
     * `whereNotNull('custom_domain')` plus the status filter, and deliberately NO
     * custom_domain_mode filter, because the list the alert links to has none either.
     * (Filtering on mode here would undercount: RoleController's provisioning catch
     * block sets custom_domain_status = 'failed' even while switching a role away
     * from direct mode.)
     */
    private static function roleCounts(): object
    {
        if (self::$roleCounts !== null) {
            return self::$roleCounts;
        }

        return self::$roleCounts = Role::selectRaw(
            "SUM(custom_domain IS NOT NULL AND custom_domain_status = 'failed') AS domains_failed,
             SUM(custom_domain IS NOT NULL AND custom_domain_status = 'pending') AS domains_pending"
        )->first();
    }

    /** Whether $version is older than the first release of its branch with the PHP2Shell fixes. */
    public static function phpIsVulnerable(string $version): bool
    {
        $branch = implode('.', array_slice(explode('.', $version), 0, 2));

        if (version_compare($branch, '8.5', '>')) {
            return false;
        }

        $fixed = self::PHP_FIXED_RELEASES[$branch] ?? null;

        return $fixed === null || version_compare($version, $fixed, '<');
    }

    /**
     * Shared by scheduler_stalled and jobs_stalled, memoized so the two rows read the same clock:
     * called twice, now() advances between them and the cascade could otherwise disagree with
     * itself within a single render.
     */
    private static function schedulerIsStalled(): bool
    {
        return self::$schedulerStalled ??= SchedulerHealth::isStalled();
    }

    /**
     * "This subscription is on a price the app cannot resolve", expressed the way Cashier
     * resolves it - shared with AdminRevenueController::revenue() so the count and the panel it links to
     * cannot disagree.
     *
     * Two branches because Cashier has two. Subscription::hasMultiplePrices() is literally
     * `is_null($this->stripe_price)`, so a null price sends hasPrice() to subscription_items and a
     * non-null one is compared directly. Checking only the column would silently miss a
     * multi-price subscription whose items name nothing configured - which loses its tier exactly
     * like a single-price one, and which nothing else in the app would report.
     *
     * @param  array<int, string>  $configured  the four current STRIPE_PRICE_* ids
     */
    public static function unrecognizedPrice($query, array $configured)
    {
        return $query
            ->where(fn ($q) => $q->whereNotNull('stripe_price')->whereNotIn('stripe_price', $configured))
            ->orWhere(fn ($q) => $q->whereNull('stripe_price')->whereNotExists(
                fn ($sub) => $sub->select(DB::raw(1))
                    ->from('subscription_items')
                    ->whereColumn('subscription_items.subscription_id', 'subscriptions.id')
                    ->whereIn('subscription_items.stripe_price', $configured)
            ));
    }

    /**
     * Subscriptions Stripe will still charge whose schedule has been deleted, outright or by
     * flag. Public because AdminRevenueController::revenue() lists exactly these rows, and the operator
     * cancels them by hand in the Stripe dashboard.
     *
     * A leftJoin, so a hard-deleted schedule (no row at all) is found; "will still charge" is the
     * same predicate Role::liveBillingSubscriptions() cancels on.
     */
    public static function orphanedBilling()
    {
        return DB::table('subscriptions')
            ->leftJoin('roles', 'roles.id', '=', 'subscriptions.role_id')
            ->whereNotIn('subscriptions.stripe_status', Role::BILLING_ENDED_STATUSES)
            ->whereNull('subscriptions.ends_at')
            ->where(fn ($q) => $q->whereNull('roles.id')->orWhere('roles.is_deleted', true));
    }

    /**
     * Refund claims whose outcome the gateway never confirmed, past the grace window.
     *
     * Public because AdminRevenueController::revenue() lists exactly these rows: the badge says how many,
     * the panel says which, and an operator cannot query production themselves. Never resolved by
     * re-issuing the call - Stripe idempotency keys expire after 24h, so a later retry with a fresh
     * key is how one refund becomes two - which is why this is a person's queue rather than a job's.
     *
     * The claim also holds its amount against the sale's refundable balance, so until someone
     * settles it the owner's Refund control is gone.
     */
    public static function unconfirmedRefunds()
    {
        return SaleRefund::whereIn('status', ['pending', 'awaiting_reconciliation'])
            ->where('created_at', '<=', now()->subMinutes(self::REFUND_GRACE_MINUTES));
    }

    /**
     * The four price ids this install currently sells, read through PlanPriceUtils rather than
     * from config directly so the alert cannot drift from the recognition the rest of the app
     * performs. Empty means the install sells no plans - not that every subscription is stranded.
     *
     * @return array<int, string>
     */
    public static function configuredPriceIds(): array
    {
        return array_values(array_filter([
            PlanPriceUtils::current('pro', 'monthly'),
            PlanPriceUtils::current('pro', 'yearly'),
            PlanPriceUtils::current('enterprise', 'monthly'),
            PlanPriceUtils::current('enterprise', 'yearly'),
        ]));
    }

    /**
     * Build one to-do row, or null when the destination route is not registered on
     * this install. Titles are pluralized; subtitles name the destination section so
     * a row reads "3 instances awaiting approval / Federation".
     */
    private static function row(string $type, int $count): ?array
    {
        [$nav, $tab, $name, $params, $fragment, $color, $subtitle] = match ($type) { // @phpstan-ignore match.unhandled (every caller passes one of the types listed)
            'scheduler_stalled' => ['system', 'queue', 'admin.queue', [], '', 'red', __('messages.queue')],
            'php_vulnerable' => ['system', 'queue', 'admin.queue', [], '', 'amber', 'PHP '.PHP_VERSION],
            'jobs_stalled' => ['system', 'queue', 'admin.queue', [], '', 'red', __('messages.queue')],
            'jobs_failed' => ['system', 'queue', 'admin.queue', [], '', 'red', __('messages.queue')],
            'realtime_prune_stalled' => ['system', 'queue', 'admin.queue', [], '', 'amber', __('messages.queue')],
            'venue_map_lookups_failing' => ['system', 'queue', 'admin.queue', [], '', 'amber', __('messages.queue')],
            'feeds_failing' => ['manage', 'feeds', 'admin.feeds', ['state' => 'failing'], '', 'amber', __('messages.feeds_tab')],
            // Its own anchor, not #amount-mismatch: that block is a table of mismatched SALES,
            // and landing there would scroll past the thing the row is about.
            'subscriptions_orphaned' => ['insights', 'revenue', 'admin.revenue', [], '#orphaned-subscriptions', 'red', __('messages.revenue')],
            'subscriptions_unrecognized' => ['insights', 'revenue', 'admin.revenue', [], '#unrecognized-subscriptions', 'red', __('messages.revenue')],
            'domains_failed' => ['manage', 'domains', 'admin.domains', ['status' => 'failed'], '', 'red', __('messages.domains')],
            'boosts_stuck' => ['manage', 'boost', 'admin.boost', [], '#boost-alerts', 'red', 'Boost'],
            'boosts_failed' => ['manage', 'boost', 'admin.boost', [], '#boost-alerts', 'red', 'Boost'],
            'sales_mismatch' => ['insights', 'revenue', 'admin.revenue', [], '#amount-mismatch', 'red', __('messages.revenue')],
            'refunds_unconfirmed' => ['insights', 'revenue', 'admin.revenue', [], '#unconfirmed-refunds', 'red', __('messages.revenue')],
            'sales_books_differ' => ['system', 'queue', 'admin.queue', [], '#sales-books', 'amber', __('messages.queue')],
            'boosts_mismatch' => ['insights', 'revenue', 'admin.revenue', [], '#amount-mismatch', 'red', __('messages.revenue')],
            // Points at the existing Boost screen rather than adding a nav item, so there is
            // no new Route::has failure mode and the badge lands where the operator already
            // manages campaigns.
            'promos_pending' => ['manage', 'boost', 'admin.boost', [], '#promo-queue', 'amber', 'Boost'],
            'boost_partners_waiting' => ['manage', 'boost', 'admin.boost', [], '#boost-partners', 'amber', 'Boost'],
            'boost_partner_launches_stuck' => ['manage', 'boost', 'admin.boost', [], '#boost-partners', 'red', 'Boost'],
            'boost_statements_failed' => ['manage', 'boost', 'admin.boost', [], '#boost-partners', 'red', 'Boost'],
            'calendar_exposures' => ['manage', 'private-calendars', 'admin.private_calendars', [], '', 'amber', __('messages.private_calendars')],
            'spam_suspects' => ['manage', 'blocked', 'admin.blocked', [], '#suspects', 'amber', __('messages.blocked')],
            'newsletters_review' => ['manage', 'mail-review', 'admin.mail_review', [], '#held', 'amber', __('messages.mail_review')],
            'mail_access_requests' => ['manage', 'mail-review', 'admin.mail_review', [], '#requests', 'amber', __('messages.mail_review')],
            'mail_flagged' => ['manage', 'mail-review', 'admin.mail_review', [], '#flagged', 'blue', __('messages.mail_review')],
            'marketing_copies' => ['manage', 'copies', 'admin.copies', [], '#copies', 'amber', __('messages.copies')],
            'setups_held' => ['manage', 'setups', 'admin.setups', [], '#waiting', 'amber', __('messages.describe_admin_nav')],
            // ?status=flagged, not approved: the filter behind it repeats this row's own
            // count query, so the link lands on exactly the instances it counted rather
            // than on every approved install with those merely sorted to the top.
            'federation_flagged' => ['system', 'federation', 'admin.federation', ['status' => 'flagged'], '', 'red', __('messages.federation')],
            'federation' => ['system', 'federation', 'admin.federation', [], '', 'amber', __('messages.federation')],
            'translation_suggestions' => ['system', 'translations', 'admin.translations.suggestions', [], '', 'blue', __('messages.translations')],
            'support_unread' => ['system', 'support', 'admin.support', [], '', 'blue', 'Support'],
            'blog_posts_held' => ['manage', 'blog', 'blog.admin.index', ['held' => 1], '', 'blue', __('messages.blog')],
            'boosts_disapproved' => ['manage', 'boost', 'admin.boost', [], '#boost-alerts', 'amber', 'Boost'],
            'domains_pending' => ['manage', 'domains', 'admin.domains', ['status' => 'pending'], '', 'amber', __('messages.domains')],
            'translations_unshared' => ['system', 'translations', 'admin.translations', [], '', 'blue', __('messages.translations')],
            'privacy_policy_missing' => ['system', 'legal', 'admin.legal', [], '', 'amber', __('messages.legal_pages')],
            // Blue, not red or amber: SEVERITY above reserves red for breakage, and an operator
            // who has decided not to update yet would otherwise carry a permanent alarm.
            'app_update_available' => ['system', 'app-update', 'admin.app_update', [], '', 'blue', __('messages.app_update')],
        };

        // Several admin routes are registered only on hosted installs. The counts are
        // gated to match, but never let a mismatch 500 the dashboard: no route, no row.
        if (! Route::has($name)) {
            return null;
        }

        return [
            'type' => $type,
            'count' => $count,
            // Which version: there is only ever one update, and "1 update available" said nothing.
            'title' => $type === 'app_update_available'
                ? __('messages.app_update_available').': '.app(AppUpdateService::class)->cachedVersionAvailable()
                : trans_choice("messages.admin_alert_{$type}", $count, ['count' => $count]),
            'subtitle' => $subtitle,
            'url' => route($name, $params).$fragment,
            'color' => $color,
            'nav' => $nav,
            'tab' => $tab,
        ];
    }
}
