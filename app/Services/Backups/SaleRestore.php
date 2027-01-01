<?php

namespace App\Services\Backups;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleInstallment;
use App\Models\SaleInstallmentPlan;
use App\Models\SaleRefund;
use App\Models\SaleTicket;
use App\Services\Messaging\PhoneReader;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * A backup's sales restored as a record of what was sold: the sale, its ticket lines, its refunds
 * and its installment plan, none of them able to take or return money on this install.
 */
final class SaleRestore
{
    public static function importSale(array $data, Event $event, Role $role, int $userId, array &$idMap): Sale
    {
        $validator = Validator::make($data, [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            // amount_mismatch is a live sales.status (a payment webhook writes it when the charge
            // does not reconcile). Leaving it out threw the row away on restore - and if that row
            // anchored a multi-event order, every other leg lost its order_id and the order
            // dissolved.
            'status' => 'required|in:unpaid,paid,cancelled,refunded,expired,amount_mismatch',
        ]);

        if ($validator->fails()) {
            throw new \InvalidArgumentException('Invalid sale data: '.$validator->errors()->first());
        }

        $sale = new Sale;
        $sale->event_id = $event->id;
        $sale->user_id = null;
        $sale->name = $data['name'];
        $sale->email = $data['email'];
        // As it was kept: the door that made the sale read it.
        $sale->phone = PhoneReader::tidy($data['phone'] ?? null);
        $sale->secret = Str::random(32);
        $sale->event_date = $data['event_date'] ?? null;
        $sale->subdomain = $role->subdomain;
        $sale->status = $data['status'];
        $sale->is_deleted = (bool) ($data['is_deleted'] ?? false);
        $sale->payment_method = $data['payment_method'] ?? null;
        $sale->payment_amount = $data['payment_amount'] ?? null;
        $sale->transaction_reference = $data['transaction_reference'] ?? null;
        $sale->discount_amount = $data['discount_amount'] ?? null;
        $sale->utm_source = $data['utm_source'] ?? null;
        $sale->utm_medium = $data['utm_medium'] ?? null;
        $sale->utm_campaign = $data['utm_campaign'] ?? null;
        $sale->feedback_sent_at = $data['feedback_sent_at'] ?? null;
        $sale->reminder_sent_at = $data['reminder_sent_at'] ?? null;
        $sale->guest_timezone = $data['guest_timezone'] ?? null;
        // Read back through Sale::guestLanguage(), which ignores anything not a supported language.
        $sale->language_code = is_string($data['language_code'] ?? null) ? substr($data['language_code'], 0, 10) : null;
        $sale->confirmed_at = $data['confirmed_at'] ?? null;
        // A backup is a file its owner can edit: a restored buyer is not an opt-in
        // (AudienceMailGuard, rule A) until the owner has paid.
        $sale->origin = 'restore';

        // saveQuietly() below fires no hooks, so the saving() hook that normally stamps paid_at
        // does not run. Carry the original payment time across, falling back to created_at for
        // backups taken before the column existed. paid_at drives the growth export's month
        // attribution and SendActivationNudges::dueForFirstSale(), so a restore that stamped
        // now() would misreport both.
        $sale->paid_at = $data['paid_at']
            ?? (($data['status'] ?? null) === 'paid' ? ($data['created_at'] ?? null) : null);

        // Remap promo_code_id
        $promoRefId = $data['_promo_code_ref_id'] ?? null;
        if ($promoRefId && isset($idMap['promo_codes'][$promoRefId])) {
            $sale->promo_code_id = $idMap['promo_codes'][$promoRefId];
        }

        // Remap gift_card_id
        $giftCardRefId = $data['_gift_card_ref_id'] ?? null;
        if ($giftCardRefId && isset($idMap['gift_cards'][$giftCardRefId])) {
            $sale->gift_card_id = $idMap['gift_cards'][$giftCardRefId];
            $sale->gift_card_amount = $data['gift_card_amount'] ?? null;
        }
        $promoterRefId = $data['_promoter_link_ref_id'] ?? null;
        if ($promoterRefId && isset($idMap['promoter_links'][$promoterRefId])) {
            $sale->promoter_link_id = $idMap['promoter_links'][$promoterRefId];
        }

        // The donation is already inside payment_amount; this keeps it as its own figure.
        $sale->donation_amount = is_numeric($data['donation_amount'] ?? null) && (float) $data['donation_amount'] > 0 ? (float) $data['donation_amount'] : null;

        // newsletter_id is remapped in the second pass after newsletters are imported

        for ($i = 1; $i <= 10; $i++) {
            $field = "custom_value{$i}";
            $sale->$field = $data[$field] ?? null;
        }

        // group_id set to null initially, fixed in second pass
        $sale->group_id = null;

        $sale->saveQuietly();

        // Preserve original created_at
        if (! empty($data['created_at'])) {
            Sale::where('id', $sale->id)->update(['created_at' => $data['created_at']]);
        }

        self::importInstallmentPlan($data, $sale);
        self::importSaleRefunds($data, $sale);

        return $sale;
    }

    /**
     * Restore refund history as HISTORY, and specifically so the money cannot go back twice.
     *
     * A restored sale whose refunds were dropped reads as fully refundable again, and the ceiling
     * in SaleRefundService is computed from these rows - so without them an already-refunded sale
     * could be refunded a second time on the importing install.
     *
     * Every row comes back `succeeded` or `failed` and nothing else: `pending` and
     * `awaiting_reconciliation` describe a call in flight against the EXPORTING owner's gateway
     * account, which this install can neither finish nor check. They are folded into `succeeded`
     * because a claim that may have moved money must keep holding its amount. The idempotency key
     * is regenerated rather than copied for the same reason - the original belongs to someone
     * else's account, and it is unique.
     */
    private static function importSaleRefunds(array $data, Sale $sale): void
    {
        foreach (($data['refunds'] ?? []) as $refundData) {
            if (! is_array($refundData)) {
                continue;
            }

            $refund = new SaleRefund;
            $refund->sale_id = $sale->id;
            $refund->amount = $refundData['amount'] ?? 0;
            $refund->currency_code = $refundData['currency_code'] ?? null;
            $refund->gateway = $refundData['gateway'] ?? 'unknown';
            $refund->gateway_refund_id = $refundData['gateway_refund_id'] ?? null;
            $refund->status = ($refundData['status'] ?? null) === 'failed' ? 'failed' : 'succeeded';
            $refund->reason = $refundData['reason'] ?? null;
            $refund->idempotency_key = 'restored_'.$sale->id.'_'.Str::uuid();
            $refund->saveQuietly();

            if (! empty($refundData['created_at'])) {
                SaleRefund::where('id', $refund->id)
                    ->update(['created_at' => $refundData['created_at']]);
            }
        }
    }

    /**
     * Restore an installment plan as HISTORY, never as a live mandate.
     *
     * Every plan and installment comes back `cancelled`, with no Stripe customer or payment
     * method. A restore lands on a different schedule, owned by a different Stripe connected
     * account, and the buyer agreed to be charged by the original organizer - not this one.
     * Importing the rows in their original `scheduled` state would have the next cron run email
     * real buyers about payments on a schedule that never sold them anything, and, once a card
     * was somehow attached, charge them.
     */
    private static function importInstallmentPlan(array $data, Sale $sale): void
    {
        $planData = $data['installment_plan'] ?? null;

        if (! is_array($planData) || empty($planData['installments'])) {
            return;
        }

        $plan = new SaleInstallmentPlan;
        $plan->sale_id = $sale->id;
        $plan->currency = $planData['currency'] ?? 'USD';
        $plan->total_amount = $planData['total_amount'] ?? 0;
        $plan->amount_paid = $planData['amount_paid'] ?? 0;
        $plan->installment_count = $planData['installment_count'] ?? count($planData['installments']);
        $plan->status = 'cancelled';
        $plan->card_brand = $planData['card_brand'] ?? null;
        $plan->card_last4 = $planData['card_last4'] ?? null;
        $plan->mandate_accepted_at = $planData['mandate_accepted_at'] ?? null;
        $plan->secret = Str::random(32);
        $plan->saveQuietly();

        if (! empty($planData['created_at'])) {
            SaleInstallmentPlan::where('id', $plan->id)
                ->update(['created_at' => $planData['created_at']]);
        }

        foreach ($planData['installments'] as $row) {
            if (! is_array($row) || ! isset($row['sequence'])) {
                continue;
            }

            $installment = new SaleInstallment;
            $installment->sale_installment_plan_id = $plan->id;
            $installment->sequence = (int) $row['sequence'];
            $installment->amount = $row['amount'] ?? 0;
            $installment->due_at = $row['due_at'] ?? now();
            // A payment that really happened stays `paid` so the record reads truthfully;
            // anything still outstanding is cancelled so nothing can ever charge it.
            $installment->status = ($row['status'] ?? null) === 'paid' ? 'paid' : 'cancelled';
            $installment->paid_at = $row['paid_at'] ?? null;
            $installment->transaction_reference = $row['transaction_reference'] ?? null;
            $installment->saveQuietly();
        }
    }

    public static function importSaleTicket(array $data, Sale $sale, array &$idMap): ?SaleTicket
    {
        $ticketRefId = $data['_ticket_ref_id'] ?? null;
        $ticketId = $ticketRefId ? ($idMap['tickets'][$ticketRefId] ?? null) : null;

        if (! $ticketId) {
            return null;
        }

        return SaleTicket::withoutEvents(function () use ($data, $sale, $ticketId) {
            $st = new SaleTicket;
            $st->sale_id = $sale->id;
            $st->ticket_id = $ticketId;
            $st->seats = $data['seats'] ?? null;
            $st->pass_checkins = $data['pass_checkins'] ?? null;
            $st->pass_usages = $data['pass_usages'] ?? null;
            $st->pass_expires_at = $data['pass_expires_at'] ?? null;
            $st->quantity = $data['quantity'] ?? 1;

            for ($i = 1; $i <= 10; $i++) {
                $field = "custom_value{$i}";
                $st->$field = $data[$field] ?? null;
            }

            $st->save();

            return $st;
        });
    }
}
