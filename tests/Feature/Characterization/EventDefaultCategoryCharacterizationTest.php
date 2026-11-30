<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The category a new event is filed under when nothing names one (docs/REFACTOR_PLAN.md S3.1,
 * EventRepo::resolveDefaultCategoryId(), which the event save, the importers and the calendar syncs
 * ask): the schedule's default, only while it is still one of the schedule's own categories.
 */
class EventDefaultCategoryCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function store(User $owner, Role $schedule, array $fields = []): Event
    {
        $name = 'Night '.uniqid();
        $this->actingAs($owner)->post(route('event.store', ['subdomain' => $schedule->subdomain]), $fields + [
            'name' => $name,
            'starts_at' => now()->addDays(5)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Event::where('name', $name)->firstOrFail();
    }

    public function test_a_new_event_takes_the_schedules_default_category(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue', ['default_category_id' => 3]);

        $this->assertSame(3, (int) $this->store($owner, $schedule)->category_id);
        $this->assertSame(5, (int) $this->store($owner, $schedule, ['category_id' => 5])->category_id, 'a named category wins');
    }

    public function test_a_default_the_schedule_no_longer_offers_is_not_used(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue', [
            'default_category_id' => 3,
            'event_categories' => [['id' => 1, 'name' => 'Only this one']],
        ]);

        $this->assertNull($this->store($owner, $schedule)->category_id);
    }

    public function test_no_default_files_it_under_nothing(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'venue');

        $this->assertNull($this->store($owner, $schedule)->category_id);
    }
}
