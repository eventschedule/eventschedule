<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * How many schedule, event and blog pages one address may open in a minute.
 *
 * On 2026-12-28 a scraper asked for 1,040 event pages in three minutes, each under another browser's
 * name, and for five minutes most visitors of every schedule were answered with a 504: the web
 * server draws eight pages at a time. This answers before the session and the page are touched.
 *
 * Off unless `app.guest_pages_per_minute` is set (the nexus has it by default), and only for a
 * request that carries App Platform's own `do-connecting-ip`: anywhere else the address may be a
 * proxy's, shared by every visitor, and a limit on it would shut out all of them.
 */
class LimitGuestPages
{
    private const ROUTES = ['role.view_guest', 'event.view_guest', 'event.view_guest_with_id', 'event.view_guest_full', 'blog.*'];

    /** Search engines read many pages from few addresses, and a refusal costs the schedules their place. */
    private const SEARCH_ENGINES = '/googlebot|google-inspectiontool|bingbot|duckduckbot|applebot|yandexbot|baiduspider|slurp/i';

    private const SEARCH_ENGINE_SHARE = 5;

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $limit = (int) config('app.guest_pages_per_minute');
        $address = $limit > 0 ? $this->address($request) : null;

        if ($address === null || ! $request->isMethodSafe() || ! $request->routeIs(...self::ROUTES)) {
            return $next($request);
        }

        if (preg_match(self::SEARCH_ENGINES, (string) $request->userAgent()) === 1) {
            $limit *= self::SEARCH_ENGINE_SHARE;
        }

        $opened = $this->count($address);

        if ($opened <= $limit) {
            return $next($request);
        }

        // Once for an address in a minute, and never the address: what it called itself is enough to
        // tell one busy reader from a scraper.
        if ($opened === $limit + 1) {
            Log::warning('Guest page limit reached', ['limit' => $limit, 'agent' => mb_substr((string) $request->userAgent(), 0, 200)]);
        }

        return $this->refusal($request);
    }

    /** Who is asking, as a hash that changes by the day, or null when that cannot be known. */
    private function address(Request $request): ?string
    {
        $ip = trim((string) $request->header('do-connecting-ip'));

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        // One home or server has a whole /64 of IPv6 to choose from.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $ip = bin2hex(substr((string) inet_pton($ip), 0, 8));
        }

        return hash_hmac('sha256', $ip.'|'.gmdate('Y-m-d'), (string) config('app.key'));
    }

    /** The pages this address has opened in this minute, this one included. A cache that fails refuses nobody. */
    private function count(string $address): int
    {
        $key = 'guest-pages|'.$address.'|'.intdiv(now()->getTimestamp(), 60);

        try {
            return Cache::add($key, 1, 120) ? 1 : (int) Cache::increment($key);
        } catch (Throwable $e) {
            report($e);

            return 1;
        }
    }

    private function refusal(Request $request): Response
    {
        $asked = $request->query('lang');
        App::setLocale(is_valid_language_code($asked) ? $asked : (string) $request->getPreferredLanguage(array_keys(config('app.supported_languages'))));

        return response()->view('errors.too-many-pages', [], 429, [
            'Retry-After' => (string) (60 - now()->getTimestamp() % 60),
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
