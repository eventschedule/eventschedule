<?php

namespace Tests\Feature;

use App\Actions\Ticketing\QueueOwedMail;
use App\Models\Sale;
use App\Services\Mail\EmailService;
use App\Services\Ticketing\BuyersMail;
use App\Services\Ticketing\SaleSettlementService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\PaysThroughEveryDoor;
use Tests\TestCase;

/**
 * BuyersMail where one process is not enough to ask: a payment whose process is really killed, and
 * several that turn to the same sale at once, each on its own connection (BuyersMailMarkTest holds the
 * rest). What they do has to be stored for the others to see it, so nothing here is in the usual
 * transaction, and each test takes out what it put in.
 */
#[RequiresPhpExtension('pcntl')]
#[RequiresPhpExtension('posix')]
class BuyersMailTwoProcessesTest extends TestCase
{
    use CreatesScheduleData;
    use PaysThroughEveryDoor;
    use RefreshDatabase;

    /** @var list<string> none: see above */
    protected array $connectionsToTransact = [];

    /** @var array<string, int> */
    private array $rowsBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rowsBefore = $this->rows();

        config(['app.hosted' => true, 'mail.default' => 'smtp', 'queue.default' => 'database']);
        Http::preventStrayRequests();
        Exceptions::fake();

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::table('sales')->where('subdomain', $this->role->subdomain)->delete();
        DB::table('events')->where('creator_role_id', $this->role->id)->delete();
        DB::table('roles')->where('id', $this->role->id)->delete();
        DB::table('users')->where('id', $this->owner->id)->delete();
        foreach (array_keys(array_diff_assoc($this->rows(), $this->rowsBefore)) as $table) {
            if ($this->rowsBefore[$table] === 0) {
                DB::table($table)->delete();
            }
        }
        $after = $this->rows();
        parent::tearDown();

        $this->assertSame([], array_diff_assoc($after, $this->rowsBefore), 'rows were left behind for the next test');
    }

    /** @return array<string, int> */
    private function rows(): array
    {
        $rows = [];
        foreach (Schema::getTableListing(DB::getDatabaseName(), schemaQualified: false) as $table) {
            $rows[$table] = DB::table($table)->count();
        }

        return $rows;
    }

    /** Run $do in a process of its own, on a connection of its own; it ends by being killed, here or in $do. */
    private function inAProcess(callable $do): int
    {
        $pid = pcntl_fork();
        if ($pid === 0) {
            try {
                config(['database.connections.child' => config('database.connections.'.DB::getDefaultConnection())]);
                DB::setDefaultConnection('child');
                $do();
            } finally {
                $this->killThisProcess();
            }
        }

        return $pid;
    }

    /** No finally, no destructor and no shutdown function runs, and the server sees the connection drop. */
    private function killThisProcess(): never
    {
        posix_kill(getmypid(), SIGKILL);
        exit;
    }

    private function waitFor(int ...$pids): void
    {
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertTrue(pcntl_wifsignaled($status));
        }
    }

    private function mails(): int
    {
        return DB::table('jobs')->where('payload', 'like', '%TicketPurchase%')->count();
    }

    /** @return array<string, array{0: string, 1: int}> where the process ends, and the mails it leaves in the queue */
    public static function deaths(): array
    {
        return [
            'before the mail' => ['before', 0],
            'with the mark taken and the mail written, neither stored' => ['during', 0],
            'after the mail' => ['after', 1],
        ];
    }

    #[DataProvider('deaths')]
    public function test_a_payment_whose_process_is_killed_is_mailed_once(string $when, int $left): void
    {
        $sale = $this->sale();

        $this->waitFor($this->inAProcess(function () use ($sale, $when) {
            if ($when === 'before') {
                $kill = fn () => $this->killThisProcess();
                $this->app->instance(EmailService::class, new class($kill) extends EmailService
                {
                    public function __construct(private \Closure $kill) {}

                    public function sendSaleConfirmationEmails(Sale $sale): void
                    {
                        ($this->kill)();
                    }
                });
            }
            if ($when === 'during') {
                DB::listen(fn ($query) => str_starts_with($query->sql, 'insert into `jobs`') ? $this->killThisProcess() : null);
            }

            app(SaleSettlementService::class)->settle(Sale::find($sale->id), 'ref-1', 100.0, 'stripe');
        }));

        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame($left, $this->mails());
        $this->assertSame($left === 0, app(BuyersMail::class)->isOwed($sale->id));

        $this->travel(6)->minutes();
        app(QueueOwedMail::class)->handle();
        app(QueueOwedMail::class)->handle();

        $this->assertSame(1, $this->mails());
    }

    /** A settlement that is slow with its mail, and a sweep that comes in the middle of it: it waits, and finds nothing owed. */
    public function test_a_sweep_in_the_middle_of_a_settlement_sends_nothing(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        app(BuyersMail::class)->owe([$sale->id]);

        $settling = $this->inAProcess(function () use ($sale) {
            DB::listen(fn ($query) => str_starts_with($query->sql, 'insert into `jobs`') ? usleep(1_500_000) : null);
            app(EmailService::class)->sendSaleConfirmationEmails(Sale::find($sale->id));
        });
        usleep(700_000);
        $this->assertTrue(app(BuyersMail::class)->isOwed($sale->id), 'the settlement has not finished');

        $this->travel(6)->minutes();
        app(QueueOwedMail::class)->handle();
        $this->assertFalse(app(BuyersMail::class)->isOwed($sale->id));
        $this->waitFor($settling);

        $this->assertSame(1, $this->mails());
    }

    /** A refund that is being stored when the sweep comes: the sweep waits for it, and then nobody is owed a ticket. */
    public function test_a_sweep_in_the_middle_of_a_refund_sends_nothing(): void
    {
        $sale = $this->sale(['status' => 'paid']);
        app(BuyersMail::class)->owe([$sale->id]);

        $refunding = $this->inAProcess(function () use ($sale) {
            DB::beginTransaction();
            DB::table('sales')->where('id', $sale->id)->update(['status' => 'refunded']);
            usleep(2_000_000);
            DB::commit();
        });
        usleep(700_000);
        $this->assertSame('paid', $sale->fresh()->status, 'the refund is not stored yet');

        $this->travel(6)->minutes();
        app(QueueOwedMail::class)->handle();
        $this->waitFor($refunding);

        $this->assertSame('refunded', $sale->fresh()->status);
        $this->assertSame(0, $this->mails());
    }

    /** @return array<string, array{0: bool}> */
    public static function whatIsOwed(): array
    {
        return ['a mail is owed' => [true], 'nothing was owed (paid by hand)' => [false]];
    }

    /** Many at once, all with the mail in hand. */
    #[DataProvider('whatIsOwed')]
    public function test_of_many_at_once_one_sends(bool $owed): void
    {
        $sale = $this->sale(['status' => 'paid']);
        if ($owed) {
            app(BuyersMail::class)->owe([$sale->id]);
        }

        $start = microtime(true) + 1;
        $this->waitFor(...array_map(fn () => $this->inAProcess(function () use ($sale, $start) {
            $mine = Sale::find($sale->id);
            usleep((int) max(0, ($start - microtime(true)) * 1_000_000));
            app(EmailService::class)->sendSaleConfirmationEmails($mine);
        }), range(1, 6)));

        $this->assertSame(1, $this->mails());
        $this->assertFalse(app(BuyersMail::class)->isOwed($sale->id));
    }

    /** @return array<string, array{0: string}> the doors that owe, each in a transaction of its own */
    public static function owing(): array
    {
        return array_map(fn (string $door) => [$door], ['gateway' => 'a gateway', 'installment' => 'an installment', 'free order' => 'a free order',
            'registration' => 'a registration', 'approved' => 'approved', 'booking' => 'a booking']);
    }

    /** A sale is never stored as paid without what it owes: whatever stops the one stops the other, and the gateway asks again. */
    #[DataProvider('owing')]
    public function test_a_payment_whose_debt_cannot_be_written_is_not_stored(string $door): void
    {
        $asked = 0;
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$asked) {
            if (str_starts_with($sql, 'insert ignore into `sale_mails`')) {
                $asked++;
                $cause = new \PDOException('SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction');
                $cause->errorInfo = ['HY000', 1205, 'Lock wait timeout exceeded; try restarting transaction'];

                throw new QueryException('mysql', $sql, $bindings, $cause);
            }
        });

        try {
            $this->pay($door);
        } catch (\PDOException) {
        }

        $this->assertGreaterThan(0, $asked);
        $this->assertSame(0, Sale::where('email', self::BUYER)->where('status', 'paid')->count());
        $this->assertSame(0, $this->mails());
    }

    /** The same with a real one: another process has the row, and the payment gives up waiting for it. */
    public function test_a_payment_that_waits_too_long_for_its_debt_is_not_stored(): void
    {
        $sale = $this->sale();
        $holding = $this->inAProcess(function () use ($sale) {
            DB::beginTransaction();
            DB::table('sale_mails')->insert(['sale_id' => $sale->id, 'owed_at' => now()]);
            sleep(3);
        });
        usleep(700_000);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            app(SaleSettlementService::class)->settle($sale, 'ref-1', 100.0, 'stripe');
            $this->fail('nobody was told');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('1205', $e->getMessage());
        } finally {
            DB::statement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
            $this->waitFor($holding);
        }
        $this->assertSame('unpaid', $sale->fresh()->status);

        app(SaleSettlementService::class)->settle($sale->fresh(), 'ref-1', 100.0, 'stripe');
        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame(1, $this->mails());
    }

    /** The files of an update are there and its migration is not: everything is paid and mailed as before. */
    #[DataProvider('doorsWithoutATable')]
    public function test_a_payment_goes_through_without_the_table(string $door, string $mail): void
    {
        Schema::rename('sale_mails', 'sale_mails_later');

        try {
            $this->pay($door);
            $this->travel(6)->minutes();
            $this->artisan('app:queue-owed-mail')->assertSuccessful();

            $this->assertSame('paid', Sale::where('email', self::BUYER)->sole()->status);
            $this->assertSame(1, DB::table('jobs')->where('payload', 'like', '%'.$mail.'%')->count());
            Exceptions::assertNothingReported();
        } finally {
            Schema::rename('sale_mails_later', 'sale_mails');
        }
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function doorsWithoutATable(): array
    {
        return [
            'a gateway' => ['a gateway', 'TicketPurchase'],
            'an installment' => ['an installment', 'TicketPurchase'],
            'a registration' => ['a registration', 'TicketPurchase'],
            'marked paid by hand' => ['mark paid', 'TicketPurchase'],
        ];
    }
}
