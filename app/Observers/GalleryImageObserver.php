<?php

namespace App\Observers;

use App\Jobs\GenerateGalleryImageVariants;
use App\Models\GalleryImage;
use App\Services\Media\ImageUtils;
use App\Support\AfterCommit;
use Illuminate\Support\Facades\Storage;

/**
 * GalleryImage's model hooks, moved verbatim from GalleryImage::booted() (REFACTOR_PLAN.md rule
 * 5(f), P16; A7), one method per closure: a stored picture's variants are queued when its row is
 * made (the event form, the schedule form, the API, a fan's photo, an import: every door creates
 * the row), and its file and variants go with the row. Registered by #[ObservedBy] on GalleryImage,
 * which Eloquent runs as soon as the model has booted, so each listener still registers when the
 * closures did. saveQuietly() and withoutEvents() skip these exactly as they skipped the closures.
 */
class GalleryImageObserver
{
    public function created(GalleryImage $image): void
    {
        $raw = $image->imageVariantSource();

        if ($raw) {
            AfterCommit::run(static fn () => GenerateGalleryImageVariants::dispatch($image->id, $raw));
        }
    }

    // Every delete goes through the model (GalleryUtils::purge() exists because the DB
    // cascades on events and roles would skip this), so the file and its derivatives go too, after
    // the row: a row that could not be deleted still shows its picture. Inside a transaction once it commits, because a rollback brings the row back.
    public function deleted(GalleryImage $image): void
    {
        $raw = $image->imageVariantSource();

        if (! $raw || str_starts_with($raw, 'demo_')) {
            return;
        }

        AfterCommit::run(static function () use ($raw) {
            try {
                Storage::delete(ImageUtils::storagePathFor($raw));
            } catch (\Throwable $e) {
                report($e);
            }

            ImageUtils::deleteStoredVariants($raw);
        });
    }
}
