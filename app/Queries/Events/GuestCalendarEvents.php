<?php

namespace App\Queries\Events;

use App\Models\Event;
use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EventCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The events a schedule's guest calendar loads (RoleCalendarController): its upcoming ones from a
 * month's grid on, its past ones, and the cities its venues are in. One place for who may see
 * which event, so the list, its past rows and the City filter's options cannot disagree.
 *
 * Moved out of RoleCalendarController::calendarEvents() and listPastEvents(), which wrote each
 * query twice (a curator's events, then everybody else's) with the same visibility rules.
 */
class GuestCalendarEvents
{
    /**
     * @param  bool  $seesEverything  a member of the schedule or an admin: drafts, cancelled and private events too
     * @param  int[]  $unlockedEventIds  the password-protected events this visitor has opened
     */
    /** venueCityRows() by the grid's start, so the options and the filter read it once. */
    private array $venueRows = [];

    public function __construct(
        private Role $role,
        private bool $seesEverything,
        private array $unlockedEventIds = [],
    ) {}

    /**
     * The upcoming events from $fromUtc on, nearest first, at most $limit. With $venueIds, only
     * the events at one of those venues (the City filter of a list too long to load whole).
     *
     * @param  int[]|null  $venueIds
     * @return EventCollection<int, Event>
     */
    public function upcoming(Carbon $fromUtc, int $limit, ?array $venueIds = null): EventCollection
    {
        return $this->withCardRelations($this->listed(Event::query()->inMonth($fromUtc, null)))
            ->when($venueIds !== null, fn ($q) => $q->whereIn('id', function ($sub) use ($venueIds) {
                $sub->select('event_role.event_id')->from('event_role')
                    ->join('events as at_venue', 'at_venue.id', '=', 'event_role.event_id')
                    ->whereIn('event_role.role_id', $venueIds ?: [0]);
                self::onlyWhereItIs($sub, 'at_venue');
            }))
            ->orderBy('starts_at')
            ->limit($limit)
            ->get();
    }

    /**
     * The one-off events over before $beforeUtc, latest first, at most $limit.
     *
     * @return EventCollection<int, Event>
     */
    public function past(Carbon $beforeUtc, int $limit): EventCollection
    {
        return $this->withCardRelations($this->listed(Event::query()->fullyPast($beforeUtc)))
            ->whereNull('days_of_week')
            ->orderByDesc('starts_at')
            ->limit($limit)
            ->get();
    }

    /**
     * The cities of the venues the upcoming events are at, for the City filter when the list is
     * too long to be loaded whole (so a city whose events all come after the cut is offered).
     * Keyed as the payload keys an event (cityKey()), labelled with the spelling most of its
     * events use in $displayLang, and counted in events. A–Z in the reader's language is the
     * browser's to do.
     *
     * @return array<int, array{key: string, label: string, country: string, count: int}>
     */
    public function cities(Carbon $fromUtc, string $displayLang): array
    {
        $cities = [];
        foreach ($this->venueCityRows($fromUtc) as $venue) {
            $key = self::cityKey($venue->city);
            if ($key === '') {
                continue;
            }
            $label = (string) $venue->textInLanguage('city', $displayLang);
            $count = (int) $venue->events_count;
            $city = $cities[$key] ?? ['key' => $key, 'count' => 0, 'spellings' => [], 'countries' => []];
            $city['count'] += $count;
            $city['spellings'][$label] = ($city['spellings'][$label] ?? 0) + $count;
            $country = strtolower((string) $venue->country_code);
            $city['countries'][$country] = ($city['countries'][$country] ?? 0) + $count;
            $cities[$key] = $city;
        }

        return array_values(array_map(function (array $city) {
            arsort($city['spellings']);
            arsort($city['countries']);

            return [
                'key' => $city['key'],
                'label' => (string) array_key_first($city['spellings']),
                'country' => (string) array_key_first($city['countries']),
                'count' => $city['count'],
            ];
        }, $cities));
    }

    /**
     * The venues in one city (by cityKey()) that upcoming events are at.
     *
     * @return int[]
     */
    public function venueIdsInCity(Carbon $fromUtc, string $cityKey): array
    {
        return $this->venueCityRows($fromUtc)
            ->filter(fn (Role $venue) => self::cityKey($venue->city) === $cityKey)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * The venue's city for the City filter: in the language the list is read in (a translated
     * city where the venue has one), the key it is filtered by, which is always the city as the
     * venue wrote it so a link is the same in both languages, and the venue's country. Empty for
     * an event with no venue city (online, or a venue that left it blank): those are under
     * "All cities" only.
     *
     * @return array{venue_city: ?string, venue_city_key: ?string, venue_country: ?string}
     */
    public static function venueCityFields(Event $event, string $displayLang): array
    {
        $venue = $event->venue;
        $key = $venue ? GuestCalendarEvents::cityKey($venue->city) : '';
        if ($key === '') {
            return ['venue_city' => null, 'venue_city_key' => null, 'venue_country' => null];
        }

        return [
            'venue_city' => trim(preg_replace('/\s+/u', ' ', (string) $venue->textInLanguage('city', $displayLang)) ?? ''),
            'venue_city_key' => $key,
            'venue_country' => $venue->country_code ? strtolower($venue->country_code) : null,
        ];
    }

    /**
     * How a city is compared, here, in the payload and in ?city=: whitespace collapsed, trimmed
     * and lowercased, the PHP twin of the page's normKey(), so "Manchester" and "manchester "
     * are one city and the address reads as the city does (?city=los+angeles). Not the venue
     * dedup's NameMatch folding, which drops a leading article ("los angeles" is "angeles"
     * there). Collapsed FIRST: trim() strips ASCII whitespace only, and a non-breaking space
     * at the edge would otherwise survive it. A malformed UTF-8 value makes preg_replace()
     * return null, hence the fallback.
     */
    public static function cityKey(?string $city): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $city) ?? ''));
    }

    /**
     * One row per venue an upcoming event is at that has a city, with how many of those events
     * it has. One grouped query over the venue link, whatever the number of events.
     *
     * @return Collection<int, Role>
     */
    private function venueCityRows(Carbon $fromUtc): Collection
    {
        return $this->venueRows[$fromUtc->toIso8601String()] ??= $this->readVenueCityRows($fromUtc);
    }

    /** @return Collection<int, Role> */
    private function readVenueCityRows(Carbon $fromUtc): Collection
    {
        // A password-protected event names no city on its card (CalendarDataTrait), so it is
        // counted under none, or the select would say where it is.
        $eventIds = $this->listed(Event::query()->inMonth($fromUtc, null))->notPasswordProtected()->select('events.id');

        return Role::query()
            ->join('event_role', 'event_role.role_id', '=', 'roles.id')
            ->join('events as at_venue', 'at_venue.id', '=', 'event_role.event_id')
            ->whereIn('event_role.event_id', $eventIds)
            ->where('roles.type', 'venue')
            ->where(fn ($q) => self::onlyWhereItIs($q, 'at_venue'))
            ->whereNotNull('roles.city')
            ->where('roles.city', '!=', '')
            ->groupBy('roles.id', 'roles.city', 'roles.city_en', 'roles.translation_language_code', 'roles.country_code')
            ->get([
                'roles.id', 'roles.city', 'roles.city_en', 'roles.translation_language_code', 'roles.country_code',
                DB::raw('COUNT(DISTINCT event_role.event_id) AS events_count'),
            ]);
    }

    /**
     * Keeps an `event_role` row of a venue only where the event is at that venue, as
     * Event::venueAmong() reads it: a venue that created an event and moved it to another keeps
     * its row (its team reaches the event through it), and the event is at the other one.
     * `$events` is the alias of the row's event, joined by the caller.
     */
    private static function onlyWhereItIs($query, string $events): void
    {
        $query->where(fn ($q) => $q->whereNull("{$events}.creator_role_id")
            ->orWhereColumn('event_role.role_id', '!=', "{$events}.creator_role_id")
            ->orWhereNotExists(fn ($other) => $other->selectRaw('1')
                ->from('event_role as other_link')
                ->join('roles as other_venue', 'other_venue.id', '=', 'other_link.role_id')
                ->whereColumn('other_link.event_id', 'event_role.event_id')
                ->where('other_venue.type', 'venue')
                ->whereColumn('other_link.role_id', '!=', "{$events}.creator_role_id")));
    }

    /**
     * The events this schedule lists, and of them the ones this visitor may see.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function listed(Builder $query): Builder
    {
        $role = $this->role;

        if ($role->isCurator()) {
            $query->whereIn('id', function ($sub) use ($role) {
                $sub->select('event_id')
                    ->from('event_role')
                    ->where('role_id', $role->id)
                    ->where('is_accepted', true);
            });
        } else {
            $query->whereHas('roles', fn ($q) => $q->where('role_id', $role->id)->where('is_accepted', true));
        }

        if ($this->seesEverything) {
            return $query;
        }

        $unlocked = $this->unlockedEventIds;

        return $query->where('is_draft', false)
            ->where('is_cancelled', false)
            ->where(function ($q) use ($unlocked) {
                $q->where('is_private', false);
                if ($unlocked) {
                    $q->orWhereIn('id', $unlocked);
                }
            });
    }

    /**
     * What a card reads of each event, loaded with the rows.
     *
     * @param  Builder<Event>  $query
     * @return Builder<Event>
     */
    private function withCardRelations(Builder $query): Builder
    {
        return $query
            ->with(['roles', 'parts', 'tickets', 'approvedVideos', 'approvedPhotos', 'approvedComments.user', 'polls' => fn ($q) => $q->withCount('votes')])
            ->withCount(['approvedVideos', 'approvedComments', 'approvedPhotos', 'polls']);
    }
}
