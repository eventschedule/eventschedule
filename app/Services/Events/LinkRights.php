<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Role;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a schedule's link to somebody else's event carries rights over it (event_role.gives_rights).
 *
 * An event put on a schedule that nobody runs (a venue or a performer that is only a name typed into
 * the event form) is listed there at once, because there is nobody to ask. Nobody agreed to anything,
 * so whoever comes to run that schedule later has the event on their page and no more: not its buyers
 * and orders, not its form, not its door, not its traffic, no mail about it. "Accepted" and "not
 * answered yet" say nothing about this, which is why it is a mark of its own on the link.
 *
 * It is decided once, from who ran the schedule when the link was made (App\Models\EventRole writes it
 * with the row), and nothing raises it afterwards but the event's own people agreeing. A row that says
 * nothing gives no rights, so a new way of writing one, or of coming to run a schedule, is closed until
 * somebody decides otherwise. An event's OWN schedule (events.creator_role_id) is not asked: the event
 * is its own whatever the link says. A curator's listing never carried rights.
 */
final class LinkRights
{
    /** Somebody ran the schedule when the event was put on it. */
    public const RUN_THEN = 1;

    /**
     * The event's own people agreed since. The rights of a venue or a performer, never the event
     * itself: an event from before events.creator_role_id belongs to the schedule it was first put
     * on, and only RUN_THEN says that somebody was there to own it.
     */
    public const AGREED = 2;

    private static bool $ready = false;

    /**
     * Whether the column is there yet: new code runs for a moment before its migration. Until it is,
     * no link gives rights and nothing names the column. Only "yes" is remembered.
     */
    public static function ready(): bool
    {
        return self::$ready = self::$ready || Schema::hasColumn('event_role', 'gives_rights');
    }

    /**
     * What a new link to this schedule says, for the INSERT itself: worked out by the database as
     * the row is written, so it costs no query and nothing can change in between.
     */
    public static function asOfNow(int $roleId): Expression
    {
        return DB::raw('(select exists(select 1 from role_user where role_user.role_id = '.$roleId." and role_user.level in ('owner', 'admin')))");
    }

    /** The links of a query that give rights, for the schedules that do not own the event. */
    public static function constrain($query, string $link = 'event_role')
    {
        return self::ready() ? $query->where($link.'.gives_rights', '>', 0) : $query->whereRaw('1 = 0');
    }

    /**
     * The events of a schedule's list (Role::events()) that its people have a say over: its own,
     * and the ones its link gives rights over. A curator's list is left as it is.
     */
    public static function constrainListOf(Role $role, $query)
    {
        return $role->isCurator() ? $query : $query->where(fn ($say) => $say
            ->where('events.creator_role_id', $role->id)
            ->orWhere(fn ($given) => self::constrain($given)));
    }

    /** Whether the link of $role, one of $event's loaded schedules, gives rights over the event. */
    public static function given(Role $role, Event $event): bool
    {
        if (! self::read($role)) {
            self::load([$event]);
        }

        return (int) ($role->pivot?->getAttributes()['gives_rights'] ?? 0) > 0;
    }

    /**
     * Whether $role is a schedule somebody runs that has no rights over the event it is on. A
     * schedule nobody runs is not one: there is no one to keep anything from.
     */
    public static function withheldFrom(Role $role, Event $event): bool
    {
        return (int) $role->id !== (int) $event->creator_role_id
            && ! self::given($role, $event)
            && self::isRun((int) $role->id);
    }

    /**
     * The schedules this event is on that somebody runs and that have no rights over it: what the
     * event's own people are told of, and may change. Not a curator's listing, which never has any.
     *
     * @return Collection<int, Role>
     */
    public static function withheldSchedules(Event $event): Collection
    {
        if (! $event->exists || ! self::ready()) {
            return new Collection;
        }

        $without = $event->roles->filter(fn (Role $role) => ! $role->isCurator()
            && (int) $role->id !== (int) $event->creator_role_id && ! self::given($role, $event));

        $run = $without->isEmpty() ? collect() : DB::table('role_user')->whereIn('role_id', $without->pluck('id'))
            ->whereIn('level', ['owner', 'admin'])->pluck('role_id');

        return $without->filter(fn (Role $role) => $run->contains($role->id))->values();
    }

    /**
     * How many coming events a schedule lists without having a say over them, for its own people:
     * why an event on their calendar has no Edit and its orders are not on their Sales page.
     */
    public static function listedOnly(Role $role): int
    {
        if ($role->isCurator() || ! self::ready()) {
            return 0;
        }

        return DB::table('event_role')->join('events', 'events.id', '=', 'event_role.event_id')
            ->where('event_role.role_id', $role->id)
            ->where('event_role.is_accepted', true)
            ->whereRaw('coalesce(event_role.gives_rights, 0) = 0')
            ->where(fn ($other) => $other->whereNull('events.creator_role_id')->orWhere('events.creator_role_id', '!=', $role->id))
            ->where(fn ($coming) => $coming->where('events.starts_at', '>=', now()->subDay())->orWhereNotNull('events.days_of_week'))
            ->where('events.is_draft', false)
            ->where('events.is_private', false)
            ->count();
    }

    /**
     * Read the links of these events (their `roles` loaded) in one query, for a page that asks
     * about many. Not part of the relation itself: every guest page loads an event's schedules,
     * and only the people who run one ever ask this. $askedBy, where it is given, is the schedules
     * the person runs: an event none of them is on, or that is one of theirs, needs no reading.
     *
     * @param  iterable<Event>  $events
     * @param  array<int, int>|null  $askedBy
     */
    public static function load(iterable $events, ?array $askedBy = null): void
    {
        $links = [];
        foreach ($events as $event) {
            if ($askedBy !== null && ! $event->roles->contains(fn ($role) => in_array($role->id, $askedBy)
                && (int) $role->id !== (int) $event->creator_role_id && ! $role->isCurator())) {
                continue;
            }

            foreach ($event->roles as $role) {
                if ($role->pivot && ! self::read($role)) {
                    $links[(int) $event->id][(int) $role->id][] = $role->pivot;
                }
            }
        }

        if (! $links) {
            return;
        }

        $stored = self::ready()
            ? DB::table('event_role')->whereIn('event_id', array_keys($links))->get(['event_id', 'role_id', 'gives_rights'])
                ->mapWithKeys(fn ($row) => [$row->event_id.':'.$row->role_id => (int) $row->gives_rights])
            : collect();

        foreach ($links as $eventId => $schedules) {
            foreach ($schedules as $roleId => $pivots) {
                foreach ($pivots as $pivot) {
                    $pivot->setAttribute('gives_rights', $stored[$eventId.':'.$roleId] ?? 0);
                    $pivot->syncOriginalAttribute('gives_rights');
                }
            }
        }
    }

    /** Whether anybody runs the schedule: an owner or an admin. Never `user_id` alone. */
    public static function isRun(int $roleId): bool
    {
        return DB::table('role_user')->where('role_id', $roleId)->whereIn('level', ['owner', 'admin'])->exists();
    }

    /**
     * A schedule nobody runs is about to come under somebody: whatever its links said, they say
     * nothing for the next person.
     */
    public static function withdrawIfNobodyRuns(Role $role): void
    {
        if (self::ready() && ! self::isRun((int) $role->id)) {
            DB::table('event_role')->where('role_id', $role->id)->where('gives_rights', '>', 0)->update(['gives_rights' => 0]);
        }
    }

    private static function read(Role $role): bool
    {
        return $role->pivot !== null && array_key_exists('gives_rights', $role->pivot->getAttributes());
    }
}
