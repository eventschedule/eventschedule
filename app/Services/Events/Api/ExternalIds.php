<?php

namespace App\Services\Events\Api;

use App\Models\Event;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An API caller's own id for an event (`external_id`, unique per owning schedule) and the
 * `upsert` that matches on it: reading and refusing the field, finding the event that holds it,
 * the 409 for a second one, the lock a create takes and the duplicate-key race. Moved verbatim
 * out of Api\ApiEventController (docs/REFACTOR_PLAN.md, S1.4); takeExternalId() reads
 * auth()->user() as it did there.
 */
final class ExternalIds
{
    /**
     * The external_id a request carries: a number is taken as its digits (ids often are
     * numbers), and nothing or "" is no id. Spaces around it are already gone, and a blank one is
     * already null: the framework's TrimStrings and ConvertEmptyStringsToNull run on every
     * request, JSON bodies and query strings included. ApiEventExternalIdTest holds both, so an
     * API route taken out of either middleware fails there.
     *
     * @return array{0: ?string, 1: ?JsonResponse}
     */
    public static function externalIdFrom(Request $request): array
    {
        $value = $request->input('external_id');

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if ($value === null) {
            return [null, null];
        }

        if (! is_string($value) || mb_strlen($value) > 255) {
            return [null, response()->json([
                'error' => 'Validation failed',
                'errors' => ['external_id' => ['The external_id must be text of at most 255 characters.']],
            ], 422)];
        }

        return [$value === '' ? null : $value, null];
    }

    /**
     * Whether a create asked to update the event that already holds its external_id.
     *
     * Asked without an id it is refused, not ignored: there is nothing to match on, so a sync
     * that believes it is upserting would add every record again on every run.
     *
     * @return array{0: bool, 1: ?JsonResponse}
     */
    public static function upsertAsked(Request $request, ?string $externalId): array
    {
        $value = $request->input('upsert');

        if ($value === null) {
            return [false, null];
        }

        $asked = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;

        $refuse = fn (string $field, string $message) => [false, response()->json([
            'error' => 'Validation failed',
            'errors' => [$field => [$message]],
        ], 422)];

        if ($asked === null) {
            return $refuse('upsert', 'The upsert field must be true or false.');
        }

        if ($asked && $externalId === null) {
            return $refuse('external_id', 'An upsert needs an external_id: it is what the event is matched on.');
        }

        return [$asked, null];
    }

    /** The event a schedule owns under this id, if it has one. Compared exactly, letter case included. */
    public static function eventWithExternalId(int $roleId, string $externalId): ?Event
    {
        return Event::where('creator_role_id', $roleId)->where('external_id', $externalId)->first();
    }

    public static function externalIdConflict(?Event $holder)
    {
        return response()->json(array_filter([
            'error' => 'An event with this external_id already exists on this schedule.',
            'data' => $holder ? ['id' => UrlUtils::encodeId($holder->id)] : null,
        ]), 409);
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
    public static function takeExternalId(Request $request, Event $event)
    {
        if (! $request->has('external_id')) {
            return null;
        }

        [$externalId, $refusal] = self::externalIdFrom($request);
        if ($refusal) {
            return $refusal;
        }

        if ($externalId === $event->external_id) {
            return null;
        }

        $refuse = fn (string $message) => response()->json([
            'error' => 'Validation failed',
            'errors' => ['external_id' => [$message]],
        ], 422);

        if (! $event->creator_role_id) {
            return $refuse('This event has no owning schedule, so it cannot carry an external_id.');
        }

        // Owner or admin of it, on a plan that lets a team member act there (manageableRoles()).
        $runsTheOwner = auth()->user()->manageableRoles()->contains('id', (int) $event->creator_role_id);

        if (! $runsTheOwner) {
            return $refuse('Only an owner or admin of the schedule that owns this event can set its external_id.');
        }

        if ($externalId !== null) {
            $holder = self::eventWithExternalId($event->creator_role_id, $externalId);

            if ($holder && $holder->id !== $event->id) {
                return $refuse('The event '.UrlUtils::encodeId($holder->id).' on the same schedule already has this external_id.');
            }
        }

        $event->external_id = $externalId;

        return null;
    }
}
