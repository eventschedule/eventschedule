<?php

namespace App\View\Events;

use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleLimits;
use Illuminate\Support\Collection;

/**
 * The photo gallery of an event's guest page (EventFanContentController::photoGallery()): the
 * schedule shown beside the one in the address, the approved photos of the night the gallery
 * shows, the visitor's own photos still waiting, whether the schedule may take another, and the
 * fonts. The door has already decided the visitor may see it, settled the date and the locale,
 * and passes in who is signed in. Moved out of the door as it was (docs/REFACTOR_PLAN.md, lane 14i).
 */
final class PhotoGalleryPage
{
    /**
     * @return array<string, mixed> the view's data
     */
    public function build(Role $role, Event $event, $subdomain, $slug, $date, $occurrenceDate, ?User $viewer): array
    {
        // Load photos
        $event->loadMissing(['approvedPhotos.user', 'parts.approvedPhotos.user']);

        $otherRole = $this->otherRole($role, $event, $subdomain, $slug);

        $allPhotos = $this->approvedPhotos($event, $date);

        $myPendingPhotos = $this->pendingPhotos($event, $viewer);

        $photoLimitReached = ! (new ScheduleLimits($role))->canUploadPhoto();

        $fonts = $this->fonts($event);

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
     * The schedule shown beside the one in the address, as the event page picks it: from a
     * curator, the first claimed performer or else the claimed venue; from the venue, the
     * performer the address names or else the first; from elsewhere, the venue; and the
     * schedule itself where there is nobody to show.
     */
    private function otherRole(Role $role, Event $event, $subdomain, $slug): Role
    {
        // Determine otherRole (same logic as viewGuest)
        $otherRole = null;
        if ($role->isCurator()) {
            $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
            $claimedTalent = $talentRoles->first(fn ($r) => $r->isClaimed());
            if ($claimedTalent) {
                $otherRole = $claimedTalent;
            } elseif ($event->venue && $event->venue->isClaimed()) {
                $otherRole = $event->venue;
            } else {
                $otherRole = $role;
            }
        } elseif ($event->venue) {
            if ($event->venue->subdomain == $subdomain) {
                $talentRoles = $event->roles->filter(fn ($r) => $r->type === 'talent');
                $otherRole = $talentRoles->count() > 0
                    ? ($talentRoles->firstWhere('subdomain', $slug) ?? $talentRoles->first())
                    : $role;
            } else {
                $otherRole = $event->venue;
            }
        } else {
            $otherRole = $role;
        }

        return $otherRole;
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

    private function fonts(Event $event): array
    {
        // Fonts
        $fonts = [];
        if ($event->venue) {
            $fonts[] = $event->venue->font_family;
        }
        foreach ($event->roles as $each) {
            if ($each->isClaimed() && $each->isTalent()) {
                $fonts[] = $each->font_family;
            }
        }
        $fonts = array_unique($fonts);

        return $fonts;
    }
}
