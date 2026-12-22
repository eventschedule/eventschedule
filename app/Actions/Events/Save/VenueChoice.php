<?php

namespace App\Actions\Events\Save;

/**
 * The venue part of a SaveEventInput: what the event form or an importer said about the venue
 * (the picked venue's id, the venue fields, "the address fields were on the page", "I manage this
 * venue"). Read by ResolveVenue.
 *
 * It answers the questions the request answered, for these keys only, and answers them the way
 * the request did: a property per key (the request's own magic read), has() (the key was sent at
 * all), filled() (sent and not blank) and boolean(). fromFields() takes each answer from the
 * fields themselves (Save\EventFields, which answer as the request did), so building it changes nothing.
 */
final readonly class VenueChoice
{
    public const KEYS = [
        'venue_id', 'venue_name', 'venue_name_en', 'venue_email', 'venue_phone', 'venue_address1',
        'venue_address2', 'venue_city', 'venue_state', 'venue_postal_code', 'venue_country_code',
        'venue_language_code', 'venue_website', 'venue_details_editable', 'claim_venue_ownership',
    ];

    /**
     * The venue_* values are what the request answered for each key.
     *
     * @param  array<string, bool>  $sent  key => has()
     * @param  array<string, bool>  $filledIn  key => filled()
     * @param  array<string, bool>  $flags  key => boolean()
     */
    public function __construct(
        public mixed $venue_id,
        public mixed $venue_name,
        public mixed $venue_name_en,
        public mixed $venue_email,
        public mixed $venue_phone,
        public mixed $venue_address1,
        public mixed $venue_address2,
        public mixed $venue_city,
        public mixed $venue_state,
        public mixed $venue_postal_code,
        public mixed $venue_country_code,
        public mixed $venue_language_code,
        public mixed $venue_website,
        private array $sent = [],
        private array $filledIn = [],
        private array $flags = [],
        /** Whether a venue already here with the same name may stand in for the one described. */
        public bool $matchesExisting = true,
    ) {}

    public static function fromFields(EventFields $fields, bool $matchesExisting = true): self
    {
        $values = [];
        $sent = [];
        $filledIn = [];
        $flags = [];
        foreach (self::KEYS as $key) {
            $values[$key] = $fields->{$key};
            $sent[$key] = $fields->has($key);
            $filledIn[$key] = $fields->filled($key);
            $flags[$key] = $fields->boolean($key);
        }

        return new self(
            $values['venue_id'], $values['venue_name'], $values['venue_name_en'], $values['venue_email'],
            $values['venue_phone'], $values['venue_address1'], $values['venue_address2'], $values['venue_city'],
            $values['venue_state'], $values['venue_postal_code'], $values['venue_country_code'],
            $values['venue_language_code'], $values['venue_website'], $sent, $filledIn, $flags, $matchesExisting,
        );
    }

    public function has(string $key): bool
    {
        return $this->sent[$key] ?? false;
    }

    public function filled(string $key): bool
    {
        return $this->filledIn[$key] ?? false;
    }

    public function boolean(string $key): bool
    {
        return $this->flags[$key] ?? false;
    }
}
