<?php

namespace App\Services\Storage;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\StreamInterface;

/**
 * The files the app stores for its pages (a schedule's pictures, an event's flyer, sponsor logos,
 * add-on pictures, fan photos, gallery pictures, a backup's restored images), on the DEFAULT disk.
 *
 * A row keeps the stored NAME only (`flyer_abc.png`); this class is the one place that knows where
 * that name lives and how it is served:
 *
 * - on the `local` disk it lives under `public/` (storage/app/public, which `storage:link` serves
 *   as /storage), on any other disk at the root;
 * - a value that is an outside URL (a Google avatar, an imported picture) or a `demo_` seed image
 *   (shipped in public/images/demo, shared by every demo schedule) names no file of ours, so it
 *   is never deleted, and a demo image is served from the app.
 *
 * Until 2026-12 the rule was written out by hand some 130 times; the other disks (`local` for
 * temporary files, `backups`) are a different rule and are not here.
 */
final class StoredFiles
{
    /** Where the hosted install's Spaces bucket is served from. */
    public const CDN_URL = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/';

    /**
     * The path on the default disk of a stored name.
     */
    public static function path(string $stored): string
    {
        return config('filesystems.default') == 'local' ? 'public/'.$stored : $stored;
    }

    /**
     * Store an upload under the given name on the default disk. Returns the disk path written, or
     * false when the disk refused (as UploadedFile::storeAs() does).
     */
    public static function store(UploadedFile $file, string $filename): string|false
    {
        return $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);
    }

    /**
     * Write contents under the given stored name on the default disk.
     *
     * @param  StreamInterface|File|UploadedFile|string|resource  $contents
     */
    public static function put(string $stored, $contents, mixed $options = []): bool
    {
        return Storage::put(self::path($stored), $contents, $options);
    }

    /**
     * Whether a stored value names a file of ours: not empty, not a `demo_` seed image and not an
     * outside URL.
     */
    public static function isOurs(?string $stored): bool
    {
        // Truthy, as every copy of the rule asked before deleting ("0" names nothing).
        return is_string($stored) && (bool) $stored
            && ! str_starts_with($stored, 'demo_')
            && ! self::isOutsideUrl($stored);
    }

    /**
     * Whether a stored value is an outside http(s) URL rather than a stored name.
     */
    public static function isOutsideUrl(string $stored): bool
    {
        return preg_match('#^https?://#i', $stored) === 1;
    }

    /**
     * Delete the file a stored value names, when it is ours (isOurs()). An outside URL is never
     * handed to the disk: the disk resolves "..", so "https://x/../../profile_abc.png" would name
     * another row's profile_abc.png.
     */
    public static function delete(?string $stored): void
    {
        if (! self::isOurs($stored)) {
            return;
        }

        Storage::delete(self::path($stored));
    }

    /**
     * Delete the file a model's column names (its stored value, not the URL its accessor makes)
     * and clear the column. The model is not saved.
     */
    public static function forget(Model $model, string $column): void
    {
        self::delete($model->getAttributes()[$column] ?? null);

        $model->{$column} = null;
    }

    /**
     * The public URL of a stored value: an outside address as it is, a demo seed image from the
     * app, the CDN on the hosted install, /storage on a local disk, and the value itself on any
     * other disk.
     */
    public static function url(?string $stored): string
    {
        if (! $stored) {
            return '';
        }

        // An outside address (kept by a backup restore, or left by an older install) is its own.
        if (self::isOutsideUrl($stored)) {
            return $stored;
        }

        // Demo seed images ship in the repo rather than in storage.
        if (str_starts_with($stored, 'demo_')) {
            return url('/images/demo/'.$stored);
        }

        if (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
            return self::CDN_URL.$stored;
        }

        if (in_array(config('filesystems.default'), ['local', 'public'])) {
            return url('/storage/'.$stored);
        }

        return $stored;
    }

    /**
     * The URL the disk itself gives a stored name (/storage on the local disk, the disk's own
     * URL otherwise). Older than url() and kept apart from it: on the hosted install this is the
     * Spaces origin, not the CDN (the graphic's header picture and a newsletter's pictures).
     */
    public static function diskUrl(string $stored): string
    {
        if (config('filesystems.default') == 'local') {
            return url('/storage/'.$stored);
        }

        return Storage::url($stored);
    }
}
