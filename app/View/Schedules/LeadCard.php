<?php

namespace App\View\Schedules;

use App\Models\Event;
use App\Models\Role;
use App\Utils\DateUtils;
use Carbon\Carbon;

/**
 * What a schedule's page says about one of its next events: the cards above the month
 * (role/partials/lead-card) and the posters of the Lights design (designs/lights/poster).
 */
final class LeadCard
{
    /**
     * @param  array{event: Event, date: string}  $row
     * @param  array<string, ?string>  $query  what the page was narrowed by, kept on the event's
     *                                         address so its way back returns here
     * @return array{event: Event, start: Carbon, word: ?string, day: string, name: string, lang: string, where: ?string, time: ?string, url: string}
     */
    public static function facts(array $row, Role $role, array $query = []): array
    {
        $event = $row['event'];
        $lang = $role->displayLanguageCode();
        $zone = $event->scheduleTimezone();
        $start = $event->getStartDateTime($row['date'], true, $zone);
        $day = $start->format('Y-m-d');
        $query = array_filter($query, fn ($value) => $value !== null && $value !== '');
        $url = $event->getGuestUrl($role->subdomain, $event->days_of_week ? $row['date'] : null);

        return [
            'event' => $event,
            'start' => $start,
            'word' => match ($day) {
                Carbon::now($zone)->format('Y-m-d') => __('messages.today'),
                Carbon::now($zone)->addDay()->format('Y-m-d') => __('messages.tomorrow'),
                default => null,
            },
            'day' => DateUtils::dayLabel($start),
            'name' => $event->nameInLanguage($lang, $role),
            'lang' => $lang,
            // The place as the list names it, unless this IS the place's own schedule.
            'where' => ($event->venue && $event->venue->id === $role->id) ? null : ($event->getVenueDisplayName(true, $lang) ?: null),
            'time' => $event->getStartEndTime($row['date'], get_use_24_hour_time($role)) ?: null,
            'url' => $url.($query ? (str_contains($url, '?') ? '&' : '?').http_build_query($query) : ''),
        ];
    }
}
