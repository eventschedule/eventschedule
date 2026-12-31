<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsEventsDaily;
use App\Models\Sale;
use App\Services\Admin\AuditService;
use App\Services\Outbound\WebhookService;
use App\Services\Ticketing\BuyersMail;
use App\Services\Ticketing\PaidSaleNews;
use App\Services\Ticketing\SaleRefundService;
use App\Support\LostTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Moved verbatim out of AdminController, one controller per admin page (docs/REFACTOR_PLAN.md, S2.1).
 */
class AdminSaleController extends Controller
{
    /**
     * Approve an amount_mismatch sale (mark as paid).
     */
    public function approveSale(Request $request, $saleId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $sale = Sale::find($saleId);

        // A deleted one gave its tickets back, so it can be refunded and not approved.
        if (! $sale || $sale->status !== 'amount_mismatch' || $sale->is_deleted) {
            return redirect()->back()->with('error', __('messages.sale_not_found'));
        }

        $approved = DB::transaction(function () use ($sale) {
            $sale = Sale::lockForUpdate()->find($sale->id);

            // Re-assert the precondition INSIDE the lock, the way HandlesSaleStatusActions and
            // ReleaseTickets both do. The outer check happens before the transaction, so two admins
            // (or one double-click) both passed it and both ran this body: analytics counted twice,
            // webhooks fired twice, and - now that this method sends the confirmation - the buyer
            // received their tickets twice.
            if (! $sale || $sale->status !== 'amount_mismatch' || $sale->is_deleted) {
                return false;
            }

            // Book the whole purchase, not just the buyer's own seat, and book it per EVENT.
            //
            // A grouped order is exactly the kind that lands here: StripeController compares the
            // charge against the group - or, for a cart, the whole ORDER - so it is that wider
            // total which failed the tolerance check and produced the mismatch. The save below
            // cascades 'paid' across every leg, so every leg's event has to be credited; crediting
            // only this one leaves the others at zero while a later refund (which does work per
            // leg) decrements them anyway, clawing the difference out of other buyers' sales.
            //
            // Read before the save, by the rule of HandlesSaleStatusActions: a leg the paid cascade
            // will not move must not be credited. Released legs are dropped outright (an owner is
            // free to cancel one leg while the anchor sits in amount_mismatch), and an already-paid
            // leg keeps the revenue it was credited when it was paid.
            $legs = $sale->orderLegs()
                ->reject(fn ($leg) => in_array($leg->status, ['cancelled', 'refunded', 'expired', 'paid'], true))
                ->map(fn ($leg) => [
                    'id' => $leg->id,
                    'event_id' => $leg->event_id,
                    'amount' => $leg->legTotalPayment(),
                    'promo' => $leg->legTotalDiscount(),
                ])->all();

            $sale->status = 'paid';
            $sale->save();
            app(BuyersMail::class)->owe(array_column($legs, 'id'));

            foreach ($legs as $leg) {
                AnalyticsEventsDaily::incrementSale($leg['event_id'], $leg['amount']);

                if ($leg['promo'] > 0) {
                    AnalyticsEventsDaily::incrementPromoSale($leg['event_id'], $leg['promo']);
                }
            }

            return true;
        }, LostTransaction::TRIES);

        if (! $approved) {
            return redirect()->back()->with('error', __('messages.sale_not_found'));
        }

        // The buyer paid and is now booked, so they get their tickets and subscribers get told -
        // neither of which happened before, leaving an approved sale invisible to both. Guarded on
        // $approved so a losing double-submit sends nothing.
        $sale->refresh();
        app(PaidSaleNews::class)->tell($sale, fn () => $this->announcePaid($sale));

        AuditService::log(AuditService::ADMIN_UPDATE, auth()->id(), 'Sale', $sale->id, null, null, 'Approved amount_mismatch sale');

        return redirect()->back()->with('success', __('messages.sale_approved'));
    }

    /** One webhook a ticket, for the legs that became paid: one the owner had cancelled stays cancelled. */
    private function announcePaid(Sale $sale): void
    {
        foreach ($sale->orderLegs()->where('status', 'paid') as $leg) {
            WebhookService::dispatch('sale.paid', $leg);
            foreach ($leg->guestSales()->get() as $guestSale) {
                WebhookService::dispatch('sale.paid', $guestSale);
            }
        }
    }

    /**
     * Refund an amount_mismatch sale via Stripe.
     */
    public function refundSale(Request $request, $saleId)
    {
        if (! auth()->user()->isAdmin()) {
            return redirect()->back()->with('error', __('messages.not_authorized'));
        }

        $sale = Sale::find($saleId);

        if (! $sale || $sale->status !== 'amount_mismatch' || ! $sale->transaction_reference) {
            return redirect()->back()->with('error', __('messages.sale_not_found'));
        }

        // Routed through SaleRefundService rather than calling Stripe here.
        //
        // The version this replaced never passed `stripe_account`, so on a hosted Connect charge
        // its first call failed resource_missing - and its "fallback" then retried with a
        // completely different account's credentials, which is not a retry at all. It also had no
        // idempotency key, recorded no refund id, and reported failures in an untranslated string.
        $result = app(SaleRefundService::class)
            ->refund($sale, null, auth()->id(), 'admin_amount_mismatch');

        if (! $result->moved()) {
            return redirect()->back()->with('error', $result->message ?? __('messages.error'));
        }

        AuditService::log(AuditService::ADMIN_UPDATE, auth()->id(), 'Sale', $sale->id, null, null, 'Refunded amount_mismatch sale');

        return redirect()->back()->with('success', __('messages.sale_refunded'));
    }
}
