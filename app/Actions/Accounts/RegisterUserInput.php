<?php

namespace App\Actions\Accounts;

use App\Services\Accounts\SignupArrival;

/** A sign-up whose form (and, on hosted, whose emailed code) RegisteredUserController has checked. */
final readonly class RegisterUserInput
{
    /**
     * @param  mixed  $timezone  as the browser reported it, unchecked
     * @param  bool  $acceptedTerms  recorded on hosted only
     * @param  bool  $noProductUpdates  the box ticked on this submit; step one's answer is kept against the address
     * @param  string|null  $smsToken  the form's own copy, read before the visit's
     * @param  string|null  $ip  the visitor's own address (Blocklist::address()), never the edge's
     */
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
        public ?string $languageCode,
        public mixed $timezone,
        public bool $acceptedTerms,
        public bool $noProductUpdates,
        public ?string $smsToken,
        public ?string $ip,
        public SignupArrival $arrival,
    ) {}
}
