<?php

namespace App\Support;

use App\Models\PageView;
use App\Services\Analytics\GuestVisit;
use App\Services\Realtime\RealtimeTracker;
use Illuminate\Http\Request;

/** Reads a request to a guest page as the visit GuestFunnel counts. */
final class GuestVisits
{
    public static function of(Request $request): GuestVisit
    {
        return new GuestVisit(
            $request->userAgent(),
            RealtimeTracker::clientIp($request),
            // A page is asked for with a document's Accept header; a fetch() is not, and the
            // mailing list form is sent by one.
            PageView::isSuspiciousRequest($request, in_array($request->method(), ['GET', 'HEAD'], true)),
            $request->user(),
            // Truthiness, as the pages themselves decide whether they are an embed.
            (bool) $request->input('embed'),
            EmbedEventView::requested($request),
        );
    }

    /** The guest pages' beacon: no session behind it, so nobody is asked who is signed in. */
    public static function ofBeacon(Request $request): GuestVisit
    {
        return new GuestVisit(
            $request->userAgent(),
            RealtimeTracker::clientIp($request),
            PageView::isSuspiciousRequest($request, false),
        );
    }
}
