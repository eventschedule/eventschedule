<?php

namespace App\Services\Plans;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An account whose every new schedule starts on a plan we give away (2026-12: a curator who was
 * our main beta tester, and who opens a venue every few weeks). A platform admin turns it on from
 * a schedule's plan card for that schedule's owner, and from then on a schedule the account makes,
 * on the new-schedule page or through the API (App\Actions\Schedules\CreateSchedule), starts on
 * that plan as a grant: plan_source 'admin', so it carries the page credit like any other plan an
 * admin handed out, with an expiry nobody will reach.
 *
 * It applies to what the account MAKES, never to a schedule it is handed or claims, and only on a
 * hosted install, where plans exist at all.
 */
final class GrantedNewSchedules
{
    /** The plans that can be given this way. */
    public const PLANS = ['pro', 'enterprise'];

    /** Far enough that nobody has to extend it, as the hand-made grants are. */
    public const EXPIRES = '3000-12-31';

    /** A schedule about to be made by $user starts on the plan the account was given, if any. */
    public static function applyTo(Role $role, User $user): void
    {
        $plan = $user->new_schedule_plan;
        if (! config('app.hosted') || ! in_array($plan, self::PLANS, true)) {
            return;
        }

        $role->plan_type = $plan;
        $role->plan_term = 'year';
        $role->plan_expires = self::EXPIRES;
        $role->plan_source = 'admin';
    }

    /**
     * Gives the account's new schedules $plan (null takes it away). Written straight to the row:
     * the account itself did not change, and a save would run its hooks for nothing.
     */
    public static function setFor(User $user, ?string $plan): void
    {
        $plan = in_array($plan, self::PLANS, true) ? $plan : null;
        if ($user->new_schedule_plan === $plan) {
            return;
        }

        DB::table('users')->where('id', $user->id)->update(['new_schedule_plan' => $plan]);
        $user->new_schedule_plan = $plan;
        $user->syncOriginalAttribute('new_schedule_plan');
    }
}
