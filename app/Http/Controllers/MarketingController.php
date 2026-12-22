<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TrackMarketingVisit;
use App\Models\PageView;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Marketing\ExampleSchedules;
use App\Services\Marketing\GitHubUtils;
use App\Services\Marketing\HeroExperiment;
use App\Services\Marketing\HomeQuotes;
use Illuminate\Http\Request;

/**
 * The marketing site's pages that need something worked out, and the beacons they send. A page that
 * only draws its view is a Route::view line in routes/web/marketing.php; the comparisons, the user
 * guide and finding events have controllers of their own.
 */
class MarketingController extends Controller
{
    /**
     * Home page
     */
    public function index()
    {
        $hero = HeroExperiment::forPage();

        return view('marketing.index', [
            'discoverEvents' => DiscoveryWalls::home(),
            // The homepage before this one, while the test between them runs (home-classic).
            'classicEvents' => $hero['both'] || $hero['page'] === HeroExperiment::PAGE_FULL ? DiscoveryWalls::classic() : collect(),
            'hero' => $hero,
            // The operator's quotes, nexus only: the homepage elsewhere is a selfhost's own.
            'homeQuotes' => config('app.is_nexus') ? HomeQuotes::forPage() : [],
        ]);
    }

    public function about()
    {
        return view('marketing.about', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * Why Create Account page
     */
    public function whyCreateAccount(Request $request)
    {
        if ($request->has('lang') && is_valid_language_code($request->lang)) {
            app()->setLocale($request->lang);
        }

        return view('marketing.why-create-account');
    }

    /**
     * Outlook / Microsoft Calendar page
     */
    public function outlookCalendar()
    {
        // The page is the integration's own pitch: with no Azure app on this install there is
        // nothing to sell, so it sends the visitor to the calendar sync page (a 302, not a 301:
        // the page comes back the day the keys are set). The sitemap leaves it out the same way.
        if (! outlook_sync_enabled()) {
            return redirect(url('/features/calendar-sync'));
        }

        return view('marketing.outlook-calendar');
    }

    /**
     * Open Source & API page
     */
    public function openSource()
    {
        return view('marketing.open-source', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * For Talent page
     */
    public function forTalent()
    {
        return view('marketing.for-talent', [
            'talentEvents' => DiscoveryWalls::talent(),
        ]);
    }

    /**
     * Contact page
     */
    public function contact()
    {
        return view('marketing.contact', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * Self-Host page
     */
    public function selfHost()
    {
        return view('marketing.selfhost', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * SaaS white-label page
     */
    public function saas()
    {
        return view('marketing.saas', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * Examples page: the demo schedules, on two walls of their own pictures
     */
    public function demos()
    {
        $categories = ExampleSchedules::byCategory();
        $allSchedules = collect($categories)->flatten(1);
        // What app:generate-example-shots wrote: the schedules' pictures at the size the wall
        // uses, and the photographs of their pages. Empty on an install that has not run it.
        $pictures = ExampleSchedules::shots();

        return view('marketing.demos', [
            'categories' => $categories,
            'scheduleCount' => $allSchedules->count(),
            'allSchedules' => $allSchedules->toArray(),
            'walls' => ExampleSchedules::walls($categories, $pictures['art']),
            'art' => $pictures['art'],
            'shots' => $pictures['shots'],
            'xray' => $pictures['xray'],
            'shotsDate' => $pictures['taken'],
        ]);
    }

    /**
     * Beacon target for the onboarding funnel's marketing page-view counters.
     *
     * Anonymous marketing HTML is cached at the edge (CacheableMarketingResponse), so a
     * cached page never reaches TrackMarketingVisit and the /admin/users funnel would
     * collapse to whatever the CDN happened to miss. layouts/marketing.blade.php therefore
     * sends the route name here once per page view, and the middleware stands down on any
     * response that shipped the beacon, so there is still exactly one writer per view.
     *
     * CSRF is excluded on the route: navigator.sendBeacon() cannot carry a token, and this
     * changes no state a token would protect - it moves a counter, behind the same
     * bot/suspicious-request filters and the same per-IP+UA daily dedup as before, plus a
     * rate limit. The route name is validated against the router rather than trusted.
     */
    public function recordVisit(Request $request)
    {
        abort_unless(config('app.is_nexus'), 404);

        $routeName = $request->input('route');
        $routeName = is_string($routeName) ? $routeName : null;

        if (! TrackMarketingVisit::isCountableRouteName($routeName)) {
            return response()->noContent(422);
        }

        TrackMarketingVisit::record($request, $routeName, expectDocumentAccept: false);

        return response()->noContent();
    }

    /**
     * Beacon target for the homepage headline test. Filtered exactly like the visit beacon
     * above (signed-in users, bots, requests that do not look like a browser), so the
     * per-variant visitor count and the site-wide one agree on who counts.
     *
     * Deduped per IP+UA per day, per event and variant, on the same daily-salted hash as the
     * site-wide visitor counter. The browser already sends each event once per session, but
     * its click flag is per TAB, and the endpoint is unauthenticated: without this, one
     * visitor with several tabs counted as several clicks, and anyone could POST clicks for
     * one variant and steer the traffic while it is still following clicks.
     */
    public function recordHeroEvent(Request $request)
    {
        abort_unless(config('app.is_nexus'), 404);

        $variant = $request->input('variant');
        $event = $request->input('event');

        if (! HeroExperiment::isVariant($variant) || ! is_string($event) || ! isset(HeroExperiment::EVENTS[$event])) {
            return response()->noContent(422);
        }

        if (! auth()->check()
            && ! PageView::isBot($request->userAgent())
            && ! PageView::isSuspiciousRequest($request, false)
            && PageView::isFirstDailyVisit('mkt_hero_'.$event.'_'.$variant, PageView::clientIp($request), $request->userAgent())) {
            HeroExperiment::recordEvent($variant, $event);
        }

        return response()->noContent();
    }
}
