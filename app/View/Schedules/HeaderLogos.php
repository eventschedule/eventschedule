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

    /** @return array<int, array{id: string, name: string, image: string, own: bool}> */
    public static function for(Role $role): array
    {
        return self::schedules($role)->map(fn (Role $from) => [
            'id' => UrlUtils::encodeId($from->id),
            'name' => (string) $from->name,
            'image' => $from->getProfileImageUrl(ImageUtils::VARIANT_WIDTH),
            'own' => $from->id === $role->id,
        ])->values()->all();
    }

    /** The one of them with this id, or null: a picture is copied only from a schedule that is offered. */
    public static function find(Role $role, mixed $encoded): ?Role
    {
        $id = is_string($encoded) ? (int) UrlUtils::decodeId($encoded) : 0;

        return $id ? self::schedules($role)->firstWhere('id', $id) : null;
    }

    /** @return Collection<int, Role> */
    private static function schedules(Role $role): Collection
    {
        $venues = GraphicEvents::upcomingGraphicEvents($role, false, false, GraphicEvents::MOST_CHOICES)
            ->flatMap(fn ($event) => $event->roles->filter(fn (Role $linked) => $linked->isVenue()));

        return collect([$role])->concat($venues)->unique('id')
            ->filter(fn (Role $from) => HeaderPictures::hasProfilePicture($from))
            ->take(self::MOST);
    }
}
