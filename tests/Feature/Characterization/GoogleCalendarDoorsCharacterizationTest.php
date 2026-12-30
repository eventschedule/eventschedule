<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\CalendarSync;
use App\Models\Event;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Calendars\GoogleCalendarService;
use App\Utils\UrlUtils;
use Google\Service\Calendar\Event as GoogleEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * GoogleCalendarController's JSON addresses: one event to a person's calendar and back off it, the
 * owner's "Sync now" in each direction, and a team member's own standing sync. Google is mocked.
 */
class GoogleCalendarDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const WRITE = 'https://www.googleapis.com/auth/calendar';

    private const READ = 'https://www.googleapis.com/auth/calendar.readonly';

    private User $owner;

    private Role $role;

    private Event $event;

    /** Whether the token still works. Google is mocked once a test: a route keeps its controller. */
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

    private function connect(User $user, string $scopes = self::WRITE): User
    {
        $user->forceFill(['google_token' => 'token', 'google_refresh_token' => 'refresh', 'google_token_expires_at' => now()->addHour(), 'google_token_scopes' => $scopes])->save();

        return $user->fresh();
    }

    private function choose(User $user, ?string $calendar): void
    {
        RoleUser::where('role_id', $this->role->id)->where('user_id', $user->id)->update(['google_calendar_id' => $calendar]);
    }

    /** @param  callable(MockInterface): void  $expects */
    private function google(callable $expects): void
    {
        $this->mock(GoogleCalendarService::class, function ($mock) use ($expects) {
            $mock->shouldReceive('ensureValidToken')->andReturnUsing(fn () => $this->validToken);
            $expects($mock);
        });
    }

    private function event(string $name): string
    {
        return route($name, ['subdomain' => $this->role->subdomain, 'eventId' => UrlUtils::encodeId($this->event->id)]);
    }

    private function mapped(array $attrs = []): CalendarSync
    {
        return CalendarSync::create($attrs + ['user_id' => $this->owner->id, 'event_id' => $this->event->id, 'role_id' => $this->role->id, 'google_event_id' => 'g-1', 'google_calendar_id' => 'cal-then']);
    }

    private function syncs(): array
    {
        return CalendarSync::orderBy('id')->get(['user_id', 'event_id', 'role_id', 'google_event_id', 'google_calendar_id'])->toArray();
    }

    public function test_an_event_is_copied_and_remembered(): void
    {
        $this->google(fn ($mock) => $mock->shouldReceive('createEvent')->once()
            ->withArgs(fn ($event, $role, $calendar) => $event->is($this->event) && $role->is($this->role) && $calendar === 'cal-owner')
            ->andReturn(new GoogleEvent(['id' => 'g-new'])));

        $this->actingAs($this->owner)->postJson($this->event('google.calendar.sync_event'))
            ->assertOk()->assertExactJson(['message' => 'Event synced successfully', 'google_event_id' => 'g-new']);

        $this->assertSame([['user_id' => $this->owner->id, 'event_id' => $this->event->id, 'role_id' => $this->role->id, 'google_event_id' => 'g-new', 'google_calendar_id' => 'cal-owner']], $this->syncs());
    }

    /** A copy already made is changed where it was made, or where events go now when that was not kept. */
    public function test_a_copied_event_is_changed_where_it_is(): void
    {
        $sync = $this->mapped();
        $calendars = [];
        $this->google(function ($mock) use (&$calendars) {
            $mock->shouldNotReceive('createEvent');
            $mock->shouldReceive('updateEvent')->twice()
                ->withArgs(function ($event, $id, $role, $calendar) use (&$calendars) {
                    $calendars[] = $calendar;

                    return $event->is($this->event) && $id === 'g-1' && $role->is($this->role);
                })->andReturn(new GoogleEvent(['id' => 'g-1']));
        });

        $this->actingAs($this->owner)->postJson($this->event('google.calendar.sync_event'))->assertOk();
        $sync->update(['google_calendar_id' => null]);
        $this->actingAs($this->owner)->postJson($this->event('google.calendar.sync_event'))->assertOk();

        $this->assertSame(['cal-then', 'cal-owner'], $calendars);
    }

    /** The same person's copy under another schedule is that schedule's: this one makes its own. */
    public function test_a_copy_made_under_another_schedule_is_not_this_ones(): void
    {
        $there = $this->createRole($this->owner);
        $this->mapped(['role_id' => $there->id]);
        $this->google(function ($mock) {
            $mock->shouldNotReceive('updateEvent');
            $mock->shouldReceive('createEvent')->once()->andReturn(new GoogleEvent(['id' => 'g-new']));
        });

        $this->actingAs($this->owner)->postJson($this->event('google.calendar.sync_event'))->assertOk();

        $this->assertSame([[$there->id, 'g-1'], [$this->role->id, 'g-new']], array_map(fn (array $sync) => [$sync['role_id'], $sync['google_event_id']], $this->syncs()));
    }

    public function test_an_event_google_does_not_take_is_not_remembered(): void
    {
        $this->google(fn ($mock) => $mock->shouldReceive('createEvent')->twice()->andReturnUsing(fn () => null, fn () => throw new \RuntimeException('down')));

        foreach ([1, 2] as $time) {
            $this->actingAs($this->owner)->postJson($this->event('google.calendar.sync_event'))
                ->assertStatus(500)->assertExactJson(['error' => 'Failed to sync event']);
        }
        $this->assertSame([], $this->syncs());
    }

    public function test_who_may_copy_an_event(): void
    {
        $this->google(fn ($mock) => $mock->shouldNotReceive('createEvent'));
        $ask = fn (User $user) => $this->actingAs($user)->postJson($this->event('google.calendar.sync_event'));

        $ask($this->createOwner())->assertStatus(400)->assertExactJson(['error' => 'Google Calendar not connected']);
        $ask($this->connect($this->createOwner()))->assertStatus(403)->assertExactJson(['error' => 'Unauthorized']);
        $ask($this->connect($this->owner, self::READ))->assertStatus(422)->assertExactJson(['error' => __('messages.google_needs_edit_access')]);

        $this->connect($this->owner);
        $this->owner->refresh();
        $this->postJson(route('google.calendar.sync_event', ['subdomain' => 'no-such-schedule', 'eventId' => UrlUtils::encodeId($this->event->id)]))
            ->assertStatus(422);
    }

    public function test_an_event_is_not_copied_with_a_token_that_is_gone_or_under_a_schedule_that_is(): void
    {
        $this->google(fn ($mock) => $mock->shouldNotReceive('createEvent'));
        $this->validToken = false;
        $this->actingAs($this->owner)->postJson($this->event('google.calendar.sync_event'))
            ->assertStatus(401)->assertExactJson(['error' => 'Google Calendar token invalid and refresh failed']);

        $this->validToken = true;
        $this->postJson(route('google.calendar.sync_event', ['subdomain' => 'no-such-schedule', 'eventId' => UrlUtils::encodeId($this->event->id)]))
            ->assertStatus(404)->assertExactJson(['error' => 'Role not found']);
        $this->postJson(route('google.calendar.sync_event', ['subdomain' => $this->role->subdomain, 'eventId' => UrlUtils::encodeId(99999999)]))
            ->assertStatus(500);
    }

    public function test_a_copy_is_taken_off_the_calendar_it_is_on(): void
    {
        $this->mapped();
        $other = $this->mapped(['user_id' => $this->createOwner()->id, 'google_event_id' => 'g-2']);
        $this->google(fn ($mock) => $mock->shouldReceive('deleteEvent')->once()->with('g-1', 'cal-then', $this->role->id)->andReturn(true));

        $ask = fn () => $this->actingAs($this->owner)->deleteJson($this->event('google.calendar.unsync_event'))
            ->assertOk()->assertExactJson(['message' => 'Event removed from Google Calendar']);
        $ask();
        $this->assertSame([$other->id], CalendarSync::pluck('id')->all());
        // Nothing left to take off.
        $ask();
    }

    public function test_a_copy_whose_calendar_was_not_kept_is_taken_off_the_one_events_go_to_now(): void
    {
        $this->mapped(['google_calendar_id' => null]);
        $this->google(fn ($mock) => $mock->shouldReceive('deleteEvent')->once()->with('g-1', 'cal-owner', $this->role->id)->andReturn(true));

        $this->actingAs($this->owner)->deleteJson($this->event('google.calendar.unsync_event'))->assertOk();
        $this->assertSame([], $this->syncs());
    }

    public function test_a_copy_google_will_not_give_up_is_still_remembered(): void
    {
        $this->mapped();
        // How the service says no: it answers false, and throws nothing.
        $this->google(fn ($mock) => $mock->shouldReceive('deleteEvent')->once()->andReturn(false));
        $this->validToken = false;
        $this->actingAs($this->owner)->deleteJson($this->event('google.calendar.unsync_event'))->assertStatus(401);

        $this->validToken = true;
        $this->deleteJson($this->event('google.calendar.unsync_event'))->assertStatus(500)->assertExactJson(['error' => 'Failed to remove event']);
        $this->assertCount(1, $this->syncs());

        $this->actingAs($this->createOwner())->deleteJson($this->event('google.calendar.unsync_event'))->assertStatus(400);
        $this->actingAs($this->connect($this->createOwner()))->deleteJson($this->event('google.calendar.unsync_event'))->assertStatus(403);
        $this->actingAs($this->owner)->deleteJson(route('google.calendar.unsync_event', ['subdomain' => 'no-such-schedule', 'eventId' => UrlUtils::encodeId($this->event->id)]))->assertStatus(404);
    }

    private function sync(array $data = [])
    {
        return $this->actingAs($this->owner->fresh())->postJson(route('google.calendar.sync', ['subdomain' => $this->role->subdomain]), $data);
    }

    private function channel(?string $id = 'hook', int $days = 5): void
    {
        $this->role->writeOperationalColumns(['google_webhook_id' => $id, 'google_webhook_resource_id' => $id ? 'res-'.$id : null, 'google_webhook_expires_at' => $id ? now()->addDays($days) : null]);
    }

    public function test_sync_now_goes_the_way_the_schedule_says(): void
    {
        $this->google(function ($mock) {
            $mock->shouldReceive('syncUserEvents')->twice()->withArgs(fn ($user, $role) => $user->is($this->owner) && $role->is($this->role))->andReturn(['sent' => 3]);
            $mock->shouldReceive('syncFromGoogleCalendar')->twice()->withArgs(fn ($user, $role, $calendar) => $user->is($this->owner) && $role->is($this->role) && $calendar === 'cal-owner')->andReturn(['created' => 2]);
        });

        foreach ([
            'to' => [['to' => ['sent' => 3]], false],
            'from' => [['from' => ['created' => 2]], true],
            'both' => [['to' => ['sent' => 3], 'from' => ['created' => 2]], true],
        ] as $direction => [$results, $reload]) {
            $this->role->forceFill(['sync_direction' => $direction])->save();

            $this->sync()->assertOk()->assertExactJson([
                'message' => __('messages.events_synced'), 'sync_direction' => $direction, 'results' => $results, 'reload' => $reload,
            ]);
            $this->assertSame($reload ? trans_choice('messages.calendar_sync_now_waiting', 2, ['count' => '2']) : null, session('message'));
            session()->forget('message');
        }
        $this->assertSame(['both', 'from', 'to'], AuditLog::where('action', AuditService::GOOGLE_CALENDAR_SYNC)->pluck('metadata')->sort()->values()->all());
    }

    /** Reading from Google opens a push channel, once; only sending closes it. */
    public function test_a_new_direction_opens_or_closes_the_push_channel(): void
    {
        $expires = now()->addDays(7)->startOfSecond();
        $this->google(function ($mock) use ($expires) {
            $mock->shouldReceive('syncUserEvents')->andReturn([]);
            $mock->shouldReceive('syncFromGoogleCalendar')->andReturn([]);
            $mock->shouldReceive('createWebhook')->once()->with('cal-owner', route('google.calendar.webhook.handle'))
                ->andReturn(['id' => 'hook', 'resourceId' => 'res', 'expiration' => $expires->getTimestamp() * 1000]);
            $mock->shouldReceive('deleteWebhook')->once()->with('hook', 'res');
        });

        $this->sync(['sync_direction' => 'from'])->assertOk();
        $role = $this->role->fresh();
        $this->assertSame(['from', 'hook', 'res', $expires->getTimestamp()], [$role->sync_direction, $role->google_webhook_id, $role->google_webhook_resource_id, $role->google_webhook_expires_at->getTimestamp()]);

        // One is open already.
        $this->sync(['sync_direction' => 'both'])->assertOk();
        $this->assertSame(['both', 'hook'], [$this->role->fresh()->sync_direction, $this->role->fresh()->google_webhook_id]);

        $this->sync(['sync_direction' => 'to'])->assertOk();
        $role = $this->role->fresh();
        $this->assertSame(['to', null, null, null], [$role->sync_direction, $role->google_webhook_id, $role->google_webhook_resource_id, $role->google_webhook_expires_at]);
        // And none to close.
        $this->sync(['sync_direction' => 'to'])->assertOk();
    }

    /** A channel Google will not open costs the channel, not the sync. */
    public function test_a_channel_that_cannot_be_opened_does_not_stop_the_sync(): void
    {
        $this->google(function ($mock) {
            $mock->shouldReceive('createWebhook')->once()->andThrow(new \RuntimeException('no'));
            $mock->shouldReceive('syncFromGoogleCalendar')->once()->andReturn(['created' => 0]);
        });

        $this->sync(['sync_direction' => 'from'])->assertOk();
        $this->assertSame('from', $this->role->fresh()->sync_direction);
        $this->assertNull($this->role->fresh()->google_webhook_id);
    }

    public function test_a_channel_is_not_opened_or_closed_with_a_token_that_is_gone(): void
    {
        $this->channel();
        $this->google(function ($mock) {
            $mock->shouldNotReceive('createWebhook');
            $mock->shouldNotReceive('deleteWebhook');
        });
        $this->validToken = false;

        // The direction is kept, and the channel's name forgotten, though Google was not told.
        $this->sync(['sync_direction' => 'to'])->assertStatus(401)->assertExactJson(['error' => 'Google Calendar token invalid and refresh failed']);
        $this->assertSame('to', $this->role->fresh()->sync_direction);
        $this->assertNull($this->role->fresh()->google_webhook_id);

        $this->sync(['sync_direction' => 'from'])->assertStatus(401);
        $this->assertSame('from', $this->role->fresh()->sync_direction);
    }

    public function test_what_sync_now_refuses(): void
    {
        $this->google(fn ($mock) => $mock->shouldNotReceive('syncUserEvents'));

        $this->sync()->assertStatus(400)->assertExactJson(['error' => 'Invalid sync direction. Must be "to", "from", or "both"']);
        $this->sync(['sync_direction' => 'sideways'])->assertStatus(400);
        $this->connect($this->owner, self::READ);
        $this->sync(['sync_direction' => 'both'])->assertStatus(422)->assertExactJson(['error' => __('messages.google_needs_edit_access')]);
        $this->assertNull($this->role->fresh()->sync_direction);

        $this->actingAs($this->createOwner())->postJson(route('google.calendar.sync', ['subdomain' => $this->role->subdomain]))->assertStatus(400);
        $this->actingAs($this->owner->fresh())->postJson(route('google.calendar.sync', ['subdomain' => 'no-such-schedule']))
            ->assertStatus(500)->assertExactJson(['error' => 'Failed to sync events']);
    }

    /** What a calendar event deleted at Google does here, one of three words. */
    public function test_sync_now_keeps_the_choice_about_deleted_events(): void
    {
        $this->role->forceFill(['sync_direction' => 'to'])->save();
        $this->google(fn ($mock) => $mock->shouldReceive('syncUserEvents')->andReturn([]));

        $this->sync(['delete_action' => 'cancel'])->assertOk();
        $this->assertSame('cancel', $this->role->fresh()->calendar_delete_action);
        $this->sync(['delete_action' => 'explode'])->assertOk();
        $this->assertSame('cancel', $this->role->fresh()->calendar_delete_action);
    }

    private function member(string $level = 'admin', string $scopes = self::WRITE): User
    {
        $user = $this->connect($this->createOwner(), $scopes);
        $this->role->users()->attach($user->id, ['level' => $level]);

        return $user;
    }

    private function memberSync(User $user, ?string $calendar)
    {
        return $this->actingAs($user)->postJson(route('google.calendar.member_sync', ['subdomain' => $this->role->subdomain]), ['google_calendar_id' => $calendar]);
    }

    private function calendarOf(User $user): ?string
    {
        return RoleUser::where('role_id', $this->role->id)->where('user_id', $user->id)->value('google_calendar_id');
    }

    private function memberAudit(User $user): array
    {
        return AuditLog::where('action', AuditService::GOOGLE_CALENDAR_MEMBER_SYNC)->where('user_id', $user->id)->where('model_id', $this->role->id)->orderBy('id')->pluck('metadata')->all();
    }

    public function test_a_member_chooses_a_calendar_of_their_own(): void
    {
        $member = $this->member('viewer');
        $this->google(fn ($mock) => null);

        $this->memberSync($member, 'cal-member')->assertOk()->assertExactJson(['message' => __('messages.member_sync_enabled')]);
        $this->assertSame('cal-member', $this->calendarOf($member));
        $this->assertSame('cal-owner', $this->calendarOf($this->owner));
        $this->assertSame(['enabled'], $this->memberAudit($member));
    }

    public function test_who_has_a_member_sync(): void
    {
        $this->google(fn ($mock) => null);

        $this->memberSync($this->createOwner(), 'x')->assertStatus(400);
        $this->memberSync($this->owner, 'x')->assertStatus(403);
        $this->memberSync($this->connect($this->createOwner()), 'x')->assertStatus(403);
        $follower = $this->member('follower');
        $this->memberSync($follower, 'x')->assertStatus(403);
        $this->assertNull($this->calendarOf($follower));
        $reader = $this->member('admin', self::READ);
        $this->memberSync($reader, 'x')->assertStatus(422);
        $this->assertNull($this->calendarOf($reader));
        $this->actingAs($reader)->postJson(route('google.calendar.member_sync', ['subdomain' => 'no-such-schedule']))->assertStatus(500)->assertExactJson(['error' => __('messages.sync_error')]);
    }

    /** Turned off, what it put on the member's calendar is taken off again, one failure or not. */
    public function test_a_member_sync_that_is_turned_off_takes_its_events_with_it(): void
    {
        $member = $this->member();
        $this->choose($member, 'cal-member');
        $second = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $third = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);
        $this->mapped(['user_id' => $member->id, 'google_event_id' => 'g-a']);
        $this->mapped(['user_id' => $member->id, 'event_id' => $second->id, 'google_event_id' => 'g-b']);
        $this->mapped(['user_id' => $member->id, 'event_id' => $third->id, 'google_event_id' => null]);
        $owners = $this->mapped();
        $taken = [];
        $this->google(function ($mock) use (&$taken) {
            $mock->shouldReceive('setAccessToken')->once()->withArgs(fn ($token) => $token['access_token'] === 'token' && $token['refresh_token'] === 'refresh' && $token['expires_in'] > 3500 && $token['expires_in'] <= 3600);
            $mock->shouldReceive('deleteEvent')->twice()->andReturnUsing(function ($id, $calendar, $roleId) use (&$taken) {
                $taken[] = [$id, $calendar, $roleId];
                if ($id === 'g-a') {
                    throw new \RuntimeException('gone');
                }

                return true;
            });
        });

        $this->memberSync($member, null)->assertOk()->assertExactJson(['message' => __('messages.member_sync_disabled')]);
        $this->assertSame([['g-a', 'cal-member', $this->role->id], ['g-b', 'cal-member', $this->role->id]], $taken);
        $this->assertSame([$owners->id], CalendarSync::pluck('id')->all());
        $this->assertNull($this->calendarOf($member));
        $this->assertSame(['disabled'], $this->memberAudit($member));
    }

    public function test_a_member_sync_is_turned_off_though_the_token_is_gone_or_the_connection_is_read_only(): void
    {
        $member = $this->member('admin', self::READ);
        $this->choose($member, 'cal-member');
        $this->mapped(['user_id' => $member->id]);
        $this->google(function ($mock) {
            $mock->shouldNotReceive('deleteEvent');
            $mock->shouldNotReceive('setAccessToken');
        });
        $this->validToken = false;

        $this->memberSync($member, null)->assertOk();
        $this->assertSame([], $this->syncs());
        $this->assertNull($this->calendarOf($member));

        // Nothing was on: nothing to take off, and the records are left alone.
        $this->mapped(['user_id' => $member->id]);
        $this->memberSync($member, null)->assertOk();
        $this->assertCount(1, $this->syncs());
    }

    /** A token with no expiry on record is taken to last an hour. */
    public function test_a_token_with_no_expiry_is_taken_to_last_an_hour(): void
    {
        $member = $this->member();
        $member->forceFill(['google_token_expires_at' => null])->save();
        $this->choose($member, 'cal-member');
        $this->google(fn ($mock) => $mock->shouldReceive('setAccessToken')->once()->withArgs(fn ($token) => $token['expires_in'] === 3600));

        $this->memberSync($member->fresh(), null)->assertOk();
    }

    /** Google not answering does not keep the connection, nor what would open it again. */
    public function test_a_connection_is_let_go(): void
    {
        $this->owner->forceFill(['google_id' => 'g-user', 'google_refresh_token' => 'refresh'])->save();
        $this->google(fn ($mock) => $mock->shouldReceive('forgetAuthorization')->once()
            ->withArgs(fn ($user, $tell) => $user->is($this->owner) && $tell === true)->andThrow(new \RuntimeException('down')));

        $this->actingAs($this->owner)->post(route('google.calendar.disconnect'))->assertSessionHas('message');

        $this->assertSame([null, null, null, null], array_values($this->owner->fresh()->only(['google_id', 'google_token', 'google_refresh_token', 'google_token_expires_at'])));
        $this->assertSame(1, AuditLog::where('action', AuditService::GOOGLE_CALENDAR_DISCONNECT)->where('user_id', $this->owner->id)->count());
    }
}
