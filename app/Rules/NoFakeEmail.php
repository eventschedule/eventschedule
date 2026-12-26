<?php

namespace App\Rules;

use App\Services\Accounts\SpamWatch;
use Illuminate\Contracts\Validation\Rule;

/**
 * Refuses an address at a throwaway mail service, and example.com. Which services those are is
 * SpamWatch's list (resources/data/disposable-email-domains.txt), the one list the app has: until
 * 2026-12 this rule kept a shorter one of its own, which had real mailbox providers on it.
 */
class NoFakeEmail implements Rule
{
    public function passes($attribute, $value)
    {
        // A query parameter or form field arrives as an array for `email[]=x`, and strpos() below
        // is a TypeError against that - an unauthenticated 500 on every endpoint carrying this
        // rule, which is 13 of them including registration, the API register, checkout and guest
        // submit. Rejecting rather than abstaining: a non-string is definitionally not a permanent
        // address, and this must not depend on a sibling `email` rule being present to catch it.
        // Same class as the is_valid_language_code() signature, which takes mixed for this reason.
        if (! is_string($value)) {
            return false;
        }

        if (strpos($value, '@example.com') !== false) {
            return false;
        }

        return ! SpamWatch::throwawayDomain($value);
    }

    public function message()
    {
        // Shown on the sign-up page in the visitor's language; there is no translated
        // validation.php, so a literal here reached every locale in English.
        return __('messages.email_not_permanent');
    }
}
