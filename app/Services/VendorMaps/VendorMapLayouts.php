<?php

namespace App\Services\VendorMaps;

use App\Models\VendorMap;
use App\Models\VendorMapArea;
use App\Models\VendorMapLandmark;
use App\Models\VendorMapLayout;
use App\Models\VendorMapOccupant;
use App\Models\VendorMapSpot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saved layouts: a venue whose space is set up a few ways (the hall alone, the hall with the
 * courtyard) keeps each, and switches the map to one when an event needs it instead of moving
 * a single drawing around.
 *
 * A layout is the drawing only. Vendors, and the names on stalls, belong to the event they came
 * for, so using a layout takes the vendors off the map: the stalls they stood on are gone, and
 * a vendor of the last fair shown on the next one would be a vendor who never said they are
 * coming. The tab says so before it happens, and the request must say it was told
 * (`clear_vendors`). Moving the map to another event offers the same fresh start.
 */
class VendorMapLayouts
{
    /** More than a venue sets its space up, few enough to read in one card. */
    public const MAX = 12;

    /** @return Collection<int, VendorMapLayout> */
    public static function forMap(VendorMap $map): Collection
    {
        return VendorMapLayout::where('vendor_map_id', $map->id)->orderBy('name')->get();
    }

    /**
     * Keep the map as it is drawn now under $name. A layout of the same name is replaced, which
     * is how one is updated after the room changed.
     *
     * @throws ValidationException
     */
    public static function save(VendorMap $map, string $name): VendorMapLayout
    {
        $name = mb_substr(trim($name), 0, 80);

        $old = null;
        $layout = DB::transaction(function () use ($map, $name, &$old) {
            // One save at a time per map, so two taps cannot pass the cap together.
            $locked = VendorMap::whereKey($map->id)->lockForUpdate()->first();

            $same = self::forMap($locked)->first(fn ($l) => mb_strtolower($l->name) === mb_strtolower($name));

            if (! $same && VendorMapLayout::where('vendor_map_id', $locked->id)->count() >= self::MAX) {
                throw ValidationException::withMessages(['name' => __('messages.vm_too_many_layouts', ['count' => self::MAX])]);
            }

            $layout = $same ?? new VendorMapLayout(['vendor_map_id' => $locked->id]);
            $old = $layout->background_path;

            $bytes = $locked->background_path ? VendorMapImages::readPrivate($locked->background_path) : null;
            $layout->name = $name;
            $layout->structure = self::snapshot($locked);
            $layout->background_path = $bytes !== null
                ? VendorMapImages::storePrivate($bytes, pathinfo((string) $locked->background_path, PATHINFO_EXTENSION))
                : null;
            $layout->background_public = $bytes !== null && $locked->background_public;
            $layout->save();

            return $layout;
        });

        if ($old && $old !== $layout->background_path) {
            VendorMapImages::deletePrivate($old);
        }

        return $layout;
    }

    /**
     * Redraw the map as $layout. Every vendor on the map comes off it first (see the class),
     * so nothing stops the old stalls from going. $told: the owner was shown that they would;
     * asked under the map's lock, so a claim that arrived after the tab last looked is not
     * deleted unannounced.
     *
     * @throws ValidationException
     */
    public static function apply(VendorMap $map, VendorMapLayout $layout, bool $told): void
    {
        $made = null;

        try {
            DB::transaction(function () use ($map, $layout, $told, &$made) {
                // First of this transaction's after-commit work: once committed, the picture made
                // here is the map's, and a failure in a later callback must not delete it.
                DB::afterCommit(function () use (&$made) {
                    $made = null;
                });

                $locked = VendorMap::whereKey($map->id)->lockForUpdate()->first();

                // A locking read: a vendor's request cannot slip in between this and the delete.
                if (! $told && VendorMapOccupant::where('vendor_map_id', $locked->id)->whereIn('status', ['approved', 'pending'])->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['clear_vendors' => __('messages.vm_use_layout_vendors')]);
                }

                // Read again under the lock: saved again or removed since the page asked.
                $layout = VendorMapLayout::where('vendor_map_id', $locked->id)->lockForUpdate()->findOrFail($layout->id);

                self::clearVendors($locked);

                // Nothing points at a spot, an area or a landmark once the vendors are gone,
                // retired spots included, so the old drawing goes whole and the layout is drawn
                // fresh.
                VendorMapSpot::where('vendor_map_id', $locked->id)->delete();
                VendorMapArea::where('vendor_map_id', $locked->id)->delete();
                VendorMapLandmark::where('vendor_map_id', $locked->id)->delete();

                VendorMapStructure::save($locked, self::payload((array) $layout->structure, (int) $locked->revision));

                self::usePicture($locked->fresh(), $layout, $made);
            });
        } catch (\Throwable $e) {
            // A picture made for a change that did not happen: its public copy would never be
            // found to take down again.
            if ($made) {
                VendorMapImages::deletePublic(VendorMapImages::pictureName($made));
                VendorMapImages::deletePrivate($made);
            }

            throw $e;
        }

        VendorMapPng::refreshShareImage($map->fresh());
    }

    /** Vendors waiting for an answer or on the map: what "the vendors come off it" is about. */
    public static function hasVendors(VendorMap $map): bool
    {
        return VendorMapOccupant::where('vendor_map_id', $map->id)
            ->whereIn('status', ['approved', 'pending'])
            ->exists();
    }

    /**
     * Every vendor row of the map (approved, waiting, not coming, declined) in one statement, and
     * their photos once that is committed, unless a row elsewhere still shows one (a vendor's
     * photo on another market's map). A season of 300 vendors was 900 queries under the map's
     * lock one model at a time.
     */
    public static function clearVendors(VendorMap $map): void
    {
        // Locked, so the delete below removes exactly these rows (and their photos are known).
        $rows = VendorMapOccupant::where('vendor_map_id', $map->id)->lockForUpdate()->get(['id', 'photo_path', 'photo_thumb_path']);

        if ($rows->isEmpty()) {
            return;
        }

        VendorMapOccupant::where('vendor_map_id', $map->id)->delete();

        $private = $rows->pluck('photo_path')->filter()->unique()->values()->all();
        $public = $rows->pluck('photo_thumb_path')->filter()->unique()->values()->all();

        DB::afterCommit(function () use ($private, $public) {
            if ($private !== []) {
                $kept = VendorMapOccupant::whereIn('photo_path', $private)->pluck('photo_path')->all();
                foreach (array_diff($private, $kept) as $path) {
                    VendorMapImages::deletePrivate($path);
                }
            }
            if ($public !== []) {
                $kept = VendorMapOccupant::whereIn('photo_thumb_path', $public)->pluck('photo_thumb_path')->all();
                foreach (array_diff($public, $kept) as $path) {
                    VendorMapImages::deletePublic($path);
                }
            }
        });
    }

    /** The drawing as it is now: no ids (a layout is drawn as new spots), no names. */
    private static function snapshot(VendorMap $map): array
    {
        $areas = VendorMapArea::where('vendor_map_id', $map->id)->orderBy('sort_order')->orderBy('id')->get();
        $spots = VendorMapSpot::where('vendor_map_id', $map->id)->whereNull('retired_at')->orderBy('id')->get();
        $landmarks = VendorMapLandmark::where('vendor_map_id', $map->id)->orderBy('id')->get();

        return [
            'width' => (int) $map->width,
            'height' => (int) $map->height,
            'here' => $map->here_x !== null ? ['x' => (int) $map->here_x, 'y' => (int) $map->here_y] : null,
            'areas' => $areas->map(fn ($a) => ['key' => 'a'.$a->id, 'name' => $a->name, 'color' => $a->color])->values()->all(),
            'spots' => $spots->map(fn ($s) => [
                'label' => $s->label,
                'area_key' => $s->area_id ? 'a'.$s->area_id : null,
                'x' => $s->x, 'y' => $s->y, 'w' => $s->w, 'h' => $s->h,
                'rotation' => $s->rotation,
                'shape' => $s->shape,
            ])->values()->all(),
            'landmarks' => $landmarks->map(fn ($l) => [
                'kind' => $l->kind, 'label' => $l->label,
                'x' => $l->x, 'y' => $l->y, 'w' => $l->w, 'h' => $l->h, 'rotation' => $l->rotation,
            ])->values()->all(),
        ];
    }

    /** A snapshot in the designer's shape, for VendorMapStructure::save(), which checks it all. */
    private static function payload(array $structure, int $revision): array
    {
        return [
            'revision' => $revision,
            'width' => $structure['width'] ?? null,
            'height' => $structure['height'] ?? null,
            'here' => $structure['here'] ?? null,
            'areas' => (array) ($structure['areas'] ?? []),
            'spots' => array_map(fn ($s) => array_diff_key((array) $s, ['id' => 1, 'area_id' => 1, 'name' => 1]), (array) ($structure['spots'] ?? [])),
            'landmarks' => array_map(fn ($l) => array_diff_key((array) $l, ['id' => 1]), (array) ($structure['landmarks'] ?? [])),
        ];
    }

    /**
     * The layout's tracing picture becomes the map's, as a copy of its own (the layout keeps
     * its file); shown to shoppers only where the layout was when it was saved. Inside apply()'s
     * transaction: the old picture's files go once it is committed. $made is the new private
     * path from the moment it exists, so apply() can take it away again if anything after fails.
     */
    private static function usePicture(VendorMap $map, VendorMapLayout $layout, ?string &$made): void
    {
        $bytes = $layout->background_path ? VendorMapImages::readPrivate($layout->background_path) : null;
        $new = $bytes !== null
            ? VendorMapImages::storePrivate($bytes, pathinfo((string) $layout->background_path, PATHINFO_EXTENSION))
            : null;
        $made = $new;

        $old = $map->background_path;
        $public = $new !== null && $layout->background_public && VendorMapImages::publishPicture($new) !== null;
        $map->forceFill(['background_path' => $new, 'background_public' => $public])->save();

        if ($old) {
            DB::afterCommit(function () use ($old) {
                VendorMapImages::deletePublic(VendorMapImages::pictureName($old));
                VendorMapImages::deletePrivate($old);
            });
        }
    }
}
