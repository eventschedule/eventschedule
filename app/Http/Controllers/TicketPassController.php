<?php

namespace App\Http\Controllers;

use App\Jobs\NotifyWaitlist;
use App\Models\Event;
use App\Models\Sale;
use App\Services\Mail\EmailService;
use App\Services\Mail\InstallMail;
use App\Services\Outbound\WebhookService;
use App\Services\Ticketing\PassBookingService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class TicketPassController extends Controller
{
    /**
     * Reserve a seat for a covered occurrence in advance (pass advance booking).
     * Authenticated by the sale secret in the URL (the holder's private link).
     */
    public function passBook(Request $request, $eventId, $secret)
    {
        $event = Event::findOrFail(UrlUtils::decodeId($eventId));
        $sale = Sale::where('event_id', $event->id)->where('secret', $secret)->firstOrFail();

        $back = redirect()->route('ticket.view', [
            'event_id' => UrlUtils::encodeId($event->id),
            'secret' => $sale->secret,
        ]);

        $bookEventId = UrlUtils::decodeId($request->input('book_event_id'));
        $date = $request->input('date');
        // Reject a malformed date here so book()'s Carbon::parse() can't 500 on garbage.
        if (! $bookEventId || ! $date || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            return $back->with('error', __('messages.pass_invalid_date'));
        }

        try {
            $result = app(PassBookingService::class)->book($sale, (int) $bookEventId, $date, now());
        } catch (QueryException $e) {
            report($e);

            return $back->with('error', __('messages.error'));
        }

        if ($result->ok) {
            $bookedEvent = Event::with('user')->find((int) $bookEventId);
            if ($bookedEvent) {
                (new EmailService)->sendPassBookingConfirmation(
                    $sale, $bookedEvent, $date, $bookedEvent->getRoleWithEmailSettings(), queue: true
                );
            }

            WebhookService::dispatch('ticket.booked', $sale, null, [
                'booked_event_id' => UrlUtils::encodeId((int) $bookEventId),
                'booked_event_date' => $date,
            ]);

            return $back->with('message', __('messages.pass_booking_confirmed'));
        }

        return $back->with('error', $this->passBookingStatusMessage($result->status));
    }

    /**
     * Release an advance reservation, returning the seat to the shared pool.
     */
    public function passCancelBooking(Request $request, $eventId, $secret)
    {
        $event = Event::findOrFail(UrlUtils::decodeId($eventId));
        $sale = Sale::where('event_id', $event->id)->where('secret', $secret)->firstOrFail();

        $back = redirect()->route('ticket.view', [
            'event_id' => UrlUtils::encodeId($event->id),
            'secret' => $sale->secret,
        ]);

        $bookEventId = UrlUtils::decodeId($request->input('book_event_id'));
        $date = $request->input('date');
        if (! $bookEventId || ! $date || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date)) {
            return $back->with('error', __('messages.error'));
        }

        try {
            $result = app(PassBookingService::class)->cancel(
                $sale,
                (int) $bookEventId,
                $date,
                allowForfeit: $request->boolean('forfeit_ack'),
            );
        } catch (QueryException $e) {
            report($e);

            return $back->with('error', __('messages.error'));
        }

        if ($result->ok) {
            WebhookService::dispatch('ticket.booking_cancelled', $sale, null, [
                'booked_event_id' => UrlUtils::encodeId((int) $bookEventId),
                'booked_event_date' => $date,
                'forfeited' => $result->status === 'forfeited',
            ]);

            // The seat returned to the pool; offer it to the waitlist - but only
            // for an occurrence that hasn't started (a forfeit can land after
            // start, and a "spot opened" email for a running event is noise that
            // burns the guest's one-shot notification). A time-less event has no
            // start instant, so fall back to comparing calendar dates.
            $bookedEvent = Event::find((int) $bookEventId);
            $occurrenceUpcoming = $bookedEvent && ($bookedEvent->starts_at
                ? $bookedEvent->occurrenceStartUtc($date)->isFuture()
                : $date >= $bookedEvent->scheduleToday(now()));
            if ($occurrenceUpcoming) {
                NotifyWaitlist::dispatch((int) $bookEventId, $date);
            }

            return $back->with('message', $result->status === 'forfeited'
                ? __('messages.pass_booking_forfeited')
                : __('messages.pass_booking_cancelled'));
        }

        return $back->with('error', $this->passBookingStatusMessage($result->status));
    }

    /**
     * "Email me my pass link": re-send the holder's private pass link to the
     * email on file. Always responds the same way so a pass's existence can't
     * be probed.
     */
    public function resendPassLink(Request $request)
    {
        $request->validate([
            'event_id' => 'required|string',
            'email' => 'required|email',
        ]);

        if (! InstallMail::sends()) {
            return back()->with('error', __('messages.no_mail_pass_link'));
        }

        $generic = back()->with('message', __('messages.pass_link_sent_if_found'));

        $event = Event::find(UrlUtils::decodeId($request->event_id));
        if (! $event) {
            return $generic;
        }

        $sale = Sale::where('event_id', $event->id)
            ->where('email', $request->email)
            ->where('status', 'paid')
            ->whereHas('saleTickets.ticket', fn ($q) => $q->where('is_pass', true))
            ->latest()
            ->first();

        if ($sale) {
            $role = $event->getRoleWithEmailSettings();
            if ($role) {
                try {
                    (new EmailService)->sendTicketEmail($sale, $role, queue: true);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $generic;
    }

    /**
     * Map a PassBookingService status to a user-facing message, reusing the
     * scanner's neutral pass vocabulary where it applies.
     */
    private function passBookingStatusMessage(string $status): string
    {
        return match ($status) {
            'sold_out' => __('messages.sold_out'),
            'limit_reached' => __('messages.pass_limit_reached'),
            'expired' => __('messages.pass_expired'),
            'not_covered' => __('messages.pass_not_covered'),
            'already_booked' => __('messages.pass_already_booked'),
            'invalid_date' => __('messages.pass_invalid_date'),
            'too_late' => __('messages.pass_cancel_too_late'),
            'confirm_forfeit' => __('messages.pass_forfeit_confirm_notice'),
            default => __('messages.error'),
        };
    }
}
