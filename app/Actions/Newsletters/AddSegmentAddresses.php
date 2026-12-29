<?php

namespace App\Actions\Newsletters;

use App\Models\NewsletterSegment;
use App\Models\NewsletterSegmentUser;
use App\Utils\TextUtils;

/**
 * Adds addresses to a manual segment, each once: typed one at a time, pasted, imported, or an account
 * the platform's admin picked.
 *
 * A manual segment is a list of addresses (NewsletterSegment::resolveManual()), so adding one creates
 * no account for that person and makes them nobody's follower: they never signed up for either. An
 * address that has an account is linked to it.
 */
final class AddSegmentAddresses
{
    /**
     * @param  iterable<array{email: string, name?: ?string}>  $entries  valid addresses, the first of two that are one is kept
     * @return int how many were added; the rest were there already
     */
    public function handle(NewsletterSegment $segment, iterable $entries): int
    {
        $rows = [];
        foreach ($entries as $entry) {
            $email = strtolower(trim($entry['email']));
            $rows[$email] ??= [
                'newsletter_segment_id' => $segment->id,
                'user_id' => null,
                'email' => $email,
                'name' => TextUtils::clamp($entry['name'] ?? null, 255),
                'created_at' => now(),
            ];
        }

        foreach (NewsletterSegmentUser::accountIdsByEmail(array_keys($rows)) as $email => $accountId) {
            if (isset($rows[$email])) {
                $rows[$email]['user_id'] = $accountId;
            }
        }

        $added = 0;
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            // The database says which are there already: two addresses may differ to PHP and be one
            // to its unique (segment, address), which takes "jose" and "josé" for the same.
            $added += NewsletterSegmentUser::query()->insertOrIgnore($chunk);
        }

        return $added;
    }
}
