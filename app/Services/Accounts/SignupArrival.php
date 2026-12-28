<?php

namespace App\Services\Accounts;

/**
 * What a visitor brought to the account they are making: where they came from, the language of the
 * page they were on, and what they were on their way to do. App\Http\Sessions\SignupVisit reads it
 * off the session and the cookies, in that order, and forgets it once there is an account.
 */
final readonly class SignupArrival
{
    /**
     * @param  array<string, mixed>  $utm  the campaign tags, by their utm_* names
     * @param  string|null  $language  of the page, when it is one the app has
     * @param  string  $intent  why they are signing up (users.signup_intent)
     * @param  string|null  $arrivalIntent  what the sign-up link said they want (users.arrival_intent)
     * @param  array{pending_schedule_type: string|null, pending_schedule_name: string|null}  $pendingSchedule  picked before signing up
     * @param  string|null  $smsToken  from a text that said a schedule is waiting for their number
     */
    public function __construct(
        public array $utm = [],
        public ?string $referrerUrl = null,
        public ?string $landingPage = null,
        public ?string $language = null,
        public ?string $heroVariant = null,
        public ?string $referralCode = null,
        public string $intent = 'organizer',
        public ?string $arrivalIntent = null,
        public array $pendingSchedule = ['pending_schedule_type' => null, 'pending_schedule_name' => null],
        public bool $followConsentDismissed = false,
        public ?string $smsToken = null,
    ) {}

    /** The columns that say where an account came from. */
    public function attribution(): array
    {
        return [
            'utm_source' => $this->utm['utm_source'] ?? null,
            'utm_medium' => $this->utm['utm_medium'] ?? null,
            'utm_campaign' => $this->utm['utm_campaign'] ?? null,
            'utm_content' => $this->utm['utm_content'] ?? null,
            'utm_term' => $this->utm['utm_term'] ?? null,
            'referrer_url' => $this->referrerUrl,
            'landing_page' => $this->landingPage,
        ];
    }
}
