<?php

namespace App\Services\GuestPages;

use App\Models\Event;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Queries\Events\UpcomingEvents;
use App\Services\Schedules\ScheduleCustomFields;
use App\Services\Schedules\ScheduleSelling;

/**
 * What a schedule's public header says and offers, decided once for the page.
 *
 * The header's two styles (role/partials/headers/banner and compact) and the slim bar that
 * follows the banner down the page all draw the same buttons, and the banner used to work the
 * rules out twice, once for each of its two hand-copied bodies. They are here so the three ask
 * one question and a signed-in visitor costs one set of lookups.
 */
final class GuestHeader
{
    /** UpcomingEvents::upcomingForGuest() is asked for this many, so a full list means "at least". */
    public const UPCOMING_CAP = 50;

    /**
     * How many upcoming events the header counts: the page's list where it is not full, and the
     * real number where it is (UpcomingEvents::countForGuest(), one query a busy schedule pays).
     * It said "50+" until a customer asked for the number, 2026-12.
     */
    public static function upcomingCount(Role $role, ?Group $group, iterable $upcoming): int
    {
        $listed = is_countable($upcoming) ? count($upcoming) : iterator_count($upcoming);

        return $listed < self::UPCOMING_CAP ? $listed : app(UpcomingEvents::class)->countForGuest($role, $group);
    }

    /**
     * Which buttons the header offers this visitor, and which one leads.
     *
     * One button is the main one: Book a time where the schedule takes appointments (that is
     * what such a page is for), Follow otherwise. Everything else is secondary.
     *
     * @return array{book: bool, submit: bool, gift: bool, follow: bool, manage: bool, following: bool, main: ?string}
     */
    public static function actions(Role $role, ?User $viewer): array
    {
        // Follow and Manage belong to the platform's accounts, which a selfhosted install
        // without them does not offer.
        $onPlatform = config('app.hosted') || config('app.is_testing');
        $submit = ($role->isCurator() || $role->isVenue() || $role->isTalent()) && (bool) $role->accept_requests;

        // Whether to offer the Follow / subscribe trigger.
        //
        // This used to be a pair of branches that made the trigger depend on the Submit button,
        // and the effect for a SIGNED-OUT visitor was that a schedule accepting event requests
        // showed Submit INSTEAD of Follow. That was invisible while every schedule made through
        // the UI had accept_requests false, so flipping that default would have quietly removed
        // the Follow button from every new schedule's public page. Follow is what mints
        // subscriber accounts.
        //
        // Signed out: always offer it. Signed in: unchanged from before.
        $connected = $viewer ? $viewer->isConnected($role->subdomain) : false;
        $showFollow = ! $viewer
            || ($submit
                ? (! $viewer->isFollowing($role->subdomain) && ! $connected)
                : ! $connected);

        $follow = $onPlatform && ! is_demo_mode() && $showFollow;
        $manage = $onPlatform && $viewer && $viewer->isMember($role->subdomain);
        $book = (new ScheduleSelling($role))->hasBookableAppointments();

        return [
            'book' => $book,
            'submit' => $submit,
            'gift' => (new ScheduleSelling($role))->canSellGiftCards(),
            'follow' => $follow,
            'manage' => (bool) $manage,
            // A follower is told so where the button was, instead of meeting a gap.
            'following' => $onPlatform && $viewer && ! $follow && ! $manage && $viewer->isFollowing($role->subdomain),
            'main' => $book ? 'book' : ($follow ? 'follow' : null),
        ];
    }

    /**
     * "12 upcoming events", or null where there are none to count.
     *
     * $count is upcomingCount()'s. Where the owner renamed "Events" (classes, shows,
     * screenings) the fact is the number and their word: a sentence built around another word
     * cannot be trusted in twelve languages.
     */
    public static function upcomingFact(Role $role, int $count): ?string
    {
        if ($count < 1) {
            return null;
        }

        $shown = (string) $count;
        $renamed = trim((string) (($role->custom_labels ?? [])['events']['value'] ?? ''));

        if ($renamed !== '') {
            return $shown.' '.$role->customLabel('events');
        }

        return trans_choice('messages.upcoming_events_count', $count, ['count' => $shown]);
    }

    /** A schedule with this many coming events has a list worth searching, whatever else it holds. */
    public const FILTER_MIN_EVENTS = 10;

    /**
     * Whether the header offers Filter events: wherever the panel has something to narrow. That
     * is the coming events (the page's list, GuestSchedulePage) on more than one day (the When
     * filter, role/partials/filter-when; a series or a run of days counts as several), in more
     * than one place or category or "Show as filter" value, a schedule with sub-schedules,
     * enough events to search, or a filter
     * already in the address, so a filter can always be taken off. A schedule with nothing
     * coming, or one night, gets no button (a customer pressed it on such a page and found a
     * search box alone, 2026-12). The panel opens from this button only, so whatever it holds
     * must be reachable from it. Decided on the server, so the header never moves when the
     * list arrives.
     */
    public static function offersFilters(Role $role, iterable $upcoming, array $query = []): bool
    {
        // The filters an address can carry (shareableFilterUrl() in schedule-calendar.js).
        foreach ($query as $key => $value) {
            if ($value !== null && $value !== '' && ($key === 'category' || str_starts_with((string) $key, 'custom_'))) {
                return true;
            }
        }

        if ($role->groups->isNotEmpty()) {
            return true;
        }

        // The "Show as filter" custom fields, which the panel draws only where the coming events
        // hold two values or more.
        $filterKeys = [];
        if ($role->event_custom_fields && $role->isPro()) {
            foreach ((new ScheduleCustomFields($role))->getEventCustomFields() as $key => $field) {
                if (ScheduleCustomFields::isEventCustomFieldFilter($field)) {
                    $filterKeys[] = $key;
                }
            }
        }
        $fieldValues = [];

        $count = 0;
        $days = [];
        $venues = [];
        $categories = [];
        foreach ($upcoming as $row) {
            $event = is_array($row) ? ($row['event'] ?? null) : $row;
            if (! $event) {
                continue;
            }
            // A series or a run of days is several days in the list, which When can narrow.
            if (! empty($event->days_of_week) || $event->is_multi_day) {
                return true;
            }
            $count++;
            foreach ($filterKeys as $key) {
                $value = mb_strtolower(trim((string) (($event->custom_field_values ?? [])[$key] ?? '')));
                if ($value !== '') {
                    $fieldValues[$key][$value] = true;
                }
            }
            $days[(string) (is_array($row) ? ($row['date'] ?? '') : '')] = true;
            $venues[(string) ($event->relationLoaded('roles') ? $event->venue?->id : '')] = true;
            $categories[(string) $event->category_id] = true;
        }

        foreach ($fieldValues as $values) {
            if (count($values) > 1) {
                return true;
            }
        }

        return $count >= self::FILTER_MIN_EVENTS || count($days) > 1 || count($venues) > 1 || count($categories) > 1;
    }

    /**
     * The curator a visitor came from, for the "back to" link at the top of a venue's or a
     * performer's page (a customer, 2026-12: a visitor who opened a venue from a curator's list
     * had no way back to it). The curator's list adds ?from=<its subdomain> to those links
     * (scheduleLink() in resources/js/pages/schedule-calendar.js); never ?via=, which is a
     * promoter's code on the same pages (App\Services\Ticketing\PromoterLinks). The address is anybody's
     * to type, so it is believed only for a live, listed curator with an accepted event of this
     * schedule on its own list that a visitor may see (not private, a draft, cancelled or behind
     * a password, or the link would say a hidden one exists). The canonical address is the
     * schedule's own (Role::getCanonicalUrl()), so a ?from= copy is never a page of its own.
     *
     * With no ?from=, a schedule whose own custom domain sits under a curator's (a venue at
     * babity.example.co.il, the curator at example.co.il) lives on that curator's site, so its
     * page offers the way back to every visitor, one who came straight in too (homeCurator();
     * the same curator asked, 2026-12). Only the venue's owner puts its domain there, so a
     * venue with an address of its own still names nobody else.
     */
    public static function cameFrom(Role $role, mixed $via): ?Role
    {
        $via = is_string($via) ? strtolower(trim($via)) : '';
        if ($via === '') {
            return self::homeCurator($role);
        }
        if (strlen($via) > 100 || $via === strtolower((string) $role->subdomain)) {
            return null;
        }

        $curator = Role::query()
            ->where('subdomain', $via)
            ->where('type', 'curator')
            ->where('is_deleted', false)
            ->where('is_unlisted', false)
            ->first();

        if (! $curator) {
            return null;
        }

        return self::listsOneOf($curator, $role) ? $curator : null;
    }

    /**
     * The curator whose site a schedule's own custom domain sits under: babity.example.co.il under
     * example.co.il. Both must be live direct-mode domains, the parent a listed curator that
     * shows one of this schedule's events (listsOneOf()). Null for a schedule on its own address.
     */
    private static function homeCurator(Role $role): ?Role
    {
        $host = strtolower(trim((string) $role->custom_domain_host));
        if ($host === '' || $role->custom_domain_mode !== 'direct' || $role->custom_domain_status !== 'active' || substr_count($host, '.') < 2) {
            return null;
        }

        $curator = Role::query()
            ->where('custom_domain_host', substr($host, strpos($host, '.') + 1))
            ->where('custom_domain_mode', 'direct')
            ->where('custom_domain_status', 'active')
            ->where('type', 'curator')
            ->where('is_deleted', false)
            ->where('is_unlisted', false)
            ->where('id', '!=', $role->id)
            ->first();

        return $curator && self::listsOneOf($curator, $role) ? $curator : null;
    }

    /** Whether the curator's own list shows one of this schedule's events that a visitor may see. */
    private static function listsOneOf(Role $curator, Role $role): bool
    {
        return Event::query()
            ->where('events.is_draft', false)
            ->where('events.is_cancelled', false)
            ->where('events.is_private', false)
            ->notPasswordProtected()
            ->whereIn('events.id', fn ($q) => $q->select('listed.event_id')
                ->from('event_role as listed')
                ->join('event_role as ours', 'ours.event_id', '=', 'listed.event_id')
                ->where('listed.role_id', $curator->id)
                ->where('listed.is_accepted', true)
                ->where('ours.role_id', $role->id)
                ->where('ours.is_accepted', true))
            ->exists();
    }

    /**
     * The class that steps a long name down, so the name never runs to four lines. Decided here
     * and not in the browser, so the name is drawn once at its size. A schedule's name is a
     * nullable column, and one with none still has a page to draw.
     */
    public static function nameStep(?string $name): string
    {
        $length = mb_strlen(trim((string) $name));

        return $length > 40 ? 'gk-head-name-s' : ($length > 26 ? 'gk-head-name-m' : '');
    }
}
