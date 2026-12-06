<?php

namespace App\Http\Middleware;

use App\Services\Demo\DemoService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetUserLanguage
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $languageCode = Auth::user()->language_code;

            // For demo users, prioritize session-stored language
            if (DemoService::isDemoUser(Auth::user())) {
                $languageCode = $request->session()->get('demo_language', $languageCode);
            }

            // Validate the language code before setting it
            if (is_valid_language_code($languageCode)) {
                App::setLocale($languageCode);
            }
        } elseif ($request->isMethod('GET') && is_string($request->query('lang')) && is_valid_language_code($request->query('lang'))) {
            App::setLocale($request->query('lang'));
        } elseif (session()->has('guest_language') && is_valid_language_code(session('guest_language'))) {
            App::setLocale(session('guest_language'));
        }

        return $next($request);
    }
}
