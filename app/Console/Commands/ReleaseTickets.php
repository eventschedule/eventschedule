<?php

namespace App\Console\Commands;

use App\Models\GiftCard;
use App\Models\Sale;
use App\Services\Admin\AuditService;
use Illuminate\Console\Command;

class ReleaseTickets extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:release-tickets';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Lapsed cart holds on seat maps. Pure housekeeping: SeatingSeat::scopeAvailable() already
        // treats a lapsed hold as free at read time, so nothing waits on this - but leaving the
        // rows held makes the box-office view and every export read as though seats are still out.
        $sweptSeats = app(\App\Services\Seating\SeatHoldService::class)->sweepExpiredHolds();
        if ($sweptSeats) {
            \Illuminate\Support\Facades\Log::info("Released {$sweptSeats} expired seat holds");
        }

        // Per-event expiry (owner opt-in via expire_unpaid_tickets). This loop has NO cash
        // exclusion, so a cash sale - including a partial cash gift-card redemption - on an event
        // with expire_unpaid_tickets set IS auto-expired here once past that window (a single,
        // correct restore; the gift-hold loop below excludes cash to avoid double-processing).
        // The "cash is never auto-expired" rule holds only for the default (opt-out) window.
        //
        // A capture the gateway is still holding is NOT an unpaid sale. PayPal answers a capture
        // with PENDING when it puts the payment through review (routine on a new merchant account),
        // and PayPalGateway::settleCapture() records that as paypal_pending_at and leaves the sale
        // unpaid for this command. The money has already left the buyer. Expiring the sale here
        // fires Sale::booted's released branch - seats back into inventory, gift card credited,
        // promo redemption returned - and when PAYMENT.CAPTURE.COMPLETED finally arrives settle()
        // finds the sale expired and can only log. The buyer is out the money, holds no ticket, and
        // their seat has been sold to somebody else.
        //
        // Both sweeps below need this. The gateway-agnostic version of the rule is "a sale under
        // review at the gateway does not expire"; if a second gateway grows the same state, widen
        // this into a shared column rather than adding a third literal check.
        $expiredSales = Sale::where('status', 'unpaid')
            ->whereNull('paypal_pending_at')
            ->where(function ($q) {
                $q->whereNull('group_id')->orWhereColumn('group_id', 'id');
            })
            ->whereHas('event', function ($query) {
                $query->where('events.expire_unpaid_tickets', '>', 0)
                    ->whereRaw('TIMESTAMPDIFF(HOUR, sales.created_at, NOW()) >= events.expire_unpaid_tickets');
            })
            ->get();

        // A leg of a multi-event order can never expire on its own. The buyer pays once, so
        // releasing one event's seats while the rest of the order stays unpaid leaves an order
        // that can never complete - and hands those seats to someone else while the buyer's
        // payment session is still open. Expiry is driven from the order primary instead, so the
        // whole order goes when the SHORTEST leg's window elapses.
        $handled = [];

        foreach ($expiredSales as $sale) {
            $targetId = $this->expiryTargetId($sale);

            if (isset($handled[$targetId])) {
                continue;
            }
            $handled[$targetId] = true;

            // Re-read under lock: the target may be a different row than the one selected, and a
            // second elapsed leg of the same order must not expire it twice.
            $expired = \DB::transaction(function () use ($targetId) {
                $target = Sale::lockForUpdate()->find($targetId);

                if (! $target || $target->status !== 'unpaid') {
                    return null;
                }

                $target->status = 'expired';
                $target->save();

                return $target;
            });

            if ($expired) {
                AuditService::log(AuditService::SALE_EXPIRED, null, 'Sale', $expired->id,
                    ['status' => 'unpaid'], ['status' => 'expired'], 'auto_expire:event_id:'.$expired->event_id);
            }
        }

        $this->releaseGiftCardHolds();
    }

    /**
     * Two gift-card cleanups on a fixed 48h window (not the per-event
     * expire_unpaid_tickets opt-in):
     *
     * 1. Unpaid non-cash gift card purchases are cancelled. Cash cards are never
     *    auto-cancelled - the owner collects payment in person and marks them paid.
     * 2. Unpaid sales that redeemed a gift card are expired regardless of the
     *    event's expire_unpaid_tickets setting, so an abandoned Stripe checkout
     *    doesn't hold the deducted balance indefinitely. Expiring the sale fires
     *    the Sale::booted() restore hook, returning the balance to the card.
     */
    private function releaseGiftCardHolds(): void
    {
        // Which rails opt out of sweeping is the gateway's own answer now
        // (PaymentGatewayDriver::expiresUnpaidSales), not a literal 'cash' in two queries. Cash is
        // still the only one that opts out; the difference is that the next gateway settled in
        // person declares it once instead of being missed here.
        $nonExpiring = payment_gateways()->nonExpiringKeys();

        $staleCards = GiftCard::where('status', 'unpaid')
            ->whereNotIn('payment_method', $nonExpiring)
            ->whereRaw('TIMESTAMPDIFF(HOUR, created_at, NOW()) >= 48')
            ->get();

        foreach ($staleCards as $card) {
            $cancelled = \DB::transaction(function () use ($card) {
                $locked = GiftCard::lockForUpdate()->find($card->id);
                if (! $locked || $locked->status !== 'unpaid') {
                    return false;
                }
                $locked->status = 'cancelled';
                $locked->save();

                return true;
            });

            if ($cancelled) {
                AuditService::log(AuditService::GIFT_CARD_CANCELLED, null, 'GiftCard', $card->id,
                    ['status' => 'unpaid'], ['status' => 'cancelled'], 'auto_expire:role_id:'.$card->role_id);
            }
        }

        // Select the primary/ungrouped sale of any group that redeemed a gift card. The gift
        // share may live on a GUEST row (when the primary seat's net was 0), so match on "any
        // row in the group carries gift_card_amount", not on the primary carrying gift_card_id.
        // Cash sales are excluded: like the card loop above, cash orders are never auto-expired -
        // a partial cash redemption's remainder is settled in person and the owner cancels it.
        $heldSales = Sale::where('sales.status', 'unpaid')
            // See the note on $expiredSales above: a capture under review at the gateway has
            // already taken the buyer's money and must not be expired out from under them.
            ->whereNull('sales.paypal_pending_at')
            ->whereNotIn('sales.payment_method', $nonExpiring)
            ->where(function ($q) {
                $q->whereNull('sales.group_id')->orWhereColumn('sales.group_id', 'sales.id');
            })
            ->whereRaw('TIMESTAMPDIFF(HOUR, sales.created_at, NOW()) >= 48')
            ->where(function ($q) {
                // A donation checkout left unpaid, on the same 48 hours. Pay what you want is a free
                // ticket with a donation, and before donations a free ticket never waited for a
                // payment: abandoned ones must not hold the seats of a capped free event for ever,
                // whatever the event's own expire_unpaid_tickets says. Only a primary carries one.
                $q->where('sales.donation_amount', '>', 0)
                    ->orWhere('sales.gift_card_amount', '>', 0)
                    ->orWhereExists(function ($sub) {
                        $sub->selectRaw('1')->from('sales as gs')
                            ->whereColumn('gs.group_id', 'sales.id')
                            ->where('gs.gift_card_amount', '>', 0);
                    })
                    // Across a multi-event order the card is applied leg by leg, so the share may
                    // sit on a leg other than the one being examined. Without this, a leg whose
                    // own share happened to be zero never releases the hold and the balance stays
                    // locked up indefinitely.
                    ->orWhereExists(function ($sub) {
                        $sub->selectRaw('1')->from('sales as os')
                            ->whereColumn('os.order_id', 'sales.order_id')
                            ->whereNotNull('os.order_id')
                            ->where('os.gift_card_amount', '>', 0);
                    });
            })
            ->get();

        $handled = [];

        foreach ($heldSales as $sale) {
            // Same rule as the window loop above: an order expires as a unit, from its primary.
            $targetId = $this->expiryTargetId($sale);

            if (isset($handled[$targetId])) {
                continue;
            }
            $handled[$targetId] = true;

            // Re-fetch under a lock and re-check status: a webhook may have marked the sale paid
            // between the query above and here - flipping paid->expired would wrongly restore the
            // gift balance (double-credit) and release tickets on an order that was actually paid.
            $expired = \DB::transaction(function () use ($targetId) {
                $locked = Sale::lockForUpdate()->find($targetId);
                if (! $locked || $locked->status !== 'unpaid') {
                    return null;
                }
                $locked->status = 'expired';
                $locked->save();

                return $locked;
            });

            if ($expired) {
                AuditService::log(AuditService::SALE_EXPIRED, null, 'Sale', $expired->id,
                    ['status' => 'unpaid'], ['status' => 'expired'], 'gift_card_hold:event_id:'.$expired->event_id);
            }
        }
    }

    /**
     * The row whose expiry releases this sale: its order's anchor, or itself.
     *
     * Falls back to the sale itself when the anchor has vanished. sales.order_id now carries an
     * ON DELETE SET NULL self-reference, so that should no longer happen - but rows written before
     * that migration can still hold a dangling id, and this loop is the only thing that ever
     * returns their seats and gift-card holds. Silently resolving to a missing row meant they were
     * skipped on every run, forever.
     *
     * DELIBERATE, do not "fix": when the anchor exists but is no longer `unpaid`, the caller's
     * transaction finds it in a state it will not expire and the whole order keeps its seats -
     * including legs on other events. That is intended for the case that actually reaches it,
     * `amount_mismatch`: money DID arrive, it is waiting on an admin (AdminAlertService surfaces it
     * as `sales_mismatch`), and releasing those seats would resell a ticket somebody has paid for.
     * Expiring the legs individually here would do exactly that.
     */
    private function expiryTargetId(Sale $sale): int
    {
        if (! $sale->order_id || $sale->order_id === $sale->id) {
            return $sale->id;
        }

        if (! Sale::whereKey($sale->order_id)->exists()) {
            \Log::warning('Sale points at a missing order anchor; expiring it on its own', [
                'sale_id' => $sale->id,
                'order_id' => $sale->order_id,
            ]);

            return $sale->id;
        }

        return $sale->order_id;
    }
}
