<?php

namespace App\Services\Ticketing;

use App\Models\Sale;
use App\Services\Mail\EmailService;
use App\Support\LostTransaction;

/**
 * Telling people that a sale has just been paid for: the buyer first, and nothing that fails takes
 * the next with it.
 *
 * It runs after the payment is stored, and a gateway that asks again is answered "already paid": what
 * is not said here is never said. So the mail with the tickets is queued before anything that can wait
 * for somebody else's server (Meta, Stripe) or trip over a subscriber's webhook, and every step is on
 * its own, a mail that cannot be queued included.
 */
final class PaidSaleNews
{
    public function __construct(private readonly EmailService $mail) {}

    /**
     * @param  Sale|null  $sale  as it is stored now, for the buyer's mail; null when this payment did not make it paid
     * @param  callable  ...$then  the rest, in order: what is quick and ours first, another company's server last
     */
    public function tell(?Sale $sale, callable ...$then): void
    {
        if ($sale) {
            array_unshift($then, fn () => $this->mail->sendSaleConfirmationEmails($sale));
        }

        foreach ($then as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                LostTransaction::rethrow($e);
                report($e);
            }
        }
    }
}
