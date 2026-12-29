<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\GiftCard;
use App\Models\Sale;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Mail\EmailService;
use App\Services\Payments\Gateways\InvoiceNinjaGateway;
use App\Services\Payments\InvoiceNinja;
use App\Services\Ticketing\SaleSettlementService;
use App\Support\SiteAddress;
use App\Utils\UrlUtils;
use Illuminate\Http\Request;

class InvoiceNinjaController extends Controller
{
    public function unlink()
    {
        $user = auth()->user();

        // Best effort: if the stored credentials or URL no longer work we still have to
        // let the owner disconnect. Without this the account could be stuck showing
        // "connected" with an Unlink button that 500s.
        try {
            $invoiceNinja = new InvoiceNinja($user->invoiceninja_api_key, $user->invoiceninja_api_url);
            $company = $invoiceNinja->getCompany();

            foreach ($company['webhooks'] ?? [] as $webhook) {
                // By the path, not the whole address: one registered at "/events/public" is this
                // user's too after the install moved to "/events" (App\Support\SiteAddress).
                if (SiteAddress::samePath((string) ($webhook['target_url'] ?? ''), route('invoiceninja.webhook', ['secret' => $user->invoiceninja_webhook_secret], false))) {
                    $invoiceNinja->deleteWebhook($webhook['id']);
                }
            }
        } catch (\Exception $e) {
            \Log::warning('Failed to remove Invoice Ninja webhook while unlinking: '.$e->getMessage(), [
                'user_id' => $user->id,
            ]);
        }

        $user->invoiceninja_api_key = null;
        $user->invoiceninja_api_url = null;
        $user->invoiceninja_company_name = null;
        $user->invoiceninja_webhook_secret = null;
        $user->invoiceninja_mode = 'invoice';
        $user->save();

        return redirect()->back()->with('message', __('messages.invoiceninja_unlinked'));
    }

    public function webhook(Request $request, $secret = null)
    {
        $secretFromUrl = $secret !== null;

        // Prefer Authorization header over URL parameter for security
        // (URL secrets appear in logs and Referer headers)
        $headerSecret = $request->header('X-Webhook-Secret') ?? $request->header('Authorization');
        if ($headerSecret) {
            // Remove "Bearer " prefix if present
            $headerSecret = preg_replace('/^Bearer\s+/i', '', $headerSecret);
            $secret = $headerSecret;
            $secretFromUrl = false;
        }

        if (! $secret) {
            return response()->json(['status' => 'error', 'message' => 'Missing webhook secret'], 400);
        }

        if ($secretFromUrl) {
            \Log::warning('Invoice Ninja webhook authenticated via URL path parameter (deprecated). Use X-Webhook-Secret header instead.');
        }

        $user = $this->ownerOfSecret($secret);
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Invalid webhook secret'], 400);
        }

        $payload = json_decode($request->getContent(), true);

        if (empty($payload['paymentables']) || count($payload['paymentables']) == 0) {
            return response()->json(['status' => 'error', 'message' => 'No paymentables found'], 400);
        }

        $invoiceId = $payload['paymentables'][0]['invoice_id'];

        if (! $invoiceId) {
            return response()->json(['status' => 'error', 'message' => 'No invoice_id found'], 400);
        }

        $sale = Sale::where('payment_method', 'invoiceninja')
            ->where('transaction_reference', $invoiceId)
            ->whereHas('event', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->first();

        if (! $sale) {
            // Not a ticket sale - the invoice may belong to a gift card purchase
            $giftCard = GiftCard::where('payment_method', 'invoiceninja')
                ->where('transaction_reference', $invoiceId)
                ->whereHas('role', function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                })
                ->first();

            if ($giftCard) {
                return $this->handleGiftCardPayment($giftCard, $payload, $invoiceId);
            }

            // Or to a sale whose invoice was made without our hearing of it.
            $sale = app(InvoiceNinjaGateway::class)->saleOfUnheardInvoice($payload, (string) $invoiceId, $user);
        }

        if (! $sale) {
            return response()->json(['status' => 'error', 'message' => 'Sale not found'], 400);
        }

        // onlyWhenUnpaid keeps this rail's long-standing gate: a sale parked in amount_mismatch was
        // flagged for someone to look at, and a retry has never been able to clear it.
        app(SaleSettlementService::class)->settle(
            $sale,
            $invoiceId,
            (float) $payload['paymentables'][0]['amount'],
            'invoiceninja',
            onlyWhenUnpaid: true,
        );

        return response()->json(['status' => 'success']);
    }

    /**
     * The owner whose webhook secret this is, using constant-time comparison to prevent timing attacks
     * that could enumerate valid secrets.
     */
    private function ownerOfSecret(string $secret): ?User
    {
        $users = User::whereNotNull('invoiceninja_webhook_secret')->get(['id', 'invoiceninja_webhook_secret']);
        foreach ($users as $candidate) {
            if (hash_equals($candidate->invoiceninja_webhook_secret, $secret)) {
                return User::find($candidate->id);
            }
        }

        return null;
    }

    /**
     * Activate a gift card once its Invoice Ninja invoice is paid.
     * Locked, idempotent, and amount-verified (mirrors the sale path above).
     */
    private function handleGiftCardPayment(GiftCard $giftCard, array $payload, $invoiceId)
    {
        $didActivate = false;

        \DB::transaction(function () use ($giftCard, $payload, $invoiceId, &$didActivate) {
            $giftCard = GiftCard::lockForUpdate()->find($giftCard->id);
            if ($giftCard->status !== 'unpaid') {
                return;
            }

            $webhookAmount = $payload['paymentables'][0]['amount'];
            $amountDifference = abs($webhookAmount - (float) $giftCard->amount);

            if ($amountDifference > 0.01) {
                \Log::warning('Payment amount mismatch in Invoice Ninja gift card webhook', [
                    'gift_card_id' => $giftCard->id,
                    'expected_amount' => (float) $giftCard->amount,
                    'webhook_amount' => $webhookAmount,
                    'invoice_id' => $invoiceId,
                ]);

                $giftCard->status = 'amount_mismatch';
                $giftCard->save();

                AuditService::log(AuditService::GIFT_CARD_PAID, null, 'GiftCard', $giftCard->id,
                    ['status' => 'unpaid'], ['status' => 'amount_mismatch'], 'invoiceninja_amount_mismatch:role_id:'.$giftCard->role_id);

                return;
            }

            $giftCard->activate();
            $didActivate = true;

            AuditService::log(AuditService::GIFT_CARD_PAID, null, 'GiftCard', $giftCard->id,
                ['status' => 'unpaid'], ['status' => 'active'], 'invoiceninja:role_id:'.$giftCard->role_id);
        });

        if ($didActivate) {
            (new EmailService)->sendGiftCardEmails($giftCard->refresh());
        }

        return response()->json(['status' => 'success']);
    }

    public function purchaseWebhook(Request $request, $sale)
    {
        $sale = Sale::where('id', UrlUtils::decodeId($sale))
            ->where('payment_method', 'invoiceninja')
            ->where('transaction_reference', 'LIKE', 'sub:%')
            ->first();

        if (! $sale) {
            return response()->json(['status' => 'error', 'message' => 'Sale not found'], 400);
        }

        $user = $sale->event->user;

        // Validate webhook secret
        $headerSecret = $request->header('X-Webhook-Secret');
        if (! $headerSecret || ! $user->invoiceninja_webhook_secret || ! hash_equals($user->invoiceninja_webhook_secret, $headerSecret)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid webhook secret'], 400);
        }

        // The reference MUST stay null. This sale is found by `transaction_reference LIKE 'sub:%'`
        // (see the lookup above), so writing a real reference here would make the row permanently
        // unfindable by any later webhook. The payload carries no amount either, so there is nothing
        // to reconcile.
        app(SaleSettlementService::class)->settle(
            $sale,
            null,
            null,
            'invoiceninja_purchase',
            onlyWhenUnpaid: true,
        );

        return response()->json(['status' => 'success']);
    }

    public function eventPurchaseWebhook(Request $request, $event)
    {
        $event = Event::find(UrlUtils::decodeId($event));

        if (! $event) {
            return response()->json(['status' => 'error', 'message' => 'Event not found'], 400);
        }

        $user = $event->user;

        // Validate webhook secret
        $headerSecret = $request->header('X-Webhook-Secret');
        if (! $headerSecret || ! $user->invoiceninja_webhook_secret || ! hash_equals($user->invoiceninja_webhook_secret, $headerSecret)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid webhook secret'], 400);
        }

        // Extract client email from webhook payload
        $payload = json_decode($request->getContent(), true);
        $clientEmail = null;
        if (isset($payload['client']['contacts']) && count($payload['client']['contacts']) > 0) {
            $clientEmail = $payload['client']['contacts'][0]['email'] ?? null;
        }

        if (! $clientEmail) {
            \Log::warning('Invoice Ninja event purchase webhook missing client email', [
                'event_id' => $event->id,
            ]);

            return response()->json(['status' => 'error', 'message' => 'Missing client email'], 400);
        }

        // Find the most recent unpaid sale for this event matching the client email
        $sale = Sale::where('event_id', $event->id)
            ->where('payment_method', 'invoiceninja')
            ->where('email', $clientEmail)
            ->where('status', 'unpaid')
            ->where('transaction_reference', 'LIKE', 'sub:%')
            ->orderBy('id', 'desc')
            ->first();

        if (! $sale) {
            return response()->json(['status' => 'error', 'message' => 'Sale not found'], 400);
        }

        $readyToSettle = app(InvoiceNinjaGateway::class)->preparePaymentLinkSale($sale, $event, $payload);

        if ($readyToSettle) {
            // receivedAmount is null on purpose - the reconciliation above has already run, against
            // the invoice total rather than legTotalPayment(), and passing it would have the service
            // overwrite the server-computed payment_amount with the payload's own figure.
            //
            // onlyWhenUnpaid preserves this rail's gate: a sale in amount_mismatch stays there for a
            // human rather than clearing itself on a retry.
            app(SaleSettlementService::class)->settle(
                $sale,
                null,
                null,
                'invoiceninja_event_purchase',
                onlyWhenUnpaid: true,
            );
        }

        return response()->json(['status' => 'success']);
    }
}
