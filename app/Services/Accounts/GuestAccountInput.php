<?php

namespace App\Services\Accounts;

/**
 * The account a public form was asked to make beside what it is for, as it was typed and not yet
 * checked (GuestAccountService does), with what the visit carried and where it came from.
 */
final readonly class GuestAccountInput
{
    /** @param  string|null  $ip  the visitor's own address (Blocklist::address()), never the edge's */
    public function __construct(
        public mixed $name,
        public mixed $email,
        public mixed $password,
        public mixed $terms,
        public mixed $timezone,
        public mixed $verificationCode,
        public ?string $ip,
        public SignupArrival $arrival,
    ) {}

    /** The account's fields by the names the forms give them, for the rules and their messages. */
    public function fields(): array
    {
        return [
            'account_name' => $this->name,
            'account_email' => $this->email,
            'account_password' => $this->password,
            'terms' => $this->terms,
            'verification_code' => $this->verificationCode,
        ];
    }

    public function acceptedTerms(): bool
    {
        return filter_var($this->terms, FILTER_VALIDATE_BOOLEAN);
    }
}
