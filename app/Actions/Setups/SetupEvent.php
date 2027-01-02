<?php

namespace App\Actions\Setups;

use App\Actions\Events\Save\EventFields;
use App\Actions\Events\Save\KeepUnsent;
use App\Actions\Events\Save\VenueChoice;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Setups\SetupFile;
use App\Utils\MoneyUtils;
use App\Utils\UrlUtils;
use Illuminate\Http\UploadedFile;

/** One event of a setup file as SaveEvent is asked to save it: a draft until the schedule is live, and never one that sells. */
final readonly class SetupEvent
{
    /** Where the clock stands on an event nobody gave a time for, which stays a draft until they do. */
    public const NO_TIME = '12:00';

    /**
     * @param  array<string, mixed>  $row  the event, as SetupFile has it
     * @param  array<string, mixed>|null  $before  the same event in the file applied before this one
     */
    public static function input(Role $role, User $user, array $row, ?array $before, ?Event $event, string $externalId, SetupPlaces $places, ?UploadedFile $flyer, bool $live): SaveEventInput
    {
        $placeStays = $event && ($before['place'] ?? null) == $row['place'];
        $fields = new EventFields([
            'name' => $row['name'],
            'short_description' => implode(' · ', array_filter([$row['line'], ...self::costs($row, $role->language_code)])) ?: null,
            'description' => $row['about'],
            'starts_at' => $row['date'].' '.($row['time'] ?? self::NO_TIME).':00',
            'duration' => $row['minutes'] ? round($row['minutes'] / 60, 2) : null,
            'category_id' => $row['category'],
            'is_draft' => self::staysDraft($row, $before, $event, $live),
            'is_private' => false,
            'is_internal' => false,
            ...self::rhythm($row),
            ...self::signUp($row, $event),
            ...self::listing($role, $row),
            ...($placeStays || $role->isVenue() ? [] : $places->fields($row['place'], $role->country_code, $role->name)),
        ]);

        return new SaveEventInput(
            $role, $fields, $user, $event,
            timezoneOverride: $role->captureTimezone(),
            externalId: $event ? null : $externalId,
            flyer: $flyer,
            venue: VenueChoice::fromFields($fields, matchesExisting: false),
            keep: $event ? array_values(array_diff(KeepUnsent::SECTIONS, $placeStays || $role->isVenue() ? [] : ['venue'])) : null,
        );
    }

    /**
     * One that is there keeps its state, which is theirs to change; on a live schedule a new one is
     * published, and so is one that waited for a time and has one now.
     */
    private static function staysDraft(array $row, ?array $before, ?Event $event, bool $live): bool
    {
        $waited = ! $event || ($event->is_draft && ($before['time'] ?? null) === null);

        return $live && $waited ? $row['time'] === null : ($event ? (bool) $event->is_draft : true);
    }

    /**
     * What it costs and how many can come, as words in the line under its name: a setup takes no money, and
     * nobody signs up for what has a price (SetupFile::takesSignUps()). One that is free says so itself where they can.
     *
     * @return array{price?: string, places?: string}
     */
    public static function costs(array $row, string $language): array
    {
        if (! $row['price']) {
            return $row['price'] === null || SetupFile::takesSignUps($row) ? [] : ['price' => __('messages.free', [], $language)];
        }

        return ['price' => MoneyUtils::format($row['price'], $row['currency'])]
            + ($row['places'] ? ['places' => trans_choice('messages.describe_places', $row['places'], [], $language)] : []);
    }

    /** @return array<string, mixed> */
    private static function rhythm(array $row): array
    {
        if (! $row['repeats']) {
            return ['schedule_type' => 'one_time'];
        }

        $days = in_array($row['repeats'], ['weekly', 'every_n_weeks'], true) ? $row['days'] : [];

        return [
            'schedule_type' => 'recurring',
            'recurring_frequency' => $row['repeats'],
            'recurring_interval' => $row['every'],
            'recurring_end_type' => $row['until'] ? 'on_date' : 'never',
            'recurring_end_value' => $row['until'],
            ...array_fill_keys(array_map(fn (int $day) => 'days_of_week_'.$day, $days), '1'),
        ];
    }

    /** Signing up is free and has a limit for each date; tickets they have added by hand stay. */
    private static function signUp(array $row, ?Event $event): array
    {
        return $event?->tickets_enabled
            ? ['tickets_enabled' => true]
            : ['tickets_enabled' => false, 'rsvp_enabled' => SetupFile::takesSignUps($row), 'rsvp_limit' => SetupFile::takesSignUps($row) ? $row['places'] : null];
    }

    /** @return array<string, mixed> */
    private static function listing(Role $role, array $row): array
    {
        $id = UrlUtils::encodeId($role->id);
        $part = $row['part'] ? $role->groups->firstWhere('name', $row['part'])?->id : null;

        return [
            ...($role->isVenue() ? ['venue_id' => $id] : []),
            'members' => $role->isTalent() ? [$id => ['name' => $role->name]] : [],
            'curators' => $role->isCurator() ? [$id] : [],
            ...($part ? ['current_role_group_id' => UrlUtils::encodeId($part)] : []),
        ];
    }
}
