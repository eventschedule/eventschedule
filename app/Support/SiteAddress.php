<?php

namespace App\Support;

use App\Models\Role;
use App\Models\Setting;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The address a selfhost install hands out, when .env names it with a "/public" it does not need.
 *
 * Installs whose web root sits one level above public/ (every install in a folder of its site,
 * and some at a site's root) were set up at "example.com/events/public", because that was the only
 * address that answered (FolderInstall explains why, and fixes it). Their APP_URL says so, and
 * every link, mail and QR code carried "/public".
 *
 * Nothing on disk is changed. .env keeps its APP_URL (`app.configured_url`, never changed at run
 * time), and the short address is used only after the install has PROVED that it answers there:
 * it asks `<short>/api/site-address/whoami` for a signature only it can make (whoami()), from the
 * scheduler (check()) or from an admin's browser on the dashboard (verify()). Once proved, every
 * boot sets `app.url` to the short address (SiteAddressServiceProvider), old "/public" links are
 * sent on by RedirectPublicPath, and the admins are told (SiteDefaults). An admin switches it off
 * in Admin > Settings > Site address; a re-check that fails switches it off by itself.
 *
 * State is one Setting row (STATE): {status, from, to, checked_at, result, ok_via, applied_at,
 * switched_back_at}. status: "on" (in use), "off" (an admin turned it off; never turned on again by
 * itself), "failed" (the last check did not prove it). No row: never checked.
 */
final class SiteAddress
{
    public const STATE = 'site_address';

    public const ON = 'on';

    public const OFF = 'off';

    public const FAILED = 'failed';

    public const OK = 'ok';

    public const NO_ANSWER = 'no_answer';

    public const OTHER_SITE = 'other_site';

    public const TIMEOUT = 'timeout';

    /** The short address runs the app but does not serve its files (styles, scripts, pictures). */
    public const NO_FILES = 'no_files';

    /** A schedule's own address is "public", which the short address would hand to the old one. */
    public const BLOCKED = 'blocked';

    /** A static file in public/, never routed, that the short address must serve as it is. */
    public const STATIC_PATH = '/site-address-check.txt';

    /** Timeouts in a row, on the route that proved it, that take the proof back. */
    public const TIMEOUTS_TO_UNDO = 3;

    /** Failures in a row, on the route that proved it, that take the proof back. */
    public const FAILS_TO_UNDO = 2;

    /** Seconds a check waits for the short address to answer. */
    public const WAIT = 5;

    /** The path the check asks, under the short address. */
    public const WHOAMI_PATH = '/api/site-address/whoami';

    /**
     * What the check's key is derived for. Never app.key itself: Laravel signs URLs and this app
     * signs unsubscribe and verification links with it, and whoami answers anyone.
     */
    private const KEY_PURPOSE = 'es-site-address-v1';

    /** The address .env names (APP_URL), whatever app.url has been set to since. */
    public static function configured(): string
    {
        return rtrim((string) (config('app.configured_url') ?? config('app.url')), '/');
    }

    /** $url without its trailing "/public", or null when it has none or is not an absolute address. */
    public static function shortOf(string $url): ?string
    {
        $url = rtrim($url, '/');
        $parts = parse_url($url);

        if ($parts === false || empty($parts['scheme']) || empty($parts['host']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return str_ends_with($parts['path'] ?? '', '/public') ? substr($url, 0, -strlen('/public')) : null;
    }

    /** The configured path ("/events/public"), decoded, without a trailing slash. */
    public static function configuredPath(): string
    {
        return rtrim(rawurldecode((string) parse_url(self::configured(), PHP_URL_PATH)), '/');
    }

    /** Whether this install has a "/public" it could drop: selfhost, and APP_URL ends in it. */
    public static function eligible(): bool
    {
        return HomeSchedule::available() && self::shortOf(self::configured()) !== null;
    }

    /** @return array<string, mixed> */
    public static function state(): array
    {
        $state = json_decode((string) Setting::get(self::STATE), true);

        return is_array($state) ? $state : [];
    }

    /** The short address while it is in use, or null. */
    public static function inUse(): ?string
    {
        if (! self::eligible()) {
            return null;
        }

        $state = self::state();
        $short = self::shortOf(self::configured());

        if (($state['status'] ?? null) !== self::ON || ($state['from'] ?? null) !== self::configured() || ($state['to'] ?? null) !== $short) {
            return null;
        }

        // The folder fix serves the short address; with it switched off, nothing does.
        if (! FolderInstall::enabled(base_path())) {
            return null;
        }

        return self::sessionPathAllows($short) ? $short : null;
    }

    /**
     * A session cookie set for "/events/public" is not sent to "/events", and every redirect from
     * the old address would land signed out (and a form there in a 419).
     */
    public static function sessionPathAllows(string $short): bool
    {
        $cookiePath = rtrim((string) config('session.path', '/'), '/');
        $shortPath = rtrim((string) parse_url($short, PHP_URL_PATH), '/');

        return $cookiePath === '' || $shortPath === $cookiePath || str_starts_with($shortPath, $cookiePath.'/');
    }

    /**
     * Whether old "/public" links are sent on to the short address: while it is in use and the
     * route that proved it has not failed since. Links keep using it until the proof is taken back,
     * but nobody is redirected to an address in doubt.
     */
    public static function redirectsOldLinks(): ?string
    {
        $short = self::inUse();
        $state = $short !== null ? self::state() : [];

        return $short !== null && ($state['fails'] ?? 0) === 0 && ($state['timeouts'] ?? 0) === 0 ? $short : null;
    }

    /** The address links use now: the short one while in use, otherwise APP_URL. */
    public static function current(): string
    {
        return self::inUse() ?? self::configured();
    }

    /**
     * What whoami signs: the nonce and the base path the request arrived with, under a key derived
     * for this alone. The base path makes the answer prove that the short address is served as the
     * short address (base "/events"), not handed on to the old one.
     */
    public static function signature(string $nonce, string $basePath): string
    {
        $key = hash_hmac('sha256', self::KEY_PURPOSE, (string) config('app.key'));

        return hash_hmac('sha256', $nonce.'|'.rtrim(rawurldecode($basePath), '/'), $key);
    }

    /** A fresh nonce for one check. */
    public static function nonce(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validNonce(mixed $nonce): bool
    {
        return is_string($nonce) && preg_match('/^[0-9a-f]{32}$/', $nonce) === 1;
    }

    /** Whether $signature is this install's answer to $nonce at the short address. */
    public static function proves(mixed $signature, string $nonce): bool
    {
        $short = self::shortOf(self::configured());

        if ($short === null || ! is_string($signature) || ! self::validNonce($nonce)) {
            return false;
        }

        $basePath = rtrim(rawurldecode((string) parse_url($short, PHP_URL_PATH)), '/');

        return hash_equals(self::signature($nonce, $basePath), $signature);
    }

    /**
     * Ask the short address from the server. One same-host move to https is followed (an APP_URL
     * written with http:// on a site that forces https); nothing else is.
     */
    public static function check(): string
    {
        $short = self::shortOf(self::configured());

        if ($short === null) {
            return self::NO_ANSWER;
        }

        $nonce = self::nonce();
        $root = $short;

        try {
            $response = self::ask($root.self::WHOAMI_PATH.'?n='.$nonce);

            // One same-address move to https (an APP_URL written with http:// on a site that forces
            // https); nothing else, or a redirect back to "/public" would prove the old address.
            if ($response->redirect()) {
                $https = 'https://'.substr($root, strlen('http://'));

                if (! str_starts_with($root, 'http://') || (string) $response->header('Location') !== $https.self::WHOAMI_PATH.'?n='.$nonce) {
                    return self::NO_ANSWER;
                }

                $root = $https;
                $response = self::ask($root.self::WHOAMI_PATH.'?n='.$nonce);
            }

            if (! $response->successful()) {
                return self::NO_ANSWER;
            }

            if (! self::proves($response->json('sig'), $nonce)) {
                return self::OTHER_SITE;
            }

            // PHP answering there is not enough: a server that hands every unknown path to the app
            // (nginx or Caddy with its root on the project folder) proves whoami and then serves no
            // styles, scripts or pictures at the short address. A static file must come back as it
            // is on disk, and the home page must not be an error.
            $file = self::ask($root.self::STATIC_PATH);
            $home = self::ask($root.'/');
        } catch (ConnectionException $e) {
            return str_contains(strtolower($e->getMessage()), 'timed out') ? self::TIMEOUT : self::NO_ANSWER;
        } catch (\Throwable $e) {
            return self::NO_ANSWER;
        }

        if ($home->redirect() && self::leadsBack($root.'/', (string) $home->header('Location'))) {
            return self::NO_FILES;
        }

        return self::servesFiles($file->successful() ? $file->body() : null, $home->status()) ? self::OK : self::NO_FILES;
    }

    /**
     * Whether the short front page is sent on to the old one, "/events/" to "/events/public", by a
     * rule of the site's own. Old links are sent the other way (RedirectPublicPath), so using the
     * short address there is a loop. Only the front page itself counts: "/events/public/login" is
     * where an install with no home schedule may send it, and nothing sends that back.
     */
    private static function leadsBack(string $home, string $location): bool
    {
        try {
            $to = UriResolver::resolve(new Uri($home), new Uri($location));
        } catch (\InvalidArgumentException) {
            return false;
        }

        return strcasecmp($to->getHost(), (string) parse_url($home, PHP_URL_HOST)) === 0
            && rtrim(rawurldecode($to->getPath()), '/') === rtrim(rawurldecode((string) parse_url($home, PHP_URL_PATH)), '/').'/public';
    }

    /** The static file's content as the short address served it, and the status of its home page. */
    public static function servesFiles(?string $file, int $homeStatus): bool
    {
        // Trimmed: a body posted by the admin's browser loses its last newline to TrimStrings.
        $expected = trim(self::staticBody());

        return $expected !== '' && $file !== null && hash_equals($expected, trim($file)) && $homeStatus > 0 && $homeStatus < 400;
    }

    /** The static file the check asks for, as it is on disk. */
    public static function staticBody(): string
    {
        return (string) @file_get_contents(public_path(ltrim(self::STATIC_PATH, '/')));
    }

    private static function ask(string $url): Response
    {
        return Http::timeout(self::WAIT)
            ->connectTimeout(self::WAIT)
            ->withoutRedirecting()
            ->acceptJson()
            ->get($url);
    }

    /**
     * Keep a check's result. A proof turns the short address on, unless an admin switched it off. A
     * failure turns it off only when the same route proved it: an install proved by an admin's
     * browser (Docker, a server that cannot reach its own public address) is not switched back by
     * the scheduler's failing check every day.
     */
    public static function record(string $result, string $via): void
    {
        $short = self::shortOf(self::configured());

        if ($short === null) {
            return;
        }

        $state = self::state();
        $status = $state['status'] ?? null;

        // A different APP_URL than the one proved: start again.
        if (($state['from'] ?? null) !== self::configured()) {
            $state = [];
            $status = null;
        }

        $state['from'] = self::configured();
        $state['to'] = $short;
        $state['checked_at'] = now()->toIso8601String();
        $state['result'] = $result;
        $state['result_via'] = $via;

        // A schedule whose address is "public" lives at "<short>/public", which is the old address.
        if ($result === self::OK && Role::where('subdomain', 'public')->where('is_deleted', false)->exists()) {
            $result = self::BLOCKED;
            $state['result'] = $result;
        }

        if ($result === self::OK) {
            $state['ok_via'] = $via;
            $state['fails'] = 0;
            $state['timeouts'] = 0;

            if ($status !== self::OFF && $status !== self::ON) {
                $state['status'] = self::ON;
                $state['applied_at'] = now()->toIso8601String();
                unset($state['switched_back_at']);
            }
        } else {
            // Only the route that proved it can take the proof back: after FAILS_TO_UNDO answers in a
            // row that were wrong, or TIMEOUTS_TO_UNDO timeouts (a slow phone or a busy server is not
            // a site that stopped answering, so it takes more). Old links stop being sent on at the
            // first of either (redirectsOldLinks()), so nobody is sent to an address in doubt.
            $provingRoute = ($state['ok_via'] ?? null) === $via;

            if ($provingRoute) {
                $counter = $result === self::TIMEOUT ? 'timeouts' : 'fails';
                $state[$counter] = ($state[$counter] ?? 0) + 1;
            }

            if ($provingRoute && (($state['fails'] ?? 0) >= self::FAILS_TO_UNDO || ($state['timeouts'] ?? 0) >= self::TIMEOUTS_TO_UNDO)) {
                unset($state['ok_via']);
                $state['fails'] = 0;
                $state['timeouts'] = 0;

                if ($status === self::ON) {
                    $state['status'] = self::FAILED;
                    $state['switched_back_at'] = now()->toIso8601String();
                }
            } elseif ($status === null) {
                $state['status'] = self::FAILED;
            }
        }

        self::save($state);
    }

    /** Whether the short address has answered as this install, for the APP_URL there is now. */
    public static function proved(): bool
    {
        $state = self::state();

        return ($state['ok_via'] ?? null) !== null && ($state['from'] ?? null) === self::configured();
    }

    /** An admin's switch. On needs a proof on record; off is kept for good. */
    public static function switchTo(bool $on): bool
    {
        $state = self::state();

        if ($on) {
            if (! self::proved()) {
                return false;
            }

            $state['status'] = self::ON;
            $state['applied_at'] ??= now()->toIso8601String();
            unset($state['switched_back_at']);
        } else {
            $state['status'] = self::OFF;
        }

        self::save($state);

        return true;
    }

    /**
     * The scheduler's check: once on the day a version is first seen and once a day after, while
     * there is something to learn (never checked, failed, or on and worth re-proving). Never after
     * an admin switched it off.
     */
    public static function tick(): void
    {
        if (! self::eligible() || (self::state()['status'] ?? null) === self::OFF) {
            return;
        }

        $key = 'site_address.checked.'.config('self-update.version_installed').'.'.now()->format('Y-m-d');

        if (! Cache::add($key, 1, now()->addDays(2))) {
            return;
        }

        self::record(self::check(), 'server');
    }

    /** Whether the dashboard should have the admin's browser check: due, and an admin is there. */
    public static function browserCheckDue(): bool
    {
        if (! self::eligible()) {
            return false;
        }

        $state = self::state();

        if (($state['status'] ?? null) === self::OFF) {
            return false;
        }

        $browserToday = ($state['result_via'] ?? null) === 'browser'
            && now()->subDay()->lt($state['checked_at'] ?? '2000-01-01');

        if (($state['from'] ?? null) !== self::configured()) {
            return true;
        }

        if (($state['status'] ?? null) !== self::ON) {
            return ! $browserToday;
        }

        // On: re-proved by a browser once a day when a browser is what proved it, so an install
        // proved only that way is still switched back when it stops answering.
        return ($state['ok_via'] ?? null) === 'browser' && ! $browserToday;
    }

    /**
     * Sign-in callbacks registered with Google or Facebook: the address the provider was given,
     * which is the configured one. On an install whose APP_URL ends in "/public", a request that
     * arrives at the short address (base "/events") still names "/events/public" there, so nothing
     * registered at the provider has to change. Everything else is what route() builds, as before.
     */
    public static function registeredUrl(string $absolute, Request $request): string
    {
        $configuredPath = self::configuredPath();

        if (! HomeSchedule::available() || ! str_ends_with($configuredPath, '/public')) {
            return $absolute;
        }

        $base = rtrim($request->getBaseUrl(), '/');

        if (rtrim(rawurldecode($base), '/') !== substr($configuredPath, 0, -strlen('/public'))) {
            return $absolute;
        }

        // The scheme and host route() gave (https is forced outside local, while the request can
        // read http behind a proxy nobody configured as trusted); only the path gains "/public".
        $parts = parse_url($absolute);
        $path = $parts['path'] ?? '';

        if ($parts === false || ! isset($parts['scheme'], $parts['host']) || ($path !== $base && ! str_starts_with($path, $base.'/'))) {
            return $absolute;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
            .$base.'/public'.substr($path, strlen($base))
            .(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * Whether an address registered somewhere ends in $path (a route() built without its root),
     * whichever of this install's addresses it was registered under. For matching a webhook the
     * install made itself, by a path that carries its own secret.
     */
    public static function samePath(string $registered, string $path): bool
    {
        $registeredPath = (string) parse_url($registered, PHP_URL_PATH);

        return $path !== '/' && $registeredPath !== '' && str_ends_with($registeredPath, $path);
    }

    /** @param  array<string, mixed>  $state */
    private static function save(array $state): void
    {
        Setting::set(self::STATE, json_encode($state));
    }
}
