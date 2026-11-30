<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Utils\ImageUtils;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An event's flyer as a file: stored (checked, the old one deleted, resized) or taken off
 * (docs/REFACTOR_PLAN.md S3.1, from EventRepo). The event save, the API and the feeds call it.
 */
final class EventFlyer
{
    /**
     * Make $file the event's flyer: checked, the flyer it replaces deleted, resized, stored, saved.
     *
     * One implementation for the three ways a flyer arrives as a file: the event form's upload,
     * the API's upload endpoint, and a picture the API fetched from an address. The API's
     * endpoint used to keep a copy of this that deleted the old flyer before it had checked the
     * new one and never resized, so a 6000px poster sent that way was stored whole.
     *
     * The type is read from the name's extension AND from the bytes: either alone is whatever
     * the sender says.
     *
     * @throws ValidationException
     */
    public function store(Event $event, UploadedFile $file): void
    {
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedExtensions) || ! in_array($file->getMimeType(), $allowedMimeTypes)) {
            throw ValidationException::withMessages([
                'flyer_image' => 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp',
            ]);
        }

        $this->deleteFile($event);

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
        $file->storeAs(config('filesystems.default') == 'local' ? '/public' : '/', $filename);

        $event->flyer_image_url = $filename;
        $event->save();
    }

    /** Take the flyer off an event. The model's saving hook removes its resized copies. */
    public function remove(Event $event): void
    {
        if (! ($event->getAttributes()['flyer_image_url'] ?? null)) {
            return;
        }

        $this->deleteFile($event);

        $event->flyer_image_url = null;
        $event->save();
    }

    private function deleteFile(Event $event): void
    {
        $path = $event->getAttributes()['flyer_image_url'] ?? null;

        if (! $path) {
            return;
        }

        if (config('filesystems.default') == 'local') {
            $path = 'public/'.$path;
        }

        Storage::delete($path);
    }
}
