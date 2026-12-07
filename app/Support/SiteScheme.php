<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Whether the install's links are https, where its APP_URL does not say so.
 *
 * An https APP_URL settles it. An http:// one does not mean the site is plain http: the setup wizard
 * writes it behind a proxy the install does not trust, and a certificate added later leaves it there.
 * Until v1.0.154 https was forced wherever APP_ENV is not local, which is what such a site lived on,
 * and which left one that really is plain http (a NAS, a LAN address) without its styles. So a visit
 * is answered in the scheme it came in over, and what has no visit to go by (the mail, unsubscribe
 * links and webhook addresses cron builds) goes by the one an admin was last seen on (remember()), or,
 * before one has been seen, is https as it always was.
 */
final class SiteScheme
{
    /** The scheme and host an admin was last seen on ("https://events.example.com"). */
    public const SETTING = 'site_scheme';

    /** Addresses another server calls, whose answer is no page and whose work sends mail. */
    private const MACHINE_PATHS = ['translate_data', 'release_tickets', 'stripe/*webhook', 'payments/*/webhook*', 'invoiceninja/*webhook/*'];

    /** @param  bool  $console  a command, where the request is made up from APP_URL */
    public static function isHttps(Request $request, bool $console): bool
    {
        if (config('app.env') === 'local') {
            return false;
        }

        return self::named()
            || self::visitedOverHttps($request)
            || (self::remembered() ?? ($console || $request->is(...self::MACHINE_PATHS)));
    }

    /**
     * Keep the scheme an admin's page came in over. An admin's alone, so nobody else's headers decide
     * a link in somebody's mail, and only at APP_URL's own host, which is where those links lead.
     */
    public static function remember(Request $request, ?User $viewer): void
    {
        if (config('app.env') === 'local' || self::named() || ! $viewer?->isAdmin()) {
            return;
        }

        $host = self::host();

        if ($host === '' || strtolower($request->getHost()) !== $host) {
            return;
        }

        // A browser sends a Secure cookie over https alone, so whoever it signed in is on https,
        // whatever the proxy in between says.
        $https = self::visitedOverHttps($request) || (config('session.secure') && ! self::isTrustedOverHttp($host));
        $seen = ($https ? 'https://' : 'http://').$host;

        try {
            if (Setting::get(self::SETTING) !== $seen) {
                Setting::set(self::SETTING, $seen);
            }
        } catch (\Throwable) {
            // A cache or a database that fails says so elsewhere; the page is worth more than this.
        }
    }

    /** APP_URL says https. */
    private static function named(): bool
    {
        return str_starts_with(strtolower((string) config('app.url')), 'https://');
    }

    private static function host(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /** Whether an admin was last seen on https; null when none has been seen at this APP_URL. */
    private static function remembered(): ?bool
    {
        // The setup wizard: no address yet, and no database to ask.
        if (($host = self::host()) === '') {
            return null;
        }

        return match (Setting::get(self::SETTING)) {
            'https://'.$host => true,
            'http://'.$host => false,
            default => null,
        };
    }

    /**
     * The proxy's word is taken whether or not it is trusted: it decides nothing here but this
     * answer's own links. And where the proxy says nothing, the browser does: it sends Sec-Fetch-Site
     * to an https address and to no other, but for the few isTrustedOverHttp() names. (Not
     * Sec-Fetch-Mode, which Node's fetch sends over anything.)
     */
    private static function visitedOverHttps(Request $request): bool
    {
        return $request->isSecure()
            || str_starts_with(strtolower((string) $request->header('X-Forwarded-Proto')), 'https')
            || strtolower((string) $request->header('X-Forwarded-Ssl')) === 'on'
            || str_contains((string) $request->header('CF-Visitor'), '"https"')
            || ($request->headers->has('Sec-Fetch-Site')
                && ! self::isTrustedOverHttp((string) $request->header('Host'))
                && ! self::isTrustedOverHttp((string) $request->header('X-Forwarded-Host')));
    }

    /** A host browsers treat as secure over plain http: the machine itself, or a Tor address. */
    private static function isTrustedOverHttp(string $host): bool
    {
        $host = strtolower(preg_replace('/:\d+$/', '', $host));

        return $host === 'localhost'
            || $host === '[::1]'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.onion')
            || preg_match('/^127(\.\d{1,3}){3}$/', $host) === 1;
    }
}
