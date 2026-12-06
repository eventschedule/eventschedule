<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleLimits;
use App\View\GuestSchedulePage;
use Illuminate\Support\Collection;

/**
 * The photo gallery of an event's guest page (EventFanContentController::photoGallery()): the
 * approved photos of the night the gallery shows, the visitor's own photos still waiting, whether
 * the schedule may take another, and the event page's fonts. The door has already decided the
 * visitor may see it, settled the date and the locale, and passes in who is signed in and the
 * schedule the event is shown beside (ResolveGuestPage::shownBeside()). Moved out of the door as it
 * was (docs/REFACTOR_PLAN.md, lane 14i).
 */
final class PhotoGalleryPage
{
    public function __construct(private GuestSchedulePage $guestPage) {}

    /**
     * @return array<string, mixed> the view's data
     */
    public function build(Role $role, Role $otherRole, Event $event, $subdomain, $date, $occurrenceDate, ?User $viewer): array
    {
        // Load photos
        $event->loadMissing(['approvedPhotos.user', 'parts.approvedPhotos.user']);

        $allPhotos = $this->approvedPhotos($event, $date);

        $myPendingPhotos = $this->pendingPhotos($event, $viewer);

        $photoLimitReached = ! (new ScheduleLimits($role))->canUploadPhoto();

        ['fonts' => $fonts] = $this->guestPage->fonts($role, $event);

        return compact(
            'subdomain',
            'role',
            'otherRole',
            'event',
            'date',
            'occurrenceDate',
            'fonts',
            'allPhotos',
            'myPendingPhotos',
            'photoLimitReached',
        );
    }

    /**
     * The approved photos, of the parts first and then of the event itself; of a series, those
     * of the night shown and those of no night.
     */
    private function approvedPhotos(Event $event, $date): Collection
    {
        // Collect all approved photos
        $allPhotos = collect();
        foreach ($event->parts as $part) {
            $partPhotos = $part->approvedPhotos;
            if ($event->days_of_week && $date) {
                $partPhotos = $partPhotos->filter(fn ($p) => $p->event_date === $date || $p->event_date === null);
            }
            foreach ($partPhotos as $photo) {
                $allPhotos->push($photo);
            }
        }
        $eventPhotos = $event->approvedPhotos->whereNull('event_part_id');
        if ($event->days_of_week && $date) {
            $eventPhotos = $eventPhotos->filter(fn ($p) => $p->event_date === $date || $p->event_date === null);
        }
        foreach ($eventPhotos as $photo) {
            $allPhotos->push($photo);
        }

        return $allPhotos;
    }

    private function pendingPhotos(Event $event, ?User $viewer): Collection
    {
        // User's pending photos
        $myPendingPhotos = collect();
        if ($viewer) {
            $myPendingPhotos = EventPhoto::where('event_id', $event->id)
                ->where('user_id', $viewer->id)
                ->where('is_approved', false)
                ->get();
        }

        return $myPendingPhotos;
    }
}
