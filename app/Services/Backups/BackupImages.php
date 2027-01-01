<?php

namespace App\Services\Backups;

use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Services\Graphics\HeaderDesign;
use App\Services\Graphics\HeaderPictures;
use App\Services\Media\GalleryUtils;
use App\Services\Storage\StoredFiles;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A backup's pictures: which stored files go into the archive (collect*), and how they come back
 * out of it under new names (import*, through StoredFiles). An outside address names no file on
 * this install and is kept as it was written (isExternalImageUrl()); any other value is cleared.
 */
final class BackupImages
{
    public static function collectRoleImages(Role $role, array &$roleData, array &$imageFiles): void
    {
        foreach (['profile_image_url', 'header_image_url', 'background_image_url'] as $field) {
            $rawValue = $role->getAttributes()[$field] ?? null;
            if ($rawValue && ! str_starts_with($rawValue, 'http')) {
                $storagePath = StoredFiles::path($rawValue);
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$rawValue;
                    $imageFiles[$imageKey] = $storagePath;
                    $roleData['_'.$field] = $imageKey;
                }
            }
        }

        // Sponsor logos, as collectEventImages() reads them: the column is a JSON string, and each
        // entry names its file under 'logo'. Read as an array with an 'image' key, it matched
        // nothing, so no archive ever carried a schedule's sponsor logos.
        $sponsorLogos = json_decode($role->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
        foreach ($sponsorLogos as $i => $logo) {
            $logoFile = is_array($logo) ? ($logo['logo'] ?? null) : null;
            if (is_string($logoFile) && $logoFile !== '' && ! str_starts_with($logoFile, 'http')) {
                $storagePath = StoredFiles::path($logoFile);
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$logoFile;
                    $imageFiles[$imageKey] = $storagePath;
                    $roleData['_sponsor_logo_'.$i] = $imageKey;
                }
            }
        }

        // The pictures of the Events graphic's built header, by the names its design has for them.
        foreach (HeaderDesign::files(HeaderDesign::clean($role, ($role->graphic_settings ?? [])['header_design'] ?? null)) as $file) {
            if (Storage::exists($storagePath = StoredFiles::path($file))) {
                $imageFiles['images/'.$file] = $storagePath;
                $roleData['_graphic_header'][$file] = 'images/'.$file;
            }
        }

        // The picture across the top of its Events graphic.
        $graphicPicture = ($role->graphic_settings ?? [])['header_image_url'] ?? null;
        if (is_string($graphicPicture) && StoredFiles::isOurs($graphicPicture) && Storage::exists(StoredFiles::path($graphicPicture))) {
            $imageFiles['images/'.$graphicPicture] = StoredFiles::path($graphicPicture);
            $roleData['_graphic_picture'] = 'images/'.$graphicPicture;
        }

        if ($gallery = self::collectGallery($role->galleryImages()->get(), $imageFiles)) {
            $roleData['_gallery'] = $gallery;
        }
    }

    /** A built header with its pictures under new names; one the archive does not carry leaves it. */
    private static function importGraphicHeader(mixed $files, Role $role, \ZipArchive $zip): void
    {
        $settings = $role->graphic_settings ?? [];
        if (! is_array($settings['header_design'] ?? null)) {
            return;
        }

        $names = [];
        foreach (is_array($files) ? array_slice($files, 0, HeaderPictures::MOST) : [] as $was => $imageKey) {
            $imageData = is_string($imageKey) ? $zip->getFromName($imageKey) : false;
            if ($imageData === false || ! self::isValidImageData($imageData) || ! HeaderPictures::fits($imageData)) {
                continue;
            }
            $names[$was] = HeaderPictures::newName(self::safeImageExtension($imageKey) === 'png' ? 'png' : 'jpg');
            StoredFiles::put($names[$was], $imageData);
        }

        $settings['header_pictures'] = array_fill_keys(array_values($names), now()->getTimestamp());
        $role->graphic_settings = $settings;
        // clean() leaves out whatever still names a file that did not come.
        $settings['header_design'] = HeaderDesign::clean($role, HeaderDesign::renamed($settings['header_design'], $names));
        $role->graphic_settings = $settings;
    }

    /** The picture across the top of the Events graphic, under a name of its own. */
    private static function importGraphicPicture(mixed $imageKey, Role $role, \ZipArchive $zip): void
    {
        $imageData = is_string($imageKey) && $imageKey !== '' ? $zip->getFromName($imageKey) : false;
        if ($imageData === false || ! self::isValidImageData($imageData)) {
            return;
        }

        $filename = strtolower('graphic_header_'.Str::random(32).'.'.self::safeImageExtension($imageKey));
        StoredFiles::put($filename, $imageData);

        $role->graphic_settings = ['header_image_url' => $filename] + ($role->graphic_settings ?? []);
    }

    /**
     * An organizer gallery's committed photos, in order, for the archive. Drafts are never
     * exported: they belong to an edit form that was never saved.
     *
     * @param  iterable<GalleryImage>  $images
     */
    private static function collectGallery(iterable $images, array &$imageFiles): array
    {
        $gallery = [];

        foreach ($images as $image) {
            $raw = $image->getAttributes()['filename'] ?? null;
            if (! $raw || str_starts_with($raw, 'http')) {
                continue;
            }

            $storagePath = StoredFiles::path($raw);
            if (! Storage::exists($storagePath)) {
                continue;
            }

            $imageKey = 'images/'.$raw;
            $imageFiles[$imageKey] = $storagePath;
            $gallery[] = [
                '_image' => $imageKey,
                'caption' => $image->caption,
                'credit' => $image->credit,
                'width' => $image->width,
                'height' => $image->height,
                'color' => $image->color,
            ];
        }

        return $gallery;
    }

    public static function collectEventImages(Event $event, array &$eventData, array &$imageFiles, bool $approvedOnly = false): void
    {
        $rawFlyer = $event->getAttributes()['flyer_image_url'] ?? null;
        if ($rawFlyer && ! str_starts_with($rawFlyer, 'http')) {
            $storagePath = StoredFiles::path($rawFlyer);
            if (Storage::exists($storagePath)) {
                $imageKey = 'images/'.$rawFlyer;
                $imageFiles[$imageKey] = $storagePath;
                $eventData['_flyer_image'] = $imageKey;
            }
        }

        // Event sponsor logos
        $eventSponsorLogos = json_decode($event->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
        foreach ($eventSponsorLogos as $i => $logo) {
            $logoFile = $logo['logo'] ?? null;
            if ($logoFile && ! str_starts_with($logoFile, 'http')) {
                $storagePath = StoredFiles::path($logoFile);
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$logoFile;
                    $imageFiles[$imageKey] = $storagePath;
                    $eventData['_event_sponsor_logo_'.$i] = $imageKey;
                }
            }
        }

        $photos = EventPhoto::where('event_id', $event->id)->when($approvedOnly, fn ($query) => $query->where('is_approved', true))->get();
        $photosData = [];
        foreach ($photos as $photo) {
            $rawPhoto = $photo->getAttributes()['photo_url'] ?? null;
            if ($rawPhoto && ! str_starts_with($rawPhoto, 'http')) {
                $storagePath = StoredFiles::path($rawPhoto);
                if (Storage::exists($storagePath)) {
                    $imageKey = 'images/'.$rawPhoto;
                    $imageFiles[$imageKey] = $storagePath;
                    $photosData[] = [
                        '_photo_image' => $imageKey,
                        '_event_part_ref_id' => $photo->event_part_id,
                        'event_date' => $photo->event_date,
                        'guest_name' => $photo->guest_name,
                        'is_approved' => $photo->is_approved,
                    ];
                }
            }
        }
        if (! empty($photosData)) {
            $eventData['photos'] = $photosData;
        }

        if ($gallery = self::collectGallery($event->galleryImages()->get(), $imageFiles)) {
            $eventData['_gallery'] = $gallery;
        }
    }

    public static function importRoleImages(array $roleData, Role $role, \ZipArchive $zip): void
    {
        foreach (['profile_image_url', 'header_image_url', 'background_image_url'] as $field) {
            $imageKey = $roleData['_'.$field] ?? null;
            if (! $imageKey) {
                continue;
            }

            $imageData = $zip->getFromName($imageKey);
            if ($imageData === false || ! self::isValidImageData($imageData)) {
                continue;
            }

            $extension = self::safeImageExtension($imageKey);
            $filename = strtolower(Str::random(32).'.'.$extension);

            StoredFiles::put($filename, $imageData);

            $role->$field = $filename;
        }

        // Sponsor logos, keyed by their position in the list as collectRoleImages() wrote them, and
        // stored under 'logo' in the JSON string, as importEventImages() does for an event's.
        $sponsorLogos = json_decode($role->getAttributes()['sponsor_logos'] ?? '[]', true) ?: [];
        $updated = false;
        foreach ($sponsorLogos as $i => &$logo) {
            $imageKey = $roleData['_sponsor_logo_'.$i] ?? null;
            if (! $imageKey || ! is_array($logo)) {
                continue;
            }

            $imageData = $zip->getFromName($imageKey);
            if ($imageData === false || ! self::isValidImageData($imageData)) {
                continue;
            }

            $extension = self::safeImageExtension($imageKey);
            $filename = strtolower(Str::random(32).'.'.$extension);

            StoredFiles::put($filename, $imageData);

            $logo['logo'] = $filename;
            $updated = true;
        }
        unset($logo);
        if ($updated) {
            $role->sponsor_logos = json_encode($sponsorLogos);
        }

        self::importGraphicHeader($roleData['_graphic_header'] ?? null, $role, $zip);
        self::importGraphicPicture($roleData['_graphic_picture'] ?? null, $role, $zip);

        $role->saveQuietly();

        self::importGallery($roleData['_gallery'] ?? [], $role, null, $zip);
    }

    /**
     * Restore an organizer gallery under new filenames, in the archive's order. Written without
     * events, like the fan photos: `images:backfill-variants --gallery` builds the derivatives.
     * An event's photos belong to the schedule the event was restored under.
     */
    private static function importGallery(mixed $gallery, Role $owner, ?Event $event, \ZipArchive $zip): void
    {
        if (! is_array($gallery)) {
            return;
        }

        $position = 0;

        foreach (array_slice($gallery, 0, GalleryUtils::maxImages()) as $item) {
            $imageKey = is_array($item) ? ($item['_image'] ?? null) : null;
            if (! is_string($imageKey) || $imageKey === '') {
                continue;
            }

            $imageData = $zip->getFromName($imageKey);
            if ($imageData === false || ! self::isValidImageData($imageData)) {
                continue;
            }

            $extension = self::safeImageExtension($imageKey);
            $filename = strtolower('gallery_'.Str::random(32).'.'.$extension);

            StoredFiles::put($filename, $imageData);

            $text = fn ($value, $max) => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
            $color = is_string($item['color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $item['color']) ? strtolower($item['color']) : null;

            GalleryImage::withoutEvents(function () use ($owner, $event, $filename, $item, $text, $color, &$position) {
                GalleryImage::create([
                    'role_id' => $owner->id,
                    'event_id' => $event?->id,
                    'filename' => $filename,
                    'caption' => $text($item['caption'] ?? null, 255),
                    'credit' => $text($item['credit'] ?? null, 100),
                    'width' => is_numeric($item['width'] ?? null) ? (int) $item['width'] : null,
                    'height' => is_numeric($item['height'] ?? null) ? (int) $item['height'] : null,
                    'color' => $color,
                    'sort_order' => $position++,
                ]);
            });
        }
    }

    public static function importEventImages(array $eventData, Event $event, \ZipArchive $zip, array &$idMap): void
    {
        // Flyer image
        $flyerKey = $eventData['_flyer_image'] ?? null;
        if ($flyerKey) {
            $imageData = $zip->getFromName($flyerKey);
            if ($imageData !== false && self::isValidImageData($imageData)) {
                $extension = self::safeImageExtension($flyerKey);
                $filename = strtolower(Str::random(32).'.'.$extension);

                StoredFiles::put($filename, $imageData);

                $event->flyer_image_url = $filename;
                $event->saveQuietly();
            }
        }

        // Event sponsor logos
        if ($event->sponsor_logos) {
            $eventSponsorLogos = json_decode($event->sponsor_logos, true) ?: [];
            $updated = false;
            foreach ($eventSponsorLogos as $i => &$logo) {
                $imageKey = $eventData['_event_sponsor_logo_'.$i] ?? null;
                if (! $imageKey) {
                    continue;
                }

                $imageData = $zip->getFromName($imageKey);
                if ($imageData === false || ! self::isValidImageData($imageData)) {
                    continue;
                }

                $extension = self::safeImageExtension($imageKey);
                $filename = strtolower(Str::random(32).'.'.$extension);

                StoredFiles::put($filename, $imageData);

                $logo['logo'] = $filename;
                $updated = true;
            }
            unset($logo);
            if ($updated) {
                $event->sponsor_logos = json_encode($eventSponsorLogos);
                $event->saveQuietly();
            }
        }

        // Event photos
        foreach ($eventData['photos'] ?? [] as $photoData) {
            $photoKey = $photoData['_photo_image'] ?? null;
            if (! $photoKey) {
                continue;
            }

            $imageData = $zip->getFromName($photoKey);
            if ($imageData === false || ! self::isValidImageData($imageData)) {
                continue;
            }

            $extension = self::safeImageExtension($photoKey);
            $filename = strtolower(Str::random(32).'.'.$extension);

            StoredFiles::put($filename, $imageData);

            $partRefId = $photoData['_event_part_ref_id'] ?? null;
            $partId = $partRefId ? ($idMap['parts'][$partRefId] ?? null) : null;

            EventPhoto::withoutEvents(function () use ($event, $partId, $photoData, $filename) {
                EventPhoto::create([
                    'event_id' => $event->id,
                    'event_part_id' => $partId,
                    'event_date' => $photoData['event_date'] ?? null,
                    'user_id' => null,
                    'guest_name' => $photoData['guest_name'] ?? null,
                    'photo_url' => $filename,
                    'is_approved' => $photoData['is_approved'] ?? true,
                ]);
            });
        }

        $owner = $event->creator_role_id ? Role::find($event->creator_role_id) : null;
        if ($owner) {
            self::importGallery($eventData['_gallery'] ?? [], $owner, $event, $zip);
        }
    }

    /**
     * Whether a restored image value may stay as it came: an external http(s) URL, which names no
     * file on this install. Anything else is a filename from the source install - or one typed
     * into the archive - and a restored row holding it shares that file with whichever row here
     * already does, so the restored row's next replace or delete would delete it.
     *
     * A ".." segment is refused even in a URL: the delete paths hand the column to
     * Storage::delete(), which resolves it, so "https://x/../../profile_abc.png" names profile_abc.png.
     */
    public static function isExternalImageUrl(mixed $value): bool
    {
        return is_string($value)
            && preg_match('#^https?://#i', $value) === 1
            && preg_match('#(?:^|[/\\\\])\.\.(?:[/\\\\]|$)#', $value) === 0;
    }

    /**
     * A restored sponsor list, JSON-encoded, with every logo that is not an external URL cleared,
     * by isExternalImageUrl()'s rule. Entries keep their places: importRoleImages() and
     * importEventImages() match the archive's logo files to them by position. Null for no list.
     */
    public static function withoutLocalLogos(mixed $value): ?string
    {
        $sponsors = is_string($value) ? json_decode($value, true) : $value;

        if (! is_array($sponsors) || $sponsors === []) {
            return null;
        }

        foreach ($sponsors as &$sponsor) {
            if (is_array($sponsor) && array_key_exists('logo', $sponsor) && ! self::isExternalImageUrl($sponsor['logo'])) {
                $sponsor['logo'] = null;
            }
        }
        unset($sponsor);

        return json_encode($sponsors);
    }

    private static function isValidImageData(string $data): bool
    {
        if (strlen($data) > 20 * 1024 * 1024) {
            return false;
        }

        $info = @getimagesizefromstring($data);
        if ($info === false) {
            return false;
        }

        if ($info[0] > 10000 || $info[1] > 10000) {
            return false;
        }

        return true;
    }

    private static function safeImageExtension(string $path): string
    {
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'jpg');

        return in_array($extension, $allowed) ? $extension : 'jpg';
    }
}
