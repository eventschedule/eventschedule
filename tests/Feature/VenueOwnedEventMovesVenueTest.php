<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event a VENUE created can be moved to another venue. The save keeps the creating schedule's
 * own row (SyncListings: its team reaches the event through it), so after the move the event is on
 * two venues, and the one it is AT is the one that is not merely its owner. Before, the first of
 * the two was taken: the form showed the old venue, and its next save, or an API update carrying
 * the venue over, put the event back there. Found by the v1.0.150 update rehearsal; it predates
 * the refactor.
 */
class VenueOwnedEventMovesVenueTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $harbor;

    private Role $garden;

    private Role $band;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);

        $this->owner = $this->createOwner();
        $this->harbor = $this->createRole($this->owner, 'venue', ['name' => 'Harbor']);
        $this->garden = $this->createRole($this->owner, 'venue', ['name' => 'Garden']);
        $this->band = $this->createRole($this->owner, 'talent', ['name' => 'Band']);
        $this->event = $this->createEvent($this->harbor, ['creator_role_id' => $this->harbor->id, 'starts_at' => now()->addDays(10)]);
        $this->event->roles()->attach($this->band->id, ['is_accepted' => true]);
    }

    private function saveFrom(Role $page, Role $venue): void
    {
        $this->actingAs($this->owner)->put(route('event.update', ['subdomain' => $page->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]), [
            'name' => 'Moved',
            'starts_at' => now()->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2, 'schedule_type' => 'one_time',
            'venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => 1,
            'members' => [UrlUtils::encodeId($this->band->id) => ['name' => 'Band']],
            'members_submitted' => 1,
        ])->assertSessionHasNoErrors();
    }

    public function test_the_event_is_at_the_venue_it_was_moved_to(): void
    {
        $this->saveFrom($this->band, $this->garden);

        $event = Event::find($this->event->id);
        $this->assertSame($this->garden->id, $event->venue?->id);
        $this->assertTrue(DB::table('event_role')->where('event_id', $event->id)->where('role_id', $this->harbor->id)->exists(), 'the owning venue keeps its row');
    }

    public function test_saving_again_with_the_venue_the_form_shows_keeps_the_move(): void
    {
        $this->saveFrom($this->band, $this->garden);
        $this->saveFrom($this->band, Event::find($this->event->id)->venue);

        $this->assertSame($this->garden->id, Event::find($this->event->id)->venue?->id);
    }

    public function test_an_api_update_that_carries_the_venue_over_keeps_the_move(): void
    {
        $this->saveFrom($this->band, $this->garden);

        $raw = 'testapikey_'.Str::random(24);
        $this->owner->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();
        $this->putJson('/api/events/'.UrlUtils::encodeId($this->event->id), ['name' => 'Renamed'], ['X-API-Key' => $raw])->assertOk();

        $this->assertSame($this->garden->id, Event::find($this->event->id)->venue?->id);
    }

    public function test_the_owning_venue_can_move_its_own_event_from_its_own_page(): void
    {
        $this->saveFrom($this->harbor, $this->garden);
        $this->saveFrom($this->harbor, Event::find($this->event->id)->venue);

        $this->assertSame($this->garden->id, Event::find($this->event->id)->venue?->id);
    }

    public function test_moving_it_back_leaves_one_venue(): void
    {
        $this->saveFrom($this->band, $this->garden);
        $this->saveFrom($this->band, $this->harbor);

        $event = Event::find($this->event->id);
        $this->assertSame($this->harbor->id, $event->venue?->id);
        $this->assertFalse(DB::table('event_role')->where('event_id', $event->id)->where('role_id', $this->garden->id)->exists());
    }
}
