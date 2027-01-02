<?php

namespace App\Services\Marketing;

use App\Models\MarketingExperimentStat;
use App\Models\Setting;
use App\Models\User;
use App\Services\Analytics\CounterUtils;
use App\Services\Setups\DescribeIt;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The self-running A/B test on the homepage headline and subtitle.
 *
 * WHY THE BROWSER PICKS: anonymous marketing HTML is edge-cached on the URL alone
 * (CacheableMarketingResponse, docs/CACHING.md), so a variant chosen on the server would be
 * served to every visitor for ten minutes, and a response that set a variant cookie would stop
 * being cacheable at all. The server therefore renders the DEFAULT copy plus every variant and
 * the current traffic weights; an inline script on the homepage picks one, swaps the text, and
 * beacons a `view` on the first pick and a `click` on the first sign-up link click.
 *
 * HOW A SIGNUP IS CREDITED: the pick has two ways to reach sign-up on the app host, and
 * CaptureUtmParameters::heroVariant() reads both, the cookie first.
 * - The LINK. The script adds ?hero=<key> (LINK_PARAMETER) to the homepage's sign-up and sign-in
 *   links as they are pressed, and CaptureUtmParameters keeps it in the session (SESSION_KEY)
 *   until the account exists. Nothing is stored on the visitor's device, so this needs no consent
 *   and is what counts a visitor who never answers the cookie banner. It is only accepted with
 *   the marketing site as the Referer, because a link, unlike a cookie, can be copied.
 * - The es_attribution COOKIE, which the marketing layout writes only with marketing consent. It
 *   covers what the link cannot: a visitor who saw the homepage and signed up from another page.
 *   It outranks the link because, when the two differ, it is the headline shown last.
 *
 * HOW IT DECIDES: probability matching (Thompson sampling). Each variant gets traffic in
 * proportion to the chance that it has the best rate. Signups are the real goal but are rare,
 * so while there are few of them the weights follow sign-up CLICKS, handing over to signups
 * linearly as they accumulate (SIGNUP_HANDOFF). The winner is decided on signups ONLY, and has
 * to hold for WIN_HOLD_DAYS before it is locked, so a lucky week cannot end the test.
 *
 * CHANGING THE COPY: give a rewritten variant a NEW key. Numbers are stored per key, so
 * editing a variant's text in place keeps crediting the old copy's history to the new text.
 * Adding, removing or editing any variant changes setHash(), which discards a stored candidate
 * or winner, so the test resumes on its own. The homepage's <title> and meta description are
 * NOT part of the test: they are their own strings (home_title and home_description in
 * lang/<locale>/marketing.php). From 2026-10-04 to 2026-10-08 they were built from this copy, and
 * search clicks fell, so a search result no longer follows the default or the winner.
 *
 * A WHOLE-PAGE ROUND: a variant may name a `page` ('new' or none, today's homepage; 'full', the one
 * before it). None is running: the homepage since 2026-12-25 (marketing/daylight/home) prints one page.
 * To run one, the view prints both in one document and a script in the head says which of them the
 * browser builds, before either is parsed, so the pick stays the browser's and the edge stores one page
 * (docs/CACHING.md). A set that names a page is FIXED (isFixed()): the
 * traffic is split evenly and nothing is locked by the code, because clicks do not mean the same
 * thing on two pages with different numbers of buttons, and what the round is judged on (a signup
 * that goes on to save a schedule and an event) arrives days after the visit. A person ends it,
 * with end(), on the card's own look dates (LOOK_WEEKS). ENDED_SETTING holds a bare key, not a
 * fingerprint of the set: a copy edit must never start an ended test again. The arm that was kept
 * goes on being picked, beaconed and credited as a baseline, and the homepage prints it alone.
 *
 * STARTING OVER: reset() (the button on /admin/growth) restarts the counts for every key without
 * deleting history: stats() only reads what came after RESET_SETTING. A visitor assigned before a
 * reset keeps their pick (in es_attribution if they allowed marketing cookies, in the session if
 * they had already pressed a sign-up link) and need not beacon a second `view`, so a signup of
 * theirs after it is credited with no visit to match; probabilityBest() clamps that. With the same
 * variants on both sides of the reset those signups fall on each variant roughly in proportion to
 * its old share. A reset that follows a change of variants is skewed instead: only a key that
 * carried over keeps such visitors, so their signups all land on it, while a visitor holding a
 * retired key is picked again on their next homepage visit (and one who signs up without coming
 * back is credited to no variant at all).
 */
final class HeroExperiment
{
    public const EXPERIMENT = 'home_hero';

    /** Rendered by the server while the test runs, and to visitors without JS. */
    public const DEFAULT = 'home_daylight';

    /** The homepage a variant shows: the one a page round sets today's against, or today's. */
    public const PAGE_FULL = 'full';

    public const PAGE_NEW = 'new';

    /**
     * line1/line2 must each fit the 24-character .es-mask budget (see the h1 in
     * marketing/daylight/home.blade.php), and every variant must pass MarketingHeroClaimTest's rules:
     * say "event calendar", say it takes bookings, name no paid plan. HeroExperimentTest
     * checks each one.
     *
     * ONE ARM: with a single variant there is nothing to test, so evaluate() never names a
     * candidate or a winner and report() calls the phase 'baseline'; the picker, the beacons and
     * the ?hero= sign-up credit keep running, so its numbers carry on as the baseline the next
     * round is measured against. A round with two or more variants starts the test again by itself.
     *
     * A variant may also carry 'page' => PAGE_NEW (see the class docblock).
     */
    public const VARIANTS = [
        // The homepage of the 2026-12-25 redesign (marketing/daylight/home), the one page everybody is
        // shown: a baseline, still counted, and never compared by chance with the pages before it.
        'home_daylight' => [
            'line1' => 'Promote and sell',
            'line2' => 'from your event calendar',
            'subtitle' => 'One page for your events and your open hours. Sell tickets and take bookings with zero platform fees, and scan people in at the door.',
        ],
        // Retired 2026-12-25, stopped by hand two days in, long before its first look: 'pair_lights'
        // and 'pair_classic' (PAIR_ROUND), the homepage of 2026-12-22 against the one before it.
        //
        // Retired 2026-12-22 when the pair round began: 'lights_sell', the new homepage alone, live for
        // some hours of that day (LIGHTS_ROUND). 'pair_lights' is the same page and words under a new
        // key, so both pages of the round count from the same moment.
        //
        // Retired 2026-12-22, the day it went live: 'home_lights' ("A free event calendar, / your name
        // in lights."). It left selling to the end of the subtitle.
        //
        // Retired 2026-12-22 when the homepage was rewritten: 'home_today' and 'home_new', the page
        // round in NEW_PAGE_ROUND, level after five weeks.
        //
        // Retired 2026-11-18 when the page round began: 'promote_sell' ("Promote and sell / from
        // your event calendar", the one headline, a baseline from 2026-10-22; 'home_today' is the
        // same words under a new key, so nobody is carried into the round from it). The light
        // page round ('home_full' against 'home_light', 2026-11-16) never went live.
        // 'promote_sell' said "Promote and sell" rather than the round-three control's "Plan,
        // promote, and sell", so the money verb is one of two, not lost in a list of three. Picked
        // by hand on 2026-10-22, before the test's own lock rules were met.
        // Retired 2026-10-22, when 'promote_sell' was made the only headline, after round three
        // (from 2026-10-04) had it ahead on signups per visitor from 2026-10-08 on, and with most
        // of its signups going on to save a schedule: 'plan_sell' ("Plan, promote, and sell / from
        // your event calendar", the round-three control, with the subtitle above) and
        // 'plan_sell_short' (the same headline, the subtitle without its door-scanning clause).
        // Retired 2026-10-04 when 'plan_sell' was picked as the winner of round two: 'plan' ("Plan,
        // promote, and share your event calendar", the round-two control and round-one winner) and
        // 'plan_fees' (the same headline, with the subtitle reordered to open on zero platform
        // fees). Retired 2026-09-30 when 'plan' was picked as the winner of round one: 'booked'
        // ("Everything you have on. Booked solid.") and 'sells' ("The event calendar that sells
        // the tickets."). Removed earlier the same day, two days in at about 12 visitors each and
        // only to cut the number of arms: 'sellout' ("Pack the room. Sell out every date.") and
        // 'crowd' ("Your events, one link. Your crowd, coming back."). Their counts stay in
        // marketing_experiment_stats and users.hero_variant under their keys; stats() reads only
        // the keys listed here, so re-adding one under the SAME key would resume its history
        // (from the last reset, if there has been one).
    ];

    /**
     * The homepage with "Describe it" at its top (DescribeIt, switched on at /admin/settings): one page
     * for everybody, so a baseline of its own and never an arm against VARIANTS. Turning the switch moves
     * the whole measure to the other key at once, and both keep their counts. Sending the box is the
     * press here, as pressing a sign-up link is. A rewritten headline gets a new key, as above.
     */
    public const DESCRIBE = [
        self::DESCRIBE_KEY => [
            'line1' => 'Describe your events.',
            'line2' => "We set up the\u{00A0}rest.",
            'subtitle' => "Say what your event calendar should do, with tickets or bookings if you need them. We build it and email you when it is\u{00A0}ready.",
        ],
    ];

    public const DESCRIBE_KEY = 'home_describe';

    /**
     * Round six, from 2026-12-22: the homepage written again that day ('pair_lights') against the one
     * before it ('pair_classic', which is 'home_today' of round four, page and words), split evenly so
     * the same traffic meets both. One headline; the subtitle is each page's own. A page round: ended
     * by a person at a look (LOOK_WEEKS), never by the code.
     */
    public const PAIR_ROUND = [
        'pair_lights' => self::LIGHTS_ROUND['lights_sell'] + ['page' => self::PAGE_NEW],
        'pair_classic' => self::NEW_PAGE_ROUND['home_today'],
    ];

    /**
     * Round five, some hours of 2026-12-22: the homepage was written again from nothing ("your name in
     * lights"), and stands alone. One arm, a baseline: the
     * traffic could only have told two pages apart if one were far better, and the last page round
     * had ended level. The headline is the one the homepage had from 2026-10-22 ('promote_sell', then
     * 'home_today'), under a key of its own because the page below it is another: with the words the
     * same, a change in its numbers is the page's.
     */
    public const LIGHTS_ROUND = [
        'lights_sell' => [
            'line1' => 'Promote and sell',
            'line2' => 'from your event calendar',
            'subtitle' => 'Your name in lights, on a page of your own. Sell tickets and take bookings with zero platform fees, paid straight to you.',
        ],
    ];

    /**
     * Round four, 2026-11-18 to 2026-12-22, kept as the shape of a PAGE round (tests/Feature/
     * HeroExperimentTest): the homepage of the time ('home_today') against a challenger ('home_new'),
     * which is in the app no more. Their counts stay under these keys.
     */
    public const NEW_PAGE_ROUND = [
        'home_today' => [
            'line1' => 'Promote and sell',
            'line2' => 'from your event calendar',
            'subtitle' => 'One page for your events and your open hours. Sell tickets and take bookings with zero platform fees, and scan people in at the door.',
            'page' => self::PAGE_FULL,
        ],
        'home_new' => [
            'line1' => 'Fill the room.',
            'line2' => 'Keep the money.',
            'subtitle' => 'A free event calendar of your own. Sell tickets and take bookings with zero platform fees, paid straight into your own account.',
            'page' => self::PAGE_NEW,
        ],
    ];

    /** Weeks after the round began at which a fixed round is looked at, the last one ending it. */
    public const LOOK_WEEKS = [4, 7, 10];

    /** What ends a fixed round at a look before the last, either way; and what counts at the last. */
    public const LOOK_EARLY_PROBABILITY = 0.97;

    public const LOOK_FINAL_PROBABILITY = 0.95;

    /** Visitors each arm needs before an early look can end the round. */
    public const LOOK_MIN_VISITORS = 400;

    /** The key a person ended a fixed round on (end()). A bare key: see the class docblock. */
    public const ENDED_SETTING = 'hero_experiment_ended';

    /** A variant with fewer visitors than this gets at least an even share of traffic. */
    public const BURN_IN_VISITORS = 300;

    /** Total signups at which the weights stop listening to clicks entirely. */
    public const SIGNUP_HANDOFF = 60;

    /** Minimum share per variant until a winner is locked, so every variant keeps learning. */
    public const FLOOR = 0.05;

    public const WIN_PROBABILITY = 0.95;

    /** Below this the current candidate is dropped (hysteresis, so noise at 0.95 cannot reset it). */
    public const CANDIDATE_DROP_PROBABILITY = 0.90;

    public const WIN_MIN_SIGNUPS = 25;

    /**
     * Visitors the LEADER needs before it can become the candidate. Every other variant needs only
     * BURN_IN_VISITORS: once burn-in ends a trailing variant is held at FLOOR, which at this
     * traffic is a couple of visitors a day, so requiring 800 of every variant meant the test could
     * never lock at all. A thinly sampled variant is not waved through - its wide posterior keeps
     * the leader's probability of being best under WIN_PROBABILITY until the data says otherwise.
     */
    public const WIN_MIN_VISITORS = 800;

    public const WIN_HOLD_DAYS = 7;

    public const DRAWS = 4000;

    /** How many visitors' worth of weight the pooled-rate prior carries (see probabilityBest()). */
    public const PRIOR_STRENGTH = 50;

    /** Matches the edge TTL, so the weights baked into a cached page are at most ~20 minutes old. */
    public const CACHE_TTL = 600;

    public const CANDIDATE_SETTING = 'hero_experiment_candidate';

    public const WINNER_SETTING = 'hero_experiment_winner';

    /** When the stats were last reset; stats() counts nothing from before it. */
    public const RESET_SETTING = 'hero_experiment_reset_at';

    public const EVENTS = ['view' => 'visitors', 'click' => 'clicks'];

    /** The query parameter the homepage's hero script adds to its sign-up and sign-in links. */
    public const LINK_PARAMETER = 'hero';

    /**
     * Where the linked variant waits for the account to be created. Deliberately not a signup_*
     * name: /login forgets those, and a social sign-in from /login still creates accounts.
     */
    public const SESSION_KEY = 'hero_variant';

    /**
     * Set by useVariants() only, so the test of the multi-variant machinery (the split, the
     * candidate and its lock) can run while the site itself has a single variant.
     *
     * @var array{variants: array, default: string}|null
     */
    private static ?array $override = null;

    /**
     * The variant set in force. Everything here reads it through this, never VARIANTS directly.
     *
     * @return array<string, array{line1: string, line2: string, subtitle: string}>
     */
    public static function variants(): array
    {
        return self::$override['variants'] ?? (DescribeIt::on() ? self::DESCRIBE : self::VARIANTS);
    }

    public static function defaultKey(): string
    {
        return self::$override['default'] ?? (DescribeIt::on() ? self::DESCRIBE_KEY : self::DEFAULT);
    }

    /**
     * Tests only: run everything on another variant set, or back on VARIANTS with null.
     *
     * @internal
     */
    public static function useVariants(?array $variants, ?string $default = null): void
    {
        self::$override = $variants === null ? null : ['variants' => $variants, 'default' => $default ?? array_key_first($variants)];
    }

    /**
     * A key to count under. The one the switch has just taken off the homepage too: for ten minutes the
     * edge still serves that page, and an account it brought is that page's.
     */
    public static function isVariant(mixed $key): bool
    {
        return is_string($key) && array_key_exists($key, self::$override['variants'] ?? self::VARIANTS + self::DESCRIBE);
    }

    /** The homepage a variant shows. A variant that names none shows today's. */
    public static function pageOf(string $key): string
    {
        return (self::variants()[$key]['page'] ?? self::PAGE_NEW) === self::PAGE_FULL ? self::PAGE_FULL : self::PAGE_NEW;
    }

    /**
     * Which homepage an account signed up from (users.hero_variant): PAGE_NEW, PAGE_FULL, or null for
     * one that did not come from the homepage, or came before the test that is running.
     */
    public static function homepageOf(?string $key): ?string
    {
        return self::isFixed() && self::isVariant($key) ? self::pageOf($key) : null;
    }

    /**
     * Whether this set tests pages: an even split that the code never moves and never locks.
     * A set of headlines alone (no variant names a page) keeps the moving split and its lock.
     */
    public static function isFixed(): bool
    {
        foreach (self::variants() as $variant) {
            if (isset($variant['page'])) {
                return true;
            }
        }

        return false;
    }

    /** The variant a person ended a fixed round on, or null while it runs. */
    public static function ended(): ?string
    {
        if (! self::isFixed()) {
            return null;
        }

        $key = Setting::get(self::ENDED_SETTING);

        return self::isVariant($key) ? $key : null;
    }

    /**
     * End a fixed round on one of its variants: from the next evaluation the homepage prints that
     * page alone and every visitor is given it. Its counts carry on. reset() starts the round over.
     */
    public static function end(string $key): bool
    {
        if (! self::isFixed() || ! self::isVariant($key)) {
            return false;
        }

        Setting::set(self::ENDED_SETTING, $key);

        return true;
    }

    /**
     * A variant's words, without its page: the page is not copy, and travels in forPage()['pages'].
     *
     * @return array{line1: string, line2: string, subtitle: string}
     */
    public static function copyOf(string $key): array
    {
        $variant = self::variants()[$key];

        return ['line1' => $variant['line1'], 'line2' => $variant['line2'], 'subtitle' => $variant['subtitle']];
    }

    /**
     * Fingerprint of the variant set. A stored candidate or winner is only honoured while it
     * matches, so any edit to VARIANTS restarts the decision.
     */
    public static function setHash(): string
    {
        return substr(md5(json_encode(self::variants())), 0, 12);
    }

    /**
     * What the homepage needs: the copy to render server-side, and, while the test runs, every
     * variant and its current share for the browser to pick from.
     *
     * @return array{running: bool, default: array{line1: string, line2: string, subtitle: string}, variants: array, weights: array<string, float>, page: string, pages: array<string, string>, both: bool}
     */
    public static function forPage(): array
    {
        $idle = [
            'running' => false,
            'default' => self::copyOf(self::defaultKey()),
            'variants' => [],
            'weights' => [],
            // The homepage the server prints as the one on show, each variant's page for the
            // picker, and whether the other page is in the document too (a page round in progress).
            'page' => self::pageOf(self::defaultKey()),
            'pages' => [],
            'both' => false,
        ];

        if (! config('app.is_nexus')) {
            return $idle;
        }

        $state = self::state();

        if ($state === null) {
            return $idle;
        }

        if ($state['winner'] !== null) {
            return array_merge($idle, ['default' => self::copyOf($state['winner']['key'])]);
        }

        $ended = $state['ended'] ?? null;

        if ($ended !== null) {
            // One arm, as a baseline: still picked, beaconed and credited, and printed alone.
            return [
                'running' => true,
                'default' => self::copyOf($ended),
                'variants' => [$ended => self::copyOf($ended)],
                'weights' => [$ended => 1.0],
                'page' => self::pageOf($ended),
                'pages' => [$ended => self::pageOf($ended)],
                'both' => false,
            ];
        }

        $copy = [];
        $pages = [];
        foreach (array_keys(self::variants()) as $key) {
            $copy[$key] = self::copyOf($key);
            $pages[$key] = self::pageOf($key);
        }

        return [
            'running' => true,
            'default' => self::copyOf(self::defaultKey()),
            'variants' => $copy,
            'weights' => $state['weights'],
            'page' => self::pageOf(self::defaultKey()),
            'pages' => $pages,
            'both' => count(array_unique($pages)) > 1,
        ];
    }

    /**
     * Count a beaconed `view` (a visitor's first assignment) or `click` (their first click on
     * a sign-up link) against a variant for today (UTC).
     */
    public static function recordEvent(string $variant, string $event): void
    {
        if (! self::isVariant($variant) || ! isset(self::EVENTS[$event])) {
            return;
        }

        $column = self::EVENTS[$event];

        CounterUtils::statement(
            "INSERT INTO marketing_experiment_stats (experiment, variant, date, {$column})
             VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE {$column} = {$column} + 1",
            [self::EXPERIMENT, $variant, now()->toDateString()]
        );
    }

    /**
     * The evaluated test, cached for CACHE_TTL. Null when it cannot be computed (for example a
     * deploy that has not run its migrations yet), in which case the homepage renders the
     * default and runs no test rather than failing.
     */
    public static function state(): ?array
    {
        try {
            return Cache::remember(self::cacheKey(), self::CACHE_TTL, fn () => self::evaluate(self::stats()));
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Keyed on the variant set and on the last reset, so a reset moves the key rather than
     * forgetting it: a homepage request still inside evaluate() when the reset lands writes its
     * pre-reset numbers under the OLD key, which nothing reads any more.
     */
    private static function cacheKey(): string
    {
        // The variant a fixed round was ended on is part of the key, so an End is in force at the
        // next request rather than up to ten minutes later.
        return 'hero_experiment:'.self::setHash().':'.(self::resetAt()->timestamp ?? 0).':'.(self::ended() ?? '');
    }

    /**
     * Totals per variant since the last reset (all-time if there has not been one). Visitors and
     * clicks come from the beacon counters; signups are the accounts that carried the variant when
     * they were created, on the sign-up link or in es_attribution.
     *
     * @return array<string, array{visitors: int, clicks: int, signups: int}>
     */
    public static function stats(): array
    {
        $keys = array_keys(self::variants());
        $since = self::resetAt();

        // By day: reset() deletes the reset day's rows, so the first day counted here holds only
        // beacons that arrived after it.
        $beacons = MarketingExperimentStat::query()
            ->where('experiment', self::EXPERIMENT)
            ->whereIn('variant', $keys)
            ->when($since, fn ($query) => $query->where('date', '>=', $since->toDateString()))
            ->groupBy('variant')
            ->select('variant', DB::raw('SUM(visitors) AS visitors'), DB::raw('SUM(clicks) AS clicks'))
            ->get()
            ->keyBy('variant');

        $signups = User::query()
            ->whereIn('hero_variant', $keys)
            ->when($since, fn ($query) => $query->where('created_at', '>=', $since))
            ->groupBy('hero_variant')
            ->select('hero_variant', DB::raw('COUNT(*) AS signups'))
            ->pluck('signups', 'hero_variant');

        $stats = [];
        foreach ($keys as $key) {
            $stats[$key] = [
                'visitors' => (int) ($beacons[$key]->visitors ?? 0),
                'clicks' => (int) ($beacons[$key]->clicks ?? 0),
                'signups' => (int) ($signups[$key] ?? 0),
            ];
        }

        return $stats;
    }

    /**
     * stats() by day, for the growth payload: a change to the page under the headline lands on a
     * date, and the totals alone cannot be split there. The same rows and the same cut as stats(),
     * so the days of each variant sum to its totals. Days on which a variant had nothing are left
     * out.
     *
     * @return list<array{date: string, variant: string, visitors: int, clicks: int, signups: int}>
     */
    public static function daily(): array
    {
        $keys = array_keys(self::variants());
        $since = self::resetAt();

        $days = [];
        $beacons = MarketingExperimentStat::query()
            ->where('experiment', self::EXPERIMENT)
            ->whereIn('variant', $keys)
            ->when($since, fn ($query) => $query->where('date', '>=', $since->toDateString()))
            ->groupBy('date', 'variant')
            ->select('date', 'variant', DB::raw('SUM(visitors) AS visitors'), DB::raw('SUM(clicks) AS clicks'))
            ->get();
        foreach ($beacons as $row) {
            $date = Carbon::parse($row->date)->toDateString();
            $days[$date][$row->variant] = ['visitors' => (int) $row->visitors, 'clicks' => (int) $row->clicks, 'signups' => 0];
        }

        $signups = User::query()
            ->whereIn('hero_variant', $keys)
            ->when($since, fn ($query) => $query->where('created_at', '>=', $since))
            ->groupBy(DB::raw('DATE(created_at)'), 'hero_variant')
            ->select(DB::raw('DATE(created_at) AS day'), 'hero_variant', DB::raw('COUNT(*) AS signups'))
            ->get();
        foreach ($signups as $row) {
            $days[$row->day][$row->hero_variant] ??= ['visitors' => 0, 'clicks' => 0, 'signups' => 0]; // @phpstan-ignore property.notFound (an alias the query selects)
            $days[$row->day][$row->hero_variant]['signups'] = (int) $row->signups; // @phpstan-ignore property.notFound, property.notFound (an alias the query selects)
        }

        ksort($days);
        $rows = [];
        foreach ($days as $date => $variants) {
            foreach ($keys as $key) {
                if (isset($variants[$key])) {
                    $rows[] = ['date' => (string) $date, 'variant' => $key, ...$variants[$key]];
                }
            }
        }

        return $rows;
    }

    /**
     * Start the test over: every variant back to zero, and any candidate or locked winner
     * cleared, so the weights return to the burn-in split.
     *
     * History is kept rather than deleted (stats() reads only what came after RESET_SETTING),
     * with one exception: the counters are per day, so today's rows mix beacons from before and
     * after the reset and cannot be split. Those are deleted, and today's count starts again.
     *
     * No cache to clear: RESET_SETTING is part of cacheKey(). Not covered: an evaluate() already
     * in flight can still write the candidate or winner setting just after the ones cleared here.
     * That needs a lock to land in the same few milliseconds as the click, so it is accepted.
     */
    public static function reset(): void
    {
        MarketingExperimentStat::query()
            ->where('experiment', self::EXPERIMENT)
            ->where('date', '>=', now()->toDateString())
            ->delete();

        Setting::set(self::RESET_SETTING, now()->toDateTimeString());
        Setting::set(self::CANDIDATE_SETTING, null);
        Setting::set(self::WINNER_SETTING, null);
        Setting::set(self::ENDED_SETTING, null);
    }

    /**
     * What each variant's signups went on to do: how many saved a schedule and how many an event.
     * Counted over exactly the accounts stats() counts as signups (every account created carrying
     * the variant since the last reset), so each figure sits inside its signup count. "Saved" is
     * as the growth payload's signup rows define it: a schedule the account owns, deleted ones
     * included, and an event it made.
     *
     * @return array<string, array{saved_schedule: int, saved_event: int}>
     */
    public static function outcomes(): array
    {
        $keys = array_keys(self::variants());
        $since = self::resetAt();

        $rows = User::query()
            ->whereIn('hero_variant', $keys)
            ->when($since, fn ($query) => $query->where('users.created_at', '>=', $since))
            ->groupBy('hero_variant')
            ->select(
                'hero_variant',
                DB::raw('SUM(EXISTS (SELECT 1 FROM roles WHERE roles.user_id = users.id)) AS saved_schedule'),
                DB::raw('SUM(EXISTS (SELECT 1 FROM events WHERE events.user_id = users.id)) AS saved_event'),
            )
            ->get()
            ->keyBy('hero_variant');

        $outcomes = [];
        foreach ($keys as $key) {
            $outcomes[$key] = [
                'saved_schedule' => (int) ($rows[$key]->saved_schedule ?? 0),
                'saved_event' => (int) ($rows[$key]->saved_event ?? 0),
            ];
        }

        return $outcomes;
    }

    /**
     * The day the current counts began: the first day any current variant was beaconed since the
     * last reset, or the reset itself while nothing has been. A fixed round's look dates are
     * counted from it.
     */
    public static function startedAt(): ?Carbon
    {
        $since = self::resetAt();

        $first = MarketingExperimentStat::query()
            ->where('experiment', self::EXPERIMENT)
            ->whereIn('variant', array_keys(self::variants()))
            ->when($since, fn ($query) => $query->where('date', '>=', $since->toDateString()))
            ->min('date');

        return $first === null ? $since?->copy()->startOfDay() : Carbon::parse($first)->startOfDay();
    }

    /** When the stats were last reset, or null if they never have been. */
    public static function resetAt(): ?Carbon
    {
        $value = Setting::get(self::RESET_SETTING);

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Turn the totals into weights, and advance the candidate/winner settings.
     *
     * @param  array<string, array{visitors: int, clicks: int, signups: int}>  $stats
     */
    public static function evaluate(array $stats): array
    {
        // A single variant is a baseline, not a test: it would always be "best" with probability 1,
        // so the candidate rules below would lock it as the winner after WIN_HOLD_DAYS, and a
        // winner turns the picker off, taking the beacons and the sign-up credit with it. It keeps
        // all the traffic and never becomes a candidate.
        if (count($stats) < 2) {
            $ones = array_fill_keys(array_keys($stats), 1.0);

            return [
                'stats' => $stats,
                'weights' => $ones,
                'p_clicks' => $ones,
                'p_signups' => $ones,
                'click_share' => (float) max(0, 1 - array_sum(array_column($stats, 'signups')) / self::SIGNUP_HANDOFF),
                'candidate' => null,
                'winner' => null,
            ];
        }

        if (self::isFixed()) {
            return self::evaluateFixed($stats);
        }

        $hash = self::setHash();
        $winner = self::readSetting(self::WINNER_SETTING, $hash);

        $pClicks = self::probabilityBest($stats, 'clicks');
        $pSignups = self::probabilityBest($stats, 'signups');

        $totalSignups = array_sum(array_column($stats, 'signups'));
        $clickShare = (float) max(0, 1 - $totalSignups / self::SIGNUP_HANDOFF);

        $candidate = $winner === null ? self::advanceCandidate($stats, $pSignups, $hash) : null;

        if ($candidate !== null && $candidate['locked']) {
            $winner = ['key' => $candidate['key'], 'date' => now()->toDateString()];
            $candidate = null;
        }

        if ($winner !== null) {
            $weights = array_map(fn ($key) => $key === $winner['key'] ? 1.0 : 0.0, array_combine(array_keys($stats), array_keys($stats)));
        } else {
            $weights = self::allocate($stats, $pClicks, $pSignups, $clickShare);
        }

        return [
            'stats' => $stats,
            'weights' => $weights,
            'p_clicks' => $pClicks,
            'p_signups' => $pSignups,
            'click_share' => $clickShare,
            'candidate' => $candidate === null ? null : ['key' => $candidate['key'], 'date' => $candidate['date']],
            'winner' => $winner,
        ];
    }

    /**
     * A page round: an even split until a person ends it, then everything to the variant it was
     * ended on. No candidate and no winner, ever: those are the moving test's, and a winner turns
     * the picker off. The two probabilities are drawn from a seed made of the counts, so the same
     * counts always read the same figure: a person decides on this number at fixed look dates,
     * and one that moved between two loads of the card would be read at its luckiest.
     *
     * @param  array<string, array{visitors: int, clicks: int, signups: int}>  $stats
     */
    private static function evaluateFixed(array $stats): array
    {
        $ended = self::ended();
        $even = 1 / count($stats);

        mt_srand(crc32((string) json_encode($stats)));
        $pClicks = self::probabilityBest($stats, 'clicks');
        $pSignups = self::probabilityBest($stats, 'signups');
        mt_srand();

        $weights = [];
        foreach (array_keys($stats) as $key) {
            $weights[$key] = $ended === null ? $even : ($key === $ended ? 1.0 : 0.0);
        }

        return [
            'stats' => $stats,
            'weights' => $weights,
            'p_clicks' => $pClicks,
            'p_signups' => $pSignups,
            'click_share' => 0.0,
            'candidate' => null,
            'winner' => null,
            'ended' => $ended,
        ];
    }

    /**
     * Blend the two probability vectors, then lift every variant to its minimum share.
     *
     * @return array<string, float>
     */
    public static function allocate(array $stats, array $pClicks, array $pSignups, float $clickShare): array
    {
        $raw = [];
        $minimums = [];
        $even = 1 / count($stats);

        foreach ($stats as $key => $row) {
            $raw[$key] = $clickShare * $pClicks[$key] + (1 - $clickShare) * $pSignups[$key];
            $minimums[$key] = $row['visitors'] < self::BURN_IN_VISITORS ? max($even, self::FLOOR) : self::FLOOR;
        }

        return self::applyMinimums($raw, $minimums);
    }

    /**
     * Water-filling: pin every variant below its minimum AT its minimum, and share what is left
     * among the rest in proportion to their raw weight. Repeats because lowering the rest can
     * push another one under.
     *
     * @param  array<string, float>  $raw
     * @param  array<string, float>  $minimums
     * @return array<string, float>
     */
    public static function applyMinimums(array $raw, array $minimums): array
    {
        if (array_sum($minimums) >= 1) {
            $total = array_sum($minimums);

            return array_map(fn ($min) => $min / $total, $minimums);
        }

        $pinned = [];

        while (true) {
            $free = array_diff_key($raw, $pinned);
            $mass = 1 - array_sum($pinned);
            $freeTotal = array_sum($free);

            $weights = $pinned;
            foreach ($free as $key => $value) {
                $weights[$key] = $freeTotal > 0 ? $value / $freeTotal * $mass : $mass / count($free);
            }

            $newlyPinned = false;
            foreach ($free as $key => $value) {
                if ($weights[$key] < $minimums[$key]) {
                    $pinned[$key] = $minimums[$key];
                    $newlyPinned = true;
                }
            }

            if (! $newlyPinned) {
                return array_merge(array_fill_keys(array_keys($raw), 0.0), $weights);
            }
        }
    }

    /**
     * The chance each variant has the highest true rate, by Monte Carlo over Beta posteriors.
     *
     * The prior is centred on the POOLED rate across all variants, worth PRIOR_STRENGTH
     * visitors. A flat Beta(1, 1) prior makes a variant with no data look like it could be
     * anywhere from 0% to 100%, so against variants converting at a few percent it wins most
     * draws: a challenger added mid-test measured 0.72, i.e. most of the homepage for a day or
     * more. Shrinking toward the pooled rate starts it at roughly its fair share instead.
     *
     * @return array<string, float>
     */
    public static function probabilityBest(array $stats, string $metric, int $draws = self::DRAWS): array
    {
        $wins = array_fill_keys(array_keys($stats), 0);

        // A lost `view` beacon can leave more clicks or signups than visitors; clamp so the
        // failure count can never go negative.
        $successes = array_map(fn ($row) => min($row[$metric], $row['visitors']), $stats);
        $totalVisitors = array_sum(array_column($stats, 'visitors'));
        $pooled = $totalVisitors > 0 ? array_sum($successes) / $totalVisitors : 0.0;
        $priorA = 1 + $pooled * self::PRIOR_STRENGTH;
        $priorB = 1 + (1 - $pooled) * self::PRIOR_STRENGTH;

        for ($i = 0; $i < $draws; $i++) {
            $bestKey = null;
            $bestValue = -1.0;

            foreach ($stats as $key => $row) {
                $value = self::sampleBeta($priorA + $successes[$key], $priorB + $row['visitors'] - $successes[$key]);

                if ($value > $bestValue) {
                    $bestValue = $value;
                    $bestKey = $key;
                }
            }

            $wins[$bestKey]++;
        }

        return array_map(fn ($n) => $n / $draws, $wins);
    }

    public static function sampleBeta(float $a, float $b): float
    {
        $x = self::sampleGamma($a);
        $y = self::sampleGamma($b);

        return $x / ($x + $y);
    }

    /**
     * Marsaglia and Tsang's method. Every shape here is at least 1 (a count plus the prior),
     * which is the range the method needs without the boosting step.
     */
    public static function sampleGamma(float $shape): float
    {
        $d = $shape - 1 / 3;
        $c = 1 / sqrt(9 * $d);

        while (true) {
            do {
                $x = self::sampleNormal();
                $v = 1 + $c * $x;
            } while ($v <= 0);

            $v = $v * $v * $v;
            $u = self::uniform();

            if ($u < 1 - 0.0331 * $x ** 4 || log($u) < 0.5 * $x * $x + $d * (1 - $v + log($v))) {
                return $d * $v;
            }
        }
    }

    private static function sampleNormal(): float
    {
        return sqrt(-2 * log(self::uniform())) * cos(2 * M_PI * self::uniform());
    }

    /** Uniform on (0, 1), never 0, so log() is always defined. Seedable with mt_srand(). */
    private static function uniform(): float
    {
        return (mt_rand() + 1) / (mt_getrandmax() + 2);
    }

    /**
     * Move the candidate along: set it when a variant first qualifies, drop it when it stops
     * leading, and report it as locked once it has held for WIN_HOLD_DAYS.
     *
     * @return array{key: string, date: string, locked: bool}|null
     */
    private static function advanceCandidate(array $stats, array $pSignups, string $hash): ?array
    {
        $stored = self::readSetting(self::CANDIDATE_SETTING, $hash);

        arsort($pSignups);
        $leader = array_key_first($pSignups);

        $qualifies = $pSignups[$leader] >= self::WIN_PROBABILITY
            && $stats[$leader]['signups'] >= self::WIN_MIN_SIGNUPS
            && $stats[$leader]['visitors'] >= self::WIN_MIN_VISITORS
            && min(array_column($stats, 'visitors')) >= self::BURN_IN_VISITORS;

        if ($stored !== null) {
            $holding = $stored['key'] === $leader && $pSignups[$leader] >= self::CANDIDATE_DROP_PROBABILITY;

            if (! $holding) {
                Setting::set(self::CANDIDATE_SETTING, null);
                $stored = null;
            } elseif (now()->subDays(self::WIN_HOLD_DAYS)->toDateString() >= $stored['date']) {
                Setting::set(self::WINNER_SETTING, $hash.'|'.$stored['key'].'|'.now()->toDateString());
                Setting::set(self::CANDIDATE_SETTING, null);

                return $stored + ['locked' => true];
            }
        }

        if ($stored === null && $qualifies) {
            $stored = ['key' => $leader, 'date' => now()->toDateString()];
            Setting::set(self::CANDIDATE_SETTING, $hash.'|'.$leader.'|'.$stored['date']);
        }

        return $stored === null ? null : $stored + ['locked' => false];
    }

    /**
     * A stored "hash|key|date" value, or null when absent, malformed, or written for a
     * different variant set.
     *
     * @return array{key: string, date: string}|null
     */
    private static function readSetting(string $name, string $hash): ?array
    {
        $parts = explode('|', (string) Setting::get($name, ''));

        if (count($parts) !== 3 || $parts[0] !== $hash || ! self::isVariant($parts[1])) {
            return null;
        }

        return ['key' => $parts[1], 'date' => $parts[2]];
    }

    /**
     * Rows for the admin card, ordered by current share.
     */
    public static function report(): ?array
    {
        $state = self::state();

        if ($state === null) {
            return null;
        }

        // Not cached with the state: two small grouped reads, made where the card or the payload is
        // built and never for a homepage view.
        $outcomes = self::outcomes();
        $fixed = self::isFixed();
        $ended = $state['ended'] ?? null;

        $rows = [];
        foreach ($state['stats'] as $key => $row) {
            $rows[] = [
                'key' => $key,
                'headline' => self::variants()[$key]['line1'].' '.self::variants()[$key]['line2'],
                'subtitle' => self::variants()[$key]['subtitle'],
                'page' => self::pageOf($key),
                'is_default' => $key === self::defaultKey(),
                'share' => $state['weights'][$key],
                'visitors' => $row['visitors'],
                'clicks' => $row['clicks'],
                'signups' => $row['signups'],
                'saved_schedule' => $outcomes[$key]['saved_schedule'],
                'saved_event' => $outcomes[$key]['saved_event'],
                'click_rate' => $row['visitors'] > 0 ? $row['clicks'] / $row['visitors'] : null,
                'signup_rate' => $row['visitors'] > 0 ? $row['signups'] / $row['visitors'] : null,
                'schedule_rate' => $row['visitors'] > 0 ? $outcomes[$key]['saved_schedule'] / $row['visitors'] : null,
                'p_best' => $state['p_signups'][$key],
                'p_best_clicks' => $state['p_clicks'][$key],
            ];
        }

        // A fixed round keeps the order the variants are written in (the control first): its
        // shares are equal, and a sort on them would shuffle the rows between two loads.
        if (! $fixed) {
            usort($rows, fn ($a, $b) => $b['share'] <=> $a['share']);
        }

        // The chance the new page is the better one on signups, where exactly one variant is it.
        $new = array_values(array_filter(array_keys($state['stats']), fn ($key) => self::pageOf($key) === self::PAGE_NEW));
        $pNew = $fixed && count($new) === 1 && count($state['stats']) > 1 ? $state['p_signups'][$new[0]] : null;

        $started = $fixed ? self::startedAt() : null;
        $looks = [];
        $nextLook = null;
        if ($started !== null && $ended === null && count($state['stats']) > 1) {
            foreach (self::LOOK_WEEKS as $weeks) {
                $looks[] = $started->copy()->addWeeks($weeks)->toDateString();
            }
            foreach ($looks as $look) {
                if ($look >= now()->toDateString()) {
                    $nextLook = $look;
                    break;
                }
            }
            // Past the last look and still running: the last look is the one that is due.
            $nextLook ??= end($looks) ?: null;
        }

        if (count($state['stats']) < 2) {
            $phase = 'baseline';
        } elseif ($ended !== null) {
            $phase = 'ended';
        } elseif ($fixed) {
            $phase = 'fixed';
        } elseif ($state['winner'] !== null) {
            $phase = 'winner';
        } elseif ($state['candidate'] !== null) {
            $phase = 'candidate';
        } else {
            $phase = $state['click_share'] > 0 ? 'clicks' : 'signups';
        }

        return [
            'phase' => $phase,
            'rows' => $rows,
            'click_share' => $state['click_share'],
            'candidate' => $state['candidate'],
            'winner' => $state['winner'],
            'lock_date' => $state['candidate'] !== null
                ? Carbon::parse($state['candidate']['date'])->addDays(self::WIN_HOLD_DAYS)->toDateString()
                : null,
            'reset_at' => self::resetAt()?->toDateString(),
            // The page round's own fields. `split` is how new visitors are shared out; the rest
            // are null or empty for a round of headlines alone.
            'split' => $fixed ? 'even' : 'adaptive',
            'ended' => $ended,
            'p_new_better' => $pNew,
            'started_at' => $started?->toDateString(),
            'looks' => $looks,
            'next_look' => $nextLook,
        ];
    }
}
