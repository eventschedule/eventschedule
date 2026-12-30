<?php

namespace Tests\Feature\Concerns;

use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Services\Appointments\AppointmentService;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Stripe\PaymentIntent;

/**
 * A sale paid for through each door that mails its buyer, from the door itself to the end of what is
 * told of it (BuyersMailComesFirstTest, BuyersMailMarkTest). The test sets $owner and $role.
 */
trait PaysThroughEveryDoor
{
    private const BUYER = 'buyer@gmail.com';

    private User $owner;

    private Role $role;

    private Event $event;

    private function sale(array $attrs = [], array $event = []): Sale
    {
        $this->event = $this->createEvent($this->role, $event + [
            'tickets_enabled' => true, 'payment_method' => 'stripe', 'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id,
        ]);

        return $this->createSale($this->event, $this->role, $attrs + [
            'status' => 'unpaid', 'payment_amount' => 100, 'email' => self::BUYER,
        ], $this->createTicket($this->event, ['price' => 100, 'quantity' => 50]));
    }

    /** One of the ways a sale becomes paid, from its own door to the end of what is told of it. */
    private function pay(string $door): void
    {
        match ($door) {
            'a gateway' => app(SaleSettlementService::class)->settle($this->sale(), 'ref-1', 100.0, 'stripe', UsageTrackingService::STRIPE_PAYMENT),
            'an installment' => $this->payInstallment(),
            'a free order' => $this->order(),
            'a registration' => $this->register(),
            'mark paid' => $this->actingAs($this->owner)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($this->sale(['payment_method' => 'cash'])->id)]), ['action' => 'mark_paid']),
            'approved' => $this->actingAs($this->createOwner(true))->withSession(['admin_password_confirmed_at' => time()])
                ->post(route('admin.sale.approve', ['sale' => $this->sale(['status' => 'amount_mismatch', 'transaction_reference' => 'pi_1'])->id])),
            'a booking' => $this->book(),
            'a booking by API' => $this->bookByApi(),
        };
    }

    private function payInstallment(?InstallmentService $service = null, ?PaymentIntent $intent = null): string
    {
        $this->sale([], ['installments_enabled' => true, 'installment_count' => 4, 'starts_at' => now()->addMonths(8)->toDateTimeString()]);
        $sale = Sale::latest('id')->first();
        $service ??= app(InstallmentService::class);
        $plan = $service->createPlan($sale, $this->event, 100, 'USD');

        return $service->settle($plan, $plan->installments->firstWhere('sequence', 1), false, 25, 'pi_1', $intent);
    }

    private function order(): void
    {
        $event = $this->createEvent($this->role, ['tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id]);
        $ticket = $this->createTicket($event, ['price' => 0, 'quantity' => 50]);

        $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $this->form($event) + ['tickets' => [UrlUtils::encodeId($ticket->id) => 1]]);
    }

    private function register(): void
    {
        $event = $this->createEvent($this->role, ['rsvp_enabled' => true, 'creator_role_id' => $this->role->id]);

        $this->post(route('event.rsvp', ['subdomain' => $this->role->subdomain]), $this->form($event));
    }

    private function form(Event $event): array
    {
        return ['event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt(), 'name' => 'A Buyer', 'email' => self::BUYER];
    }

    private function book(): void
    {
        $open = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']]);
        $type = $this->createAppointmentType($this->role, ['weekly_windows' => $open]);
        $on = ['subdomain' => $this->role->subdomain, 'typeSlug' => $type->slug];
        $from = Carbon::now('America/New_York')->addDays(2)->format('Y-m-d');
        $slot = $this->getJson(route('appointments.slots', $on).'?from='.$from.'&days=1')->json('days')[$from][0]['utc'];

        $this->postJson(route('appointments.book.store', $on), ['name' => 'A Buyer', 'email' => self::BUYER, 'slot' => $slot, 'guest_timezone' => 'America/New_York']);
    }

    private function bookByApi(): void
    {
        $key = 'testapikey_'.Str::random(24);
        $this->owner->forceFill(['api_key' => substr(hash('sha256', $key), 0, 8), 'api_key_hash' => Hash::make($key)])->save();
        $open = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']]);
        $type = $this->createAppointmentType($this->role, ['weekly_windows' => $open]);
        $date = Carbon::now('America/New_York')->addDays(2)->format('Y-m-d');
        $slot = app(AppointmentService::class)->availableSlots($type->fresh(), $date, 1)['days'][$date][0]['utc'];

        $this->withHeaders(['X-API-Key' => $key])->postJson('/api/appointment-types/'.UrlUtils::encodeId($type->id).'/bookings', [
            'slot' => $slot, 'name' => 'A Buyer', 'email' => self::BUYER, 'guest_timezone' => 'America/New_York',
        ])->assertCreated();
    }
}
