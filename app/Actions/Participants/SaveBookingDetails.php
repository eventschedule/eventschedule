<?php

namespace App\Actions\Participants;

use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingContact;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

/**
 * The text of a schedule's booking details about somebody on its events: the promo text, the notes
 * and the contacts. Somebody with no details yet gets them now, with what was typed and nothing
 * else (the first contact the page suggested was on it, and is in what it sent).
 */
final class SaveBookingDetails
{
    private const CONTACT_FIELDS = ['label', 'name', 'organisation', 'email_address', 'phone', 'website'];

    /**
     * @param  Role|null  $participant  null for a booking made by name
     * @param  ParticipantBooking|null  $booking  null when there is none yet; then there is a participant
     * @param  array<array<string, mixed>>|null  $contacts  the whole list as the page showed it; null
     *                                                      when it sent none, which is not an empty list
     */
    public function handle(Role $schedule, ?Role $participant, ?ParticipantBooking $booking, ?string $promoText, ?string $notes, ?array $contacts): ParticipantBooking
    {
        return DB::transaction(function () use ($schedule, $participant, $booking, $promoText, $notes, $contacts): ParticipantBooking {
            $booking = $this->locked($schedule, $participant, $booking);

            if ($participant) {
                $booking->name = mb_substr((string) $participant->name, 0, 255);
            }
            $booking->promo_text = self::text($promoText);
            $booking->notes = self::text($notes);
            $booking->save();

            if ($contacts !== null) {
                $this->replaceContacts($booking, $contacts);
            }

            return $booking;
        });
    }

    /**
     * The row to write, one save at a time: two first saves at once each found none, and the one
     * that came second was told that it could not be saved.
     */
    private function locked(Role $schedule, ?Role $participant, ?ParticipantBooking $booking): ParticipantBooking
    {
        // The schedule's row, because there may be none of its own to lock yet.
        Role::whereKey($schedule->id)->lockForUpdate()->value('id');

        $stored = $participant
            ? ParticipantBooking::where('role_id', $schedule->id)->where('participant_id', $participant->id)->lockForUpdate()->first()
            : ParticipantBooking::whereKey($booking->id)->lockForUpdate()->first();
        if ($stored) {
            return $stored;
        }

        // None yet, or somebody cleared it while this was being typed: what was typed is kept.
        $new = new ParticipantBooking;
        $new->role_id = $schedule->id;
        $new->participant_id = $participant?->id;
        $new->name = $booking?->name;

        return $new;
    }

    /** @param  array<array<string, mixed>>  $rows */
    private function replaceContacts(ParticipantBooking $booking, array $rows): void
    {
        $booking->contacts()->delete();

        $position = 0;
        foreach ($rows as $row) {
            $values = array_map(self::text(...), array_intersect_key($row, array_flip(self::CONTACT_FIELDS)));
            if (! array_filter($values)) {
                continue;
            }

            $contact = new ParticipantBookingContact($values);
            $contact->participant_booking_id = $booking->id;
            $contact->position = $position++;
            $contact->save();
        }
    }

    private static function text(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
