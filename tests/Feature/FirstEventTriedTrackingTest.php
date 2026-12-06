<?php

namespace Tests\Feature;

use App\Services\Growth\GrowthExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * users.first_event_tried_at: "pressed Save on the first event's form".
 *
 * The funnel's biggest drop before tickets is saved_schedule -> saved_event, and it could not tell
 * somebody who left the first event's form without trying from somebody who tried and was refused.
 * The form's script posts to event.first_event_tried the first time Save is pressed (a submit, or
 * a field the browser refuses), and the export carries it as signups.tried_first_event and
 * daily.first_event_tried.
 */
class FirstEventTriedTrackingTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    private function beacon(string $subdomain)
    {
        return $this->postJson(route('event.first_event_tried', ['subdomain' => $subdomain]));
    }

    public function test_the_beacon_stamps_the_person_once(): void
    {
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner);

        $this->actingAs($owner);
        $this->beacon($role->subdomain)->assertOk();

        $first = $owner->fresh()->first_event_tried_at;
        $this->assertNotNull($first);

        $this->travel(2)->days();
        $this->beacon($role->subdomain)->assertOk();

        $this->assertTrue($first->equalTo($owner->fresh()->first_event_tried_at),
            'first touch only: a later press must not move the stamp');
    }

    /** The server decides what "first" is: somebody who has made an event is not stamped. */
    public function test_somebody_who_has_made_an_event_is_not_stamped(): void
    {
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner);
        $this->createEvent($role);

        $this->actingAs($owner);
        $this->beacon($role->subdomain)->assertOk();

        $this->assertNull($owner->fresh()->first_event_tried_at);
    }

    public function test_somebody_who_does_not_edit_the_schedule_is_refused(): void
    {
        $role = $this->createFreeRole($this->createOwner());
        $stranger = $this->createOwner();

        $this->actingAs($stranger);
        $this->beacon($role->subdomain)->assertForbidden();

        $this->assertNull($stranger->fresh()->first_event_tried_at);
    }

    public function test_it_is_not_recorded_off_hosted(): void
    {
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner);
        // After the fixtures, which set the plan the hosted way.
        config(['app.hosted' => false]);

        $this->actingAs($owner);
        $this->beacon($role->subdomain)->assertForbidden();

        $this->assertNull($owner->fresh()->first_event_tried_at);
    }

    /** Only a first event's form reports Save; every later one has nothing to report. */
    public function test_only_the_first_events_form_carries_the_address(): void
    {
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner);
        $url = route('event.first_event_tried', ['subdomain' => $role->subdomain]);
        $printed = json_encode($url, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

        $this->actingAs($owner);
        $first = $this->get(route('event.create', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $this->assertStringContainsString('firstEventTriedUrl: '.$printed, $first);

        $this->createEvent($role);
        $later = $this->get(route('event.create', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $this->assertStringContainsString('firstEventTriedUrl: null', $later);
    }

    public function test_the_export_carries_it_per_person_and_per_day(): void
    {
        $tried = $this->createOwner();
        $left = $this->createOwner();
        $tried->forceFill(['first_event_tried_at' => now()->subDay()])->save();

        $data = app(GrowthExportService::class)->build(now()->subDays(30), now(), now()->subDays(60), now()->subDays(31));

        $i = array_flip($data['signups']['columns']);
        $row = fn ($user) => collect($data['signups']['rows'])
            ->firstWhere($i['uid'], 'u:'.substr(hash_hmac('sha256', (string) $user->id, (string) config('app.key')), 0, 12));
        $this->assertTrue($row($tried)[$i['tried_first_event']]);
        $this->assertFalse($row($left)[$i['tried_first_event']]);

        $d = array_flip($data['daily']['columns']);
        $day = collect($data['daily']['rows'])->firstWhere($d['date'], now()->subDay()->toDateString());
        $this->assertSame(1, $day[$d['first_event_tried']]);
    }
}
