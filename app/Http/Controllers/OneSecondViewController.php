<?php

namespace App\Http\Controllers;

use App\Services\Analytics\GuestViewBeacon;
use App\Services\Analytics\OneSecondViews;
use App\Support\GuestVisits;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/guest-view-one-second - a guest page saying it has been on screen for one second. Part of
 * the measurement App\Services\Analytics\OneSecondViews describes, and goes with it. The same
 * envelope as GuestViewBeaconController, on a door of its own so that the view that counts is not
 * touched by it: the body is the page's signed context and nothing else.
 */
class OneSecondViewController extends Controller
{
    private const MAX_BODY = 2048;

    public function __invoke(Request $request): Response
    {
        $data = strlen($request->getContent()) <= self::MAX_BODY ? json_decode($request->getContent(), true) : null;

        if (! is_array($data) || ! is_array($data['c'] ?? null)) {
            return response()->noContent(422);
        }

        $fetchSite = $request->header('Sec-Fetch-Site');
        $sameOrigin = $fetchSite === null || $fetchSite === 'same-origin';
        $view = $sameOrigin && OneSecondViews::running() ? GuestViewBeacon::read($data['c']) : null;

        if ($view) {
            OneSecondViews::count($view['role'], GuestVisits::ofBeacon($request));
        }

        return response()->noContent();
    }
}
