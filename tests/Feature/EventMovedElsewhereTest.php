<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventSeatingMap;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Concerns\ChangesDuringAWait;
use Tests\Feature\Concerns\SellsASeatedNight;
use Tests\TestCase;

/**
 * An event that a connected calendar or its feed moves while its tickets are being sold: every order,
 * the counts and the seating map go to the new date with it, whatever was stored while the move waited.
 */
class EventMovedElsewhereTest extends TestCase
{
    use ChangesDuringAWait;
    use RefreshDatabase;
    use SellsASeatedNight;

    private Carbon $to;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        $this->putTheNightOnSale();
        $this->to = Carbon::parse($this->event->starts_at, 'UTC')->addDay();
    }

    /** @return array<string, array{0: string}> */
    public static function movers(): array
    {
        return array_combine($doors = ['Google moves it', 'Outlook moves it', 'CalDAV moves it', 'its feed moves it'], array_map(fn ($door) => [$door], $doors));
    }

    #[DataProvider('movers')]
    public function test_an_order_made_while_the_move_waited_moves_with_it(string $door): void
    {
        $this->anOrder(['status' => 'paid']);
        $act = $this->movedFromElsewhere($door, $this->event->fresh(), $this->to);
        $this->whileWaitingFor('tickets', fn () => $this->createSale($this->event, $this->role, ['email' => 'holder@gmail.com'], $this->pass)
            && $this->createSale($this->event, $this->role, ['email' => 'late@gmail.com'], $this->stalls));

        $act();

        $this->assertTrue($this->changed);
        $this->assertAllOnTheNewDate(3);
    }

    /** Its map was looked for on the date the calendar had read, and stayed behind on the one the form had given it. */
    #[DataProvider('movers')]
    public function test_a_move_that_waited_for_another_move_is_the_last_word(string $door): void
    {
        $this->anOrder(['status' => 'paid']);
        $act = $this->movedFromElsewhere($door, $this->event->fresh(), $this->to);
        $this->whileWaitingFor('tickets', function () {
            Event::find($this->event->id)->forceFill(['starts_at' => $this->to->copy()->addDays(5)->format('Y-m-d H:i:s'), 'short_description' => 'Written in the form'])->save();
        });

        $act();

        $this->assertTrue($this->changed);
        $this->assertSame('Written in the form', $this->event->fresh()->short_description);
        $this->assertAllOnTheNewDate(1);
    }

    /** Deleted meanwhile: there is nothing left to move, and nothing to report. */
    #[TestWith(['Google moves it'])]
    #[TestWith(['Outlook moves it'])]
    #[TestWith(['CalDAV moves it'])]
    public function test_an_event_deleted_while_the_move_waited_is_left_alone(string $door): void
    {
        $act = $this->movedFromElsewhere($door, $this->event->fresh(), $this->to);
        $this->whileWaitingFor('tickets', fn () => Event::whereKey($this->event->id)->delete());

        $act();

        $this->assertTrue($this->changed);
        $this->assertNull($this->event->fresh());
    }

    private function assertAllOnTheNewDate(int $orders): void
    {
        $event = $this->event->fresh();
        $date = $event->saleEventDateFromStartsAt();
        $held = fn ($ticket) => (int) Sale::where('event_id', $event->id)->join('sale_tickets', 'sales.id', '=', 'sale_tickets.sale_id')->where('ticket_id', $ticket->id)->sum('quantity');

        $this->assertSame($this->to->format('Y-m-d H:i:s'), $event->starts_at);
        $this->assertSame(array_fill(0, $orders, $date), Sale::where('event_id', $event->id)->pluck('event_date')->all());
        $this->assertSame([$date => $held($this->stalls)], json_decode($this->stalls->fresh()->sold, true));
        $this->assertSame([$date], EventSeatingMap::where('event_id', $event->id)->pluck('event_date')->map(fn ($day) => Carbon::parse($day)->format('Y-m-d'))->all());
    }
}
