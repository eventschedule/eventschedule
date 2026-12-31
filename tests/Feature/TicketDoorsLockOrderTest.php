<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\SellsASeatedNight;
use Tests\TestCase;

/**
 * The one order in which rows are taken while an event is being sold, and every path that takes them.
 *
 * Two that take the same rows in two orders each hold what the other waits for, and the database ends
 * one of the two: a buyer's order, a cancel or a scan. Each path is run once and what it locks is
 * written down as it asks for it, the first time it asks for a row of each table. A new path that
 * changes stock, orders or seats is added to SellsASeatedNight::doors() and to the list here.
 *
 * What this does not see, and a second try answers for (TicketDoorsTryAgainTest): the order of two rows
 * of one table, where each statement sorts its own; an order of several events, whose second event comes
 * after the first one's lines and seats; and a payment for a part, which takes its plan before the order
 * where a cancelled order takes the plan after itself.
 */
class TicketDoorsLockOrderTest extends TestCase
{
    use RefreshDatabase;
    use SellsASeatedNight;

    /** The orders that were there already, every ticket of the event, the event, the orders' lines, the seats, the version of their map. */
    private const ORDER = ['sales', 'tickets', 'events', 'sale_tickets', 'seating_seats', 'event_seating_maps'];

    /** A code belongs to the event and a gift card to its schedule: taken only by whoever holds the tickets already. */
    private const UNDER_THE_TICKETS = ['promo_codes', 'gift_cards'];

    /** What each path takes, in the order it asks. Rows a path has written itself are nobody else's yet, and are not in it. */
    private const PATHS = [
        'an order' => ['tickets', 'events', 'gift_cards', 'promo_codes', 'seating_seats', 'event_seating_maps'],
        'an order across two events' => ['tickets', 'events', 'gift_cards'],
        'an order by API' => ['tickets', 'events', 'seating_seats', 'event_seating_maps'],
        'a registration' => ['events'],
        'an import' => ['tickets', 'events', 'seating_seats', 'event_seating_maps'],
        'a pass booked' => ['sales', 'tickets', 'events', 'sale_tickets', 'seating_seats', 'event_seating_maps'],
        'a pass booking given back' => ['tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps'],
        'a pass scanned' => ['sales', 'sale_tickets'],
        'a ticket scanned' => ['sales', 'sale_tickets', 'seating_seats'],
        'the buyer backs out' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'the payment page is left' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'time runs out' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'a registration cancelled' => ['sales', 'events'],
        'an order across two events cancelled' => ['sales', 'tickets', 'sale_tickets', 'gift_cards'],
        'marked paid' => ['sales'],
        'cancelled' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'refunded' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'deleted' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'approved' => ['sales'],
        'a mismatch refunded' => ['sales', 'tickets', 'sale_tickets', 'seating_seats', 'event_seating_maps', 'promo_codes', 'gift_cards'],
        'a payment' => ['sales'],
        'a payment that does not match' => ['sales'],
        'a part paid' => ['sales'],
        'a part paid, the sale paid before' => [],
        'a plan cancelled' => [],
        'an invoice paid' => ['sales', 'tickets'],
        'a gift card paid' => ['gift_cards'],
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
    ];

    /** @return list<string> */
    private function taken(\Closure $act): array
    {
        $taken = [];
        $own = [];
        $watching = true;
        $parents = $this->parents();
        DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$taken, &$own, &$watching, $parents) {
            // RefreshDatabase's own transaction is level 1.
            if (! $watching || DB::transactionLevel() < 2) {
                return;
            }

            if (preg_match('/^insert (?:ignore )?into `(\w+)`/', $sql, $match)) {
                $own[] = $match[1];
                $tables = [];
            } elseif (preg_match('/^(?:update|delete from) `(\w+)`/', $sql, $match) || preg_match('/ (?:from|straight_join) `(\w+)`.*(?:for update|for share|lock in share mode)$/s', $sql, $match)) {
                $tables = [$match[1]];
            } else {
                return;
            }

            // A row that names another one holds it too, through its foreign key.
            foreach ([...$tables, ...$this->named($match[1], $sql, $bindings, $parents)] as $table) {
                if (in_array($table, [...self::ORDER, ...self::UNDER_THE_TICKETS], true) && ! in_array($table, [...$taken, ...$own], true)) {
                    $taken[] = $table;
                }
            }
        });

        try {
            $act();
        } finally {
            $watching = false;
        }

        return $taken;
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

    /** @return list<string> the tables of the rows that what is written names */
    private function named(string $table, string $sql, array $bindings, array $parents): array
    {
        if (preg_match('/^insert [^(]*\(([^)]*)\) values/', $sql, $match)) {
            $columns = explode(',', $match[1]);
        } elseif (preg_match('/^update `\w+` set (.*?) where /s', $sql, $match)) {
            $columns = array_filter(explode(', ', $match[1]), fn (string $set) => str_ends_with($set, '?'));
        } else {
            return [];
        }

        $columns = array_map(fn (string $column) => preg_replace('/^\W*(\w+).*$/s', '$1', $column), array_values($columns));
        $named = array_filter($columns, fn (string $column, int $i) => ($bindings[$i] ?? null) !== null, ARRAY_FILTER_USE_BOTH);

        return array_values(array_intersect_key($parents[$table] ?? [], array_flip($named)));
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
        Http::fake();
        Mail::fake();
        Queue::fake();

        $taken = $this->taken($act);

        $this->assertSame(array_values(array_intersect(self::ORDER, $taken)), array_values(array_diff($taken, self::UNDER_THE_TICKETS)), 'in another order than everybody else');
        $early = array_intersect(array_slice($taken, 0, (int) array_search('tickets', $taken, true)), self::UNDER_THE_TICKETS);
        $this->assertSame([], $early, 'taken before the tickets');
        $this->assertSame(self::PATHS[$door] ?? null, $taken);
    }
}
