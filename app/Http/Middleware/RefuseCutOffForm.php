<?php

namespace App\Http\Middleware;

use App\Support\CutOffForm;
use Closure;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a posted form PHP cut off (App\Support\CutOffForm), before anything of it is saved.
 *
 * What did arrive is not kept for the page to draw again: a form drawn from half of what was typed
 * would remove the other half at its next save. The page to go back to still has all of it, and
 * resources/js/big-form.js asks before the form is sent at all.
 *
 * An address that takes no token of ours (every webhook) is let through: no person is there to take
 * rows out, and the sender would repeat the same request until it gave up.
 */
class RefuseCutOffForm
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! CutOffForm::happened() || $request->isMethodSafe() || $this->isSentByAnotherServer($request)) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            return response()->json(['error' => __('messages.form_cut_off')], 413);
        }

        abort(413, __('messages.form_cut_off'));
    }

    private function isSentByAnotherServer(Request $request): bool
    {
        return $request->is(array_map(fn ($path) => trim($path, '/'), app(ValidateCsrfToken::class)->getExcludedPaths()));
    }
}
