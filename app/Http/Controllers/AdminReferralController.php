<?php

namespace App\Http\Controllers;

use App\Models\Referral;
use Illuminate\Http\Request;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminReferralController extends Controller
{
    /**
     * Display the admin referrals page.
     */
    public function referrals(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $statusFilter = $request->input('status');

        $totalReferrals = Referral::count();
        $credited = Referral::where('status', 'credited')->count();
        $qualified = Referral::where('status', 'qualified')->count();
        $subscribed = Referral::where('status', 'subscribed')->count();
        $pending = Referral::where('status', 'pending')->count();
        $expired = Referral::where('status', 'expired')->count();

        $conversionRate = $totalReferrals > 0
            ? round(($credited + $qualified + $subscribed) / $totalReferrals * 100, 1)
            : 0;

        $query = Referral::with('referrer', 'referredUser', 'referredRole', 'creditedRole')
            ->orderByDesc('created_at');

        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        $referrals = $query->paginate(50)->withQueryString();

        return view('admin.referrals', [
            'totalReferrals' => $totalReferrals,
            'credited' => $credited,
            'qualified' => $qualified,
            'subscribed' => $subscribed,
            'pending' => $pending,
            'expired' => $expired,
            'conversionRate' => $conversionRate,
            'referrals' => $referrals,
            'statusFilter' => $statusFilter,
        ]);
    }
}
