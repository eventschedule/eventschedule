<?php

namespace App\Actions\Audience;

use App\Models\NewsletterUnsubscribe;
use App\Models\RoleSubscriber;
use App\Services\Audience\SubscriberConfirmation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Putting an address on a schedule's list. Nobody is on it yet: the address is mailed a link to
 * confirm with, or waits for the owner on a schedule that reviews its sign-ups (issue #144). The
 * door (RoleSubscriberController::store()) has validated the form and kept the bots out.
 */
final class JoinAudience
{
    /**
     * How many distinct schedules one email address may be subscribed to per hour, platform-wide.
     *
     * The route throttle is keyed on IP and is shared with every other throttled guest route in the
     * group, so it does nothing to stop a distributed attempt to sign one victim up everywhere. The
     * confirmation email makes each subscription an outbound message, so this is the limit that
     * actually bounds the damage.
     */
    private const PER_EMAIL_HOURLY_LIMIT = 5;

    /**
     * How many confirmation emails one schedule may generate per day, from all addresses.
     *
     * The per-email limit above keys on the literal address, so subaddressing walks straight past
     * it: victim+1@, victim+2@ ... each get their own bucket AND their own row (the unique index is
     * (role_id, email)), while every message lands in one inbox. Canonicalising addresses is not
     * the fix - plus-tags are meaningful at some providers and dots are only special at Gmail, so
     * folding them would silently merge distinct people.
     *
     * A ceiling on the SCHEDULE is the lever that actually bounds it: an attacker can still flood,
     * but only until the schedule's daily budget is spent, and the budget is per schedule so one
     * target cannot exhaust another's. Sized well above real use - a schedule taking 500 genuine
     * new subscribers in a day is doing extremely well - so this is a backstop, not a quota.
     */
    private const PER_ROLE_DAILY_LIMIT = 500;

    /** A new name on the list. */
    public const ADDED = 'added';

    /** Asked for and answered, with nothing new on the list: the visitor is told the same. */
    public const DONE = 'done';

    /** The list could not be written to. */
    public const FAILED = 'failed';

    public function handle(JoinAudienceInput $input): string
    {
        // Deliberately the SAME response as success. A distinct "slow down" message would leak
        // that the address exists, and the point of the limit is to bound outbound mail, not to
        // tell the caller anything.
        $rateKey = 'audience-join:'.sha1($input->email);
        $roleKey = 'audience-join-role:'.$input->role->id;

        if (RateLimiter::tooManyAttempts($rateKey, self::PER_EMAIL_HOURLY_LIMIT)
            || RateLimiter::tooManyAttempts($roleKey, self::PER_ROLE_DAILY_LIMIT)) {
            return self::DONE;
        }

        $existing = RoleSubscriber::where('role_id', $input->role->id)->where('email', $input->email)->first();

        if ($existing) {
            $suppressed = NewsletterUnsubscribe::where('role_id', $input->role->id)
                ->where('email', $input->email)
                ->exists();

            // Confirmed and not suppressed: nothing to do, and say nothing different about it.
            // Returning a distinct "already subscribed" string is what makes
            // WaitlistController::join() a membership oracle, and this endpoint is reachable on
            // every schedule page.
            //
            // Confirmed but SUPPRESSED is a different case and must not fall in here: somebody who
            // unsubscribed and later filled the form in again has to have a way back, and the form
            // itself deliberately never lifts a suppression. Re-sending the confirmation is that
            // way back - it costs one email to an address that already asked for it once.
            if ($existing->isConfirmed() && ! $suppressed) {
                return self::DONE;
            }

            RateLimiter::hit($rateKey, 3600);
            RateLimiter::hit($roleKey, 86400);
            $input->reviewing ? $existing->hold() : SubscriberConfirmation::send($input->role, $existing);

            return self::DONE;
        }

        try {
            $subscriber = RoleSubscriber::create([
                'role_id' => $input->role->id,
                'email' => $input->email,
                'name' => $input->name,
                'locale' => $input->locale,
                'source' => $input->source,
                'token' => RoleSubscriber::newToken(),
                'ip_address' => $input->ipAddress,
                'held_at' => $input->reviewing ? now() : null,
                // confirm_token is issued by SubscriberConfirmation, so every send gets a fresh one.
            ]);
        } catch (QueryException $e) {
            // Lost a race with a concurrent identical submit. Indistinguishable from success, and
            // it genuinely is one.
            if (($e->errorInfo[1] ?? null) == 1062) {
                return self::DONE;
            }

            report($e);

            return self::FAILED;
        }

        RateLimiter::hit($rateKey, 3600);
        RateLimiter::hit($roleKey, 86400);
        if (! $input->reviewing) {
            SubscriberConfirmation::send($input->role, $subscriber);
        }

        return self::ADDED;
    }
}
