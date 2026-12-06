<?php

namespace App\Services\Accounts;

use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Appointments\AppointmentHostService;
use App\Utils\PhoneUtils;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * What an account takes over once it has proved an address or a phone number: the placeholder
 * schedules carrying its verified email (claimRolesByEmail()), one placeholder through the claim page
 * or either of those (claimSchedule(), the single definition of what claiming writes, which keeps the
 * schedules already listing the act listing it), the guest purchases made with its verified address
 * (claimSalesByEmail()), and, for a verified phone, the stub accounts, hosted appointment types and
 * placeholder schedules carrying that number (claimRolesByPhone(), which locks users before roles).
 * Built with the account. Moved verbatim from App\Models\User (REFACTOR_PLAN.md P-B).
 */
final class AccountClaims
{
    public function __construct(private User $user) {}

    /**
     * Adopt every ownerless schedule carrying this account's verified email address.
     *
     * This logic is not new - VerifyEmailController has run it since schedules could be
     * auto-created - but it was only ever reachable from the email-verification LINK, and
     * the sign-up (Actions\Accounts\RegisterUser) marks a new account verified inline the moment the six-digit code
     * checks out. That guard condition is `(hosted && !testing) || !hosted || testing`, which is
     * true for every combination, so every signup takes the inline path and the link is never
     * sent. The claim therefore never ran for the one person it was written for: the act clicking
     * the ClaimRole invitation we mailed them. The phone twin below IS wired into registration,
     * which is why the SMS invitation works and the email one does not.
     *
     * Deliberately NOT bounded to schedules created in the last year, unlike claimRolesByPhone().
     * The backlog of placeholders is years deep and reaching it is the point; a stale row here is
     * a page nobody has ever been able to see, not a stale credential.
     *
     * Callers do not pass an address. The only address this may ever act on is the account's own,
     * already-verified one - a parameter would be a way to get that wrong.
     */
    public function claimRolesByEmail(): bool
    {
        if (! $this->user->email || ! $this->user->hasVerifiedEmail()) {
            return false;
        }

        // Full SELECT, deliberately: Role::saving recomputes description_html and its three
        // siblings from in-memory attributes on every save, so narrowing the columns here to the
        // ones a claim touches would write NULL over the placeholder's description.
        $claimed = false;

        foreach (Role::whereEmail($this->user->email)->claimable()->get() as $role) {
            $claimed = $this->claimSchedule($role) || $claimed;
        }

        return $claimed;
    }

    /**
     * Keep the schedules that were already listing this act listing it.
     *
     * Without this, claiming silently breaks the relationship that produced the claim.
     * autoAcceptsEventFrom() short-circuits to true while user_id is null, so everything a
     * promoter adds to a placeholder is accepted; the moment it has an owner that stops, and for a
     * TALENT schedule getRequireApprovalAttribute() forces require_approval true regardless of the
     * column, so the pre-approved list is the only route back. role/edit.blade.php hides both that
     * toggle and this list from talent, so the new owner cannot even switch it on: they would
     * simply find the promoter's next date sitting in a request queue with no explanation, and the
     * promoter would see nothing at all.
     *
     * Only schedules that ALREADY had an accepted event here are added, so this preserves what the
     * page did yesterday rather than granting anything new. Anyone else still has to ask.
     */
    private function preserveExistingListers(Role $role): void
    {
        $subdomains = Role::query()
            ->whereIn('id', $role->events()->wherePivot('is_accepted', true)->pluck('events.creator_role_id')->filter()->unique())
            ->where('id', '!=', $role->id)
            ->pluck('subdomain')
            ->all();

        if (! $subdomains) {
            return;
        }

        $role->approved_subdomains = array_values(array_unique(array_merge($role->approved_subdomains ?: [], $subdomains)));
        $role->saveQuietly();
    }

    /**
     * Take ownership of one placeholder. The single definition of what claiming writes.
     *
     * $channel names the contact that was proved, and therefore which stamp to set. Proving it is
     * the CALLER's job and the bar differs by door: registration and email verification prove the
     * address by owning the account it belongs to, while the claim page proves it with a code sent
     * to the address on the ROW. What must never differ is the writes, which is why they live here
     * rather than in a fourth copy.
     *
     * Re-reads claimable() inside the lock instead of trusting what the caller saw. Two people can
     * hold a valid code for the same page at the same moment, and the second has to lose rather
     * than overwrite user_id.
     */
    public function claimSchedule(Role $role, string $channel = 'email'): bool
    {
        $claimed = false;

        DB::transaction(function () use ($role, $channel, &$claimed) {
            $fresh = Role::whereKey($role->id)->claimable()->lockForUpdate()->first();

            if (! $fresh) {
                return;
            }

            $fresh->user_id = $this->user->id;
            $fresh->save();

            if ($channel === 'phone') {
                $fresh->phone_verified_at = now();
                $fresh->saveQuietly();
            } elseif ($fresh->markEmailAsVerified()) {
                event(new Verified($fresh));
            }

            // syncWithoutDetaching, not attach: the claimant may already follow this schedule
            // (SaveEvent attaches the creating user as a follower, and the follow-to-edit path put
            // strangers there before it was closed) and role_user is unique on (user_id, role_id).
            $this->user->roles()->syncWithoutDetaching([$fresh->id => ['level' => 'owner', 'created_at' => now()]]);

            $this->preserveExistingListers($fresh);

            $claimed = true;
        });

        if (! $claimed) {
            return false;
        }

        // users is written AFTER the roles transaction commits, never inside it.
        // claimRolesByPhone() locks users first and roles second; doing the reverse here would give
        // the pair a deadlock cycle, the failure ScheduleTransferService's docblock records as a
        // live 1213.
        if (! $this->user->default_role_id) {
            $this->user->default_role_id = $role->id;
            $this->user->saveQuietly();
        }

        AuditService::log(AuditService::SCHEDULE_CLAIM, $this->user->id, 'Role', $role->id);

        return true;
    }

    /**
     * Link past guest purchases made with this account's verified address.
     *
     * Extracted from VerifyEmailController alongside claimRolesByEmail() and for the same reason:
     * it sat in the same unreachable block, so somebody who bought a ticket as a guest and later
     * created an account never saw that ticket under Tickets.
     */
    public function claimSalesByEmail(): bool
    {
        if (! $this->user->email || ! $this->user->hasVerifiedEmail()) {
            return false;
        }

        $claimed = false;

        foreach (Sale::whereEmail($this->user->email)->whereNull('user_id')->get() as $sale) {
            $sale->user_id = $this->user->id;
            $sale->save();
            $claimed = true;
        }

        return $claimed;
    }

    public function claimRolesByPhone(string $phone): bool
    {
        $phone = PhoneUtils::normalize($phone);
        if (! $phone) {
            return false;
        }

        $claimed = false;

        DB::transaction(function () use ($phone, &$claimed) {
            // Clear phone from other users first to maintain uniqueness
            $phoneMatchUsers = User::where('phone', $phone)
                ->where('id', '!=', $this->user->id)
                ->whereNull('password')
                ->whereNull('google_id')
                ->whereNull('google_oauth_id')
                ->whereNull('facebook_id')
                ->lockForUpdate()
                ->get();

            // The query above already filters for stub users (all auth fields null),
            // so every user in this collection is guaranteed to be a stub
            foreach ($phoneMatchUsers as $phoneUser) {
                foreach ($phoneUser->roles()->withPivot('level')->get() as $role) {
                    if (! $this->user->roles()->where('roles.id', $role->id)->exists()) {
                        $this->user->roles()->attach($role->id, ['level' => $role->pivot->level, 'created_at' => now()]);
                        $claimed = true;
                    }
                }
                $phoneUser->roles()->detach();

                // A type the stub hosted, and the bookings made with it, are this person's where
                // they can host it (an owner or admin there now). Anywhere else the stub has left
                // as a host leaving a team does: the type is switched off and the owner told
                // (releaseHost()). Left on the stub, it dropped off its booking page while it read
                // Active, and nobody was told.
                $hostedOn = AppointmentType::where('host_user_id', $phoneUser->id)->distinct()->pluck('role_id');
                foreach ($hostedOn as $hostedRoleId) {
                    if (AppointmentHostService::isEligible((int) $hostedRoleId, (int) $this->user->id)) {
                        AppointmentType::where('role_id', $hostedRoleId)->where('host_user_id', $phoneUser->id)->update(['host_user_id' => $this->user->id]);
                        Event::where('creator_role_id', $hostedRoleId)->where('appointment_host_user_id', $phoneUser->id)->update(['appointment_host_user_id' => $this->user->id]);
                    } elseif ($hostedRole = Role::find($hostedRoleId)) {
                        app(AppointmentHostService::class)->releaseHost($hostedRole, (int) $phoneUser->id);
                    }
                }

                $phoneUser->default_role_id = null;
                $phoneUser->password = null;
                $phoneUser->phone = null;
                $phoneUser->phone_verified_at = null;
                $phoneUser->saveQuietly();
            }

            // Use saveQuietly to bypass boot hooks that null phone_verified_at when phone changes
            // Skip if user already has a different verified phone to avoid silent overwrite
            if ($this->user->phone && $this->user->phone !== $phone && $this->user->hasVerifiedPhone()) {
                // Keep existing phone, still claim roles below
            } else {
                try {
                    $this->user->phone = $phone;
                    $this->user->phone_verified_at = now();
                    $this->user->saveQuietly();
                } catch (QueryException $e) {
                    // Phone uniqueness conflict - skip setting phone but continue claiming roles
                    report($e);
                    $this->user->refresh();
                }
            }

            // Claim unclaimed schedules (Role records) with this phone
            $phoneClaims = Role::where('phone', $phone)
                ->whereNull('user_id')
                ->where('created_at', '>=', now()->subYear())
                ->lockForUpdate()
                ->get();

            foreach ($phoneClaims as $claimRole) {
                $claimRole->user_id = $this->user->id;
                $claimRole->phone_verified_at = now();
                $claimRole->save();

                $this->user->roles()->syncWithoutDetaching([$claimRole->id => ['level' => 'owner', 'created_at' => now()]]);

                if (! $this->user->default_role_id) {
                    $this->user->default_role_id = $claimRole->id;
                    $this->user->saveQuietly();
                }

                $claimed = true;
            }
        });

        return $claimed;
    }
}
