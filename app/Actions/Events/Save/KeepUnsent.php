<?php

namespace App\Actions\Events\Save;

use App\Models\Event;
use App\Models\EventPart;
use App\Models\PromoCode;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Schedules\ListingTargets;
use App\Utils\UrlUtils;

/**
 * What a save keeps of the stored event when the door says which sections it did not send
 * (SaveEventInput::$keep, the API's update, S2.10). The save was written for a form that posts
 * every section, so a section that is absent there means "emptied"; this step runs first and lays
 * in what is stored for each section the door names, so the rest of the save reads it as sent:
 *
 * - `tickets`, `addons`, `event_parts`: each live stored row (tickets and add-ons only while the
 *   stored event sells tickets, as the API always did). A list that WAS sent has each row laid
 *   over the stored row its id names, before anything reads it (the pass checks included).
 * - `promo_codes`: every stored code as it is (the API has no field for them).
 * - `listing`, with `venue` and `members`: the event stays on its venue, its performers and the
 *   caller's curator schedules, each in the state it was in (keepAttachments()).
 *
 * Moved from App\Services\Events\Api\CarryOver, which did this at the API's door; keepAttachments()
 * is verbatim, and asks for the signed-in person as it did there.
 */
final class KeepUnsent
{
    public const SECTIONS = ['tickets', 'addons', 'event_parts', 'promo_codes', 'venue', 'members', 'listing'];

    /**
     * @param  list<string>  $keep
     * @param  ?User  $actor  who saves, for a save no request is signed in for (a job); the signed-in person otherwise
     * @return list<int> the schedules kept rather than named, whose answer the accept loop leaves alone
     */
    public static function apply(EventFields $fields, Event $event, ?Role $currentRole, array $keep, ?User $actor = null): array
    {
        foreach ([
            'tickets' => [fn () => $event->tickets, fn (Ticket $ticket) => StoredRows::ticket($ticket)],
            'addons' => [fn () => $event->addons, fn (Ticket $addon) => StoredRows::addon($addon)],
            'event_parts' => [fn () => $event->parts, fn (EventPart $part) => StoredRows::part($part)],
        ] as $list => [$stored, $asRow]) {
            if (is_array($fields->input($list))) {
                $fields->merge([$list => StoredRows::layOver($fields->input($list), $stored, $asRow)]);
            } elseif (in_array($list, $keep, true) && ($list === 'event_parts' || $event->tickets_enabled)) {
                $fields->merge([$list => $stored()->map($asRow)->all()]);
            }
        }

        if (in_array('promo_codes', $keep, true)) {
            $fields->merge(['promo_codes' => PromoCode::where('event_id', $event->id)->get()->map(fn (PromoCode $promo) => StoredRows::promo($promo))->all()]);
        }

        if ($currentRole && in_array('listing', $keep, true)) {
            return self::keepAttachments($fields, $event, $currentRole, ! in_array('venue', $keep, true), ! in_array('members', $keep, true), auth()->user() ?? $actor);
        }

        return [];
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
     * accepted it. This returns the schedules carried here, and the accept loop (SyncListings) leaves
     * their answer alone. The schedule the update runs through is not one of them: saving an
     * event from its own schedule has always accepted it there.
     *
     * A venue the caller NAMES is different. venue_submitted is the form's way of saying "the
     * venue field was on the page", and it is what takes the event off the venue it was at when
     * that one is not a schedule the caller can see (a venue typed into a form, which nobody
     * owns, is the usual kind): without it the event ended up at both.
     */
    /** @return list<int> */
    private static function keepAttachments(EventFields $fields, Event $event, Role $currentRole, bool $sentVenue, bool $sentMembers, ?User $actor): array
    {
        $listed = array_values((array) $fields->input('curators', []));
        $kept = [];

        if (! $currentRole->isVenue()) {
            if ($sentVenue) {
                $fields->merge(['venue_submitted' => 1]);
            } elseif ($venue = $event->venueAmong($event->roles->reject(fn (Role $role) => $role->is_deleted))) {
                $fields->merge(['venue_id' => UrlUtils::encodeId($venue->id)]);
                $kept[] = $venue->id;
            }
        } elseif (! $sentVenue && ($venue = $event->venueAmong($event->roles->reject(fn (Role $role) => $role->is_deleted)))
            && (int) $venue->id !== (int) $currentRole->id) {
            // Saved through the venue that created the event after it moved to another: the
            // event is not at this one, so the venue it is at is carried over like any other.
            $fields->merge(['venue_id' => UrlUtils::encodeId($venue->id)]);
            $kept[] = $venue->id;
        }

        if ($fields->input('venue_id')) {
            $listed[] = $fields->input('venue_id');
        }

        $members = (array) $fields->input('members', []);

        if (! $sentMembers) {
            foreach ($event->members() as $member) {
                $memberId = UrlUtils::encodeId($member->id);

                if ($member->is_deleted || $member->id === $currentRole->id || array_key_exists($memberId, $members)) {
                    continue;
                }

                $members[$memberId] = ['name' => $member->name];
                $kept[] = $member->id;
            }

            $fields->merge(['members' => $members]);
        }

        foreach (array_keys($members) as $memberId) {
            if ($memberId && ! str_starts_with((string) $memberId, 'new_')) {
                $listed[] = (string) $memberId;
            }
        }

        $visible = (new ListingTargets($actor))->availableEventSchedules()->pluck('id')->all();

        foreach ($event->roles as $role) {
            if (! $role->isCurator() || $role->id === $currentRole->id || ! in_array($role->id, $visible)) {
                continue;
            }

            $listed[] = UrlUtils::encodeId($role->id);
            $kept[] = $role->id;
        }

        $fields->merge([
            'curators' => array_values(array_unique($listed)),
        ]);

        return array_values(array_unique($kept));
    }
}
