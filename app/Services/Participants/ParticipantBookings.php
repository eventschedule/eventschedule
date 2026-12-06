<?php

namespace App\Services\Participants;

use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Services\Admin\AuditService;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Making, linking and merging booking details. A booking belongs to the pair (schedule,
 * participant) and never writes the participant's own row: see the migration's docblock.
 */
class ParticipantBookings
{
    /** The key prefix a booking picked in the event form's participant picker is posted under. */
    public const PICKER_KEY_PREFIX = 'new_b';

    /** This schedule's booking for this participant, made (with the first contact) if none. */
    public static function forParticipant(Role $role, Role $participant): ParticipantBooking
    {
        $booking = ParticipantBooking::where('role_id', $role->id)->where('participant_id', $participant->id)->first();
        if ($booking) {
            return $booking;
        }

        $booking = new ParticipantBooking;
        $booking->role_id = $role->id;
        $booking->participant_id = $participant->id;
        $booking->name = mb_substr((string) $participant->name, 0, 255);

        try {
            DB::transaction(function () use ($booking, $participant) {
                $booking->save();
                self::prefillContact($booking, $participant);
            });
        } catch (QueryException $e) {
            // Another request made it first (the unique key on the pair).
            $existing = ParticipantBooking::where('role_id', $role->id)->where('participant_id', $participant->id)->first();
            if (! $existing) {
                throw $e;
            }

            return $existing;
        }

        return $booking;
    }

    /** Booking details for someone not on an event yet: no participant, no public page. */
    public static function createByName(Role $role, string $name): ParticipantBooking
    {
        $booking = new ParticipantBooking;
        $booking->role_id = $role->id;
        $booking->participant_id = null;
        $booking->name = mb_substr(trim($name), 0, 255);
        $booking->save();

        return $booking;
    }

    /**
     * The first contact, from what the participant's public page SHOWS, and nothing else: on a
     * placeholder roles.email is the claim address any schedule may have typed, and a claimed
     * schedule's address is private unless its owner shows it.
     */
    public static function prefillContact(ParticipantBooking $booking, Role $participant): void
    {
        $email = $participant->show_email ? trim((string) $participant->email) : '';
        $phone = $participant->showsPhone() ? trim((string) $participant->phone) : '';

        if ($email === '' && $phone === '') {
            return;
        }

        $contact = new ParticipantBookingContact;
        $contact->participant_booking_id = $booking->id;
        $contact->label = __('messages.participant_booking_label_booking_contact');
        $contact->name = mb_substr((string) $participant->name, 0, 255);
        $contact->email_address = $email !== '' ? mb_substr($email, 0, 255) : null;
        $contact->phone = $phone !== '' ? mb_substr($phone, 0, 100) : null;
        $contact->save();
    }

    /**
     * Whether nobody runs this participant: the predicate for anything decided by name. Both
     * halves, never ! isClaimed() alone (CLAUDE.md: "Nobody runs this schedule").
     */
    public static function nobodyRuns(Role $participant): bool
    {
        return ! $participant->isClaimed() && ! $participant->hasRealOwner();
    }

    /**
     * After an event form save: link the bookings picked in the participant picker to the
     * schedules their rows became. A key names a booking of THIS schedule with no participant, or
     * it is ignored: the post is the browser's, and the id in it anyone's.
     *
     * @param  array<string, int>  $keyMap  SaveEventOutcome::$memberKeyMap
     * @return string[] the names of picked bookings that stayed unlinked, because the schedule
     *                  their row became already has booking details here
     */
    public static function linkPicked(Role $role, array $keyMap): array
    {
        $kept = [];
        foreach ($keyMap as $key => $participantId) {
            if (! str_starts_with($key, self::PICKER_KEY_PREFIX)) {
                continue;
            }

            $bookingId = UrlUtils::decodeId(substr($key, strlen(self::PICKER_KEY_PREFIX)));
            if (! $bookingId || ! $participantId || $participantId === $role->id) {
                continue;
            }

            if (! self::link($role, (int) $bookingId, (int) $participantId)) {
                $name = ParticipantBooking::where('role_id', $role->id)->where('id', $bookingId)->whereNull('participant_id')->value('name');
                if ($name !== null) {
                    $kept[] = $name;
                }
            }
        }

        return $kept;
    }

    /**
     * After an event form save: a participant just put on one of this schedule's events, whom
     * nobody runs and who has no booking here, takes the one unlinked booking of the same name.
     * Two such bookings, or a schedule somebody runs (a stranger's band may share the name), and
     * nothing is linked. Only from the event form, never inside saveEvent(), which also serves
     * guest submissions, feeds, imports and the API.
     *
     * @param  int[]  $attachedIds  the talent schedules on the event now and not before the save
     */
    public static function linkByName(Role $role, array $attachedIds): void
    {
        $attachedIds = array_values(array_diff(array_unique(array_map('intval', $attachedIds)), [$role->id]));
        if ($attachedIds === []) {
            return;
        }

        $unlinked = ParticipantBooking::where('role_id', $role->id)->whereNull('participant_id')->whereNotNull('name_normalized')
            ->get(['id', 'name_normalized']);
        if ($unlinked->isEmpty()) {
            return;
        }

        $byName = $unlinked->groupBy('name_normalized');
        $booked = ParticipantBooking::where('role_id', $role->id)->whereIn('participant_id', $attachedIds)->pluck('participant_id')->all();

        $participants = Role::whereIn('id', array_diff($attachedIds, $booked))
            ->where('type', 'talent')
            ->where('is_deleted', false)
            ->get(['id', 'name', 'user_id', 'email_verified_at', 'phone_verified_at']);

        foreach ($participants as $participant) {
            $key = ParticipantBooking::normalizeName($participant->name);
            $matches = $key !== null ? ($byName[$key] ?? collect()) : collect();
            if ($matches->count() !== 1 || ! self::nobodyRuns($participant)) {
                continue;
            }

            self::link($role, (int) $matches->first()->id, (int) $participant->id);
        }
    }

    /**
     * Point an unlinked booking of this schedule at a participant. Race-safe: written only while
     * it is still unlinked, and the unique key on the pair is what keeps a second booking of the
     * same participant from being made; that collision leaves the booking as it was.
     */
    public static function link(Role $role, int $bookingId, int $participantId): bool
    {
        $participant = Role::where('id', $participantId)->where('type', 'talent')->first(['id', 'name']);
        if (! $participant || $participant->id === $role->id) {
            return false;
        }

        try {
            $updated = DB::table('participant_bookings')
                ->where('id', $bookingId)
                ->where('role_id', $role->id)
                ->whereNull('participant_id')
                ->update(['participant_id' => $participant->id, 'updated_at' => now()]);
        } catch (QueryException $e) {
            if (self::isDuplicateKey($e)) {
                return false;
            }
            throw $e;
        }

        return $updated === 1;
    }

    /** Back to "not on an event yet"; everything on the booking stays. */
    public static function unlink(ParticipantBooking $booking): void
    {
        if ($booking->participant_id) {
            $booking->name = mb_substr((string) ($booking->participant?->name ?: $booking->name), 0, 255);
            $booking->participant_id = null;
            $booking->save();
        }
    }

    /**
     * A schedule merged into another (App\Actions\Schedules\MergeSchedule), on both sides: the
     * source's bookings ABOUT it follow it to the target, and the bookings it KEPT (as the
     * schedule whose record they are) follow it too. Where the target already has that pair, the
     * two are folded into the target's: empty fields filled, notes appended, contacts and items
     * moved. Rows move; no file is touched.
     */
    public static function mergeSchedules(int $sourceId, int $targetId): void
    {
        if ($sourceId === $targetId) {
            return;
        }

        foreach (ParticipantBooking::where('participant_id', $sourceId)->get() as $booking) {
            $existing = ParticipantBooking::where('role_id', $booking->role_id)->where('participant_id', $targetId)->first();
            if ($existing) {
                self::fold($booking, $existing);
            } elseif ($booking->role_id === $targetId) {
                // The target's own booking about the source: a schedule has none about itself.
                self::forget($booking, $targetId);
            } else {
                $booking->participant_id = $targetId;
                $booking->save();
            }
        }

        foreach (ParticipantBooking::where('role_id', $sourceId)->get() as $booking) {
            $existing = $booking->participant_id
                ? ParticipantBooking::where('role_id', $targetId)->where('participant_id', $booking->participant_id)->first()
                : null;
            if ($existing) {
                self::fold($booking, $existing);
            } elseif ($booking->participant_id === $targetId) {
                self::forget($booking, $targetId);
            } else {
                DB::table('participant_bookings')->where('id', $booking->id)->update(['role_id' => $targetId]);
            }
        }
    }

    /** Fold $from into $into and delete $from. */
    private static function fold(ParticipantBooking $from, ParticipantBooking $into): void
    {
        foreach (['promo_text'] as $field) {
            if (trim((string) $into->{$field}) === '' && trim((string) $from->{$field}) !== '') {
                $into->{$field} = $from->{$field};
            }
        }

        $notes = trim((string) $from->notes);
        if ($notes !== '') {
            $into->notes = trim((string) $into->notes) === '' ? $notes : trim((string) $into->notes)."\n\n".$notes;
        }
        $into->save();

        ParticipantBookingContact::where('participant_booking_id', $from->id)->update(['participant_booking_id' => $into->id]);
        ParticipantBookingItem::where('participant_booking_id', $from->id)->update(['participant_booking_id' => $into->id]);

        $from->delete();
    }

    /**
     * A booking that has nowhere to go: its rows and its files. $mergedInto names the schedule a
     * merge folded it into (it would have been a schedule's booking about itself), which leaves
     * a trail on that schedule's audit log, since nobody pressed anything.
     */
    public static function forget(ParticipantBooking $booking, ?int $mergedInto = null): void
    {
        $items = $booking->items()->get(['id', 'path', 'thumb_path']);
        $name = $booking->name;
        $booking->delete();
        DB::afterCommit(fn () => ParticipantFiles::deleteItems($items));

        if ($mergedInto) {
            AuditService::log(AuditService::PARTICIPANT_BOOKING_CLEAR, auth()->id(), 'Role', $mergedInto, null, null, $name);
        }
    }

    private static function isDuplicateKey(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
