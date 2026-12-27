<?php

namespace App\Services\Ticketing;

use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Services\Outbound\ScheduleWebhooks;
use Illuminate\Database\QueryException;

/**
 * "Email me about future events" on a checkout or RSVP form. Moved verbatim out of TicketController
 * (docs/REFACTOR_PLAN.md, S1.2), where both forms call it; since Stage 4 it is told whether the box
 * was ticked ($optedIn) instead of reading the request.
 */
final class AudienceOptIn
{
    /**
     * "Email me about future events", ticked on a checkout or RSVP form.
     *
     * Guest buyers are the platform's single largest uncaptured audience: the follower row at
     * :1251 only ever fires inside `! $user && $request->create_account && config('app.hosted')`,
     * so a guest who does not open an account, and every signed-in buyer, is captured at zero.
     *
     * Marked confirmed on the spot rather than sending a confirmation mail. Everywhere else an
     * unconfirmed row is the rule, because the public subscribe form takes an address from someone
     * who may not own it. Here the same address is simultaneously being used for a transactional
     * receipt the person is expecting, so it is already proven by use, and a second "please
     * confirm" email arriving next to an RSVP confirmation reads as a bug.
     *
     * No network I/O: this runs inside the checkout transaction.
     */
    public static function captureAudienceOptIn(bool $optedIn, $events, ?string $email, ?string $name, ?string $subdomain = null): void
    {
        if (! $optedIn || empty($email)) {
            return;
        }

        // A cart can span several schedules, and the label on that form says "these schedules"
        // plural - so capture every distinct one rather than arbitrarily picking the first leg's.
        // A single-event checkout passes one event and behaves exactly as before.
        $roles = collect(is_iterable($events) ? $events : [$events])
            ->map(function ($event) use ($subdomain) {
                // Prefer the schedule that OWNS the event over sales.subdomain, which is a
                // booking-time snapshot of the storefront and is never rewritten on rename. Fall
                // back to the storefront rather than silently capturing nobody: creator_role_id is
                // nullable, and an opt-in that quietly does nothing is worse than one attributed
                // to the page the visitor was actually looking at.
                return $event->creatorRole
                    ?: ($subdomain ? Role::subdomain($subdomain)->first() : null);
            })
            ->filter(fn ($role) => $role && ! $role->is_deleted && ! is_demo_role($role))
            ->unique('id');

        foreach ($roles as $role) {
            self::captureAudienceOptInFor($role, $email, $name);
        }
    }

    private static function captureAudienceOptInFor(Role $role, string $email, ?string $name): void
    {
        // Trimmed AFTER the strip, and back to null when nothing survives. strip_tags alone turns
        // "<b> </b>" into "   ", and a whitespace-only string is TRUTHY - so it slips past the
        // `@if ($subscriber->name)` fallback on show-admin-followers.blade.php and renders a
        // visually blank cell instead of "No name". A row with no usable name should be null and
        // say so. Same normalisation RoleSubscriberController::store() applies to the panel and
        // modal, minus the rejection: both callers here already validate a required name upstream,
        // and a checkout must not fail over the audience checkbox.
        $name = trim(strip_tags((string) $name));

        try {
            $subscriber = RoleSubscriber::firstOrCreate(
                ['role_id' => $role->id, 'email' => strtolower(trim($email))],
                [
                    'name' => $name !== '' ? $name : null,
                    'locale' => app()->getLocale(),
                    'source' => 'checkout',
                    'confirmed_at' => now(),
                    'token' => RoleSubscriber::newToken(),
                ]
            );

            $joined = $subscriber->wasRecentlyCreated;

            // firstOrCreate writes nothing when the row already exists, so somebody who used the
            // public panel and never clicked the confirmation link would stay unmailable forever
            // even after ticking this box - despite the address now being proven by the very
            // receipt this checkout is about to send.
            // A sign-up held for the owner's review is confirmed by the buyer's own opt-in here too,
            // and leaves the review list with it.
            if (! $subscriber->isConfirmed() || $subscriber->held_at !== null) {
                $subscriber->forceFill(['confirmed_at' => $subscriber->confirmed_at ?: now(), 'confirm_token' => null, 'held_at' => null])->save();
                $joined = true;
            }

            if ($joined) {
                ScheduleWebhooks::subscribed($role, $subscriber);
            }
        } catch (QueryException $e) {
            // ONLY a duplicate-key race is safe to swallow here. This runs inside the checkout
            // transaction, and a deadlock (1213) or lock-wait timeout aborts it in MySQL - so
            // swallowing those would let the closure return normally, the sale rows vanish on the
            // implicit rollback, and the buyer still be forwarded to payment with no error.
            if (($e->errorInfo[1] ?? null) != 1062) {
                throw $e;
            }

            report($e);
        }
    }
}
