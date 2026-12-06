<?php

namespace App\Services\Realtime;

use App\Models\User;
use App\Services\Accounts\BlockedAccounts;
use App\Services\Admin\AuditService;
use App\Services\Demo\DemoService;
use App\Utils\TimezoneUtils;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The Trends card of /admin/realtime: the last 24 hours, 7 days or 30 days, against the same span
 * before it, cut at the same clock time.
 *
 * Two sources, each in its own clock:
 *  - page views and visits by part of the site come from realtime_hourly (RealtimeRollup), hours
 *    in UTC. It holds counts only and begins on the day it shipped, so until a range is covered the
 *    card says since when it is counting, and a comparison it cannot make is left out rather than
 *    made against nothing. "Visitors" is not one of them: a person seen in two hours cannot be told
 *    from two people without keeping who they were, which realtime_hits is not allowed to.
 *    A blocked account's pages are left out of every hour, the ones counted before the block
 *    included (BlockedAccounts::withoutTheirCounts()).
 *  - sign-ups, new schedules, new events and orders come from audit_logs, written in the app's
 *    timezone and kept 90 days, by the rules of RealtimeActivity::classify() (kind()): the count a
 *    tile gives is the count the Activity rail would give over the same hours. Admins, the demo
 *    account and blocked accounts are left out, with what happened on a blocked account's
 *    schedules and events (BlockedAccounts), as in the rail.
 *
 * Everything is told in the viewer's own timezone (viewerZone()), which the page's clocks use too:
 * in the app's zone, UTC by default, the hour under way read "2 PM" beside a sign-up at "4:24 PM".
 *
 * The 24-hour range draws the current hour and the 23 before it as bars, by the UTC hour
 * realtime_hourly is kept in, so a half-hour zone reads "7:30 PM", which is what each bar covers.
 * Its four activity figures are the rolling 24 hours, as the Activity rail counts them, against the
 * 24 hours before those: by the clock they came out a sign-up short of the rail beside them. The day
 * ranges are calendar days in the viewer's zone, today included.
 *
 * Nothing here names anybody, so the answer is cached for a minute: unlike the live payload
 * (RealtimeDashboard's class docblock), it leaves nothing on disk that the hour must take away.
 */
class RealtimeTrends
{
    public const RANGES = ['24h', '7d', '30d'];

    public const METRICS = ['views', 'visits', 'signup', 'schedule', 'events', 'order'];

    private const ACTIVITY = ['signup', 'schedule', 'events', 'order'];

    private const CACHE_SECONDS = 60;

    private CarbonImmutable $now;

    private string $zone;

    public function __construct(public readonly string $range = '24h', ?CarbonImmutable $now = null, ?string $timezone = null)
    {
        $this->zone = self::viewerZone($timezone);
        $this->now = ($now ?? now()->toImmutable())->setTimezone($this->zone);
    }

    /** The zone a viewer's page is told in: their own, or the app's when they have none. */
    public static function viewerZone(?string $timezone): string
    {
        return TimezoneUtils::canonicalize($timezone) ?? config('app.timezone');
    }

    public static function range(?string $range): string
    {
        return in_array($range, self::RANGES, true) ? $range : '24h';
    }

    public function cached(): array
    {
        $use24 = (bool) auth()->user()?->use_24_hour_time;

        // Under the blocked accounts it leaves out, so a block shows at once rather than in a minute.
        $blocked = md5(implode(',', (new BlockedAccounts)->userIds()));

        return Cache::remember('realtime_trends:'.$this->range.':'.app()->getLocale().':'.(int) $use24.':'.$this->zone.':'.$blocked, self::CACHE_SECONDS, fn () => $this->build());
    }

    public function build(): array
    {
        [$unit, $count] = match ($this->range) {
            '7d' => ['day', 7],
            '30d' => ['day', 30],
            default => ['hour', 24],
        };
        // Hours by the hour, days by the calendar: a day is 23 or 25 hours when the clocks change.
        $back = fn (CarbonImmutable $at, int $n) => $unit === 'hour' ? $at->subHours($n) : $at->subDays($n);
        $start = $back($unit === 'hour' ? $this->now->utc()->startOfHour() : $this->now->startOfDay(), $count - 1);
        $previousStart = $back($start, $count);
        $previousEnd = $back($this->now, $count);

        $use24 = (bool) auth()->user()?->use_24_hour_time;
        $buckets = [];
        for ($i = 0, $at = $start; $i < $count; $i++, $at = $unit === 'hour' ? $at->addHour() : $at->addDay()) {
            $local = $at->setTimezone($this->zone);
            // Isolated, so a right-to-left page keeps "1 PM" in its order (Chart.js drew "PM 1").
            $clock = "\u{2066}".$local->format($local->minute ? ($use24 ? 'H:i' : 'g:i A') : ($use24 ? 'H:00' : 'g A'))."\u{2069}";
            $buckets[$this->key($at, $unit)] = [
                'label' => $unit === 'hour' ? $clock : $local->translatedFormat('M j'),
                'title' => $unit === 'hour' ? $local->translatedFormat('D').' '.$clock : $local->translatedFormat('D, M j'),
                'current' => $i === $count - 1,
                'start' => $at,
                'views' => null,
                'visits' => null,
            ] + array_fill_keys(self::ACTIVITY, 0);
        }

        $totals = array_fill_keys(self::METRICS, 0);
        $previous = array_fill_keys(self::METRICS, 0);

        $since = RealtimeRollup::since();
        $sinceAt = $since ? CarbonImmutable::parse($since, 'UTC')->setTimezone($this->zone) : null;
        $surfaces = config('app.is_nexus') ? RealtimeRollup::SURFACES : array_values(array_diff(RealtimeRollup::SURFACES, ['wp']));

        $this->addTraffic($buckets, $totals, $previous, $start, $previousStart, $previousEnd, $sinceAt, $unit, $surfaces);
        // What the rail counts is counted over the rail's own 24 hours (the class docblock).
        $unit === 'hour'
            ? $this->addActivity($buckets, $totals, $previous, $this->now->subDay(), $this->now->subDays(2), $this->now->subDay(), $unit)
            : $this->addActivity($buckets, $totals, $previous, $start, $previousStart, $previousEnd, $unit);

        // Traffic the rollup had not begun counting: an empty bar is not a quiet hour.
        if (! $sinceAt) {
            $totals['views'] = $totals['visits'] = null;
        }
        if (! $sinceAt || $sinceAt->gt($previousStart)) {
            $previous['views'] = $previous['visits'] = null;
        }

        $change = [];
        foreach (self::METRICS as $metric) {
            $before = $previous[$metric];
            $change[$metric] = $before && $totals[$metric] !== null
                ? round((($totals[$metric] - $before) / $before) * 100)
                : null;
        }

        return [
            'range' => $this->range,
            'unit' => $unit,
            'surfaces' => $surfaces,
            'buckets' => array_values(array_map(function ($bucket) {
                unset($bucket['start']);

                return $bucket;
            }, $buckets)),
            'totals' => $totals,
            'previous' => $previous,
            'change' => $change,
            // Said on the card while the range reaches back past the first hour counted.
            'since' => $sinceAt && $sinceAt->gt($start)
                ? $sinceAt->translatedFormat('M j').', '.$sinceAt->format($use24 ? 'H:00' : 'g A')
                : null,
            'collecting' => ! $sinceAt,
        ];
    }

    /** An hour is the UTC hour realtime_hourly keeps; a day is the viewer's calendar day. */
    private function key(CarbonImmutable $at, string $unit): string
    {
        return $unit === 'hour' ? $at->utc()->format('Y-m-d H') : $at->setTimezone($this->zone)->format('Y-m-d');
    }

    private function addTraffic(array &$buckets, array &$totals, array &$previous, CarbonImmutable $start, CarbonImmutable $previousStart, CarbonImmutable $previousEnd, ?CarbonImmutable $since, string $unit, array $surfaces): void
    {
        if (! $since) {
            return;
        }

        // A bar from the first hour counted on is a count, even a zero; one before it is unknown.
        foreach ($buckets as &$bucket) {
            $end = $unit === 'hour' ? $bucket['start']->addHour() : $bucket['start']->addDay();
            if ($end->gt($since)) {
                $bucket['views'] = array_fill_keys($surfaces, 0);
                $bucket['visits'] = array_fill_keys($surfaces, 0);
            }
        }
        unset($bucket);

        $hourly = DB::table('realtime_hourly');
        if (RealtimeRollup::breakdownsExist()) {
            // A blocked account's pages, counted before the block (RealtimeRollup's owners).
            (new BlockedAccounts)->withoutTheirCounts($hourly, 'realtime_hourly');
        }

        $rows = $hourly
            ->where('hour', '>=', RealtimeTracker::ts($previousStart))
            ->where('hour', '<=', RealtimeTracker::ts($this->now))
            ->whereIn('surface', $surfaces)
            ->get(['hour', 'surface', 'page_views', 'visits']);

        foreach ($rows as $row) {
            $hour = CarbonImmutable::parse($row->hour, 'UTC');

            if ($hour->gte($start)) {
                $key = $this->key($hour, $unit);
                if (isset($buckets[$key]) && $buckets[$key]['views'] !== null) {
                    $buckets[$key]['views'][$row->surface] += (int) $row->page_views;
                    $buckets[$key]['visits'][$row->surface] += (int) $row->visits;
                }
                $totals['views'] += (int) $row->page_views;
                $totals['visits'] += (int) $row->visits;
            } elseif ($hour->lt($previousEnd)) {
                $previous['views'] += (int) $row->page_views;
                $previous['visits'] += (int) $row->visits;
            }
        }
    }

    private function addActivity(array &$buckets, array &$totals, array &$previous, CarbonImmutable $start, CarbonImmutable $previousStart, CarbonImmutable $previousEnd, string $unit): void
    {
        $current = DB::query()
            ->fromSub(self::classified($start, $this->now, true), 'classified')
            ->whereNotNull('kind')
            ->groupBy('hour', 'kind')
            ->get(['hour', 'kind', DB::raw('COUNT(*) as total')]);

        foreach ($current as $row) {
            // The hour the row was written in, in the app's zone as audit_logs keeps it.
            $key = $this->key(CarbonImmutable::createFromFormat('Y-m-d H', (string) $row->hour, config('app.timezone'))->startOfHour(), $unit);
            if (isset($buckets[$key])) {
                $buckets[$key][$row->kind] += (int) $row->total;
            }
            $totals[$row->kind] += (int) $row->total;
        }

        $before = DB::query()
            ->fromSub(self::classified($previousStart, $previousEnd), 'classified')
            ->whereNotNull('kind')
            ->groupBy('kind')
            ->get(['kind', DB::raw('COUNT(*) as total')]);

        foreach ($before as $row) {
            $previous[$row->kind] += (int) $row->total;
        }
    }

    /**
     * Each audit row of the window with its hour (in the app's timezone, as written) and its kind,
     * or a null kind for a row the Activity rail would not count. $toNow takes in the current second.
     */
    public static function classified(CarbonImmutable $from, CarbonImmutable $to, bool $toNow = false): Builder
    {
        $blocked = new BlockedAccounts;
        $excluded = User::where('email', DemoService::DEMO_EMAIL)->orWhere('is_admin', true)->pluck('id')
            ->merge($blocked->userIds())->unique()->values()->all();

        // audit_logs is written in the app's zone, whatever zone the window was worked out in.
        $appZone = config('app.timezone');
        $query = DB::table('audit_logs')
            ->whereIn('action', [
                AuditService::AUTH_REGISTER, AuditService::API_REGISTER, AuditService::AUTH_GOOGLE_LOGIN,
                AuditService::AUTH_FACEBOOK_LOGIN, AuditService::SCHEDULE_CREATE, AuditService::EVENT_CREATE,
                AuditService::SALE_PAID,
            ])
            ->where('created_at', '>=', $from->setTimezone($appZone)->format('Y-m-d H:i:s'))
            // Up to and including this second for the current span; the span before ends where
            // the same clock time fell then.
            ->where('created_at', $toNow ? '<=' : '<', $to->setTimezone($appZone)->format('Y-m-d H:i:s'))
            // A sale may have no user (a guest's checkout); everything else must have one.
            ->where(fn ($q) => $q->whereNotNull('user_id')->orWhere('action', AuditService::SALE_PAID))
            ->when($excluded, fn ($q) => $q->where(fn ($inner) => $inner->whereNull('user_id')->orWhereNotIn('user_id', $excluded)))
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m-%d %H') as hour, ".self::kind().' as kind', self::kindBindings());

        if ($blocked->any()) {
            // What happened on a blocked account's schedules and events, whoever did it.
            $query->where(fn ($q) => $q->where('action', '!=', AuditService::SCHEDULE_CREATE)->orWhereNotIn('model_id', $blocked->scheduleIds() ?: [0]))
                ->where(fn ($q) => $q->where('action', '!=', AuditService::EVENT_CREATE)->orWhereNotIn('model_id', $blocked->eventIds()))
                ->where(fn ($q) => $q->where('action', '!=', AuditService::SALE_PAID)->orWhereNull('model_id')
                    ->orWhereNotIn('model_id', DB::table('sales')->select('sales.id')->whereIn('sales.event_id', $blocked->eventIds())));
        }

        return $query;
    }

    /**
     * RealtimeActivity::classify() in SQL, for the four kinds a tile counts. A Google or Facebook
     * sign-up is logged as that provider's login with metadata 'new_account'; a scheduler import
     * carries the console's 'Symfony' user agent; a sale counts once it is paid, not on a mismatch.
     */
    private static function kind(): string
    {
        return "CASE
            WHEN action IN (?, ?) AND model_type = 'User' THEN 'signup'
            WHEN action IN (?, ?) AND metadata = 'new_account' THEN 'signup'
            WHEN action = ? THEN 'schedule'
            WHEN action = ? AND (user_agent IS NULL OR user_agent <> 'Symfony') THEN 'events'
            WHEN action = ? AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.status')) = 'paid' THEN 'order'
        END";
    }

    private static function kindBindings(): array
    {
        return [
            AuditService::AUTH_REGISTER, AuditService::API_REGISTER,
            AuditService::AUTH_GOOGLE_LOGIN, AuditService::AUTH_FACEBOOK_LOGIN,
            AuditService::SCHEDULE_CREATE,
            AuditService::EVENT_CREATE,
            AuditService::SALE_PAID,
        ];
    }
}
