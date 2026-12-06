<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Services\Marketing\SeoUtils;
use App\Services\Media\ImageUtils;
use App\Services\Storage\StoredFiles;

/**
 * The pictures a schedule's pages show: the header and the background (a built-in one, or the owner's
 * upload at the width a surface asks for), the header's size, the profile photo, and the picture a
 * link preview of the schedule shows. The upload slots themselves (imageVariantSlots(),
 * imageVariantSourceColumn()), BUILT_IN_HEADER_SIZE and HEADER_IMAGE_KEYWORDS stay on the model,
 * which the image pipeline and the views read. Moved verbatim from App\Models\Role (REFACTOR_PLAN.md
 * P-B); callers build it with the schedule, except for getProfileImageUrl() and headerImageUrl(),
 * which many views read and keep their delegates.
 */
final class ScheduleImages
{
    public function __construct(private Role $role) {}

    /**
     * The URL of the header this schedule shows, or null when it shows none.
     *
     * Mirrors role/partials/headers/banner.blade.php: the values in HEADER_IMAGE_KEYWORDS are no
     * image; any other header_image names a built-in header, served as its bundled WebP; a blank
     * header_image with an upload in header_image_url is the owner's own header, which the edit
     * form's "custom" option saves.
     *
     * $width asks for a resized derivative of an upload (ImageUtils::BANNER_VARIANT_WIDTHS), and
     * falls back to the original until one is recorded, so the URL is always renderable. A
     * built-in header ignores it: the bundled file is already a 1536px WebP.
     *
     * $pageWidth is the schedule page's banner, which shows an animated upload as it is, the
     * original, rather than a still derivative of its first frame
     * (HasImageVariants::imageVariantUrl()). A card showing the header never passes it.
     */
    public function headerImageUrl(?int $width = null, bool $pageWidth = false): ?string
    {
        $builtIn = $this->role->header_image;

        if (in_array($builtIn, Role::HEADER_IMAGE_KEYWORDS, true)) {
            return null;
        }

        if (filled($builtIn)) {
            return asset('images/headers/'.$builtIn.'.webp');
        }

        if (! $this->role->imageVariantSource('header')) {
            return null;
        }

        return ($width ? $this->role->imageVariantUrl($width, 'header', $pageWidth) : null) ?: $this->role->header_image_url;
    }

    /**
     * The header's size, [width, height], for an <img>'s width and height attributes: fixed for a
     * built-in header, recorded by the pipeline for an upload, null when neither is known.
     *
     * @return array{0: int, 1: int}|null
     */
    public function headerImageDimensions(): ?array
    {
        if (! $this->headerImageUrl()) {
            return null;
        }

        return filled($this->role->header_image)
            ? Role::BUILT_IN_HEADER_SIZE
            : $this->role->imageSourceDimensions('header');
    }

    /**
     * The URL of this schedule's background image, or null when its background is not an image.
     *
     * The same rules as headerImageUrl(): background_image names a built-in background, served as
     * its bundled WebP (already sized for a phone); a blank one with an upload in
     * background_image_url is the owner's own, as a derivative at $width when one is recorded and
     * the original otherwise.
     *
     * A background covers the page, so every caller that asks for a width passes $pageWidth: an
     * animated upload is shown as the original, which moves, never a still derivative of its first
     * frame (HasImageVariants::imageVariantUrl()).
     */
    public function backgroundImageUrl(?int $width = null, bool $pageWidth = false): ?string
    {
        if ($this->role->background !== 'image') {
            return null;
        }

        if (filled($this->role->background_image)) {
            return asset('images/backgrounds/'.$this->role->background_image.'.webp');
        }

        if (! $this->role->imageVariantSource('background')) {
            return null;
        }

        return ($width ? $this->role->imageVariantUrl($width, 'background', $pageWidth) : null) ?: $this->role->background_image_url;
    }

    /**
     * The profile photo's URL, as a resized derivative when $width is given and one is recorded
     * (see ImageUtils::VARIANT_WIDTHS), else the original - so the result is always renderable.
     * No width means the original, for full-size consumers. '' when there is no photo, like the
     * accessor.
     */
    public function getProfileImageUrl(?int $width = null): string
    {
        if ($width && $this->role->imageVariantSource() && ($variant = $this->role->imageVariantFilename($width))) {
            return StoredFiles::url($variant);
        }

        return $this->role->profile_image_url;
    }

    /**
     * The picture a link preview of this schedule shows (og:image, twitter:image): the header the
     * owner uploaded, else their profile photo, else the background they uploaded. A wide header
     * is what a large card is shaped for, which a square logo is not.
     *
     * Uploads only, and only the one the owner has selected. header_image names a BUILT-IN header
     * (a public/images/headers file), 'logos' or 'none'; an upload in header_image_url is the
     * schedule's header only while header_image is blank, which is what the edit form's "custom"
     * option saves. The background works the same way through background_image, and only while
     * the background is an image at all. Built-in art is not the owner's picture, and none of ours
     * ever is (docs/BRANDING_MATRIX.md rule 6): with no upload this is null and the card degrades
     * to the owner's own text.
     *
     * The header only in the banner style, the one that draws it (role/partials/headers/
     * banner.blade.php). The compact bar shows the profile photo alone, so a header uploaded
     * before the owner switched to it is a picture the page no longer shows, and the preview
     * moves on to the photo, then the background.
     *
     * width and height only when known: the size the image pipeline recorded for the chosen upload
     * (HasImageVariants::imageSourceDimensions()), else whatever SeoUtils::imageDimensions() can
     * read from a file this app serves itself.
     *
     * @return array{url: string, width?: int, height?: int}|null
     */
    public function shareImage(): ?array
    {
        $header = ((new ScheduleLook($this->role))->headerStyle() === 'banner' && blank($this->role->header_image)) ? $this->role->header_image_url : '';
        $background = ($this->role->background === 'image' && blank($this->role->background_image))
            ? $this->role->background_image_url
            : '';

        $headerImage = $header ? SeoUtils::imageObject($header, $this->role->imageSourceDimensions('header')) : null;

        // Looked up only when the header will not do: a usable header wins, and the gallery is a
        // query. A header too small for a preview must not cost the gallery its turn either, or
        // a 975x180 banner previewed as the square profile photo with a gallery right there.
        $gallery = ($headerImage && self::shareImageIsUsable($headerImage))
            ? null
            : ((new ScheduleLook($this->role))->showsGallery() ? $this->role->galleryImages->first() : null);

        $candidates = array_values(array_filter([
            $headerImage,
            // A wide photo the page shows (#gp-gallery) before the square profile photo, which a
            // large link-preview card crops badly.
            $gallery ? SeoUtils::imageObject($gallery->url(), $gallery->width && $gallery->height ? [$gallery->width, $gallery->height] : null) : null,
            $this->role->profile_image_url ? SeoUtils::imageObject($this->role->profile_image_url, $this->role->imageSourceDimensions()) : null,
            $background ? SeoUtils::imageObject($background, $this->role->imageSourceDimensions('background')) : null,
        ]));

        // Facebook and WhatsApp refuse an og:image under 200px on either side, and then show the
        // site's icon in its place: a 975x180 banner header previewed as our favicon. So the first
        // picture big enough wins, and a too-small one only when the owner has nothing else.
        foreach ($candidates as $image) {
            if (self::shareImageIsUsable($image)) {
                return $image;
            }
        }

        return $candidates[0] ?? null;
    }

    /** The smallest side Facebook and WhatsApp accept for og:image. */
    public const SHARE_IMAGE_MIN_SIDE = 200;

    /**
     * Whether a link preview will show this picture: big enough on both sides, or of a size
     * nobody recorded (which is given the benefit of the doubt, as before).
     *
     * @param  array{url: string, width?: int, height?: int}  $image
     */
    public static function shareImageIsUsable(array $image): bool
    {
        if (empty($image['width']) || empty($image['height'])) {
            return true;
        }

        return min($image['width'], $image['height']) >= self::SHARE_IMAGE_MIN_SIDE;
    }
}
