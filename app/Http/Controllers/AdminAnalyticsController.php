<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\AdminReportPeriods;
use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\Role;
use App\Models\RoleUser;
use App\Services\Demo\DemoService;
use Illuminate\Http\Request;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminAnalyticsController extends Controller
{
    use AdminReportPeriods;

    /**
     * Display the admin analytics page.
     */
    public function analytics(Request $request)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Get date range
        $range = $request->input('range', 'last_30_days');
        $dates = $this->getDateRange($range);
        $startDate = $dates['start'];
        $endDate = $dates['end'];

        // Traffic & Analytics
        $totalViews = AnalyticsDaily::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->whereDoesntHave('role', fn ($q) => $q->where('subdomain', DemoService::DEMO_ROLE_SUBDOMAIN)->orWhere('subdomain', 'like', 'demo-%'))
            ->selectRaw('SUM(desktop_views) as desktop, SUM(mobile_views) as mobile, SUM(tablet_views) as tablet, SUM(unknown_views) as unknown')
            ->first();

        $desktopViews = $totalViews->desktop ?? 0;
        $mobileViews = $totalViews->mobile ?? 0;
        $tabletViews = $totalViews->tablet ?? 0;
        $totalPageViews = $desktopViews + $mobileViews + $tabletViews + ($totalViews->unknown ?? 0);

        $trafficSources = AnalyticsReferrersDaily::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->whereDoesntHave('role', fn ($q) => $q->where('subdomain', DemoService::DEMO_ROLE_SUBDOMAIN)->orWhere('subdomain', 'like', 'demo-%'))
            ->selectRaw('source, SUM(views) as views')
            ->groupBy('source')
            ->pluck('views', 'source')
            ->toArray();

        $directViews = $trafficSources['direct'] ?? 0;
        $searchViews = $trafficSources['search'] ?? 0;
        $socialViews = $trafficSources['social'] ?? 0;
        $emailViews = $trafficSources['email'] ?? 0;
        $newsletterViews = $trafficSources['newsletter'] ?? 0;
        $otherViews = $trafficSources['other'] ?? 0;

        // Feature Adoption
        $totalSchedules = Role::whereNotNull('user_id')
            ->where(function ($query) {
                $query->whereNotNull('email_verified_at')
                    ->orWhereNotNull('phone_verified_at');
            })
            ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
            ->where('subdomain', 'not like', 'demo-%')
            ->count();

        $baseRoleQuery = Role::whereNotNull('user_id')
            ->where(function ($query) {
                $query->whereNotNull('email_verified_at')
                    ->orWhereNotNull('phone_verified_at');
            })
            ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
            ->where('subdomain', 'not like', 'demo-%');

        $googleCalendarEnabled = RoleUser::where('level', 'owner')
            ->whereNotNull('google_calendar_id')
            ->whereIn('role_id', (clone $baseRoleQuery)->select('id'))
            ->count();
        $stripeConnected = (clone $baseRoleQuery)->whereHas('user', function ($q) {
            $q->whereNotNull('stripe_account_id');
        })->count();
        $stripeOnboarded = (clone $baseRoleQuery)->whereHas('user', function ($q) {
            $q->whereNotNull('stripe_completed_at');
        })->count();
        $stripeEvents = (clone $baseRoleQuery)->whereHas('events', function ($q) {
            $q->where('payment_method', 'stripe');
        })->count();
        $customDomainEnabled = (clone $baseRoleQuery)->whereNotNull('custom_domain')->count();
        $customCssEnabled = (clone $baseRoleQuery)->whereNotNull('custom_css')->where('custom_css', '!=', '')->count();
        $newsletterEnabled = (clone $baseRoleQuery)->whereHas('newsletters', fn ($q) => $q->where('status', 'sent'))->count();
        $boostEnabled = (clone $baseRoleQuery)->whereHas('boostCampaigns')->count();

        $googleCalendarPercent = $totalSchedules > 0 ? round(($googleCalendarEnabled / $totalSchedules) * 100, 1) : 0;
        $stripeConnectedPercent = $totalSchedules > 0 ? round(($stripeConnected / $totalSchedules) * 100, 1) : 0;
        $stripeOnboardedPercent = $totalSchedules > 0 ? round(($stripeOnboarded / $totalSchedules) * 100, 1) : 0;
        $stripeEventsPercent = $totalSchedules > 0 ? round(($stripeEvents / $totalSchedules) * 100, 1) : 0;
        $customDomainPercent = $totalSchedules > 0 ? round(($customDomainEnabled / $totalSchedules) * 100, 1) : 0;
        $customCssPercent = $totalSchedules > 0 ? round(($customCssEnabled / $totalSchedules) * 100, 1) : 0;
        $newsletterPercent = $totalSchedules > 0 ? round(($newsletterEnabled / $totalSchedules) * 100, 1) : 0;
        $boostPercent = $totalSchedules > 0 ? round(($boostEnabled / $totalSchedules) * 100, 1) : 0;

        // Top schedules by event count (excluding demo roles)
        $topSchedulesByEvents = Role::withCount('events')
            ->where('subdomain', '!=', DemoService::DEMO_ROLE_SUBDOMAIN)
            ->where('subdomain', 'not like', 'demo-%')
            ->orderBy('events_count', 'desc')
            ->limit(10)
            ->get();

        return view('admin.analytics', compact(
            'totalPageViews',
            'desktopViews',
            'mobileViews',
            'tabletViews',
            'directViews',
            'searchViews',
            'socialViews',
            'emailViews',
            'newsletterViews',
            'otherViews',
            'googleCalendarEnabled',
            'stripeConnected',
            'stripeOnboarded',
            'stripeEvents',
            'customDomainEnabled',
            'customCssEnabled',
            'newsletterEnabled',
            'boostEnabled',
            'googleCalendarPercent',
            'stripeConnectedPercent',
            'stripeOnboardedPercent',
            'stripeEventsPercent',
            'customDomainPercent',
            'customCssPercent',
            'newsletterPercent',
            'boostPercent',
            'topSchedulesByEvents',
            'totalSchedules',
            'range'
        ));
    }
}
