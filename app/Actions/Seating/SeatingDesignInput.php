<?php

namespace App\Actions\Seating;

/** What the designer posts on Save. Null is something it did not send, which stays as it is. */
final readonly class SeatingDesignInput
{
    public function __construct(
        /** The whole drawing: what is not in it is taken off the plan. */
        public ?array $levels,
        /** The revision the drawing was made on. Null from a client that never read one. */
        public ?int $revision = null,
        /** The plan's new name. One date's copy has none of its own. */
        public ?string $name = null,
        /** The single-seat rule's three columns, or [] when they were not sent. */
        public array $rules = [],
    ) {}
}
