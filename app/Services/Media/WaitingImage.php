<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * A picture uploaded to a form ahead of the form itself (a flyer, on the event import and on the
 * request pages): kept in storage/app/temp, under a name of its own, until the form is sent.
 */
final class WaitingImage
{
    /** Why the file is not a picture that can be kept, in English for the page's console; null when it is. */
    public static function refuses(UploadedFile $file): ?string
    {
        // Validate file extension (whitelist only safe image extensions)
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, $allowedExtensions)) {
            return 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp';
        }

        // Validate MIME type
        $allowedMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $mimeType = $file->getMimeType();
        if (! in_array($mimeType, $allowedMimeTypes)) {
            return 'Invalid file type';
        }

        // Validate that it's actually an image
        $imageInfo = @getimagesize($file->getPathname());
        if ($imageInfo === false) {
            return 'File is not a valid image';
        }

        return null;
    }

    /** The name it waits under. */
    public static function keep(UploadedFile $file): string
    {
        // Use Laravel's storage directory instead of /tmp for security
        $tempDir = storage_path('app/temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0700, true);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $basename = 'event_'.strtolower(Str::random(32)).'.'.$extension;
        $filename = $tempDir.'/'.$basename;
        move_uploaded_file($file->getPathname(), $filename);

        return $basename;
    }
}
