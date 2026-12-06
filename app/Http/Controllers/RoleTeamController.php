<?php

namespace App\Http\Controllers;

use App\Http\Requests\MemberAddRequest;
use App\Jobs\SendQueuedSms;
use App\Models\CalendarSync;
use App\Models\EventFeed;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Notifications\AddedMemberNotification;
use App\Services\Admin\AuditService;
use App\Services\Appointments\AppointmentHostService;
use App\Services\Messaging\SmsService;
use App\Services\Schedules\ScheduleTransferService;
use App\Utils\PhoneUtils;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * A schedule's team: adding a member, their level, removing them and resending their invitation.
 * Moved verbatim out of RoleController (docs/REFACTOR_PLAN.md, S2.6).
 */
class RoleTeamController extends Controller
{
    public function createMember(Request $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMembers', $role);

        if (! $role->isEnterprise()) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'team'])
                ->with('error', __('messages.upgrade_to_enterprise'));
        }

        if (config('app.hosted') && $role->members()->count() >= 5) {
            return redirect()->route('role.view_admin', ['subdomain' => $subdomain, 'tab' => 'team'])
                ->with('error', __('messages.team_member_limit'));
        }

        $data = [
            'role' => $role,
            'title' => __('messages.add_member'),
        ];

        return view('role/add-member', $data);
    }

    /**
     * Whether a new member is invited by text rather than by email: only a stub (or an
     * unverified account found by its number), and never a +1 number, which our A2P 10DLC
     * campaign does not cover for a text the person did not ask for (SmsService::mayNotify()).
     */
    private function invitesByText(User $user, bool $isNewStub, bool $userFoundByPhone): bool
    {
        return $user->phone && SmsService::isConfigured() && config('app.hosted')
            && SmsService::mayNotify($user->phone)
            && ($isNewStub || $userFoundByPhone)
            && ($isNewStub || (! $user->email_verified_at && ! $user->hasVerifiedPhone()));
    }

    public function storeMember(MemberAddRequest $request, $subdomain)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMembers', $role);

        if (! $role->isEnterprise()) {
            return redirect()->back()->with('error', __('messages.upgrade_to_enterprise'));
        } elseif (! $role->isClaimed()) {
            return redirect()->back()->with('error', __('messages.email_not_verified'));
        }

        if (config('app.hosted') && $role->members()->count() >= 5) {
            return redirect()->back()->with('error', __('messages.team_member_limit'));
        }

        $data = $request->validated();
        $user = User::whereEmail($data['email'])->first();

        $userFoundByPhone = false;
        if (! $user && ! empty($data['phone'])) {
            $user = User::where('phone', PhoneUtils::normalize($data['phone']))->first();
            if ($user) {
                $userFoundByPhone = true;
            }
        }

        if ($user && $user->isMember($subdomain)) {
            return redirect()->back()->with('error', __('messages.member_already_exists'));
        }

        // Update stub's email to match admin input so the invite goes to the right address
        // (after membership check to avoid side effects on early return)
        // Only update if the stub has no other team memberships (besides this schedule) to avoid corrupting another invite
        $emailUpdateFailed = false;
        if ($user && $userFoundByPhone && ! empty($data['phone']) && $user->isStub() && $user->email !== strtolower($data['email'])) {
            if ($user->roles()->where('roles.id', '!=', $role->id)->count() === 0) {
                try {
                    $user->email = strtolower($data['email']);
                    $user->saveQuietly();
                } catch (QueryException $e) {
                    report($e);
                    $user->refresh();
                    $emailUpdateFailed = true;
                }
            } else {
                $emailUpdateFailed = true;
            }
        }

        $isNewStub = false;
        $phoneAssignFailed = false;
        if (! $user) {
            $isNewStub = true;
            $user = new User;
            $user->email = strtolower($data['email']);
            $user->name = $data['name'];
            $user->password = null;
            $user->timezone = $request->user()->timezone;
            $user->language_code = $request->user()->language_code;
            // Invited members run someone else's schedule; keep them out of the
            // organizer onboarding funnel (selfhost verifies these immediately)
            $user->signup_intent = 'team';

            if (! config('app.hosted')) {
                $user->email_verified_at = now();
            }

            if (! empty($data['phone'])) {
                $user->phone = $data['phone'];
            }

            try {
                $user->save();
            } catch (QueryException $e) {
                if (! empty($data['phone'])) {
                    report($e);
                    $user->phone = null;
                    try {
                        $user->save();
                    } catch (QueryException $e2) {
                        throw $e;
                    }
                    $phoneAssignFailed = true;
                } else {
                    throw $e;
                }
            }
        } elseif (! $user->phone && ! empty($data['phone'])) {
            if (! User::where('phone', PhoneUtils::normalize($data['phone']))->where('id', '!=', $user->id)->exists()) {
                try {
                    $user->phone = $data['phone'];
                    $user->save();
                } catch (QueryException $e) {
                    report($e);
                    $user->refresh();
                    $phoneAssignFailed = true;
                }
            } else {
                $phoneAssignFailed = true;
            }
        }

        $level = in_array($request->input('level'), ['admin', 'viewer']) ? $request->input('level') : 'admin';

        if ($user->isFollowing($subdomain)) {
            $roleUser = RoleUser::where('user_id', $user->id)
                ->where('role_id', $role->id)
                ->first();

            $roleUser->level = $level;
            $roleUser->save();

        } else {
            $user->roles()->attach($role->id, ['level' => $level, 'created_at' => now()]);
        }

        $sendSms = $this->invitesByText($user, $isNewStub, $userFoundByPhone);
        if ($sendSms) {
            $token = Str::random(40);
            Cache::put('sms_signup_'.$token, $user->phone, now()->addDays(30));
            $signupUrl = route('sign_up', ['sms_token' => $token]);
            $safeName = str_replace(["\r", "\n"], ' ', Str::limit($role->name, 60));
            $message = __('messages.sms_member_invite', ['name' => $safeName, 'url' => $signupUrl]);
            SendQueuedSms::dispatch($user->phone, $message);
        } else {
            Notification::send($user, new AddedMemberNotification($role, $user, $request->user()));
        }

        AuditService::log(AuditService::SCHEDULE_MEMBER_ADD, auth()->id(), 'Role', $role->id, null, null, $user->name);

        $redirect = redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']));

        if ($phoneAssignFailed) {
            return $redirect->with('warning', __('messages.member_added_phone_failed'));
        }

        if ($sendSms) {
            if ($emailUpdateFailed) {
                return $redirect->with('warning', __('messages.member_added_sms_email_not_updated'));
            }

            return $redirect->with('message', __('messages.member_added_sms_sent'));
        }

        if ($emailUpdateFailed) {
            return $redirect->with('warning', __('messages.member_added_email_failed'));
        }

        if ($userFoundByPhone && ! $user->isStub() && $user->email !== strtolower($data['email'])) {
            return $redirect->with('warning', __('messages.member_added_different_email', ['email' => $user->email]));
        }

        return $redirect->with('message', __('messages.member_added'));
    }

    public function removeMember(Request $request, $subdomain, $hash)
    {
        $userId = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();

        // Allow members to remove themselves, but only the owner can remove others
        if ($userId == auth()->id()) {
            if (! auth()->user()->isMember($subdomain)) {
                return redirect()->back()->with('error', __('messages.not_authorized'));
            }
        } else {
            $this->authorize('manageMemberLevels', $role);
        }

        if ($userId == $role->user_id) {
            return redirect()->back()->with('error', __('messages.cannot_remove_owner'));
        }

        $roleUser = RoleUser::where('user_id', $userId)
            ->where('role_id', $role->id)
            ->first();

        if (! $roleUser) {
            return redirect()->back()->with('error', __('messages.not_found'));
        }

        // Clean up member calendar sync records
        CalendarSync::where('user_id', $userId)
            ->where('role_id', $role->id)
            ->delete();

        $roleUser->delete();

        // The events they made here pass to the owner (not one that has taken money).
        app(ScheduleTransferService::class)->handOverEventsOf((int) $userId, $role);

        // Appointment types they hosted here are switched off and the owner is told.
        app(AppointmentHostService::class)->releaseHost($role, (int) $userId);

        // A feed this member added goes on reading an address only they chose. It waits until
        // somebody still on the team looks at it.
        EventFeed::pauseWhere(
            fn ($query) => $query->where('role_id', $role->id)->where('added_by', $userId),
            EventFeed::PAUSED_MEMBER_LEFT
        );

        AuditService::log(AuditService::SCHEDULE_MEMBER_REMOVE, auth()->id(), 'Role', $role->id, null, null, 'user_id:'.$userId);

        // If user removed themselves, redirect to home instead of team page
        if ($userId == auth()->id()) {
            return redirect(route('home'))
                ->with('message', __('messages.removed_member'));
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))
            ->with('message', __('messages.removed_member'));
    }

    public function updateMemberLevel(Request $request, $subdomain, $hash)
    {
        $userId = UrlUtils::decodeId($hash);
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMemberLevels', $role);

        $request->validate([
            'level' => ['required', 'in:admin,viewer'],
        ]);

        if ($userId == $role->user_id) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $roleUser = RoleUser::where('user_id', $userId)
            ->where('role_id', $role->id)
            ->first();

        if (! $roleUser || $roleUser->level == 'owner') {
            return redirect()->back()->with('error', __('messages.not_found'));
        }

        $roleUser->level = $request->level;
        $roleUser->save();

        // A viewer runs nothing here any more: as for somebody who leaves.
        if ($roleUser->level === 'viewer') {
            app(ScheduleTransferService::class)->handOverEventsOf((int) $userId, $role);

            // Nor hosts appointments, whose bookings a viewer could not see. Its own call, not
            // part of handOverEventsOf(), which other paths run for other reasons.
            app(AppointmentHostService::class)->releaseHost($role, (int) $userId);
        }

        return redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))
            ->with('message', __('messages.member_level_updated'));
    }

    public function resendInvite(Request $request, $subdomain, $hash)
    {
        $role = Role::subdomain($subdomain)->firstOrFail();

        $this->authorize('manageMembers', $role);
        $userId = UrlUtils::decodeId($hash);
        $user = User::findOrFail($userId);

        // Verify the user is actually a member of this schedule
        if (! $user->roles()->where('roles.id', $role->id)->exists()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        // Don't resend if user has already signed up
        if (! $user->isStub()) {
            return redirect()->back()->with('error', __('messages.member_already_signed_up'));
        }

        // Send SMS if user has phone and SMS is configured, otherwise send email
        if ($request->input('via') === 'sms' && $user->phone && SmsService::isConfigured() && config('app.hosted')
            && SmsService::mayNotify($user->phone)) {
            $token = Str::random(40);
            Cache::put('sms_signup_'.$token, $user->phone, now()->addDays(30));
            $signupUrl = route('sign_up', ['sms_token' => $token]);
            $safeName = str_replace(["\r", "\n"], ' ', Str::limit($role->name, 60));
            $message = __('messages.sms_member_invite', ['name' => $safeName, 'url' => $signupUrl]);
            SendQueuedSms::dispatch($user->phone, $message);

            return redirect()->back()->with('message', __('messages.invite_resent'));
        } else {
            Notification::send($user, new AddedMemberNotification($role, $user, $request->user()));
        }

        return redirect()->back()->with('message', __('messages.invite_resent'));
    }
}
