<?php

namespace App\Actions\Newsletters;

use App\Models\NewsletterSegmentUser;

/** Changes an address of a manual segment, or the name beside it. */
final class UpdateSegmentAddress
{
    /** @return bool false when the segment already holds that address on another row */
    public function handle(NewsletterSegmentUser $row, string $email, string $name): bool
    {
        $email = strtolower(trim($email));

        if (NewsletterSegmentUser::where('newsletter_segment_id', $row->newsletter_segment_id)->where('email', $email)->whereKeyNot($row->id)->exists()) {
            return false;
        }

        $row->update([
            'email' => $email,
            'name' => $name,
            // Another address is another person: the old one's account is not theirs.
            'user_id' => NewsletterSegmentUser::accountIdsByEmail([$email])[$email] ?? null,
        ]);

        return true;
    }
}
