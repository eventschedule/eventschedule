<?php

namespace App\Actions\Ticketing;

use App\Exceptions\BusinessException;
use App\Models\AnalyticsEventsDaily;
use App\Models\Event;
use App\Models\Sale;
use App\Queries\Events\EventStock;
use App\Services\Admin\AuditService;
use App\Services\Outbound\WebhookService;
use App\Services\Ticketing\AudienceOptIn;
use App\Services\Ticketing\BuyersMail;
use App\Services\Ticketing\CheckOutRefusal;
use App\Services\Ticketing\CheckOutRefused;
use App\Services\Ticketing\EventSelling;
use App\Services\Ticketing\PaidSaleNews;
use App\Services\Ticketing\SaleDate;
use App\Services\Ticketing\SaleIdentity;
use App\Support\LostTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Register a guest (and, per attendee, their party) for a free event: one paid `rsvp` sale per
 * person inside a transaction that holds the event's capacity, then the audit row, the analytics
 * count, the sale.created and sale.paid webhooks and the confirmation mails. CheckOut's sibling,
 * built out of TicketController::rsvp() (docs/REFACTOR_PLAN.md, Stage 4).
 */
final class Rsvp
{
    public function handle(RsvpInput $input): Sale|CheckOutRefused
    {
        $event = $input->event;

        try {
            $sale = DB::transaction(fn () => $this->register($input), LostTransaction::TRIES);
        } catch (QueryException $e) {
            report($e);

            return new CheckOutRefused(CheckOutRefused::ERROR);
        } catch (CheckOutRefusal $e) {
            return $e->refusal;
        } catch (BusinessException $e) {
            return new CheckOutRefused(CheckOutRefused::RULE, message: $e->getMessage());
        } catch (\Exception $e) {
            report($e);

            return new CheckOutRefused(CheckOutRefused::ERROR);
        }

        AuditService::log(AuditService::SALE_CHECKOUT, $sale->user_id, 'Sale', $sale->id, null, null, 'rsvp:event_id:'.$event->id);

        app(PaidSaleNews::class)->tell(
            $sale,
            // Record RSVP sale in analytics (0 revenue)
            fn () => AnalyticsEventsDaily::incrementSale($event->id, 0),
            fn () => $this->announce($sale),
        );

        return $sale;
    }

    private function announce(Sale $sale): void
    {
        WebhookService::dispatch('sale.created', $sale);
        WebhookService::dispatch('sale.paid', $sale);
        if ($sale->group_id && $sale->isPrimarySale()) {
            foreach (Sale::where('group_id', $sale->id)->where('id', '!=', $sale->id)->get() as $gs) {
                WebhookService::dispatch('sale.created', $gs);
                WebhookService::dispatch('sale.paid', $gs);
            }
        }
    }

    /** The registration's rows, inside the transaction. Returns the primary sale. */
    private function register(RsvpInput $input): Sale
    {
        // Lock the event row to prevent race conditions. What the door asked of the event it read is
        // asked of this one again: it may have been changed while the registration waited here.
        $event = Event::lockForUpdate()->find($input->event->id);

        if (! $event || ! (new EventSelling($event))->canAcceptRsvp($input->eventDate)) {
            throw CheckOutRefusal::because(CheckOutRefused::RSVP_UNAVAILABLE);
        }

        SaleDate::assertIsTheEvents($event, $input->eventDate);

        // Check capacity
        $guests = $input->guests;
        $rsvpQuantity = $event->individual_tickets ? max(1, count($guests)) : 1;
        $rsvpSoldCount = (new EventStock($event))->rsvpSoldCount($input->eventDate);
        if ($event->rsvp_limit && ($rsvpSoldCount + $rsvpQuantity) > $event->rsvp_limit) {
            throw CheckOutRefusal::because(CheckOutRefused::RSVP_FULL);
        }

        // Check for duplicate registration
        $duplicate = Sale::where('event_id', $event->id)
            ->where('event_date', $input->eventDate)
            ->where('email', $input->email)
            ->where('payment_method', 'rsvp')
            ->where('status', 'paid')
            ->where('is_deleted', false)
            ->exists();

        if ($duplicate) {
            throw CheckOutRefusal::because(CheckOutRefused::RSVP_ALREADY_REGISTERED);
        }

        // Check for duplicate guest registrations
        if ($event->individual_tickets && count($guests) > 1) {
            $guestEmails = collect($guests)->pluck('email')->filter()->map(fn ($e) => strtolower(trim($e)));
            if ($guestEmails->count() !== $guestEmails->unique()->count()) {
                throw CheckOutRefusal::because(CheckOutRefused::DUPLICATE_GUEST_EMAILS);
            }
            $duplicateGuests = Sale::where('event_id', $event->id)
                ->where('event_date', $input->eventDate)
                ->whereIn('email', $guestEmails)
                ->where('payment_method', 'rsvp')
                ->where('status', 'paid')
                ->where('is_deleted', false)
                ->exists();

            if ($duplicateGuests) {
                throw CheckOutRefusal::because(CheckOutRefused::RSVP_ALREADY_REGISTERED);
            }
        }

        $sale = new Sale;
        $sale->name = $input->name;
        $sale->email = $input->email;
        $sale->phone = $input->phone ? strip_tags(trim($input->phone)) : null;
        $sale->event_date = $input->eventDate;
        $sale->subdomain = $input->subdomain;
        $sale->event_id = $event->id;
        $sale->user_id = $input->user ? $input->user->id : null;
        $sale->secret = strtolower(Str::random(32));
        $sale->payment_method = 'rsvp';
        $sale->payment_amount = 0;
        $sale->status = 'paid';
        $sale->ad_consent = $input->adConsent;
        // The language the guest read the page in, which their mails follow.
        $sale->language_code = $input->language;

        // Capture UTM attribution
        SaleIdentity::attribute($sale, $input->utm);

        $sale->promoter_link_id = $input->promoterLinkId;

        if (! $sale->event_date) {
            $sale->event_date = $event->saleEventDateFromStartsAt();
        }

        // Store event-level custom field values
        SaleIdentity::answers($sale, $event, $input->eventCustomValues);

        $sale->save();

        AudienceOptIn::captureAudienceOptIn($input->audienceOptIn, $event, $sale->email, $sale->name, $input->subdomain);

        // Individual RSVP: create guest sales
        if ($event->individual_tickets && $rsvpQuantity > 1 && count($guests) > 1) {
            $sale->group_id = $sale->id;
            $sale->save();

            for ($g = 1; $g < count($guests); $g++) {
                $guestData = $guests[$g];
                $guestSale = new Sale;
                $guestSale->name = strip_tags(trim($guestData['name'] ?? ''));
                $guestSale->email = strip_tags(trim($guestData['email'] ?? ''));
                $guestSale->phone = ! empty($guestData['phone']) ? strip_tags(trim($guestData['phone'])) : null;
                $guestSale->event_date = $sale->event_date;
                $guestSale->subdomain = $input->subdomain;
                $guestSale->event_id = $event->id;
                $guestSale->user_id = null;
                $guestSale->secret = strtolower(Str::random(32));
                $guestSale->payment_method = 'rsvp';
                $guestSale->payment_amount = 0;
                $guestSale->status = 'paid';
                $guestSale->group_id = $sale->id;
                $guestSale->promoter_link_id = $sale->promoter_link_id;
                $guestSale->language_code = $sale->language_code;

                // Copy event-level custom values from primary sale
                for ($cv = 1; $cv <= 10; $cv++) {
                    $guestSale->{"custom_value{$cv}"} = $sale->{"custom_value{$cv}"};
                }

                $guestSale->save();
            }
        }

        // Increment RSVP sold count
        $event->updateRsvpSold($input->eventDate, $rsvpQuantity);

        // Paid from the start, so it owes its mail from the start (the party's go with it).
        app(BuyersMail::class)->owe([$sale->id]);

        return $sale;
    }
}
