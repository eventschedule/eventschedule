<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendWebhook;
use App\Jobs\SyncEventToGoogleCalendar;
use App\Models\Event;
use App\Models\Webhook;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a published save tells the outside (EventAnnouncer::announceSave(), docs/REFACTOR_PLAN.md
 * S3.1): a team member's own calendar is sent the event as new, then as changed, and the webhook
 * names which, beyond what the calendar tests see of the schedule's own sync.
 */
class EventAnnounceCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private static function read(object $job, string $property): mixed
    {
        return (fn () => $this->{$property})->call($job);
    }

    public function test_a_members_calendar_and_the_webhook_hear_new_then_changed(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $venue = $this->createRole($owner, 'venue');
        $member = $this->createOwner();
        $member->forceFill(['google_token' => 'token'])->save();
        $venue->users()->attach($member->id, ['level' => 'admin', 'google_calendar_id' => 'cal-1']);
        Webhook::create(['user_id' => $owner->id, 'url' => 'https://example.test/hook', 'secret' => 'shh',
            'event_types' => ['event.created', 'event.updated'], 'is_active' => true]);

        Bus::fake([SyncEventToGoogleCalendar::class, SendWebhook::class]);

        $this->actingAs($owner)->post(route('event.store', ['subdomain' => $venue->subdomain]), [
            'name' => 'Announced', 'starts_at' => now()->addDays(5)->setTime(20, 0)->format('Y-m-d H:i:s'), 'duration' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $event = Event::where('name', 'Announced')->firstOrFail();

        Bus::assertDispatchedSync(SyncEventToGoogleCalendar::class, fn ($job) => self::read($job, 'action') === 'create' && self::read($job, 'calendarId') === 'cal-1');
        Bus::assertDispatchedAfterResponse(SendWebhook::class, fn ($job) => self::read($job, 'eventType') === 'event.created');
        Bus::assertNotDispatchedAfterResponse(SendWebhook::class, fn ($job) => self::read($job, 'eventType') === 'event.updated');

        $this->actingAs($owner)->put(route('event.update', ['subdomain' => $venue->subdomain, 'hash' => UrlUtils::encodeId($event->id)]), [
            'name' => 'Announced again', 'starts_at' => now()->addDays(5)->setTime(20, 0)->format('Y-m-d H:i:s'), 'duration' => 2,
        ])->assertRedirect()->assertSessionHasNoErrors();

        Bus::assertDispatchedSync(SyncEventToGoogleCalendar::class, fn ($job) => self::read($job, 'action') === 'update');
        Bus::assertDispatchedAfterResponse(SendWebhook::class, fn ($job) => self::read($job, 'eventType') === 'event.updated');
    }
}
