<?php

namespace Tests\Feature;

use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A schedule that turned an event down keeps its answer when the event is saved again. The save's
 * accept loop answers for every schedule it is handed, and the form and an API read-modify-write
 * both hand back the venue the event is still on (is_accepted = 0 keeps the link), so a venue that
 * takes requests without approval was accepted again by a rename. Found by the pre-release review
 * of v1.0.150; it predates the refactor (EventRepo::saveEvent() did the same).
 */
class DeclinedScheduleKeepsItsAnswerTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function keyFor(User $owner): array
    {
        $raw = 'testapikey_'.Str::random(24);
        $owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $owner->api_key_hash = Hash::make($raw);
        $owner->save();

        return ['X-API-Key' => $raw];
    }

    public function test_form_save_does_not_reaccept_a_venue_that_declined(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $theirs = $this->createRole($this->createOwner(), 'venue', ['name' => 'Their Hall', 'accept_requests' => true, 'require_approval' => false]);
        $this->followRole($owner, $theirs);
        $event = $this->createEvent($talent, ['creator_role_id' => $talent->id, 'starts_at' => now()->addDays(10)]);
        $event->roles()->attach($theirs->id, ['is_accepted' => false]);

        $this->actingAs($owner)->put(route('event.update', ['subdomain' => $talent->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), [
            'name' => 'Renamed on the form',
            'starts_at' => now()->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2, 'schedule_type' => 'one_time',
            'venue_id' => UrlUtils::encodeId($theirs->id), 'venue_submitted' => 1,
            'members_submitted' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Renamed on the form', $event->fresh()->name);
        $this->assertSame(0, (int) DB::table('event_role')->where('event_id', $event->id)->where('role_id', $theirs->id)->value('is_accepted'), 'the venue that said no was accepted again by a form save');
    }

    public function test_api_read_modify_write_does_not_reaccept_a_venue_that_declined(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $theirs = $this->createRole($this->createOwner(), 'venue', ['name' => 'Their Hall', 'accept_requests' => true, 'require_approval' => false]);
        $this->followRole($owner, $theirs);
        $event = $this->createEvent($talent, ['creator_role_id' => $talent->id]);
        $event->roles()->attach($theirs->id, ['is_accepted' => false]);
        $headers = $this->keyFor($owner);
        $url = '/api/events/'.UrlUtils::encodeId($event->id);

        $data = $this->getJson($url, $headers)->assertOk()->json('data');
        $body = array_intersect_key($data, array_flip(['name', 'venue_id', 'venue_name', 'venue_address1']));
        $body['name'] = 'Renamed';
        $this->putJson($url, $body, $headers)->assertOk();

        $this->assertSame(0, (int) DB::table('event_role')->where('event_id', $event->id)->where('role_id', $theirs->id)->value('is_accepted'), 'body: '.json_encode($body));
    }

    public function test_a_request_still_waiting_is_accepted_as_before(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $talent = $this->createRole($owner, 'talent');
        $theirs = $this->createRole($this->createOwner(), 'venue', ['name' => 'Their Hall', 'accept_requests' => true, 'require_approval' => false]);
        $this->followRole($owner, $theirs);
        $event = $this->createEvent($talent, ['creator_role_id' => $talent->id, 'starts_at' => now()->addDays(10)]);
        $event->roles()->attach($theirs->id, ['is_accepted' => null]);

        $this->actingAs($owner)->put(route('event.update', ['subdomain' => $talent->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), [
            'name' => 'Renamed on the form',
            'starts_at' => now()->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2, 'schedule_type' => 'one_time',
            'venue_id' => UrlUtils::encodeId($theirs->id), 'venue_submitted' => 1,
            'members_submitted' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, (int) DB::table('event_role')->where('event_id', $event->id)->where('role_id', $theirs->id)->value('is_accepted'));
    }

    public function test_the_venues_own_member_saving_the_event_takes_back_its_no(): void
    {
        config(['app.hosted' => false]);
        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue', ['name' => 'Our Hall']);
        $event = $this->createEvent($venue, ['creator_role_id' => $venue->id, 'starts_at' => now()->addDays(10)]);
        $talent = $this->createRole($this->createOwner(), 'talent');
        $event->roles()->attach($talent->id, ['is_accepted' => true]);
        DB::table('event_role')->where('event_id', $event->id)->where('role_id', $venue->id)->update(['is_accepted' => false]);

        $this->actingAs($venueOwner)->put(route('event.update', ['subdomain' => $venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), [
            'name' => 'Ours after all',
            'starts_at' => now()->addDays(10)->setTime(20, 0)->format('Y-m-d H:i:s'),
            'duration' => 2, 'schedule_type' => 'one_time',
            'venue_id' => UrlUtils::encodeId($venue->id), 'venue_submitted' => 1,
            'members_submitted' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, (int) DB::table('event_role')->where('event_id', $event->id)->where('role_id', $venue->id)->value('is_accepted'));
    }
}
