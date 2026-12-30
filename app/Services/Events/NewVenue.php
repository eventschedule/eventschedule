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
        $venue = $this->at($details, $for);
        $venue->name = $details['name'] ?? null;
        $venue->name_en = $details['name_en'] ?? null;
        $venue->email = $details['email'] ?? null;
        $venue->phone = ($details['phone'] ?? null) ?: null;
        $venue->type = 'venue';
        // A place given by its address alone is named after it, and its address is made from that
        // name rather than from eight random letters, unless there was nothing to name it after.
        $named = trim((string) $venue->name) !== '' || trim((string) $venue->name_en) !== '' || $venue->nameFromAddress() !== null;
        $venue->fillNameFromAddress();
        $venue->subdomain = Subdomains::generateSubdomain($named ? $venue->name : null, $venue->name_en, shortest: false);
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

    /**
     * The same schedule with its address and nothing else, not saved: what make() starts from, and
     * what a save looks at to ask where that is before it writes anything (ResolveVenue::askAhead()).
     *
     * @param  array<string, ?string>  $details
     */
    public function at(array $details, ?Role $for): Role
    {
        $venue = new Role;
        foreach (Role::ADDRESS_PARTS as $part) {
            $venue->{$part} = $details[$part] ?? null;
        }
        $countryCode = ($details['country_code'] ?? null) ?: $for?->country_code;
        $venue->country_code = $countryCode ? strtolower($countryCode) : null;

        return $venue;
    }
}
