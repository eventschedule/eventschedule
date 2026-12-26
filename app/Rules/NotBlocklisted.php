<?php

namespace App\Rules;

use App\Services\Accounts\Blocklist;
use App\Services\Accounts\SpamWatch;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses an email address the operator's list refuses (/admin/blocked): the address itself, its
 * domain, and where an account is being MADE also the network address and the country the request
 * comes from.
 *
 * On the email field of every form that makes an account a person can sign in to, and with
 * `address: false` on the form that changes an account's address, where who is asking is
 * already known. On checkout and a registration only where "Create an account" is ticked, and
 * never on a newsletter form: the list is about accounts.
 *
 * On hosted it also refuses an address at a throwaway mail service (SpamWatch::throwawayDomain()):
 * the support and billing scams that were blocked in 2026-11 signed up with them, and nobody else
 * did. NoFakeEmail reads the same list for the forms that make no account.
 *
 * The sentence says which of the two it was. Whoever is refused finds that out by trying
 * anyway, and somebody who shares an office's address with a spammer should not be told their
 * email is the trouble.
 */
class NotBlocklisted implements ValidationRule
{
    public function __construct(private bool $address = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Something that is not text is another rule's to refuse.
        $entry = Blocklist::refusal(is_string($value) ? $value : null, $this->address ? request() : null);

        if ($entry) {
            $fail(self::sentence($entry->type));

            return;
        }

        if (config('app.hosted') && is_string($value) && SpamWatch::throwawayDomain($value)) {
            $fail(__('messages.email_not_permanent'));
        }
    }

    public static function sentence(string $type): string
    {
        // A country is said as the network: "right now" is true of an entry with an end too.
        return __(in_array($type, [Blocklist::IP, Blocklist::COUNTRY], true) ? 'messages.signup_refused_address' : 'messages.signup_refused_email');
    }
}
