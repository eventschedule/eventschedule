<?php

namespace App\Support;

use App\Models\PageView;
use App\Services\Promotions\AdVisit;
use Illuminate\Http\Request;

/** Reads a request to a guest page as the visit an ad is chosen for. */
final class AdVisits
{
    public static function of(Request $request): AdVisit
    {
        return new AdVisit(
            userAgent: $request->userAgent(),
            address: PageView::clientIp($request),
            suspicious: PageView::isSuspiciousRequest($request),
            elsewhere: $request->boolean('embed') || $request->has('graphic'),
            customDomain: $request->attributes->has('custom_domain_host'),
            preview: $request->boolean('preview_ads'),
            privacySignal: $request->header('Sec-GPC') === '1',
            // A ROUTE parameter (/{slug}/{id}/{date}), not a query string.
            occurrence: $request->route('date') ?? $request->query('date'),
        );
    }
}
