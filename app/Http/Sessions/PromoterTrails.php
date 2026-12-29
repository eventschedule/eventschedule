<?php

namespace App\Http\Sessions;

use App\Models\PageView;
use App\Models\PromoterLink;
use App\Models\Role;
use App\Services\Accounts\Blocklist;
use App\Services\Ticketing\PromoterLinks;
use App\Services\Ticketing\PromoterTrail;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Which promoter link a visitor came through (App\Services\Ticketing\PromoterLinks).
 *
 * The carrier is the session, keyed by schedule, and the last link followed wins (a promoter's
 * link is a deliberate click, unlike the first-touch utm_* attribution beside it). With marketing
 * consent, the same map also rides in the 30-day `es_via` cookie, which CaptureUtmParameters
 * forgets when consent is withdrawn. The ticket form carries the code in a hidden field as well,
 * because an embedded checkout may not keep a session.
 */
final class PromoterTrails
{
    public const COOKIE = 'es_via';

    private const FOLLOWED = 'promoter_via';

    private const COUNTED = 'promoter_counted';

    private const COOKIE_MINUTES = 60 * 24 * 30;

    /**
     * Called by the schedule's guest pages. Remembers the link a visitor arrived through and counts
     * the click once per visit. A code that is not this schedule's, or is archived, is ignored.
     */
    public static function capture(Request $request, Role $role): void
    {
        $code = PromoterLinks::cleanCode($request->query('via'));

        if ($code === null || PageView::isBot($request->userAgent()) || ! self::isAPageTheVisitorWentTo($request)) {
            return;
        }

        $link = PromoterLinks::linkFollowed($role, $code);

        if (! $link) {
            return;
        }

        $request->session()->put(self::FOLLOWED, self::with(self::followed($request), $role, $link));

        // Counted once a visit, and never for the schedule's own team (an owner checking the link
        // would lock its code).
        $counted = (array) $request->session()->get(self::COUNTED, []);
        if (! in_array($link->id, $counted, true) && ! $request->user()?->isMember($role->subdomain)
            && PromoterLinks::countClick($link, Blocklist::address($request))) {
            $request->session()->put(self::COUNTED, [...$counted, $link->id]);
        }

        if (consent_granted('marketing', $request)) {
            $kept = json_encode(self::with(self::remembered($request), $role, $link));
            Cookie::queue(Cookie::make(self::COOKIE, $kept, self::COOKIE_MINUTES, '/', null, true, true, false, 'Lax'));
        }
    }

    public static function read(Request $request): PromoterTrail
    {
        $schedule = $request->route('subdomain');
        $event = $request->input('event_id');

        return new PromoterTrail(
            pageSchedule: is_string($schedule) ? $schedule : null,
            pageCode: PromoterLinks::cleanCode($request->query('via')),
            postedEventId: is_string($event) ? (int) UrlUtils::decodeId($event) : null,
            postedCode: PromoterLinks::cleanCode($request->input('via')),
            followed: $request->hasSession() ? self::followed($request) : [],
            remembered: self::remembered($request),
        );
    }

    /**
     * Any page on the platform shares this session, and a description may carry an image:
     * <img src="...?via=me"> on a page a promoter can edit would otherwise set every reader's last
     * link to theirs (and count them all as clicks). A browser says what a request is for; one that
     * says nothing is let through, as before.
     */
    private static function isAPageTheVisitorWentTo(Request $request): bool
    {
        $dest = strtolower((string) $request->header('Sec-Fetch-Dest'));
        $mode = strtolower((string) $request->header('Sec-Fetch-Mode'));

        return ($dest === '' || in_array($dest, ['document', 'iframe'], true)) && ($mode === '' || $mode === 'navigate');
    }

    /**
     * A schedule new to the map goes to its end: the cookie is read back twenty long, newest kept.
     *
     * @param  array<int, int>  $map
     * @return array<int, int>
     */
    private static function with(array $map, Role $role, PromoterLink $link): array
    {
        $map[$role->id] = $link->id;

        return $map;
    }

    /** @return array<int, int> schedule id => link id, followed in this visit. */
    private static function followed(Request $request): array
    {
        return (array) $request->session()->get(self::FOLLOWED, []);
    }

    /** @return array<int, int> schedule id => link id, from the consented cookie. */
    private static function remembered(Request $request): array
    {
        // Read only while the visitor still allows it: CaptureUtmParameters expires the cookie on
        // the response, which is one request too late for a checkout that arrives first.
        if (! consent_granted('marketing', $request)) {
            return [];
        }

        $raw = $request->cookie(self::COOKIE);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($decoded)) {
            return [];
        }

        $map = [];
        foreach ($decoded as $roleId => $linkId) {
            if (is_numeric($roleId) && is_numeric($linkId)) {
                $map[(int) $roleId] = (int) $linkId;
            }
        }

        return array_slice($map, -20, null, true);
    }
}
