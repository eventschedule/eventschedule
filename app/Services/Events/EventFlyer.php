<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Services\Media\ImageUtils;
use App\Services\Storage\PendingFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * An event's flyer as a file: stored (checked, the old one deleted, resized) or taken off
 * (docs/REFACTOR_PLAN.md S3.1, from EventRepo). The event save, the API and the feeds call it.
 */
final class EventFlyer
{
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /**
     * Make $file the event's flyer: checked, resized, stored, saved, and the flyer it replaces
     * deleted.
     *
     * One implementation (put()) for the three ways a flyer arrives as a file: the event form's
     * upload, the API's upload endpoint, and a picture the API fetched from an address. The API's
     * endpoint used to keep a copy of this that deleted the old flyer before it had checked the
     * new one and never resized, so a 6000px poster sent that way was stored whole.
     *
     * @throws ValidationException when it is not a picture, or the disk does not take it: the event is as it was
     */
    public function store(Event $event, UploadedFile $file): void
    {
        $files = new PendingFiles;

        try {
            $this->name($event, $this->put($file, $files), $files);
        } catch (Throwable $e) {
            $files->discard();

            throw $e;
        }
    }

    /**
     * Store $file as a flyer no event names yet, and answer its name.
     *
     * @throws ValidationException when it is not a picture, or the disk does not take it
     */
    public function put(UploadedFile $file, PendingFiles $files): string
    {
        $extension = self::pictureExtension($file);
        if ($extension === null) {
            throw ValidationException::withMessages([
                'flyer_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp',
            ]);
        }

        // Resize oversized flyers before storage. Graphic generation
        // decodes these via GD, which OOMs on multi-megapixel images on
        // small PHP-FPM workers (e.g. DigitalOcean App Platform's 128MB
        // cap). We resize the temp file in place so storeAs() uploads
        // the smaller version, which works for both local and S3 disks.
        // An animated flyer is stored whole, since a re-encode keeps one
        // frame; graphic generation budgets that decode itself
        // (AbstractEventDesign::safeImageCreateFromString()).
        ImageUtils::resizeImageToMax($file->getRealPath(), 2000);

        $filename = strtolower('flyer_'.Str::random(32).'.'.$extension);
        if (! $files->add($file, $filename)) {
            throw ValidationException::withMessages(['flyer_image' => __('messages.an_error_occurred')]);
        }

        return $filename;
    }

    /**
     * The extension to store an upload under when it is a picture, or null. The type is read from the
     * name's extension AND from the bytes: either alone is whatever the sender says.
     */
    public static function pictureExtension(UploadedFile $file): ?string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        return in_array($extension, self::EXTENSIONS, true) && in_array($file->getMimeType(), self::MIME_TYPES, true) ? $extension : null;
    }

    /**
     * A picture that waits in storage/app/temp under this name (an import read it, or a visitor's
     * form sent it ahead) made the flyer of the event just saved. The event is what was asked for, so
     * one that is gone, is no picture or does not fit on the disk is left out.
     */
    public function keepWaiting(Event $event, mixed $name): void
    {
        $folder = realpath(storage_path('app/temp'));
        $path = $folder && is_string($name) && $name !== '' ? realpath($folder.'/'.basename($name)) : false;
        if (! $path || ! str_starts_with($path, $folder.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            return;
        }

        // The app wrote what is in the folder, and looked at a picture's bytes as it did. Its other
        // files (a download being packed) are not pictures.
        $file = new UploadedFile($path, basename($path));
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::EXTENSIONS, true)) {
            return;
        }

        $files = new PendingFiles;
        $filename = strtolower('flyer_'.Str::random(32).'.'.$extension);

        try {
            if ($files->add($file, $filename)) {
                $this->name($event, $filename, $files);
            } else {
                $files->discard();
            }
        } catch (Throwable $e) {
            $files->discard();

            throw $e;
        }
    }

    /** Take the flyer off an event. The model's saving hook removes its resized copies. */
    public function remove(Event $event): void
    {
        if ($event->getAttributes()['flyer_image_url'] ?? null) {
            $this->name($event, null, new PendingFiles);
        }
    }

    /** The event is saved with this flyer, and only then is the file of the one it had let go. */
    private function name(Event $event, ?string $filename, PendingFiles $files): void
    {
        $replaced = $event->getAttributes()['flyer_image_url'] ?? null;

        $event->flyer_image_url = $filename;
        $event->save();

        $files->named(array_filter([$filename]), [$replaced]);
    }
}
