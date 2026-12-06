<?php

namespace Tests\Feature\Characterization;

use App\Actions\Events\SaveEvent;
use App\Actions\Events\SaveEventInput;
use App\Models\Event;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SeatingDecoration;
use App\Models\SeatingLevel;
use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Services\Seating\BoxOfficeSeatingService;
use App\Services\Seating\SeatingMapService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The box office's printed sheet and its CSV (BoxOfficeController::report() and reportCsv(), both
 * built on reportData()), every value the sheet is handed, pinned before those reads become a
 * view-model (docs/REFACTOR_PLAN.md, lane 14j): the counts, a row per seat with who holds it and
 * what they bought, each level's drawn seats and decorations with its frame, the sections, and how
 * full each section is, over a plan with two levels, a rotated section, a section whose seats carry
 * no coordinates, a removed section and a level that holds only a stage.
 *
 * Planted but invisible: sorting a section's rows, because its seats arrive in row order; and
 * reading only the live sections' seats, because each section then takes only its own.
 *
 * A golden master: the record is compared with golden/box_office_report.json, and
 * L14J_GOLDEN_WRITE=1 writes it afresh; do that only for a change meant to change the sheet, and
 * read the diff.
 */
class BoxOfficeReportCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 12:00:00');
    }

    private function seat(SeatingPlan $plan, SeatingSection $section, string $row, int $rowPos, string $label, int $pos, int $x, int $y): void
    {
        SeatingSeat::create(['seating_plan_id' => $plan->id, 'seating_section_id' => $section->id, 'row_label' => $row,
            'row_position' => $rowPos, 'seat_label' => $label, 'position' => $pos, 'x' => $x, 'y' => $y]);
    }

    private function plan(Role $role): SeatingPlan
    {
        $plan = SeatingPlan::create(['role_id' => $role->id, 'name' => 'Main House']);
        $balcony = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Balcony', 'position' => 1]);
        $ground = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Ground', 'position' => 0]);
        $stageOnly = SeatingLevel::create(['seating_plan_id' => $plan->id, 'name' => 'Roof', 'position' => 2]);

        $stalls = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $ground->id, 'name' => 'Stalls',
            'band' => 'Stalls', 'kind' => 'seated', 'position' => 1, 'x' => 100, 'y' => 50]);
        foreach ([[1, 'A', 30], [2, 'A', 0], [3, 'B', 15]] as [$n, $row, $x]) {
            $this->seat($plan, $stalls, $row, $row === 'A' ? 1 : 2, (string) $n, $n, $x, $row === 'A' ? 0 : 30);
        }
        $this->seat($plan, $stalls, 'B', 2, '4', 4, 45, 30);

        $side = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $ground->id, 'name' => 'Side',
            'band' => 'Stalls', 'kind' => 'seated', 'position' => 0, 'x' => 0, 'y' => 0, 'rotation' => 90]);
        $this->seat($plan, $side, 'S', 1, '1', 1, 10, 0);
        $this->seat($plan, $side, 'S', 1, '2', 2, 40, 0);

        // No coordinates at all: every seat on one point, which the sheet spreads out itself.
        $flat = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $balcony->id, 'name' => 'Circle',
            'band' => 'Stalls', 'kind' => 'seated', 'position' => 0, 'x' => 0, 'y' => 0]);
        foreach ([[2, 'B', 3], [1, 'A', 1], [1, 'A', 2], [2, 'B', 4]] as [$rowPos, $row, $n]) {
            $this->seat($plan, $flat, $row, $rowPos, (string) $n, $n, 0, 0);
        }

        $gone = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $ground->id, 'name' => 'Removed',
            'band' => 'Stalls', 'kind' => 'seated', 'position' => 2]);
        $this->seat($plan, $gone, 'Z', 1, '1', 1, 0, 0);

        // One seat a row, one above the other: one x, three y, which is not "no coordinates".
        $column = SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $ground->id, 'name' => 'Column',
            'band' => 'Stalls', 'kind' => 'seated', 'position' => 3, 'x' => 300, 'y' => 0]);
        foreach ([1, 2, 3] as $n) {
            $this->seat($plan, $column, 'C'.$n, $n, (string) $n, 1, 0, ($n - 1) * 40);
        }

        SeatingSection::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $ground->id, 'name' => 'Empty',
            'band' => 'Stalls', 'kind' => 'seated', 'position' => 4]);

        SeatingDecoration::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $ground->id, 'kind' => 'stage', 'label' => 'STAGE',
            'x' => 20, 'y' => -120, 'width' => 200, 'height' => 40, 'rotation' => 90, 'position' => 0]);
        SeatingDecoration::create(['seating_plan_id' => $plan->id, 'seating_level_id' => $stageOnly->id, 'kind' => 'stage', 'label' => 'ROOF',
            'x' => 0, 'y' => 0, 'width' => 50, 'height' => 20, 'rotation' => 0, 'position' => 0]);

        return $plan->fresh();
    }

    private function seatedEvent(Role $role, SeatingPlan $plan): Event
    {
        $request = Request::create('/', 'POST', [
            'name' => 'Seated Show',
            'starts_at' => now()->addMonths(6)->setTime(19, 30)->format('Y-m-d H:i:s'),
            'tickets_enabled' => 1, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD',
            'creator_role_id' => $role->id, 'seating_plan_id' => $plan->id,
            'tickets' => [['type' => 'Stalls', 'price' => 40, 'quantity' => 999, 'seating_band' => 'Stalls']],
        ]);
        $request->setUserResolver(fn () => $role->user);
        $event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($role, $request))->event->fresh();
        $event->roles()->updateExistingPivot($role->id, ['is_accepted' => true]);

        return $event->fresh();
    }

    private function hold(Role $role, Event $event, $seats): void
    {
        $this->postJson(route('seating.hold', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'date' => $event->saleEventDateFromStartsAt(),
            'seat_ids' => $seats->pluck('id')->all(),
        ])->assertOk();
    }

    private function buy(Role $role, Event $event, $seats, string $name, string $email): Sale
    {
        $this->hold($role, $event, $seats);
        $this->post(route('event.checkout', ['subdomain' => $role->subdomain]), [
            'event_id' => UrlUtils::encodeId($event->id),
            'event_date' => $event->saleEventDateFromStartsAt(),
            'name' => $name, 'email' => $email,
            'tickets' => [UrlUtils::encodeId($event->tickets->first()->id) => $seats->count()],
        ])->assertRedirect();

        return Sale::latest('id')->firstOrFail();
    }

    public function test_the_sheet_and_its_csv(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $event = $this->seatedEvent($role, $this->plan($role));
        $map = app(SeatingMapService::class)->materialize($event);
        $seat = fn (string $section, string $label) => SeatingSeat::where('event_seating_map_id', $map->id)
            ->whereHas('section', fn ($q) => $q->where('name', $section))->where('seat_label', $label)->get();
        $mapSection = fn (string $name) => SeatingSection::where('event_seating_map_id', $map->id)->where('name', $name)->firstOrFail();

        // The date's own copy of a section, removed after it was drawn: off the sheet, seats and all.
        $mapSection('Removed')->forceFill(['is_deleted' => true])->saveQuietly();
        // A section whose level is not one of this date's: drawn last, under no name.
        $mapSection('Column')->forceFill(['seating_level_id' => SeatingLevel::where('seating_plan_id', $event->seating_plan_id)->where('name', 'Ground')->value('id')])->saveQuietly();

        $this->buy($role, $event, $seat('Stalls', '1')->concat($seat('Stalls', '2')), 'zed Buyer', 'zed@gmail.com');
        $this->buy($role, $event, $seat('Circle', '1')->concat($seat('Circle', '2')), '=Amy', 'amy@gmail.com');
        SeatingSeat::whereKey($seat('Stalls', '2')->first()->id)->update(['checked_in_at' => now()]);
        app(BoxOfficeSeatingService::class)->block($map, $seat('Side', '1')->pluck('id')->all(), 'house', 'Producer hold');
        $this->buy($role, $event, $seat('Column', '1')->concat($seat('Column', '2')), 'Col Buyer', 'col@gmail.com');
        $this->hold($role, $event, $seat('Stalls', '3')->concat($seat('Stalls', '4')));
        // A held-back seat that still names a sale and an arrival (a seat released after its
        // holder scanned in): the sheet prints neither.
        SeatingSeat::whereKey($seat('Side', '1')->first()->id)->update(['sale_id' => Sale::where('email', 'zed@gmail.com')->value('id'), 'checked_in_at' => now()]);

        $record = [];
        $args = ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($event->id)];
        foreach (['all', 'taken', 'names', 'bogus'] as $view) {
            $response = $this->actingAs($owner)->get(route('box_office.report', $args + ['view' => $view]))->assertOk();
            $record['report '.$view] = [
                'view' => $response->viewData('view'),
                'counts' => $response->viewData('counts'),
                'rows' => $response->viewData('rows'),
                'levels' => $response->viewData('levels'),
                'sections' => $response->viewData('sections')->map(fn ($s) => [$s->name, $s->position, $s->seating_level_id !== null])->all(),
                'occupancy' => $response->viewData('occupancy'),
                'run' => $response->viewData('run'),
            ];
            $csv = $this->actingAs($owner)->get(route('box_office.report_csv', $args + ['view' => $view]))->assertOk();
            $record['csv '.$view] = [$csv->headers->get('Content-Disposition'), explode("\n", $csv->streamedContent())];
        }

        $path = __DIR__.'/golden/box_office_report.json';
        $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";
        $json = str_replace($role->subdomain, '{subdomain}', $json);
        if (getenv('L14J_GOLDEN_WRITE')) {
            file_put_contents($path, $json);
            $this->markTestIncomplete('wrote box_office_report.json');
        }
        $this->assertFileExists($path);
        $this->assertSame(file_get_contents($path), $json);
    }
}
