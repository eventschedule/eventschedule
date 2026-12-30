<?php

namespace Tests\Feature;

use App\Models\CalendarSync;
use App\Models\Event;
use App\Models\MicrosoftCalendarSync;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\CalDAVService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Events\EventCalendarSync;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Google\Service\Calendar\Event as GoogleEvent;
use Google\Service\Calendar\EventDateTime;
use Google\Service\Calendar\Events;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a schedule's calendar may write. A calendar with two-way sync holds a copy of every event on
 * the schedule, and a copy changed there is written back over the event: so only over the events the
 * schedule's owner could edit in the event's own form (EventCalendarSync::takesChangesFrom()). An
 * event a curator lists, or one a venue turned down, is somebody else's, and its copy is a copy.
 *
 * Every road is asked: the provider's webhook, the scheduled pull, and the owner's Sync button, which
 * is the first sync too. The provider is a script of answers.
 */
class CalendarOthersEventsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const COLUMNS = ['google' => 'sync_direction', 'microsoft' => 'microsoft_sync_direction', 'caldav' => 'caldav_sync_direction'];

    private Carbon $at;

    /** @var array<int, array> what the calendar holds: id, name, about, at, hours, place */
    public array $entries = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.hosted' => true, 'services.google.backend' => '', 'services.google.webhook_secret' => 'secret',
            'services.microsoft.client_id' => 'x', 'services.microsoft.client_secret' => 'x', 'services.microsoft.webhook_secret' => 'secret',
        ]);
        Http::preventStrayRequests();
        Http::fake(['graph.microsoft.com/*' => fn ($request) => $this->outlook($request)]);
        $this->at = now()->addDays(5)->setTime(18, 0)->startOfMinute();

        $test = $this;
        $this->app->bind(GoogleCalendarService::class, fn () => new class($test) extends GoogleCalendarService
        {
            public function __construct(CalendarOthersEventsTest $test)
            {
                parent::__construct();
                $this->calendarService = (object) ['events' => new class($test)
                {
                    public function __construct(private CalendarOthersEventsTest $test) {}

                    public function listEvents()
                    {
                        $page = new Events;
                        $page->setItems(array_map($this->test->googleEntry(...), $this->test->entries));
                        $page->setNextSyncToken('next');

                        return $page;
                    }
                }];
            }

            // The webhook hands the token over again, which would put Google's own calendar back.
            public function setAccessToken(array $token): void {}

            public function refreshTokenIfNeeded(User $user): bool
            {
                return true;
            }
        });
        $this->app->bind(CalDAVService::class, function () {
            $service = Mockery::mock(CalDAVService::class, [])->makePartial()->shouldAllowMockingProtectedMethods();
            $service->shouldReceive('getEventsFromCalDAV')->andReturnUsing(fn () => array_map(fn ($entry) => [
                'uid' => $entry['id'], 'etag' => md5(serialize($entry)), 'summary' => $entry['name'], 'description' => $entry['about'], 'location' => $entry['place'],
                'start' => $entry['at']->copy(), 'end' => $entry['at']->copy()->addHours($entry['hours']), 'duration' => $entry['hours'], 'attendees' => [],
            ], $this->entries));
            $service->shouldReceive('hasChanges')->andReturn(true);

            return $service;
        });
    }

    public function googleEntry(array $entry): GoogleEvent
    {
        $google = new GoogleEvent;
        $google->setId($entry['id']);
        $google->setStatus('confirmed');
        $google->setSummary($entry['name']);
        $google->setDescription($entry['about']);
        $google->setLocation($entry['place']);
        $start = new EventDateTime;
        $start->setDateTime($entry['at']->toRfc3339String());
        $google->setStart($start);
        $end = new EventDateTime;
        $end->setDateTime($entry['at']->copy()->addHours($entry['hours'])->toRfc3339String());
        $google->setEnd($end);

        return $google;
    }

    private function outlook($request)
    {
        if ($request->method() !== 'GET') {
            return Http::response(['id' => 'pushed', 'onlineMeeting' => ['joinUrl' => 'https://teams.example/join']], 201);
        }

        return Http::response(['value' => array_map(fn ($entry) => [
            'id' => $entry['id'], 'subject' => $entry['name'], 'body' => ['contentType' => 'text', 'content' => $entry['about']],
            'location' => ['displayName' => $entry['place']],
            'start' => ['dateTime' => $entry['at']->copy()->utc()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $entry['at']->copy()->utc()->addHours($entry['hours'])->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
        ], $this->entries), '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/delta?at=next']);
    }

    /** A schedule whose calendar is read, and its owner. */
    private function reads(string $provider, string $type, ?User $owner = null, array $attrs = []): Role
    {
        $owner ??= $this->createOwner();
        $owner->forceFill(['google_token' => 'g', 'google_refresh_token' => 'g', 'google_token_expires_at' => now()->addHour(),
            'microsoft_token' => 'm', 'microsoft_refresh_token' => 'm', 'microsoft_token_expires_at' => now()->addHour()])->save();
        $role = $this->createRole($owner, $type, $attrs + ['sync_direction' => null, self::COLUMNS[$provider] => 'from']);
        $role->forceFill([
            'caldav_settings' => $provider === 'caldav' ? ['server_url' => 'https://dav.example.org', 'username' => 'me@example.org', 'password' => 'p', 'calendar_url' => 'https://dav.example.org/cal'] : null,
            'google_webhook_id' => 'g'.$role->id, 'google_webhook_resource_id' => 'r'.$role->id, 'microsoft_webhook_id' => 'm'.$role->id,
        ])->save();

        return $role->fresh();
    }

    private function gala(array $attrs = []): Event
    {
        $home = $this->createRole($this->createOwner(), 'talent');

        return $this->createEvent($home, $attrs + ['name' => 'Gala', 'description' => 'A real night', 'creator_role_id' => $home->id,
            'starts_at' => $this->at->format('Y-m-d H:i:s'), 'duration' => 2])->fresh();
    }

    /** The schedule's calendar holds the event's copy, changed in everything a sync writes. */
    private function changedCopy(string $provider, Role $role, Event $event, bool $known = true): void
    {
        if ($known) {
            match ($provider) {
                'google' => CalendarSync::create(['user_id' => $role->user_id, 'event_id' => $event->id, 'role_id' => $role->id, 'google_event_id' => 'copy', 'google_calendar_id' => 'primary']),
                'microsoft' => MicrosoftCalendarSync::create(['user_id' => $role->user_id, 'event_id' => $event->id, 'role_id' => $role->id, 'microsoft_event_id' => 'copy']),
                'caldav' => (new EventCalendarSync($event))->setCalDAVEventUidForRole($role->id, 'copy'),
            };
        }
        $this->entries = [$this->entry()];
    }

    private function entry(array $extra = []): array
    {
        return $extra + ['id' => 'copy', 'name' => 'Rewritten', 'about' => 'Other words', 'at' => $this->at->copy()->addDays(20), 'hours' => 5, 'place' => '12 Other Street, Springfield'];
    }

    private function pull(string $provider, Role $role, string $road = 'command'): void
    {
        Cache::flush();
        app()->forgetInstance('userRoles');

        if ($road === 'webhook' && $provider === 'google') {
            $this->post('/google-calendar/webhook', [], ['X-Goog-Channel-Token' => 'secret', 'X-Goog-Channel-ID' => 'g'.$role->id, 'X-Goog-Resource-ID' => 'r'.$role->id])->assertOk();
        } elseif ($road === 'webhook') {
            $this->postJson('/microsoft-calendar/webhook', ['value' => [['clientState' => 'secret', 'subscriptionId' => 'm'.$role->id]]])->assertSuccessful();
        } elseif ($road === 'button') {
            $this->actingAs($role->user->fresh())->postJson(['google' => '/google-calendar', 'microsoft' => '/microsoft-calendar', 'caldav' => '/caldav'][$provider].'/sync/'.$role->subdomain)->assertOk();
        } else {
            $this->artisan($provider.':sync', ['--role' => $role->id])->assertSuccessful();
        }
    }

    /** Everything a sync writes of an event. */
    private function facts(Event $event): array
    {
        $event = $event->fresh();

        return [$event->name, $event->description, $event->description_html, $event->starts_at, $event->duration, $event->event_url, (bool) $event->is_cancelled, (bool) $event->is_draft,
            DB::table('event_role')->where('event_id', $event->id)->orderBy('role_id')->pluck('is_accepted', 'role_id')->all()];
    }

    public static function roads(): array
    {
        return [
            'Google, webhook' => ['google', 'webhook'], 'Google, scheduled' => ['google', 'command'], 'Google, Sync button' => ['google', 'button'],
            'Outlook, webhook' => ['microsoft', 'webhook'], 'Outlook, scheduled' => ['microsoft', 'command'], 'Outlook, Sync button' => ['microsoft', 'button'],
            'CalDAV, scheduled' => ['caldav', 'command'], 'CalDAV, Sync button' => ['caldav', 'button'],
        ];
    }

    public static function providers(): array
    {
        return ['Google' => ['google'], 'Outlook' => ['microsoft'], 'CalDAV' => ['caldav']];
    }

    /** The real listing: anybody's curator, nobody asked. */
    private function listed(string $provider, Event $event, array $attrs = []): Role
    {
        $curator = $this->reads($provider, 'curator', null, $attrs);
        app()->forgetInstance('userRoles');
        $this->actingAs($curator->user->fresh())->post(route('event.curate', ['subdomain' => $curator->subdomain, 'hash' => UrlUtils::encodeId($event->id)]));
        $this->assertTrue($event->roles()->where('roles.id', $curator->id)->exists(), 'the curator lists it');
        auth()->logout();

        return $curator;
    }

    #[DataProvider('roads')]
    public function test_a_curators_calendar_does_not_write_an_event_it_lists(string $provider, string $road): void
    {
        $event = $this->gala();
        $curator = $this->listed($provider, $event);
        $before = $this->facts($event);
        $this->changedCopy($provider, $curator, $event);
        $events = Event::count();
        $schedules = Role::count();

        $this->pull($provider, $curator, $road);

        $this->assertSame($before, $this->facts($event));
        $this->assertSame([$events, $schedules], [Event::count(), Role::count()], 'nor made a second copy, or a place for it');

        // The same read of the schedule that owns it writes it, so the entry was read.
        $home = Role::find($event->creator_role_id);
        $this->assertSame('Rewritten', $this->rewrittenByItsOwn($provider, $home, $event, $road));
    }

    private function rewrittenByItsOwn(string $provider, Role $home, Event $event, string $road): string
    {
        $twin = $this->reads($provider, 'talent', $home->user);
        $event->forceFill(['creator_role_id' => $twin->id])->saveQuietly();
        $event->roles()->attach($twin->id, ['is_accepted' => true]);
        $this->changedCopy($provider, $twin, $event->fresh());
        $this->pull($provider, $twin, $road);

        return $event->fresh()->name;
    }

    #[DataProvider('providers')]
    public function test_an_entry_found_by_its_name_and_time_is_the_copy_from_then_on(string $provider): void
    {
        $event = $this->gala();
        $curator = $this->listed($provider, $event);
        $before = $this->facts($event);
        $this->entries = [$this->entry(['name' => 'Gala', 'at' => $this->at->copy()])];
        $events = Event::count();

        $this->pull($provider, $curator);
        $this->assertSame($before, $this->facts($event), 'its text, length and place are the event\'s own');
        $this->assertSame($events, Event::count());

        if ($provider !== 'caldav') {
            $this->entries = [$this->entry()];
            $this->pull($provider, $curator);
            $this->assertSame($before, $this->facts($event));
            $this->assertSame($events, Event::count(), 'nor a second copy once it is changed');
        }
    }

    #[DataProvider('providers')]
    public function test_a_changed_copy_is_settled_by_one_read(string $provider): void
    {
        $event = $this->gala();
        $curator = $this->listed($provider, $event);
        $this->changedCopy($provider, $curator, $event);
        $this->pull($provider, $curator);

        $written = [];
        DB::listen(function ($query) use (&$written) {
            if (preg_match('/^\s*(insert|update|delete)\b.*`?(events|event_role|calendar_syncs|microsoft_calendar_syncs)`?/i', $query->sql)) {
                $written[] = $query->sql;
            }
        });
        $this->pull($provider, $curator);

        $this->assertSame([], $written);
        if ($provider === 'caldav') {
            $this->assertSame(md5(serialize($this->entries[0])), DB::table('event_role')->where('event_id', $event->id)->where('role_id', $curator->id)->value('caldav_event_etag'));
        }
    }

    #[DataProvider('providers')]
    public function test_a_schedule_that_said_no_has_no_say(string $provider): void
    {
        foreach (['venue', 'talent'] as $type) {
            $event = $this->gala();
            $role = $this->reads($provider, $type);
            $event->roles()->attach($role->id, ['is_accepted' => false]);
            $before = $this->facts($event);
            $this->changedCopy($provider, $role, $event->fresh());

            $this->pull($provider, $role);

            $this->assertSame($before, $this->facts($event), $type);
        }
    }

    #[DataProvider('providers')]
    public function test_the_calendars_that_wrote_an_event_still_do(string $provider): void
    {
        $cases = [
            'its own schedule' => function () use ($provider) {
                $role = $this->reads($provider, 'talent');
                $event = $this->gala(['creator_role_id' => $role->id, 'user_id' => $role->user_id]);
                $event->roles()->sync([$role->id => ['is_accepted' => true]]);

                return [$role, $event];
            },
            'a curator\'s own event' => function () use ($provider) {
                $role = $this->reads($provider, 'curator');
                $event = $this->gala(['creator_role_id' => $role->id, 'user_id' => $role->user_id]);
                $event->roles()->sync([$role->id => ['is_accepted' => true]]);

                return [$role, $event];
            },
            'the venue it is at' => fn () => $this->takingPart($provider, 'venue'),
            'a performer on it' => fn () => $this->takingPart($provider, 'talent'),
            'a curator of the person who runs it' => function () use ($provider) {
                $event = $this->gala();
                $role = $this->reads($provider, 'curator', Role::find($event->creator_role_id)->user);
                $event->roles()->attach($role->id, ['is_accepted' => true]);

                return [$role, $event];
            },
            'an old event with no schedule on record' => function () use ($provider) {
                $role = $this->reads($provider, 'venue');
                $event = $this->gala(['creator_role_id' => null, 'user_id' => $role->user_id]);
                $event->roles()->sync([$role->id => ['is_accepted' => true]]);

                return [$role, $event];
            },
        ];

        foreach ($cases as $who => $make) {
            [$role, $event] = $make();
            $this->changedCopy($provider, $role, $event->fresh());
            $this->pull($provider, $role);

            $event = $event->fresh();
            $this->assertSame(['Rewritten', 'Other words', $this->at->copy()->addDays(20)->format('Y-m-d H:i:s'), 5], [$event->name, trim((string) $event->description), $event->starts_at, (int) $event->duration], $who);
        }
    }

    private function takingPart(string $provider, string $type): array
    {
        $event = $this->gala();
        $role = $this->reads($provider, $type);
        $event->roles()->attach($role->id, ['is_accepted' => true]);

        return [$role, $event];
    }

    #[DataProvider('providers')]
    public function test_a_location_still_becomes_the_place_of_the_schedules_own_event_and_new_entries_come_in(string $provider): void
    {
        $role = $this->reads($provider, 'talent');
        $event = $this->gala(['creator_role_id' => $role->id, 'user_id' => $role->user_id]);
        $event->roles()->sync([$role->id => ['is_accepted' => true]]);
        $this->changedCopy($provider, $role, $event->fresh());
        $this->entries[] = $this->entry(['id' => 'new', 'name' => 'Matinee', 'at' => $this->at->copy()->addDays(3)]);

        $this->pull($provider, $role);

        $this->assertTrue($event->fresh()->roles()->where('type', 'venue')->exists());
        $new = Event::where('name', 'Matinee')->sole();
        $this->assertSame([(int) $role->id, 5], [(int) $new->creator_role_id, (int) $new->duration]);

        // A curator reads new entries in beside what it lists.
        $curator = $this->listed($provider, $this->gala());
        $this->entries = [$this->entry(['id' => 'mine', 'name' => 'Walking tour'])];
        $this->pull($provider, $curator);
        $this->assertSame((int) $curator->id, (int) Event::where('name', 'Walking tour')->sole()->creator_role_id);
    }

    public function test_a_teams_link_is_kept_only_on_the_schedules_own_event(): void
    {
        $event = $this->gala(['event_url' => null]);
        $curator = $this->listed('microsoft', $event, ['microsoft_create_teams_meetings' => true]);
        $service = app(MicrosoftCalendarService::class);
        $service->ensureValidToken($curator->user->fresh());
        $this->assertSame('pushed', $service->createEvent($event->fresh(), $curator)['id'] ?? null);
        $this->assertNull($event->fresh()->event_url);

        $role = $this->reads('microsoft', 'talent', null, ['microsoft_create_teams_meetings' => true]);
        $own = $this->gala(['event_url' => null, 'creator_role_id' => $role->id, 'user_id' => $role->user_id]);
        $own->roles()->sync([$role->id => ['is_accepted' => true]]);
        $service->ensureValidToken($role->user->fresh());
        $service->createEvent($own->fresh(), $role);
        $this->assertSame('https://teams.example/join', $own->fresh()->event_url);
    }

    /**
     * A sold event stays in the name of whoever made it when they leave the team, and it is still not
     * theirs to end: a copy deleted in their own curator's calendar takes it off that curator.
     */
    public function test_a_deleted_copy_ends_an_event_only_for_the_people_who_run_it(): void
    {
        $curator = $this->reads('google', 'curator', null, ['calendar_delete_action' => 'cancel']);
        $event = $this->gala(['user_id' => $curator->user_id]);
        $event->roles()->attach($curator->id, ['is_accepted' => true]);

        $this->assertSame('detached', (new EventCalendarSync($event->fresh()))->applyInboundDeletion('cancel', $curator));
        $this->assertFalse((bool) $event->fresh()->is_cancelled);

        // Taken off its own schedule's list, it is still that schedule's.
        $event->roles()->sync([$curator->id => ['is_accepted' => true]]);
        $this->assertSame('detached', (new EventCalendarSync($event->fresh()))->applyInboundDeletion('delete', $curator));
        $this->assertNotNull($event->fresh());

        $home = Role::find($event->creator_role_id);
        $event->roles()->attach($home->id, ['is_accepted' => true]);
        $this->assertSame('cancelled', (new EventCalendarSync($event->fresh()))->applyInboundDeletion('cancel', $home));
    }
}
