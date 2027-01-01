<?php

namespace App\Services\Graphics;

/**
 * Which of a schedule's coming events are on its graphic, as chosen by hand on the page: all but
 * some, so that a new event comes on by itself; or some and no others, where "Add new events by
 * themselves" was switched off. Read by GraphicSettings::resolveLeftOut() and nowhere else.
 *
 * A chosen event that was deleted or has passed matches nothing and needs no tidying up; with
 * none of them left the graphic is empty, and the page says so, rather than fill itself up again.
 */
final class EventChoice
{
    /** @param  array<int, int>  $ids  the events left off, or with $only the ones that are on */
    public function __construct(public readonly array $ids = [], public readonly bool $only = false) {}

    /** Whether anything was chosen at all. */
    public function isMade(): bool
    {
        return $this->only || $this->ids !== [];
    }

    /** Keep a query on events to the choice: in the query, so the next ones take the places of those left off. */
    public function narrow(mixed $query): mixed
    {
        return match (true) {
            $this->only => $query->whereIn('events.id', $this->ids),
            $this->ids !== [] => $query->whereNotIn('events.id', $this->ids),
            default => $query,
        };
    }
}
