<?php

namespace App\Actions\Participants;

use App\Models\ParticipantBooking;
use App\Models\ParticipantBookingItem;
use App\Models\Role;
use App\Services\Participants\ParticipantBookings;
use App\Services\Participants\ParticipantFiles;

/**
 * A link, a file or a photo put with a schedule's booking details, which are made with it if there
 * are none. What may be put there (the plan, the size, what the bytes are) is asked by the door.
 */
final class AddBookingItem
{
    /** A link or a file is the owners' and admins' alone until one of them shares it with viewers. */
    public function link(Role $schedule, ?Role $participant, ?ParticipantBooking $booking, string $label, string $url, int $position): ParticipantBookingItem
    {
        return $this->keep($schedule, $participant, $booking, [
            'kind' => ParticipantBookingItem::KIND_LINK,
            'label' => $label,
            'url' => $url,
            'viewers_can_see' => false,
            'position' => $position,
        ]);
    }

    /**
     * @param  string  $kind  a file, or a photo: that one has no label and every member sees it
     * @param  string  $source  where the upload lies now
     * @param  string  $extension  what its bytes are, never what its name says
     *
     * @throws \Throwable with nothing of it left on the disk
     */
    public function file(Role $schedule, ?Role $participant, ?ParticipantBooking $booking, string $kind, ?string $label, string $source, string $extension, string $name, int $size, int $position): ParticipantBookingItem
    {
        $photo = $kind === ParticipantBookingItem::KIND_PHOTO;
        $picture = in_array($extension, ['jpg', 'png', 'webp'], true);
        $path = $thumb = null;

        try {
            $path = ParticipantFiles::store($source, $extension);
            $dimensions = $picture ? ParticipantFiles::dimensions($source) : null;
            $thumb = $picture ? ParticipantFiles::thumbnail($source) : null;

            return $this->keep($schedule, $participant, $booking, [
                'kind' => $kind,
                'label' => $photo ? null : $label,
                'viewers_can_see' => $photo,
                'path' => $path,
                'thumb_path' => $thumb,
                'original_name' => mb_substr($name, 0, 255),
                'mime' => ParticipantFiles::mimeFor($extension),
                'size' => $size,
                'width' => $dimensions[0] ?? null,
                'height' => $dimensions[1] ?? null,
                'position' => $position,
            ]);
        } catch (\Throwable $e) {
            foreach (array_filter([$path, $thumb]) as $orphan) {
                ParticipantFiles::delete($orphan);
            }

            throw $e;
        }
    }

    /** @param  array<string, mixed>  $values */
    private function keep(Role $schedule, ?Role $participant, ?ParticipantBooking $booking, array $values): ParticipantBookingItem
    {
        $booking ??= ParticipantBookings::forParticipant($schedule, $participant);

        $item = new ParticipantBookingItem($values);
        $item->participant_booking_id = $booking->id;
        $item->save();

        return $item->setRelation('booking', $booking);
    }
}
