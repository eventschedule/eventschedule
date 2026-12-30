<?php

namespace Tests\Feature;

use App\Actions\GiftCards\SettleGiftCard;
use App\Actions\GiftCards\SettleGiftCardInput;
use App\Jobs\SendQueuedEmail;
use App\Jobs\SendWebhook;
use App\Mail\AppointmentConfirmed;
use App\Mail\GiftCardRecipient;
use App\Mail\TicketPurchase;
use App\Models\Event;
use App\Models\GiftCard;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Admin\UsageTrackingService;
use App\Services\Appointments\AppointmentService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Mail\EmailService;
use App\Services\Promotions\MetaAdsService;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\PaidSaleNews;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\PaymentIntent;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Whoever paid gets their tickets, whatever else goes wrong (docs/REFACTOR_PLAN.md, F-Safe 1(a)).
 *
 * What follows a payment runs after it is stored, and a gateway that asks again is answered "already
 * paid": a mail that is not queued then is never sent. So it is queued before a webhook is built and
 * before Meta or Stripe are asked anything (either may take half a minute, or never answer), and none
 * of the steps takes the next one with it. An Error counts as much as an Exception.
 */
class BuyersMailComesFirstTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const BUYER = 'buyer@gmail.com';

    private User $owner;

    private Role $role;

    private Event $event;

    /** @var list<int> how many of the buyer's mails were queued each time the subscribers were looked up */
    private array $queuedAtWebhook = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Past the transport gate, so a mail is queued (Queue::fake() keeps it there).
        config(['app.hosted' => true, 'mail.default' => 'smtp']);
        Http::preventStrayRequests();
        Queue::fake([SendQueuedEmail::class]);
        Bus::fake([SendWebhook::class]);
        Exceptions::fake();

        $this->owner = $this->createOwner();
        // A hosted schedule mails about bookings and sells gift cards only with a mail server of its own.
        $this->role = $this->createRole($this->owner, 'venue', ['email_settings' => ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'user', 'password' => 'pass', 'from_address' => 'shows@gmail.com']]);
        Webhook::create([
            'user_id' => $this->owner->id, 'url' => 'https://example.test/hook', 'secret' => 'shh',
            'event_types' => ['sale.created', 'sale.paid', 'installment.paid'], 'is_active' => true,
        ]);
    }

    /** Looking up who listens fails, with the kind of failure `catch (\Exception)` does not see. */
    private function webhooksBreak(bool $throw = true): void
    {
        DB::listen(function ($query) use ($throw) {
            if (str_contains($query->sql, 'from `webhooks`')) {
                $this->queuedAtWebhook[] = count($this->buyersMail());

                if ($throw) {
                    throw new \Error('A webhook that cannot be built');
                }
            }
        });
    }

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

    /** @return list<string> the mails queued for the buyer, by class */
    private function buyersMail(): array
    {
        $mails = [];
        Queue::pushed(SendQueuedEmail::class, function (SendQueuedEmail $job) use (&$mails) {
            [$mail, $to] = (fn () => [$this->mailable, $this->recipient])->call($job);
            if ($to === self::BUYER) {
                $mails[] = $mail::class;
            }

            return true;
        });

        return $mails;
    }

    /** @return list<string> the webhooks sent, by what happened */
    private function webhooks(): array
    {
        return Bus::dispatchedAfterResponse(SendWebhook::class)
            ->map(fn ($job) => (new \ReflectionProperty($job, 'payload'))->getValue($job)['event'])->values()->all();
    }

    /** @return array<string, array{0: string, 1: class-string}> */
    public static function doors(): array
    {
        return [
            'a gateway' => ['a gateway', TicketPurchase::class],
            'an installment' => ['an installment', TicketPurchase::class],
            'a free order' => ['a free order', TicketPurchase::class],
            'a registration' => ['a registration', TicketPurchase::class],
            'mark paid' => ['mark paid', TicketPurchase::class],
            'approved' => ['approved', TicketPurchase::class],
            'a booking' => ['a booking', AppointmentConfirmed::class],
            'a booking by API' => ['a booking by API', AppointmentConfirmed::class],
        ];
    }

    #[DataProvider('doors')]
    public function test_a_webhook_that_breaks_keeps_nobody_from_their_mail(string $door, string $mail): void
    {
        $this->webhooksBreak();
        $this->pay($door);

        $this->assertSame('paid', Sale::where('email', self::BUYER)->sole()->status);
        $this->assertSame([$mail], $this->buyersMail());
        $this->assertNotSame([], $this->queuedAtWebhook, 'nobody was listening, so nothing broke');
        Exceptions::assertReported(fn (\Error $e) => $e->getMessage() === 'A webhook that cannot be built');
    }

    /** @return array<string, array{0: string, 1: class-string}> every door but a booking, which says only sale.created, before it is confirmed */
    public static function announcing(): array
    {
        return array_diff_key(self::doors(), ['a booking' => true, 'a booking by API' => true]);
    }

    /** A step that never comes back (the process is stopped in it) finds the mail queued already. */
    #[DataProvider('announcing')]
    public function test_the_mail_is_queued_before_the_sale_is_announced(string $door): void
    {
        $this->webhooksBreak(throw: false);
        $this->pay($door);

        // sale.created comes first where the order is made here too; sale.paid is the last looked up.
        $expected = ['a free order' => ['sale.created', 'sale.paid'], 'a registration' => ['sale.created', 'sale.paid'], 'an installment' => ['sale.paid', 'installment.paid']];
        $this->assertSame($expected[$door] ?? ['sale.paid'], $this->webhooks());
        $this->assertSame(1, end($this->queuedAtWebhook));
        $this->assertSame($door === 'a free order' ? 0 : 1, $this->queuedAtWebhook[0]);
        Exceptions::assertNothingReported();
    }

    /** @return array<string, array{0: string}> */
    public static function reportedToMeta(): array
    {
        return ['a gateway' => ['a gateway'], 'an installment' => ['an installment']];
    }

    #[DataProvider('reportedToMeta')]
    public function test_meta_is_asked_last_and_takes_nothing_with_it(string $door): void
    {
        $before = null;
        $this->mock(MetaAdsService::class)->shouldReceive('sendSaleConversion')->once()->andReturnUsing(function () use (&$before) {
            $before = [count($this->buyersMail()), in_array('sale.paid', $this->webhooks(), true), $this->paymentsCounted(), $this->revenue()];

            throw new \Error('Meta');
        });

        $this->pay($door);

        $this->assertSame([1, true, 1, 100.0], $before, 'the mail, the webhook, the count and the revenue were all done');
        $this->assertSame('paid', Sale::sole()->status);
        Exceptions::assertReported(fn (\Error $e) => $e->getMessage() === 'Meta');
    }

    /** The card is described by Stripe, which may take its time: the tickets do not wait for it. */
    public function test_stripe_is_asked_about_the_card_after_the_mail(): void
    {
        $queued = null;
        $service = \Mockery::mock(InstallmentService::class)->makePartial();
        $service->shouldReceive('retrievePaymentMethod')->once()->andReturnUsing(function () use (&$queued) {
            $queued = count($this->buyersMail());

            throw new \Error('Stripe');
        });

        $outcome = $this->payInstallment($service, PaymentIntent::constructFrom(['id' => 'pi_1', 'status' => 'succeeded', 'customer' => 'cus_x', 'payment_method' => 'pm_x']));

        $this->assertSame(['settled', 1], [$outcome, $queued]);
        $this->assertSame(['sale.paid', 'installment.paid'], $this->webhooks(), 'and the rest is told all the same');
    }

    #[DataProvider('reportedToMeta')]
    public function test_a_mail_that_cannot_be_queued_stops_nothing_else(string $door): void
    {
        $this->mock(EmailService::class)->shouldReceive('sendSaleConfirmationEmails')->once()->andThrow(new \Error('The queue is gone'));
        $meta = $this->mock(MetaAdsService::class);
        $meta->shouldReceive('sendSaleConversion')->once();

        $this->pay($door);

        $this->assertContains('sale.paid', $this->webhooks());
        $this->assertSame([1, 100.0], [$this->paymentsCounted(), $this->revenue()]);
        Exceptions::assertReported(fn (\Error $e) => $e->getMessage() === 'The queue is gone');
    }

    /** An install with no queue of its own asks OneSignal here and now, and it may not answer. */
    public function test_the_push_waits_for_the_mail(): void
    {
        $queued = null;
        $mail = \Mockery::mock(EmailService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $mail->shouldReceive('pushTicketConfirmation')->once()->andReturnUsing(function () use (&$queued) {
            $queued = $this->buyersMail();
        });
        $this->app->instance(EmailService::class, $mail);

        $this->pay('a gateway');

        $this->assertSame([TicketPurchase::class], $queued);
    }

    /** An event with no schedule left has nobody to mail for it; the push needs none. */
    public function test_a_buyer_with_no_mail_to_wait_for_is_still_pushed_to(): void
    {
        $mail = \Mockery::mock(EmailService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $mail->shouldReceive('pushTicketConfirmation')->once();
        $sale = $this->sale(['status' => 'paid']);
        DB::table('event_role')->where('event_id', $sale->event_id)->delete();

        $mail->sendSaleConfirmationEmails($sale->fresh());

        $this->assertSame([], $this->buyersMail());
    }

    public function test_an_order_loses_only_the_tickets_that_fail(): void
    {
        $first = $this->sale();
        $second = $this->sale();
        Sale::whereIn('id', [$first->id, $second->id])->update(['order_id' => $first->id]);

        // The first event's own mail breaks with an Error; the second event's tickets still go.
        $sent = [];
        $mail = \Mockery::mock(EmailService::class)->makePartial();
        $mail->shouldReceive('sendTicketEmail')->andReturnUsing(function (Sale $sale) use ($first, &$sent) {
            if ($sale->id === $first->id) {
                throw new \Error('This one cannot be written');
            }
            $sent[] = $sale->id;

            return true;
        });
        $this->app->instance(EmailService::class, $mail);

        app(SaleSettlementService::class)->settle($first->fresh(), 'ref-1', 200.0, 'stripe');

        $this->assertSame([$second->id], $sent);
        $this->assertSame(['sale.paid', 'sale.paid'], $this->webhooks());
    }

    /** Google is asked in the same breath as the booking, and may take its time or fail. */
    public function test_a_booking_is_mailed_before_a_calendar_is_asked(): void
    {
        $this->owner->forceFill(['google_token' => 'token'])->save();
        $this->role->writeOperationalColumns(['sync_direction' => 'to']);
        $queued = null;
        $this->mock(GoogleCalendarService::class)->shouldReceive('ensureValidToken')->once()->andReturnUsing(function () use (&$queued) {
            $queued = $this->buyersMail();

            throw new \RuntimeException('Google');
        });

        $this->book();

        $this->assertSame([AppointmentConfirmed::class], $queued);
        $this->assertNotNull(Sale::sole()->confirmed_at);
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'Google');
    }

    /** The mail carries the Teams address, which Outlook gives: that calendar goes first, and may still fail. */
    #[DataProvider('outlooks')]
    public function test_a_teams_meeting_is_made_before_the_mail_that_carries_it(bool $answers): void
    {
        $this->owner->forceFill(['microsoft_token' => 'token'])->save();
        // No venue: an event with one is no online meeting.
        $this->role->writeOperationalColumns(['type' => 'talent', 'microsoft_sync_direction' => 'to', 'microsoft_create_teams_meetings' => true]);
        $queued = null;
        $outlook = $this->mock(MicrosoftCalendarService::class);
        $outlook->shouldReceive('ensureValidToken')->andReturnTrue();
        $outlook->shouldReceive('createEvent')->once()->andReturnUsing(function () use (&$queued, $answers) {
            $queued = $this->buyersMail();

            return $answers ? null : throw new \RuntimeException('Outlook');
        });

        $this->book();

        $this->assertSame([], $queued);
        $this->assertSame([AppointmentConfirmed::class], $this->buyersMail());
    }

    /** @return array<string, array{0: bool}> */
    public static function outlooks(): array
    {
        return ['Outlook answers' => [true], 'Outlook fails' => [false]];
    }

    public function test_a_gift_card_is_mailed_before_it_is_counted(): void
    {
        $card = new GiftCard;
        $card->forceFill([
            'role_id' => $this->role->id, 'code' => GiftCard::generateCode(), 'secret' => strtolower(Str::random(32)),
            'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'unpaid', 'payment_method' => 'stripe',
            'purchaser_name' => 'A Buyer', 'purchaser_email' => self::BUYER, 'recipient_name' => 'A Buyer', 'recipient_email' => self::BUYER,
        ])->save();

        $queued = null;
        DB::listen(function ($query) use (&$queued) {
            if (str_starts_with(strtolower($query->sql), 'insert into usage_daily')) {
                $queued ??= $this->buyersMail();
            }
        });

        app(SettleGiftCard::class)->handle(new SettleGiftCardInput(
            $card, 'stripe', 'pi_1', received: 50.0, usageMetric: UsageTrackingService::STRIPE_PAYMENT,
        ));

        $this->assertSame([GiftCardRecipient::class], $queued);
    }

    /** An order over two events, one of them cancelled before its first instalment: only what was paid for is told and booked. */
    public function test_a_cancelled_part_of_an_order_is_not_announced_with_the_rest(): void
    {
        $cancelled = $this->sale(['status' => 'cancelled']);
        $sale = $this->sale([], ['installments_enabled' => true, 'installment_count' => 4, 'starts_at' => now()->addMonths(8)->toDateTimeString()]);
        Sale::whereKey([$sale->id, $cancelled->id])->update(['order_id' => $sale->id]);
        $service = app(InstallmentService::class);
        $plan = $service->createPlan($sale->fresh(), $this->event, 100, 'USD');

        $service->settle($plan, $plan->installments->firstWhere('sequence', 1), false, 25, 'pi_1');

        $this->assertSame(['sale.paid', 'installment.paid'], $this->webhooks());
        $this->assertDatabaseHas('analytics_events_daily', ['event_id' => $sale->event_id, 'sales_count' => 1]);
        $this->assertDatabaseMissing('analytics_events_daily', ['event_id' => $cancelled->event_id]);
    }

    /** One failure is not dropped: a deadlock has undone the caller's transaction, which must hear of it. */
    public function test_a_lost_transaction_is_not_kept_quiet(): void
    {
        $lost = new \PDOException('Deadlock found when trying to get lock; try restarting transaction');
        $this->expectExceptionObject($lost);

        app(PaidSaleNews::class)->tell(null, fn () => throw $lost);
    }

    private function paymentsCounted(): int
    {
        return (int) DB::table('usage_daily')->where('operation', UsageTrackingService::STRIPE_PAYMENT)->sum('count');
    }

    private function revenue(): float
    {
        return (float) DB::table('analytics_events_daily')->sum('revenue');
    }
}
