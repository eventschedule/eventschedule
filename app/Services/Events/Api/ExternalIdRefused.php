<?php

namespace App\Services\Events\Api;

/** Why an external_id, or the upsert that needs one, is not taken. ExternalIdAnswers words it for the API. */
final readonly class ExternalIdRefused
{
    /** not text of at most ExternalIds::MAX_LENGTH characters */
    public const NOT_TEXT = 'not_text';

    /** `upsert` is something else than true or false */
    public const UPSERT_NOT_A_CHOICE = 'upsert_not_a_choice';

    /** an upsert with no external_id to match on */
    public const UPSERT_WITHOUT_ID = 'upsert_without_id';

    /** the event belongs to no schedule, and the id is kept per schedule */
    public const NO_OWNER = 'no_owner';

    /** the caller does not run the schedule the event belongs to */
    public const NOT_THE_OWNERS = 'not_the_owners';

    /** another event of that schedule has it ($holderId) */
    public const TAKEN = 'taken';

    public function __construct(
        /** @var self::* */
        public string $code,
        public ?int $holderId = null,
    ) {}
}
