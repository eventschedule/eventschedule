<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\View\Admin\UsersPage;
use Illuminate\Http\Request;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminUserController extends Controller
{
    use AdminReportPeriods;

    /**
     * Display the admin users page.
     */
    public function users(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Get date range
        $range = $request->input('range', 'last_30_days');
        $dates = $this->getDateRange($range);

        return view('admin.users', (new UsersPage)->load($range, $dates));
    }
}
