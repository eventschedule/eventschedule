<?php

namespace App\Services\Events\Api;

use App\Actions\Events\Save\StoredRows;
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
    /** Moved to App\Actions\Events\Save\StoredRows::ticket() (S2.7(b) decision 1); goes with S2.10. */
    public static function ticketRow(Ticket $ticket): array
    {
        return StoredRows::ticket($ticket);
    }

    public static function addonRow(Ticket $addon): array
    {
        return StoredRows::addon($addon);
    }

    public static function partRow(EventPart $part): array
    {
        return StoredRows::part($part);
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
