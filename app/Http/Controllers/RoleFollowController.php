<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\FollowSchedule;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Analytics\GuestFunnel;
use App\Services\Demo\DemoService;
use App\Services\Media\QrCodeUtils;
use App\Services\Schedules\BookingForm;
use App\Services\Schedules\ScheduleAccess;
use App\Support\GuestVisits;
use Illuminate\Http\Request;

/**
 * Following a schedule: follow and unfollow, the Following page and its bulk unfollow, and the QR
 * code that brings followers. Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleFollowController extends Controller
{
    use Traits\FindsDuplicateSchedules;

    /**
     * The follow address opened as a page: an old link, a bookmark, or something that only loads
     * it. Following shows a person's name and email to the schedule, so nothing is done here.
     */
    public function followLanding(Request $request, $subdomain)
    {
        return redirect(ScheduleAccess::findForGuestOrFail($subdomain)->getGuestUrl());
    }

    public function follow(Request $request, $subdomain, FollowSchedule $followSchedule)
    {
        // A deleted schedule, or an unpublished one to anybody outside it, answers as an unknown
        // subdomain does. This used to redirect, which told anybody who asked that it was there.
        $role = ScheduleAccess::findForGuestOrFail($subdomain);

        // Nobody may follow a placeholder from the outside, and this is a guard rather than a
        // missing button. isEditableBy() grants edit rights on an unclaimed schedule to anyone
        // who follows it, and canMergeRoles() needs no more than that - so a public Follow on a
        // published placeholder is a one-click path to editing, and then absorbing, a page about
        // a stranger. The curator who created the row does not come through here: EventRepo
        // attaches them as a follower at creation, which is what their cleanup rights hang off.
        // unfollow() is the other half of the reason - it soft-deletes an ownerless, email-less
        // role once the last pivot goes, so a follow-then-unfollow would delete the page.
        if ($role->is_deleted || ! $role->hasRealOwner()) {
            return redirect(app_url(route('following', [], false)))
                ->with('error', __('messages.invalid_request'));
        }

        if (! auth()->user()) {
            $lang = session()->has('translate') ? $role->translation_language_code : $role->language_code;

            return redirect_with_pending_action(
                app_url(route('sign_up', ['lang' => $lang], false)),
                [
                    'pending_follow' => $subdomain,
                    'pending_follow_consent_dismissed' => $request->boolean('follow_consent_dismissed'),
                ]
            );
        }

        $user = $request->user();

        // Prevent demo account from following other roles
        if (DemoService::isDemoUser($user)) {
            return redirect(app_url(route('following', [], false)))
                ->with('error', __('messages.demo_mode_restriction'));
        }

        if ($followSchedule->handle($user, $role, $request->boolean('follow_consent_dismissed'))) {
            // Not when this is the stop on the way to a booking request (HomeController sends
            // pending_request through here): that visitor asked to book, not to follow.
            if (! session()->has('pending_request')) {
                GuestFunnel::count('follow', GuestVisits::of($request), $role);
            }
        }

        session()->forget('pending_follow');

        if ($subdomain = session('pending_request')) {
            return $this->toBookingRequest($user, $subdomain);
        }

        return redirect(app_url(route('following', [], false)))
            ->with('message', str_replace(':name', $role->name, __('messages.followed_role')));
    }

    /**
     * The stop on the way to a booking request: on to the event form of a schedule the person can
     * book with (a venue to book a performer, a performer to book a venue or a curator), or to make one.
     */
    private function toBookingRequest($user, $subdomain)
    {
        $pendingRole = Role::whereSubdomain($subdomain)->first();

        $pendingData = [
            'pending_request' => $subdomain,
            'pending_request_allow_guest' => session('pending_request_allow_guest', $pendingRole ? ! (new BookingForm($pendingRole))->bookingFormRequiresAccount() : false),
            'pending_request_form' => session('pending_request_form', 'import'),
        ];

        if ($pendingRole && $pendingRole->isTalent()) {
            // Requesting a talent - need a venue schedule
            if ($user->venues()->count() == 0) {
                return redirect_with_pending_action(
                    app_url(route('new', ['type' => 'venue'], false)),
                    $pendingData
                );
            }
            $redirectRole = $user->venues()->first();
        } else {
            // Requesting a venue/curator - need a talent schedule
            if ($user->talents()->count() == 0) {
                return redirect_with_pending_action(
                    app_url(route('new', ['type' => 'talent'], false)),
                    $pendingData
                );
            }
            $redirectRole = $user->talents()->first();
        }

        return redirect_with_pending_action(
            app_url(route('event.create', ['subdomain' => $redirectRole->subdomain], false)),
            $pendingData
        );
    }

    public function unfollow(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        $user = $request->user();

        // A follower only. An owner or a team member leaves from the Team tab; taken off here,
        // an owner lost their own schedule and it could be marked deleted behind them.
        if ($user->isFollowing($role->subdomain)) {
            $user->roles()->detach($role->id);

            if (! $role->email && $role->users()->count() === 0) {
                $role->is_deleted = true;
                $role->save();
            }
        }

        return redirect(route('following'))
            ->with('message', str_replace(':name', $role->name, __('messages.unfollowed_role')));
    }

    public function bulkUnfollow(Request $request)
    {
        $subdomains = json_decode($request->input('subdomains', '[]'), true);
        $user = $request->user();
        $count = 0;

        foreach ($subdomains as $subdomain) {
            $role = Role::subdomain($subdomain)->first();
            if ($role && $user->isFollowing($role->subdomain)) {
                $user->roles()->detach($role->id);

                if (! $role->email && $role->users()->count() === 0) {
                    $role->is_deleted = true;
                    $role->save();
                }

                $count++;
            }
        }

        return redirect(route('following'))
            ->with('message', str_replace(':count', (string) $count, __('messages.unfollowed_roles_count')));
    }

    public function following()
    {
        $user = auth()->user();
        $filter = strtolower(request()->filter);
        $sortBy = request()->get('sort_by', 'name');
        $sortDir = request()->get('sort_dir', 'asc');

        // Whitelist allowed sort columns
        $allowedSortColumns = ['name', 'type', 'email', 'phone', 'website'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'name';
        }
        $sortDir = strtolower($sortDir) === 'desc' ? 'desc' : 'asc';

        $roleIds = $user->following()->pluck('roles.id');
        $query = Role::whereIn('id', $roleIds);

        if ($filter) {
            $query->where(function ($q) use ($filter) {
                $q->where('name', 'LIKE', "%{$filter}%")
                    ->orWhere('type', 'LIKE', "%{$filter}%")
                    ->orWhere('email', 'LIKE', "%{$filter}%")
                    ->orWhere('phone', 'LIKE', "%{$filter}%")
                    ->orWhere('website', 'LIKE', "%{$filter}%");
            });
        }

        $roles = $query->orderBy($sortBy, $sortDir)->get();

        // Get member calendar sync status for followed roles
        // Which of these the person may edit, asked once for the list: User::isEditor() is a query,
        // and the table asked it on every row. Same rule: an owner or admin place, while the plan
        // allows a team (planAllowsTeamAccess() reads subscription('default'), hence the eager load).
        $editableRoleIds = $user->editor()->whereIn('roles.id', $roleIds)->with('subscriptions')->get()
            ->filter(fn ($role) => $user->planAllowsTeamAccess($role))
            ->pluck('id')->all();

        $memberSyncCalendarIds = RoleUser::where('user_id', $user->id)
            ->whereIn('role_id', $roleIds)
            ->whereNotNull('google_calendar_id')
            ->pluck('google_calendar_id', 'role_id');

        // Possible duplicate venues, counted from exactly what the merge page this banner links
        // to will offer - so the number cannot disagree with the page, and "Not duplicates"
        // there actually silences it here. Not scoped to followed venues: duplicates land at
        // whatever level the flow that created them used.
        //
        // Only when the banner can actually render: the view hides it while a filter is set, and
        // the ajax branch returns the table partial, which has no banner. The filter box types
        // straight into that ajax branch, so without this the scan ran on every keystroke.
        $duplicateVenueCount = 0;
        $duplicateParticipantCount = 0;
        if (! request()->ajax() && ! $filter) {
            $duplicates = $this->userDuplicateGroupsByType($user, ['venue', 'talent']);
            foreach ($duplicates['venue'] as $group) {
                $duplicateVenueCount += count($group);
            }
            foreach ($duplicates['talent'] as $group) {
                $duplicateParticipantCount += count($group);
            }
        }

        $data = [
            'roles' => $roles,
            'sortBy' => $sortBy,
            'sortDir' => $sortDir,
            'memberSyncCalendarIds' => $memberSyncCalendarIds,
            'editableRoleIds' => $editableRoleIds,
            'duplicateVenueCount' => $duplicateVenueCount,
            'duplicateParticipantCount' => $duplicateParticipantCount,
        ];

        if (request()->ajax()) {
            return view('role/following_table', $data);
        }

        // The page a confirmed subscriber lands on after setting a password, and the one place in
        // the portal that is theirs: the offer to start a schedule of their own, for anybody who has
        // no place on one. Same rule as gettingStarted()'s bounce.
        $data['offerSchedule'] = ! is_demo_mode() && ! $user->member()->exists();

        return view('role/index', $data);
    }

    public function qrCode($subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();
        $url = $role->getGuestUrl(true) ?: $role->getGuestUrl();

        // ?subscribe=1 scrolls the guest page to the subscribe panel. Without it a scanned poster
        // lands a phone at the top of a forty-event calendar with the form somewhere below, which
        // is the whole reason this QR code has never produced an audience.
        $url .= (str_contains($url, '?') ? '&' : '?').'subscribe=1';

        return response(QrCodeUtils::png($url, 300))
            ->header('Content-Type', 'image/png')
            ->header('Content-Disposition', 'attachment; filename="qr-code.png"');
    }
}
