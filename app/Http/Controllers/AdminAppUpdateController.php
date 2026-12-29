<?php

namespace App\Http\Controllers;

use App\Services\AppUpdateService;
use App\View\AppUpdatePanel;

/**
 * System > App Update, the admin's page for it. What its panel does is AppUpdateController's.
 */
class AdminAppUpdateController extends Controller
{
    /**
     * The docs and the marketing site have promised an update notice "in your admin panel"
     * for a long time; until now the only self-updater surface was Settings, which is where
     * issue #106 went looking and did not find it.
     *
     * abort(404) at runtime rather than a registration-time gate on the route: phpunit pins
     * IS_NEXUS=true, and AdminAlertService::row() silently drops any alert whose route is not
     * registered, so a conditional registration would make the nav badge untestable and
     * absent with no error to follow.
     */
    public function appUpdate(AppUpdatePanel $panel)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (config('app.is_nexus')) {
            abort(404);
        }

        return view('admin.app-update', $panel->data(auth()->user(), session(AppUpdateService::BLOCKED_FLASH)));
    }
}
