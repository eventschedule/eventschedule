<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\Role;
use App\Services\Marketing\SeoUtils;
use App\Services\Media\ImageUtils;
use Illuminate\Support\Collection;

/**
 * The pictures that stand for an event: the image a card renders (its flyer, else a performer's or
 * the venue's profile photo), its srcset, a calendar card's picture fields, the picture a link
 * preview shows, and the schedules whose photos its page gives weight to. Moved verbatim from
 * App\Models\Event (REFACTOR_PLAN.md P-B). The model keeps a one-line delegate for getImageUrl(),
 * which some forty files read; the other methods' callers build this class with the event
 * (`new EventImages($event)`).
 */
final class EventImages
{
    public function __construct(private Event $event) {}

    /**
     * The image a card should render for this event: its own flyer, else the talent schedule's
     * profile photo, else the venue's.
     *
     * Pass $width to ask for a resized derivative (see ImageUtils::VARIANT_WIDTH). It applies to
     * whichever image wins: the flyer's derivatives live on the event, the fallbacks' on the
     * schedule (Role::getProfileImageUrl()). Which image is chosen never depends on the width -
     * an event with no flyer resolves to the same schedule at every width. A derivative that has
     * not been generated (or was skipped) falls through to that image's original, so a caller
     * never has to check first - the URL is always renderable.
     *
     * $pageWidth is the event page's flyer, which shows an animated flyer as it is, the original,
     * rather than a still derivative of its first frame (HasImageVariants::imageVariantUrl()).
     * Cards and the homepage wall never pass it. It only concerns the flyer: a schedule's profile
     * photo standing in for one is never shown at page width.
     */
    public function getImageUrl(?int $width = null, bool $pageWidth = false)
    {
        if ($this->event->flyer_image_url) {
            if ($width && ($variant = $this->event->imageVariantUrl($width, pageWidth: $pageWidth))) {
                return $variant;
            }

            return $this->event->flyer_image_url;
        }

        if ($fallback = $this->fallbackImageRole()) {
            return $fallback->getProfileImageUrl($width);
        }

        return null;
    }

    /**
     * The picture a link preview of this event's page on $viewingRole shows (og:image,
     * twitter:image, and the Event JSON-LD's image): the flyer's original, else the first photo
     * pagePhotoRoles() lists - the first performer with one, else the venue's, else
     * $viewingRole's own - so the preview is always a picture the page itself shows. It used to
     * be the first performer's photo whether or not they had one (so a second act's photo lost
     * to the venue's), then the photo of the schedule that CREATED the event, which a venue's page
     * showing a curator's listing never shows anywhere.
     *
     * A deleted schedule, and one that declined the event, is skipped. The page still renders
     * them (a known gap, not this method's to fix), and a preview that stays a subset of the page
     * simply never puts them forward: with no other photo left it is null, never a schedule whose
     * photo the page does not show.
     *
     * Null when there is no such upload - never a stock image and never one of ours
     * (docs/BRANDING_MATRIX.md rule 6, pinned by GuestSocialImageTest): a card with no image
     * degrades to the owner's own text and page.
     *
     * The original, not a card derivative: previews are shown large, and scrapers downscale.
     * width and height are present only when known: the size the image pipeline recorded for the
     * chosen image (HasImageVariants::imageSourceDimensions(), the flyer's on the event and a
     * photo's on its schedule), else whatever SeoUtils::imageDimensions() can read from a file
     * this app serves itself. Every page that renders og:image:width, and the Event JSON-LD's
     * ImageObject, picks it up from here.
     *
     * @return array{url: string, width?: int, height?: int}|null
     */
    public function shareImage(?Role $viewingRole = null, bool $withGallery = true): ?array
    {
        if ($this->event->flyer_image_url) {
            return SeoUtils::imageObject($this->event->flyer_image_url, $this->event->imageSourceDimensions());
        }

        // With no flyer the gallery takes the flyer's place at the top of the page
        // (event/show-guest.blade.php), so its first photo is the picture the page leads with.
        // Not for the compact nodes a schedule page emits per upcoming event ($withGallery false),
        // where it would be a query per event.
        if ($withGallery && $this->event->showsGallery() && ($first = $this->event->galleryImages->first())) {
            return SeoUtils::imageObject($first->url(), $first->width && $first->height ? [$first->width, $first->height] : null);
        }

        $role = $this->pagePhotoRoles($viewingRole)->first(fn (Role $role) => ! self::isDeletedOrDeclined($role));

        return $role ? SeoUtils::imageObject($role->profile_image_url, $role->imageSourceDimensions()) : null;
    }

    /**
     * The schedules whose profile photos this event's page on $viewingRole shows, in the order
     * the page gives them weight (event/show-guest.blade.php):
     *
     *  1. every performer with a photo, in bill order: each one's card shows it;
     *  2. the venue, when it has a photo: its card shows it, and so does the square hero image
     *     at the top of the page while no performer has one;
     *  3. $viewingRole, the schedule whose page it is, only while neither of those has a photo:
     *     that is when the hero shows it.
     *
     * The page's hero is the first entry whenever no performer has a photo, and shareImage()
     * reads the same list, so the page and its link preview cannot drift apart. Every schedule on
     * the bill, as the page renders it, deleted and declined ones included: which of them to put
     * forward is the caller's decision. $viewingRole may be an empty model, which the guest
     * layout's container fills in when a view passes none: that is no schedule.
     *
     * @return Collection<int, Role>
     */
    public function pagePhotoRoles(?Role $viewingRole = null): Collection
    {
        $roles = $this->event->members()->filter(fn (Role $role) => $role->profile_image_url)->values();
        $venue = $this->event->venue;

        if ($venue && $venue->profile_image_url) {
            $roles->push($venue);
        } elseif ($roles->isEmpty() && $viewingRole?->exists && $viewingRole->profile_image_url) {
            $roles->push($viewingRole);
        }

        return $roles;
    }

    /**
     * Whether $role is a deleted schedule, or one that declined this event: a decline leaves its
     * pivot at is_accepted = false (EventListingController::decline()), where null is still pending. A
     * schedule that did not come through the roles relation has no such pivot and is not
     * declined.
     */
    private static function isDeletedOrDeclined(Role $role): bool
    {
        $accepted = $role->pivot?->is_accepted;

        return (bool) $role->is_deleted || ($accepted !== null && ! $accepted);
    }

    /**
     * The schedule whose profile photo stands in for a missing flyer on a card: the first
     * performer's, else the venue's. Null when the event has a flyer of its own or neither
     * schedule has a photo.
     *
     * Deliberately not pagePhotoRoles(), which is the event PAGE's choice: a card has no viewing
     * schedule to fall back to, and it asks only whether its first performer has a photo, so a
     * second act's photo does not stand in on a card. Changing which picture every card, list and
     * wall entry shows is a change of its own.
     */
    protected function fallbackImageRole(): ?Role
    {
        if ($this->event->flyer_image_url) {
            return null;
        }

        $talent = $this->event->role();
        if ($talent && $talent->profile_image_url) {
            return $talent;
        }

        $venue = $this->event->venue;
        if ($venue && $venue->profile_image_url) {
            return $venue;
        }

        return null;
    }

    /**
     * A `srcset` of every generated width of the image getImageUrl() resolves to, or null when
     * that image's set is incomplete (see HasImageVariants::imageVariantSrcset()).
     *
     * Callers pair this with a `sizes` attribute matching their own CSS width and keep `src`
     * pointed at getImageUrl(480), so a row with no derivatives at all renders exactly as it did
     * before. Both calls resolve the same image, so the srcset never describes a different
     * picture from the src beside it.
     */
    public function imageSrcset(): ?string
    {
        if ($this->event->flyer_image_url) {
            return $this->event->imageVariantSrcset();
        }

        return $this->fallbackImageRole()?->imageVariantSrcset();
    }

    /**
     * The image fields of a calendar card's payload, one definition for the three builders that
     * serialize an event for the Vue calendar (CalendarDataTrait::calendarEventToVueArray(),
     * RoleCalendarController::eventToVueArray() for past events, and the ?graphic=1 builder in
     * role/partials/calendar.blade.php) - which is how the list, the agenda and the popups came
     * to request originals while every other card used derivatives.
     *
     * - image_url: the card image at full size (getImageUrl()), for anything that has no better
     *   option. image_thumb_url and image_srcset are the same image resized, for the 160px
     *   mobile card and the popup.
     * - flyer_*: the event's own flyer, which the desktop list shows in a column of its own, with
     *   the original's recorded size so the column keeps its shape while the file loads.
     * - venue_profile_image: the venue's photo at card size, for a 44px avatar.
     * - venue_header_image: the header the venue's page shows (Role::headerImageUrl()), at 960.
     *   This used to hand a built-in header's NAME to the storage URL accessor, which made every
     *   one of them a dead link that the card then hid on error.
     *
     * Every key belongs to the image set. For a password-protected event,
     * calendarEventToVueArray() and eventToVueArray() null exactly these keys, so a key added here
     * cannot leak past them. The ?graphic=1 builder nulls nothing: its queries never hand it a
     * password-protected event, for anyone, members included.
     *
     * @return array<string, string|int|null>
     */
    public function cardImageFields(): array
    {
        $hasFlyer = (bool) $this->event->flyer_image_url;
        $flyerSize = $hasFlyer ? $this->event->imageSourceDimensions() : null;
        $venue = $this->event->venue;

        return [
            'image_url' => $this->getImageUrl() ?: null,
            'image_thumb_url' => $this->getImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
            'image_srcset' => $this->imageSrcset(),
            'flyer_url' => $this->event->flyer_image_url ?: null,
            'flyer_thumb_url' => $hasFlyer ? ($this->event->imageVariantUrl(ImageUtils::VARIANT_WIDTH) ?: $this->event->flyer_image_url) : null,
            'flyer_srcset' => $hasFlyer ? $this->event->imageVariantSrcset() : null,
            'flyer_width' => $flyerSize[0] ?? null,
            'flyer_height' => $flyerSize[1] ?? null,
            'venue_profile_image' => $venue?->getProfileImageUrl(ImageUtils::VARIANT_WIDTH) ?: null,
            'venue_header_image' => $venue?->headerImageUrl(960),
        ];
    }
}
