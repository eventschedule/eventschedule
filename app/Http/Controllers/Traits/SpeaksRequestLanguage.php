<?php

namespace App\Http\Controllers\Traits;

use App\Models\Role;
use Illuminate\Http\RedirectResponse;

trait SpeaksRequestLanguage
{
    /**
     * Draw a page a visitor sends a schedule something from in the language they asked for, the one
     * they were reading the schedule in, or the schedule's own; and remember it for an account they
     * may make there. A `?lang=` that is no language is dropped: the redirect to answer with.
     */
    private function speakRequestLanguage(Role $role, mixed $lang): ?RedirectResponse
    {
        // Store guest language for auth flow
        if (session()->has('translate')) {
            session()->put('guest_language', $role->translation_language_code);
        } elseif ($lang && is_valid_language_code($lang)) {
            session()->put('guest_language', $lang);
        } elseif (is_valid_language_code($role->language_code)) {
            session()->put('guest_language', $role->language_code);
        }

        if ($lang) {
            // Validate the language code before setting it
            if (is_valid_language_code($lang)) {
                app()->setLocale($lang);

                if ($lang == $role->translation_language_code && $lang != $role->language_code) {
                    session()->put('translate', true);
                } else {
                    session()->forget('translate');
                }
            } else {
                // If invalid language code, redirect to the same URL without the lang parameter
                return redirect(request()->url());
            }
        } elseif (session()->has('translate')) {
            app()->setLocale($role->translation_language_code);
        } else {
            // Validate the language code from database before setting it
            if (is_valid_language_code($role->language_code)) {
                app()->setLocale($role->language_code);
            }
        }

        return null;
    }
}
