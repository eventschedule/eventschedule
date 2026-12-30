<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\MicrosoftCalendarSync;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * MicrosoftCalendarController's JSON addresses: one event to a person's calendar and back off it, the
 * owner's "Sync now" in each direction. Outlook is mocked. The twin of GoogleCalendarDoorsCharacterizationTest.
 */
class MicrosoftCalendarDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    private Event $event;

    /** Whether the token still works. Outlook is mocked once a test: a route keeps its controller. */
    private bool $validToken = true;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->owner = $this->connect($this->createOwner());
        $this->role = $this->createRole($this->owner, 'venue');
        $this->choose($this->owner, 'cal-owner');
        $this->event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
    }

    private function connect(User $user): User
    {
        $user->forceFill(['microsoft_token' => 'token', 'microsoft_refresh_token' => 'refresh', 'microsoft_token_expires_at' => now()->addHour()])->save();

        return $user->fresh();
    }

    private function choose(User $user, ?string $calendar): void
    {
        RoleUser::where('role_id', $this->role->id)->where('user_id', $user->id)->update(['microsoft_calendar_id' => $calendar]);
    }

    /** @param  callable(MockInterface): void  $expects */
    private function outlook(callable $expects): void
    {
        $this->mock(MicrosoftCalendarService::class, function ($mock) use ($expects) {
            $mock->shouldReceive('ensureValidToken')->andReturnUsing(fn () => $this->validToken);
            $expects($mock);
        });
    }

    private function event(string $name): string
    {
        return route($name, ['subdomain' => $this->role->subdomain, 'eventId' => UrlUtils::encodeId($this->event->id)]);
    }

    private function mapped(array $attrs = []): MicrosoftCalendarSync
    {
        return MicrosoftCalendarSync::create($attrs + ['user_id' => $this->owner->id, 'event_id' => $this->event->id, 'role_id' => $this->role->id, 'microsoft_event_id' => 'g-1', 'microsoft_calendar_id' => 'cal-then']);
    }

    private function syncs(): array
    {
        return MicrosoftCalendarSync::orderBy('id')->get(['user_id', 'event_id', 'role_id', 'microsoft_event_id', 'microsoft_calendar_id'])->toArray();
    }

    public function test_an_event_is_copied_and_remembered(): void
    {
        $this->outlook(fn ($mock) => $mock->shouldReceive('createEvent')->once()
            ->withArgs(fn ($event, $role, $calendar) => $event->is($this->event) && $role->is($this->role) && $calendar === 'cal-owner')
            ->andReturn(['id' => 'g-new']));

        $this->actingAs($this->owner)->postJson($this->event('microsoft.calendar.sync_event'))
            ->assertOk()->assertExactJson(['message' => 'Event synced successfully', 'microsoft_event_id' => 'g-new']);

        $this->assertSame([['user_id' => $this->owner->id, 'event_id' => $this->event->id, 'role_id' => $this->role->id, 'microsoft_event_id' => 'g-new', 'microsoft_calendar_id' => 'cal-owner']], $this->syncs());
    }

    /** A copy already made is changed where it was made, or where events go now when that was not kept. */
    public function test_a_copied_event_is_changed_where_it_is(): void
    {
        $sync = $this->mapped();
        $calendars = [];
        $this->outlook(function ($mock) use (&$calendars) {
            $mock->shouldNotReceive('createEvent');
            $mock->shouldReceive('updateEvent')->twice()
                ->withArgs(function ($event, $id, $role, $calendar) use (&$calendars) {
                    $calendars[] = $calendar;

                    return $event->is($this->event) && $id === 'g-1' && $role->is($this->role);
                })->andReturn(['id' => 'g-1']);
        });

        $this->actingAs($this->owner)->postJson($this->event('microsoft.calendar.sync_event'))->assertOk();
        $sync->update(['microsoft_calendar_id' => null]);
        $this->actingAs($this->owner)->postJson($this->event('microsoft.calendar.sync_event'))->assertOk();

        $this->assertSame(['cal-then', 'cal-owner'], $calendars);
    }

    /** The same person's copy under another schedule is that schedule's: this one makes its own. */
    public function test_a_copy_made_under_another_schedule_is_not_this_ones(): void
    {
        $there = $this->createRole($this->owner);
        $this->mapped(['role_id' => $there->id]);
        $this->outlook(function ($mock) {
            $mock->shouldNotReceive('updateEvent');
            $mock->shouldReceive('createEvent')->once()->andReturn(['id' => 'g-new']);
        });

        $this->actingAs($this->owner)->postJson($this->event('microsoft.calendar.sync_event'))->assertOk();

        $this->assertSame([[$there->id, 'g-1'], [$this->role->id, 'g-new']], array_map(fn (array $sync) => [$sync['role_id'], $sync['microsoft_event_id']], $this->syncs()));
    }

    public function test_an_event_microsoft_does_not_take_is_not_remembered(): void
    {
        $this->outlook(fn ($mock) => $mock->shouldReceive('createEvent')->times(3)->andReturnUsing(fn () => null, fn () => ['id' => ''], fn () => throw new \RuntimeException('down')));

        foreach ([1, 2, 3] as $time) {
            $this->actingAs($this->owner)->postJson($this->event('microsoft.calendar.sync_event'))
                ->assertStatus(500)->assertExactJson(['error' => 'Failed to sync event']);
        }
        $this->assertSame([], $this->syncs());
    }

    public function test_who_may_copy_an_event(): void
    {
        $this->outlook(fn ($mock) => $mock->shouldNotReceive('createEvent'));
        $ask = fn (User $user) => $this->actingAs($user)->postJson($this->event('microsoft.calendar.sync_event'));

        $ask($this->createOwner())->assertStatus(400)->assertExactJson(['error' => 'Outlook Calendar not connected']);
        $ask($this->connect($this->createOwner()))->assertStatus(403)->assertExactJson(['error' => 'Unauthorized']);
    }

    public function test_an_event_is_not_copied_with_a_token_that_is_gone_or_under_a_schedule_that_is(): void
    {
        $this->outlook(fn ($mock) => $mock->shouldNotReceive('createEvent'));
        $this->validToken = false;
        $this->actingAs($this->owner)->postJson($this->event('microsoft.calendar.sync_event'))
            ->assertStatus(401)->assertExactJson(['error' => 'Outlook Calendar token invalid and refresh failed']);

        $this->validToken = true;
        $this->postJson(route('microsoft.calendar.sync_event', ['subdomain' => 'no-such-schedule', 'eventId' => UrlUtils::encodeId($this->event->id)]))
            ->assertStatus(404)->assertExactJson(['error' => 'Role not found']);
        $this->postJson(route('microsoft.calendar.sync_event', ['subdomain' => $this->role->subdomain, 'eventId' => UrlUtils::encodeId(99999999)]))
            ->assertStatus(500);
    }

    public function test_a_copy_is_taken_off_the_calendar_it_is_on(): void
    {
        $this->mapped();
        $other = $this->mapped(['user_id' => $this->createOwner()->id, 'microsoft_event_id' => 'g-2']);
        $this->outlook(fn ($mock) => $mock->shouldReceive('deleteEvent')->once()->with('g-1', 'cal-then', $this->role->id)->andReturn(true));

        $ask = fn () => $this->actingAs($this->owner)->deleteJson($this->event('microsoft.calendar.unsync_event'))
            ->assertOk()->assertExactJson(['message' => 'Event removed from Outlook Calendar']);
        $ask();
        $this->assertSame([$other->id], MicrosoftCalendarSync::pluck('id')->all());
        // Nothing left to take off.
        $ask();
    }

    public function test_a_copy_whose_calendar_was_not_kept_is_taken_off_the_one_events_go_to_now(): void
    {
        $this->mapped(['microsoft_calendar_id' => null]);
        $this->outlook(fn ($mock) => $mock->shouldReceive('deleteEvent')->once()->with('g-1', 'cal-owner', $this->role->id)->andReturn(true));

        $this->actingAs($this->owner)->deleteJson($this->event('microsoft.calendar.unsync_event'))->assertOk();
        $this->assertSame([], $this->syncs());
    }

    public function test_a_copy_microsoft_will_not_give_up_is_still_remembered(): void
    {
        $this->mapped();
        // How the service says no: it answers false, and throws nothing.
        $this->outlook(fn ($mock) => $mock->shouldReceive('deleteEvent')->once()->andReturn(false));
        $this->validToken = false;
        $this->actingAs($this->owner)->deleteJson($this->event('microsoft.calendar.unsync_event'))->assertStatus(401);

        $this->validToken = true;
        $this->deleteJson($this->event('microsoft.calendar.unsync_event'))->assertStatus(500)->assertExactJson(['error' => 'Failed to remove event']);
        $this->assertCount(1, $this->syncs());

        $this->actingAs($this->createOwner())->deleteJson($this->event('microsoft.calendar.unsync_event'))->assertStatus(400);
        $this->actingAs($this->connect($this->createOwner()))->deleteJson($this->event('microsoft.calendar.unsync_event'))->assertStatus(403);
        $this->actingAs($this->owner)->deleteJson(route('microsoft.calendar.unsync_event', ['subdomain' => 'no-such-schedule', 'eventId' => UrlUtils::encodeId($this->event->id)]))->assertStatus(404);
    }

    private function sync(array $data = [])
    {
        return $this->actingAs($this->owner->fresh())->postJson(route('microsoft.calendar.sync', ['subdomain' => $this->role->subdomain]), $data);
    }

    private function channel(?string $id = 'hook', int $days = 5): void
    {
        $this->role->writeOperationalColumns(['microsoft_webhook_id' => $id, 'microsoft_webhook_expires_at' => $id ? now()->addDays($days) : null]);
    }

    public function test_sync_now_goes_the_way_the_schedule_says(): void
    {
        $this->outlook(function ($mock) {
            $mock->shouldReceive('syncUserEvents')->twice()->withArgs(fn ($user, $role) => $user->is($this->owner) && $role->is($this->role))->andReturn(['sent' => 3]);
            $mock->shouldReceive('syncFromMicrosoftCalendar')->twice()->withArgs(fn ($user, $role, $calendar) => $user->is($this->owner) && $role->is($this->role) && $calendar === 'cal-owner')->andReturn(['created' => 2]);
        });

        foreach ([
            'to' => ['to' => ['sent' => 3]],
            'from' => ['from' => ['created' => 2]],
            'both' => ['to' => ['sent' => 3], 'from' => ['created' => 2]],
        ] as $direction => $results) {
            $this->role->forceFill(['microsoft_sync_direction' => $direction])->save();

            $this->sync()->assertOk()->assertExactJson([
                'message' => __('messages.events_synced'), 'sync_direction' => $direction, 'results' => $results,
            ]);
        }
        $this->assertSame(['both', 'from', 'to'], AuditLog::where('action', AuditService::MICROSOFT_CALENDAR_SYNC)->pluck('metadata')->sort()->values()->all());
    }

    /** Reading from Outlook opens a push channel, once; only sending closes it. */
    public function test_a_new_direction_opens_or_closes_the_push_channel(): void
    {
        $expires = now()->addDays(7)->startOfSecond();
        $this->outlook(function ($mock) use ($expires) {
            $mock->shouldReceive('syncUserEvents')->andReturn([]);
            $mock->shouldReceive('syncFromMicrosoftCalendar')->andReturn([]);
            $mock->shouldReceive('createSubscription')->once()->withArgs(fn ($user, $calendar, $url) => $user->is($this->owner) && $calendar === 'cal-owner' && $url === route('microsoft.calendar.webhook.handle'))
                ->andReturn(['id' => 'hook', 'expiration' => $expires->toIso8601String()]);
            $mock->shouldReceive('deleteSubscription')->once()->withArgs(fn ($user, $id) => $user->is($this->owner) && $id === 'hook');
        });

        $this->sync(['sync_direction' => 'from'])->assertOk();
        $role = $this->role->fresh();
        $this->assertSame(['from', 'hook', $expires->getTimestamp()], [$role->microsoft_sync_direction, $role->microsoft_webhook_id, $role->microsoft_webhook_expires_at->getTimestamp()]);

        // One is open already.
        $this->sync(['sync_direction' => 'both'])->assertOk();
        $this->assertSame(['both', 'hook'], [$this->role->fresh()->microsoft_sync_direction, $this->role->fresh()->microsoft_webhook_id]);

        $this->sync(['sync_direction' => 'to'])->assertOk();
        $role = $this->role->fresh();
        $this->assertSame(['to', null, null], [$role->microsoft_sync_direction, $role->microsoft_webhook_id, $role->microsoft_webhook_expires_at]);
        // And none to close.
        $this->sync(['sync_direction' => 'to'])->assertOk();
    }

    /** A channel Outlook will not open costs the channel, not the sync. */
    public function test_a_channel_that_cannot_be_opened_does_not_stop_the_sync(): void
    {
        $this->outlook(function ($mock) {
            $mock->shouldReceive('createSubscription')->once()->andThrow(new \RuntimeException('no'));
            $mock->shouldReceive('syncFromMicrosoftCalendar')->once()->andReturn(['created' => 0]);
        });

        $this->sync(['sync_direction' => 'from'])->assertOk();
        $this->assertSame('from', $this->role->fresh()->microsoft_sync_direction);
        $this->assertNull($this->role->fresh()->microsoft_webhook_id);
    }

    public function test_a_channel_is_not_opened_or_closed_with_a_token_that_is_gone(): void
    {
        $this->channel();
        $this->outlook(function ($mock) {
            $mock->shouldNotReceive('createSubscription');
            $mock->shouldNotReceive('deleteSubscription');
        });
        $this->validToken = false;

        // The direction is kept, and the channel's name forgotten, though Outlook was not told.
        $this->sync(['sync_direction' => 'to'])->assertStatus(401)->assertExactJson(['error' => 'Outlook Calendar token invalid and refresh failed']);
        $this->assertSame('to', $this->role->fresh()->microsoft_sync_direction);
        $this->assertNull($this->role->fresh()->microsoft_webhook_id);

        $this->sync(['sync_direction' => 'from'])->assertStatus(401);
        $this->assertSame('from', $this->role->fresh()->microsoft_sync_direction);
    }

    public function test_what_sync_now_refuses(): void
    {
        $this->outlook(fn ($mock) => $mock->shouldNotReceive('syncUserEvents'));

        $this->sync()->assertStatus(400)->assertExactJson(['error' => 'Invalid sync direction. Must be "to", "from", or "both"']);
        $this->sync(['sync_direction' => 'sideways'])->assertStatus(400);
        $this->assertNull($this->role->fresh()->microsoft_sync_direction);

        $this->actingAs($this->createOwner())->postJson(route('microsoft.calendar.sync', ['subdomain' => $this->role->subdomain]))->assertStatus(400);
        $this->actingAs($this->owner->fresh())->postJson(route('microsoft.calendar.sync', ['subdomain' => 'no-such-schedule']))
            ->assertStatus(500)->assertExactJson(['error' => 'Failed to sync events']);
    }

    private function backFromMicrosoft(array $query = [])
    {
        return $this->actingAs($this->owner)->withSession(['microsoft_oauth_state' => 'st'])->get(route('microsoft.calendar.callback', $query + ['code' => 'c', 'state' => 'st']));
    }

    public function test_a_connection_is_kept_and_let_go(): void
    {
        $this->owner->forceFill(['microsoft_token' => null, 'microsoft_refresh_token' => null])->save();
        $this->travelTo(now()->startOfSecond());
        $id = 'h.'.rtrim(strtr(base64_encode(json_encode(['sub' => 'ms>>>???1'])), '+/', '-_'), '=').'.s';
        $this->outlook(function ($mock) use ($id) {
            $mock->shouldReceive('getAccessToken')->times(3)->with('c')->andReturn(
                ['access_token' => 'new', 'refresh_token' => 'again', 'expires_in' => 600, 'id_token' => $id],
                ['access_token' => 'newer', 'id_token' => 'not.one'],
                ['error' => 'invalid_grant', 'error_description' => 'No'],
            );
            $mock->shouldReceive('forgetAuthorization')->once()->withArgs(fn ($user, $tell) => $user->is($this->owner) && $tell === true)->andThrow(new \RuntimeException('down'));
        });
        $this->assertMatchesRegularExpression('/-.*_/', $id, 'the two letters base64url writes otherwise');
        $kept = fn () => array_values($this->owner->fresh()->only(['microsoft_id', 'microsoft_token', 'microsoft_refresh_token'])) + [3 => $this->owner->fresh()->microsoft_token_expires_at?->getTimestamp()];

        $this->backFromMicrosoft()->assertRedirect(route('profile.edit').'#section-microsoft-calendar')->assertSessionHas('message', 'Outlook Calendar connected successfully!');
        $this->assertSame(['ms>>>???1', 'new', 'again', now()->addSeconds(600)->getTimestamp()], $kept());
        $this->backFromMicrosoft()->assertSessionHas('message');
        $this->assertSame([null, 'newer', null, now()->addHour()->getTimestamp()], $kept());
        $this->backFromMicrosoft()->assertSessionHas('error', 'Outlook authorization failed: No');
        $this->backFromMicrosoft(['state' => 'other'])->assertSessionHas('error');
        $this->backFromMicrosoft(['code' => ''])->assertSessionHas('error');
        $this->assertSame('newer', $this->owner->fresh()->microsoft_token);
        $this->assertSame(2, AuditLog::where('action', AuditService::MICROSOFT_CALENDAR_CONNECT)->where('user_id', $this->owner->id)->count());

        // Outlook not answering does not keep the connection, nor what would open it again.
        $this->owner->fresh()->update(['microsoft_id' => 'ms-1', 'microsoft_refresh_token' => 'again']);
        $this->actingAs($this->owner->fresh())->post(route('microsoft.calendar.disconnect'))->assertSessionHas('message', 'Outlook Calendar disconnected successfully.');
        $this->assertSame([null, null, null, null], $kept());
        $this->assertSame(1, AuditLog::where('action', AuditService::MICROSOFT_CALENDAR_DISCONNECT)->where('user_id', $this->owner->id)->count());
    }
}
