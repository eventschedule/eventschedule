<?php

namespace App\Actions\Schedules;

use App\Jobs\SendQueuedSms;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Notifications\AddedMemberNotification;
use App\Services\Admin\AuditService;
use App\Services\Messaging\SmsService;
use App\Utils\PhoneUtils;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * A person is added to a schedule's team (RoleTeamController::storeMember()). They are found by the
 * address typed, then by the number; a waiting account found by its number takes the address typed
 * when it is on no other team; somebody new gets a waiting account of their own; an account with no
 * number is given the one typed when nobody else has it. A follower is promoted in place, anyone else
 * is attached at the level asked for (admin unless viewer). They are invited by text where
 * SmsService allows one, by email otherwise, and the add is audited. The door decides who may add
 * and whether the plan and the team's size allow it, and words the outcome.
 */
final class AddTeamMember
{
    /**
     * @param  array{name: string, email: string, phone?: ?string}  $data  the validated form
     * @return ?AddedTeamMember null when the person is on the team already, and nothing was changed
     */
    public function handle(Role $role, array $data, mixed $requestedLevel, User $inviter): ?AddedTeamMember
    {
        $user = User::whereEmail($data['email'])->first();

        $userFoundByPhone = false;
        if (! $user && ! empty($data['phone'])) {
            $user = User::where('phone', PhoneUtils::normalize($data['phone']))->first();
            if ($user) {
                $userFoundByPhone = true;
            }
        }

        if ($user && $user->isMember($role->subdomain)) {
            return null;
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
            $user->timezone = $inviter->timezone;
            $user->language_code = $inviter->language_code;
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

        $level = in_array($requestedLevel, ['admin', 'viewer']) ? $requestedLevel : 'admin';

        if ($user->isFollowing($role->subdomain)) {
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
            Notification::send($user, new AddedMemberNotification($role, $user, $inviter));
        }

        AuditService::log(AuditService::SCHEDULE_MEMBER_ADD, $inviter->id, 'Role', $role->id, null, null, $user->name);

        return new AddedTeamMember($user, $sendSms, $emailUpdateFailed, $phoneAssignFailed, $userFoundByPhone);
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
}
