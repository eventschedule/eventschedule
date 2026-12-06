<?php

namespace App\Http\Controllers;

use App\Services\AdminAlertService;
use App\Services\AppUpdateService;
use Codedge\Updater\UpdaterManager;
use Illuminate\Http\Request;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminAppUpdateController extends Controller
{
    /**
     * System > App Update.
     *
     * The docs and the marketing site have promised an update notice "in your admin panel"
     * for a long time; until now the only self-updater surface was Settings, which is where
     * issue #106 went looking and did not find it.
     *
     * abort(404) at runtime rather than a registration-time gate on the routes: phpunit pins
     * IS_NEXUS=true, and AdminAlertService::row() silently drops any alert whose route is not
     * registered, so a conditional registration would make the nav badge untestable and
     * absent with no error to follow.
     */
    public function appUpdate(UpdaterManager $updater, AppUpdateService $appUpdate)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (config('app.is_nexus')) {
            abort(404);
        }

        // The website's PHP, for an update later run from the command line; and what an update
        // left undone, for an install whose cron does not run (finishUpdate()).
        AppUpdateService::recordPhp('web');
        AppUpdateService::finishUpdate(fromPage: true);

        return view('admin.app-update', $appUpdate->pageData($updater));
    }

    /**
     * Apply an update from the admin panel.
     *
     * Deliberately not a redirect into AppController::update(): every exit of that method is
     * hardcoded to route('profile.edit').'#section-app', so an operator who started in /admin
     * would be thrown out to their profile settings. Both call the same service.
     */
    public function appUpdateRun(Request $request, UpdaterManager $updater, AppUpdateService $appUpdate)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (config('app.is_nexus')) {
            abort(404);
        }

        if (is_demo_mode()) {
            return redirect()->route('admin.app_update')->with('error', __('messages.demo_mode_restriction'));
        }

        $result = $appUpdate->startUpdate($updater);

        // The page that is watching asks how it is going, and loads again when it ends.
        if ($request->expectsJson()) {
            // An error it has no record of (one is already running, a lock that cannot be taken).
            if ($result['status'] === 'error' && $appUpdate->progressForPage() === null) {
                session()->flash('error', $result['message']);
            }

            return response()->json(['status' => $result['status']]);
        }

        // Files it cannot write: the page says so, with the commands, in place of the button.
        if (isset($result['blocked'])) {
            return redirect()->route('admin.app_update')->with(AppUpdateService::BLOCKED_FLASH, $result['blocked']);
        }

        return redirect()->route('admin.app_update')
            ->with(in_array($result['status'], ['updated', 'queued'], true) ? 'success' : 'error', $result['message']);
    }

    /**
     * Force a fresh lookup against GitHub. Throttled at the route, because unauthenticated
     * GitHub allows only 60 calls an hour for the whole install.
     */
    public function appUpdateCheck(UpdaterManager $updater, AppUpdateService $appUpdate)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (config('app.is_nexus')) {
            abort(404);
        }

        $available = $appUpdate->versionAvailable($updater, true);

        return redirect()->route('admin.app_update')
            ->with($available === null ? 'error' : 'success',
                $available === null ? __('messages.version_check_failed') : __('messages.version_checked'));
    }
}
