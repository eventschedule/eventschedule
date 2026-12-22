<?php

namespace App\View\Marketing;

use App\Models\Event;
use App\Services\Events\ScheduleForEvent;
use App\Services\Marketing\BrowseWall;
use App\Services\Marketing\StreetPick;
use App\View\Events\EventImages;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Real events on the homepage: posters standing in a street, by the day they are on.
 *
 * The page is a copy kept for minutes (docs/CACHING.md), so a time is written here on the clock of
 * the place it happens, which stays true, and the instant beside it, from which the browser counts
 * down (resources/js/pages/homepage/street.js). A country is never printed: it is the schedule's
 * stored one and is sometimes wrong. A town is, because somebody typed it.
 */
final class HomeStreet
{
    /** Fewer than this is no street. */
    public const FEWEST = 3;

    /** Every poster gets about the same AREA, so no shape owns the street: this shape is full height. */
    private const FULL = 0.72;

    /**
     * @param  Collection<int, Event>  $events  StreetPick's
     * @return array<string, array<int, array<string, mixed>>>|null posters by the sign they stand under
     */
    public static function stand(Collection $events, ?Carbon $now = null): ?array
    {
        $now ??= Carbon::now('UTC');
        $posters = $events->map(fn (Event $event) => self::poster($event, $now))
            ->filter()
            ->sortBy([['days', 'asc'], ['at', 'asc']]);

        return $posters->count() < self::FEWEST ? null : $posters->groupBy('sign')->map->values()->map->all()->all();
    }

    /** @return array<string, mixed>|null */
    private static function poster(Event $event, Carbon $now): ?array
    {
        $next = BrowseWall::next($event, $now);
        $url = $next ? $event->getGuestUrl(false, $next['date']) : null;
        $size = $event->imageSourceDimensions();

        if (! $url || ! $size) {
            return null;
        }

        $days = StreetPick::days($next['at'], $now);
        $clock = str_replace(':00', '', $next['at']->format('g:i A'));
        $ratio = $size[0] / $size[1];
        $height = min(1, sqrt(self::FULL / $ratio));
        $role = (new ScheduleForEvent($event))->getViewableRole();

        return [
            'sign' => match (true) {
                $days === 0 => 'Today',
                $days === 1 => 'Tomorrow',
                $days < 7 => 'This week',
                default => 'Soon',
            },
            'days' => $days,
            'at' => $next['at']->copy()->utc()->toIso8601ZuluString(),
            'ends' => $next['ends']->copy()->utc()->toIso8601ZuluString(),
            'clock' => $clock,
            'when' => match (true) {
                $next['running'] => 'On now',
                $days === 0 => 'Today '.$clock,
                $days === 1 => 'Tomorrow '.$clock,
                $days < 7 => $next['at']->format('D').' '.$clock,
                default => $next['at']->format('D, M j'),
            },
            'live' => $next['running'],
            'every' => self::every(BrowseWall::rhythm($event)),
            'name' => $event->name,
            'by' => implode(', ', array_filter([$role?->name, trim((string) $role?->city)])),
            'url' => $url,
            'image' => $event->getImageUrl(480),
            'srcset' => (new EventImages($event))->imageSrcset(),
            // As wide as the stylesheet makes it: --H is 25.6vw, up to 520px, and 318px on a phone.
            'sizes' => sprintf('(max-width: 760px) %dpx, min(%dpx, %.1fvw)', round(318 * $height * $ratio), round(520 * $height * $ratio), 25.6 * $height * $ratio),
            'width' => $size[0],
            'height' => $size[1],
            'ratio' => round($ratio, 3),
            'tall' => round($height, 3),
            'hash' => $event->hashedId(),
        ];
    }

    /** "Weekly" as it reads after a time: "7 PM every week". */
    private static function every(?string $rhythm): string
    {
        return match ($rhythm) {
            null => '',
            'Daily' => 'every day',
            'Weekly' => 'every week',
            'Monthly' => 'every month',
            'Yearly' => 'every year',
            default => lcfirst($rhythm),
        };
    }
}
