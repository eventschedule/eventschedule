<?php

namespace App\Actions\Schedules;

use App\Exceptions\BillingCancellationException;
use App\Models\Role;
use App\Models\SubscriptionCancellation;
use App\Services\Admin\AuditService;
use Stripe\Exception\InvalidRequestException;

/**
 * Cancel, at once, every subscription Stripe would otherwise keep charging a schedule that is about to
 * be deleted: recorded as churn when it ever started, audited, and a subscription Stripe says is already
 * over marked so locally. Every door that removes a schedule calls it first (the schedule's own delete,
 * the account's, the API's and ScheduleDeletionService). Moved verbatim from
 * App\Traits\RoleBillable::cancelBillingForDeletion() (REFACTOR_PLAN.md P-B); those doors call it
 * directly (`app(CancelBillingForDeletion::class)->handle($role, ...)`). The Cashier contract methods
 * stay on the trait.
 */
final class CancelBillingForDeletion
{
    /**
     * Cancel every subscription Stripe would otherwise keep charging, immediately.
     *
     * Every path that removes a schedule has to call this BEFORE the schedule goes. The
     * subscription belongs to the schedule (Cashier::useCustomerModel), subscriptions.role_id has
     * no foreign key, and nothing on Stripe's side knows the schedule is gone - so a deleted
     * schedule, or an account deletion that cascades its schedules away, left Stripe renewing the
     * saved card every month. A customer who deleted their account on 10 Sep 2026 was charged
     * again on 27 Sep.
     *
     * Throws BillingCancellationException on a Stripe failure. Callers must abort the deletion
     * BEFORE tearing anything down, rather than carry on: deleting anyway is exactly the bug this
     * exists to prevent, and afterwards nobody can reach the subscription from the app.
     * Idempotent - a second call finds nothing live and makes no Stripe request - and a no-op on
     * a schedule that never subscribed (every selfhost install).
     *
     * Not wrapped in a transaction: no network I/O inside one.
     *
     * @return int how many subscriptions were cancelled
     *
     * @throws BillingCancellationException
     */
    public function handle(Role $role, ?int $actorUserId = null): int
    {
        if ($role->stripe_id === null) {
            return 0;
        }

        $cancelled = 0;

        foreach ($role->liveBillingSubscriptions()->get() as $subscription) {
            // Read before cancelling: cancelNow() overwrites stripe_status with 'canceled'.
            $everStarted = ! in_array($subscription->stripe_status, ['incomplete', 'incomplete_expired'], true);

            // cancelNow(), not cancel(): cancel() only stops the NEXT renewal, leaving the
            // subscription open until period end on a schedule that no longer exists.
            try {
                $subscription->cancelNow();
            } catch (\Throwable $e) {
                // Already over on Stripe's side, and only our row is stale (a missed webhook, or
                // the subscription was cancelled from the Stripe dashboard): record that and move
                // on. Aborting here would make the schedule undeletable forever, over a charge
                // that can no longer happen.
                if ($e instanceof InvalidRequestException && Role::stripeSubscriptionIsOver($subscription->stripe_id)) {
                    $subscription->markAsCanceled();

                    continue;
                }

                throw new BillingCancellationException(
                    "Could not cancel subscription {$subscription->stripe_id} for schedule {$role->id}: {$e->getMessage()}",
                    0,
                    $e,
                );
            }

            $cancelled++;

            // Counted as churn with no reason: nobody was asked, the schedule is going. Not for a
            // subscription that never started (a declined card, an abandoned 3DS): nobody paid, so
            // nobody left.
            if ($everStarted) {
                SubscriptionCancellation::record([
                    'role_id' => $role->id,
                    'user_id' => $actorUserId,
                    'stripe_subscription_id' => $subscription->stripe_id,
                    'source' => 'schedule_deleted',
                    'plan_type' => $role->plan_type,
                    'plan_term' => $role->plan_term,
                ]);
            }

            AuditService::log(
                AuditService::SUBSCRIPTION_CANCEL,
                $actorUserId,
                'Role',
                $role->id,
                null,
                ['stripe_id' => $subscription->stripe_id],
                'Cancelled because the schedule is being deleted',
            );
        }

        return $cancelled;
    }
}
