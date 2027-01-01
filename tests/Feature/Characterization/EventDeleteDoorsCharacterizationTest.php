<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventFeed;
use App\Models\EventFeedItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Events\EventLifecycleService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The three doors that delete an event, rule by rule (docs/REFACTOR_PLAN.md, Stage 4 for events:
 * `App\Actions\Events\DeleteEvent`): deleting by hand (EventLifecycleController::delete()), taking back an
 * import (EventImportController::importUndo()) and the API (ApiEventController::destroy()). They
 * share four rules (a booking is not deleted, an event with sales is refused, a feed's item is
 * dismissed, then EventLifecycleService::delete()). They applied them differently until the
 * owner chose one rule for each on 2026-11-30, which this file now pins on every door:
 *
 *  - A booking: every door cancels it through its sale; the import undo counts it kept (the
 *    owner's decision of 2026-11-30: until then the undo left it as it was).
 *  - The cancel's audit row: every door writes it once the cancel has gone through, so a cancel
 *    that throws leaves no row (the owner's decision of 2026-11-30: until then the form wrote it
 *    first and left one).
 *  - A feed's item: every door dismisses it (the owner's decision of 2026-11-30: until then the
 *    import undo left it imported).
 *
 * Each door's words and codes are pinned too, because the Action must leave them exactly so.
 */
class EventDeleteDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent');
    }

    private function apiKey(): array
    {
        config(['app.hosted' => true]);
        $raw = 'testapikey_'.Str::random(24);
        $this->owner->api_key = substr(hash('sha256', $raw), 0, 8);
        $this->owner->api_key_hash = Hash::make($raw);
        $this->owner->save();

        return ['X-API-Key' => $raw];
    }

    private function booking(): array
    {
        $type = $this->createAppointmentType($this->role);
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'appointment_type_id' => $type->id]);
        $sale = $this->createSale($event, $this->role, ['status' => 'unpaid']);

        return [$event, $sale];
    }

    private function fromFeed(Event $event): EventFeedItem
    {
        $url = 'https://93.184.216.34/calendar.ics';
        $feed = EventFeed::create([
            'role_id' => $this->role->id, 'added_by' => $this->owner->id, 'name' => 'Town calendar', 'url' => $url,
            'url_hash' => EventFeed::hashOf($url), 'host' => '93.184.216.34', 'kind' => EventFeed::KIND_CALENDAR,
            'source_timezone' => 'Europe/Vienna', 'can_see_leaving' => true, 'publish_mode' => EventFeed::DRAFT,
            'left_action' => EventFeed::LEFT_CANCEL, 'baseline_batch' => 'abcdef012345',
        ]);
        $event->forceFill(['import_source' => Event::IMPORT_FEED])->save();

        return EventFeedItem::create([
            'event_feed_id' => $feed->id, 'event_id' => $event->id, 'external_key' => EventFeedItem::keyFor('one'), 'external_id' => 'one',
            'state' => EventFeedItem::STATE_IMPORTED, 'starts_at' => now()->addWeek(), 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }

    private function webDelete(Event $event)
    {
        return $this->actingAs($this->owner)->delete(route('event.delete', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]));
    }

    private function undo(array $events)
    {
        foreach ($events as $event) {
            $event->forceFill(['import_batch' => 'undobatch001', 'creator_role_id' => $this->role->id, 'user_id' => $this->owner->id])->save();
        }

        return $this->actingAs($this->owner)
            ->withSession(['import_last.'.$this->role->id => ['batch' => 'undobatch001', 'finished_at' => now()->getTimestamp()]])
            ->post(route('event.import_undo', ['subdomain' => $this->role->subdomain]));
    }

    private function audited(string $action, Event $event): int
    {
        return AuditLog::where('action', $action)->where('model_id', $event->id)->count();
    }

    public function test_the_form_cancels_a_booking_and_sends_the_owner_to_the_bookings(): void
    {
        [$event, $sale] = $this->booking();

        $this->webDelete($event)
            ->assertRedirect(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'appointments']))
            ->assertSessionHas('message', __('messages.appointments_cancelled_by_schedule'));

        $this->assertNotNull(Event::find($event->id));
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame(1, $this->audited(AuditService::EVENT_CANCEL, $event));
        $this->assertSame($this->owner->id, AuditLog::where('action', AuditService::EVENT_CANCEL)->sole()->user_id);
        $this->assertSame(0, $this->audited(AuditService::EVENT_DELETE, $event));
    }

    public function test_the_api_cancels_a_booking_and_says_so(): void
    {
        $key = $this->apiKey();
        [$event, $sale] = $this->booking();

        $this->deleteJson('/api/events/'.UrlUtils::encodeId($event->id), [], $key)
            ->assertOk()
            ->assertExactJson(['message' => 'Appointment cancelled']);

        $this->assertNotNull(Event::find($event->id));
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame(1, $this->audited(AuditService::EVENT_CANCEL, $event));
        $this->assertSame($this->owner->id, AuditLog::where('action', AuditService::EVENT_CANCEL)->sole()->user_id);
        $this->assertSame(0, $this->audited(AuditService::EVENT_DELETE, $event));
    }

    public function test_a_cancel_that_fails_leaves_no_audit_row_on_either_door(): void
    {
        $key = $this->apiKey();
        [$webBooking] = $this->booking();
        [$apiBooking] = $this->booking();
        $this->mock(EventLifecycleService::class, fn ($mock) => $mock->shouldReceive('cancelBooking')->andThrow(new \RuntimeException('cancel failed')));

        $this->webDelete($webBooking)->assertStatus(500);
        $this->assertSame(0, $this->audited(AuditService::EVENT_CANCEL, $webBooking));

        $this->deleteJson('/api/events/'.UrlUtils::encodeId($apiBooking->id), [], $key)->assertStatus(500);
        $this->assertSame(0, $this->audited(AuditService::EVENT_CANCEL, $apiBooking));
    }

    public function test_the_import_undo_cancels_a_booking_keeps_an_event_with_sales_and_counts_them_kept(): void
    {
        [$booking, $bookingSale] = $this->booking();
        // A booking with no sale of its own: only the booking rule keeps it.
        $bare = $this->createEvent($this->role, ['appointment_type_id' => $booking->appointment_type_id]);
        $sold = $this->createEvent($this->role);
        $this->createSale($sold, $this->role, ['status' => 'paid'], $this->createTicket($sold));
        $plain = $this->createEvent($this->role);

        $this->undo([$booking, $bare, $sold, $plain])
            ->assertRedirect(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'schedule']))
            ->assertSessionHas('import_undone', ['removed' => 1, 'kept' => 3]);

        $this->assertNotNull(Event::find($bare->id));

        $this->assertNotNull(Event::find($booking->id));
        $this->assertSame('cancelled', $bookingSale->fresh()->status);
        $this->assertSame(1, $this->audited(AuditService::EVENT_CANCEL, $booking));
        $this->assertTrue((bool) Event::find($bare->id)->is_cancelled);
        $this->assertNotNull(Event::find($sold->id));
        $this->assertNull(Event::find($plain->id));
        $this->assertSame(1, $this->audited(AuditService::EVENT_DELETE, $plain));
    }

    public function test_every_door_dismisses_a_feeds_item(): void
    {
        $key = $this->apiKey();

        $web = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $webItem = $this->fromFeed($web);
        $this->webDelete($web)->assertRedirect(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'schedule']))
            ->assertSessionHas('message', __('messages.event_deleted'));
        $this->assertSame(EventFeedItem::STATE_DISMISSED, $webItem->fresh()->state);

        $api = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $apiItem = EventFeedItem::create([
            'event_feed_id' => $webItem->event_feed_id, 'event_id' => $api->id, 'external_key' => EventFeedItem::keyFor('two'), 'external_id' => 'two',
            'state' => EventFeedItem::STATE_IMPORTED, 'starts_at' => now()->addWeek(), 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
        $api->forceFill(['import_source' => Event::IMPORT_FEED])->save();
        $this->deleteJson('/api/events/'.UrlUtils::encodeId($api->id), [], $key)->assertOk();
        $this->assertSame(EventFeedItem::STATE_DISMISSED, $apiItem->fresh()->state);

        $undone = $this->createEvent($this->role);
        $undoneItem = EventFeedItem::create([
            'event_feed_id' => $webItem->event_feed_id, 'event_id' => $undone->id, 'external_key' => EventFeedItem::keyFor('three'), 'external_id' => 'three',
            'state' => EventFeedItem::STATE_IMPORTED, 'starts_at' => now()->addWeek(), 'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
        $undone->forceFill(['import_source' => Event::IMPORT_FEED])->save();
        $this->undo([$undone])->assertSessionHas('import_undone', ['removed' => 1, 'kept' => 0]);
        $this->assertNull(Event::find($undone->id));
        $this->assertSame(EventFeedItem::STATE_DISMISSED, $undoneItem->fresh()->state);
    }

    public function test_the_api_delete_answers_in_its_own_words(): void
    {
        $key = $this->apiKey();
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $url = '/api/events/'.UrlUtils::encodeId($event->id);

        $this->deleteJson('/api/events/'.UrlUtils::encodeId(999999), [], $key)
            ->assertNotFound()->assertExactJson(['error' => 'Event not found']);

        $sold = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $this->createSale($sold, $this->role, ['status' => 'refunded'], $this->createTicket($sold));
        $this->deleteJson('/api/events/'.UrlUtils::encodeId($sold->id), [], $key)
            ->assertStatus(422)
            ->assertExactJson(['error' => 'This event has sales and cannot be deleted. Cancel it instead with POST /api/events/{id}/cancel, so buyers keep their records and can be notified.']);
        $this->assertNotNull(Event::find($sold->id));

        $response = $this->deleteJson($url, [], $key)->assertOk();
        $this->assertSame(json_encode(['data' => ['message' => 'Event deleted successfully']], JSON_PRETTY_PRINT), $response->getContent());
        $this->assertNull(Event::find($event->id));
        $this->assertSame($this->owner->id, AuditLog::where('action', AuditService::EVENT_DELETE)->where('model_id', $event->id)->sole()->user_id);
    }

    public function test_the_api_turns_away_who_may_not_delete_in_its_own_words(): void
    {
        $this->apiKey();
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $url = '/api/events/'.UrlUtils::encodeId($event->id);

        // An editor of a venue the event is at may edit it, and may not delete it.
        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue');
        $event->roles()->attach($venue->id, ['is_accepted' => true]);
        $raw = 'testapikey_'.Str::random(24);
        $venueOwner->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();
        $this->deleteJson($url, [], ['X-API-Key' => $raw])
            ->assertForbidden()
            ->assertExactJson(['error' => 'Only the event\'s own schedule can delete it. A schedule that lists the event can take it off its own list instead.']);

        $stranger = $this->createOwner();
        $raw = 'testapikey_'.Str::random(24);
        $stranger->forceFill(['api_key' => substr(hash('sha256', $raw), 0, 8), 'api_key_hash' => Hash::make($raw)])->save();
        $this->deleteJson($url, [], ['X-API-Key' => $raw])
            ->assertForbidden()
            ->assertExactJson(['error' => 'Unauthorized']);

        $this->assertNotNull(Event::find($event->id));
        $this->assertSame(0, $this->audited(AuditService::EVENT_DELETE, $event));
    }

    public function test_the_form_refuses_an_event_with_sales_and_sends_the_owner_back(): void
    {
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $this->createSale($event, $this->role, ['status' => 'refunded'], $this->createTicket($event));
        $from = url('/'.$this->role->subdomain.'/schedule');

        $this->actingAs($this->owner)->from($from)
            ->delete(route('event.delete', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertRedirect($from)
            ->assertSessionHas('error', __('messages.cannot_delete_event_with_sales'));

        $this->assertNotNull(Event::find($event->id));
        $this->assertSame(0, $this->audited(AuditService::EVENT_DELETE, $event));
    }

    public function test_the_form_refuses_a_stranger_in_its_own_words(): void
    {
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $from = url('/'.$this->role->subdomain.'/schedule');

        $this->actingAs($this->createOwner())->from($from)
            ->delete(route('event.delete', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($event->id)]))
            ->assertRedirect($from)
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertNotNull(Event::find($event->id));
    }
}
