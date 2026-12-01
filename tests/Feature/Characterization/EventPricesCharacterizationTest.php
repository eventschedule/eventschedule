<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\View\Events\EventPrices;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * What an event's prices say, called directly, where the planted breaks of the nets for moving
 * them out of the model found nothing holding them (REFACTOR_PLAN.md P-B). The price line, list
 * row, month and coupon tests hold the rest. Built in memory on a selfhosted install.
 */
class EventPricesCharacterizationTest extends TestCase
{
    private const NIGHT = '2026-07-10';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-07-01 12:00:00', 'UTC'));
        config(['app.hosted' => false]);
    }

    /** @param  array<int, array<string, mixed>>  $tickets */
    private function event(array $tickets, array $attributes = []): Event
    {
        $event = new Event;
        $event->forceFill($attributes + ['starts_at' => self::NIGHT.' 21:00:00', 'duration' => 2, 'tickets_enabled' => true, 'ticket_currency_code' => 'USD']);
        $event->setRelation('creatorRole', new Role(['timezone' => 'UTC']));
        $event->setRelation('roles', collect());
        $event->setRelation('tickets', collect(array_map(function ($attributes) use ($event) {
            $ticket = new Ticket;
            $ticket->forceFill($attributes + ['price' => 10, 'quantity' => 0, 'is_addon' => false, 'is_pass' => false]);
            $ticket->setRelation('event', $event);

            return $ticket;
        }, $tickets)));

        return $event;
    }

    private function sold(int $count, string $date = self::NIGHT): string
    {
        return json_encode([$date => $count]);
    }

    private function low(Event $event, ?string $date = self::NIGHT): bool
    {
        return (new EventPrices($event))->ticketPriceSummary($date)['low'];
    }

    public function test_the_price_line_is_of_the_ways_in(): void
    {
        $this->assertNull((new EventPrices($this->event([[]], ['tickets_enabled' => false])))->ticketPriceSummary(self::NIGHT));

        $summary = (new EventPrices($this->event([['price' => 25], ['price' => 0, 'is_addon' => true]])))->ticketPriceSummary(self::NIGHT);
        $this->assertSame(['free' => false, 'min' => 25.0, 'max' => 25.0, 'from' => false, 'says' => 'price', 'currency' => 'USD', 'low' => false], $summary, 'an add-on is no way in');
    }

    public function test_few_left_is_a_tenth_of_the_house_between_two_and_ten(): void
    {
        $this->assertTrue($this->low($this->event([['quantity' => 100, 'sold' => $this->sold(90)]])));
        $this->assertFalse($this->low($this->event([['quantity' => 100, 'sold' => $this->sold(89)]])));
        $this->assertFalse($this->low($this->event([['quantity' => 200, 'sold' => $this->sold(189)]])), 'never more than ten');
        $this->assertTrue($this->low($this->event([['quantity' => 10, 'sold' => $this->sold(8)]])), 'never fewer than two');
        $this->assertFalse($this->low($this->event([['quantity' => 50, 'sold' => $this->sold(44)]])), 'a tenth of fifty is five');
        $this->assertTrue($this->low($this->event([['quantity' => 50, 'sold' => $this->sold(45)]])));
        $this->assertFalse($this->low($this->event([['quantity' => 100, 'sold' => $this->sold(90)]]), '2026-07-11'), 'the night asked about');

        // Nothing on sale can be bought: the house has room, but that is not "few left".
        $this->assertFalse($this->low($this->event([
            ['quantity' => 50, 'sold' => $this->sold(50)],
            ['quantity' => 50, 'sold' => $this->sold(45), 'sales_end_at' => '2026-06-30 12:00:00'],
        ])));
    }

    public function test_one_rule_words_a_price_line(): void
    {
        $this->assertSame('free', EventPrices::priceWording(0, 0));
        $this->assertSame('free_range', EventPrices::priceWording(0, 280));
        $this->assertSame('from', EventPrices::priceWording(250, 280));
        $this->assertSame('price', EventPrices::priceWording(250, 250));

        $this->assertNull(EventPrices::priceText('free', 0, 0, 'USD', true));
        $this->assertSame('Free - $280', EventPrices::priceText('free_range', 0, 280, 'USD', true));
        $this->assertSame('$250 - $280', EventPrices::priceText('from', 250, 280, 'USD', true));
        $this->assertSame('From $250', EventPrices::priceText('from', 250, 280, 'USD', false));
        $this->assertSame('$250', EventPrices::priceText('price', 250, 280, 'USD', true));

        app()->setLocale('he');
        $this->assertStringContainsString("\u{2068}$280\u{2069}", EventPrices::priceText('free_range', 0, 280, 'USD', true), 'each amount isolated right to left');
        $this->assertStringNotContainsString("\u{2068}", EventPrices::priceText('from', 250, 280, 'USD', false), 'the chip\'s single amount is not');
    }

    /** @return array<string, mixed> */
    private function card(array $tickets, array $attributes = []): array
    {
        return (new EventPrices($this->event($tickets, $attributes)))->cardTicketFields();
    }

    public function test_a_card_says_nothing_where_the_answer_needs_the_page(): void
    {
        $none = Event::NO_CARD_TICKET_FIELDS;

        $this->assertSame($none, $this->card([[]], ['tickets_enabled' => false]));
        $this->assertSame($none, $this->card([[]], ['is_cancelled' => true]));
        $this->assertSame($none, $this->card([[]], ['event_password' => 'secret']));
        $this->assertSame($none, $this->card([[]], ['seating_plan_id' => 1]));
        $this->assertSame($none, $this->card([[], ['is_pass' => true]]));
        $this->assertSame($none, $this->card([['is_addon' => true]]), 'add-ons only');
        $this->assertSame($none, $this->card([['sales_end_at' => '2026-06-30 12:00:00']]), 'nothing on sale');
        $this->assertSame($none, $this->card([[]], ['starts_at' => '2026-06-30 21:00:00']), 'over');
        $this->assertSame($none, $this->card([['quantity' => 2, 'sold' => $this->sold(2)], ['sales_start_at' => '2026-07-05 12:00:00']]), 'more to come: not sold out');
    }

    public function test_a_card_says_the_price_and_sold_out_or_few_left(): void
    {
        $fields = fn (array $values) => array_merge(['ticket_free' => false, 'ticket_from' => null, 'sold_out_dates' => [], 'low_stock_dates' => [], 'sells_after_start' => false, 'zone' => 'UTC'], $values);

        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => '$10']), $this->card([[]]));
        $this->assertSame($fields(['ticket_free' => true, 'ticket_from' => null]), $this->card([['price' => 0]]));
        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => 'Free - $280']), $this->card([['price' => 0], ['price' => 280]]));
        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => 'From $10']), $this->card([['price' => 10], ['price' => 20]]));
        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => '$20']), $this->card([['price' => 10, 'quantity' => 2, 'sold' => $this->sold(2)], ['price' => 20]]), 'the price somebody can still pay');
        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => '$10', 'sold_out_dates' => [self::NIGHT]]), $this->card([['quantity' => 2, 'sold' => $this->sold(2)]]));
        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => '$10', 'low_stock_dates' => [self::NIGHT]]), $this->card([['quantity' => 100, 'sold' => $this->sold(95)]]));
        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => '$10']), $this->card([['quantity' => 0, 'sold' => $this->sold(95)]]), 'unlimited');
        $this->assertSame($fields(['ticket_free' => false, 'ticket_from' => '$10', 'sells_after_start' => true]), $this->card([[]], ['sell_after_start' => true]));
    }

    public function test_a_card_counts_the_house_and_the_plan(): void
    {
        $none = Event::NO_CARD_TICKET_FIELDS;

        $this->assertSame($none, $this->card([[]], ['is_cancelled' => true, 'days_of_week' => '1111111', 'starts_at' => '2026-06-01 21:00:00']), 'a cancelled series');
        $this->assertSame($none, $this->card([['sales_end_at' => '2026-06-30 12:00:00']], ['show_unavailable_tickets' => true]), 'shown, but nothing on sale');

        $combined = $this->card([['quantity' => 10, 'sold' => $this->sold(6)], ['quantity' => 10, 'sold' => $this->sold(4)]], ['total_tickets_mode' => 'combined']);
        $this->assertSame([self::NIGHT], $combined['sold_out_dates'], 'the shared house is full though each type has some left');

        $this->assertSame([], $this->card([['quantity' => 20, 'sold' => $this->sold(17)]])['low_stock_dates'], 'a tenth of twenty is two');
        $this->assertSame([self::NIGHT], $this->card([['quantity' => 20, 'sold' => $this->sold(18)]])['low_stock_dates']);
        $this->assertSame([], $this->card([['quantity' => 2]])['low_stock_dates'], 'nothing sold is not running out');

        config(['app.hosted' => true]);
        $free = $this->card([['price' => 0], ['price' => 20]]);
        $this->assertTrue($free['ticket_free'], 'a free plan sells only its free row');
        $this->assertNull($free['ticket_from']);
    }

    public function test_a_series_card_is_judged_by_day_from_today(): void
    {
        $sold = json_encode(['2026-06-30' => 2, '2026-07-02' => 2, '2026-07-03' => 1, 'pass' => 9]);
        $series = $this->card([['quantity' => 2, 'sold' => $sold]], ['starts_at' => '2026-06-01 21:00:00', 'days_of_week' => '1111111']);

        $this->assertSame(['2026-07-02'], $series['sold_out_dates']);
        $this->assertSame(['2026-07-03'], $series['low_stock_dates']);

        $many = [];
        for ($day = 0; $day < 130; $day++) {
            $many[Carbon::parse('2026-07-02')->addDays($day)->format('Y-m-d')] = 2;
        }
        $long = $this->card([['quantity' => 2, 'sold' => json_encode($many)]], ['starts_at' => '2026-06-01 21:00:00', 'days_of_week' => '1111111']);
        $this->assertCount(120, $long['sold_out_dates'], 'at most 120 days');
    }
}
