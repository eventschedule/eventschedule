<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** The dashboard's Review links open the event's form, so an event whose form refuses the person has none. */
class PendingReviewRowsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_an_event_this_person_cannot_edit_has_no_row(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $curator = $this->createRole($owner, 'curator');
        $stranger = $this->createRole($this->createOwner(), 'venue');
        $waiting = function (string $name, Role $by, array $links = []): Event {
            $event = $this->createEvent($by, ['name' => $name, 'creator_role_id' => $by->id, 'user_id' => $by->user_id, 'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s')]);
            foreach ($links as [$role, $answer]) {
                DB::table('event_role')->insert(['event_id' => $event->id, 'role_id' => $role->id, 'is_accepted' => $answer]);
            }
            DB::table('event_comments')->insert(['event_id' => $event->id, 'user_id' => User::factory()->create()->id, 'comment' => 'Hi', 'is_approved' => false]);

            return $event;
        };
        $waiting('Listed', $stranger, [[$curator, true]]);
        $waiting('Declined by the list', $stranger, [[$curator, false]]);
        $waiting('Declined by the venue', $stranger, [[$venue, false]]);
        $waiting('The list made it', $curator);
        $waiting('At the venue', $stranger, [[$venue, true]]);

        $rows = collect($this->actingAs($owner)->get(route('home'))->assertOk()->viewData('pendingActionItems'))->where('type', 'fan_content');

        $this->assertSame(['At the venue', 'The list made it'], $rows->map(fn ($row) => Str::before($row['subtitle'], ' · '))->sort()->values()->all());
        foreach ($rows as $row) {
            $this->get($row['url'])->assertOk();
        }
    }
}
