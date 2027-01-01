<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Queries\Events\GraphicEvents;
use App\Services\Graphics\HeaderPictures;
use App\Services\Media\ImageUtils;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;

/**
 * The profile pictures the header's editor offers to add with one press: the schedule's own, then
 * those of the venues its coming events are at, in the order they come up.
 */
final class HeaderLogos
{
    private const MOST = 60;

    /**
     * The logos on offer, and the names of the venues that are not because they have no picture:
     * left out without a word, they read as a fault of the page.
     *
     * @return array{logos: array<int, array{id: string, name: string, image: string, own: bool}>, missing: array<int, string>}
     */
    public static function for(Role $role): array
    {
        [$with, $without] = self::schedules($role)->partition(fn (Role $from) => HeaderPictures::hasProfilePicture($from));

        return [
            'logos' => $with->take(self::MOST)->map(fn (Role $from) => [
                'id' => UrlUtils::encodeId($from->id),
                'name' => (string) $from->name,
                'image' => $from->getProfileImageUrl(ImageUtils::VARIANT_WIDTH),
                'own' => $from->id === $role->id,
            ])->values()->all(),
            'missing' => $without->reject(fn (Role $from) => $from->id === $role->id)->map(fn (Role $from) => (string) $from->name)->filter()->unique()->take(self::MOST)->values()->all(),
        ];
    }

    /** The one of them with this id, or null: a picture is copied only from a schedule that is offered. */
    public static function find(Role $role, mixed $encoded): ?Role
    {
        $id = is_string($encoded) ? (int) UrlUtils::decodeId($encoded) : 0;

        return $id ? self::schedules($role)->filter(fn (Role $from) => HeaderPictures::hasProfilePicture($from))->take(self::MOST)->firstWhere('id', $id) : null;
    }

    /** @return Collection<int, Role> */
    private static function schedules(Role $role): Collection
    {
        $venues = GraphicEvents::upcomingGraphicEvents($role, false, false, GraphicEvents::MOST_CHOICES)
            ->flatMap(fn ($event) => $event->roles->filter(fn (Role $linked) => $linked->isVenue()));

        return collect([$role])->concat($venues)->unique('id');
    }
}
