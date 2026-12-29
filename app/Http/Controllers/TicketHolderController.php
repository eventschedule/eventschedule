<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Sale;
use App\Services\Media\QrCodeUtils;
use App\Services\Ticketing\PassBookingService;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use App\Utils\UrlUtils;

/**
 * Moved verbatim out of TicketController (docs/REFACTOR_PLAN.md, S2.9).
 */
class TicketHolderController extends Controller
{
    public function tickets()
    {
        $user = auth()->user();
        $past = request()->query('past') == 1;

        $sortBy = request()->get('sort_by', 'event_date');
        $sortDir = request()->get('sort_dir', '');
        $allowedSortColumns = ['event_date', 'status', 'event_name'];
        if (! in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'event_date';
        }

        // event.creatorRole: each row renders localStartsAt(), which resolves the schedule's zone.
        // event.roles: each row names the event's venue, and the venue accessor reads roles.
        $query = Sale::with('event.creatorRole', 'event.roles', 'saleTickets')
            ->where('user_id', $user->id)
            ->where('is_deleted', false);

        if ($past) {
            $query->where(function ($q) {
                $q->where('event_date', '<', now()->subDay()->startOfDay())
                    ->orWhereHas('event', function ($eq) {
                        $eq->where('starts_at', '<', now()->subDay()->startOfDay());
                    });
            })
                ->whereDoesntHave('event', function ($eq) {
                    $eq->where('duration', '>=', 24)
                        ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                });
            $defaultDir = 'desc';
            $sortDir = $sortDir ? (strtolower($sortDir) === 'asc' ? 'asc' : 'desc') : $defaultDir;
            if ($sortBy === 'event_name') {
                $query->orderBy(
                    Event::select('name')->whereColumn('events.id', 'sales.event_id'),
                    $sortDir
                );
            } else {
                $query->orderBy($sortBy, $sortDir);
            }
            $sales = $query->get();
        } else {
            $query->where(function ($q) {
                $q->where(function ($q2) {
                    $q2->where('event_date', '>=', now()->subDay()->startOfDay())
                        ->whereHas('event', function ($eq) {
                            $eq->where('starts_at', '>=', now()->subDay()->startOfDay());
                        });
                })->orWhereHas('event', function ($eq) {
                    $eq->where('duration', '>=', 24)
                        ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                });
            });
            $defaultDir = 'asc';
            $sortDir = $sortDir ? (strtolower($sortDir) === 'asc' ? 'asc' : 'desc') : $defaultDir;
            if ($sortBy === 'event_name') {
                $query->orderBy(
                    Event::select('name')->whereColumn('events.id', 'sales.event_id'),
                    $sortDir
                );
            } else {
                $query->orderBy($sortBy, $sortDir);
            }
            $sales = $query->get();

            $hasPastTickets = Sale::where('user_id', $user->id)
                ->where('is_deleted', false)
                ->where(function ($q) {
                    $q->where('event_date', '<', now()->subDay()->startOfDay())
                        ->orWhereHas('event', function ($eq) {
                            $eq->where('starts_at', '<', now()->subDay()->startOfDay());
                        });
                })
                ->whereDoesntHave('event', function ($eq) {
                    $eq->where('duration', '>=', 24)
                        ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [now()]);
                })
                ->exists();
        }

        return view('ticket.index', compact('sales', 'past', 'sortBy', 'sortDir') + ($past ? [] : compact('hasPastTickets')));
    }

    public function qrCode($eventId, $secret)
    {
        $event = Event::findOrFail(UrlUtils::decodeId($eventId));
        $sale = Sale::where('event_id', $event->id)->where('secret', $secret)->firstOrFail();

        $url = canonical_url(route('ticket.view', [
            'event_id' => UrlUtils::encodeId($event->id),
            'secret' => $secret,
        ], false));

        return response(QrCodeUtils::png($url))
            ->header('Content-Type', 'image/png')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * "Add to Apple Wallet": the signed .pkpass file for the ticket (AppleWalletService). A 404 while
     * Apple Wallet is not configured, so a hand-built address finds nothing; a ticket that may not
     * be a pass, or a pass that could not be built, lands back on the ticket as Google's does.
     */
    public function appleWalletPass($eventId, $secret)
    {
        if (! AppleWalletService::isConfigured()) {
            abort(404);
        }

        $event = Event::findOrFail(UrlUtils::decodeId($eventId));
        // Not filtered on is_deleted, for the reason googleWalletPass() gives: canOffer() refuses.
        $sale = Sale::with('saleTickets.ticket')
            ->where('event_id', $event->id)
            ->where('secret', $secret)
            ->firstOrFail();

        $ticketUrl = route('ticket.view', [
            'event_id' => UrlUtils::encodeId($event->id),
            'secret' => $secret,
        ]);

        if (! AppleWalletService::canOffer($sale, $event)) {
            return redirect($ticketUrl);
        }

        try {
            $pass = app(AppleWalletService::class)->pass($sale, $event);
        } catch (\Throwable $e) {
            report($e);
            $pass = null;
        }

        if (! $pass) {
            return redirect($ticketUrl)->with('error', __('messages.wallet_pass_unavailable'));
        }

        return response($pass, 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => 'attachment; filename="ticket.pkpass"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * Redirect to a freshly signed "Add to Google Wallet" save link.
     *
     * A redirect rather than a link built into the page: the JWT is short-lived and roughly 1300
     * characters, and building it needs a call to Google - neither belongs in a blade or a queued
     * mailable. GoogleWalletService::canOffer() is the same predicate every button uses.
     *
     * Failure lands the buyer back on their ticket with an error rather than on a 404: they got
     * here by tapping a badge inside an email, and a dead end there is indistinguishable from a
     * broken ticket.
     */
    public function googleWalletPass($eventId, $secret)
    {
        $event = Event::findOrFail(UrlUtils::decodeId($eventId));
        // Deliberately NOT filtered on is_deleted, though scanned() is. ticket.view does not filter
        // it either, so a soft-deleted sale still renders its ticket page - and filtering here would
        // 404 the buyer instead of landing them on it, which is exactly what the docblock above
        // promises not to do. canOffer()'s own `! $sale->is_deleted` does the refusing.
        $sale = Sale::with('saleTickets.ticket')
            ->where('event_id', $event->id)
            ->where('secret', $secret)
            ->firstOrFail();

        $ticketUrl = route('ticket.view', [
            'event_id' => UrlUtils::encodeId($event->id),
            'secret' => $secret,
        ]);

        if (! GoogleWalletService::canOffer($sale, $event)) {
            return redirect($ticketUrl);
        }

        $url = app(GoogleWalletService::class)->saveUrl($sale, $event, request()->getSchemeAndHttpHost());

        if (! $url) {
            return redirect($ticketUrl)->with('error', __('messages.wallet_pass_unavailable'));
        }

        return redirect()->away($url);
    }

    /**
     * The landing page for a checkout that spanned several events.
     *
     * Every leg keeps its own ticket page and its own scannable QR - an event's door needs a code
     * for that event - so this exists to tell the buyer the other legs are there at all. Without
     * it a three-event purchase redirects to one ticket and the other two are only ever seen in
     * their confirmation emails.
     *
     * Authorised by the order primary's own secret, which already opens that leg's ticket page, so
     * this grants nothing new.
     */
    public function viewOrder($orderId, $secret)
    {
        $primary = Sale::where('id', UrlUtils::decodeId($orderId))
            ->where('secret', $secret)
            ->where('is_deleted', false)
            ->firstOrFail();

        abort_unless($primary->isOrderPrimary(), 404);

        // In the language the order was placed in, as each leg's ticket page is (view()).
        $lang = request()->query('lang');
        $ticketLanguage = is_string($lang) && is_valid_language_code($lang) ? $lang : $primary->guestLanguage();
        if ($ticketLanguage && ! auth()->check()) {
            app()->setLocale($ticketLanguage);
        }

        // installmentPlan is eager-loaded for the wallet badge's gate: canOffer() calls
        // isInstallmentDelinquent() per row, which would otherwise be one query per leg.
        $sales = Sale::with('event.creatorRole', 'installmentPlan')
            ->where('order_id', $primary->order_id)
            ->where('is_deleted', false)
            // Guest rows are per-attendee copies of a leg, not separate events; the buyer wants one
            // entry per event they bought.
            ->where(function ($query) {
                $query->whereNull('group_id')->orWhereColumn('group_id', 'id');
            })
            ->orderBy('event_date')
            ->get();

        // Not Event::role(), which is talent-only and returns null on a venue- or curator-hosted
        // event - the order page would then lose the schedule name from its title. Same fallback
        // chain TicketNotes::parsedTicketNotesHtml() uses for exactly this reason.
        $event = $primary->event;
        $role = $event ? ($event->getRoleWithEmailSettings() ?? $event->roles->first()) : null;

        return view('ticket.order', compact('primary', 'sales', 'role', 'ticketLanguage'));
    }

    public function view($eventId, $secret)
    {
        $event = Event::findOrFail(UrlUtils::decodeId($eventId));

        // Appointment bookings have their own manage page (not the QR ticket view).
        if ($event->appointment_type_id) {
            return redirect()->route('appointments.manage', ['event_id' => $eventId, 'secret' => $secret]);
        }

        $sale = Sale::with(['promoCode', 'saleTickets.ticket'])->where('event_id', $event->id)->where('secret', $secret)->firstOrFail();
        $role = $event->role();

        // The language the ticket reads in: the ?lang= its mails carry, else the one the guest
        // bought in, so a link without it (an older mail, the order page) still opens as they read
        // the event. A signed-in visitor keeps their own interface language (SetUserLanguage).
        $lang = request()->query('lang');
        $ticketLanguage = is_string($lang) && is_valid_language_code($lang) ? $lang : $sale->guestLanguage();
        if ($ticketLanguage && ! auth()->check()) {
            app()->setLocale($ticketLanguage);
        }

        // Advance booking surface (only for a paid, booking-enabled pass).
        $bookingService = app(PassBookingService::class);
        $passBookable = $bookingService->isBookable($sale);
        $bookedOccurrences = $passBookable ? $bookingService->bookedOccurrences($sale) : [];
        $bookableOccurrences = $passBookable ? $bookingService->bookableOccurrences($sale, now()) : [];
        $passPolicyTicket = $passBookable ? $bookingService->passSaleTicket($sale)?->ticket : null;

        return view('ticket.view', compact('event', 'sale', 'role', 'passBookable', 'bookedOccurrences', 'bookableOccurrences', 'passPolicyTicket', 'ticketLanguage'));
    }

    /**
     * Where a sale stands, for a ticket that is waiting on a payment confirmation.
     *
     * The waiting ticket used to ask for its own whole page every four seconds. That is a page
     * render per ask, and every ask landed in the one counter the unprefixed guest routes share
     * (see the note above /release_tickets), which on hosted is shared by every visitor behind an
     * edge address: a few card buyers in the same minute could have 429'd ticket pages, their
     * codes and PayPal returns. This answers with one word and has a counter of its own. Same
     * {event_id}/{secret} credential the ticket page takes, so it tells nothing new.
     */
    public function status($eventId, $secret)
    {
        $sale = Sale::where('event_id', UrlUtils::decodeId($eventId))->where('secret', $secret)->firstOrFail();

        return response()->json(['status' => $sale->status])->header('Cache-Control', 'no-store, private');
    }
}
