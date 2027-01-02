<?php

namespace App\Actions\Setups;

use App\Models\User;
use App\Services\Accounts\SignupArrival;

/** A press on Start: the code from the mail, or whoever is signed in, and what they added meanwhile. */
final readonly class ConfirmSetupInput
{
    /** @param  list<string>  $more  what they added on the page that asks for the code */
    public function __construct(
        public string $code,
        public array $more,
        public ?User $by,
        public ?string $ip,
        public SignupArrival $arrival,
    ) {}
}
