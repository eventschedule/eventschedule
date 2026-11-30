<?php

namespace App\Actions\Events\Save;

use App\Models\EventPart;
use App\Models\PromoCode;
use App\Models\Ticket;
use App\Utils\UrlUtils;
use Illuminate\Support\Collection;

/**
 * A stored ticket type, add-on or agenda part as the row the save needs to leave it exactly as it
 * is, and layOver(), which lays each row a save was sent over the stored row its id names, so a
 * row keeps every field it did not send (the owner's decision 1 on the SaveEvent input, 2026-11-30).
 *
 * The row shapes were the API's carry-over's, which did this at its own door until S2.10. The form
 * posts every field of every row, so for the form the merge changes nothing; a row with no id, or an
 * id that is not one of this event's live rows, is left as it was sent.
 */
final class StoredRows
{
    /**
     * A stored ticket type as the row the save needs to leave it exactly as it is.
     *
     * Every field the save writes has to be here. It reads an absent one as empty: Max Per
     * Order became unlimited and a pass became an ordinary ticket on any update that did not
     * mention tickets, because this row used to stop at the fields the API documents.
     */
    public static function ticket(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'type' => $ticket->type,
            'quantity' => $ticket->quantity,
            // Omitted, SaveEvent writes null - so a PATCH that only renames the event
            // would silently turn every allocated ticket into general admission while its
            // sold seats stayed bound to it.
            'seating_band' => $ticket->seating_band,
            'max_per_order' => $ticket->max_per_order,
            'price' => $ticket->price,
            'description' => $ticket->description,
            // The JSON string the form posts: the save json_decode()s it, and an array there
            // is a TypeError after the event row has already been written.
            'custom_fields' => $ticket->custom_fields ? json_encode($ticket->custom_fields) : null,
            'volume_discount' => $ticket->volume_discount,
            'sales_start_at' => $ticket->sales_start_at ? $ticket->sales_start_at->format('Y-m-d H:i:s') : null,
            'sales_end_at' => $ticket->sales_end_at ? $ticket->sales_end_at->format('Y-m-d H:i:s') : null,
            'is_pass' => (bool) $ticket->is_pass,
            'pass_usage_type' => $ticket->pass_usage_type,
            'pass_max_uses' => $ticket->pass_max_uses,
            'pass_valid_days' => $ticket->pass_valid_days,
            'pass_scope' => $ticket->pass_scope,
            // Encoded, both of them: the save decodes what the form sends.
            'pass_scope_group_id' => $ticket->pass_scope_group_id ? UrlUtils::encodeId($ticket->pass_scope_group_id) : null,
            'pass_event_ids' => array_map(fn ($id) => UrlUtils::encodeId($id), $ticket->pass_event_ids ?? []),
            'pass_allow_booking' => (bool) $ticket->pass_allow_booking,
            'pass_seats_per_occurrence' => $ticket->pass_seats_per_occurrence,
            'pass_cancel_cutoff_hours' => $ticket->pass_cancel_cutoff_hours,
            'pass_late_cancel_policy' => $ticket->pass_late_cancel_policy,
            'pass_admits_per_event' => $ticket->pass_admits_per_event,
        ];
    }

    /** The same for an add-on. Its picture is not in the row, so the save leaves it alone. */
    public static function addon(Ticket $addon): array
    {
        return [
            'id' => $addon->id,
            'type' => $addon->type,
            'quantity' => $addon->quantity,
            'max_per_order' => $addon->max_per_order,
            'price' => $addon->price,
            'description' => $addon->description,
            'url' => $addon->url,
        ];
    }

    public static function part(EventPart $part): array
    {
        return [
            'id' => $part->id,
            'name' => $part->name,
            'description' => $part->description,
            'start_time' => $part->start_time,
            'end_time' => $part->end_time,
        ];
    }

    /** A stored promo code as the row the save needs to leave it as it is. */
    public static function promo(PromoCode $promo): array
    {
        return [
            'id' => $promo->id,
            'code' => $promo->code,
            'type' => $promo->type,
            'value' => $promo->value,
            'max_uses' => $promo->max_uses,
            'expires_at' => $promo->expires_at?->format('Y-m-d H:i:s'),
            'is_active' => $promo->is_active,
            'ticket_ids' => $promo->ticket_ids,
        ];
    }

    /**
     * Each sent row whose id names one of $stored (looked up only when a row has an id) becomes
     * the stored row with the sent keys laid over it. Anything else is returned as it came.
     *
     * @param  callable(): Collection  $stored
     */
    public static function layOver(mixed $rows, callable $stored, callable $asRow): mixed
    {
        if (! is_array($rows)) {
            return $rows;
        }

        $live = null;
        foreach ($rows as $index => $row) {
            if (! is_array($row) || empty($row['id']) || ! is_scalar($row['id'])) {
                continue;
            }

            $live ??= $stored();
            $match = $live->firstWhere('id', $row['id']);
            if ($match) {
                $rows[$index] = array_merge($asRow($match), $row);
            }
        }

        return $rows;
    }
}
