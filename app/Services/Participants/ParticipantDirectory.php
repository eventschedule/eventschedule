<?php

namespace App\Services\Participants;

use App\Models\Event;
use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Queries\Events\EventConstraints;
use App\Services\Events\LinkRights;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who is on a schedule's Participants tab: the participants (talent schedules) on its OWN events,
 * plus every booking it has made, minus the ones it hid and minus itself.
 *
 * "Own events" is ScheduleActivity::ownedEventIds()'s shape for one schedule: the events it
 * created, plus, for a venue, the events it accepted. A curator and an event schedule count only
 * what they created: listing an event is not running it (a curator can list tens of thousands),
 * and a band would otherwise list every act it ever shared a bill with. Appointment bookings are
 * left out (an appointment is named after its guest), and so is a participant that declined.
 */
class ParticipantDirectory
{
    public const PER_PAGE = 30;

    /** The ids of this schedule's own events, as a subquery (two arms in a derived table). */
    public static function ownEventIds(Role $role): Builder
    {
        $own = DB::table('events as owned')
            ->join('event_role', function ($join) {
                $join->on('event_role.event_id', '=', 'owned.id')
                    ->on('event_role.role_id', '=', 'owned.creator_role_id');
            })
            ->where('owned.creator_role_id', $role->id)
            ->whereNull('owned.appointment_type_id')
            ->select('owned.id as event_id');

        if ($role->isVenue()) {
            $own->unionAll(DB::table('event_role')
                ->join('events as owned', 'owned.id', '=', 'event_role.event_id')
                ->where('event_role.role_id', $role->id)
                ->where('event_role.is_accepted', true)
                ->tap(fn ($links) => LinkRights::constrain($links))
                ->whereRaw('NOT (event_role.role_id <=> owned.creator_role_id)')
                ->whereNull('owned.appointment_type_id')
                ->select('event_role.event_id'));
        }

        return DB::query()->fromSub($own, 'covered')->select('covered.event_id');
    }

    /** The participant rows on those events, as a query to add columns and groupings to. */
    private static function participantRows(Role $role): Builder
    {
        return DB::table('event_role as er')
            ->join('events as e', 'e.id', '=', 'er.event_id')
            ->join('roles as r', 'r.id', '=', 'er.role_id')
            ->whereIn('er.event_id', self::ownEventIds($role))
            ->where('er.role_id', '!=', $role->id)
            ->where('r.type', 'talent')
            ->where(fn ($q) => $q->whereNull('er.is_accepted')->orWhere('er.is_accepted', true));
    }

    /**
     * Whether the tab has anything to show: one query, asked on every other admin tab for the
     * strip. A teacher, a meetup or a city calendar that never attaches anyone never sees it.
     */
    public static function hasAny(Role $role): bool
    {
        $participants = self::participantRows($role)->where('r.is_deleted', false)->select(DB::raw('1'));
        $bookings = DB::table('participant_bookings')->where('role_id', $role->id)->select(DB::raw('1'));

        $row = DB::selectOne(
            'SELECT EXISTS('.$bookings->toSql().') OR EXISTS('.$participants->toSql().') AS has_any',
            array_merge($bookings->getBindings(), $participants->getBindings())
        );

        return (bool) ($row->has_any ?? false);
    }

    /** Whether this participant may be opened from this schedule's tab (on the list, or booked). */
    public static function includes(Role $role, int $participantId): bool
    {
        if ($participantId === $role->id) {
            return false;
        }

        if (ParticipantBooking::where('role_id', $role->id)->where('participant_id', $participantId)->exists()) {
            return true;
        }

        return self::participantRows($role)->where('r.id', $participantId)->where('r.is_deleted', false)->exists();
    }

    /**
     * One page of the list. Light rows are built for everyone (id, name, dates, counts), searched
     * and sorted, and only then is the page cut; the page's own rows then load their pictures and
     * file counts. $viewer limits the search to names: a contact's name or organisation would tell
     * a viewer who is hidden from them.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, pages: int, hidden: int, selectable: int}
     */
    public static function page(Role $role, string $search = '', string $sort = 'next', int $page = 1, bool $showHidden = false, bool $viewer = false): array
    {
        [$rows, $hiddenCount] = self::matching($role, $search, $showHidden, $viewer);

        usort($rows, self::sorter($sort));

        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($page, $pages));
        // The rows a team can tick for Remove from past events: the ones with a participant (a
        // booking made by name is on no event), on every page, for "Select all".
        $selectable = count(array_filter($rows, fn ($row) => (bool) $row['participant_id']));
        $rows = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return [
            'rows' => self::decorate($rows, $viewer),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'hidden' => $hiddenCount,
            'selectable' => $selectable,
            // Whether the Files column has anything to say on ANY page, so it does not come and
            // go as the pages turn.
            'anyFiles' => self::fileItems($role, $viewer)->exists(),
        ];
    }

    /**
     * The participants (schedules, never a booking made by name) the list shows for this search,
     * on every page: what "Select all" on the list stands for when the server is handed it.
     *
     * @return int[]
     */
    public static function matchingParticipantIds(Role $role, string $search = '', bool $showHidden = false): array
    {
        [$rows] = self::matching($role, $search, $showHidden, false);

        return array_values(array_unique(array_filter(array_map(fn ($row) => (int) $row['participant_id'], $rows))));
    }

    /**
     * The light rows the list holds for this search, unsorted, and how many are hidden.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private static function matching(Role $role, string $search, bool $showHidden, bool $viewer): array
    {
        $rows = self::lightRows($role);

        $hiddenCount = count(array_filter($rows, fn ($row) => $row['hidden']));
        $rows = array_values(array_filter($rows, fn ($row) => $showHidden ? true : ! $row['hidden']));

        $search = trim($search);
        if ($search !== '') {
            $contactBookingIds = [];
            if (! $viewer) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $contactBookingIds = ParticipantBookingContact::query()
                    ->whereIn('participant_booking_id', ParticipantBooking::where('role_id', $role->id)->select('id'))
                    ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('organisation', 'like', $like))
                    ->pluck('participant_booking_id')
                    ->flip()
                    ->all();
            }

            $rows = array_values(array_filter($rows, fn ($row) => mb_stripos($row['name'], $search) !== false
                || ($row['booking_id'] && isset($contactBookingIds[$row['booking_id']]))));
        }

        return [$rows, $hiddenCount];
    }

    /** @return array<int, array<string, mixed>> */
    private static function lightRows(Role $role): array
    {
        $timezone = $role->timezone ?: config('app.timezone');
        $nowUtc = Carbon::now('UTC');
        $todayUtc = Carbon::now($timezone)->startOfDay()->setTimezone('UTC');

        $participants = self::participantRows($role)
            ->groupBy('r.id', 'r.name', 'r.is_deleted', 'r.subdomain')
            ->select([
                'r.id', 'r.name', 'r.is_deleted', 'r.subdomain',
                DB::raw('COUNT(DISTINCT e.id) AS events_count'),
                DB::raw('MIN(CASE WHEN e.days_of_week IS NULL AND e.is_cancelled = 0 AND e.starts_at >= ? THEN e.starts_at END) AS next_at'),
                // The last time they played here: a one-off that has started and was not called
                // off. A series' starts_at is its first date, years back, and says nothing.
                DB::raw('MAX(CASE WHEN e.days_of_week IS NULL AND e.is_cancelled = 0 AND e.starts_at < ? THEN e.starts_at END) AS last_at'),
                DB::raw('MAX(CASE WHEN e.days_of_week IS NOT NULL AND e.is_cancelled = 0 THEN 1 ELSE 0 END) AS has_series'),
            ])
            ->addBinding([$todayUtc->format('Y-m-d H:i:s'), $nowUtc->format('Y-m-d H:i:s')], 'select')
            ->get()
            ->keyBy('id');

        $bookings = ParticipantBooking::where('role_id', $role->id)
            ->get(['id', 'participant_id', 'name', 'hidden_at']);

        $seriesNext = self::seriesNext($role, $participants->filter(fn ($p) => (int) $p->has_series === 1)->keys()->all());

        $rows = [];
        $booked = [];
        foreach ($bookings as $booking) {
            if ($booking->participant_id) {
                $booked[$booking->participant_id] = $booking;
            }
        }

        foreach ($participants as $id => $p) {
            $booking = $booked[$id] ?? null;
            if ($p->is_deleted && ! $booking) {
                continue;
            }

            $next = $p->next_at ? Carbon::createFromFormat('Y-m-d H:i:s', $p->next_at, 'UTC') : null;
            if (isset($seriesNext[$id]) && (! $next || $seriesNext[$id]->lt($next))) {
                $next = $seriesNext[$id];
            }

            $rows[] = [
                'participant_id' => (int) $id,
                'booking_id' => $booking?->id,
                'name' => (string) $p->name,
                'taken_down' => (bool) $p->is_deleted,
                'hidden' => (bool) $booking?->hidden_at,
                'next' => $next,
                'last' => $p->last_at ? Carbon::createFromFormat('Y-m-d H:i:s', $p->last_at, 'UTC') : null,
                'events' => (int) $p->events_count,
            ];
            unset($booked[$id]);
        }

        // Bookings whose participant is on none of the schedule's events (yet, or any more), and
        // bookings made by name with no participant at all.
        $leftIds = array_keys($booked);
        $left = $leftIds ? Role::whereIn('id', $leftIds)->get(['id', 'name', 'is_deleted'])->keyBy('id') : collect();
        foreach ($bookings as $booking) {
            if ($booking->participant_id && ! isset($booked[$booking->participant_id])) {
                continue;
            }
            $participant = $booking->participant_id ? $left->get($booking->participant_id) : null;
            $rows[] = [
                'participant_id' => $participant?->id,
                'booking_id' => $booking->id,
                'name' => (string) ($participant?->name ?: $booking->name),
                'taken_down' => (bool) $participant?->is_deleted,
                'hidden' => (bool) $booking->hidden_at,
                'next' => null,
                'last' => null,
                'events' => 0,
            ];
        }

        return $rows;
    }

    /**
     * The next occurrence of the series these participants are on, in each event's own zone, as
     * UTC. A series' starts_at is its first date, so SQL cannot answer this; there are few.
     *
     * @param  int[]  $participantIds
     * @return array<int, Carbon>
     */
    private static function seriesNext(Role $role, array $participantIds): array
    {
        if ($participantIds === []) {
            return [];
        }

        // Only the series these participants are on and have not declined, and only the ones
        // still running: each costs up to a year of matchesDate() calls below.
        $accepted = fn ($q) => $q->whereIn('roles.id', $participantIds)
            ->where(fn ($a) => $a->whereNull('event_role.is_accepted')->orWhere('event_role.is_accepted', true));
        $query = Event::query()
            ->whereIn('events.id', self::ownEventIds($role))
            ->whereNotNull('days_of_week')
            ->where('is_cancelled', false)
            ->whereHas('roles', $accepted);
        EventConstraints::constrainToOccurrencesSince($query, Carbon::now('UTC'));
        $events = $query->with(['creatorRole:id,timezone', 'roles' => fn ($q) => $accepted($q)->select('roles.id')])->get();

        $next = [];
        foreach ($events as $event) {
            $date = $event->nextOccurrenceFrom(null, 366);
            if (! $date) {
                continue;
            }
            $at = $event->getStartDateTime($date, true)->setTimezone('UTC');
            foreach ($event->roles as $participant) {
                if (! isset($next[$participant->id]) || $at->lt($next[$participant->id])) {
                    $next[$participant->id] = $at;
                }
            }
        }

        return $next;
    }

    private static function sorter(string $sort): \Closure
    {
        $byName = fn ($a, $b) => strnatcasecmp($a['name'], $b['name']);

        if ($sort === 'name') {
            return $byName;
        }

        if ($sort === 'last') {
            return fn ($a, $b) => (($b['last']?->getTimestamp() ?? 0) <=> ($a['last']?->getTimestamp() ?? 0)) ?: $byName($a, $b);
        }

        // Next first (soonest at the top), then the ones with a past date (most recent first),
        // then the rest by name.
        return function ($a, $b) use ($byName) {
            if ($a['next'] && $b['next']) {
                return ($a['next']->getTimestamp() <=> $b['next']->getTimestamp()) ?: $byName($a, $b);
            }
            if ($a['next'] || $b['next']) {
                return $a['next'] ? -1 : 1;
            }

            return (($b['last']?->getTimestamp() ?? 0) <=> ($a['last']?->getTimestamp() ?? 0)) ?: $byName($a, $b);
        };
    }

    /** The files and links of this schedule's bookings: all of them, or what viewers may see. */
    private static function fileItems(Role $role, bool $viewer)
    {
        return ParticipantBookingItem::query()
            ->whereIn('participant_booking_id', ParticipantBooking::where('role_id', $role->id)->select('id'))
            ->whereIn('kind', [ParticipantBookingItem::KIND_FILE, ParticipantBookingItem::KIND_LINK])
            ->when($viewer, fn ($q) => $q->where('viewers_can_see', true));
    }

    /**
     * The page's own rows: pictures and the count of files and links (photos are not counted;
     * for a viewer, only the ones marked for viewers).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private static function decorate(array $rows, bool $viewer = false): array
    {
        $participantIds = array_values(array_filter(array_column($rows, 'participant_id')));
        $bookingIds = array_values(array_filter(array_column($rows, 'booking_id')));

        $pictures = $participantIds
            ? Role::whereIn('id', $participantIds)->get(['id', 'profile_image_url'])->keyBy('id')
            : collect();

        $files = $bookingIds
            ? ParticipantBookingItem::whereIn('participant_booking_id', $bookingIds)
                ->whereIn('kind', [ParticipantBookingItem::KIND_FILE, ParticipantBookingItem::KIND_LINK])
                // A viewer is told only of what they may open: a count of three beside an act
                // would say that a contract they cannot see exists.
                ->when($viewer, fn ($q) => $q->where('viewers_can_see', true))
                ->groupBy('participant_booking_id')
                ->selectRaw('participant_booking_id, COUNT(*) AS n')
                ->pluck('n', 'participant_booking_id')
            : collect();

        foreach ($rows as &$row) {
            $participant = $row['participant_id'] ? $pictures->get($row['participant_id']) : null;
            $row['picture'] = $participant && ! $row['taken_down'] ? $participant->profile_image_url : null;
            $row['files'] = $row['booking_id'] ? (int) ($files[$row['booking_id']] ?? 0) : 0;
        }
        unset($row);

        return $rows;
    }

    /**
     * Today's and tomorrow's events with participants, in each event's own zone: one line an
     * event, at most four. Cancelled events are not on it; a hidden participant still is (hiding
     * tidies the list, it does not cancel a show).
     *
     * @return array<int, array{day: string, event: Event, at: Carbon, participants: Collection}>
     */
    public static function soon(Role $role): array
    {
        $timezone = $role->timezone ?: config('app.timezone');
        $today = Carbon::now($timezone)->startOfDay();
        $tomorrow = $today->copy()->addDay();
        $windowStart = $today->copy()->subDay()->setTimezone('UTC');
        $windowEnd = $tomorrow->copy()->addDays(2)->setTimezone('UTC');

        $events = Event::query()
            ->whereIn('events.id', self::ownEventIds($role))
            ->where('is_cancelled', false)
            ->where(fn ($q) => $q->whereNotNull('days_of_week')
                ->orWhereBetween('starts_at', [$windowStart->format('Y-m-d H:i:s'), $windowEnd->format('Y-m-d H:i:s')]))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('event_role as er')
                ->join('roles as r', 'r.id', '=', 'er.role_id')
                ->whereColumn('er.event_id', 'events.id')
                ->where('er.role_id', '!=', $role->id)
                ->where('r.type', 'talent')
                ->where('r.is_deleted', false)
                ->where(fn ($a) => $a->whereNull('er.is_accepted')->orWhere('er.is_accepted', true)))
            ->with([
                'creatorRole:id,timezone,subdomain',
                'roles' => fn ($q) => $q->where('roles.type', 'talent')->where('roles.is_deleted', false)
                    ->where('roles.id', '!=', $role->id)
                    ->where(fn ($a) => $a->whereNull('event_role.is_accepted')->orWhere('event_role.is_accepted', true))
                    ->select('roles.id', 'roles.name', 'roles.subdomain'),
            ])
            ->get();

        $lines = [];
        foreach ($events as $event) {
            $zone = $event->scheduleTimezone();
            foreach (['today' => $today, 'tomorrow' => $tomorrow] as $day => $date) {
                $local = Carbon::parse($date->format('Y-m-d'), $zone);
                if ($event->matchesDate($local, $zone)) {
                    $lines[] = [
                        'day' => $day,
                        'event' => $event,
                        'date' => $date->format('Y-m-d'),
                        'at' => $event->getStartDateTime($date->format('Y-m-d'), true),
                        'participants' => $event->roles,
                    ];
                }
            }
        }

        usort($lines, fn ($a, $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());

        return array_slice($lines, 0, 4);
    }

    /**
     * This schedule's bookings not on an event yet, as entries for the event form's participant
     * picker. Built by hand, never toData() or toArray(): the picker's list goes to the browser,
     * and notes and contacts must not. The key is what the save posts back
     * (ParticipantBookings::PICKER_KEY_PREFIX), with no email or phone, since a posted email
     * becomes the new participant's roles.email.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pickerBookings(Role $role): array
    {
        return ParticipantBooking::where('role_id', $role->id)
            ->whereNull('participant_id')
            ->whereNull('hidden_at')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (ParticipantBooking $booking) => [
                'id' => ParticipantBookings::PICKER_KEY_PREFIX.UrlUtils::encodeId($booking->id),
                'name' => $booking->name,
                'email' => '',
                'phone' => '',
                'youtube_url' => '',
                'user_id' => null,
                'url' => null,
                'is_booking' => true,
            ])
            ->values()
            ->all();
    }

    /**
     * The event form's Lineup rows: for each participant on this event that this schedule's tab
     * lists, where its booking details are and how many files and links they hold. Keyed by the
     * participant's encoded id, as the form's rows are. Empty for an event that is not one of the
     * schedule's own (a venue's pending event, another schedule's), where the card would 404.
     *
     * @return array<string, array{url: string, files: int, filesLabel: string}>
     */
    public static function bookingLinksForEvent(Role $role, ?Event $event): array
    {
        if (! $event || ! $event->exists) {
            return [];
        }

        $isOwn = DB::query()->fromSub(self::ownEventIds($role), 'own')->where('own.event_id', $event->id)->exists();
        $participantIds = $isOwn
            ? DB::table('event_role as er')
                ->join('roles as r', 'r.id', '=', 'er.role_id')
                ->where('er.event_id', $event->id)
                ->where('er.role_id', '!=', $role->id)
                ->where('r.type', 'talent')
                ->where('r.is_deleted', false)
                ->where(fn ($q) => $q->whereNull('er.is_accepted')->orWhere('er.is_accepted', true))
                ->pluck('r.id')->map(fn ($id) => (int) $id)->all()
            : [];

        $bookings = ParticipantBooking::where('role_id', $role->id)
            ->whereIn('participant_id', $event->roles->pluck('id')->all() ?: [0])
            ->withCount(['items as files_count' => fn ($q) => $q->whereIn('kind', [ParticipantBookingItem::KIND_FILE, ParticipantBookingItem::KIND_LINK])])
            ->get(['id', 'participant_id'])
            ->keyBy('participant_id');

        $links = [];
        foreach (array_unique(array_merge($participantIds, $bookings->keys()->map(fn ($id) => (int) $id)->all())) as $id) {
            $encoded = UrlUtils::encodeId($id);
            $files = (int) ($bookings->get($id)->files_count ?? 0);
            $links[$encoded] = [
                'url' => route('participant_booking.show', ['subdomain' => $role->subdomain, 'by' => 'p', 'ref' => $encoded]),
                'files' => $files,
                'filesLabel' => trans_choice('messages.participant_booking_files_count', $files, ['count' => number_format($files)]),
            ];
        }

        return $links;
    }

    /**
     * The files and links beside each participant on the Today strip: everything for an owner or
     * admin, only what is marked "Viewers can see it" for a viewer. Photos are not on the strip.
     *
     * @param  array<int, array<string, mixed>>  $soon  the lines soon() answered
     * @return array<int, array{booking: ParticipantBooking, items: Collection}>
     */
    public static function soonItems(Role $role, array $soon, bool $editor): array
    {
        $participantIds = [];
        foreach ($soon as $line) {
            foreach ($line['participants'] as $participant) {
                $participantIds[] = $participant->id;
            }
        }
        if ($participantIds === []) {
            return [];
        }

        $bookings = ParticipantBooking::where('role_id', $role->id)
            ->whereIn('participant_id', array_unique($participantIds))
            ->with(['items' => fn ($q) => $q->whereIn('kind', [ParticipantBookingItem::KIND_FILE, ParticipantBookingItem::KIND_LINK])
                ->when(! $editor, fn ($q) => $q->where('viewers_can_see', true))])
            ->get();

        $out = [];
        foreach ($bookings as $booking) {
            if ($booking->items->isNotEmpty()) {
                $out[$booking->participant_id] = ['booking' => $booking, 'items' => $booking->items];
            }
        }

        return $out;
    }
}
