<?php

namespace App\Support;

use App\Models\PageView;
use App\Services\Analytics\GuestVisit;
use App\Services\Realtime\RealtimeTracker;
use Illuminate\Http\Request;

/** Reads a request to a guest page as the visit its counters count (App\Services\Analytics\GuestVisit). */
final class GuestVisits
{
    /**
     * @param  ?bool  $document  whether a browser asking for this would send a document's Accept header;
     *                           null reads it off the method, as a page is asked for and a form is sent
     */
    public static function of(Request $request, ?bool $document = null): GuestVisit
    {
        return new GuestVisit(
            $request->userAgent(),
            RealtimeTracker::clientIp($request),
            // A page is asked for with a document's Accept header; a fetch() is not, and the
            // mailing list form is sent by one.
            PageView::isSuspiciousRequest($request, $document ?? in_array($request->method(), ['GET', 'HEAD'], true)),
            $request->user(),
            // Truthiness, as the pages themselves decide whether they are an embed.
            (bool) $request->input('embed'),
            EmbedEventView::requested($request),
            $request->header('referer'),
            $request->query(),
        );
    }

    /**
     * The guest pages' beacons: no session behind them, so nobody is asked who is signed in. The
     * request is the script's, so where the visit came from is what the page said it was.
     *
     * @param  array<string, string>  $query
     */
    public static function ofBeacon(Request $request, ?string $referrer = null, array $query = []): GuestVisit
    {
        return new GuestVisit(
            $request->userAgent(),
            RealtimeTracker::clientIp($request),
            PageView::isSuspiciousRequest($request, false),
            referrer: $referrer,
            query: $query,
        );
    }
}
