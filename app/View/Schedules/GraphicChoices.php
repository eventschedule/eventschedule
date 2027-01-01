<?php

namespace App\View\Schedules;

use App\Models\Event;
use App\Models\Role;
use App\Queries\Events\GraphicEvents;
use App\Services\Media\ImageUtils;
use App\Utils\UrlUtils;

/**
 * "Choose the events" on the Events graphic page: each coming event with a flyer, once (a series
 * under its next date, as the graphic shows it), with a small copy of the flyer.
 */
final class GraphicChoices
{
    /** @return array<int, array{id: string, name: string, when: string, where: string, image: string, series: bool}> */
    public static function for(Role $role): array
    {
        $zone = $role->timezone ?: 'UTC';
        $clock = $role->use_24_hour_time ? 'H:i' : 'g:i A';

        return GraphicEvents::choices($role)->map(fn (Event $event) => [
            'id' => UrlUtils::encodeId($event->id),
            'name' => (string) $event->nameInLanguage($role->language_code ?: 'en', $role),
            // In the reader's own language, like the rest of the page; the day is the schedule's.
            'when' => $event->getStartDateTime(null, true, $zone)->locale(app()->getLocale())->translatedFormat('D j M, '.$clock),
            // Two nights of one name are told apart by where they are; on a venue's own list every one is there.
            'where' => $event->venue && $event->venue->id !== $role->id ? (string) ($event->venue->name ?: $event->venue->address1) : '',
            'image' => (string) $event->getImageUrl(ImageUtils::VARIANT_WIDTH),
            'series' => (bool) $event->days_of_week,
        ])->values()->all();
    }
}
