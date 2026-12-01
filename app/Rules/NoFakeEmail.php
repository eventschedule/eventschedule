<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class NoFakeEmail implements Rule
{
    /** One domain a line, matched as "@domain" anywhere in the address (passes()). */
    public const DOMAINS_FILE = 'data/fake-email-domains.txt';

    /** @var list<string>|null read once per process */
    private static ?array $fakeDomains = null;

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

        foreach (self::fakeDomains() as $domain) {
            if (strpos($value, "@$domain") !== false) {
                return false;
            }
        }

        return true;
    }

    /**
     * The disposable mail domains refused, in the file's order (until 2026-12 an array literal of
     * 3,631 lines here). SpamWatch's longer list (resources/data/disposable-email-domains.txt) is
     * a different rule: NotBlocklisted holds a new account on hosted to it.
     *
     * @return list<string>
     */
    public static function fakeDomains(): array
    {
        return self::$fakeDomains ??= file(resource_path(self::DOMAINS_FILE), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    }

    public function message()
    {
        // Shown on the sign-up page in the visitor's language; there is no translated
        // validation.php, so a literal here reached every locale in English.
        return __('messages.email_not_permanent');
    }
}
