<?php

namespace App\Services\Participants;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\EventConstraints;
use App\Services\Admin\AuditService;
use App\Services\Events\Occurrences;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Remove from past events" on the Participants tab: takes the chosen participants off this
 * schedule's own events that are over, in one go. Wrong performers piled up on a curator's events
 * (Duplicate carries the lineup over), and the event form takes them off one event at a time.
 *
 * "Own" is narrower here than on the list: only events this schedule CREATED
 * (events.creator_role_id), never one it lists or accepted as a venue, whose lineup is somebody
 * else's. "Over" is a one-off whose end (its start when it has no length) has passed, or a
 * series with an end (a date or a number of times) and no occurrence left, read through
 * Occurrences in the schedule's zone; a series that repeats for ever is never over.
 *
 * It is what the event form does when a performer is taken off, the pivot row deleted and the
 * event's updated_at moved (the form's save moves it, and the sitemap and the API's
 * updated_since read it), without the rest of that save. Nothing else is touched: the
 * participants' own schedules stay (a placeholder with no event left included), and so do this
 * schedule's booking details about them.
 */
final class PastEventRemoval
{
    /** Events changed in one transaction. */
    public const CHUNK = 200;

    /** How far back a series' last occurrence must be for SQL alone to call it over. */
    private const SERIES_MARGIN_DAYS = 2;

    /**
     * What would be removed: each event's participants to take off it, and the counts.
     *
     * @param  int[]  $participantIds
     * @return array{pairs: array<int, int[]>, events: int, participants: int}
     */
    public static function plan(Role $role, array $participantIds, ?Carbon $now = null): array
    {
        $nowUtc = ($now ?? Carbon::now())->copy()->setTimezone('UTC');
        $ids = array_values(array_diff(array_unique(array_filter(array_map('intval', $participantIds))), [$role->id]));

        $links = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = self::candidateLinks($role, $chunk, $nowUtc)->get();
            foreach ($rows as $row) {
                $links[(int) $row->event_id][] = (int) $row->role_id;
            }
        }

        $over = self::overEventIds($role, array_keys($links), $nowUtc);

        $pairs = array_intersect_key($links, array_flip($over));
        $participants = [];
        foreach ($pairs as $roleIds) {
            foreach ($roleIds as $roleId) {
                $participants[$roleId] = true;
            }
        }

        return ['pairs' => $pairs, 'events' => count($pairs), 'participants' => count($participants)];
    }

    /**
     * Takes them off, a chunk of events to a transaction, and leaves one entry in the audit log.
     *
     * @param  int[]  $participantIds
     * @return array{events: int, participants: int}
     */
    public static function run(Role $role, array $participantIds, ?int $userId): array
    {
        $plan = self::plan($role, $participantIds);

        foreach (array_chunk($plan['pairs'], self::CHUNK, true) as $chunk) {
            DB::transaction(function () use ($chunk) {
                $eventIds = array_keys($chunk);
                $roleIds = array_values(array_unique(array_merge(...array_values($chunk))));

                // One statement for the chunk: a link between one of its events and one of its
                // participants that the plan did not name cannot exist, because the plan took
                // every chosen participant on each event that is over (a declined link is left
                // out here as it was there).
                DB::table('event_role')
                    ->whereIn('event_id', $eventIds)
                    ->whereIn('role_id', $roleIds)
                    ->where(fn ($q) => $q->whereNull('is_accepted')->orWhere('is_accepted', true))
                    ->delete();

                Event::query()->whereIn('id', $eventIds)->toBase()->update(['updated_at' => now()]);
            });
        }

        if ($plan['events'] > 0) {
            AuditService::log(
                AuditService::PARTICIPANTS_REMOVE_PAST,
                $userId,
                'Role',
                $role->id,
                null,
                ['events' => $plan['events'], 'participants' => $plan['participants']],
                'Removed '.$plan['participants'].' performers from '.$plan['events'].' past events'
            );
        }

        return ['events' => $plan['events'], 'participants' => $plan['participants']];
    }

    /**
     * The chosen participants' links to this schedule's own events that may be over: a one-off
     * that has started, or a series that has an end. Talent schedules only, and not a link the
     * participant declined (the list does not count it as being on the event).
     */
    private static function candidateLinks(Role $role, array $participantIds, Carbon $nowUtc)
    {
        return DB::table('event_role as er')
            ->join('events as e', 'e.id', '=', 'er.event_id')
            ->join('roles as r', 'r.id', '=', 'er.role_id')
            ->where('e.creator_role_id', $role->id)
            ->whereNull('e.appointment_type_id')
            ->whereNotNull('e.starts_at')
            ->whereIn('er.role_id', $participantIds)
            ->where('er.role_id', '!=', $role->id)
            ->where('r.type', 'talent')
            ->where(fn ($q) => $q->whereNull('er.is_accepted')->orWhere('er.is_accepted', true))
            ->where(fn ($q) => $q
                ->where(fn ($oneOff) => $oneOff->whereNull('e.days_of_week')->where('e.starts_at', '<', $nowUtc->format('Y-m-d H:i:s')))
                ->orWhere(fn ($series) => $series->whereNotNull('e.days_of_week')
                    ->whereIn('e.recurring_end_type', ['on_date', 'after_events'])
                    ->whereNotNull('e.recurring_end_value')
                    ->whereNotIn('e.recurring_end_value', ['', '0'])))
            ->select('er.event_id', 'er.role_id');
    }

    /**
     * Which of these events are over.
     *
     * @param  int[]  $eventIds
     * @return int[]
     */
    private static function overEventIds(Role $role, array $eventIds, Carbon $nowUtc): array
    {
        $over = [];
        $columns = ['id', 'creator_role_id', 'starts_at', 'duration', 'timezone', 'days_of_week', 'recurring_frequency',
            'recurring_interval', 'recurring_end_type', 'recurring_end_value', 'recurring_include_dates', 'recurring_exclude_dates'];

        foreach (array_chunk($eventIds, 500) as $chunk) {
            $events = Event::query()->whereIn('id', $chunk)->get($columns);

            // A series whose last possible date (EventConstraints' own bound, the sitemap's) is
            // more than a margin behind is over without asking each day of it: an 'after_events'
            // series is counted from its first date on every day matchesDate() is asked.
            $seriesIds = $events->whereNotNull('days_of_week')->pluck('id')->all();
            $mayRun = $seriesIds
                ? EventConstraints::constrainToOccurrencesSince(Event::query()->whereIn('events.id', $seriesIds), $nowUtc->copy()->subDays(self::SERIES_MARGIN_DAYS))
                    ->pluck('events.id')->flip()->all()
                : [];

            foreach ($events as $event) {
                // Every one is this schedule's own, so its zone is this schedule's.
                $event->setRelation('creatorRole', $role);

                if (! $event->days_of_week) {
                    $end = (new Occurrences($event))->endsAtUtc() ?? Carbon::parse($event->starts_at, 'UTC')->format('Y-m-d H:i:s');
                    if ($end < $nowUtc->format('Y-m-d H:i:s')) {
                        $over[] = (int) $event->id;
                    }
                } elseif (! isset($mayRun[$event->id]) || self::seriesIsOver($event, $nowUtc)) {
                    $over[] = (int) $event->id;
                }
            }
        }

        return $over;
    }

    /** A series with an end, none of whose occurrences is still to come or still going. */
    private static function seriesIsOver(Event $event, Carbon $nowUtc): bool
    {
        // A series that has not begun is not over, however far off its first date is: the look
        // ahead below stops after a year and would read a series starting later as finished.
        if ($event->starts_at && Carbon::parse($event->starts_at, 'UTC')->gt($nowUtc)) {
            return false;
        }

        $zone = $event->scheduleTimezone();
        $today = $nowUtc->copy()->setTimezone($zone)->format('Y-m-d');

        // A date added by hand is kept past the series' end, and may be further off than a year.
        foreach ((array) $event->recurring_include_dates as $date) {
            if (is_string($date) && $date >= $today) {
                return false;
            }
        }

        $next = $event->nextOccurrenceFrom($today);
        if ($next === $today) {
            if (! self::occurrenceEnded($event, $today, $nowUtc)) {
                return false;
            }
            $next = $event->nextOccurrenceFrom(Carbon::parse($today)->addDay()->format('Y-m-d'));
        }
        if ($next !== null) {
            return false;
        }

        // Last night's may still be going after midnight.
        $yesterday = Carbon::parse($today)->subDay()->format('Y-m-d');

        return ! $event->matchesDate($yesterday, $zone) || self::occurrenceEnded($event, $yesterday, $nowUtc);
    }

    /** Whether one occurrence's end (its start when it has no length) has passed. */
    private static function occurrenceEnded(Event $event, string $date, Carbon $nowUtc): bool
    {
        $minutes = (int) round(((float) $event->duration) * 60);
        $end = $event->getStartDateTime($date, true)->copy()->addMinutes(max(0, $minutes));

        return $end->lt($nowUtc);
    }
}
