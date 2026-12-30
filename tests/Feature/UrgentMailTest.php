<?php

namespace Tests\Feature;

use App\Mail\SetPassword;
use App\Mail\SubscriptionConfirmation;
use App\Mail\TicketPurchase;
use App\Models\GiftCard;
use App\Models\RoleSubscriber;
use App\Queue\UrgentQueue;
use App\Services\Audience\SubscriberConfirmation;
use App\Services\Mail\EmailService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Worker as LaravelWorker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\PaysThroughEveryDoor;
use Tests\Feature\Concerns\WorksInALongTestRun;
use Tests\Support\QueueProbe;
use Tests\TestCase;

/**
 * Mail somebody is waiting for goes on the urgent queue, but only where a worker was seen to read it
 * (App\Queue\UrgentQueue). The second half matters more than the first: an install whose one worker reads
 * the default queue only would otherwise never send another ticket.
 */
class UrgentMailTest extends TestCase
{
    use CreatesScheduleData, PaysThroughEveryDoor, RefreshDatabase, WorksInALongTestRun;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true, 'mail.default' => 'smtp', 'queue.default' => 'database']);
        Http::preventStrayRequests();
        Mail::fake();
        Exceptions::fake();
        QueueProbe::$ran = [];

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['email_settings' => ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'user', 'password' => 'pass', 'from_address' => 'shows@gmail.com']]);
        DB::table('jobs')->delete();
    }

    /** What a worker of this release does as soon as it looks for work. */
    private function aWorkerIsRunning(): void
    {
        $waiting = DB::table('jobs')->count();
        Artisan::call('queue:work', ['--queue' => 'urgent', '--stop-when-empty' => true, '--sleep' => 0]);
        $this->assertSame($waiting, DB::table('jobs')->count());
    }

    /** @return array<string, list<string>> the mails waiting for $to, by queue */
    private function waiting(string $to = self::BUYER): array
    {
        $mails = [];
        foreach (DB::table('jobs')->orderBy('id')->get(['queue', 'payload']) as $row) {
            $job = unserialize(json_decode($row->payload, true)['data']['command']);
            if (property_exists($job, 'mailable')) {
                [$mail, $recipient] = (fn () => [$this->mailable, $this->recipient])->call($job);
                if ($recipient === $to) {
                    $mails[$row->queue][] = class_basename($mail);
                }
            }
        }

        return $mails;
    }

    public static function doors(): array
    {
        return collect([
            'a gateway' => 'TicketPurchase', 'an installment' => 'TicketPurchase', 'a free order' => 'TicketPurchase',
            'a registration' => 'TicketPurchase', 'mark paid' => 'TicketPurchase', 'approved' => 'TicketPurchase',
            'a booking' => 'AppointmentConfirmed', 'a booking by API' => 'AppointmentConfirmed',
        ])->map(fn ($mail, $door) => [$door, $mail])->all();
    }

    #[DataProvider('doors')]
    public function test_a_ticket_or_a_booking_goes_ahead_of_everything_else(string $door, string $mail): void
    {
        $this->aWorkerIsRunning();

        $this->pay($door);

        $this->assertSame(['urgent' => [$mail]], $this->waiting());
        $this->assertSame([], array_diff_key($this->waiting($this->owner->email), ['default' => 1]), "the owner's own notice is in no hurry");
    }

    #[DataProvider('doors')]
    public function test_where_no_worker_was_seen_reading_it_the_mail_waits_where_it_always_did(string $door, string $mail): void
    {
        $this->pay($door);

        $this->assertSame(['default' => [$mail]], $this->waiting());
    }

    public function test_the_other_mails_a_person_is_waiting_for(): void
    {
        $this->aWorkerIsRunning();
        $sale = $this->sale(['status' => 'paid']);
        $mail = new EmailService;

        $this->assertTrue($mail->sendPassBookingConfirmation($sale, $this->event, '2030-01-01', $this->role));
        $card = GiftCard::create(['role_id' => $this->role->id, 'code' => 'ABCD-EFGH', 'amount' => 50, 'remaining_amount' => 50, 'currency_code' => 'USD', 'status' => 'active',
            'purchaser_name' => 'A Buyer', 'purchaser_email' => self::BUYER, 'recipient_name' => 'Bo', 'recipient_email' => 'bo@gmail.com', 'secret' => 'secret']);
        $mail->sendGiftCardEmails($card);

        $this->assertSame(['urgent' => ['PassBookingConfirmation', 'GiftCardReceipt']], $this->waiting());
        $this->assertSame(['urgent' => ['GiftCardRecipient']], $this->waiting('bo@gmail.com'));

        $invited = $this->createOwner();
        $invited->forceFill(['password' => null, 'email' => 'new@gmail.com'])->save();
        $invited->sendPasswordResetNotification('token');
        $this->assertSame(['urgent' => [class_basename(SetPassword::class)]], $this->waiting('new@gmail.com'));
    }

    /** One sign-up is waiting for its link; the reminders an hourly task writes to everybody who did not press it are not. */
    public function test_a_subscriber_is_waiting_and_a_reminded_one_is_not(): void
    {
        $this->aWorkerIsRunning();
        $one = $this->subscriber('one@gmail.com');
        $two = $this->subscriber('two@gmail.com');

        SubscriberConfirmation::send($this->role, $one);
        SubscriberConfirmation::remind($this->role, $two);

        $this->assertSame(['urgent' => [class_basename(SubscriptionConfirmation::class)]], $this->waiting('one@gmail.com'));
        $this->assertSame(['default' => [class_basename(SubscriptionConfirmation::class)]], $this->waiting('two@gmail.com'));
    }

    private function subscriber(string $email): RoleSubscriber
    {
        return RoleSubscriber::create(['role_id' => $this->role->id, 'email' => $email, 'token' => RoleSubscriber::newToken(), 'confirm_token' => RoleSubscriber::newToken()]);
    }

    public function test_an_imported_list_does_not_stand_before_the_next_buyer(): void
    {
        $this->aWorkerIsRunning();
        $this->sale();
        $ticket = $this->event->tickets()->first();

        $this->actingAs($this->owner)->post(route('sales.import_store'), [
            'event_id' => UrlUtils::encodeId($this->event->id), 'event_date' => $this->event->saleEventDateFromStartsAt(),
            'ticket_id' => UrlUtils::encodeId($ticket->id), 'default_status' => 'paid', 'send_emails' => '1',
            'entries' => [['name' => 'Ann', 'email' => 'ann@gmail.com', 'quantity' => 1], ['name' => 'Bo', 'email' => 'bo@gmail.com', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['default' => ['TicketPurchase']], $this->waiting('ann@gmail.com'));
        $this->assertSame(['default' => ['TicketPurchase']], $this->waiting('bo@gmail.com'));
    }

    public function test_the_ticket_is_sent_between_two_newsletters_by_a_plain_queue_work(): void
    {
        $this->aWorkerIsRunning();
        QueueProbe::dispatch('newsletter 1');
        QueueProbe::dispatch('newsletter 2');
        $this->pay('a gateway');

        Artisan::call('queue:work', ['--max-jobs' => 1, '--sleep' => 0]);

        Mail::assertSent(TicketPurchase::class, self::BUYER);
        $this->assertSame([], QueueProbe::$ran);
    }

    /**
     * The install this must never break: no cron, one `queue:work` started before the update and never
     * restarted. It runs the framework's loop as it was, on the default queue, and it still sends the ticket.
     */
    public function test_a_worker_from_before_the_update_still_sends_the_ticket(): void
    {
        $this->pay('a gateway');

        $old = (fn () => new LaravelWorker($this->manager, $this->events, $this->exceptions, $this->isDownForMaintenance))->call(app('queue.worker'));
        $old->daemon('database', 'default', new WorkerOptions(sleep: 0, stopWhenEmpty: true));

        Mail::assertSent(TicketPurchase::class, self::BUYER);
        $this->assertNull(UrgentQueue::open(), 'and it did not say it reads the other queue');
        $this->assertSame([], $this->waiting());
    }

    public function test_a_worker_that_was_not_seen_for_a_while_no_longer_counts(): void
    {
        $this->aWorkerIsRunning();
        $this->assertSame('urgent', UrgentQueue::open());

        $this->travel(14)->minutes();
        $this->assertSame('urgent', UrgentQueue::open(), 'a worker says nothing during a long job');

        $this->travel(2)->minutes();
        $this->assertNull(UrgentQueue::open());

        // One that reads other queues says nothing of this one.
        Artisan::call('queue:work', ['--queue' => 'exports', '--stop-when-empty' => true, '--sleep' => 0]);
        $this->assertNull(UrgentQueue::open());
    }

    public function test_it_is_the_queue_of_the_connection_that_mail_goes_to(): void
    {
        foreach (['database', 'redis', 'beanstalkd', 'sqs', 'sync'] as $connection) {
            UrgentQueue::reading($connection, 'urgent,default');
        }

        foreach (['database' => 'urgent', 'redis' => 'urgent', 'beanstalkd' => 'urgent', 'sqs' => null, 'sync' => null] as $connection => $queue) {
            config(['queue.default' => $connection]);
            $this->assertSame($queue, UrgentQueue::open(), $connection);
        }

        Cache::flush();
        UrgentQueue::reading('redis', 'urgent,default');
        config(['queue.default' => 'database']);
        $this->assertNull(UrgentQueue::open(), 'a worker on another connection reads nothing of this one');

        // Renamed since the worker started: that worker reads the old names.
        Cache::flush();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => 'site-b']);
        $this->assertNull(UrgentQueue::open());
        UrgentQueue::reading('database', 'site-b-urgent,site-b');
        $this->assertSame('site-b-urgent', UrgentQueue::open());
    }

    /** A cache nobody can read is an install as it was, not a sale that fails. */
    public function test_a_cache_that_cannot_be_read_or_written_costs_only_the_hurry(): void
    {
        $this->aWorkerIsRunning();
        $sale = $this->sale(['status' => 'paid']);
        $gone = \Mockery::mock(Cache::store())->makePartial();
        $gone->shouldReceive('get', 'forever')->andThrow(new \RuntimeException('The cache is gone'));
        Cache::swap($gone);

        (new EmailService)->sendSaleConfirmationEmails($sale);
        $this->assertSame(['default' => ['TicketPurchase']], $this->waiting());

        UrgentQueue::reading('database', 'urgent,default');
        Exceptions::assertNothingReported();
    }

    /** A deadlock has undone the payment it was asked in, so whoever stores that has to hear of it. */
    public function test_an_error_that_took_the_payment_with_it_goes_up(): void
    {
        Cache::shouldReceive('get')->andThrow(new \RuntimeException('Deadlock found when trying to get lock'));

        $this->expectExceptionMessage('Deadlock');
        DB::transaction(fn () => UrgentQueue::open());
    }

    /** It is asked while a payment is being stored, so it may read there and nothing more. */
    public function test_asking_writes_nothing(): void
    {
        config(['cache.default' => 'database']);
        $this->aWorkerIsRunning();
        $this->travel(20)->minutes();

        DB::enableQueryLog();
        UrgentQueue::open();
        $asked = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertCount(1, $asked);
        $this->assertStringStartsWith('select', $asked[0]);
    }

    public function test_a_worker_says_so_once_a_minute_and_not_for_every_job(): void
    {
        config(['cache.default' => 'database']);
        foreach (range(1, 2) as $n) {
            QueueProbe::dispatch("newsletter {$n}");
        }

        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            $writes += (int) (str_starts_with($query->sql, 'insert into `cache`') && str_contains(json_encode($query->bindings), 'queue_urgent_seen'));
        });
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);

        $this->assertCount(2, QueueProbe::$ran);
        $this->assertSame(1, $writes);
    }
}
