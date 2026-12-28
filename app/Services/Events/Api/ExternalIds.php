<?php

namespace App\Services\Events\Api;

use App\Models\Event;
use App\Models\User;
use Illuminate\Database\QueryException;

/**
 * An API caller's own id for an event (`external_id`, unique per owning schedule) and the
 * `upsert` that matches on it: what is taken and what is refused, finding the event that holds
 * it, the lock a create takes and the duplicate-key race. A refusal is an ExternalIdRefused, and
 * the API's own words for one are App\Http\Requests\Api\ExternalIdAnswers.
 */
final class ExternalIds
{
    public const MAX_LENGTH = 255;

    /**
     * The external_id a request carries: a number is taken as its digits (ids often are
     * numbers), and nothing or "" is no id. Spaces around it are already gone, and a blank one is
     * already null: the framework's TrimStrings and ConvertEmptyStringsToNull run on every
     * request, JSON bodies and query strings included. ApiEventExternalIdTest holds both, so an
     * API route taken out of either middleware fails there.
     */
    public static function externalIdFrom(mixed $value): string|ExternalIdRefused|null
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || mb_strlen($value) > self::MAX_LENGTH) {
            return new ExternalIdRefused(ExternalIdRefused::NOT_TEXT);
        }

        return $value === '' ? null : $value;
    }

    /**
     * Whether a create asked to update the event that already holds its external_id.
     *
     * Asked without an id it is refused, not ignored: there is nothing to match on, so a sync
     * that believes it is upserting would add every record again on every run.
     */
    public static function upsertAsked(mixed $value, ?string $externalId): bool|ExternalIdRefused
    {
        if ($value === null) {
            return false;
        }

        $asked = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;

        if ($asked === null) {
            return new ExternalIdRefused(ExternalIdRefused::UPSERT_NOT_A_CHOICE);
        }

        if ($asked && $externalId === null) {
            return new ExternalIdRefused(ExternalIdRefused::UPSERT_WITHOUT_ID);
        }

        return $asked;
    }

    /** The event a schedule owns under this id, if it has one. Compared exactly, letter case included. */
    public static function eventWithExternalId(int $roleId, string $externalId): ?Event
    {
        return Event::where('creator_role_id', $roleId)->where('external_id', $externalId)->first();
    }

    /** Hashed: the id can be 255 characters and a cache lock's key cannot. */
    public static function externalIdLockKey(int $roleId, string $externalId): string
    {
        return 'api-event-external-id:'.$roleId.':'.sha1($externalId);
    }

    public static function isDuplicateExternalId(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062
            && str_contains($e->getMessage(), 'events_creator_role_id_external_id_unique');
    }

    /**
     * An update that names external_id sets, changes or clears it on the event in hand (the
     * save that follows writes it). The value the event already has passes for anyone who may
     * update the event, because a client that reads the object and writes it back sends it.
     *
     * A different one is the owning schedule's to give. Whoever may edit an event includes an
     * admin of a schedule that merely lists it, and the id lives in the OWNER's namespace: a
     * curator that cleared or changed it would make the owner's next sync create a duplicate.
     */
    public static function takeExternalId(mixed $value, Event $event, User $caller): ?ExternalIdRefused
    {
        $externalId = self::externalIdFrom($value);
        if ($externalId instanceof ExternalIdRefused) {
            return $externalId;
        }

        if ($externalId === $event->external_id) {
            return null;
        }

        if (! $event->creator_role_id) {
            return new ExternalIdRefused(ExternalIdRefused::NO_OWNER);
        }

        // Owner or admin of it, on a plan that lets a team member act there (manageableRoles()).
        $runsTheOwner = $caller->manageableRoles()->contains('id', (int) $event->creator_role_id);

        if (! $runsTheOwner) {
            return new ExternalIdRefused(ExternalIdRefused::NOT_THE_OWNERS);
        }

        if ($externalId !== null) {
            $holder = self::eventWithExternalId($event->creator_role_id, $externalId);

            if ($holder && $holder->id !== $event->id) {
                return new ExternalIdRefused(ExternalIdRefused::TAKEN, $holder->id);
            }
        }

        $event->external_id = $externalId;

        return null;
    }
}
