<?php

namespace App\Actions\Ticketing;

use App\Models\Sale;
use App\Services\Appointments\AppointmentService;
use App\Services\Events\Occurrences;
use App\Services\Mail\EmailService;
use App\Services\Ticketing\BuyersMail;
use Illuminate\Support\Facades\Log;

/**
 * The sweep behind BuyersMail: a sale that was paid a few minutes ago and still owes its buyer a mail
 * is one whose process was stopped between the payment and the queue, so the mail is queued now
 * (docs/REFACTOR_PLAN.md, F-Safe 1(b)). `app:queue-owed-mail`, on both cron rails.
 *
 * It sends what the payment itself would have: the tickets (or the booking's mail) and the owner's
 * notice, through the same methods and the same mark, so whichever of the two comes first is the only
 * one. The webhooks and the conversion report are not repeated.
 */
final class QueueOwedMail
{
    /** Not before this: a payment still being settled mails its own buyer. */
    public const GRACE_MINUTES = 5;

    /** Not after this: a cron that was off for a week does not write to a week of buyers. */
    public const MAX_AGE_HOURS = 48;

    /** Sales in one run, and the seconds after which it starts no more: with no queue each mail is sent here. */
    public const PER_RUN = 50;

    private const SECONDS = 120;

    /** More than this at once is not a process stopped here and there: something is broken, and somebody is told. */
    public const TOO_MANY = 20;

    public function __construct(
        private readonly BuyersMail $owed,
        private readonly EmailService $mail,
        private readonly AppointmentService $appointments,
    ) {}

    /** @return list<int> the sales whose mail it queued */
    public function handle(int $limit = self::PER_RUN): array
    {
        $until = microtime(true) + self::SECONDS;
        $sent = [];
        $owed = $this->owed->owedBetween(now()->subHours(self::MAX_AGE_HOURS), now()->subMinutes(self::GRACE_MINUTES), $limit);

        if ($owed->count() > self::TOO_MANY) {
            report(new \RuntimeException('Many paid sales at once were left without their mail: '.$owed->count().' or more, sale '.$owed->first().' first'));
        }

        foreach ($owed as $saleId) {
            if (microtime(true) > $until) {
                break;
            }

            try {
                if ($this->mail($saleId)) {
                    $sent[] = $saleId;
                }
            } catch (\Throwable $e) {
                // The next sale still gets its mail; this one is tried again, MAX_TRIES times.
                report($e);
            }
        }

        if ($sent) {
            Log::warning('Queued the mail of paid sales that had been left without it', ['sale_ids' => $sent]);
        }

        return $sent;
    }

    private function mail(int $saleId): bool
    {
        // Counted before anything is tried, so a sale that takes the process down with it is not
        // the first of every run for two days.
        $try = $this->owed->countTry($saleId);
        if ($try === null) {
            return false;
        }

        // Read as it is now, not with the others when the run began: it may have been refunded since.
        $sale = Sale::with('event.creatorRole')->find($saleId);
        if (! $sale || ! $this->isStillOwed($sale)) {
            $this->owed->giveUp($saleId);

            return false;
        }

        // A buyer whose language nobody recorded is written to in the schedule's.
        $locale = app()->getLocale();
        app()->setLocale($sale->event->getLanguageCode());

        try {
            // The last try marks first and queues each mail on its own, so that one ticket of a party
            // that will never go does not keep the others from theirs.
            $this->queue($sale, $try < BuyersMail::MAX_TRIES);
        } finally {
            app()->setLocale($locale);
        }

        return ! $this->owed->isOwed($saleId);
    }

    /**
     * Refunded, cancelled, deleted, its event or schedule gone, or the show over: nobody is waiting for
     * these tickets. Asked before anything is tried, and again under the sale's lock with the mark.
     */
    private function isStillOwed(Sale $sale): bool
    {
        return $sale->status === 'paid' && ! $sale->is_deleted
            && $sale->event && ! $sale->event->is_cancelled
            && ! $sale->event->creatorRole?->is_deleted
            && ! $this->isOver($sale);
    }

    /** Over when the door has closed on its date (Occurrences::checkInWindow()). A pass is for other dates too. */
    private function isOver(Sale $sale): bool
    {
        $date = (string) ($sale->event_date ?: $sale->event->saleEventDateFromStartsAt());

        return $sale->event->starts_at && ! $sale->isPass()
            && (new Occurrences($sale->event))->checkInWindow($date)['end']->isPast();
    }

    private function queue(Sale $sale, bool $atomic): void
    {
        $when = $this->isStillOwed(...);

        if (! $sale->event->appointment_type_id) {
            $this->mail->sendLegConfirmationEmails($sale, $atomic, $when);
        } elseif ($sale->confirmed_at) {
            // Confirmed, and stopped before the mail (while Outlook made the Teams meeting, say).
            $this->mail->sendAppointmentConfirmationEmails($sale, owed: true, atomic: $atomic, when: $when);
        } elseif ($sale->event->isAwaitingCreatorApproval()) {
            $this->mail->sendAppointmentPendingEmails($sale, $atomic, $when);
        } else {
            $this->appointments->confirm($sale, $when);
        }
    }
}
