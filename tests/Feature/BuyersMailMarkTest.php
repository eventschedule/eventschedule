<?php

namespace Tests\Feature;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Actions\Ticketing\QueueOwedMail;
use App\Mail\AppointmentConfirmed;
use App\Mail\AppointmentPending;
use App\Mail\NewSaleNotification;
use App\Mail\TicketPurchase;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Services\Accounts\AccountDeletionService;
use App\Services\Appointments\AppointmentService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Mail\EmailService;
use App\Services\Seating\SeatingMapService;
use App\Services\Ticketing\BuyersMail;
use App\Services\Ticketing\InstallmentService;
use App\Services\Ticketing\SaleSettlementService;
use App\Utils\UrlUtils;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\LosesTransactions;
use Tests\Feature\Concerns\PaysThroughEveryDoor;
use Tests\TestCase;

/**
 * A paid sale is mailed once: by the payment, or by the sweep when the payment's process was stopped
 * before it got that far (App\Services\Ticketing\BuyersMail, App\Actions\Ticketing\QueueOwedMail).
 *
 * The queue is the real `jobs` table here, as on hosted: what is counted is what a worker would send.
 * Two processes at once, and one that is really killed, are in BuyersMailTwoProcessesTest.
 */
class BuyersMailMarkTest extends TestCase
{
    use CreatesScheduleData;
    use LosesTransactions;
    use PaysThroughEveryDoor;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true, 'mail.default' => 'smtp', 'queue.default' => 'database']);
        Http::preventStrayRequests();
        Mail::fake();
        Exceptions::fake();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['email_settings' => ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'user', 'password' => 'pass', 'from_address' => 'shows@gmail.com']]);
    }

    /** @return list<string> the mails queued for $to, by class */
    private function queued(string $to = self::BUYER): array
    {
        $mails = [];
        foreach (DB::table('jobs')->orderBy('id')->pluck('payload') as $payload) {
            $job = unserialize(json_decode($payload, true)['data']['command']);
            if (property_exists($job, 'mailable')) {
                [$mail, $recipient] = (fn () => [$this->mailable, $this->recipient])->call($job);
                if ($recipient === $to) {
                    $mails[] = $mail::class;
                }
            }
        }

        return $mails;
    }

    /** Run $pay with a process that is stopped the moment it turns to the buyer's mail. */
    private function stoppedBeforeTheMail(callable $pay): void
    {
        $this->app->bind(EmailService::class, fn () => new class extends EmailService
        {
            public function sendSaleConfirmationEmails(Sale $sale): void
            {
                throw new \Error('stopped');
            }

            public function sendAppointmentConfirmationEmails(Sale $sale, bool $owed = false, bool $atomic = true, ?callable $when = null): void
            {
                throw new \Error('stopped');
            }

            public function sendAppointmentPendingEmails(Sale $sale, bool $atomic = true, ?callable $when = null): void
            {
                throw new \Error('stopped');
            }
        });

        try {
            $pay();
        } finally {
            $this->app->bind(EmailService::class, fn () => new EmailService);
        }
    }

    /** What the cron does, $minutes later. */
    private function sweep(int $minutes = 6): string
    {
        $this->travel($minutes)->minutes();
        Artisan::call('app:queue-owed-mail');

        return Artisan::output();
    }

    /** @return array<string, array{0: string, 1: class-string}> the doors whose sale the sweep looks after */
    public static function swept(): array
    {
        return [
            'a gateway' => ['a gateway', TicketPurchase::class],
            'an installment' => ['an installment', TicketPurchase::class],
            'a free order' => ['a free order', TicketPurchase::class],
            'a registration' => ['a registration', TicketPurchase::class],
            'approved' => ['approved', TicketPurchase::class],
            'a booking' => ['a booking', AppointmentConfirmed::class],
            'a booking by API' => ['a booking by API', AppointmentConfirmed::class],
        ];
    }

    #[DataProvider('swept')]
    public function test_a_buyer_whose_payment_was_cut_short_is_mailed_once(string $door, string $mail): void
    {
        $this->stoppedBeforeTheMail(fn () => $this->pay($door));

        $sale = Sale::where('email', self::BUYER)->sole();
        $this->assertSame('paid', $sale->status);
        $this->assertSame([], $this->queued());

        $this->sweep(3);
        $this->assertSame([], $this->queued(), 'still inside the time a payment is given to mail its own buyer');

        Log::spy();
        $this->assertStringContainsString("Queued the mail of sales {$sale->id}.", $this->sweep());
        $this->assertSame([$mail], $this->queued());
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => $context === ['sale_ids' => [$sale->id]]);

        $this->assertStringContainsString('No paid sale is waiting', $this->sweep());
        $this->sweep();
        $this->assertSame([$mail], $this->queued());
        Exceptions::assertNotReported(\RuntimeException::class);
    }

    #[DataProvider('swept')]
    public function test_a_payment_that_mailed_its_buyer_leaves_the_sweep_nothing(string $door, string $mail): void
    {
        $this->pay($door);
        $this->assertSame([$mail], $this->queued());
        $this->assertNotNull(DB::table('sale_mails')->value('done_at'));

        $this->sweep();
        $this->sweep();

        $this->assertSame([$mail], $this->queued());
    }

    /** The owner hears of the sale too, once, as they would have from the payment. */
    public function test_the_owner_is_told_with_the_buyer(): void
    {
        $this->role->users()->updateExistingPivot($this->owner->id, ['notification_settings' => json_encode(['new_sale' => true])]);
        $this->stoppedBeforeTheMail(fn () => $this->pay('a gateway'));
        $this->sweep();
        $this->sweep();

        $this->assertSame([NewSaleNotification::class], $this->queued($this->owner->email));
    }

    /** The webhook and the buyer's own return, both told that the payment went through. */
    public function test_a_webhook_and_a_return_page_mail_once_between_them(): void
    {
        $sale = $this->sale();
        app(SaleSettlementService::class)->settle($sale, 'ref-1', 100.0, 'stripe');
        app(SaleSettlementService::class)->settle($sale, 'ref-1', 100.0, 'stripe');
        // And a second telling of the same payment, should anything ever make one.
        app(EmailService::class)->sendSaleConfirmationEmails($sale->fresh());

        $this->assertSame([TicketPurchase::class], $this->queued());
    }

    /** @return array{0: Sale, 1: Sale} an unpaid order of two events */
    private function cart(): array
    {
        [$first, $second] = [$this->sale(), $this->sale()];
        Sale::whereIn('id', [$first->id, $second->id])->update(['order_id' => $first->id]);

        return [$first->fresh(), $second->fresh()];
    }

    /** @return list<int> the sales whose tickets are queued */
    private function ticketed(): array
    {
        return DB::table('jobs')->orderBy('id')->pluck('payload')
            ->map(fn ($payload) => unserialize(json_decode($payload, true)['data']['command']))
            ->filter(fn ($job) => property_exists($job, 'mailable'))
            ->map(fn ($job) => (fn () => $this->mailable)->call($job))
            ->filter(fn ($mail) => $mail instanceof TicketPurchase)
            ->map(fn ($mail) => (new \ReflectionProperty($mail, 'sale'))->getValue($mail)->id)->values()->all();
    }

    public function test_every_event_of_a_cart_is_mailed_once(): void
    {
        [$first, $second] = $this->cart();
        $this->stoppedBeforeTheMail(fn () => app(SaleSettlementService::class)->settle($first, 'ref-1', 200.0, 'stripe'));
        $this->sweep();
        $this->sweep();

        $this->assertSame([$first->id, $second->id], $this->ticketed());
    }

    /** Stopped between the two: the first event's tickets are out, and only the second's are owed. */
    public function test_a_cart_cut_short_half_way_gets_the_rest(): void
    {
        [$first, $second] = $this->cart();
        $this->app->bind(EmailService::class, fn () => new class($second->id) extends EmailService
        {
            public function __construct(private int $stopAt) {}

            public function sendLegConfirmationEmails(Sale $sale, bool $atomic = true, ?callable $when = null): void
            {
                $sale->id === $this->stopAt ? throw new \Error('stopped') : parent::sendLegConfirmationEmails($sale, $atomic);
            }
        });
        app(SaleSettlementService::class)->settle($first, 'ref-1', 200.0, 'stripe');
        $this->assertSame([$first->id], $this->ticketed());

        $this->app->bind(EmailService::class, fn () => new EmailService);
        $this->sweep();

        $this->assertSame([$first->id, $second->id], $this->ticketed());
    }

    /** One of the two was refunded before anybody noticed. */
    public function test_a_released_event_of_a_cart_does_not_keep_the_other_from_its_tickets(): void
    {
        [$first, $second] = $this->cart();
        $this->stoppedBeforeTheMail(fn () => app(SaleSettlementService::class)->settle($first, 'ref-1', 200.0, 'stripe'));
        DB::table('sales')->where('id', $first->id)->update(['status' => 'refunded']);
        $this->sweep();

        $this->assertSame([$second->id], $this->ticketed());
    }

    /** An event of the order the owner took cash for has its tickets; paying for the rest used to send them again. */
    #[DataProvider('settlers')]
    public function test_an_event_paid_by_hand_is_not_mailed_again_with_the_rest_of_its_order(string $rail): void
    {
        [$first, $second] = $this->cart();
        $this->actingAs($this->owner)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($second->id)]), ['action' => 'mark_paid']);
        $this->assertSame([$second->id], $this->ticketed());

        $this->payTheRest($first, $rail);
        $this->sweep();

        $this->assertSame([$second->id, $first->id], $this->ticketed());
    }

    private function payTheRest(Sale $first, string $rail): void
    {
        if ($rail === 'instalments') {
            $first->event->forceFill(['installments_enabled' => true, 'installment_count' => 4, 'starts_at' => now()->addMonths(8)])->save();
            $plan = app(InstallmentService::class)->createPlan($first, $first->event->fresh(), 100, 'USD');
            app(InstallmentService::class)->settle($plan, $plan->installments->firstWhere('sequence', 1), false, 25, 'pi_1');
        } else {
            app(SaleSettlementService::class)->settle($first, 'ref-1', null, 'stripe');
        }
    }

    public static function settlers(): array
    {
        return ['at once' => ['a gateway'], 'in parts' => ['instalments']];
    }

    /** One paid by hand before the marks existed has none, and the payment for the rest does not say it owes one. */
    #[DataProvider('settlers')]
    public function test_an_event_that_was_paid_already_does_not_owe_a_mail_when_its_order_is_paid(string $rail): void
    {
        [$first, $second] = $this->cart();
        DB::table('sales')->where('id', $second->id)->update(['status' => 'paid']);
        $this->stoppedBeforeTheMail(fn () => $this->payTheRest($first, $rail));

        $this->assertSame([$first->id], DB::table('sale_mails')->pluck('sale_id')->all());
    }

    /** A party's tickets go to the people who hold them, in one go. */
    public function test_a_party_is_mailed_whole(): void
    {
        $sale = $this->party();
        $this->stoppedBeforeTheMail(fn () => app(SaleSettlementService::class)->settle($sale, 'ref-1', null, 'stripe'));
        $this->assertSame([$sale->id], DB::table('sale_mails')->pluck('sale_id')->all());
        $this->sweep();
        $this->sweep();

        $this->assertSame([TicketPurchase::class], $this->queued());
        $this->assertSame([TicketPurchase::class], $this->queued('guest@gmail.com'));
    }

    private function party(): Sale
    {
        $sale = $this->sale([], ['individual_tickets' => true]);
        $sale->forceFill(['group_id' => $sale->id])->save();
        $this->createSale($this->event, $this->role, ['status' => 'unpaid', 'payment_amount' => 0, 'email' => 'guest@gmail.com', 'group_id' => $sale->id]);

        return $sale->fresh();
    }

    /**
     * With the queue in the database the mark and the mails are one: what cannot be queued gives the mark
     * back, none of the party is mailed a second time, and a mail that never goes stops holding the others
     * back on the last try.
     */
    public function test_a_mail_that_cannot_be_queued_is_tried_again_and_holds_nobody_back_for_ever(): void
    {
        $this->app->bind(EmailService::class, fn () => new class extends EmailService
        {
            public function sendTicketEmail(Sale $sale, ?Role $role = null, bool $queue = true): string|true
            {
                return $sale->email === 'guest@gmail.com' ? self::ERROR_SEND_FAILED : parent::sendTicketEmail($sale, $role, $queue);
            }
        });

        $sale = $this->party();
        app(SaleSettlementService::class)->settle($sale, 'ref-1', null, 'stripe');
        $this->assertTrue(app(BuyersMail::class)->isOwed($sale->id));

        for ($try = 1; $try < BuyersMail::MAX_TRIES; $try++) {
            $this->sweep();
            $this->assertSame([], $this->queued(), "try $try");
        }

        $this->sweep();
        $this->sweep();
        $this->assertSame([TicketPurchase::class], $this->queued());
    }

    /** Once the reason has gone the next run sends it. */
    public function test_a_queue_that_was_down_is_caught_up_with(): void
    {
        $break = true;
        DB::listen(function ($query) use (&$break) {
            if ($break && str_starts_with($query->sql, 'insert into `jobs`')) {
                throw new \RuntimeException('no queue');
            }
        });
        $this->pay('a gateway');
        $this->assertSame([], $this->queued());

        $break = false;
        $this->sweep();

        $this->assertSame([TicketPurchase::class], $this->queued());
    }

    /** With no queue, or another company's, the mark comes first: stopped in the mail, nobody is mailed twice. */
    #[DataProvider('otherQueues')]
    public function test_with_another_queue_the_mark_comes_before_the_mail(array $config): void
    {
        config($config);
        $sale = $this->sale(['status' => 'paid']);
        app(BuyersMail::class)->owe([$sale->id]);

        $markedFirst = null;
        try {
            app(BuyersMail::class)->once($sale, function (bool $together) use ($sale, &$markedFirst) {
                $markedFirst = ! $together && ! app(BuyersMail::class)->isOwed($sale->id);

                throw new \Error('stopped');
            });
        } catch (\Error) {
        }

        $this->assertTrue($markedFirst);
        $this->assertFalse(app(BuyersMail::class)->isOwed($sale->id));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function otherQueues(): array
    {
        return [
            'none' => [['queue.default' => 'sync']],
            'redis' => [['queue.default' => 'redis']],
            'another database' => [['queue.connections.database.connection' => 'elsewhere']],
        ];
    }

    /** @return array<string, array{0: callable(Sale): mixed}> */
    public static function overBeforeTheSweep(): array
    {
        $sale = fn (array $values) => fn (Sale $sale) => DB::table('sales')->where('id', $sale->id)->update($values);
        $event = fn (array $values) => fn (Sale $sale) => DB::table('events')->where('id', $sale->event_id)->update($values);

        return [
            'refunded' => [$sale(['status' => 'refunded'])],
            'cancelled' => [$sale(['status' => 'cancelled'])],
            'did not match' => [$sale(['status' => 'amount_mismatch'])],
            'deleted' => [$sale(['is_deleted' => true])],
            'event cancelled' => [$event(['is_cancelled' => true])],
            'schedule deleted' => [fn (Sale $sale) => DB::table('roles')->where('id', $sale->event->creator_role_id)->update(['is_deleted' => true])],
            'event gone' => [fn (Sale $sale) => $sale->event->delete()],
        ];
    }

    #[DataProvider('overBeforeTheSweep')]
    public function test_a_sale_that_is_over_is_left_alone_and_looked_at_once(callable $ends): void
    {
        $this->stoppedBeforeTheMail(fn () => $this->pay('a gateway'));
        $ends(Sale::sole());
        $this->sweep();

        $this->assertSame([], $this->queued());
        $this->assertSame(0, app(BuyersMail::class)->owedBetween(now()->subDays(9), now(), 10)->count());
    }

    /** An address nobody reads, and an event no schedule answers for: said to be done, and not asked again. */
    #[DataProvider('nobodyToMail')]
    public function test_a_buyer_who_cannot_be_mailed_does_not_come_back(callable $lose): void
    {
        $this->stoppedBeforeTheMail(fn () => $this->pay('a gateway'));
        $lose(Sale::sole());
        $this->sweep();

        $this->assertSame([], $this->queued());
        $this->assertFalse(app(BuyersMail::class)->isOwed(Sale::sole()->id));
    }

    public static function nobodyToMail(): array
    {
        return [
            'a test address' => [fn (Sale $sale) => DB::table('sales')->where('id', $sale->id)->update(['email' => 'nobody@example.com'])],
            'no schedule' => [fn (Sale $sale) => DB::table('event_role')->where('event_id', $sale->event_id)->delete()],
        ];
    }

    /** A cron that was off for a week does not write to a week of buyers, nor one run to everybody at once. */
    public function test_the_sweep_is_bounded_in_age_and_in_number(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $mail = app(BuyersMail::class);
        $mail->owe([$sale->id]);

        $this->travel(QueueOwedMail::MAX_AGE_HOURS + 1)->hours();
        $this->sweep();
        $this->assertSame([], $this->queued());
        $this->travelBack();

        $second = $this->createSale($this->event, $this->role, ['email' => self::BUYER]);
        $this->travel(1)->minutes();
        $mail->owe([$second->id]);
        $this->travel(QueueOwedMail::GRACE_MINUTES)->minutes();
        $this->assertSame([$sale->id], app(QueueOwedMail::class)->handle(limit: 1), 'the one that has waited longest');
        $this->assertSame([$second->id], app(QueueOwedMail::class)->handle(limit: 1));
    }

    /** Sold before the table existed, or by the version before it while a deploy rolls: no row, no mail. */
    public function test_a_sale_from_before_the_marks_is_never_mailed(): void
    {
        $this->sale(['status' => 'paid', 'paid_at' => now()->subMinutes(10)]);
        $this->sweep();
        $this->sweep();

        $this->assertSame([], $this->queued());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    /** @return array<string, array{0: string, 1: int}> the doors outside the sweep, and the mails they send of their own accord */
    public static function leftAlone(): array
    {
        return ['the box office' => ['box office', 0], 'the API' => ['API', 0], 'an import' => ['import', 0], 'an import that mails' => ['import, mailed', 1], 'marked paid by hand' => ['by hand', 1]];
    }

    #[DataProvider('leftAlone')]
    public function test_a_door_that_mails_nobody_still_mails_nobody(string $door, int $mails): void
    {
        $this->payOutsideTheSweep($door);
        $this->assertSame('paid', Sale::where('email', self::BUYER)->sole()->status);
        $this->assertCount($mails, $this->queued());
        $this->assertSame(0, DB::table('sale_mails')->whereNull('done_at')->count());

        $this->sweep();
        $this->sweep();
        $this->assertCount($mails, $this->queued());
    }

    private function payOutsideTheSweep(string $door): void
    {
        if ($door === 'by hand') {
            $this->pay('mark paid');

            return;
        }

        $this->actingAs($this->owner);

        if ($door === 'box office') {
            $this->sellOverTheCounter();

            return;
        }

        $event = $this->createEvent($this->role, ['tickets_enabled' => true, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id]);
        $ticket = UrlUtils::encodeId($this->createTicket($event, ['price' => 0, 'quantity' => 50])->id);

        if ($door === 'API') {
            $key = 'testapikey_'.Str::random(24);
            $this->owner->forceFill(['api_key' => substr(hash('sha256', $key), 0, 8), 'api_key_hash' => Hash::make($key)])->save();
            $this->withHeaders(['X-API-Key' => $key])->postJson('/api/sales', $this->form($event) + ['payment_method' => 'cash', 'tickets' => [$ticket => 1]])->assertCreated();

            return;
        }

        $this->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt(), 'ticket_id' => $ticket,
            'default_status' => 'paid', 'send_emails' => $door === 'import, mailed',
            'entries' => [['name' => 'A Buyer', 'email' => self::BUYER, 'quantity' => 1, 'status' => 'paid']],
        ])->assertSessionHasNoErrors();
    }

    private function sellOverTheCounter(): void
    {
        $plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'House']);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated']);
        SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => '1', 'position' => 1]);

        $request = Request::create('/', 'POST', [
            'name' => 'Seated Show', 'starts_at' => now()->addMonths(6)->setTime(19, 30)->format('Y-m-d H:i:s'),
            'tickets_enabled' => 1, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id,
            'seating_plan_id' => $plan->id, 'tickets' => [['type' => 'Stalls', 'price' => 40, 'quantity' => 9, 'seating_band' => 'Stalls']],
        ]);
        $request->setUserResolver(fn () => $this->owner);
        $event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($this->role, $request))->event->fresh();
        $map = app(SeatingMapService::class)->materialize($event);

        $this->postJson(route('box_office.book', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), [
            'seat_ids' => SeatingSeat::where('event_seating_map_id', $map->id)->pluck('id')->all(),
            'name' => 'A Buyer', 'email' => self::BUYER, 'phone' => '555 0100', 'status' => 'paid',
        ])->assertOk();
    }

    /** The mark on a paid booking and the yes that confirms it: whichever comes first, one of each mail. */
    public function test_a_paid_booking_that_waits_for_a_yes(): void
    {
        $sale = $this->paidBooking(approval: true);
        $this->assertSame([], $this->queued());

        $this->sweep();
        $this->sweep();
        $this->assertSame([AppointmentPending::class], $this->queued());

        $this->sayYes($sale);
        $this->assertSame([AppointmentPending::class, AppointmentConfirmed::class], $this->queued());
        $this->sweep();
        $this->assertCount(2, $this->queued());
    }

    /** The owner says yes before the sweep comes: the confirmation is the mail that was owed. */
    public function test_a_yes_before_the_sweep_is_the_mail_that_was_owed(): void
    {
        $sale = $this->paidBooking(approval: true);
        $this->sayYes($sale);
        $this->assertSame([AppointmentConfirmed::class], $this->queued());

        $this->sweep();
        // And a payment that was only slow, still about to say "request received".
        app(EmailService::class)->sendAppointmentPendingEmails($sale->fresh());

        $this->assertSame([AppointmentConfirmed::class], $this->queued());
    }

    /** The yes and the "request received" of a slow payment meet: the yes has the sale, the mark is still free. */
    public function test_a_yes_that_is_not_mailed_yet_keeps_request_received_from_going(): void
    {
        $sale = $this->paidBooking(approval: true);
        $this->stoppedBeforeTheMail(fn () => $this->sayYes($sale));
        app(EmailService::class)->sendAppointmentPendingEmails($sale->fresh());
        $this->assertSame([], $this->queued());

        $this->sweep();
        $this->assertSame([AppointmentConfirmed::class], $this->queued());
    }

    /** Outlook makes the meeting before the mail that carries it, and the process did not survive that. */
    public function test_a_teams_booking_cut_short_in_outlook_is_mailed(): void
    {
        $this->owner->forceFill(['microsoft_token' => 'token'])->save();
        $this->role->writeOperationalColumns(['type' => 'talent', 'microsoft_sync_direction' => 'to', 'microsoft_create_teams_meetings' => true]);
        $outlook = $this->mock(MicrosoftCalendarService::class);
        $outlook->shouldReceive('ensureValidToken')->andReturnTrue();
        $outlook->shouldReceive('createEvent')->once()->andReturnNull();

        $this->stoppedBeforeTheMail(fn () => $this->book());
        $this->assertNotNull(Sale::sole()->confirmed_at);
        $this->sweep();
        $this->sweep();

        $this->assertSame([AppointmentConfirmed::class], $this->queued());
    }

    private function sayYes(Sale $sale): void
    {
        $sale->event->roles()->updateExistingPivot($sale->event->creator_role_id, ['is_accepted' => true]);
        app(AppointmentService::class)->confirm($sale->fresh());
    }

    /** A booking paid online whose process was stopped before the guest heard anything. */
    private function paidBooking(bool $approval): Sale
    {
        $open = array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], [['start' => '09:00', 'end' => '17:00']]);
        $type = $this->createAppointmentType($this->role, ['weekly_windows' => $open, 'price' => 100, 'currency_code' => 'USD', 'payment_method' => 'stripe', 'requires_approval' => $approval]);
        $this->event = $this->createEvent($this->role, ['is_private' => true, 'creator_role_id' => $this->role->id, 'appointment_type_id' => $type->id, 'payment_method' => 'stripe', 'ticket_currency_code' => 'USD']);
        $this->event->roles()->updateExistingPivot($this->role->id, ['is_accepted' => $approval ? null : true]);
        $sale = $this->createSale($this->event, $this->role, ['status' => 'unpaid', 'payment_amount' => 100, 'email' => self::BUYER, 'payment_method' => 'stripe']);
        $this->stoppedBeforeTheMail(fn () => app(SaleSettlementService::class)->settle($sale, 'ref-1', 100.0, 'stripe'));

        return $sale->fresh();
    }

    /** A deadlock takes the whole transaction with it: swallowed, the rest of the payment would be stored on its own. */
    public function test_a_deadlock_on_the_debt_goes_up(): void
    {
        $sale = $this->sale();
        $this->deadlockOn('sale_mails');

        try {
            app(SaleSettlementService::class)->settle($sale, 'ref-1', 100.0, 'stripe');
            $this->fail('nobody was told');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('1213', $e->getMessage());
        }
        $this->assertSame('unpaid', $sale->fresh()->status);

        app(SaleSettlementService::class)->settle($sale->fresh(), 'ref-1', 100.0, 'stripe');
        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame([TicketPurchase::class], $this->queued());
    }

    /** Only this table may be missing. */
    public function test_another_table_that_is_missing_is_an_error(): void
    {
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) {
            if (str_starts_with($sql, 'insert ignore into `sale_mails`')) {
                $cause = new \PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x.something_else' doesn't exist");
                $cause->errorInfo = ['42S02', 1146, "Table 'x.something_else' doesn't exist"];

                throw new QueryException('mysql', $sql, $bindings, $cause);
            }
        });

        $this->expectException(QueryException::class);
        app(BuyersMail::class)->owe([$this->sale()->id]);
    }

    /** @return array<string, array{0: string}> what the sweep would send */
    public static function owedMails(): array
    {
        return ['a ticket' => ['ticket'], 'request received' => ['pending'], 'a confirmation' => ['confirmed'], 'a booking to confirm' => ['unconfirmed']];
    }

    /** The look before the mail is a moment old by the time of the mark, so the mark looks again. */
    #[DataProvider('owedMails')]
    public function test_a_refund_between_the_sweeps_look_and_its_mark_wins(string $owed): void
    {
        if ($owed === 'ticket') {
            $sale = $this->sale(['status' => 'paid']);
            app(BuyersMail::class)->owe([$sale->id]);
        } else {
            $sale = $this->paidBooking($owed === 'pending');
            DB::table('sales')->where('id', $sale->id)->update(['confirmed_at' => $owed === 'confirmed' ? now() : null]);
        }
        $this->assertTrue(app(BuyersMail::class)->isOwed($sale->id));
        $refunded = false;
        DB::listen(function ($query) use ($sale, &$refunded) {
            // The first thing the sweep asks for after its look: the schedule whose mail server it uses.
            if (! $refunded && str_contains($query->sql, 'from `events`')) {
                $refunded = true;
                DB::table('sales')->where('id', $sale->id)->update(['status' => 'refunded']);
            }
        });

        $this->sweep();

        $this->assertTrue($refunded);
        $this->assertSame([], $this->queued());
        $this->assertTrue(app(BuyersMail::class)->isOwed($sale->id));
    }

    /** Nobody's page is open when the sweep runs, so a buyer whose language was not recorded gets the schedule's. */
    public function test_a_buyer_with_no_language_is_written_to_in_the_schedules(): void
    {
        $this->role->update(['language_code' => 'de']);
        $german = $this->sale(['status' => 'paid']);
        $french = $this->createSale($this->event, $this->role, ['status' => 'paid', 'email' => self::BUYER, 'language_code' => 'fr']);
        app(BuyersMail::class)->owe([$german->id, $french->id]);
        DB::table('jobs')->delete(); // changing its language has the schedule translated again

        $this->sweep();

        $locales = DB::table('jobs')->orderBy('id')->pluck('payload')
            ->map(fn (string $payload) => (fn () => $this->locale)->call(unserialize(json_decode($payload, true)['data']['command'])));
        $this->assertSame(['de', 'fr'], $locales->all());
        $this->assertSame('en', app()->getLocale());
    }

    /** A show that began is still worth a ticket; one that ended is not. */
    public function test_a_ticket_is_sent_until_the_show_is_over(): void
    {
        $running = $this->sale(['status' => 'paid'], ['starts_at' => now()->subHours(2)->toDateTimeString(), 'duration' => 3]);
        $running->update(['event_date' => $this->event->saleEventDateFromStartsAt()]);
        $over = $this->sale(['status' => 'paid', 'email' => 'late@gmail.com'], ['starts_at' => now()->subHours(4)->toDateTimeString(), 'duration' => 3]);
        $over->update(['event_date' => $this->event->saleEventDateFromStartsAt()]);
        $pass = $this->sale(['status' => 'paid', 'email' => 'pass@gmail.com'], ['starts_at' => now()->subHours(4)->toDateTimeString(), 'duration' => 3, 'recurring_frequency' => 'weekly', 'days_of_week' => '1111111']);
        $pass->update(['event_date' => $this->event->saleEventDateFromStartsAt()]);
        $pass->saleTickets()->first()->ticket->update(['is_pass' => true]);
        app(BuyersMail::class)->owe([$running->id, $over->id, $pass->id]);

        $this->sweep();

        $this->assertSame([TicketPurchase::class], $this->queued());
        $this->assertSame([], $this->queued('late@gmail.com'));
        $this->assertSame([TicketPurchase::class], $this->queued('pass@gmail.com'));
    }

    public function test_many_at_once_is_reported_once(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $sales = collect(range(1, QueueOwedMail::TOO_MANY + 1))->map(fn () => $this->createSale($this->event, $this->role, ['email' => self::BUYER, 'status' => 'refunded'])->id);
        app(BuyersMail::class)->owe($sales->take(QueueOwedMail::TOO_MANY));
        $this->travel(6)->minutes();
        app(QueueOwedMail::class)->handle();
        Exceptions::assertNothingReported();

        DB::table('sale_mails')->delete();
        app(BuyersMail::class)->owe($sales);
        $this->travel(6)->minutes();
        app(QueueOwedMail::class)->handle();
        Exceptions::assertReportedCount(1);
        $this->assertSame([], $this->queued());
    }

    public function test_marks_are_kept_for_as_long_as_they_are_asked_and_no_longer(): void
    {
        $rows = ['done lately' => [$this->sale()->id, 399, 399], 'done long ago' => [$this->sale()->id, 401, 401], 'never sent' => [$this->sale()->id, 401, null],
            'owed now' => [$this->sale()->id, 0, null], 'its sale is gone' => [Sale::max('id') + 1000, 1, 1]];
        foreach ($rows as [$id, $owed, $done]) {
            DB::table('sale_mails')->insert(['sale_id' => $id, 'owed_at' => now()->subDays($owed), 'done_at' => $done === null ? null : now()->subDays($done)]);
        }

        $this->artisan('app:prune-personal-data')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$rows['done lately'][0], $rows['owed now'][0]], DB::table('sale_mails')->pluck('sale_id')->all());
    }

    public function test_an_erased_account_leaves_no_mark_behind(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        $other = $this->createRole($this->createOwner());
        $kept = $this->createSale($this->createEvent($other, ['creator_role_id' => $other->id]), $other, ['status' => 'paid']);
        app(BuyersMail::class)->owe([$sale->id, $kept->id]);

        app(AccountDeletionService::class)->prepare($this->owner->fresh());

        $this->assertSame([$kept->id], DB::table('sale_mails')->pluck('sale_id')->all());
    }

    public function test_the_migration_can_run_again(): void
    {
        app(BuyersMail::class)->owe([$this->sale()->id]);

        (require database_path('migrations/2026_12_30_000000_create_sale_mails_table.php'))->up();

        $this->assertSame(1, DB::table('sale_mails')->count());
        $this->assertEqualsCanonicalizing(['primary', 'sale_mails_done_at_owed_at_index'], array_column(Schema::getIndexes('sale_mails'), 'name'));
        $this->assertSame([], Schema::getForeignKeys('sale_mails'));
    }

    /**
     * Every place that makes a sale paid says whether it owes a mail. One that neither owes nor is known
     * to mail nobody is a sale the sweep cannot see: say so in it, or here.
     */
    public function test_every_place_that_makes_a_sale_paid_is_known(): void
    {
        $known = [
            'app/Services/Ticketing/SaleSettlementService.php' => true,
            'app/Services/Ticketing/InstallmentService.php' => true,
            'app/Actions/Ticketing/Rsvp.php' => true,
            'app/Http/Controllers/AdminSaleController.php' => true,
            'app/Services/Appointments/AppointmentService.php' => true,
            'app/Traits/HandlesSaleStatusActions.php' => false, // marked paid by hand: mailed there and then, by somebody who is looking
            'app/Services/Backups/SaleRestore.php' => false, // a restored sale, and its parts: mails nobody
            'app/Actions/Ticketing/CheckOut.php' => false, // a sale recorded through the API: mails nobody
        ];

        $found = [];
        foreach (File::allFiles(app_path()) as $file) {
            $source = $file->getContents();
            if (preg_match('/->status = [^;]*\'paid\'/', $source) && str_contains($source, 'Sale;')) {
                $found['app/'.str_replace('\\', '/', $file->getRelativePathname())] = str_contains($source, 'BuyersMail::class)->owe(');
            }
        }

        ksort($known);
        ksort($found);
        $this->assertSame($known, $found);
    }
}
