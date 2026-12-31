<?php

namespace App\Services\Marketing;

use App\Models\Event;
use App\Models\User;
use App\Services\Accounts\SpamWatch;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Which real events stand on the homepage, out of the ones /browse may show.
 *
 * /browse says what is on; the homepage says who is on it, to somebody deciding whether to join
 * them, and nobody chooses by hand. So more is asked of an event here: a poster of its own that is a
 * poster (not a logo, a strip or a thumbnail), a title that is an event ("CLOSED - Happy Holidays!"
 * and "Calendar Test Event" both stood here in 2026-12), and an account that is not brand new and
 * does not read like spam. The rules come BEFORE one-per-schedule, or a schedule whose next entry is
 * a notice loses its place to it.
 */
final class StreetPick
{
    public const LIMIT = 14;

    /** At most this many of one day, until every other day has had its turn. */
    public const A_DAY = 3;

    public const MIN_WIDTH = 480;

    public const MIN_RATIO = 0.5;

    public const MAX_RATIO = 2.2;

    /** An account younger than this has not been seen by anybody yet. */
    public const ACCOUNT_DAYS = 3;

    /** Whole words of a title that is a notice, not an event. */
    private const NOTICE = '/(?<![\p{L}\p{N}])(?:closed|closing|cancell?ed|postponed|rescheduled|test|testing|tbd|tba|tbc|placeholder|untitled'
        .'|holiday hours|no (?:class|classes|show|event|meeting)|geschlossen|abgesagt|verschoben|ferm[ée]e?|annul[ée]e?|report[ée]e?'
        .'|cerrado|cancelado|suspendido|chiuso|annullato|gesloten|afgelast|geannuleerd|fechado|encerrado)(?![\p{L}\p{N}])/iu';

    /**
     * @param  Collection<int, Event>  $pool  events a discovery page may show, in any order
     * @return Collection<int, Event> one for each schedule, soonest day first
     */
    public static function pick(Collection $pool, ?Carbon $now = null): Collection
    {
        $now ??= Carbon::now('UTC');
        $on = [];

        foreach (self::trusted($pool->filter(self::fits(...))) as $event) {
            if ($next = BrowseWall::next($event, $now)) {
                $on[] = ['day' => self::days($next['at'], $now), 'series' => (bool) $event->days_of_week, 'at' => $next['at']->getTimestamp(), 'event' => $event];
            }
        }

        // Inside a day a one-off goes before a series, which has other weeks.
        usort($on, fn ($a, $b) => [$a['day'], $a['series'], $a['at'], $a['event']->id] <=> [$b['day'], $b['series'], $b['at'], $b['event']->id]);

        $looks = new FlyerLook(collect($on)->pluck('event'));
        $taken = [];
        $days = [];
        $picked = [];

        foreach ([self::A_DAY, PHP_INT_MAX] as $most) {
            foreach ($on as $row) {
                if (count($picked) >= self::LIMIT) {
                    break 2;
                }

                $keys = array_fill_keys(DiscoveryUtils::scheduleKeys($row['event']), true);

                if (($days[$row['day']] ?? 0) >= $most || array_intersect_key($taken, $keys) || ! $looks->isPoster($row['event'])) {
                    continue;
                }

                $taken += $keys;
                $days[$row['day']] = ($days[$row['day']] ?? 0) + 1;
                $picked[] = $row;
            }
        }

        usort($picked, fn ($a, $b) => [$a['day'], $a['at'], $a['event']->id] <=> [$b['day'], $b['at'], $b['event']->id]);

        return $pool->take(0)->concat(array_column($picked, 'event'))->values();
    }

    /** Whole days, on the calendar of the place it happens, from today to its start. Never below 0. */
    public static function days(Carbon $at, Carbon $now): int
    {
        $today = $now->copy()->setTimezone($at->getTimezone())->toDateString();

        return max(0, (int) Carbon::parse($today, 'UTC')->diffInDays(Carbon::parse($at->toDateString(), 'UTC'), false));
    }

    /** A picture of a size and shape that can stand as a poster, under a title that is an event. */
    private static function fits(Event $event): bool
    {
        $size = $event->flyer_image_url ? $event->imageSourceDimensions() : null;

        return $size
            && $size[0] >= self::MIN_WIDTH
            && $size[0] / $size[1] >= self::MIN_RATIO
            && $size[0] / $size[1] <= self::MAX_RATIO
            && ! preg_match(self::NOTICE, (string) $event->name);
    }

    /**
     * Without the events of a new account, or with a watched word or a scam's sign in the event's
     * or its schedule's name. SpamWatch's own list needs a scan of three tables, which this page
     * does not wait for.
     *
     * @param  Collection<int, Event>  $events
     * @return Collection<int, Event>
     */
    private static function trusted(Collection $events): Collection
    {
        $owner = fn (Event $event) => (int) ($event->creatorRole->user_id ?? $event->user_id);
        $new = User::query()
            ->whereIntegerInRaw('id', $events->map($owner)->unique()->values()->all())
            ->where('created_at', '>', now()->subDays(self::ACCOUNT_DAYS))
            ->pluck('id')
            ->flip();

        $words = SpamWatch::words();

        return $events->reject(function (Event $event) use ($owner, $new, $words) {
            $text = $event->name.' '.($event->creatorRole->name ?? '');

            return $new->has($owner($event)) || SpamWatch::wordInText($text, $words) !== null || SpamWatch::signalIn($text) !== null;
        });
    }
}
