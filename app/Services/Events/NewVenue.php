<?php

namespace App\Services\Events;

use App\Models\Role;
use App\Services\Schedules\Subdomains;
use App\Utils\ColorUtils;

/**
 * Makes the venue schedule for a place no schedule stands for yet (docs/REFACTOR_PLAN.md S3.1, from
 * SaveEvent). The event save's venue step and a feed's venue lookup call it.
 */
final class NewVenue
{
    /**
     * A venue schedule for a place no schedule stands for yet: unclaimed, with the look every
     * new venue gets, in the country and language of the schedule it is made for.
     *
     * Only the row. Who follows it, and whether somebody claims it, is the caller's: saveEvent()
     * decides that from the request, and a feed (FeedVenueResolver) has its own answer.
     *
     * @param  array{name?: ?string, name_en?: ?string, email?: ?string, phone?: ?string, address1?: ?string, address2?: ?string, city?: ?string, state?: ?string, postal_code?: ?string, country_code?: ?string, language_code?: ?string, website?: ?string}  $details
     */
    public function make(array $details, ?Role $for, ?string $timezone): Role
    {
        $countryCode = ($details['country_code'] ?? null) ?: $for?->country_code;

        $venue = new Role;
        $venue->name = $details['name'] ?? null;
        $venue->name_en = $details['name_en'] ?? null;
        $venue->email = $details['email'] ?? null;
        $venue->phone = ($details['phone'] ?? null) ?: null;
        $venue->type = 'venue';
        $venue->address1 = $details['address1'] ?? null;
        $venue->address2 = $details['address2'] ?? null;
        $venue->city = $details['city'] ?? null;
        $venue->state = $details['state'] ?? null;
        $venue->postal_code = $details['postal_code'] ?? null;
        // A place given by its address alone is named after it, and its address is made from that
        // name rather than from eight random letters, unless there was nothing to name it after.
        $named = trim((string) $venue->name) !== '' || trim((string) $venue->name_en) !== '' || $venue->nameFromAddress() !== null;
        $venue->fillNameFromAddress();
        $venue->subdomain = Subdomains::generateSubdomain($named ? $venue->name : null, $venue->name_en, shortest: false);
        $venue->country_code = $countryCode ? strtolower($countryCode) : null;
        $venue->language_code = ($details['language_code'] ?? null) ?: $for?->language_code;
        $venue->timezone = $timezone;
        $venue->website = $details['website'] ?? null;
        $venue->background_colors = ColorUtils::randomGradient();
        $venue->background_rotation = rand(0, 359);
        $venue->font_color = '#ffffff';
        $venue->save();
        $venue->refresh();

        return $venue;
    }
}
