<?php

namespace App\Actions\Schedules\UpdateSchedule;

use App\Actions\Schedules\UpdateScheduleInput;
use App\Models\Role;
use App\Services\Mail\NotificationEmailService;
use App\Services\Media\GalleryUtils;
use App\Services\Venues\VenueMap;
use App\View\Schedules\ScheduleLook;

/**
 * A step of UpdateSchedule: what the page the save lands on is told, in the order the redirect was
 * given it, and the flash the save ends on. In three parts because the guest page settings run
 * between the first and the second: they can move the address the gallery's panel links to, and
 * the venue map's notice reads what they stored.
 */
final class LandingNotices
{
    /** First photos published: a panel with a link to see them, as for an event's gallery. */
    public function galleryPanel(Role $role, ?array $gallery): array
    {
        $with = [];

        if ($gallery && $gallery['before'] === 0 && $gallery['after'] > 0) {
            $role->load('galleryImages');
            $with['gallery_published'] = [
                'name' => $role->translatedName(),
                'count' => $gallery['after'],
                'is_hidden' => ! $role->getGuestUrl(),
                'thumbs' => $role->galleryImages->take(4)->map(fn ($image) => $image->thumbUrl())->all(),
                'url' => $role->getGuestUrl() ? $role->getGuestUrl().'#gp-gallery' : null,
                'edit_url' => route('role.edit', ['subdomain' => $role->subdomain]).'#page-tab-gallery',
            ];
        }

        return $with;
    }

    public function afterSettings(UpdateScheduleInput $input, Role $role, CalendarChanges $calendar, bool $venueMapWasOn, $oldListAnimation): array
    {
        $with = [];

        if ($calendar->readingStarted && ! $input->demoMode) {
            $with['calendar_reading_started'] = $calendar->readingStarted;
        }

        // The owner lands on the schedule's admin page, so that is where a map just switched on,
        // or still being prepared, says how far it is (role/show-admin-schedule).
        if (VenueMap::enabledFor($role) && (! $venueMapWasOn || ! VenueMap::ready($role))) {
            $with['venue_map_saved'] = true;
        }

        // A new event animation is the moment the page looks its best, so the schedule tab opens
        // with an invitation to share it. Only for a schedule with a public page to share.
        if ((new ScheduleLook($role))->listAnimation() !== 'none' && (new ScheduleLook($role))->listAnimation() !== $oldListAnimation && $role->getGuestUrl()) {
            $with['list_animation_saved'] = (new ScheduleLook($role))->listAnimation();
        }

        return $with;
    }

    /** @return array{0: string, 1: mixed} the flash key and message the save ends on */
    public function flash(Role $role, bool $aiImageRejected, ?array $gallery, $notificationEmailResult, int $renamedEventCount): array
    {
        // Instead of the success toast, which the layout would show in its place: the rest of the
        // save went through, and the owner needs to know to generate the image again. A genuine
        // name is refused only once its record is gone, which a deploy or a day does.
        if ($aiImageRejected) {
            return ['error', __('messages.ai_image_not_applied')];
        }

        if ($galleryError = GalleryUtils::errorMessage($gallery)) {
            return ['error', $galleryError];
        }

        // Replaces the success toast: "saved" is implied either way, and a confirmation that did
        // not go out is something the owner has to act on.
        if ($notificationEmailResult) {
            return NotificationEmailService::verificationFlash($notificationEmailResult, $role);
        }

        return ['message', RecordEventCategoryChanges::savedMessage($renamedEventCount)];
    }
}
