<?php

namespace App\View\Events;

use App\Models\Event;

/**
 * An event's sponsors: its own list with each logo's address and display name
 * (getSponsorLogos()), and which list a page shows, the event's own, its schedule's or none
 * (getEffectiveSponsorLogos(), and guestSponsorLogos() for the guest page, which asks the schedule
 * for the list it shows). Moved verbatim from App\Models\Event (REFACTOR_PLAN.md P-B); its callers
 * build it with the event (`new EventSponsors($event)`), and the model keeps no delegate for it.
 */
final class EventSponsors
{
    public function __construct(private Event $event) {}

    public function getSponsorLogos(): array
    {
        if (! $this->event->sponsor_logos) {
            return [];
        }

        $sponsors = json_decode($this->event->sponsor_logos, true);

        if (! is_array($sponsors)) {
            return [];
        }

        $useTranslation = showing_translation($this->event);

        foreach ($sponsors as &$sponsor) {
            if (! empty($sponsor['logo'])) {
                $filename = $sponsor['logo'];

                if (str_starts_with($filename, 'demo_')) {
                    $sponsor['logo_url'] = url('/images/demo/'.$filename);
                } elseif (config('app.hosted') && config('filesystems.default') == 'do_spaces') {
                    $sponsor['logo_url'] = 'https://eventschedule.nyc3.cdn.digitaloceanspaces.com/'.$filename;
                } elseif (in_array(config('filesystems.default'), ['local', 'public'])) {
                    $sponsor['logo_url'] = url('/storage/'.$filename);
                } else {
                    $sponsor['logo_url'] = $filename;
                }
            } else {
                $sponsor['logo_url'] = '';
            }

            if ($useTranslation && ! empty($sponsor['name_en'])) {
                $sponsor['display_name'] = $sponsor['name_en'];
            } else {
                $sponsor['display_name'] = $sponsor['name'] ?? '';
            }
        }

        return $sponsors;
    }

    public function getEffectiveSponsorLogos($role): array
    {
        if ($this->event->sponsor_mode === 'none') {
            return [];
        }

        if ($this->event->sponsor_mode === 'custom') {
            return $this->getSponsorLogos();
        }

        return $role->getSponsorLogos();
    }

    /**
     * The sponsors this event's guest page shows under $role's address: the event's own list when
     * it has one, otherwise the schedule's - which its owner can switch off without deleting
     * (Role::shownSponsorLogos()). An event's own list has an off of its own (sponsor_mode 'none').
     *
     * getEffectiveSponsorLogos() stays the unswitched answer on purpose: a newsletter's sponsors
     * block reads it (NewsletterService), and a block an owner placed by hand is not a page section.
     */
    public function guestSponsorLogos($role): array
    {
        if ($this->event->sponsor_mode === 'none') {
            return [];
        }

        if ($this->event->sponsor_mode === 'custom') {
            return $this->getSponsorLogos();
        }

        return $role->shownSponsorLogos();
    }
}
