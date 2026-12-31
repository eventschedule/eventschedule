<?php

namespace Tests\Feature\RouteAccess;

use App\Http\Sessions\CalendarOAuthState;
use App\Models\CalendarSync;
use App\Models\MicrosoftCalendarSync;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use Google\Service\Calendar\Event as GoogleEvent;
use Illuminate\Support\Facades\Http;
use Tests\Support\RouteAccess\World;

/** Google, Outlook and CalDAV: a schedule's sync is its owner's, one's own calendar is one's own. */
class CalendarRoutesTest extends RouteAccessTestCase
{
    private const CALDAV = ['server_url' => 'https://1.1.1.1/dav', 'username' => 'me', 'password' => 'p', 'calendar_url' => 'https://1.1.1.1/dav/cal'];

    protected function settings(): void
    {
        config(['queue.default' => 'database', 'services.google.client_id' => 'google']);
        $token = ['access_token' => 'new', 'refresh_token' => 'new', 'expires_in' => 3600];
        $all = ['ensureValidToken' => true, 'getAccessToken' => $token, 'syncUserEvents' => ['created' => 0], 'deleteEvent' => true];

        $this->mock(GoogleCalendarService::class, fn ($google) => $google->shouldReceive($all + [
            'getAuthUrl' => 'https://google.example/ask', 'getAuthUrlWithForce' => 'https://google.example/ask', 'setAccessToken' => null, 'forgetAuthorization' => null,
            'getCalendars' => [['id' => 'one-of-mine', 'name' => 'Mine']],
            'listImportCalendars' => [['id' => 'one-of-mine', 'name' => 'Mine', 'access' => 'owner', 'primary' => false]],
            'listUpcomingEvents' => ['name' => 'Mine', 'timezone' => 'UTC', 'truncated' => false, 'events' => [[
                'id' => 'g-9', 'summary' => 'Open mic from Google', 'status' => 'confirmed', 'recurrence' => [], 'recurringEventId' => null, 'originalStartTime' => null,
                'start' => ['date' => null, 'dateTime' => now()->addWeek()->toRfc3339String(), 'timeZone' => null], 'end' => ['date' => null, 'dateTime' => now()->addWeek()->addHour()->toRfc3339String(), 'timeZone' => null],
            ]]],
            'createEvent' => new GoogleEvent(['id' => 'g-new']), 'updateEvent' => new GoogleEvent(['id' => 'g-1']),
            'createWebhook' => ['id' => 'w', 'resourceId' => 'r', 'expiration' => now()->addWeek()->getTimestamp() * 1000], 'deleteWebhook' => true, 'syncFromGoogleCalendar' => ['created' => 0],
        ]));
        $this->mock(MicrosoftCalendarService::class, fn ($outlook) => $outlook->shouldReceive($all + [
            'getAuthUrl' => 'https://outlook.example/ask', 'getAuthUrlWithForce' => 'https://outlook.example/ask', 'forgetAuthorization' => null,
            'getCalendars' => [['id' => 'one-of-mine', 'name' => 'Mine']], 'createEvent' => ['id' => 'm-new'], 'updateEvent' => ['id' => 'm-1'],
            'createSubscription' => ['id' => 'w', 'expiration' => null], 'deleteSubscription' => true, 'syncFromMicrosoftCalendar' => ['created' => 0],
        ]));
    }

    protected function furnish(World $world): void
    {
        // Everybody has a calendar of their own connected, so a refusal is about the schedule.
        foreach (User::whereNull('google_token')->get() as $user) {
            $user->forceFill([
                'google_id' => 'g', 'google_token' => 't', 'google_refresh_token' => 'r', 'google_token_expires_at' => now()->addHour(),
                'microsoft_id' => 'm', 'microsoft_token' => 't', 'microsoft_refresh_token' => 'r', 'microsoft_token_expires_at' => now()->addHour(),
            ])->saveQuietly();
        }

        foreach ([$world->role, $world->curator, $world->talent] as $role) {
            $role->forceFill(['caldav_settings' => self::CALDAV, 'caldav_sync_direction' => 'to'])->saveQuietly();
        }
        $role = $world->role;
        $role->forceFill(['sync_direction' => 'to'])->saveQuietly();

        // Everybody who ever could has a copy of the event in their own calendar.
        foreach (['owner', 'admin', 'viewer'] as $who) {
            $copy = ['user_id' => $world->{$who}->id, 'event_id' => $world->event->id, 'role_id' => $role->id];
            CalendarSync::create($copy + ['google_event_id' => 'g-1', 'google_calendar_id' => 'c']);
            MicrosoftCalendarSync::create($copy + ['microsoft_event_id' => 'm-1', 'microsoft_calendar_id' => 'c']);
        }
    }

    public static function asks(): array
    {
        $dav = '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:response><d:href>/dav/cal/</d:href><d:propstat><d:prop><d:displayname>One of mine</d:displayname><d:resourcetype><c:calendar/></d:resourcetype></d:prop></d:propstat></d:response></d:multistatus>';
        $server = ['json' => true, 'http' => ['1.1.1.1/*' => Http::response($dav, 207)]];
        $login = array_diff_key(self::CALDAV, ['calendar_url' => 1]);
        $schedule = fn (array $more = []) => fn (World $at) => ['to' => ['subdomain' => $at->role->subdomain], 'json' => true] + $more;
        // One event, into the calendar of whoever asks: the team of any schedule it is on, a curator that lists it too.
        $team = ['json' => true, 'may' => ['owner', 'admin', 'viewer'], 'not' => ['guest', 'stranger', 'follower', 'removed']];
        $event = fn (?string $forget = null) => fn (World $at, World $its) => ['to' => ['subdomain' => $at->role->subdomain, 'eventId' => $its->hash('event')], 'first' => fn () => $forget && $forget::query()->delete()] + $team;
        $asks = fn (string $where) => fn () => ['gives' => $where.'.example'];
        $back = fn (string $state) => fn () => ['with' => ['code' => 'c', 'state' => 's'], 'session' => [$state => 's']];

        return [
            'GET /google-calendar/redirect' => $asks('google'),
            'GET /google-calendar/reauthorize' => $asks('google'),
            'GET /google-calendar/callback' => $back(CalendarOAuthState::GOOGLE),
            'POST /google-calendar/disconnect' => fn () => [],
            'GET /google-calendar/calendars' => fn () => ['json' => true, 'gives' => 'one-of-mine'],
            'GET /google-calendar/import/{subdomain}/calendars' => $schedule(['gives' => 'one-of-mine']),
            'POST /google-calendar/import/{subdomain}/events' => $schedule(['with' => ['calendar_id' => 'one-of-mine'], 'gives' => 'Open mic from Google']),
            'POST /google-calendar/sync/{subdomain}' => $schedule(['with' => ['sync_direction' => 'both', 'delete_action' => 'cancel']]),
            'POST /google-calendar/force-sync-to-google/{subdomain}' => $schedule(),
            'POST /google-calendar/member-sync/{subdomain}' => $schedule(['with' => ['google_calendar_id' => 'c'], 'may' => ['admin', 'viewer'], 'not' => ['guest', 'stranger', 'follower', 'removed', 'owner', 'rival']]),
            'POST /google-calendar/sync-event/{subdomain}/{eventId}' => $event(CalendarSync::class),
            'DELETE /google-calendar/unsync-event/{subdomain}/{eventId}' => $event(),

            'GET /microsoft-calendar/redirect' => $asks('outlook'),
            'GET /microsoft-calendar/reauthorize' => $asks('outlook'),
            'GET /microsoft-calendar/callback' => $back(CalendarOAuthState::MICROSOFT),
            'POST /microsoft-calendar/disconnect' => fn () => [],
            'GET /microsoft-calendar/calendars' => fn () => ['json' => true, 'gives' => 'one-of-mine'],
            'POST /microsoft-calendar/sync/{subdomain}' => $schedule(['with' => ['sync_direction' => 'both']]),
            'POST /microsoft-calendar/sync-event/{subdomain}/{eventId}' => $event(MicrosoftCalendarSync::class),
            'DELETE /microsoft-calendar/unsync-event/{subdomain}/{eventId}' => $event(),

            'POST /caldav/test-connection' => fn () => ['with' => $login] + $server,
            'POST /caldav/discover-calendars' => fn () => ['with' => $login] + $server,
            'POST /caldav/settings/{subdomain}' => $schedule(['with' => ['sync_direction' => 'both', 'username' => 'another'] + self::CALDAV] + $server),
            'DELETE /caldav/disconnect/{subdomain}' => $schedule(),
            'PATCH /caldav/sync-direction/{subdomain}' => $schedule(['with' => ['sync_direction' => 'both']]),
            'POST /caldav/sync/{subdomain}' => $schedule($server + ['first' => fn () => Role::query()->update(['caldav_sync_token' => null])]),
        ];
    }
}
