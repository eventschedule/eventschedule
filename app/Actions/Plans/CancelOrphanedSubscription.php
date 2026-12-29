<?php

namespace App\Actions\Plans;

use App\Models\Role;
use App\Services\Admin\AuditService;
use Laravel\Cashier\Cashier;
use Stripe\Exception\InvalidRequestException;

/**
 * The operator stops Stripe charging for a schedule that is gone (AdminAlertService::orphanedBilling()):
 * there is no schedule left to cancel it through.
 */
final class CancelOrphanedSubscription
{
    public function __construct(private readonly EndSubscription $endSubscription) {}

    /**
     * @param  int  $id  the row's own, for the audit line
     * @return bool false when Stripe did not cancel it, and it goes on charging
     */
    public function handle(int $id, string $stripeId, ?int $roleId, int $operatorId): bool
    {
        try {
            Cashier::stripe()->subscriptions->cancel($stripeId);
        } catch (\Throwable $e) {
            // Already over on Stripe's side, and only our row is stale: record it, as
            // CancelBillingForDeletion::handle() does. Anything else is a real failure.
            if (! ($e instanceof InvalidRequestException && Role::stripeSubscriptionIsOver($stripeId))) {
                report($e);

                return false;
            }
        }

        // The customer.subscription.deleted webhook does this too, but not before the redirect
        // renders, and the panel should not still list the row the operator just cancelled.
        $this->endSubscription->handle($stripeId, ['role_id' => $roleId, 'source' => 'admin']);

        AuditService::log(
            AuditService::SUBSCRIPTION_CANCEL,
            $operatorId,
            'Subscription',
            $id,
            null,
            ['stripe_id' => $stripeId],
            'Cancelled a subscription still billing for a deleted schedule',
        );

        return true;
    }
}
