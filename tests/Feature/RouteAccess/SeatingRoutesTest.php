<?php

namespace Tests\Feature\RouteAccess;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\EventSeatingMap;
use App\Models\Role;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Services\Seating\SeatingMapService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\RouteAccess\World;

/** A venue's seating plans, one night's copy of one, and the box office that sees who sits where. */
class SeatingRoutesTest extends RouteAccessTestCase
{
    protected function furnish(World $world): void
    {
        $world->plan = $plan = SeatingPlan::create(['role_id' => $world->role->id, 'name' => $world->secret('plan')]);
        $level = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground']);
        $section = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $level->id, 'name' => 'Stalls', 'band' => 'Stalls', 'kind' => 'seated']);
        for ($n = 1; $n <= 4; $n++) {
            SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n]);
        }

        // A night with a seat sold and a seat held back, and one nobody has bought for yet.
        $world->show = $this->seated($world->role, $plan, $world->secret('show'));
        $world->quiet = $this->seated($world->role, $plan, $world->secret('quiet'));
        $world->map = app(SeatingMapService::class)->materialize($world->show);
        app(SeatingMapService::class)->materialize($world->quiet);
        $world->seats = SeatingSeat::where('event_seating_map_id', $world->map->id)->orderBy('position')->pluck('id')->all();
        $ticket = $world->show->tickets()->first();
        $world->sitting = $this->createSale($world->show, $world->role, ['name' => $world->secret('sitter'), 'email' => $world->secret('sitter').'@people.dev', 'payment_method' => 'cash'], $ticket);
        SeatingSeat::whereKey($world->seats[0])->update(['status' => 'sold', 'sale_id' => $world->sitting->id, 'sale_ticket_id' => $world->sitting->saleTickets()->first()->id]);
        SeatingSeat::whereKey($world->seats[1])->update(['status' => 'held', 'hold_kind' => 'house', 'hold_note' => $world->secret('note')]);
    }

    private function seated(Role $role, SeatingPlan $plan, string $name): Event
    {
        $request = Request::create('/', 'POST', [
            'name' => $name, 'starts_at' => now()->addMonths(6)->setTime(19, 30)->format('Y-m-d H:i:s'),
            'tickets_enabled' => 1, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'seating_plan_id' => $plan->id,
            'tickets' => [['type' => 'Stalls', 'price' => 40, 'quantity' => 999, 'seating_band' => 'Stalls']],
        ]);
        $request->setUserResolver(fn () => $role->user);

        return app(SaveEvent::class)->handle(SaveEventInput::fromRequest($role, $request))->event->fresh();
    }

    /** A drawing that keeps nothing of the one before it. */
    private static function drawing(): array
    {
        return ['levels' => [['id' => -1, 'name' => 'Ground', 'width' => 1200, 'height' => 800, 'sections' => [[
            'id' => -2, 'name' => 'Balcony', 'color' => '#4E81FA', 'kind' => 'seated', 'band' => 'Stalls', 'capacity' => null, 'accessibility_only' => false,
            'x' => 0, 'y' => 0, 'rotation' => 0, 'tables' => [], 'seats' => [[
                'id' => -3, 'table_id' => null, 'row_label' => 'B', 'row_position' => 1, 'seat_label' => '1', 'x' => 26, 'y' => 0, 'kind' => 'standard', 'aisle_after' => false,
            ]],
        ]]]]];
    }

    public static function asks(): array
    {
        $plan = fn (array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('plan')]] + $more;
        $night = fn (string $event, array $more = []) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash($event)]] + $more;
        // The box office, with the seats of another organizer's night.
        $seats = fn (callable $with) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('show')], 'with' => $with($its->seats), 'json' => true];

        return [
            'POST /{subdomain}/seating' => fn (World $at) => ['to' => ['subdomain' => $at->sub()], 'with' => ['name' => 'New room']],
            'PUT /{subdomain}/seating/{hash}' => $plan(['with' => ['name' => 'Another name']]),
            'DELETE /{subdomain}/seating/{hash}' => $plan(),
            'POST /{subdomain}/seating/{hash}/duplicate' => $plan(),
            'PUT /{subdomain}/seating/{hash}/structure' => $plan(['with' => self::drawing(), 'json' => true]),
            'PUT /{subdomain}/seating/occurrence/{hash}/structure' => $night('quiet', ['with' => self::drawing(), 'json' => true]),
            'POST /{subdomain}/seating/occurrence/{hash}/revert' => $night('quiet'),
            'POST /{subdomain}/seating/box-office/{hash}/block' => $seats(fn (array $ids) => ['seat_ids' => [$ids[2]], 'kind' => 'house', 'note' => 'Kept']),
            'POST /{subdomain}/seating/box-office/{hash}/unblock' => $seats(fn (array $ids) => ['seat_ids' => [$ids[1]]]),
            'POST /{subdomain}/seating/box-office/{hash}/release-seat' => $seats(fn (array $ids) => ['seat_ids' => [$ids[0]]]),
            'POST /{subdomain}/seating/box-office/{hash}/exchange' => $seats(fn (array $ids) => ['from_seat_id' => $ids[0], 'to_seat_id' => $ids[3]]),
            'POST /{subdomain}/seating/box-office/{hash}/book' => $seats(fn (array $ids) => ['seat_ids' => [$ids[3]], 'name' => 'Walk Up', 'status' => 'paid']),

            'GET /{subdomain}/seating/{hash}/design' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('plan')], 'gives' => $its->secret('plan')],
            'GET /{subdomain}/seating/{hash}/structure' => $plan(['gives' => 'Stalls']),
            'GET /{subdomain}/seating/occurrence/{hash}/design' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('show')], 'gives' => $its->secret('show')],
            'GET /{subdomain}/seating/occurrence/{hash}/structure' => $night('show', ['gives' => 'Stalls']),
            'GET /{subdomain}/seating/box-office/{hash}' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('show')], 'gives' => $its->secret('show')],
            'GET /{subdomain}/seating/box-office/{hash}/state' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('show')], 'gives' => [$its->secret('sitter'), $its->secret('note')]],
            'GET /{subdomain}/seating/box-office/{hash}/report' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('show')], 'gives' => [$its->secret('sitter'), $its->secret('note')]],
            'GET /{subdomain}/seating/box-office/{hash}/report.csv' => fn (World $at, World $its) => ['to' => ['subdomain' => $at->sub(), 'hash' => $its->hash('show')], 'gives' => [$its->secret('sitter'), $its->secret('note')]],
        ];
    }

    /** The night is mine and the seats are another's: the address passes, the seats must not move. */
    public function test_nothing_of_another_venues_rooms_moves(): void
    {
        [$mine, $theirs] = [$this->venueWithANight('alder'), $this->venueWithANight('birch')];
        $before = SeatingSeat::whereIn('id', $theirs->seats)->orderBy('id')->get()->toArray();
        $ids = $theirs->seats;

        foreach ([
            'block' => ['seat_ids' => [$ids[2]], 'kind' => 'house'],
            'unblock' => ['seat_ids' => [$ids[1]]],
            'release-seat' => ['seat_ids' => [$ids[0]]],
            'exchange' => ['from_seat_id' => $ids[0], 'to_seat_id' => $ids[3]],
            'book' => ['seat_ids' => [$ids[3]], 'name' => 'Walk Up', 'status' => 'paid'],
        ] as $what => $with) {
            $this->actingAs($mine->owner)->postJson("/{$mine->sub()}/seating/box-office/{$mine->hash('show')}/{$what}", $with);
            $this->assertSame($before, SeatingSeat::whereIn('id', $ids)->orderBy('id')->get()->toArray(), $what);
        }
        $this->assertSame(1, EventSeatingMap::where('event_id', $theirs->show->id)->count());

        // Their drawing, ids and all, saved over mine: a level, a section or a seat of theirs is not moved to it.
        $all = fn (): array => array_map(fn (string $table) => DB::table($table)->where(fn ($q) => $q->where('seating_plan_id', $theirs->plan->id)->orWhere('event_seating_map_id', $theirs->map->id))->orderBy('id')->get()->toArray(), ['seating_levels', 'seating_sections', 'seating_seats']);
        $before = $all();
        $drawing = $this->actingAs($theirs->owner)->getJson("/{$theirs->sub()}/seating/{$theirs->hash('plan')}/structure")->assertOk()->json();
        $drawing['levels'][0]['name'] = 'Renamed';
        $this->actingAs($mine->owner)->putJson("/{$mine->sub()}/seating/{$mine->hash('plan')}/structure", ['levels' => $drawing['levels']]);
        $this->assertEquals($before, $all());
    }

    private function venueWithANight(string $name): World
    {
        $world = new World($name);
        $world->owner = $this->createOwner();
        $world->role = $this->createRole($world->owner, 'venue', ['subdomain' => $name.'venue']);
        $this->furnish($world);

        return $world;
    }
}
