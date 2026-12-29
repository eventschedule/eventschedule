<?php

namespace App\Actions\VendorMaps;

use App\Models\VendorMap;
use App\Models\VendorMapDraft;
use App\Services\VendorMaps\VendorMapImages;
use App\Services\VendorMaps\VendorMapPng;
use App\Services\VendorMaps\VendorMapStructure;
use App\Utils\UrlUtils;

/** The designer's Save: the drawing, and the picture behind it. */
final class SaveVendorMapDesign
{
    /**
     * @param  array<string, mixed>  $structure  the drawing, as the designer posts it
     * @return array<string, mixed> what VendorMapStructure::save() answers
     */
    public function handle(VendorMap $map, array $structure, VendorMapPicture $picture): array
    {
        $result = VendorMapStructure::save($map, $structure);

        // The traced photo from an AI draft, kept as the designer's background (privately).
        if ($picture->fromDraft !== null) {
            $this->keepBackground($map, $picture->fromDraft);
        } elseif ($picture->clear) {
            $this->unpublish($map);
            VendorMapImages::deletePrivate($map->background_path);
            $map->forceFill(['background_path' => null, 'background_public' => false])->save();
        }

        // Under the shoppers' map too: the owner's choice, and only for a picture there is. The
        // public copy is made when it is switched on and taken down when it is switched off.
        if ($picture->public !== null) {
            $map->refresh();
            $public = $picture->public && $map->background_path !== null
                && VendorMapImages::publishPicture($map->background_path) !== null;
            if (! $public) {
                $this->unpublish($map);
            }
            $map->forceFill(['background_public' => $public])->save();
        }

        VendorMapPng::refreshShareImage($map->fresh());

        return $result;
    }

    /** Copy a draft's picture to be the designer's background; the draft is pruned in a day. */
    private function keepBackground(VendorMap $map, string $value): void
    {
        [$hash, $index] = array_pad(explode(':', $value, 2), 2, 0);
        // The map is already saved; a draft pruned while the designer was open just means no
        // photo to keep, never a failed save.
        $draft = VendorMapDraft::where('vendor_map_id', $map->id)->find(UrlUtils::decodeId($hash));
        if (! $draft) {
            return;
        }
        $path = $draft->images[(int) $index] ?? null;

        if (! $path || str_ends_with($path, '.pdf')) {
            return;
        }

        $bytes = VendorMapImages::readPrivate($path);
        if ($bytes === null) {
            return;
        }

        $old = $map->background_path;
        // A new picture is not public until its owner says so for this one.
        $this->unpublish($map);
        $map->background_public = false;
        $map->forceFill(['background_path' => VendorMapImages::storePrivate($bytes, pathinfo($path, PATHINFO_EXTENSION))])->save();
        VendorMapImages::deletePrivate($old);
    }

    private function unpublish(VendorMap $map): void
    {
        if ($map->background_path) {
            VendorMapImages::deletePublic(VendorMapImages::pictureName($map->background_path));
        }
    }
}
