<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Support\GuestLanguage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * A guest form is answered in the language of the page it was sent from: the one it posts (`lang`),
 * or the schedule's own. SetUserLanguage gives a POST no guest page's language, so a Hebrew page's
 * checkout was refused in English. Ahead of the form request, whose validation has words too. Also
 * on the pages a guest opens from elsewhere (gift cards), and with `signed_out` on those where
 * somebody signed in keeps the language of their account (carpool, which most use signed in).
 */
class AnswerInPageLanguage
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, ?string $whom = null): Response
    {
        if ($whom === 'signed_out' && $request->user()) {
            return $next($request);
        }

        $subdomain = $request->route('subdomain');
        $role = is_string($subdomain) ? Role::subdomain($subdomain)->first() : null;
        $language = $role ? GuestLanguage::of($request, $role) ?? $role->displayLanguageCode() : null;

        if (is_valid_language_code($language)) {
            App::setLocale($language);
        }

        return $next($request);
    }
}
