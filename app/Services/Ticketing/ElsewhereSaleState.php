<?php

namespace App\Services\Ticketing;

use App\Models\Event;
use Illuminate\Validation\Rule;

/**
 * The ticket status an organizer sets for an event sold on another site ("Tickets elsewhere"):
 * On sale, Not on sale yet or Sold out. The app cannot see the other site, so the organizer says
 * it, and the card, the labels and the "tickets are on sale" mail follow from it.
 *
 * Stored in `events.external_sale_state`: null is On sale (the default, and every event from
 * before the column), 'not_started' or 'sold_out'. It means something only while the event is
 * in Tickets elsewhere mode (EventSelling::soldElsewhere()); a save in any other mode clears it
 * (settle()). What it says is read through EventSelling::elsewhereSaleState().
 */
final class ElsewhereSaleState
{
    public const ON_SALE = 'on_sale';

    public const NOT_STARTED = 'not_started';

    public const SOLD_OUT = 'sold_out';

    /** The values the column holds; On sale is null. */
    public const STORED = [self::NOT_STARTED, self::SOLD_OUT];

    /** The rule on every door that takes it (the event form, the API's create and update). */
    public static function rules(): array
    {
        return ['external_sale_state' => ['nullable', 'string', Rule::in(self::STORED)]];
    }

    /**
     * Keeps the column one of its two values, or null: On sale, a value nobody knows, and any
     * event not sold elsewhere (Sell tickets, Free registration, Not needed, a preset applied).
     */
    public static function settle(Event $event): void
    {
        $state = $event->getAttributes()['external_sale_state'] ?? null;
        if ($state === null) {
            return;
        }

        if (! in_array($state, self::STORED, true) || ! (new EventSelling($event))->soldElsewhere()) {
            $event->external_sale_state = null;
        }
    }

    /**
     * What an import read off a source (a page's offer `availability`, or the AI's ticket_status),
     * as the column stores it: null for on sale or not said.
     */
    public static function fromSource(mixed $said): ?string
    {
        $said = strtolower(trim((string) $said));
        $said = preg_replace('#^https?://schema\.org/#', '', $said);

        return match (true) {
            in_array($said, ['sold_out', 'soldout', 'sold out'], true) => self::SOLD_OUT,
            in_array($said, ['not_started', 'not started', 'preorder', 'presale', 'pre_sale', 'pre-sale'], true) => self::NOT_STARTED,
            default => null,
        };
    }
}
