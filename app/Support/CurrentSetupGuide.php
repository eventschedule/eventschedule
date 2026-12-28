<?php

namespace App\Support;

use App\Services\Dashboard\SetupGuideOnPage;
use App\Services\Dashboard\SetupGuideVisit;
use Illuminate\Http\Request;

/**
 * The setup guide of whoever is signed in, on the page being asked for: read off the request and
 * its session once, and kept on the REQUEST, not in a static or the container. A feature test
 * makes several requests against one application instance, and a guide remembered from the first
 * would answer for the rest.
 */
final class CurrentSetupGuide
{
    private const KEY = 'setup_guide.on_page';

    public static function of(Request $request): SetupGuideOnPage
    {
        if (! $request->attributes->has(self::KEY)) {
            $request->attributes->set(self::KEY, new SetupGuideOnPage(self::visit($request), $request->user()));
        }

        return $request->attributes->get(self::KEY);
    }

    public static function visit(Request $request): SetupGuideVisit
    {
        $route = $request->route();

        return new SetupGuideVisit(
            routeName: $route?->getName(),
            subdomain: $route?->parameter('subdomain'),
            tab: $route?->parameter('tab'),
            installationPage: $request->is('admin', 'admin/*'),
            hasPendingRequest: (bool) session('pending_request'),
            finishedRoleId: (int) session('setup_guide_finished'),
            fromWizard: (bool) session('onboarding_event_redirect'),
            fromImport: is_array(session('events_imported')),
            fromEvent: (bool) session('setup_guide_saved') || is_array(session('first_event_created')),
        );
    }
}
