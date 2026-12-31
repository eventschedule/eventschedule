<?php

namespace Tests\Feature;

use App\Models\SaleRefund;
use App\Support\AfterCommit;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\SellsASeatedNight;
use Tests\Support\QueryGuard;
use Tests\TestCase;

/**
 * Two people who want the same rows can each hold what the other waits for, and MySQL ends one of the
 * two: every row that one has written is gone. Whoever was waiting for an answer is not told so. What
 * they asked for is done again from the start, and it is stored, mailed, queued and asked of a payment
 * provider exactly as if it had gone through the first time.
 *
 * A second try is made by the outermost transaction only, which in most tests is the test's own, so
 * nothing here runs in one, and each round takes out what it put in.
 */
class TicketDoorsTryAgainTest extends TestCase
{
    use RefreshDatabase;
    use SellsASeatedNight;

    /** @var list<string> none: see above */
    protected array $connectionsToTransact = [];

    /** @var list<string> the tables that hold rows in a database nobody has used */
    private array $filled = [];

    /** @var list<string> the tables written to in this round */
    private array $written = [];

    private bool $watching = false;

    /** Rows taken or written in transactions so far, the one at which MySQL picks this side, and how often in a row it does. */
    private int $taken = 0;

    private int $loseAt = 0;

    private int $losses = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
        Carbon::setTestNow(now()->startOfSecond());
        $this->filled = array_keys($this->everything());
        // An earlier test, whose rows were taken back, has used some numbers up.
        DB::statement('SET SESSION information_schema_stats_expiry = 0');
        $this->written = array_diff(DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->where('auto_increment', '>', 1)->pluck('TABLE_NAME')->all(), $this->filled);
        DB::connection()->beforeExecuting(fn (string $sql, array $bindings) => $this->ask($sql, $bindings));
    }

    protected function tearDown(): void
    {
        $this->loseAt = 0;
        $this->startAgain();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ask(string $sql, array $bindings): void
    {
        if (preg_match('/^\s*(?:insert|update|delete)\b(?: ignore)?(?: into| from)? `?(\w+)/i', $sql, $match)) {
            $this->written[$match[1]] = $match[1];
        } elseif (! preg_match('/(for update|for share|lock in share mode)$/', $sql)) {
            return;
        }

        if (! $this->watching || ! AfterCommit::waits() || ++$this->taken < $this->loseAt || $this->loseAt === 0 || $this->losses === 0) {
            return;
        }

        $this->losses--;
        DB::connection()->getPdo()->exec('ROLLBACK');
        // MySQL does not hand the numbers of the lost rows out again. Here it does, so that what is
        // stored can be compared by its values.
        $this->countFromTheEnd();
        // Each try is held to the number of its own queries.
        QueryGuard::push('measure', 'another try');

        $lost = new \PDOException('Deadlock found when trying to get lock; try restarting transaction');
        $lost->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

        throw new QueryException('mysql', $sql, $bindings, $lost);
    }

    /** @return array<string, list<string>> every row of every table */
    private function everything(): array
    {
        $rows = [];
        foreach (Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            // What is stored encrypted is another string every time.
            if ($stored = DB::table($table)->get()->map(fn ($row) => preg_replace('/"eyJpdiI6[^"]+"/', '"encrypted"', json_encode((array) $row)))->sort()->values()->all()) {
                $rows[$table] = $stored;
            }
        }

        return $rows;
    }

    private function countFromTheEnd(): void
    {
        foreach ($this->written as $table) {
            // Through PDO: Laravel would count a statement of the round.
            DB::connection()->getPdo()->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        }
    }

    private function startAgain(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_diff(array_keys($this->everything()), $this->filled) as $table) {
            DB::table($table)->delete();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        $this->countFromTheEnd();
        $this->written = [];
        Cache::flush();
        auth()->forgetGuards();
        $this->flushHeaders()->flushSession();
    }

    /**
     * Through the door once, losing to a deadlock at the $loseAt-th row it takes (0 for never).
     *
     * @return array{rows: array<string, list<string>>, outside: array<string, mixed>}
     */
    private function round(string $door, int $loseAt, int $losses = 1): array
    {
        $this->startAgain();
        Http::fake();
        Mail::fake();
        Queue::fake();
        // The same words in every round: a subdomain, a secret, a key.
        Str::createRandomStringsUsing(fn (int $length) => str_repeat('x', $length));
        Str::createUuidsUsing(fn () => 'a-uuid');
        $this->putTheNightOnSale();
        $act = $this->through($door);
        [$this->taken, $this->loseAt, $this->losses, $this->watching] = [0, $loseAt, $losses, true];

        try {
            $act();
        } finally {
            $this->watching = false;
            Str::createRandomStringsNormally();
            Str::createUuidsNormally();
        }

        return ['rows' => $this->everything(), 'outside' => [
            'asked' => Http::recorded()->map(fn ($pair) => $pair[0]->url())->all(),
            'refunds' => $this->stripe->calls,
            'mailed' => array_count_values(array_map(fn ($mail) => $mail::class, [...(fn () => [...$this->mailables, ...$this->queuedMailables])->call(Mail::getFacadeRoot())])),
            'queued' => array_map('count', Queue::pushedJobs()),
        ]];
    }

    /** @return array<string, list<string>> the rows of the one that the other does not have */
    private function besides(array $rows, array $others): array
    {
        return array_filter(array_map(fn ($table) => array_values(array_diff($rows[$table], $others[$table] ?? [])), array_combine(array_keys($rows), array_keys($rows))));
    }

    /** @return array<string, array{0: string}> */
    public static function everyDoor(): array
    {
        return array_combine(self::doors(), array_map(fn ($door) => [$door], self::doors()));
    }

    #[DataProvider('everyDoor')]
    public function test_whoever_loses_a_deadlock_never_hears_of_it(string $door): void
    {
        $asIfAlone = $this->round($door, 0);
        $rows = $this->taken;
        $this->assertGreaterThan(0, $rows, 'fixture: the door takes rows');

        // The first, one in the middle and the last, when the most has been written.
        foreach (array_unique([1, intdiv($rows, 2) + 1, $rows]) as $at) {
            $after = $this->round($door, $at);
            $this->assertSame(0, $this->losses, 'fixture: this side lost');
            $this->assertSame($asIfAlone['outside'], $after['outside'], "a deadlock at row {$at} of {$rows}");
            $this->assertSame($this->besides($asIfAlone['rows'], $after['rows']), $this->besides($after['rows'], $asIfAlone['rows']), "a deadlock at row {$at} of {$rows}");
        }
    }

    /** Two more tries and no more: then it is the failure it has always been, and nothing is stored or sent. */
    public function test_an_order_that_loses_three_times_is_told_so(): void
    {
        $this->putTheNightOnSale();
        $this->pick(2);
        Mail::fake();
        Queue::fake();
        $before = $this->everything();
        [$this->loseAt, $this->losses, $this->watching] = [3, 3, true];

        $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $this->leg($this->event, $this->stalls, 2) + $this->buyer())
            ->assertRedirect()->assertSessionHas('error', __('messages.error'));

        $this->assertSame(0, $this->losses, 'fixture: three tries were lost');
        $this->assertSame($before, $this->everything());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    /** The money has gone back and no try can store it: it is still not asked for again. */
    public function test_a_refund_that_cannot_be_stored_is_not_made_twice(): void
    {
        $this->putTheNightOnSale();
        $sale = $this->anOrder(['status' => 'paid', 'payment_method' => 'stripe', 'transaction_reference' => 'pi_1']);
        $refund = fn () => $this->actingAs($this->owner)->post(route('sales.action', ['sale_id' => UrlUtils::encodeId($sale->id)]), ['action' => 'refund']);
        // The order and the claim on it are the first two.
        [$this->loseAt, $this->losses, $this->watching] = [3, 3, true];

        $refund()->assertServerError();
        $this->assertSame([0, 1, 'pending'], [$this->losses, count($this->stripe->calls), SaleRefund::sole()->status]);

        $refund();
        $this->assertCount(1, $this->stripe->calls);
        $this->assertSame('paid', $sale->fresh()->status);
    }
}
