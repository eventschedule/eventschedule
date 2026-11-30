<?php

namespace App\Actions\Events\Save;

/**
 * The participants part of a SaveEventInput: the posted performer rows and the defaults a new
 * one is made with (its type, country and language). Read by ResolveParticipants.
 *
 * It answers what the request answered for these keys (the request's own magic read), and
 * fromFields() takes each answer from the fields (Save\EventFields, which answer as the request did).
 */
final readonly class ParticipantsChoice
{
    public function __construct(
        public mixed $members,
        public mixed $role_type,
        public mixed $country_code,
        public mixed $language_code,
    ) {}

    public static function fromFields(EventFields $fields): self
    {
        return new self($fields->members, $fields->role_type, $fields->country_code, $fields->language_code);
    }
}
