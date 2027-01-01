<?php

namespace App\Http\Controllers\Traits;

use App\Models\Role;

/**
 * A page opened by the secret link in a guest's mail (a booking, a gift card, feedback) is drawn in
 * the language they booked or bought in, else the schedule's. The address names no schedule, so
 * AnswerInPageLanguage cannot do it: until 2027-01 such a page was in the install's language, or in
 * that of whichever schedule the browser had read last. ?lang= is the page's own language switch,
 * and somebody signed in keeps the language of their account, as on the ticket page.
 */
trait SpeaksGuestsLanguage
{
    protected function speakGuestsLanguage(?string $readIn, ?Role $role): void
    {
        if (auth()->check()) {
            return;
        }

        $asked = request()->query('lang');
        $language = is_valid_language_code($asked) ? $asked : ($readIn ?? $role?->displayLanguageCode());

        if (is_valid_language_code($language)) {
            app()->setLocale($language);
        }
    }
}
