<?php

namespace App\View\Newsletters;

use App\Models\NewsletterSegment;
use App\Models\Role;
use Illuminate\Support\Collection;

/** The segments the builder offers, each with how many people it reaches now. */
final class SegmentChoices
{
    /** A schedule's segments, or with no $role the platform's. */
    public static function of(?Role $role): Collection
    {
        $segments = $role
            ? NewsletterSegment::where('role_id', $role->id)->get()
            : NewsletterSegment::whereNull('role_id')->get();
        foreach ($segments as $segment) {
            $segment->recipient_count = $segment->recipientCount(); // @phpstan-ignore property.notFound (set on the row for the page, not a column)
        }

        return $segments;
    }
}
