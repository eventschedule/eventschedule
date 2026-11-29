<?php

namespace App\Services\Events\Api;

use App\Models\Event;
use App\Models\EventPart;
use App\Models\Role;
use App\Models\Ticket;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

/**
 * What an API update carries over from the stored event so that saveEvent(), which was written
 * for a form that posts every section, does not read an absent section as emptied: the rows of
 * the ticket types, add-ons and agenda parts, and the venue, performers and curator schedules
 * the event is on. Moved verbatim out of Api\ApiEventController (docs/REFACTOR_PLAN.md, S1.4);
 * keepAttachments() reads auth()->user() as it did there.
 */
final class CarryOver
{
    /**
     * A stored ticket type as the row saveEvent() needs to leave it exactly as it is.
     *
     * Every field saveEvent() writes has to be here. It reads an absent one as empty: Max Per
     * Order became unlimited and a pass became an ordinary ticket on any update that did not
     * mention tickets, because this row used to stop at the fields the API documents.
     */
    public static function ticketRow(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'type' => $ticket->type,
            'quantity' => $ticket->quantity,
            // Omitted, EventRepo writes null - so a PATCH that only renames the event
            // would silently turn every allocated ticket into general admission while its
            // sold seats stayed bound to it.
            'seating_band' => $ticket->seating_band,
            'max_per_order' => $ticket->max_per_order,
            'price' => $ticket->price,
            'description' => $ticket->description,
            // The JSON string the form posts: saveEvent() json_decode()s it, and an array there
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
            // Encoded, both of them: saveEvent() decodes what the form sends.
            'pass_scope_group_id' => $ticket->pass_scope_group_id ? UrlUtils::encodeId($ticket->pass_scope_group_id) : null,
            'pass_event_ids' => array_map(fn ($id) => UrlUtils::encodeId($id), $ticket->pass_event_ids ?? []),
            'pass_allow_booking' => (bool) $ticket->pass_allow_booking,
            'pass_seats_per_occurrence' => $ticket->pass_seats_per_occurrence,
            'pass_cancel_cutoff_hours' => $ticket->pass_cancel_cutoff_hours,
            'pass_late_cancel_policy' => $ticket->pass_late_cancel_policy,
            'pass_admits_per_event' => $ticket->pass_admits_per_event,
        ];
    }

    /** The same for an add-on. Its picture is not in the row, so saveEvent() leaves it alone. */
    public static function addonRow(Ticket $addon): array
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

    public static function partRow(EventPart $part): array
    {
        return [
            'id' => $part->id,
            'name' => $part->name,
            'description' => $part->description,
            'start_time' => $part->start_time,
            'end_time' => $part->end_time,
        ];
    }

    /**
     * Keep the event on the venue, the performers and the schedules this request did not mention,
     * each in the state it was in.
     *
     * The event form posts all three on every save: the venue field, the participants, and the
     * "Also list on" boxes. saveEvent() then detaches whatever the saving user can see and the
     * request does not list. An API update that carried none of them took the event off its
     * venue, its other performers and the owner's own curator schedules, by renaming it.
     *
     * So this posts what is attached. Each venue and performer goes in curators[] as well as in
     * its own field, because without the form's venue_submitted / members_submitted markers
     * saveEvent() only keeps an attached schedule that curators[] names: naming the venue the
     * event already had used to detach it.
     *
     * Kept is not accepted. Every schedule saveEvent() is handed goes through its accept loop,
     * which answers for any schedule the caller manages, any nobody has claimed and any that
     * takes requests without approval, so carrying a venue that had turned the event down
     * accepted it. acceptance_kept_for names the schedules carried here, and saveEvent() leaves
     * their answer alone. The schedule the update runs through is not one of them: saving an
     * event from its own schedule has always accepted it there.
     *
     * A venue the caller NAMES is different. venue_submitted is the form's way of saying "the
     * venue field was on the page", and it is what takes the event off the venue it was at when
     * that one is not a schedule the caller can see (a venue typed into a form, which nobody
     * owns, is the usual kind): without it the event ended up at both.
     */
    public static function keepAttachments(Request $request, Event $event, Role $currentRole, bool $sentVenue, bool $sentMembers): void
    {
        $listed = array_values((array) $request->input('curators', []));
        $kept = [];

        if (! $currentRole->isVenue()) {
            if ($sentVenue) {
                $request->merge(['venue_submitted' => 1]);
            } elseif ($venue = $event->roles->first(fn (Role $role) => $role->isVenue() && ! $role->is_deleted)) {
                $request->merge(['venue_id' => UrlUtils::encodeId($venue->id)]);
                $kept[] = $venue->id;
            }
        }

        if ($request->input('venue_id')) {
            $listed[] = $request->input('venue_id');
        }

        $members = (array) $request->input('members', []);

        if (! $sentMembers) {
            foreach ($event->members() as $member) {
                $memberId = UrlUtils::encodeId($member->id);

                if ($member->is_deleted || $member->id === $currentRole->id || array_key_exists($memberId, $members)) {
                    continue;
                }

                $members[$memberId] = ['name' => $member->name];
                $kept[] = $member->id;
            }

            $request->merge(['members' => $members]);
        }

        foreach (array_keys($members) as $memberId) {
            if ($memberId && ! str_starts_with((string) $memberId, 'new_')) {
                $listed[] = (string) $memberId;
            }
        }

        $visible = auth()->user()->availableEventSchedules()->pluck('id')->all();

        foreach ($event->roles as $role) {
            if (! $role->isCurator() || $role->id === $currentRole->id || ! in_array($role->id, $visible)) {
                continue;
            }

            $listed[] = UrlUtils::encodeId($role->id);
            $kept[] = $role->id;
        }

        $request->merge([
            'curators' => array_values(array_unique($listed)),
            'acceptance_kept_for' => array_values(array_unique($kept)),
        ]);
    }
}
