<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Services\Admin\AuditService;
use App\Services\Growth\GrowthExportService;
use App\Services\Marketing\HeroExperiment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminGrowthController extends Controller
{
    use AdminReportPeriods;

    /**
     * Growth reporting: the onboarding funnel carried past "saved an event" into
     * activation and monetization. The full payload behind it is not downloadable from here:
     * it is pulled by `php artisan app:pull-growth` from GrowthDataController (see
     * docs/GROWTH_DATA.md).
     *
     * Hosted-only at runtime rather than at registration: a single-tenant selfhost has no
     * tiers and no subscriptions (actualPlanTier() short-circuits to enterprise), so every
     * monetization section would be empty or actively misleading.
     */
    public function growth(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        abort_unless(config('app.hosted'), 404);

        $range = $request->input('range', 'last_30_days');
        $dates = $this->getDateRange($range);

        // Read before the build, so a trial that starts while the page is being built moves the
        // stamp the page carries and is picked up by the next check rather than missed.
        $stamp = $this->growthState();

        // The open page's own redraw (growth.blade.php) takes the build lock the pull endpoint
        // holds (GrowthDataController), so a tab left open never builds beside a pull or beside
        // another tab. A redraw that finds it taken is skipped: the stamp it was answering stays
        // unseen, and the next check asks again. A person opening the page is never refused.
        $lock = null;
        if ($request->header(self::GROWTH_LIVE_HEADER) === '1') {
            $lock = Cache::lock(GrowthDataController::LOCK_KEY, GrowthDataController::LOCK_SECONDS);
            if (! $lock->get()) {
                return response('', 429, ['Retry-After' => '30']);
            }
        }

        try {
            $growth = app(GrowthExportService::class);
            // Not $full: the page renders none of the analysis-only sections.
            $data = $growth->build($dates['start'], $dates['end'], $dates['previous_start'], $dates['previous_end'], full: false);
        } finally {
            $lock?->release();
        }

        return view('admin.growth', [
            'range' => $range,
            'data' => $data,
            // Since the last reset rather than the selected range: the test decides on everything
            // it has seen since then. Only the nexus serves the homepage the test runs on. The
            // payload already carries it (null off the nexus), so it is not computed twice.
            'heroTest' => $data['hero_test'],
            'stamp' => $stamp,
        ]);
    }

    /** The header the growth page's live redraw sends, which makes its build take the lock. */
    public const GROWTH_LIVE_HEADER = 'X-Growth-Live';

    /**
     * What the open page asks every half minute: has a trial started or converted? Both write
     * the `subscriptions` table (a new row, or a status change that moves its updated_at), so the
     * stamp is that table alone. It used to take the newest user, schedule and sale as well, and
     * on hosted every checkout (abandoned ones too) and every buyer's account moved it, so nearly
     * every check rebuilt the whole payload. Cheap on purpose: one aggregate over a small table.
     *
     * Each check is an admin request, so it restarts the admin idle window like any other
     * (EnsureUserIsAdmin); the max-lifetime ceiling still ends it, as for /admin/support.
     */
    public function growthStamp(): JsonResponse
    {
        abort_unless(auth()->user()->isAdmin() && config('app.hosted'), 404);

        return response()->json(['stamp' => $this->growthState()]);
    }

    private function growthState(): string
    {
        $subscriptions = DB::table('subscriptions')
            ->selectRaw("COUNT(*) AS n, MAX(id) AS id, MAX(updated_at) AS at, SUM(stripe_status = 'trialing') AS trialing")
            ->first();

        return md5(implode('|', [
            $subscriptions->n ?? 0, $subscriptions->id ?? 0, $subscriptions->at ?? '', $subscriptions->trialing ?? 0,
        ]));
    }

    /**
     * Start the homepage headline test over from zero. See HeroExperiment::reset() for what is
     * kept and what is cleared.
     */
    public function growthResetHeroTest(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        abort_unless(config('app.hosted') && config('app.is_nexus'), 404);

        HeroExperiment::reset();

        AuditService::log(
            AuditService::ADMIN_UPDATE,
            auth()->id(),
            null,
            null,
            null,
            null,
            'Reset the homepage headline test',
        );

        $range = $request->input('range');

        return redirect(route('admin.growth', is_string($range) && $range !== '' ? ['range' => $range] : []).'#hero-test')
            ->with('message', __('messages.hero_test_reset_done'));
    }

    /**
     * End the homepage's page round on one of its two pages (HeroExperiment::end()): from then on
     * every visitor is given that page and the other is no longer printed. Ending it on today's
     * page is also the switch that takes the light page off at once. Reset starts the round over.
     */
    public function growthEndHeroTest(Request $request): RedirectResponse
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }
        abort_unless(config('app.hosted') && config('app.is_nexus'), 404);

        $key = $request->input('variant');
        $range = $request->input('range');
        $back = route('admin.growth', is_string($range) && $range !== '' ? ['range' => $range] : []).'#hero-test';

        if (! is_string($key) || ! HeroExperiment::end($key)) {
            return redirect($back)->with('error', __('messages.invalid_request'));
        }

        AuditService::log(
            AuditService::ADMIN_UPDATE,
            auth()->id(),
            null,
            null,
            null,
            null,
            'Ended the homepage test on '.$key,
        );

        return redirect($back)->with('message', __('messages.hero_test_ended_done'));
    }
}
