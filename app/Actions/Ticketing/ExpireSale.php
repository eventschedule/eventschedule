<?php

namespace App\Actions\Ticketing;

use App\Models\Sale;
use App\Services\Admin\AuditService;
use App\Support\LostTransaction;
use Illuminate\Support\Facades\DB;

/**
 * An order nobody has paid for is given up: the buyer backed out of the payment page, a gateway could
 * not start the payment, or its time ran out (ReleaseTickets). SaleObserver gives back what it held.
 *
 * Read again under its lock, so an order that was paid for a moment ago keeps its tickets. No money
 * moves and nobody is mailed.
 */
final class ExpireSale
{
    /**
     * @param  string  $context  how the audit line says it: guest_abandon, payment_url_abandon, auto_expire...
     * @param  bool  $byBuyer  whether the line names the buyer's account, where there is one
     * @return bool whether this call is what expired it
     */
    public function handle(int $saleId, string $context, bool $byBuyer = true): bool
    {
        $expired = DB::transaction(function () use ($saleId): ?Sale {
            $sale = Sale::lockForUpdate()->find($saleId);

            if (! $sale || $sale->status !== 'unpaid') {
                return null;
            }

            $sale->status = 'expired';
            $sale->save();

            return $sale;
        }, LostTransaction::TRIES);

        if (! $expired) {
            return false;
        }

        AuditService::log(AuditService::SALE_EXPIRED, $byBuyer ? $expired->user_id : null, 'Sale', $expired->id,
            ['status' => 'unpaid'], ['status' => 'expired'], $context.':event_id:'.$expired->event_id);

        return true;
    }
}
