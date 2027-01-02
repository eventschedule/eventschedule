<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Mail\InstallMail;
use Closure;
use Illuminate\Http\Request;

/**
 * An account whose address is not confirmed is asked to open the link it was mailed. Appended to the
 * whole web group and named `verified` (bootstrap/app.php), so both ask the same question.
 */
class EnsureEmailIsVerified
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && self::mustConfirm($request->user()) && ! $this->isVerificationRoute($request)) {
            return redirect(app_url(route('verification.notice', [], false)));
        }

        return $next($request);
    }

    /**
     * Off hosted a site that sends no mail shuts nobody out (the link could not reach them), nor does
     * any shut out whoever runs it, who is the one that can put a mistyped address right. The address
     * stays unconfirmed, so what waits for its owner (AccountClaims) is still not handed over.
     */
    public static function mustConfirm(User $user): bool
    {
        if ($user->hasVerifiedEmail()) {
            return false;
        }

        return config('app.hosted') || (InstallMail::sends() && ! $user->isAdmin());
    }

    protected function isVerificationRoute($request)
    {
        return $request->routeIs('verification.notice')
            || $request->routeIs('verification.verify')
            || $request->routeIs('verification.send')
            // The page of a request sent from the homepage, where a code proves the address.
            || $request->routeIs('setup.*')
            || $request->routeIs('logout');
    }
}
