<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use App\Services\Links\SocialPlatforms;
use App\Utils\UrlUtils;

/**
 * The address the event page's Share buttons give: the event's short link (/{slug}, no id) on the
 * schedule the page is shown on, when that address can only open THIS event, and otherwise the
 * page's own address (null here, and the button shares location.href as it always has).
 *
 * A bare /{slug} is not looked up by id. RoleGuestController::viewGuest() reads it, in order, as a
 * social link's short URL, a sub-schedule, and then GuestEventLookup::getEvent(), which tries the slug as
 * an encoded id, as another schedule's subdomain (an event both schedules are on), and only then
 * as an event slug, "the next one" among the schedule's events with that slug, because
 * events.slug is not unique and a {day}-{month} pattern collides every year. So the short link is
 * offered only when none of the earlier readings can answer and no other event of the schedule
 * carries the slug: a shared link must not open another show.
 */
final class EventShareLink
{
    public static function for(Event $event, Role $role): ?string
    {
        $slug = $event->slug;

        if (! $event->exists || ! is_string($slug) || $slug === '' || $event->days_of_week || $event->is_draft) {
            return null;
        }

        // The slug the schedule's own short link carries; on a venue with a claimed act that is
        // the act's subdomain, which names a pair of schedules and not this event.
        if (((new EventUrls($event))->getGuestUrlData($role->subdomain, false, false)['slug'] ?? null) !== $slug) {
            return null;
        }

        if (EventUrls::storableSlug($slug) !== $slug || EventUrls::guestUrlSlug($slug) !== $slug || UrlUtils::decodeId($slug) !== null) {
            return null;
        }

        if (self::answeredBySchedule($role, $slug)) {
            return null;
        }

        if (Role::where('subdomain', $slug)->exists()) {
            return null;
        }

        $sameSlug = Event::where('slug', $slug)
            ->where('id', '!=', $event->id)
            ->where('is_draft', false)
            ->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true))
            ->exists();

        if ($sameSlug) {
            return null;
        }

        $url = $event->getGuestUrl($role->subdomain, false, true, false);

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * A social link's short URL or a sub-schedule, which viewGuest() answers before any event.
     */
    private static function answeredBySchedule(Role $role, string $slug): bool
    {
        $lower = strtolower($slug);

        $role->loadMissing('groups');

        if ($role->groups->contains(fn ($group) => strtolower((string) $group->slug) === $lower)) {
            return true;
        }

        if (in_array($lower, array_map('strtolower', $role->shortLinkSlugs()), true)) {
            return true;
        }

        foreach ($role->decodeLinks('social_links') as $link) {
            if (is_string($link->url ?? null) && SocialPlatforms::detectPlatform($link->url) === $lower) {
                return true;
            }
        }

        return false;
    }
}
