<?php

namespace App\Services\Analytics;

use App\Models\PageView;
use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * A MEASUREMENT, NOT A FIGURE OF THE PRODUCT. TAKE IT OUT AFTER 2027-01-31 (UNTIL), when it has
 * already stopped by itself: delete this class, OneSecondViewController, its route and limiter,
 * partials/guest-view-one-second with its line in layouts/app, the lines that name this class in
 * RoleGuestController and PrunePersonalData, and OneSecondViewsTest (which lists them all), and
 * drop the table in a new migration.
 *
 * A guest page's view counts after five seconds on screen or a touch (GuestViewBeacon). Whether five
 * loses real visitors is answered by counting, beside it, the page loads a rule of ONE second would
 * have counted: a day's total for each schedule, by kind of device, through the same filters and the
 * same ten a day for one visitor. Under 10% more: five stays. 10% or more, and it looks like people
 * (phones as much as computers, spread over days and schedules): both counters move to one second.
 *
 * Nothing about a visitor is stored and no owner is shown any of it. Only on eventschedule.com,
 * whose traffic decides it. Read with result().
 */
class OneSecondViews
{
    /** The last day measured: two whole weeks and some to spare. */
    public const UNTIL = '2027-01-31';

    /** ...and how long a day's totals are kept, whether or not anybody takes this out. */
    public const KEEP_DAYS = 45;

    /** As PageView::hasExceededViewLimit(), or the two totals would not compare. */
    private const PER_VISITOR = 10;

    private const COLUMNS = ['desktop' => 'desktop_views', 'mobile' => 'mobile_views', 'tablet' => 'tablet_views', 'unknown' => 'unknown_views'];

    public static function running(): bool
    {
        return config('app.is_nexus') && now()->toDateString() <= self::UNTIL;
    }

    /** The beacon's address without a host, as GuestViewBeacon::path(). */
    public static function path(): string
    {
        return parse_url(url('/api/guest-view-one-second'), PHP_URL_PATH) ?: '/api/guest-view-one-second';
    }

    public static function count(Role $role, GuestVisit $visit): void
    {
        if (! self::running() || PageView::isBot($visit->userAgent) || $visit->suspicious) {
            return;
        }

        // The key a view's own limit has, under a name of its own: it must not use up the real one.
        if ($visit->address && PageView::incrementDailyCounter("one_second_view:{$role->id}:".PageView::getIpHash($visit->address)) > self::PER_VISITOR) {
            return;
        }

        $column = self::COLUMNS[PageView::detectDeviceType($visit->userAgent)];

        CounterUtils::statement(
            "INSERT INTO one_second_views_daily (role_id, date, {$column}) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE {$column} = {$column} + 1",
            [$role->id, now()->toDateString()]
        );
    }

    /** Guarded: the scheduler can run this code while the web container is still making the table. */
    public static function prune(): int
    {
        try {
            return DB::table('one_second_views_daily')->where('date', '<', now()->subDays(self::KEEP_DAYS)->toDateString())->delete();
        } catch (QueryException $e) {
            report($e);

            return 0;
        }
    }

    /**
     * Both totals over the whole days measured, or null before there is one. Reads only, names no
     * schedule, and leaves out the demo's, whose views are made up (DemoService):
     *
     *     php artisan tinker --execute='dump(App\Services\Analytics\OneSecondViews::result());'
     *
     * @return array<string, mixed>|null
     */
    public static function result(): ?array
    {
        // Its first day began in the middle, and today is not over.
        $first = DB::table('one_second_views_daily')->min('date');
        $from = $first ? now()->parse($first)->addDay()->toDateString() : null;
        $to = min(self::UNTIL, now()->subDay()->toDateString());

        if ($from === null || $from > $to) {
            return null;
        }

        $all = implode(' + ', self::COLUMNS);
        $read = fn (string $table) => DB::table($table)
            ->whereBetween('date', [$from, $to])
            ->whereIn('role_id', Role::query()->notDemoSchedule()->select('id'));
        $by = fn (string $table, string $what) => $read($table)->groupBy($what)->orderBy($what)->selectRaw("{$what} AS k, SUM({$all}) AS views")->pluck('views', 'k');
        $devices = fn (string $table) => (array) $read($table)->selectRaw(implode(', ', array_map(fn ($column) => "COALESCE(SUM({$column}), 0) AS {$column}", self::COLUMNS)))->first();
        $pair = fn ($five, $one) => [
            'at_five_seconds' => (int) $five,
            'at_one_second' => (int) $one,
            'extra_percent' => $five > 0 ? round(($one - $five) / $five * 100, 1) : null,
        ];

        [$five, $one] = [$devices('analytics_daily'), $devices('one_second_views_daily')];
        [$fiveByDay, $oneByDay] = [$by('analytics_daily', 'date'), $by('one_second_views_daily', 'date')];
        $fiveBySchedule = $by('analytics_daily', 'role_id');
        $extra = $by('one_second_views_daily', 'role_id')->map(fn ($views, $id) => max(0, $views - ($fiveBySchedule[$id] ?? 0)))->sortDesc();

        return ['from' => $from, 'to' => $to] + $pair(array_sum($five), array_sum($one)) + [
            'devices' => array_map(fn ($column) => $pair($five[$column], $one[$column]), self::COLUMNS),
            'days' => $oneByDay->map(fn ($views, $day) => $pair($fiveByDay[$day] ?? 0, $views)['extra_percent'])->all(),
            // Near 100 on a busy install is a script at a few pages, not people everywhere.
            'ten_schedules_share_of_extra' => $extra->sum() > 0 ? round($extra->take(10)->sum() / $extra->sum() * 100, 1) : null,
        ];
    }
}
