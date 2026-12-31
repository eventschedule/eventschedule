<?php

namespace Tests\Feature;

use App\Models\SaleInstallmentPlan;
use App\Models\SaleRefund;
use App\Services\Ticketing\InstallmentService;
use App\Support\AfterCommit;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ComparesWhatIsStored;
use Tests\Feature\Concerns\SellsASeatedNight;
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
    use ComparesWhatIsStored;
    use RefreshDatabase;
    use SellsASeatedNight;

    /** @var list<string> none: see above */
    protected array $connectionsToTransact = [];

    private bool $watching = false;

    /** Rows taken or written in transactions so far, the one at which MySQL picks this side, and how often in a row it does. */
    private int $taken = 0;

    private int $loseAt = 0;

    private int $losses = 0;

    /** @var list<int> the last row of each transaction of a round, where the most is lost */
    private array $ends = [];

    /** What somebody else stores while this side has lost. */
    private ?\Closure $meanwhile = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
        Carbon::setTestNow(now()->startOfSecond());
        $this->compareWhatIsStored();
        DB::connection()->beforeExecuting(fn (string $sql, array $bindings) => $this->ask($sql, $bindings));
        Event::listen(TransactionCommitting::class, function () {
            if ($this->watching && DB::transactionLevel() === 1) {
                $this->ends[] = $this->taken;
            }
        });
    }

    protected function tearDown(): void
    {
        $this->loseAt = 0;
        $this->startAgain();
        $this->randomAgain();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ask(string $sql, array $bindings): void
    {
        if (! preg_match('/^\s*(insert|update|delete)\b|(for update|for share|lock in share mode)$/i', $sql)) {
            return;
        }

        if (! $this->watching || ! AfterCommit::waits() || ++$this->taken < $this->loseAt || $this->loseAt === 0 || $this->losses === 0) {
            return;
        }

        $this->losses--;

        try {
            $this->loseTheTransaction($sql, $bindings);
        } finally {
            $this->meanwhile && ($this->meanwhile)();
        }
    }

    private function startAgain(): void
    {
        Cache::flush();
        auth()->forgetGuards();
        $this->flushHeaders()->flushSession();
        $this->fromTheSameStart();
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
        Str::createUuidsUsing(fn () => 'a-uuid');
        $this->putTheNightOnSale();
        $act = $this->through($door);
        [$this->taken, $this->ends, $this->loseAt, $this->losses, $this->watching] = [0, [], $loseAt, $losses, true];

        try {
            $act();
        } finally {
            $this->watching = false;
            Str::createUuidsNormally();
        }

        return ['rows' => $this->storedRows(), 'outside' => [
            'asked' => Http::recorded()->map(fn ($pair) => $pair[0]->url())->all(),
            'refunds' => $this->stripe->calls,
            'mailed' => array_count_values(array_map(fn ($mail) => $mail::class, [...(fn () => [...$this->mailables, ...$this->queuedMailables])->call(Mail::getFacadeRoot())])),
            'queued' => array_map('count', Queue::pushedJobs()),
        ]];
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
        [$rows, $ends] = [$this->taken, array_filter($this->ends)];
        $this->assertGreaterThan(0, $rows, 'fixture: the door takes rows');

        // The first, one in the middle, and the last of each transaction, when the most has been written.
        foreach (array_unique([1, intdiv($rows, 2) + 1, ...$ends]) as $at) {
            $after = $this->round($door, $at);
            $this->assertSame(0, $this->losses, 'fixture: this side lost');
            $this->assertSame($asIfAlone['outside'], $after['outside'], "a deadlock at row {$at} of {$rows}");
            $this->assertSameStored($asIfAlone['rows'], $after['rows'], "a deadlock at row {$at} of {$rows}");
        }
    }

    /** Two more tries and no more: then it is the failure it has always been, and nothing is stored or sent. */
    public function test_an_order_that_loses_three_times_is_told_so(): void
    {
        $this->putTheNightOnSale();
        $this->pick(2);
        Mail::fake();
        Queue::fake();
        $before = $this->storedRows();
        [$this->loseAt, $this->losses, $this->watching] = [3, 3, true];

        $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), $this->leg($this->event, $this->stalls, 2) + $this->buyer())
            ->assertRedirect()->assertSessionHas('error', __('messages.error'));

        $this->assertSame(0, $this->losses, 'fixture: three tries were lost');
        $this->assertSame($before, $this->storedRows());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    /** A gateway says a payment twice, and the other telling of it is stored while this one is lost. */
    public function test_a_payment_that_somebody_else_stored_before_the_second_try_is_not_told_again(): void
    {
        $this->putTheNightOnSale();
        $this->through('a part paid');
        $plan = SaleInstallmentPlan::sole();
        $part = $plan->installments()->oldest('id')->first();
        $this->meanwhile = function () use ($plan, $part) {
            DB::table('sale_installments')->where('id', $part->id)->update(['status' => 'paid', 'transaction_reference' => 'pi_1']);
            DB::table('sales')->where('id', $plan->sale_id)->update(['status' => 'paid']);
        };
        Mail::fake();
        Queue::fake();
        // The sale is paid in it by then, and only its audit line is left.
        [$this->loseAt, $this->losses, $this->watching] = [9, 1, true];

        $outcome = app(InstallmentService::class)->settle($plan, $part, false, 11.0, 'pi_1');

        $this->assertSame(['already_settled', 0], [$outcome, $this->losses]);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        $this->assertSame(0, (int) DB::table('usage_daily')->sum('count'));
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
