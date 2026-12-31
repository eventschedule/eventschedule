<?php

namespace Tests\Feature;

use App\Models\Event as EventModel;
use App\Models\SeatingSeat;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\SellsASeatedNight;
use Tests\TestCase;

/**
 * The one order in which rows are taken while an event is being sold, and every path that takes them.
 *
 * Two that take the same rows in two orders each hold what the other waits for, and the database ends
 * one of the two: a buyer's order, a cancel or a scan. Each path is run once and what it locks is
 * written down as it asks for it: every row that is new to its transaction, so a second lock on a table
 * is seen, and one on a table that the path has written a row of its own to. A new path that changes
 * stock, orders or seats is added to SellsASeatedNight::doors() and to the list here, and
 * TicketRowsAreListedTest finds the code that is not.
 *
 * What this does not see, and a second try answers for (TicketDoorsTryAgainTest): the order of two rows
 * of one table, where each statement sorts its own; the places between rows that a statement locks as
 * well; and a payment for a part, which takes its plan before the order where a cancelled order takes
 * the plan after itself.
 */
class TicketDoorsLockOrderTest extends TestCase
{
    use RefreshDatabase;
    use SellsASeatedNight;

    /** The orders that were there already, every ticket of the event, the event, the orders' lines, the seats, the version of their map. */
    private const ORDER = ['sales', 'tickets', 'events', 'sale_tickets', 'seating_seats', 'event_seating_maps'];

    /** A code belongs to the event and a gift card to its schedule: taken only by whoever holds the tickets already. */
    private const UNDER_THE_TICKETS = ['promo_codes', 'gift_cards'];

    /**
     * Two paths come back to a table they have passed, and a second try answers for them too: an order
     * of several events is cancelled one event after the other, and an import gives each row its seat
     * once the row before it has one, with the map already held.
     */
    private const BEGINS_AGAIN = ['an order across two events cancelled', 'an import'];

    /** What each path takes, in the order it asks. Rows a path has written itself are nobody else's yet, and are not in it; a | is where one transaction ends and another begins. */
    private const PATHS = [
        'an order' => ['tickets', 'events', 'gift_cards', 'promo_codes', 'seating_seats', 'event_seating_maps'],
        'an order across two events' => ['tickets', 'events', 'gift_cards', '|', 'sales'],
        'an order by API' => ['tickets', 'events', 'seating_seats', 'event_seating_maps'],
        'a registration' => ['events'],
        'an import' => ['tickets', 'events', 'seating_seats', 'event_seating_maps', 'seating_seats'],
        'a pass booked' => ['sales', 'tickets', 'events', 'sale_tickets', 'seating_seats', 'event_seating_maps'],
        'a pass booking given back' => ['tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps'],
        'a pass scanned' => ['sales', 'sale_tickets'],
        'a ticket scanned' => ['sales', 'sale_tickets', 'seating_seats'],
        'the buyer backs out' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'the payment page is left' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'time runs out' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'a registration cancelled' => ['sales', 'events'],
        'an order across two events cancelled' => ['sales', 'tickets', 'sale_tickets', 'gift_cards', 'sales', 'tickets', 'sale_tickets'],
        'marked paid' => ['sales'],
        'cancelled' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'refunded' => ['sales', '|', 'sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'deleted' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'approved' => ['sales'],
        'a mismatch refunded' => ['sales', '|', 'sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'a payment' => ['sales'],
        'a payment that does not match' => ['sales'],
        'a part paid' => ['sales'],
        'a part paid, the sale paid before' => [],
        'a plan cancelled' => [],
        'an invoice paid' => ['sales', 'tickets', '|', 'sales'],
        'a gift card paid' => ['gift_cards'],
        'an appointment booked' => [],
        'an appointment moved' => ['sales', 'tickets', 'events'],
        'an appointment cancelled' => ['sales', 'tickets', 'events', 'sale_tickets'],
        'a seat picked' => ['seating_seats', 'event_seating_maps'],
        'the picked seats let go' => ['seating_seats', 'event_seating_maps'],
        'the desk sells' => ['tickets', 'events', 'seating_seats', 'event_seating_maps'],
        'the desk gives a seat back' => ['tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps'],
        'the desk moves somebody' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps'],
        'the desk holds a seat' => ['seating_seats', 'event_seating_maps'],
        'the desk frees a held seat' => ['seating_seats', 'event_seating_maps'],
        'the event saved' => ['tickets', 'events', 'promo_codes'],
        'the event moved' => ['sales', 'tickets', 'events', 'event_seating_maps', 'promo_codes'],
        'Google moves it' => ['sales', 'tickets', 'events', 'event_seating_maps'],
        'Outlook moves it' => ['sales', 'tickets', 'events', 'event_seating_maps'],
        'CalDAV moves it' => ['sales', 'tickets', 'events', 'event_seating_maps'],
        'its feed moves it' => ['sales', 'tickets', 'events', 'event_seating_maps'],
    ];

    /**
     * The rows that are new to a transaction, statement by statement: not those it holds already and
     * not those it has written itself, which nobody else can want yet. Another row of a table it has
     * written to, or has locked before, is a lock like any other.
     *
     * @return list<list<string>> for each transaction the tables it takes rows of, in the order it asks
     */
    private function taken(\Closure $act): array
    {
        [$transactions, $taken, $held, $asking] = [[], [], [], false];
        $parents = $this->parents();
        $watching = true;

        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$taken, &$held, &$asking, &$watching, $parents) {
            // RefreshDatabase's own transaction is level 1.
            if (! $watching || $asking || DB::transactionLevel() < 2) {
                return;
            }

            $asking = true;
            foreach ([...$this->rows($sql, $bindings), ...$this->named($sql, $bindings, $parents)] as [$table, $ids]) {
                $new = array_diff($ids, $held[$table] ?? []);
                $held[$table] = [...$held[$table] ?? [], ...$new];
                if ($new && in_array($table, [...self::ORDER, ...self::UNDER_THE_TICKETS], true) && end($taken) !== $table) {
                    $taken[] = $table;
                }
            }
            $asking = false;
        });
        DB::listen(function (QueryExecuted $query) use (&$held, &$asking) {
            if (! $asking && preg_match('/^insert (?:ignore )?into `(\w+)`[^(]*\([^)]*\) values (.*)$/s', $query->sql, $match)) {
                $first = (int) DB::getPdo()->lastInsertId();
                $held[$match[1]] = [...$held[$match[1]] ?? [], ...range($first, $first + substr_count($match[2], '), ('))];
            }
        });
        Event::listen([TransactionCommitted::class, TransactionRolledBack::class], function () use (&$transactions, &$taken, &$held) {
            if (DB::transactionLevel() === 1) {
                [$transactions[], $taken, $held] = [$taken, [], []];
            }
        });

        try {
            $act();
        } finally {
            $watching = false;
        }

        return array_values(array_filter($transactions));
    }

    /** @return list<array{0: string, 1: list<int>}> the table that a statement locks rows of, and which: asked as a plain read of the same rows */
    private function rows(string $sql, array $bindings): array
    {
        if (preg_match('/^select `sales`\.`id` from \((select .*)\) as `moved` straight_join/s', $sql, $match)) {
            preg_match_all('/select (\d+)/', $match[1], $ids);

            return [['sales', array_map('intval', $ids[1])]];
        }

        if (preg_match('/^select .*? from (`(\w+)`.*) (?:for update|for share|lock in share mode)$/s', $sql, $match)
            || preg_match('/^(?:update (?=`(?<table>\w+)`)|delete from )(`(\w+)`.*)$/s', $sql, $match)) {
            $table = $match['table'] ?? '' ?: $match[2];
            $from = $match[1];
            if (str_starts_with($sql, 'update') || str_starts_with($sql, 'delete')) {
                $table = $match[3];
                $from = "`{$table}`".(($where = strpos($sql, ' where ')) === false ? '' : substr($sql, $where));
                $bindings = array_slice($bindings, substr_count(substr($sql, 0, $where ?: strlen($sql)), '?'));
            }

            return Schema::hasColumn($table, 'id') ? [[$table, array_map(fn ($row) => (int) $row->id, DB::select("select `{$table}`.`id` from {$from}", array_values($bindings)))]] : [];
        }

        return [];
    }

    /** @return array<string, array<string, string>> the table each foreign key names, by table and column */
    private function parents(): array
    {
        $parents = [];
        foreach (DB::table('information_schema.key_column_usage')->where('table_schema', DB::getDatabaseName())->whereNotNull('referenced_table_name')->get() as $key) {
            $parents[$key->TABLE_NAME][$key->COLUMN_NAME] = $key->REFERENCED_TABLE_NAME;
        }

        return $parents;
    }

    /** @return list<array{0: string, 1: list<int>}> the rows that what is written names: a foreign key holds them too */
    private function named(string $sql, array $bindings, array $parents): array
    {
        if (preg_match('/^insert (?:ignore )?into `(\w+)`[^(]*\(([^)]*)\) values/', $sql, $match)) {
            $columns = explode(',', $match[2]);
        } elseif (preg_match('/^update `(\w+)` set (.*?) where /s', $sql, $match)) {
            $columns = array_filter(explode(', ', $match[2]), fn (string $set) => str_ends_with($set, '?'));
        } else {
            return [];
        }

        $named = [];
        foreach (array_values($columns) as $i => $column) {
            $parent = $parents[$match[1]][preg_replace('/^\W*(\w+).*$/s', '$1', $column)] ?? null;
            // Of an insert of several rows, the first: they name the same event or sale.
            if ($parent && ($bindings[$i] ?? null) !== null) {
                $named[] = [$parent, [(int) $bindings[$i]]];
            }
        }

        return $named;
    }

    /** Another order on every event (an appointment has one guest), with a seat where there are seats: a path that takes more than its own rows takes theirs. */
    private function somebodyElseComes(): void
    {
        foreach (EventModel::with('tickets')->whereNull('appointment_type_id')->get() as $event) {
            $sale = $this->createSale($event, $this->role, ['email' => 'neighbour@gmail.com'], $event->tickets->first());
            if ($event->is($this->event)) {
                SeatingSeat::whereKey(last($this->freeSeats(10)))->update(['status' => 'sold', 'sale_id' => $sale->id, 'sale_ticket_id' => $sale->saleTickets()->value('id')]);
            }
        }
    }

    /** @return array<string, array{0: string}> */
    public static function everyDoor(): array
    {
        return array_combine(self::doors(), array_map(fn ($door) => [$door], self::doors()));
    }

    #[DataProvider('everyDoor')]
    public function test_every_path_takes_its_rows_in_the_one_order(string $door): void
    {
        $this->putTheNightOnSale();
        $act = $this->through($door);
        $this->somebodyElseComes();
        Http::fake();
        Mail::fake();
        Queue::fake();

        $transactions = $this->taken($act);

        foreach (in_array($door, self::BEGINS_AGAIN, true) ? [] : $transactions as $taken) {
            $order = array_values(array_diff($taken, self::UNDER_THE_TICKETS));
            $this->assertSame(array_values(array_intersect(self::ORDER, $order)), $order, 'in another order than everybody else');
            $early = array_intersect(array_slice($taken, 0, (int) array_search('tickets', $taken, true)), self::UNDER_THE_TICKETS);
            $this->assertSame([], $early, 'taken before the tickets');
        }
        $this->assertSame(self::PATHS[$door] ?? null, array_slice(array_merge(...array_map(fn ($taken) => ['|', ...$taken], $transactions)), 1));
    }
}
