<?php

namespace Tests\Feature\Characterization;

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
use App\Services\Seating\SeatingStructureService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The seating designer's Save by its two doors, a plan and one date's own copy of it
 * (App\Actions\Seating\SaveSeatingDesign), and a plan's copy (DuplicateSeatingPlan). What a structure
 * keeps and refuses is SeatingDesignerTest's.
 */
class SeatingDesignSavesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    private SeatingPlan $plan;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = $this->createRole($this->createOwner(), 'venue');
        $this->plan = SeatingPlan::create(['role_id' => $this->role->id, 'name' => 'Bar', 'description' => 'Upstairs']);
        $level = SeatingLevel::create(['seating_plan_id' => $this->plan->id, 'name' => 'Floor']);
        $section = SeatingSection::create(['seating_plan_id' => $this->plan->id, 'seating_level_id' => $level->id, 'name' => 'Stools', 'band' => 'Stools', 'kind' => 'seated', 'position' => 0]);
        foreach (range(1, 3) as $n) {
            SeatingSeat::create(['seating_plan_id' => $this->plan->id, 'seating_section_id' => $section->id, 'row_label' => 'A', 'row_position' => 1, 'seat_label' => (string) $n, 'position' => $n, 'x' => $n * 26]);
        }
        $this->plan->refresh();
    }

    public static function owners(): array
    {
        return ['a plan' => ['plan'], 'one date' => ['date']];
    }

    private function owner(string $door): SeatingPlan|EventSeatingMap
    {
        if ($door === 'plan') {
            return $this->plan;
        }

        $request = Request::create('/', 'POST', [
            'name' => 'Comedy Night', 'starts_at' => now()->addMonth()->setTime(20, 0)->format('Y-m-d H:i:s'),
            'tickets_enabled' => 1, 'payment_method' => 'cash', 'ticket_currency_code' => 'USD', 'creator_role_id' => $this->role->id, 'seating_plan_id' => $this->plan->id,
            'tickets' => [['type' => 'Stools', 'price' => 10, 'quantity' => 999, 'seating_band' => 'Stools']],
        ]);
        $request->setUserResolver(fn () => $this->role->user);
        $this->event = app(SaveEvent::class)->handle(SaveEventInput::fromRequest($this->role, $request))->event->fresh();

        return app(SeatingMapService::class)->materialize($this->event, null)->fresh();
    }

    private function save(SeatingPlan|EventSeatingMap $owner, array $data): TestResponse
    {
        return $this->actingAs($this->role->user)->putJson($owner instanceof SeatingPlan
            ? route('seating.save_structure', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($owner->id)])
            : route('seating.occurrence_save', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($this->event->id), 'date' => $owner->event_date]), $data);
    }

    private function levels(SeatingPlan|EventSeatingMap $owner): array
    {
        return app(SeatingStructureService::class)->toArray($owner)['levels'];
    }

    #[DataProvider('owners')]
    public function test_a_save_keeps_the_drawing_the_rules_and_a_new_revision(string $door): void
    {
        $owner = $this->owner($door);
        $levels = $this->levels($owner);
        $levels[0]['name'] = 'Cellar';
        $revision = $owner->structureRevision();

        $response = $this->save($owner, ['levels' => $levels, 'revision' => $revision, 'name' => str_repeat('n', 300), 'orphan_rule_enabled' => false, 'orphan_rule_min_gap' => 9, 'orphan_rule_lift_pct' => -5])->assertOk();

        $owner = $owner->fresh();
        $response->assertExactJson(['levels' => $this->levels($owner), 'revision' => $revision + 1, 'rules' => ['orphan_rule_enabled' => false, 'orphan_rule_min_gap' => 4, 'orphan_rule_lift_pct' => 0]]);
        $this->assertSame('Cellar', $this->levels($owner)[0]['name']);
        $this->assertSame($revision + 1, $owner->structureRevision());
        $this->assertSame($door === 'plan' ? str_repeat('n', 255) : 'Bar', $this->plan->fresh()->name, "a date's copy has no name of its own");

        // Neither the rules nor a name sent: both stay.
        $name = $this->plan->fresh()->name;
        $this->save($owner, ['levels' => $levels, 'name' => ['x']])->assertOk()->assertJsonPath('rules.orphan_rule_min_gap', 4)->assertJsonPath('revision', $revision + 2);
        $this->assertSame($name, $this->plan->fresh()->name);
    }

    #[DataProvider('owners')]
    public function test_a_save_of_an_older_drawing_is_refused(string $door): void
    {
        $owner = $this->owner($door);
        $levels = $this->levels($owner);
        $owner->bumpStructureRevision();

        $this->save($owner, ['levels' => [], 'revision' => $owner->structureRevision() - 1])->assertStatus(409)->assertExactJson(['error' => __('messages.seating_stale_revision')]);

        $this->assertSame($levels, $this->levels($owner));

        // One that also drops a sold seat is told of the other save first: that is what to act on.
        $owner->seats()->first()->update(['status' => 'sold']);
        $this->save($owner, ['levels' => [], 'revision' => $owner->structureRevision() - 1])->assertStatus(409);
    }

    /** Until 2026-12-29 both saves were taken, and the first editor's work was gone with nothing said. */
    #[DataProvider('owners')]
    public function test_of_two_saves_at_once_the_second_is_refused_whole(string $door): void
    {
        $owner = $this->owner($door);
        $levels = $this->levels($owner);
        $rules = $owner->orphan_rule_min_gap;
        $raced = false;
        DB::listen(function ($query) use (&$raced, $owner) {
            if (! $raced && str_starts_with($query->sql, 'select * from `seating_levels`')) {
                $raced = true;
                DB::table($owner->getTable())->where('id', $owner->id)->increment($owner instanceof SeatingPlan ? 'revision' : 'version');
            }
        });

        $this->save($owner, ['levels' => [], 'revision' => $owner->structureRevision(), 'name' => 'Mine', 'orphan_rule_enabled' => true, 'orphan_rule_min_gap' => 3])
            ->assertStatus(409)->assertExactJson(['error' => __('messages.seating_stale_revision')]);

        $this->assertTrue($raced);
        $this->assertSame([$levels, 'Bar', $rules], [$this->levels($owner), $this->plan->fresh()->name, $owner->fresh()->orphan_rule_min_gap]);
    }

    /** Until 2026-12-29 a save with no drawing in it emptied the room, and one that is no list was a 500. */
    #[DataProvider('owners')]
    public function test_a_save_without_a_drawing_changes_nothing(string $door): void
    {
        $owner = $this->owner($door);
        $levels = $this->levels($owner);

        foreach ([[], ['levels' => null], ['levels' => 'none']] as $data) {
            $this->save($owner, $data + ['name' => 'Mine'])->assertStatus(422)->assertExactJson(['error' => __('messages.seating_save_failed')]);
        }
        $this->assertSame([$levels, 'Bar'], [$this->levels($owner), $this->plan->fresh()->name]);

        $this->save($owner, ['levels' => []])->assertOk();
        $this->assertSame([], $this->levels($owner), 'emptied on purpose');
    }

    /** Until 2026-12-29 the copy had the single-seat rule as a new plan has it. */
    public function test_a_copy_of_a_plan_is_that_plan(): void
    {
        $this->plan->update(['orphan_rule_enabled' => false, 'orphan_rule_min_gap' => 2, 'orphan_rule_lift_pct' => 40]);

        $response = $this->actingAs($this->role->user)->post(route('seating.duplicate', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($this->plan->id)]));

        $copy = SeatingPlan::latest('id')->first();
        $response->assertRedirect(route('seating.design', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($copy->id)]));
        $this->assertNotSame($this->plan->id, $copy->id);
        $this->assertSame([$this->role->id, __('messages.seating_copy_of', ['name' => 'Bar']), 'Upstairs', $this->plan->fresh()->orphanRuleDefaults()], [$copy->role_id, $copy->name, $copy->description, $copy->orphanRuleDefaults()]);
        $this->assertSame(['Floor', 'Stools', 3], [$this->levels($copy)[0]['name'], $this->levels($copy)[0]['sections'][0]['name'], count($this->levels($copy)[0]['sections'][0]['seats'])]);
    }
}
