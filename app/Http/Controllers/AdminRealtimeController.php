<?php

namespace App\Http\Controllers;

use App\Models\RealtimeHit;
use App\Models\Setting;
use App\Services\Admin\AuditService;
use App\Services\Realtime\RealtimeDashboard;
use App\Services\Realtime\RealtimeSoFar;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Realtime\RealtimeTrends;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The live part of /admin/dashboard, which was /admin/realtime until 2026-10 (the page itself is
 * AdminDashboardController's): its polled JSON, its Trends card, and the install-wide switches
 * (Realtime itself, and whether schedule owners get the part about their own pages, which
 * RealtimeController serves).
 *
 * Inside the `admin` middleware like /admin/translations: a lapsed re-auth window answers the poll
 * with 423, which the page turns into a "confirm your password to keep it live" panel, and
 * AdminReauthUtils' fixed ceiling bounds how long polling can keep the window sliding.
 */
class AdminRealtimeController extends Controller
{
    public function data(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        RealtimeTracker::pruneIfDue();

        return response()->json(RealtimeDashboard::fromQuery($request->query())->payload());
    }

    /**
     * The Trends card, for the range it asks (24h, 7d or 30d). Its own address, not part of the
     * poll: it changes by the hour, and the poll runs every ten seconds.
     */
    public function trends(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        return response()->json((new RealtimeTrends(RealtimeTrends::range($request->query('range')), null, $request->user()->timezone))->cached());
    }

    /**
     * The "So far today, against before" card (RealtimeSoFar): today hour by hour against
     * yesterday and a usual day of the same weekday. Its own address, asked once a minute at most.
     */
    public function soFar(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        return response()->json((new RealtimeSoFar(null, $request->user()->timezone, RealtimeSoFar::period($request->query('period'))))->cached());
    }

    /**
     * Top pages, Sources and Countries over a longer range than the live half hour, from the
     * hourly totals (RealtimeDashboard::rangeBreakdowns()). A range it does not know is 24 hours.
     */
    public function breakdowns(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if (! RealtimeTracker::enabled()) {
            return response()->json(['state' => 'off']);
        }

        $range = RealtimeDashboard::cardsRange($request->query('range'));

        return response()->json((new RealtimeDashboard)->rangeBreakdowns($range === '30m' ? '24h' : $range));
    }

    /**
     * Its own route, never the shared admin.settings.update: that one overwrites the custom
     * header and footer code unless the federation card's marker field is present.
     *
     * Stored as '1'/'0', never null, because Setting::get() returns the default for null and the
     * default is ON for the nexus - a null "off" could not be saved there.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        if (is_demo_mode()) {
            return redirect()->route('admin.settings')->with('error', __('messages.demo_mode_settings_disabled'));
        }

        $wasEnabled = RealtimeTracker::enabled();
        $enabled = $request->boolean('realtime_enabled');

        Setting::set('realtime_enabled', $enabled ? '1' : '0');

        if ($enabled && ! $wasEnabled) {
            Setting::set('realtime_enabled_at', (string) now()->getTimestamp());
        }

        // Whether schedule owners see their own pages' traffic on the Realtime tab of /analytics. Written only when the
        // form that showed the switch was the one posted: absent is not "off", and a client that
        // sends the first switch alone must not take the live view away from every organizer.
        $ownerViewBefore = RealtimeTracker::ownerViewSetting();
        $ownerView = $request->has('realtime_owner_view_submitted')
            ? $request->boolean('realtime_owner_view')
            : $ownerViewBefore;

        if ($ownerView !== $ownerViewBefore) {
            Setting::set('realtime_owner_view', $ownerView ? '1' : '0');
        }

        // Nothing to record about WHEN the view came on. The cookie notice names organizers
        // exactly while both switches are on, and each choice records whether the notice it was
        // made on did (RealtimeTracker::consentCoversOrganizers()), so a choice made while the
        // view was off never lists anyone, whatever the order of saves.

        if (! $enabled) {
            // Saved as off first, so a beacon arriving mid-purge is already refused. Batched
            // DELETE rather than TRUNCATE, which commits implicitly.
            do {
                $ids = DB::table('realtime_hits')->orderBy('id')->limit(5000)->pluck('id');
                if ($ids->isNotEmpty()) {
                    RealtimeHit::whereIn('id', $ids->all())->delete();
                }
            } while ($ids->count() === 5000);
        }

        AuditService::log(
            AuditService::ADMIN_SETTINGS_UPDATE,
            $request->user()->id,
            null,
            null,
            ['realtime_enabled' => $wasEnabled ? '1' : '0', 'realtime_owner_view' => $ownerViewBefore ? '1' : '0'],
            ['realtime_enabled' => $enabled ? '1' : '0', 'realtime_owner_view' => $ownerView ? '1' : '0'],
            'Updated realtime visitor settings',
        );

        return redirect()->to(route('admin.settings').'#realtime')->with('success', __('messages.settings_saved'));
    }
}
