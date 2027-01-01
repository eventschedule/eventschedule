<?php

namespace App\Services\Mail;

use App\Jobs\SendQueuedEmail;
use App\Mail\AppointmentBookedNotification;
use App\Mail\AppointmentCancelled;
use App\Mail\AppointmentConfirmed;
use App\Mail\AppointmentDeclined;
use App\Mail\AppointmentPaymentDue;
use App\Mail\AppointmentPending;
use App\Mail\AppointmentRescheduled;
use App\Mail\GiftCardReceipt;
use App\Mail\GiftCardRecipient;
use App\Mail\GiftCardSaleNotification;
use App\Mail\NewSaleNotification;
use App\Mail\PassBookingConfirmation;
use App\Mail\TicketPurchase;
use App\Models\AppointmentType;
use App\Models\Event;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Queue\UrgentQueue;
use App\Services\Admin\UsageTrackingService;
use App\Services\Appointments\AppointmentHostService;
use App\Services\Appointments\AppointmentService;
use App\Services\Messaging\OneSignalService;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleMailServer;
use App\Services\Ticketing\BuyersMail;
use App\Support\LostTransaction;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmailService
{
    const ERROR_NOT_CONFIGURED = 'not_configured';

    const ERROR_SEND_FAILED = 'send_failed';

    const ERROR_SKIPPED = 'skipped';

    /** Whether a buyer's mail is being queued in one transaction with the mark that says so (BuyersMail::once()). */
    private bool $withTheMark = false;

    /** Whether these are many buyers' mails, none of whom is waiting for one (inBulk()). */
    private bool $inBulk = false;

    /**
     * From here on this sends to many at once (an attendee list being imported), so its mail waits in the
     * ordinary queue: on the urgent one, five hundred of them would stand before the next buyer's ticket.
     */
    public function inBulk(): static
    {
        $this->inBulk = true;

        return $this;
    }

    /**
     * Whether mail can go out on a schedule's behalf, under the one transport rule the sends share.
     *
     * Hosted: TRANSACTIONAL mail (something the recipient bought or booked) needs only a schedule to
     * speak for, because it falls back to the platform mailer when that schedule has no SMTP of its
     * own. Everything else needs the schedule's own email settings.
     *
     * Selfhost: there is no per-schedule sender at all. The Email Settings tab is hosted-only, so
     * hasEmailSettings() is always false there, and every mail goes through the install's one
     * mailer. The only question is whether MAIL_MAILER is a real transport rather than log/array.
     */
    public static function canSendScheduleMail(?Role $role, bool $transactional = false): bool
    {
        if (config('app.hosted')) {
            return $transactional
                ? $role !== null
                : ($role !== null && $role->hasEmailSettings());
        }

        return ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /**
     * Send ticket purchase email
     */
    public function sendTicketEmail(Sale $sale, ?Role $role = null, bool $queue = true): string|true
    {
        // Appointment bookings never get the QR ticket email. A resend re-sends the appointment
        // confirmation, and only for a booking that is actually confirmed.
        if ($sale->event?->appointment_type_id) {
            if (! $sale->confirmed_at || $sale->event->is_cancelled) {
                return self::ERROR_SKIPPED;
            }
            $this->sendAppointmentGuestMail($sale, AppointmentConfirmed::class);

            return true;
        }

        // Skip sending to test/example email addresses
        if ($this->isTestEmail($sale->email)) {
            return self::ERROR_SKIPPED;
        }

        // Skip sending for demo role
        if (is_demo_role($role)) {
            return self::ERROR_SKIPPED;
        }

        try {
            $event = $sale->event;

            // If no role provided, try to get it from the event
            if (! $role && $event) {
                $role = $event->getRoleWithEmailSettings();
            }

            // Check if we should send email.
            //
            // A buyer's ticket is transactional: somebody paid, so they must receive what they
            // bought. When the schedule has no sender of its own we fall back to the platform
            // rather than dropping the mail. This matters most for the free plan, whose organizers
            // almost never configure SMTP, and whose buyers still need their receipts -
            // without the fallback the tier would take money and deliver nothing, silently, because
            // this failure is a swallowed return value. The per-schedule sender remains the branded
            // upgrade. Sale notifications to editors keep the stricter gate; newsletters do not, they
            // fall back to the platform mailer as well, bounded by ScheduleLimits::canSendAudienceMail().
            if (config('app.hosted')) {
                if (! $role) {
                    return self::ERROR_NOT_CONFIGURED;
                }
            } else {
                // For selfhosted, check if a real mail transport is configured
                $mailer = config('mail.default');
                if (in_array($mailer, ['log', 'array'])) {
                    return self::ERROR_NOT_CONFIGURED;
                }
            }

            $mailable = new TicketPurchase($sale, $event, $role);

            if ($queue) {
                $this->queueForBuyer($mailable, $sale, $role);
            } else {
                if (config('app.hosted') && $role) {
                    app(RoleMailerService::class)->sendForRole($role, $sale->email, $mailable);
                } else {
                    Mail::to($sale->email)->send($mailable);
                }
            }

            return true;
        } catch (\Throwable $e) {
            LostTransaction::rethrow($e);
            Log::error('Failed to send ticket email: '.$e->getMessage(), [
                'sale_id' => $sale->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return self::ERROR_SEND_FAILED;
        }
    }

    /**
     * Confirm a single advance booking (pass holder reserved an occurrence).
     *
     * Transactional, so it mirrors sendTicketEmail's transport guards: on hosted it needs only a
     * schedule to speak for and falls back to the platform mailer when that schedule has no SMTP of
     * its own; on selfhost it needs a real mail transport. It used to demand the schedule's own
     * email settings on hosted, so a holder on the platform mailer booked a date and heard nothing.
     */
    public function sendPassBookingConfirmation(Sale $sale, Event $bookedEvent, string $date, ?Role $role = null, bool $queue = true): string|true
    {
        if ($this->isTestEmail($sale->email)) {
            return self::ERROR_SKIPPED;
        }

        if (is_demo_role($role)) {
            return self::ERROR_SKIPPED;
        }

        try {
            if (! $role) {
                $role = $sale->event?->getRoleWithEmailSettings();
            }

            if (config('app.hosted')) {
                if (! $role) {
                    return self::ERROR_NOT_CONFIGURED;
                }
            } else {
                $mailer = config('mail.default');
                if (in_array($mailer, ['log', 'array'])) {
                    return self::ERROR_NOT_CONFIGURED;
                }
            }

            $mailable = new PassBookingConfirmation($sale, $bookedEvent, $date, $role);

            if ($queue) {
                SendQueuedEmail::dispatch($mailable, $sale->email, $role?->id, $sale->mailLocale(app()->getLocale()))
                    ->onQueue(UrgentQueue::open());
            } elseif (config('app.hosted') && $role) {
                app(RoleMailerService::class)->sendForRole($role, $sale->email, $mailable);
            } else {
                Mail::to($sale->email)->send($mailable);
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send pass booking confirmation: '.$e->getMessage(), [
                'sale_id' => $sale->id,
                'error' => $e->getMessage(),
            ]);

            return self::ERROR_SEND_FAILED;
        }
    }

    /**
     * Send gift card emails after activation: the card to the recipient, a receipt
     * to the purchaser, and a sale notification to opted-in editors. Only fires for
     * active cards. Call outside DB transactions so a rollback does not leave queued
     * emails behind.
     */
    public function sendGiftCardEmails(GiftCard $giftCard, bool $recipientOnly = false): void
    {
        if ($giftCard->status !== 'active') {
            Log::warning('Skipping gift card emails: card not active', [
                'gift_card_id' => $giftCard->id,
                'status' => $giftCard->status,
            ]);

            return;
        }

        $role = $giftCard->role;

        if (is_demo_role($role)) {
            return;
        }

        // Check the mail transport (mirrors sendTicketEmail)
        if (config('app.hosted')) {
            if (! $role || ! $role->hasEmailSettings()) {
                return;
            }
        } else {
            $mailer = config('mail.default');
            if (in_array($mailer, ['log', 'array'])) {
                return;
            }
        }

        // The schedule's, as the page the card was bought on and the one this mail opens: whatever
        // makes a card active is no reader of it (its organizer, or a payment webhook).
        $language = is_valid_language_code($role->language_code) ? $role->language_code : app()->getLocale();

        try {
            if (! $this->isTestEmail($giftCard->recipient_email)) {
                SendQueuedEmail::dispatch(
                    new GiftCardRecipient($giftCard, $role),
                    $giftCard->recipient_email,
                    $role->id,
                    $language
                )->onQueue(UrgentQueue::open());
            }

            if ($recipientOnly) {
                return;
            }

            // Skip the separate receipt when the buyer sent the card to themselves
            if (strcasecmp($giftCard->purchaser_email, $giftCard->recipient_email) !== 0
                && ! $this->isTestEmail($giftCard->purchaser_email)) {
                SendQueuedEmail::dispatch(
                    new GiftCardReceipt($giftCard, $role),
                    $giftCard->purchaser_email,
                    $role->id,
                    $language
                )->onQueue(UrgentQueue::open());
            }

            $editors = (new NotificationEmails($role))->getEditorsWantingNotification('new_sale');
            foreach ($editors as $editor) {
                SendQueuedEmail::dispatch(
                    new GiftCardSaleNotification($giftCard, $role, $editor),
                    $editor->email,
                    $role->id,
                    $editor->language_code ?? app()->getLocale()
                );
            }

            app(NotificationEmailService::class)
                ->sendMailable($role, 'new_sale', new GiftCardSaleNotification($giftCard, $role), $editors);
        } catch (\Exception $e) {
            Log::error('Failed to send gift card emails: '.$e->getMessage(), [
                'gift_card_id' => $giftCard->id,
            ]);
        }
    }

    /**
     * Send new sale notification to opted-in editors
     */
    public function sendNewSaleNotification(Sale $sale, Event $event, Role $role, bool $isFirstSale = false): void
    {
        if (is_demo_role($role)) {
            return;
        }

        // Ongoing sale notifications are Pro. The FIRST paid sale on an event always notifies,
        // whatever the plan: it costs nothing, it is the moment a free organizer finds out the
        // product works, and without it they would have to poll the Sales page to learn anything
        // sold at all.
        if (! $isFirstSale && ! $role->isPro()) {
            return;
        }

        $editors = (new NotificationEmails($role))->getEditorsWantingNotification('new_sale');

        // Push is an independent channel - mirror the email to editors who have
        // enabled push, regardless of whether email/SMTP is configured. No-op
        // when OneSignal is unconfigured or the editor has not opted in.
        foreach ($editors as $editor) {
            OneSignalService::pushToUser($editor, [
                'title_key' => 'messages.push_new_sale_title',
                'body_key' => 'messages.push_new_sale_body',
                'body_params' => ['event' => $event->name],
                'url' => route('sales'),
                'options' => ['icon' => $role->profile_image_url],
            ], $role);
        }

        // Email requires a configured mail transport.
        if (config('app.hosted')) {
            if (! $role->hasEmailSettings()) {
                return;
            }
        } else {
            $mailer = config('mail.default');
            if (in_array($mailer, ['log', 'array'])) {
                return;
            }
        }

        foreach ($editors as $editor) {
            try {
                $mailable = new NewSaleNotification($sale, $event, $role, $editor);

                SendQueuedEmail::dispatch(
                    $mailable,
                    $editor->email,
                    $role->id,
                    $editor->language_code ?? app()->getLocale()
                );
            } catch (\Exception $e) {
                Log::error('Failed to send sale notification: '.$e->getMessage(), [
                    'sale_id' => $sale->id,
                    'editor_id' => $editor->id,
                ]);
            }
        }

        app(NotificationEmailService::class)
            ->sendMailable($role, 'new_sale', new NewSaleNotification($sale, $event, $role), $editors);
    }

    /**
     * Dispatch ticket confirmation to the buyer and new-sale notification to editors.
     * Only fires when the sale is fully paid - prevents leaks for abandoned checkouts,
     * failed payments, and amount-mismatch webhooks. Call outside DB transactions so a
     * rollback does not leave queued emails behind.
     */
    public function sendSaleConfirmationEmails(Sale $sale): void
    {
        if ($sale->status !== 'paid') {
            Log::warning('Skipping sale confirmation emails: sale not paid', [
                'sale_id' => $sale->id,
                'status' => $sale->status,
            ]);

            return;
        }

        // Appointment bookings confirm through the appointment service (idempotent): calendar sync
        // create + the guest AppointmentConfirmed email. Catches the Stripe webhook, payment-URL
        // success, and mark-paid, all of which route through here.
        if ($sale->event?->appointment_type_id) {
            $event = $sale->event;
            if ($event->is_cancelled) {
                // Late payment on a dead booking (e.g. a Stripe webhook reviving an expired sale):
                // never send "request received"/confirmation for it. Money reconciliation is manual.
                Log::warning('Payment arrived for a cancelled appointment booking', ['sale_id' => $sale->id]);

                return;
            }
            $pivot = $event->roles()->where('roles.id', $event->creator_role_id)->first()?->pivot;
            if ($pivot && is_null($pivot->is_accepted)) {
                // Paid but awaiting approval: send "request received", not a confirmation - but only
                // when the payment itself is the trigger (online methods). Cash/free pending mails
                // already went out at booking time; a later mark-paid must not repeat them.
                if (AppointmentType::paysOnline($sale->payment_method)) {
                    $this->sendAppointmentPendingEmails($sale);
                }
            } else {
                app(AppointmentService::class)->confirm($sale);
            }

            return;
        }

        // Everything below belongs to ONE event: the ticket email carries that event's QR, the
        // push its name, and the new-sale notice goes to that event's schedule. A checkout that
        // spanned several events therefore has to run it once per leg - driving it from the order
        // primary alone sends the buyer a ticket for the leg that happens to anchor the order and
        // never tells them about the events they also paid for.
        //
        // orderLegs() is just [$sale] for an ordinary sale, so the single-event path is untouched.
        foreach ($sale->orderLegs() as $leg) {
            // A leg released before the payment landed keeps its own status - the paid cascade
            // deliberately skips cancelled/refunded/expired rows - so it gets no ticket.
            if ($leg->status !== 'paid') {
                continue;
            }

            $this->sendLegConfirmationEmails($leg);
        }
    }

    /**
     * Take the sale's mark and queue its buyer's mail with $queue, which answers whether every mail got
     * there. False when this call did not queue it: somebody else has, or it failed, and then nobody else
     * is told either. Where the mark and the queue are one transaction, a mail that did not get there undoes
     * both, and the sweep tries again (QueueOwedMail).
     */
    private function mailOnce(Sale $sale, callable $queue, bool $atomic = true, ?callable $when = null): bool
    {
        try {
            return app(BuyersMail::class)->once($sale, function (bool $together) use ($sale, $queue) {
                $this->withTheMark = $together;

                try {
                    if (! $queue() && $together) {
                        throw new \RuntimeException('The mail of sale '.$sale->id.' could not be queued');
                    }
                } finally {
                    $this->withTheMark = false;
                }
            }, $atomic, $when);
        } catch (\Throwable $e) {
            LostTransaction::rethrow($e);
            Log::error('Failed to queue the mail of a paid sale: '.$e->getMessage(), ['sale_id' => $sale->id]);
            report($e);

            return false;
        }
    }

    /**
     * Queue each ticket of a sale to whoever holds it; false when one could not be.
     *
     * @param  iterable<Sale>  $tickets
     */
    private function ticketsQueued(iterable $tickets, ?Role $role): bool
    {
        $all = true;
        foreach ($tickets as $ticket) {
            $all = $this->sendTicketEmail($ticket, $role) !== self::ERROR_SEND_FAILED && $all;
        }

        return $all;
    }

    /**
     * A mail to a buyer, in the language they bought in (Sale::guestLanguage()), else the request's:
     * SetUserLanguage ignores the POST's ?lang, so without the record a guest who read the translation
     * was mailed in the other language.
     *
     * A queued mail waits for the open transaction to commit (SendQueuedEmail), so that no worker finds
     * a sale that is not there yet. Not one that is stored WITH the mark: its job is a row of the same
     * transaction, which no worker sees before the sale either, and waiting would open the very gap the
     * transaction closes.
     */
    private function queueForBuyer(Mailable $mailable, Sale $sale, ?Role $role): void
    {
        $job = new SendQueuedEmail($mailable, $sale->email, $role?->id, $sale->mailLocale(app()->getLocale()));

        $job->onQueue($this->inBulk ? null : UrgentQueue::open());

        dispatch($this->withTheMark ? $job->beforeCommit() : $job);
    }

    /**
     * The buyer's ticket and the owner's new-sale notice for ONE event's sale.
     *
     * Split out of sendSaleConfirmationEmails() so a multi-event order can run it per leg; the
     * group (individual-tickets) fan-out inside a single leg is unchanged. The sweep asks it for one
     * leg too (QueueOwedMail), with $atomic false on its last try and $when, its own last look at the sale.
     */
    public function sendLegConfirmationEmails(Sale $sale, bool $atomic = true, ?callable $when = null): void
    {
        try {
            $event = $sale->event;
            if (! $event) {
                return;
            }

            // A group is one leg's tickets, so every row is this event's.
            $tickets = $event->individual_tickets && $sale->group_id && $sale->isPrimarySale()
                ? Sale::where('group_id', $sale->id)->get()->each->setRelation('event', $event)
                : collect([$sale]);

            // The mail before the push: with no queue of its own an install sends each here and now, and
            // the push asks OneSignal's server. Once a sale, whoever asks (BuyersMail).
            $role = $event->getRoleWithEmailSettings();
            if (! $this->mailOnce($sale, fn () => $this->ticketsQueued($role ? $tickets : [], $role), $atomic, $when)) {
                return;
            }

            // Push is an independent channel: send buyer confirmation push(es)
            // even when no email transport is configured. Resolve any associated
            // role for the Pro-gate and notification branding.
            $pushRole = $role ?: $event->roles->first();
            foreach ($tickets as $ticketSale) {
                $this->pushTicketConfirmation($ticketSale, $event, $pushRole);
            }

            if (! $role) {
                return;
            }

            // Is this the event's first paid sale? Counted excluding this one, and excluding the
            // grouped guest rows that individual-ticket orders create, so a single order of five
            // does not read as five sales. Drives the always-send carve-out in
            // sendNewSaleNotification(): a free organizer gets told their first ticket sold.
            $isFirstSale = ! Sale::where('event_id', $sale->event_id)
                ->where('id', '!=', $sale->id)
                ->where('status', 'paid')
                ->where('is_deleted', false)
                ->whereNotIn('payment_method', ['rsvp', 'import'])
                // Primaries and ungrouped sales. A primary carries group_id = its own id, so
                // whereNull() alone matched nothing on an individual-tickets event and every order
                // looked like the first. Same idiom SaleAdminController uses in four other places.
                ->where(fn ($q) => $q->whereNull('group_id')->orWhereColumn('group_id', 'id'))
                ->exists();

            $this->sendNewSaleNotification($sale, $event, $role, $isFirstSale);
        } catch (\Throwable $e) {
            LostTransaction::rethrow($e);
            // Whatever it was, the other events of the order still get their tickets.
            Log::error('Failed to send sale confirmation emails: '.$e->getMessage(), [
                'sale_id' => $sale->id,
                'event_id' => $sale->event_id,
            ]);
        }
    }

    /**
     * Guest confirmation + owner "new booking" notification (called by AppointmentService::confirm).
     *
     * $owed when the booking was paid and its guest has heard nothing yet: then it is that mail, once,
     * whether the payment, the owner's Accept or the sweep comes to it first. Otherwise the guest was
     * told "request received", or owes nothing, and confirm()'s own latch keeps this to one.
     */
    public function sendAppointmentConfirmationEmails(Sale $sale, bool $owed = false, bool $atomic = true, ?callable $when = null): void
    {
        $mail = fn () => $this->sendAppointmentGuestMail($sale, AppointmentConfirmed::class);

        if (! $owed) {
            $mail();
        } elseif (! $this->mailOnce($sale, $mail, $atomic, $when)) {
            return;
        }

        $this->sendAppointmentOwnerNotification($sale, 'booked');
    }

    /**
     * Guest "request received" + owner "new request" notification (approval-required bookings).
     *
     * Of a paid booking, once, and not when the owner has said yes in the meantime (confirm() then
     * writes to both).
     */
    public function sendAppointmentPendingEmails(Sale $sale, bool $atomic = true, ?callable $when = null): void
    {
        $mail = fn () => $this->sendAppointmentGuestMail($sale, AppointmentPending::class);

        if ($sale->status !== 'paid') {
            $mail();
        } elseif (! $this->mailOnce($sale, $mail, $atomic, fn (Sale $now) => ! $now->confirmed_at && ($when === null || $when($now)))) {
            return;
        }

        $this->sendAppointmentOwnerNotification($sale, 'pending');
    }

    /** Guest "complete your payment" notice with the manage link (payment_url bookings). */
    public function sendAppointmentPaymentDueEmail(Sale $sale): void
    {
        $this->sendAppointmentGuestMail($sale, AppointmentPaymentDue::class);
    }

    /** Guest decline notice. */
    public function sendAppointmentDeclinedEmail(Sale $sale): void
    {
        $this->sendAppointmentGuestMail($sale, AppointmentDeclined::class);
    }

    /**
     * Guest cancellation notice (owner cancelled the booking). Not of one that is over: its event can be
     * cancelled or deleted, or its sale refunded, long after it was held, and the guest who was there is
     * not to hear that their appointment is off.
     */
    public function sendAppointmentGuestCancellation(Sale $sale): void
    {
        if ($sale->event?->getEndDateTime()->isPast()) {
            return;
        }

        $this->sendAppointmentGuestMail($sale, AppointmentCancelled::class);
    }

    /**
     * Owner cancellation notice. $wasPaid is captured pre-cancel by the caller (the sale's live
     * status has already flipped by the time the queued mailable renders).
     */
    public function sendAppointmentOwnerCancellation(Sale $sale, ?bool $wasPaid = null): void
    {
        $this->sendAppointmentOwnerNotification($sale, 'cancelled', $wasPaid);
    }

    /**
     * Reschedule notices.
     *
     * Deliberately NOT AppointmentPending for the back-to-pending case: that mailable cannot attach an
     * .ics, so the guest's calendar would keep showing the old time while the owner's had already
     * moved - exactly backwards. AppointmentRescheduled covers both, with a pending variant.
     *
     * @param  string  $oldStartsAt  Previous UTC `starts_at`, passed as a scalar (SerializesModels
     *                               re-fetches the event, which now holds the new time).
     * @param  bool  $notifyGuest  False when an owner chose "Don't notify". The calendar sync and the
     *                             other editors' notifications still happen.
     */
    public function sendAppointmentRescheduledEmails(
        Sale $sale,
        string $oldStartsAt,
        string $initiator = 'guest',
        bool $notifyGuest = true,
        ?string $note = null
    ): void {
        $event = $sale->event;
        if (! $event) {
            return;
        }

        $pending = $event->isAwaitingCreatorApproval();

        if ($notifyGuest) {
            $this->sendAppointmentGuestMail($sale, AppointmentRescheduled::class, [
                $oldStartsAt, $pending, $note,
            ]);
        }

        // The acting owner gets nothing, but their co-admins must: otherwise a second admin's calendar
        // silently shifts with no explanation. A guest-initiated move notifies everyone.
        //
        // 'rescheduled_pending', not a bare 'pending': a guest move on an approval-required type sends
        // the booking back to pending, and reporting that as an ordinary new request gave the owner an
        // email identical to any first-time booking - no old time, no short-notice warning, and no hint
        // that something they had already approved had changed underneath them.
        $this->sendAppointmentOwnerNotification(
            $sale,
            $pending ? 'rescheduled_pending' : 'rescheduled',
            null,
            $oldStartsAt,
            $initiator === 'owner' ? auth()->id() : null
        );
    }

    /** False when there was a mail to send and it could not be queued. */
    protected function sendAppointmentGuestMail(Sale $sale, string $mailClass, array $extraArgs = []): bool
    {
        try {
            $event = $sale->event;
            if (! $event) {
                return true;
            }
            $role = $event->getRoleWithEmailSettings() ?: $event->creatorRole;
            if (! $this->appointmentGuestMailGoesOut($sale)) {
                return true;
            }

            $this->queueForBuyer(new $mailClass($sale, $event, $role, $event->appointmentType, ...$extraArgs), $sale, $role);

            return true;
        } catch (\Exception $e) {
            LostTransaction::rethrow($e);
            Log::error('Failed to send appointment guest mail: '.$e->getMessage(), ['sale_id' => $sale->id]);

            return false;
        }
    }

    protected function sendAppointmentOwnerNotification(
        Sale $sale,
        string $kind,
        ?bool $wasPaid = null,
        ?string $oldStartsAt = null,
        ?int $excludeUserId = null
    ): void {
        try {
            $event = $sale->event;
            if (! $event) {
                return;
            }
            $role = $event->getRoleWithEmailSettings() ?: $event->creatorRole;
            if (! $role || ! $this->appointmentCanSend($role)) {
                return;
            }

            // Pending requests block the slot until the owner acts, so they ride the default-on
            // 'new_request' preference; booked/cancelled notices use the opt-in 'new_sale' one.
            $isMove = in_array($kind, ['rescheduled', 'rescheduled_pending'], true);
            $preference = ($isMove || $kind === 'pending') ? 'new_request' : 'new_sale';

            // A move satisfies EITHER preference. getEditorsWantingNotification() returns true only when
            // the key is absent, so an owner who explicitly set new_request:false - entirely reasonable on
            // an auto-approve schedule - got no notice of any reschedule at all, which is the exact silent
            // calendar drift the notification exists to prevent. Someone who turned BOTH off has asked for
            // silence and still gets it.
            $editors = (new NotificationEmails($role))->getEditorsWantingNotification($preference);
            if ($isMove) {
                $editors = $editors->concat((new NotificationEmails($role))->getEditorsWantingNotification('new_sale'))->unique('id');
            }
            $sharedAddressEditors = $editors;

            // The person the booking was made with hears about it whatever their preferences say
            // ("Sam gets the booking emails"): it is their own time. Added, nobody removed, and
            // asked here, at send time, so a host who has since left the team is not mailed.
            $editors = $editors->concat($this->appointmentHostRecipient($event, $editors))->values();

            foreach ($editors as $editor) {
                if ($this->isTestEmail($editor->email)) {
                    continue;
                }
                // The editor who performed the action does not need telling.
                if ($excludeUserId && $editor->id === $excludeUserId) {
                    continue;
                }
                SendQueuedEmail::dispatch(
                    new AppointmentBookedNotification($sale, $event, $role, $event->appointmentType, $kind, $wasPaid, $oldStartsAt),
                    $editor->email,
                    $role->id,
                    $editor->language_code ?? app()->getLocale()
                );
            }

            // The shared address is the team's copy, so it still hears about a change one editor
            // made themselves. A move satisfies either of its toggles, as it does for editors.
            app(NotificationEmailService::class)->sendMailable(
                $role,
                $isMove ? [$preference, 'new_sale'] : $preference,
                new AppointmentBookedNotification($sale, $event, $role, $event->appointmentType, $kind, $wasPaid, $oldStartsAt),
                $sharedAddressEditors
            );
        } catch (\Exception $e) {
            Log::error('Failed to send appointment owner notification: '.$e->getMessage(), ['sale_id' => $sale->id]);
        }
    }

    /**
     * The booking's host, as a one-item list, when they are still an owner or admin of the
     * schedule the booking is on and not already among $editors. Empty otherwise.
     *
     * @return Collection<int, User>
     */
    protected function appointmentHostRecipient(Event $event, Collection $editors): Collection
    {
        $hostId = (int) $event->appointment_host_user_id;

        if (! $hostId || ! $event->creator_role_id || $editors->contains('id', $hostId)
            || ! AppointmentHostService::isEligible((int) $event->creator_role_id, $hostId)) {
            return collect();
        }

        $host = User::find($hostId);

        return $host ? collect([$host]) : collect();
    }

    /**
     * Whether the guest of this booking is mailed at all: not a reserved test address, not the demo
     * schedule, and a schedule that can send appointment mail. The one test the guest mails apply,
     * public so the appointment API can say truthfully whether the guest was emailed.
     */
    public function appointmentGuestMailGoesOut(Sale $sale): bool
    {
        $event = $sale->event;
        $role = $event ? ($event->getRoleWithEmailSettings() ?: $event->creatorRole) : null;

        return $event
            && ! $this->isTestEmail((string) $sale->email)
            && ! is_demo_role($role)
            && $this->appointmentCanSend($role);
    }

    /**
     * Whether appointment mail can go out for this schedule: on hosted it needs the schedule's own
     * email settings. Public because the appointment API leaves out the paid types a guest could
     * not be sent a payment link for.
     */
    public function appointmentCanSend(?Role $role): bool
    {
        return config('app.hosted')
            ? ($role && $role->hasEmailSettings())
            : ! in_array(config('mail.default'), ['log', 'array']);
    }

    /**
     * Queue a ticket-confirmation push to the buyer (targeted by the hashed
     * email alias the guest portal sets on the confirmation page). No-op unless
     * OneSignal is configured and the buyer opted into push on their device.
     */
    protected function pushTicketConfirmation(Sale $sale, Event $event, ?Role $role): void
    {
        if ($this->isTestEmail($sale->email)) {
            return;
        }

        $url = $event->getGuestUrl(false, $sale->event_date ?? null, true);

        OneSignalService::pushToGuestEmail($sale->email, $sale->mailLocale(app()->getLocale()), [
            'title_key' => 'messages.push_ticket_title',
            'body_key' => 'messages.push_ticket_body',
            'body_params' => ['event' => $sale->eventAsRead($event)->name],
            'url' => $url ? Sale::withLanguage($url, $sale->linkLanguage($role, $event)) : $url,
            'options' => ['icon' => $role?->profile_image_url],
        ], $role);
    }

    /**
     * Send test email to verify SMTP credentials
     */
    public function sendTestEmail(Role $role, string $toEmail): bool
    {
        // Block test emails from demo account
        if (is_demo_role($role)) {
            throw new \Exception('Cannot send test emails from demo account');
        }

        try {
            if (config('app.hosted')) {
                // For hosted, use role's SMTP settings
                if (! $role->hasEmailSettings()) {
                    throw new \Exception('Role does not have email settings configured');
                }

                // Configure role-specific mailer
                $this->configureRoleMailer($role);
            }
            // For selfhost, use system email settings (no configuration needed)

            // Send simple test email
            $fromAddress = config('mail.from.address');
            $fromName = config('mail.from.name');

            if ($role->hasEmailSettings()) {
                $emailSettings = $role->getEmailSettings();
                if (! empty($emailSettings['from_address'])) {
                    $fromAddress = $emailSettings['from_address'];
                }
                if (! empty($emailSettings['from_name'])) {
                    $fromName = $emailSettings['from_name'];
                }
            }

            $testEmailCallback = function ($message) use ($toEmail, $fromAddress, $fromName) {
                $message->to($toEmail)
                    ->subject(__('messages.test_email_subject'))
                    ->from($fromAddress, $fromName);
            };

            // Use role-specific mailer if configured, otherwise use default
            if (config('app.hosted') && $role->hasEmailSettings()) {
                $mailerName = 'role_'.$role->id;
                Mail::mailer($mailerName)->raw(__('messages.test_email_body'), $testEmailCallback);
            } else {
                Mail::raw(__('messages.test_email_body'), $testEmailCallback);
            }

            UsageTrackingService::track(UsageTrackingService::EMAIL_TEST, $role->id);

            // Successful test send proves the credentials work, so clear any
            // previously recorded failure flag and let queued emails resume
            // using the role's custom SMTP.
            (new ScheduleMailServer($role))->clearEmailSettingsFailure();

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send test email: '.$e->getMessage(), [
                'role_id' => $role->id,
                'to_email' => $toEmail,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Configure mailer with role-specific SMTP settings
     */
    protected function configureRoleMailer(Role $role): void
    {
        $emailSettings = $role->getEmailSettings();

        if (empty($emailSettings)) {
            return;
        }

        // Create a unique mailer name for this role
        $mailerName = 'role_'.$role->id;

        // Configure the mailer
        Config::set("mail.mailers.{$mailerName}", [
            'transport' => 'smtp',
            'host' => $emailSettings['host'] ?? config('mail.mailers.smtp.host'),
            'port' => $emailSettings['port'] ?? config('mail.mailers.smtp.port'),
            'encryption' => $emailSettings['encryption'] ?? config('mail.mailers.smtp.encryption'),
            'username' => $emailSettings['username'] ?? null,
            'password' => $emailSettings['password'] ?? null,
            'timeout' => null,
            'local_domain' => config('mail.mailers.smtp.local_domain'),
        ]);
    }

    /**
     * Check if email is a test/example address that should not receive emails
     */
    protected function isTestEmail(string $email): bool
    {
        $email = strtolower($email);

        // Block example.com and related domains (RFC 2606 reserved domains)
        $testDomains = [
            '@example.com',
            '@example.org',
            '@example.net',
            '@test.com',
            '@test.org',
            '@test.net',
            '@localhost',
        ];

        foreach ($testDomains as $domain) {
            if (str_contains($email, $domain)) {
                return true;
            }
        }

        return false;
    }
}
