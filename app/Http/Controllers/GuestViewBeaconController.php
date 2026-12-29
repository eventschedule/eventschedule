<?php

namespace App\Http\Controllers;

use App\Services\Analytics\AnalyticsService;
use App\Services\Analytics\GuestViewBeacon;
use App\Support\GuestVisits;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/guest-view - a guest page saying that somebody has it open, which is what counts a page
 * view (App\Services\Analytics\GuestViewBeacon, sent by partials/guest-view).
 *
 * In routes/api.php for the reason the Realtime beacon is: no session, no cookies, no CSRF, and it
 * answers same-origin on every host. The body is the page's own signed context ("c"), the address
 * the visitor came from ("r") and the campaign fields of the page's address ("q"): what the page's
 * request itself used to be read for. No identifier is sent, and what is kept is a day's totals.
 *
 * Always 204 for a well-formed body, counted or not, so the page learns nothing from the answer.
 */
class GuestViewBeaconController extends Controller
{
    private const MAX_BODY = 8192;

    public function store(Request $request, AnalyticsService $analytics): Response
    {
        $data = strlen($request->getContent()) <= self::MAX_BODY ? json_decode($request->getContent(), true) : null;

        if (! is_array($data) || ! is_array($data['c'] ?? null)) {
            return response()->noContent(422);
        }

        // Same-origin always, as the page's address for it has no host. Browsers too old to send
        // the header are let through, as the other two beacons let them.
        $fetchSite = $request->header('Sec-Fetch-Site');
        $view = $fetchSite === null || $fetchSite === 'same-origin' ? GuestViewBeacon::read($data['c']) : null;

        if ($view) {
            $referrer = $data['r'] ?? null;
            $query = is_array($data['q'] ?? null) ? $data['q'] : [];

            $counted = $analytics->recordView($view['role'], $view['event'], GuestVisits::ofBeacon(
                $request,
                is_string($referrer) && $referrer !== '' ? mb_substr($referrer, 0, 2000) : null,
                array_filter(
                    array_intersect_key($query, array_flip(GuestViewBeacon::QUERY)),
                    fn ($value) => is_string($value) && $value !== ''
                ),
            ), $view['source']);

            if ($counted) {
                GuestViewBeacon::markStarted();
            }
        }

        return response()->noContent();
    }
}
