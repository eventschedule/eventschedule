<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\User;
use App\Services\Events\LinkRights;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The where-clauses event queries share, written to work on any builder and any alias of the
 * events table: an event from a schedule (by ownership or by an accepted listing), one not on a
 * schedule a platform admin hid, one with no password, one whose occurrences reach a moment (the
 * sitemap's window, "upcoming"). The model's scopes and the pages' own queries both call these, so
 * the two can never mean different things. Moved verbatim from App\Models\Event (REFACTOR_PLAN.md
 * P-B); callers call these statics directly, and the model keeps no delegate for them.
 */
final class EventConstraints
{
    /**
     * The event's own schedule in SQL, as EventRights::owningScheduleId() reads it for one event.
     * An event with none on record belongs to the schedule it was first put on, where somebody ran
     * that schedule then (LinkRights).
     */
    public static function owningSchedule(): string
    {
        $first = LinkRights::ready()
            ? 'if(first_link.gives_rights = '.LinkRights::RUN_THEN.', first_link.role_id, null)'
            : 'first_link.role_id';

        return '(coalesce(events.creator_role_id, (select '.$first.' from event_role as first_link where first_link.event_id = events.id order by first_link.id limit 1)))';
    }

    /**
     * "I made it", which counts while the event's own schedule is one of $roleIds, the ones the
     * person has a place on, or it has none: EventRights::madeAndStillRuns() for a list.
     *
     * @param  array<int, int>  $roleIds
     */
    public static function constrainMadeAndStillRun($query, User $user, array $roleIds)
    {
        return $query->where(fn ($made) => $made->where('events.user_id', $user->id)
            ->where(fn ($own) => $own->whereRaw(self::owningSchedule().' is null')
                ->when($roleIds, fn ($runs) => $runs->orWhereIn(DB::raw(self::owningSchedule()), $roleIds))));
    }

    /**
     * Rows FROM schedule $roleId, the events a platform admin's "Hide schedule" takes out of
     * discovery:
     *  - the ones it owns: events.creator_role_id, or for an event from before that column, the
     *    schedule it was first put on (the same fallback as Role::ownEvents());
     *  - the ones it is on as a talent or a venue and has not turned down (accepted or pending).
     *    A venue or an act is put on an event by the event's own people, in its form.
     *
     * Never a curator's listing: any curator lists anybody's public event without asking, so a
     * hidden curator counted by its listings would knock other people's events off discovery
     * simply by listing them. EventProvenance::isFromSchedule() is the same rule in PHP.
     */
    public static function constrainFromSchedule($query, int $roleId, string $table = 'events')
    {
        return $query->where(fn ($q) => self::fromScheduleArms(
            $q, $table, fn ($r, string $column) => $r->where($column, $roleId)
        ));
    }

    /**
     * Rows from no schedule a platform admin has hidden (discovery_hidden_schedules): the
     * negation of constrainFromSchedule() over every hidden schedule at once. Each arm is an
     * EXISTS or an IS NULL, never a comparison with a column that can be NULL, so the NOT around
     * them cannot turn into NULL and drop an event nobody hid.
     */
    public static function constrainNotOnHiddenSchedule($query, string $table = 'events')
    {
        return $query->whereNot(fn ($q) => self::fromScheduleArms(
            $q, $table, fn ($r, string $column) => $r->whereExists(fn ($h) => $h->select(DB::raw(1))
                ->from('discovery_hidden_schedules')
                ->whereColumn('discovery_hidden_schedules.role_id', $column))
        ));
    }

    /**
     * The three arms of constrainFromSchedule(), OR'd. $match constrains the schedule id column
     * it is given to the schedule(s) being asked about.
     */
    private static function fromScheduleArms($query, string $table, \Closure $match)
    {
        return $query
            ->where(fn ($owner) => $match($owner, $table.'.creator_role_id'))
            ->orWhere(fn ($first) => $first->whereNull($table.'.creator_role_id')
                ->whereExists(fn ($e) => $match($e->select(DB::raw(1))
                    ->from('event_role as first_link')
                    ->whereColumn('first_link.event_id', $table.'.id')
                    ->whereRaw('first_link.id = (select min(earliest.id) from event_role as earliest where earliest.event_id = first_link.event_id)'),
                    'first_link.role_id')))
            ->orWhereExists(fn ($e) => $match($e->select(DB::raw(1))
                ->from('event_role as link')
                ->join('roles as link_role', 'link_role.id', '=', 'link.role_id')
                ->whereColumn('link.event_id', $table.'.id')
                ->whereIn('link_role.type', ['talent', 'venue'])
                ->where(fn ($p) => $p->whereNull('link.is_accepted')->orWhere('link.is_accepted', true)),
                'link.role_id'));
    }

    /**
     * scopeNotPasswordProtected() for a query that is not an Event builder: a schedule query that
     * joins events, or a DB::table() query that aliases the table.
     *
     * @param  Builder|\Illuminate\Database\Query\Builder  $query
     * @return Builder|\Illuminate\Database\Query\Builder
     */
    public static function constrainNotPasswordProtected($query, string $table = 'events')
    {
        $column = $table.'.event_password';

        return $query->where(fn ($q) => $q->whereNull($column)
            ->orWhereRaw('CHAR_LENGTH('.$q->getGrammar()->wrap($column).') = 0'));
    }

    /**
     * Constrain an events query to the rows the sitemaps still list: a one-off event until
     * SITEMAP_GRACE_DAYS after it ends, a recurring series while it is still running.
     *
     * Sitemap hygiene only. The pages stay indexable - an old event still answers "index, follow" -
     * the sitemap just stops asking Google to recrawl them: 86% of the event URLs it submitted were
     * past, 966 of them by more than a month.
     *
     * $nowUtc bounds a grace period and nothing else. It never decides which DAY an event falls on
     * (that is the schedule's zone), so a UTC day either way is immaterial.
     *
     * No JSON and no window functions: selfhost promises MySQL 5.7. That leaves two things SQL can
     * only bound, and both are bounded so that a running series is never dropped:
     *  - recurring_include_dates bypass the pattern and the end in matchesDate(), and their dates
     *    are unreadable without JSON_*, so a series that has any is kept.
     *  - an 'after_events' series ends on its Nth occurrence, which SQL cannot enumerate. The bound
     *    is starts_at plus N + E periods, where a period is the longest gap between two occurrences
     *    of that frequency and E counts the excluded dates, each of which pushes the Nth occurrence
     *    one period later (Recurrence::countTo() subtracts them). E is read off the JSON's length: a
     *    stored list of n Y-m-d strings is 13n + 1 characters, and any looser encoding only
     *    overestimates.
     *
     * '0000000' never occurs on a weekly or every_n_weeks series, whose Recurrence::fits() reads the
     * days, so that series is over unless it has include dates. The other frequencies ignore
     * days_of_week (saveEvent() writes '1111111' for them).
     *
     * SELECT ONLY. afterEventsEndSql() casts a free-text column, which only warns on a malformed
     * value inside a SELECT; strict mode turns that same warning into an error inside an UPDATE or
     * DELETE, so never use this window to pick the rows a write touches.
     *
     * $table names the events table in $query, for a caller that reaches it through a join.
     */
    public static function constrainSitemapWindow($query, Carbon $nowUtc, string $table = 'events')
    {
        return self::constrainToOccurrencesSince(
            $query, $nowUtc->copy()->setTimezone('UTC')->subDays(Event::SITEMAP_GRACE_DAYS), $table
        );
    }

    /**
     * The body of constrainSitemapWindow(): rows with an occurrence on or after $sinceUtc. See
     * that docblock for how each kind of series is bounded.
     */
    public static function constrainToOccurrencesSince($query, Carbon $sinceUtc, string $table = 'events')
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            throw new \InvalidArgumentException('Not a table name: '.$table);
        }

        $cut = $sinceUtc->copy()->setTimezone('UTC');
        $cutAt = $cut->format('Y-m-d H:i:s');
        $cutDate = $cut->format('Y-m-d');
        $c = fn (string $column) => $table.'.'.$column;

        return $query->where(fn ($window) => $window
            // One-off: until the grace period after it ends. Only an event of a day or more ends
            // meaningfully later than it starts - the scopeUpcomingOrOngoing() shape.
            ->where(fn ($oneOff) => $oneOff->whereNull($c('days_of_week'))
                ->where(fn ($ends) => $ends->where($c('starts_at'), '>=', $cutAt)
                    ->orWhere(fn ($long) => $long->where($c('duration'), '>=', 24)
                        ->whereRaw("DATE_ADD({$table}.starts_at, INTERVAL {$table}.duration HOUR) >= ?", [$cutAt]))))
            // A series: while it has an occurrence to come, or had one within the grace period.
            ->orWhere(fn ($series) => $series->whereNotNull($c('days_of_week'))
                ->where(fn ($running) => $running
                    ->where(fn ($include) => $include->whereNotNull($c('recurring_include_dates'))
                        ->whereNotIn($c('recurring_include_dates'), ['', '[]']))
                    ->orWhere(fn ($pattern) => $pattern
                        ->where(fn ($days) => $days->where($c('days_of_week'), '<>', '0000000')
                            ->orWhereIn($c('recurring_frequency'), ['daily', 'monthly_date', 'monthly_weekday', 'yearly']))
                        ->where(fn ($end) => $end->whereNull($c('recurring_end_type'))
                            ->orWhereNotIn($c('recurring_end_type'), ['on_date', 'after_events'])
                            // matchesDate() tests the value for truthiness: '' and '0' mean no end.
                            ->orWhereNull($c('recurring_end_value'))
                            ->orWhereIn($c('recurring_end_value'), ['', '0'])
                            // A Y-m-d, so it compares as a string. Its last occurrence is on or
                            // before it.
                            ->orWhere(fn ($onDate) => $onDate->where($c('recurring_end_type'), 'on_date')
                                ->where($c('recurring_end_value'), '>=', $cutDate))
                            ->orWhere(fn ($after) => $after->where($c('recurring_end_type'), 'after_events')
                                ->whereRaw(self::afterEventsEndSql($table).' >= ?', [$cutAt])))))));
    }

    /**
     * SQL for the latest date an 'after_events' series can still occur on. See
     * constrainSitemapWindow(). Capped at a century: DATE_ADD past 9999-12-31 is NULL, which would
     * read as "ended" for a series that in practice never does.
     *
     * SELECT ONLY: the cast below warns on malformed text, and strict mode makes that warning an
     * error inside an UPDATE or DELETE.
     *
     * The count is clamped to 0..100000 through DECIMAL(65,0). CAST AS UNSIGNED overflowed the
     * product (ERROR 1690) for -1, and for 9223372036854775807, which is what the event form
     * stores for any huge number because saveEvent() keeps (string)(int). That error came out of
     * the series query on every visit to the schedule page. SIGNED is no fix: it wraps a count
     * past the BIGINT range, such as twenty nines, to -1. DECIMAL reads text and '' as 0 and '1e5'
     * as 100000, as PHP's (int) does, and rounds '3.7' up, which can only keep a series longer.
     *
     * A period is the longest gap one counted occurrence can stand for. Recurrence::countTo() counts
     * addMonth() and addYear() steps, so 31 and 366 are exact bounds even on the 31st or on Feb 29.
     * monthly_weekday counts only the months that have its nth weekday: the 1st to 4th recur
     * within 35 days, but a 5th (a local 29th to 31st) can be 119 days after the one before.
     * starts_at is UTC and the local date can run from 12 hours behind it to 14 hours ahead, so
     * every date the start could fall on locally is checked: 9pm on the 31st in New York is
     * already the 1st in UTC.
     */
    private static function afterEventsEndSql(string $table): string
    {
        $occurrences = "LEAST(GREATEST(CAST({$table}.recurring_end_value AS DECIMAL(65,0)), 0), 100000)"
            ." + COALESCE(FLOOR(CHAR_LENGTH({$table}.recurring_exclude_dates) / 13), 0)";

        $fifthWeekday = "GREATEST(DAY(DATE_SUB({$table}.starts_at, INTERVAL 12 HOUR)), DAY({$table}.starts_at),"
            ." DAY(DATE_ADD({$table}.starts_at, INTERVAL 14 HOUR))) >= 29";

        $period = "CASE {$table}.recurring_frequency"
            ." WHEN 'daily' THEN 1"
            ." WHEN 'monthly_date' THEN 31"
            ." WHEN 'monthly_weekday' THEN CASE WHEN {$fifthWeekday} THEN 124 ELSE 35 END"
            ." WHEN 'yearly' THEN 366"
            ." WHEN 'every_n_weeks' THEN 7 * GREATEST(COALESCE({$table}.recurring_interval, 2), 1)"
            .' ELSE 7 END';

        return "DATE_ADD({$table}.starts_at, INTERVAL LEAST(({$occurrences}) * ({$period}), 36600) DAY)";
    }
}
