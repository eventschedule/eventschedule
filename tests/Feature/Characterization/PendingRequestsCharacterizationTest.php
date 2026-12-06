<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\Role;
use App\Services\Events\RequestNotifier;
use App\View\ScheduleAdmin\RequestsTab;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A request waiting on a schedule (its event_role row has no is_accepted) as each of the four
 * readers of it sees it (docs/REFACTOR_PLAN.md A6, the pending-request query): the Requests tab,
 * the request mail's count and its unannounced rows, and Accept all. Each answers for its own
 * schedule only, and never for a request already accepted or declined.
 */
class PendingRequestsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function request(Role $role, string $name, ?bool $accepted = null, ?string $createdAt = null): Event
    {
        $event = $this->createEvent($role, [
            'name' => $name,
            'creator_role_id' => $role->id,
            'is_guest_submission' => true,
            'starts_at' => Carbon::now('UTC')->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
        ]);
        DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->update(['is_accepted' => $accepted]);
        if ($createdAt) {
            DB::table('events')->where('id', $event->id)->update(['created_at' => $createdAt]);
        }

        return $event->fresh();
    }

    public function test_the_tab_lists_this_schedules_waiting_requests_newest_first_with_their_sales(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $other = $this->createRole($owner, 'venue');
        $older = $this->request($venue, 'Older', null, '2026-07-01 10:00:00');
        $newer = $this->request($venue, 'Newer', null, '2026-07-05 10:00:00');
        $this->request($venue, 'Accepted', true);
        $this->request($venue, 'Declined', false);
        $this->request($other, 'Elsewhere');

        $requests = app(RequestsTab::class)->load($venue)['requests'];

        $this->assertSame([$newer->id, $older->id], $requests->pluck('id')->all());
        $this->assertTrue($requests->first()->relationLoaded('sales'));
    }

    public function test_the_mail_counts_and_stamps_this_schedules_waiting_requests_only(): void
    {
        Notification::fake();
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue', ['accept_requests' => true, 'require_approval' => true]);
        $other = $this->createRole($owner, 'venue', ['accept_requests' => true, 'require_approval' => true]);
        $this->request($venue, 'First');
        $this->request($venue, 'Second');
        $this->request($venue, 'Answered', true);
        $this->request($other, 'Elsewhere');

        $this->assertTrue(app(RequestNotifier::class)->announce($venue));

        $this->assertSame(2, (int) $venue->fresh()->last_notified_request_count);
        $stamped = fn (Role $role, ?bool $accepted) => DB::table('event_role')->where('role_id', $role->id)
            ->when($accepted === null, fn ($q) => $q->whereNull('is_accepted'), fn ($q) => $q->where('is_accepted', $accepted))
            ->whereNotNull('request_notified_at')->count();
        $this->assertSame(2, $stamped($venue, null));
        $this->assertSame(0, $stamped($venue, true), 'an answered request is not one the mail tells of');
        $this->assertSame(0, $stamped($other, null), 'another schedule\'s request waits for its own mail');

        // Told of everything of its own, this schedule has nothing left to announce, whatever
        // another schedule still has waiting.
        $this->assertFalse(app(RequestNotifier::class)->hasUnannounced($venue));
        $this->assertTrue(app(RequestNotifier::class)->hasUnannounced($other));
    }

    public function test_accept_all_answers_this_schedules_requests_and_touches_no_other_schedules(): void
    {
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $mine = $this->request($venue, 'Mine');
        $declined = $this->request($venue, 'Declined', false);

        // Another schedule's request, which brought an ownerless venue with it.
        $other = $this->createRole($this->createOwner(), 'talent');
        $theirs = $this->request($other, 'Theirs');
        $place = new Role;
        $place->subdomain = 'pl'.Str::lower(Str::random(10));
        $place->type = 'venue';
        $place->name = 'Open Place';
        $place->save();
        $theirs->roles()->attach($place->id, ['is_accepted' => null]);

        $this->actingAs($owner)->post(route('event.accept_all', ['subdomain' => $venue->subdomain]))->assertRedirect();

        $pivot = fn (Event $event, Role $role) => DB::table('event_role')->where('event_id', $event->id)->where('role_id', $role->id)->value('is_accepted');
        $this->assertSame(1, (int) $pivot($mine, $venue));
        $this->assertSame(0, (int) $pivot($declined, $venue));
        $this->assertNull($pivot($theirs, $other));
        $this->assertNull($pivot($theirs, $place));
    }
}
