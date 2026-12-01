<?php

namespace App\Services\Links;

/**
 * An address somebody typed (an owner, a guest submitter, an import, the API), as it is stored and
 * as it is printed: unwrapped from a link shim and without campaign parameters, written as words,
 * and as an href that can only ever open a web page (or, for a call to action, mail or a phone).
 */
final class WebAddresses
{
    /**
     * An address as words on a page: clean(), and without its query or fragment, which for a link
     * shared from a social app is lines of tracking (?fbclid=...). The link keeps the whole address.
     */
    public static function shown($url): string
    {
        return self::clean(preg_replace('/[?#].*$/s', '', (string) $url));
    }

    public static function clean($url)
    {
        $pattern = '/^(https?:\/\/)?(www\.)?/';

        $url = preg_replace($pattern, '', $url);

        return rtrim($url, '/');
    }

    /** Link shims that carry their real destination in a query parameter, in preference order. */
    private const REDIRECT_SHIM_PARAMS = [
        'l.facebook.com' => ['u'],
        'lm.facebook.com' => ['u'],
        'm.facebook.com' => ['u'],
        'l.messenger.com' => ['u'],
        'l.instagram.com' => ['u'],
    ];

    /** Query parameters that identify a campaign rather than a page. */
    private const TRACKING_PARAMS = [
        'fbclid', 'gclid', 'msclkid', 'igshid', 'mc_cid', 'mc_eid', '_ga', 'ref_src', 'ref_url',
    ];

    /**
     * Follow a link-shim URL to the destination it wraps, without a network hop.
     *
     * Copying a link out of Facebook's UI yields `https://l.facebook.com/l.php?u=<the real url>&h=...`,
     * and Google search results hand out `google.com/url?q=<the real url>`. Both are far longer than
     * what they stand for - the shim behind EVENTSCHEDULE-PHP-40 was 390 characters for a 23-character
     * site - and neither is a link anyone means to publish.
     *
     * Anything that is not an absolute http(s) URL is returned UNCHANGED rather than repaired: a
     * schedule's stored website is legitimately allowed to be scheme-less ("example.com"), which
     * clean() and detectPlatform() both handle deliberately.
     */
    public static function unwrapRedirect(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $url = trim($url);

        if ($url === '') {
            return null;
        }

        // Bounded: Facebook can wrap an already-wrapped link, but a shim that resolves to itself
        // must not spin. Three hops is past anything seen in the wild.
        for ($hop = 0; $hop < 3; $hop++) {
            $target = self::shimTarget($url);

            if ($target === null) {
                break;
            }

            $url = $target;
        }

        return $url;
    }

    /**
     * The destination a shim URL points at, or null when $url is not a shim we recognize.
     */
    private static function shimTarget(string $url): ?string
    {
        if (! self::isAbsoluteHttpUrl($url)) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host);

        $params = self::REDIRECT_SHIM_PARAMS[$host] ?? null;

        // Google wraps on a specific path only - google.com itself is an ordinary destination.
        if ($params === null && preg_match('/^google\.[a-z.]{2,}$/', $host)) {
            if (parse_url($url, PHP_URL_PATH) === '/url') {
                $params = ['q', 'url'];
            }
        }

        if ($params === null) {
            return null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        foreach ($params as $param) {
            $target = $query[$param] ?? null;

            // parse_str has already decoded the value. Only promote another absolute http(s)
            // URL: a crafted `?u=javascript:...` must stay wrapped, not become the stored value.
            if (is_string($target) && self::isAbsoluteHttpUrl($target)) {
                return $target;
            }
        }

        return null;
    }

    /**
     * Clean a user-supplied website: unwrap any link shim, then drop campaign parameters.
     *
     * Used for roles.website, which is a varchar(255) under a strict connection - an over-long
     * value is a QueryException (MySQL 1406), not a truncation. Deliberately NOT used for
     * registration_url: that is a ticket-sales link, where utm_* is the seller's attribution and
     * dropping it would lose them the sale's source. Use unwrapRedirect() alone there.
     *
     * Returns its input byte-for-byte whenever there was nothing to unwrap and nothing to strip,
     * so a stored "https://example.org" is never rewritten to "https://example.org/", and any
     * query parameter that survives the strip is passed through exactly as it was written.
     */
    public static function normalizeWebsiteUrl(?string $url): ?string
    {
        $url = self::unwrapRedirect($url);

        if ($url === null || ! self::isAbsoluteHttpUrl($url)) {
            return $url;
        }

        $query = parse_url($url, PHP_URL_QUERY);

        if ($query === null || $query === false || $query === '') {
            return $url;
        }

        // Filtered as raw text rather than round-tripped through parse_str/http_build_query,
        // which is not faithful: it renames keys containing a dot or a space (a.b -> a_b),
        // collapses repeated keys (?a=1&a=2 -> ?a=2), and rewrites ?a[]=1 as ?a%5B0%5D=1.
        // Splitting on '&' keeps every surviving segment byte-for-byte.
        $kept = [];
        $dropped = 0;

        foreach (explode('&', $query) as $segment) {
            if ($segment === '') {
                continue;
            }

            if (self::isTrackingParam(urldecode(explode('=', $segment, 2)[0]))) {
                $dropped++;

                continue;
            }

            $kept[] = $segment;
        }

        if ($dropped === 0) {
            return $url;
        }

        // Spliced onto the original rather than rebuilt from parse_url(), so scheme case, host
        // case, port, path encoding and the presence of a trailing slash all survive untouched.
        // Safe to cut at the first '?': a '?' that follows a '#' belongs to the fragment, and
        // parse_url would not have reported a query at all in that case.
        $rebuilt = substr($url, 0, (int) strpos($url, '?'));

        if ($kept) {
            $rebuilt .= '?'.implode('&', $kept);
        }

        $fragment = parse_url($url, PHP_URL_FRAGMENT);

        if ($fragment !== null && $fragment !== false) {
            $rebuilt .= '#'.$fragment;
        }

        return $rebuilt === '' ? null : $rebuilt;
    }

    private static function isTrackingParam(string $key): bool
    {
        $key = strtolower($key);

        return str_starts_with($key, 'utm_') || in_array($key, self::TRACKING_PARAMS, true);
    }

    /**
     * Scheme-less values ("example.com"), mailto:, tel: and free text are all legitimate stored
     * websites, and a protocol-relative "//host/path" parses with a host - so the scheme is what
     * has to be tested, never the presence of a host.
     */
    private static function isAbsoluteHttpUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://#i', $url);
    }

    /**
     * An owner-typed link as an href that can only ever open a web page, or null.
     *
     * Schedule websites, social and payment links, sponsor links and an event's registration and
     * join links are typed by an owner, a guest submitter, an import or the API, and printed into
     * href on pages other people open. Most are validated as nothing more than a string, so a
     * stored javascript: value ran as script on that page's origin - a tenant subdomain, which on
     * hosted shares the session cookie's site with the app. Every such href goes through here:
     *
     *  - an absolute http(s) URL is kept as it is;
     *  - a scheme-less value whose host is a real domain ("www.example.com/tickets") gets https://
     *    in front, where it used to render as a broken link relative to the page;
     *  - anything else - javascript:, data:, mailto:, free text such as "Zoom 884 1234" - is null,
     *    and the caller renders the text without a link or leaves the icon out.
     *
     * Surrounding spaces and control characters are trimmed, and a value with one left inside is
     * refused: a browser strips the first kind and drops a tab or newline anywhere, so to it
     * "java\tscript:" is still javascript:.
     *
     * Takes mixed: a url read out of client-built JSON can be any type, and is then no link.
     */
    public static function safeHref(mixed $url): ?string
    {
        return self::webLink($url)['href'] ?? null;
    }

    /**
     * safeHref(), or else a mailto: or tel: link, or null.
     *
     * For a call to action an owner builds, such as a newsletter button, whose whole point can be
     * "email us" or "call to book"; NewsletterService::rewriteLinks() already expects both schemes
     * and leaves them untracked. Either one only hands the address to the mail or phone app, so
     * neither can run anything. Trimmed, and refused on a control character, as safeHref() is.
     */
    public static function safeActionHref(mixed $url): ?string
    {
        $href = self::safeHref($url);

        if ($href !== null || ! is_string($url)) {
            return $href;
        }

        $value = trim($url, "\x00..\x20");

        return preg_match('/^(?:mailto|tel):[^\x00-\x1F\x7F]+\z/i', $value) ? $value : null;
    }

    /**
     * The domain of an owner-typed link as a guest may read it, or ''.
     *
     * Only a real public domain name counts: free text, an IP address, localhost, "pw.998877" and
     * any scheme other than http(s) give ''. The host comes back as it was typed, lowercased and
     * without a trailing dot, so a Unicode host such as münchen.de stays readable.
     */
    public static function linkHost(mixed $url): string
    {
        return self::webLink($url)['host'] ?? '';
    }

    /**
     * safeHref() and linkHost() in one pass: the href, and the host when it is a public domain.
     *
     * @return array{href: string, host: string}|null
     */
    private static function webLink(mixed $url): ?array
    {
        if (! is_string($url)) {
            return null;
        }

        $value = trim($url, "\x00..\x20");

        if ($value === '' || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return null;
        }

        // parse_url() only ever sees ASCII. It works on bytes and, under some C libraries (macOS),
        // rewrites every byte from 0x80 to 0x9F as "_" - a byte that most upper-case accented
        // letters and most Cyrillic ones contain - so a host is read percent-encoded and decoded.
        $encoded = preg_replace_callback('/[\x80-\xFF]+/', fn ($m) => rawurlencode($m[0]), $value);

        if (self::isAbsoluteHttpUrl($value)) {
            $host = parse_url($encoded, PHP_URL_HOST);

            return is_string($host) && $host !== ''
                ? ['href' => $value, 'host' => self::publicHost(rawurldecode($host))]
                : null;
        }

        // Any other scheme, or a value parse_url() cannot read at all. "example.com:8080/room" is
        // read as a host and a port rather than a scheme, so it still reaches the branch below.
        $parts = parse_url($encoded);

        if ($parts === false || isset($parts['scheme'])) {
            return null;
        }

        // Without a scheme, "info@venue.com" is an email address, not a login to venue.com.
        $parts = parse_url('https://'.ltrim($encoded, '/'));
        $host = is_array($parts) && ! isset($parts['user']) && isset($parts['host'])
            ? self::publicHost(rawurldecode($parts['host']))
            : '';

        return $host === '' ? null : ['href' => 'https://'.ltrim($value, '/'), 'host' => $host];
    }

    /**
     * $host, lowercased and without a trailing dot, when it is a real public domain name, else ''.
     *
     * The one host test behind safeHref() and linkHost(). The ASCII form is what is validated -
     * idn_to_ascii() when intl is installed, which a selfhost server may not have - and it must
     * end in a real top-level label, which is what turns away dotted digits, IP addresses,
     * localhost and single words.
     */
    private static function publicHost(mixed $host): string
    {
        if (! is_string($host) || $host === '') {
            return '';
        }

        $host = rtrim(mb_strtolower($host), '.');
        $ascii = function_exists('idn_to_ascii')
            ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46)
            : $host;

        if (! is_string($ascii)
            || filter_var($ascii, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || ! preg_match('/\.(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/', $ascii)) {
            return '';
        }

        return $host;
    }
}
