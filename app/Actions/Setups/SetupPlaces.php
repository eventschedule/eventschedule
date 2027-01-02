<?php

namespace App\Actions\Setups;

use App\Models\Event;
use App\Utils\UrlUtils;

/**
 * The places a setup's events are at, each made once: six classes in one park are six events at one
 * venue. Only a venue this setup made is ever named here, never one of somebody else's by that name.
 */
final class SetupPlaces
{
    /** @var array<string, string> the venue's encoded id, by the place as the setup says it */
    private array $venues = [];

    /** @param  array<string, ?string>|null  $place */
    public function remember(?array $place, ?Event $event): void
    {
        if ($place && $event && ($venue = $event->venue)) {
            $this->venues[self::key($place)] ??= UrlUtils::encodeId($venue->id);
        }
    }

    /**
     * The venue fields a save is given for a place.
     *
     * @param  array<string, ?string>|null  $place
     * @return array<string, ?string>
     */
    public function fields(?array $place, ?string $country, ?string $schedule = null): array
    {
        return match (true) {
            ! $place => [],
            isset($this->venues[self::key($place)]) => ['venue_id' => $this->venues[self::key($place)]],
            default => array_filter([
                'venue_name' => self::isJust($place, $schedule) ? null : $place['name'],
                'venue_address1' => $place['address'],
                'venue_city' => $place['city'],
                'venue_country_code' => $country,
            ]),
        };
    }

    /** The schedule's own name again, with an address to go by: it is on every event already. */
    private static function isJust(array $place, ?string $schedule): bool
    {
        return mb_strtolower(trim((string) $place['name'])) === mb_strtolower(trim((string) $schedule)) && filled($place['address'] ?? $place['city'] ?? null);
    }

    /** @param  array<string, ?string>  $place */
    private static function key(array $place): string
    {
        return mb_strtolower(implode("\n", [$place['name'] ?? '', $place['address'] ?? '', $place['city'] ?? '']));
    }
}
