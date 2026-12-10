<?php

namespace Tests\Feature\Characterization;

use App\Models\SeatingPlan;
use App\Models\SeatingSeat;
use App\Models\SeatingSection;
use App\Models\SeatingTable;
use App\Services\Seating\SeatingStructureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins how the seating designer's save writes a section's tables and seats
 * (SeatingStructureService::save()), ahead of that becoming a step of its own: every field of a
 * table and a seat with its clamps and defaults, a seat finding its table by the id the client sent,
 * each in the section it was posted under, and a second save updating the rows it names rather than
 * adding more. SeatingDesignerTest holds the rest of the designer.
 */
class SeatingTablesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function plan(): SeatingPlan
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        return SeatingPlan::create(['role_id' => $role->id, 'name' => 'Main House']);
    }

    private function save(SeatingPlan $plan, array $sections): void
    {
        app(SeatingStructureService::class)->save($plan, ['levels' => [[
            'id' => -1, 'name' => 'Ground', 'width' => 1200, 'height' => 800, 'sections' => $sections,
        ]]]);
    }

    private function sections(): array
    {
        return [
            [
                'id' => -2, 'name' => 'Stalls', 'kind' => 'seated', 'band' => 'Stalls', 'x' => 0, 'y' => 0, 'rotation' => 0,
                'tables' => [],
                'seats' => [
                    ['id' => -10, 'row_label' => 'AAAAAAAAAAAAA', 'row_position' => 3, 'seat_label' => '7', 'x' => 26, 'y' => -40, 'kind' => 'wheelchair', 'aisle_after' => true, 'position' => 4],
                    ['id' => -11, 'row_label' => 'A', 'row_position' => 70000, 'seat_label' => '8', 'x' => 99999, 'kind' => 'throne'],
                ],
            ],
            [
                'id' => -3, 'name' => 'Cabaret', 'kind' => 'table', 'band' => 'Cabaret', 'x' => 0, 'y' => 0, 'rotation' => 0,
                'tables' => [
                    ['id' => -50, 'label' => str_repeat('T', 60), 'shape' => 'rect', 'booking_mode' => 'whole', 'seat_count' => 100, 'x' => 100, 'y' => 120, 'rotation' => 45, 'width' => 110, 'height' => 80],
                    ['id' => -51, 'label' => '', 'shape' => 'oval', 'booking_mode' => 'nonsense', 'seat_count' => 4],
                    ['id' => -52, 'label' => 'E', 'booking_mode' => 'either'],
                ],
                'seats' => [
                    ['id' => -60, 'table_id' => -50, 'seat_label' => '1', 'kind' => 'companion'],
                    ['id' => -61, 'table_id' => -51, 'seat_label' => '2', 'kind' => 'restricted_view'],
                    ['id' => -62, 'table_id' => -99, 'seat_label' => '3'],
                ],
            ],
        ];
    }

    private function snapshot(SeatingPlan $plan): array
    {
        $sections = SeatingSection::where('seating_plan_id', $plan->id)->where('is_deleted', false)->pluck('name', 'id');
        $tables = SeatingTable::whereIn('seating_section_id', $sections->keys())->orderBy('id')->get();
        $labels = $tables->pluck('label', 'id');

        return [
            'tables' => $tables->map(fn ($t) => [
                $sections[$t->seating_section_id], $t->label, $t->shape, (int) $t->seat_count, $t->booking_mode,
                (int) $t->x, (int) $t->y, (int) $t->rotation, (int) $t->width, (int) $t->height,
            ])->all(),
            'seats' => SeatingSeat::where('seating_plan_id', $plan->id)->orderBy('id')->get()->map(fn ($s) => [
                $sections[$s->seating_section_id], $s->seating_table_id ? $labels[$s->seating_table_id] : null,
                $s->row_label, (int) $s->row_position, $s->seat_label, (int) $s->x, (int) $s->y, $s->kind, (bool) $s->aisle_after, (int) $s->position,
            ])->all(),
        ];
    }

    public function test_every_field_of_a_table_and_a_seat(): void
    {
        $plan = $this->plan();

        $this->save($plan, $this->sections());

        $this->assertSame([
            'tables' => [
                ['Cabaret', str_repeat('T', 50), 'rect', 64, 'whole', 100, 120, 45, 110, 80],
                ['Cabaret', '?', 'round', 4, 'seat', 0, 0, 0, 120, 120],
                ['Cabaret', 'E', 'round', 0, 'either', 0, 0, 0, 120, 120],
            ],
            'seats' => [
                ['Stalls', null, 'AAAAAAAAAA', 3, '7', 26, -40, 'wheelchair', true, 4],
                ['Stalls', null, 'A', 65535, '8', 20000, 0, 'standard', false, 1],
                ['Cabaret', str_repeat('T', 50), null, 0, '1', 0, 0, 'companion', false, 0],
                ['Cabaret', '?', null, 0, '2', 0, 0, 'restricted_view', false, 1],
                ['Cabaret', null, null, 0, '3', 0, 0, 'standard', false, 2],
            ],
        ], $this->snapshot($plan));
    }

    public function test_a_second_save_updates_the_rows_it_names(): void
    {
        $plan = $this->plan();
        $this->save($plan, $this->sections());
        $structure = app(SeatingStructureService::class)->toArray($plan->fresh());
        $before = $this->snapshot($plan);
        $ids = [SeatingTable::orderBy('id')->pluck('id')->all(), SeatingSeat::orderBy('id')->pluck('id')->all()];

        app(SeatingStructureService::class)->save($plan->fresh(), ['levels' => $structure['levels']]);

        $this->assertSame($before, $this->snapshot($plan));
        $this->assertSame($ids, [SeatingTable::orderBy('id')->pluck('id')->all(), SeatingSeat::orderBy('id')->pluck('id')->all()], 'the same rows, not new ones');
    }
}
