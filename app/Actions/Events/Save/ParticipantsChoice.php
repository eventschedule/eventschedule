<?php

namespace App\Actions\Events\Save;

/**
 * The participants part of a SaveEventInput: the posted performer rows and the defaults a new
 * one is made with (its type, country and language). Read by ResolveParticipants.
 *
 * It answers what the request answered for these keys (the request's own magic read), and
 * fromRequest() takes each answer from the request itself.
 */
final readonly class ParticipantsChoice
{
    public function __construct(
        public mixed $members,
        public mixed $role_type,
        public mixed $country_code,
        public mixed $language_code,
    ) {}

    public static function fromRequest($request): self
    {
        return new self($request->members, $request->role_type, $request->country_code, $request->language_code);
    }
}
