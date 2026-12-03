<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Models\Event;
use App\Models\EventPart;
use App\Models\EventRole;
use App\Models\Role;
use App\View\Admin\UsagePage;
use Illuminate\Http\Request;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminUsageController extends Controller
{
    use AdminReportPeriods;

    /**
     * Display the admin usage page.
     */
    public function usage(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Get date range
        $range = $request->input('range', 'last_30_days');
        $dates = $this->getDateRange($range);

        return view('admin.usage', (new UsagePage)->load($range, $dates));
    }

    /**
     * Retry translation for a stuck record by resetting translation_attempts to 0.
     */
    public function retryTranslation(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return response()->json(['error' => 'Not authorized'], 403);
        }

        $type = $request->input('type');
        $id = $request->input('id');

        $model = match ($type) {
            'role' => Role::find($id),
            'event' => Event::find($id),
            'event_part' => EventPart::find($id),
            'event_role' => EventRole::find($id),
            default => null,
        };

        if (! $model) {
            return response()->json(['error' => 'Record not found'], 404);
        }

        $model->translation_attempts = 0;
        $model->save();

        return response()->json(['success' => true]);
    }
}
