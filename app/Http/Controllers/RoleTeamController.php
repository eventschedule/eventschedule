<?php

namespace App\Http\Controllers;

use App\Actions\Schedules\AddTeamMember;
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
use App\Services\Install\ServerCommands;
use App\Services\Mail\InstallMail;
use App\Services\Messaging\SmsService;
use App\Services\Schedules\ScheduleTransferService;
use App\Services\Schedules\TeamInvites;
use App\Utils\UrlUtils;
use Illuminate\Http\RedirectResponse;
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
        $added = app(AddTeamMember::class)->handle($role, $data, $request->input('level'), $request->user());
        if ($added === null) {
            return redirect()->back()->with('error', __('messages.member_already_exists'));
        }
        $user = $added->user;
        $sendSms = $added->sendSms;
        $emailUpdateFailed = $added->emailUpdateFailed;
        $phoneAssignFailed = $added->phoneAssignFailed;
        $userFoundByPhone = $added->userFoundByPhone;

        $redirect = redirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']));

        if (! InstallMail::sends()) {
            return $this->passOn($redirect, $role, $user, $request->user());
        }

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

        if (! InstallMail::sends()) {
            return $this->passOn(redirect()->back(), $role, $user, $request->user());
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

    /**
     * Where no mail leaves, the Team tab says what to tell the new member, and gives the link that
     * sets their password where the person who invites them may hold one (TeamInvites).
     */
    private function passOn(RedirectResponse $to, Role $role, User $member, User $inviter): RedirectResponse
    {
        $link = TeamInvites::linkToPassOn($member, $role, $inviter);

        return $to->with('team_invite', [
            'title' => __($link !== null ? 'messages.no_mail_member_link_title' : 'messages.no_mail_member_added_title', ['name' => $member->name ?: $member->email]),
            'message' => __('messages.'.match (true) {
                $link !== null => 'no_mail_member_link',
                $member->isStub() => 'no_mail_member_needs_password',
                default => 'no_mail_member_has_account',
            }),
            'link' => $link,
            'command' => $link === null && $member->isStub() ? ServerCommands::setPassword($member->email) : null,
        ]);
    }
}
