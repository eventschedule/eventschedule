<?php

namespace App\Http\Controllers;

use App\Services\Marketing\ComparisonData;
use App\Services\Marketing\ComparisonHub;
use App\Services\Marketing\GitHubUtils;
use App\Services\Marketing\InstallClaims;
use App\Services\Marketing\ReplacementData;
use App\Services\Marketing\TicketFees;

/**
 * The pages that set the app beside another: the /compare hub, a page for each competitor and a page
 * for each tool it can stand in for. Which one is in the route's own defaults
 * (routes/web/marketing.php), where `php artisan sitemap:lastmod` reads it as well.
 */
class ComparisonController extends Controller
{
    /**
     * Compare page
     */
    public function index()
    {
        return view('marketing.compare', [
            'sections' => ComparisonHub::sections(),
            'headToHead' => ComparisonHub::headToHead(),
            'rates' => TicketFees::rates(),
            // The open-source card renders the live star badge, which is a
            // no-op without this and leaves the card visibly empty.
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * One competitor's page
     */
    public function competitor(string $competitor)
    {
        return view('marketing.compare-single', InstallClaims::shown(ComparisonData::for($competitor)));
    }

    /**
     * One replaced tool's page
     */
    public function tool(string $tool)
    {
        return view('marketing.replace-single', InstallClaims::shown(ReplacementData::for($tool)));
    }
}
