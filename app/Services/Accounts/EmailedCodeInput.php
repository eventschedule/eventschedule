<?php

namespace App\Services\Accounts;

/** An address signing in with the code that was mailed to it, and what an account made for it would be. */
final readonly class EmailedCodeInput
{
    /**
     * @param  string  $intent  why the account is made (users.signup_intent)
     * @param  string  $name  the account's, when there is none yet
     * @param  string|null  $timezone  of the page the visitor is on
     * @param  string|null  $language  of the page the visitor is on; the visit's when the app has no such one
     * @param  string|null  $ip  the visitor's own address (Blocklist::address()), never the edge's
     * @param  string|null  $homepage  the homepage it came from (users.hero_variant), for a form that stands on it
     */
    public function __construct(
        public string $email,
        public string $code,
        public string $intent,
        public string $name,
        public ?string $timezone,
        public ?string $language,
        public ?string $ip,
        public SignupArrival $arrival,
        public ?string $homepage = null,
    ) {}
}
