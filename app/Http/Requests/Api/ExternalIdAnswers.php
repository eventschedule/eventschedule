<?php

namespace App\Http\Requests\Api;

use App\Models\Event;
use App\Services\Events\Api\ExternalIdRefused;
use App\Utils\UrlUtils;
use Illuminate\Http\JsonResponse;

/** The API's words for what ExternalIds says of an external_id. */
final class ExternalIdAnswers
{
    public static function refused(ExternalIdRefused $refused): JsonResponse
    {
        [$field, $message] = match ($refused->code) {
            ExternalIdRefused::NOT_TEXT => ['external_id', 'The external_id must be text of at most 255 characters.'],
            ExternalIdRefused::UPSERT_NOT_A_CHOICE => ['upsert', 'The upsert field must be true or false.'],
            ExternalIdRefused::UPSERT_WITHOUT_ID => ['external_id', 'An upsert needs an external_id: it is what the event is matched on.'],
            ExternalIdRefused::NO_OWNER => ['external_id', 'This event has no owning schedule, so it cannot carry an external_id.'],
            ExternalIdRefused::NOT_THE_OWNERS => ['external_id', 'Only an owner or admin of the schedule that owns this event can set its external_id.'],
            ExternalIdRefused::TAKEN => ['external_id', 'The event '.UrlUtils::encodeId($refused->holderId).' on the same schedule already has this external_id.'],
        };

        return response()->json([
            'error' => 'Validation failed',
            'errors' => [$field => [$message]],
        ], 422);
    }

    /** A create whose id the schedule already has an event for: which one, while it is still there. */
    public static function conflict(?Event $holder): JsonResponse
    {
        return response()->json(array_filter([
            'error' => 'An event with this external_id already exists on this schedule.',
            'data' => $holder ? ['id' => UrlUtils::encodeId($holder->id)] : null,
        ]), 409);
    }
}
