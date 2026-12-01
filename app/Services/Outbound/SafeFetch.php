<?php

namespace App\Services\Outbound;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;

/**
 * Every request the server makes to an address somebody else chose (a feed, a webhook, an import,
 * a picture) goes to a public address only (the SSRF guard), pinned to the address that was vetted,
 * each redirect vetted again, and no larger than the caps.
 */
final class SafeFetch
{
    /**
     * Validate if a URL is safe to make outbound requests to (SSRF guard).
     *
     * Returns true only when the URL uses http/https and its host - whether an
     * IP literal or a hostname resolved to its A/AAAA records - does not point at
     * a private, reserved, loopback, link-local, ULA, IPv4-mapped, NAT64, CGNAT,
     * or cloud-metadata address. Resolution failures fail closed (return false).
     */
    public static function isUrlSafe($url)
    {
        return self::validatedTarget($url) !== null;
    }

    /**
     * Validate a URL for outbound requests and return a descriptor with the
     * vetted connection IP so callers can pin the request and defeat DNS
     * rebinding (see safeHttpGet()). Returns null when the URL is unsafe.
     *
     * @return array{url:string,scheme:string,host:string,port:int,ip:string,ips:array<int,string>}|null
     */
    public static function validatedTarget($url)
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        if (! self::writtenCleanly($url)) {
            return null;
        }

        $parsedUrl = parse_url($url);

        if (! $parsedUrl || ! isset($parsedUrl['scheme']) || ! isset($parsedUrl['host'])) {
            return null;
        }

        // Only allow HTTP and HTTPS
        $scheme = strtolower($parsedUrl['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        // parse_url() keeps the brackets on IPv6 literals ("[::1]") and may carry
        // a %zone-id; normalize before any classification or the checks below miss.
        $host = self::normalizeHost($parsedUrl['host']);
        if ($host === '') {
            return null;
        }

        // Block common internal hostnames (defense in depth - IP literals are
        // caught by isBlockedIp(), so this list is names only).
        $blockedHosts = [
            'localhost', 'ip6-localhost', 'ip6-loopback',
            'metadata.google.internal', 'metadata.google.com',
            'metadata.aws.amazon.com', 'instance-data', 'instance-data.ec2.internal',
        ];
        if (in_array($host, $blockedHosts, true)) {
            return null;
        }

        // Determine the set of IPs the request could actually reach.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            // Host is an IP literal - validate it directly, nothing to resolve.
            $ips = [$host];
        } else {
            // Hostname - resolve BOTH A and AAAA records and fail closed when
            // nothing resolves (an IPv4-only lookup would let AAAA-only internal
            // hosts through, and treating "no record" as safe fails open).
            $ips = self::resolveAllIps($host);
            if (empty($ips)) {
                return null;
            }
        }

        // Reject if ANY candidate address is private/reserved.
        foreach ($ips as $ip) {
            if (self::isBlockedIp($ip)) {
                return null;
            }
        }

        $port = $parsedUrl['port'] ?? ($scheme === 'https' ? 443 : 80);

        return [
            'url' => $url,
            'scheme' => $scheme,
            'host' => $host,
            'port' => (int) $port,
            'ip' => $ips[0],
            'ips' => $ips,
        ];
    }

    /**
     * Normalize a parsed host for classification: strip IPv6 brackets and any
     * %zone-id, then lowercase. parse_url() returns "[::1]" for IPv6 literals and
     * may percent-encode the zone separator as "%25".
     */
    /**
     * Whether an address can be judged by what parse_url() makes of it. Looked for in the
     * address as given, because parse_url() turns a control character in a host into "_" (and
     * on macOS some bytes above ASCII too), which a host may contain: the checks that follow
     * would then pass a tidy name that is not the one in the address.
     *
     * A control character has no place anywhere in an address. A space or a byte above ASCII
     * has none in the host. A user name or password before the last "@" may hold them: the
     * client encodes those, and they are not where the request goes.
     */
    private static function writtenCleanly(string $url): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

        if (preg_match('#^[a-z][a-z0-9+.\-]*://([^/?\#]*)#i', $url, $authority)) {
            $at = strrpos($authority[1], '@');

            return ! preg_match('/[\x20\x80-\xFF]/', $at === false ? $authority[1] : substr($authority[1], $at + 1));
        }

        return true;
    }

    private static function normalizeHost(string $host): string
    {
        $host = trim($host);

        // [::1] -> ::1
        if (strlen($host) >= 2 && $host[0] === '[' && substr($host, -1) === ']') {
            $host = substr($host, 1, -1);
        }

        if (($pos = strpos($host, '%')) !== false) {
            // A percent sign belongs in a host in one place only: the zone id of an IPv6
            // literal (fe80::1%eth0, fe80::1%25eth0). Anywhere else it is an encoded character,
            // and cutting the host there checked a different host from the one a client that
            // decodes it goes on to reach. Such a host is refused outright.
            if (! str_contains(substr($host, 0, $pos), ':')) {
                return '';
            }

            $host = substr($host, 0, $pos);
        }

        $host = strtolower($host);

        // Letters, digits, dots, hyphens and underscores, and the colons of an IPv6 literal:
        // that is what a host is written with. One holding anything else is refused, a letter
        // outside ASCII above all. A client built to convert such names looks up a different
        // name from the one vetted here ("ⓔxample.com" becomes "example.com"), and the pin
        // on the vetted address is keyed by the name as written, so it would not apply.
        // Whoever means a name like that passes its ASCII form (LinkImportService does).
        if (preg_match('/[^a-z0-9._:\-]/', $host)) {
            return '';
        }

        return $host;
    }

    /**
     * Resolve a hostname to all of its IPv4 (A) and IPv6 (AAAA) addresses.
     * Returns an empty array when nothing resolves so callers can fail closed.
     */
    private static function resolveAllIps(string $host): array
    {
        $ips = [];

        // Primary: query A and AAAA together.
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];       // A
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];     // AAAA
                }
            }
        }

        // Fallback (A only) in case dns_get_record is restricted in the environment.
        if (empty($ips)) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }

        return array_values(array_unique(array_filter($ips)));
    }

    /**
     * Determine whether an IPv4 or IPv6 literal must be blocked for outbound
     * requests (loopback, private, link-local, ULA, IPv4-mapped/compat, NAT64,
     * CGNAT, benchmarking, documentation, and cloud-metadata ranges).
     */
    public static function isBlockedIp(string $ip): bool
    {
        // ---- IPv4 ----
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // Covers 10/8, 172.16/12, 192.168/16, 127/8, 169.254/16 (incl. the
            // 169.254.169.254 metadata address), 0/8, 240/4, 255.255.255.255.
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return true;
            }

            // Ranges filter_var does NOT cover.
            $extraIpv4Cidrs = [
                '100.64.0.0/10',   // CGNAT (RFC 6598)
                '198.18.0.0/15',   // benchmarking (RFC 2544)
                '192.0.0.0/24',    // IETF protocol assignments (RFC 6890)
                '192.0.2.0/24',    // documentation TEST-NET-1
                '198.51.100.0/24', // documentation TEST-NET-2
                '203.0.113.0/24',  // documentation TEST-NET-3
                '192.88.99.0/24',  // deprecated 6to4 relay anycast
            ];
            foreach ($extraIpv4Cidrs as $cidr) {
                if (self::isIpv4InCidr($ip, $cidr)) {
                    return true;
                }
            }

            return false;
        }

        // ---- IPv6 ----
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $binary = inet_pton($ip);
            if ($binary === false || strlen($binary) !== 16) {
                return true; // unparseable - treat as unsafe
            }

            // Loopback and unspecified.
            if ($ip === '::1' || $ip === '::') {
                return true;
            }

            // IPv4-bearing prefixes: extract the embedded IPv4 from the low 4
            // bytes and re-check it. Covers ::ffff:a.b.c.d in ALL textual forms,
            // not just the "::ffff:" string prefix. ::/96 (deprecated v4-compat),
            // ::ffff:0:0/96 (v4-mapped), 64:ff9b::/96 (NAT64).
            foreach (['::ffff:0:0' => 96, '::' => 96, '64:ff9b::' => 96] as $prefix => $length) {
                if (self::isIpv6InRange($ip, $prefix, $length)) {
                    $embedded = inet_ntop(substr($binary, 12, 4));
                    if ($embedded !== false && self::isBlockedIp($embedded)) {
                        return true;
                    }

                    // A mapped/NAT64 literal aimed at infrastructure is itself
                    // suspect; block the whole IPv4-bearing prefix.
                    return true;
                }
            }

            // Manual prefix checks (authoritative, independent of filter_var,
            // which is unreliable for IPv6 across builds).
            $blockedPrefixes = [
                ['fe80::', 10],     // link-local
                ['fc00::', 7],      // unique local (incl. fd00::/8)
                ['2001:db8::', 32], // documentation
                ['2001:2::', 48],   // benchmarking
                ['100::', 64],      // discard-only
                ['fec0::', 10],     // deprecated site-local
                ['ff00::', 8],      // multicast
            ];
            foreach ($blockedPrefixes as [$prefix, $length]) {
                if (self::isIpv6InRange($ip, $prefix, $length)) {
                    return true;
                }
            }

            // Belt-and-suspenders for anything the manual list misses.
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return true;
            }

            return false;
        }

        // Not a valid IP literal.
        return false;
    }

    /**
     * Check whether an IPv4 address falls within a CIDR range.
     */
    private static function isIpv4InCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $bits = (int) $bits;

        $ipLong = ip2long($ip);
        $subnetLong = ip2long($subnet);
        if ($ipLong === false || $subnetLong === false) {
            return false;
        }

        $mask = $bits === 0 ? 0 : (-1 << (32 - $bits));

        return ($ipLong & $mask) === ($subnetLong & $mask);
    }

    /**
     * Perform an SSRF-safe HTTP GET: validates the URL, pins the connection to
     * the vetted IP (defeats DNS rebinding), and follows redirects only after
     * re-validating + re-pinning each hop. Returns null when the URL (or a
     * redirect hop) is unsafe; may throw on transport errors like any Http call.
     */
    public static function safeHttpGet($url, array $headers = [], int $timeout = 30, int $maxRedirects = 4)
    {
        return self::safeHttpGetFollowing($url, $headers, $timeout, $maxRedirects)['response'];
    }

    /**
     * safeHttpGet() for a caller that also needs to know where the redirects ended: a page's
     * relative links have to be resolved against the address it was finally served from.
     *
     * @return array{response:\Illuminate\Http\Client\Response|null,url:string}
     */
    public static function safeHttpGetWithUrl($url, array $headers = [], int $timeout = 30, int $maxRedirects = 4): array
    {
        return self::safeHttpGetFollowing($url, $headers, $timeout, $maxRedirects);
    }

    /**
     * The Guzzle error behind a failed transfer that is NOT the other side being unreachable,
     * or null when it was (or when nothing is known). Laravel 11 let a RequestException with no
     * response (curl 23 when the guard's size cap cut a body off, a TLS failure) out raw, and
     * wrapped only ConnectException in ConnectionException; Laravel 12 wraps both, so a caller
     * that catches ConnectionException alone reads a cut-off body as "unreachable".
     */
    public static function transferFailure(\Throwable $e): ?RequestException
    {
        if ($e instanceof ConnectionException) {
            $e = $e->getPrevious();
        }

        return $e instanceof RequestException ? $e : null;
    }

    /** Whether a transfer was stopped by the guard's size cap: a stated length over it, or a body that ran past it. */
    public static function stoppedBySizeCap(RequestException $e): bool
    {
        return in_array($e->getHandlerContext()['errno'] ?? null, [CURLE_WRITE_ERROR, CURLE_FILESIZE_EXCEEDED], true);
    }

    /**
     * Bounded, SSRF-safe redirect following. Every hop - including each redirect
     * target - is re-validated and IP-pinned, so a validated host that 30x's to an
     * internal address is stopped at the unsafe hop (Guzzle's own redirect follower
     * would re-resolve the target unpinned). Returns the final Response (null if a
     * hop was unsafe) and the final URL reached.
     *
     * @return array{response:\Illuminate\Http\Client\Response|null,url:string}
     */
    public static function safeHttpGetFollowing($url, array $headers, int $timeout, int $maxRedirects): array
    {
        $currentUrl = is_string($url) ? $url : '';
        $response = null;
        // One budget for the whole chase. Applied to each hop it was five timeouts, and a
        // server that redirects slowly could hold a request for over a minute.
        $deadline = microtime(true) + $timeout;

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $target = self::validatedTarget($currentUrl);
            if ($target === null) {
                return ['response' => null, 'url' => $currentUrl];
            }

            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                return ['response' => null, 'url' => $currentUrl];
            }

            $curlOptions = [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_MAXFILESIZE => self::MAX_WIRE_BYTES, // refuses a stated length over the cap up front
            ];

            // Pin the hostname to the address we validated (defeats DNS rebinding).
            $resolve = self::pinnedCurlResolve($target);
            if (! empty($resolve)) {
                $curlOptions[CURLOPT_RESOLVE] = $resolve;
            }

            // The size cap above counts bytes on the wire. With compression on, the client
            // inflates as it reads, and 200 KB of gzip is 200 MB by the time it is a string: so
            // none is asked for, and none is undone here. A server that compresses anyway is
            // inflated by self::inflated(), which stops at the cap.
            $response = Http::timeout(max(1, (int) ceil($remaining)))
                ->withHeaders(array_merge($headers, ['Accept-Encoding' => 'identity']))
                ->withOptions([
                    'allow_redirects' => false,
                    'decode_content' => false,
                    'curl' => $curlOptions,
                    'sink' => self::cappedSink(self::MAX_WIRE_BYTES),
                ])
                ->get($currentUrl);

            // Stop unless this is a redirect we can still follow.
            if (! $response->redirect() || $hop === $maxRedirects) {
                return ['response' => self::inflated($response), 'url' => $currentUrl];
            }

            $location = $response->header('Location');
            $next = ($location !== '') ? self::resolveRedirectUrl($location, $currentUrl) : null;
            if ($next === null) {
                return ['response' => self::inflated($response), 'url' => $currentUrl];
            }

            $currentUrl = $next;
        }

        return ['response' => $response ? self::inflated($response) : null, 'url' => $currentUrl];
    }

    /** The most a fetched body may come to once it is no longer compressed. */
    private const MAX_INFLATED_BYTES = 10485760;

    /** The most a guarded fetch takes off the wire, and the most a preview image may be. */
    private const MAX_WIRE_BYTES = 10485760;

    /**
     * Where a guarded fetch writes its body: a stream that takes the cap and no more.
     *
     * CURLOPT_MAXFILESIZE is read off the length a server states, and before curl 8.4 off
     * nothing else, so a body sent in chunks with no length ran until the timeout, as large as
     * the server cared to make it. A write that is not taken whole stops the transfer on any
     * curl (error 23), which is what this stream does past the cap. A progress callback would
     * do the same, but Guzzle 7.15 deprecates that option passed raw (8.0 is to reject it) and
     * its own "progress" option ignores what the callback answers.
     */
    public static function cappedSink(int $bytes): StreamInterface
    {
        return new DroppingStream(Utils::streamFor(fopen('php://temp', 'w+')), $bytes);
    }

    /**
     * A response whose body is as the server meant it: unchanged when it was sent plain, inflated
     * up to MAX_INFLATED_BYTES when the server compressed it without being asked. Null (which
     * every caller already reads as "could not be fetched") when it is larger than that, is not
     * what it claims to be, or uses a compression nobody asked for and nothing here reads.
     */
    private static function inflated(\Illuminate\Http\Client\Response $response): ?\Illuminate\Http\Client\Response
    {
        $encoding = strtolower(trim((string) $response->header('Content-Encoding')));

        // "none" is not a registered encoding, but servers send it to mean "as it is".
        if (in_array($encoding, ['', 'identity', 'none'], true)) {
            return $response;
        }

        if (! in_array($encoding, ['gzip', 'x-gzip', 'deflate'], true)) {
            return null;
        }

        $context = inflate_init($encoding === 'deflate' ? ZLIB_ENCODING_DEFLATE : ZLIB_ENCODING_GZIP);
        if ($context === false) {
            return null;
        }

        $body = '';
        // A little at a time: one call can return a thousand times what it is given.
        foreach (str_split($response->body(), 4096) as $chunk) {
            $piece = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
            if ($piece === false) {
                return null;
            }
            $body .= $piece;
            if (strlen($body) > self::MAX_INFLATED_BYTES) {
                return null;
            }
        }

        $headers = array_filter(
            $response->headers(),
            fn ($name) => ! in_array(strtolower($name), ['content-encoding', 'content-length'], true),
            ARRAY_FILTER_USE_KEY
        );

        return new \Illuminate\Http\Client\Response(new Response($response->status(), $headers, $body));
    }

    /**
     * Resolve a (possibly relative) redirect Location against the URL it came
     * from. Handles absolute, scheme-relative (//host), absolute-path (/p) and
     * relative forms. Returns null when it cannot be resolved.
     */
    private static function resolveRedirectUrl(string $location, string $base): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }

        // Already absolute (scheme + host).
        $parsed = parse_url($location);
        if (is_array($parsed) && isset($parsed['scheme'], $parsed['host'])) {
            return $location;
        }

        $baseParts = parse_url($base);
        if (! is_array($baseParts) || ! isset($baseParts['scheme'], $baseParts['host'])) {
            return null;
        }

        $authority = $baseParts['host'];
        if (isset($baseParts['port'])) {
            $authority .= ':'.$baseParts['port'];
        }

        // Scheme-relative: //host/path
        if (str_starts_with($location, '//')) {
            return $baseParts['scheme'].':'.$location;
        }

        // Absolute path: /path
        if (str_starts_with($location, '/')) {
            return $baseParts['scheme'].'://'.$authority.$location;
        }

        // Relative path: resolve against the base path's directory.
        $basePath = $baseParts['path'] ?? '/';
        $slash = strrpos($basePath, '/');
        $dir = $slash === false ? '/' : substr($basePath, 0, $slash + 1);

        return $baseParts['scheme'].'://'.$authority.$dir.$location;
    }

    /**
     * SSRF-safe download returning the response body (e.g. for remote images),
     * or null when the URL is unsafe or the request fails. Use in place of
     * file_get_contents() on user-influenced URLs.
     */
    public static function safeFetch($url, int $timeout = 15)
    {
        try {
            $response = self::safeHttpGet($url, ['User-Agent' => 'EventSchedule/1.0'], $timeout);

            if ($response === null || ! $response->successful()) {
                return null;
            }

            return $response->body();
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Validate a URL and return Guzzle `curl` options that pin its hostname to the
     * vetted IP (defeating DNS rebinding), for callers that need verbs other than
     * GET or must not follow redirects (e.g. CalDAV). Returns null when the URL is
     * unsafe so the caller can reject the request. Unlike safeHttpGet() this does
     * NOT issue the request or follow redirects - the caller supplies its own
     * method, body, auth, and `allow_redirects => false`.
     *
     * @return array<int,mixed>|null
     */
    public static function safePinnedCurlOptions($url): ?array
    {
        $target = self::validatedTarget($url);
        if ($target === null) {
            return null;
        }

        $curl = [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];

        $resolve = self::pinnedCurlResolve($target);
        if (! empty($resolve)) {
            $curl[CURLOPT_RESOLVE] = $resolve;
        }

        return $curl;
    }

    /**
     * Build CURLOPT_RESOLVE entries that pin a validated target's hostname to its
     * vetted IP. Returns an empty array for IP-literal hosts (nothing to pin), so
     * the result can be spread directly into curl options.
     *
     * @param  array{host:string,port:int,ip:string}  $target
     */
    public static function pinnedCurlResolve(array $target): array
    {
        if (filter_var($target['host'], FILTER_VALIDATE_IP)) {
            return [];
        }

        $pinIp = filter_var($target['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
            ? '['.$target['ip'].']'
            : $target['ip'];

        return ["{$target['host']}:{$target['port']}:{$pinIp}"];
    }

    /**
     * Check if an IPv6 address is within a given prefix range
     */
    private static function isIpv6InRange(string $ip, string $prefix, int $prefixLength): bool
    {
        $ipBinary = inet_pton($ip);
        $prefixBinary = inet_pton($prefix);

        if ($ipBinary === false || $prefixBinary === false) {
            return false;
        }

        // Calculate how many full bytes and remaining bits to compare
        $fullBytes = intdiv($prefixLength, 8);
        $remainingBits = $prefixLength % 8;

        // Compare full bytes
        for ($i = 0; $i < $fullBytes; $i++) {
            if ($ipBinary[$i] !== $prefixBinary[$i]) {
                return false;
            }
        }

        // Compare remaining bits
        if ($remainingBits > 0 && $fullBytes < 16) {
            $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
            if ((ord($ipBinary[$fullBytes]) & $mask) !== (ord($prefixBinary[$fullBytes]) & $mask)) {
                return false;
            }
        }

        return true;
    }
}
