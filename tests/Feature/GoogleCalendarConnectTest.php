<?php

namespace Tests\Feature;

use App\Jobs\SyncEventToGoogleCalendar;
use App\Models\Event;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\GoogleCalendarService;
use App\Utils\UrlUtils;
use Google\Service\Calendar;
use Google\Service\Exception;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Psr\Http\Message\RequestInterface;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Google Calendar as a place to bring events in from, on the import page.
 *
 * Somebody who only wants to copy their events over is asked for read access, not for the right
 * to edit their calendar, and is brought back to the page they started on whatever happens at
 * Google. What the connection was granted is recorded, so a read-only one is never asked to
 * write. Google itself is faked throughout: no test here leaves the machine.
 */
class GoogleCalendarConnectTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /**
     * The identity scopes as Google's token endpoint names them. "email" and "profile" are what
     * is asked for; what comes back is their long forms.
     */
    private const IDENTITY = 'https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/userinfo.profile openid';

    private const READ = Calendar::CALENDAR_READONLY.' '.self::IDENTITY;

    private const ACCOUNT = '110169484474386276334';

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'client-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'secret',
            'services.google.redirect' => 'https://app.test/google-calendar/callback',
        ]);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['timezone' => 'America/New_York']);
        $this->actingAs($this->owner);
    }

    private function connect(User $user, ?string $scopes): User
    {
        $user->forceFill([
            'google_token' => 'token-'.$user->id,
            'google_refresh_token' => 'refresh-'.$user->id,
            'google_token_expires_at' => now()->addHour(),
            'google_token_scopes' => $scopes,
        ])->save();

        return $user->fresh();
    }

    private function scopesAskedFor(string $location): array
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return explode(' ', $query['scope'] ?? '');
    }

    private function importPage(?Role $role = null): string
    {
        return route('event.show_import_ai', ['subdomain' => ($role ?? $this->role)->subdomain, 'source' => 'google']);
    }

    private function settings(): string
    {
        return route('profile.edit').'#section-google-calendar';
    }

    private function returning(string $from = 'import', ?int $at = null, ?Role $role = null): array
    {
        return [
            'google_oauth_state' => 'state-1',
            'google_oauth_return' => ['role_id' => ($role ?? $this->role)->id, 'from' => $from, 'at' => $at ?? now()->getTimestamp()],
        ];
    }

    /**
     * Put a fake in Google's place. A route keeps the controller it first built, and with it the
     * service of that moment, so a fake set after a request to the same route would be ignored
     * and the real client would be called: the controllers are dropped first.
     */
    private function fakeGoogle(\Closure $expectations)
    {
        $this->freshControllers();

        return $this->mock(GoogleCalendarService::class, $expectations);
    }

    private function freshControllers(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }
    }

    private function googleAnswers(array $token): void
    {
        $this->fakeGoogle(function ($mock) use ($token) {
            $mock->shouldReceive('getAccessToken')->andReturn($token);
        });
    }

    private function token(string $scope): array
    {
        return [
            'access_token' => 'fresh-access',
            'refresh_token' => 'fresh-refresh',
            'expires_in' => 3600,
            'scope' => $scope,
            'token_type' => 'Bearer',
            'id_token' => $this->idToken(['sub' => self::ACCOUNT, 'email' => 'owner@example.com', 'name' => 'Owner']),
            'created' => time(),
        ];
    }

    /** An id token as Google signs one: three base64url parts. Only the middle one is read. */
    private function idToken(array $claims): string
    {
        $part = fn (array $data) => rtrim(strtr(base64_encode(json_encode($data, JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');

        return $part(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$part($claims).'.signature';
    }

    /** A refusal as Google's API client raises one. */
    private function googleError(int $code, string $reason, string $message): Exception
    {
        $errors = [['domain' => 'global', 'reason' => $reason, 'message' => $message]];

        return new Exception(json_encode(['error' => ['code' => $code, 'message' => $message, 'errors' => $errors]]), $code, null, $errors);
    }

    /** The real service, with "Google" answering from a list of pages. Returns what was asked. */
    private function serviceReadingPages(array $pages, array &$asked): GoogleCalendarService
    {
        $service = new GoogleCalendarService;
        $handler = function (RequestInterface $request) use (&$pages, &$asked) {
            parse_str($request->getUri()->getQuery(), $query);
            $asked[] = $query;

            return Create::promiseFor(new Response(200, ['Content-Type' => 'application/json'], json_encode(array_shift($pages) ?? ['items' => []])));
        };
        (fn () => $this->client->setHttpClient(new Client(['handler' => HandlerStack::create($handler)])))->call($service);
        $service->setAccessToken(['access_token' => 'token', 'refresh_token' => 'refresh', 'expires_in' => 3000]);

        return $service;
    }

    private function entry(array $overrides = []): array
    {
        return array_merge([
            'id' => 'evt-'.substr(md5(json_encode($overrides)), 0, 8),
            'status' => 'confirmed',
            'summary' => 'Untitled',
            'description' => null,
            'location' => null,
            'visibility' => null,
            'eventType' => 'default',
            'start' => ['date' => null, 'dateTime' => now('America/New_York')->addDays(5)->setTime(19, 0)->toRfc3339String(), 'timeZone' => 'America/New_York'],
            'end' => ['date' => null, 'dateTime' => now('America/New_York')->addDays(5)->setTime(21, 0)->toRfc3339String(), 'timeZone' => 'America/New_York'],
            'recurrence' => [],
            'recurringEventId' => null,
            'originalStartTime' => null,
        ], $overrides);
    }

    public function test_connecting_from_the_import_page_asks_google_to_read_and_nothing_more(): void
    {
        $response = $this->get(route('google.calendar.redirect', ['from' => 'import', 'subdomain' => $this->role->subdomain]));

        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/', $location);
        $asked = $this->scopesAskedFor($location);
        $this->assertContains(Calendar::CALENDAR_READONLY, $asked);
        $this->assertNotContains(Calendar::CALENDAR_EVENTS, $asked);
        $this->assertNotContains(Calendar::CALENDAR, $asked);
        // Asking for less never takes away what the account already granted.
        $this->assertStringContainsString('include_granted_scopes=true', $location);

        $response->assertSessionHas('google_oauth_return', fn ($return) => $return['role_id'] === $this->role->id && $return['from'] === 'import');

        // Account settings and a schedule's settings ask for what the standing sync needs.
        foreach ([[], ['from' => 'settings', 'subdomain' => $this->role->subdomain]] as $query) {
            $asked = $this->scopesAskedFor($this->get(route('google.calendar.redirect', $query))->headers->get('Location'));
            $this->assertContains(Calendar::CALENDAR_EVENTS, $asked);
            $this->assertContains(Calendar::CALENDAR_READONLY, $asked);
        }
    }

    public function test_another_account_is_offered_only_while_nothing_is_synced(): void
    {
        $choose = ['from' => 'import', 'subdomain' => $this->role->subdomain, 'choose' => 1];

        $this->assertStringContainsString('select_account', $this->get(route('google.calendar.redirect', $choose))->headers->get('Location'));

        // A schedule of theirs runs on this connection: another account would take it over.
        $synced = $this->createRole($this->owner, 'talent');
        $synced->forceFill(['sync_direction' => 'from'])->save();
        $this->freshControllers();

        $this->assertStringNotContainsString('select_account', $this->get(route('google.calendar.redirect', $choose))->headers->get('Location'));
    }

    public function test_one_request_for_another_account_does_not_colour_the_next(): void
    {
        // The Google client keeps what it was last told, and one service can outlive a request.
        $service = app(GoogleCalendarService::class);

        $this->assertStringContainsString('select_account', $service->getAuthUrl('state', true, true));
        $next = $service->getAuthUrl('state', true, false);
        $this->assertStringNotContainsString('select_account', $next);
        $this->assertStringContainsString('prompt=consent', $next);

        // Nor does a read-only request leave the next one read-only.
        $this->assertContains(Calendar::CALENDAR_EVENTS, $this->scopesAskedFor($service->getAuthUrl('state')));

        // Nor does naming an account name it for whoever is next.
        $this->assertStringContainsString('login_hint='.self::ACCOUNT, $service->getAuthUrl('state', true, false, self::ACCOUNT));
        $this->assertStringNotContainsString('login_hint', $service->getAuthUrl('state', true, false));
    }

    public function test_google_is_told_which_account_is_already_connected(): void
    {
        $hint = function (array $query): ?string {
            $this->freshControllers();
            parse_str((string) parse_url($this->get(route('google.calendar.redirect', $query))->headers->get('Location'), PHP_URL_QUERY), $asked);

            return $asked['login_hint'] ?? null;
        };
        $import = ['from' => 'import', 'subdomain' => $this->role->subdomain];

        // Nothing connected: nobody to name, and Google asks which account as it always did.
        $this->assertNull($hint($import));

        // With two accounts signed in Google offers both. Picking the other one would put its
        // token where every synced schedule of this person reads from.
        $this->connect($this->owner, self::READ);
        $this->owner->forceFill(['google_id' => self::ACCOUNT])->save();
        $this->assertSame(self::ACCOUNT, $hint($import));
        $this->assertSame(self::ACCOUNT, $hint(['from' => 'settings', 'subdomain' => $this->role->subdomain]));
        $this->assertSame(self::ACCOUNT, $hint([]));

        // Asking for another account is asking not to be steered to this one.
        $this->assertNull($hint($import + ['choose' => 1]));

        // A grant that was withdrawn leaves the id behind and no connection: nobody to name.
        $this->owner->forceFill(['google_token' => null, 'google_refresh_token' => null])->save();
        $this->assertNull($hint($import));
    }

    public function test_the_way_back_is_remembered_only_for_the_persons_own_schedule(): void
    {
        $theirs = $this->createRole($this->createOwner(), 'venue');
        $this->followRole($this->owner, $theirs, 'admin');

        // Somebody else's schedule, even as its admin: the connection is the owner's.
        $response = $this->get(route('google.calendar.redirect', ['from' => 'import', 'subdomain' => $theirs->subdomain]));
        $response->assertSessionMissing('google_oauth_return');
        $this->assertContains(Calendar::CALENDAR_EVENTS, $this->scopesAskedFor($response->headers->get('Location')));

        // A place that is not on the list, and an address, are not places to come back to.
        foreach (['somewhere', 'https://evil.example/'] as $from) {
            $this->get(route('google.calendar.redirect', ['from' => $from, 'subdomain' => $this->role->subdomain]))
                ->assertSessionMissing('google_oauth_return');
        }

        // A remembered schedule that is not theirs by the time Google answers lands in settings.
        $this->googleAnswers($this->token(self::READ));
        $this->withSession($this->returning('import', null, $theirs))
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']))
            ->assertRedirect($this->settings());
    }

    public function test_google_brings_the_person_back_to_the_import_page_and_what_was_granted_is_kept(): void
    {
        $this->googleAnswers($this->token(self::READ));

        $response = $this->withSession($this->returning())
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']));

        $response->assertRedirect($this->importPage());
        // The page opens on the calendars: there is nothing to announce.
        $response->assertSessionMissing('google_import_error')->assertSessionMissing('message');

        $owner = $this->owner->fresh();
        $this->assertSame('fresh-access', $owner->google_token);
        $this->assertSame(self::READ, $owner->google_token_scopes);
        $this->assertFalse($owner->googleCanWrite());

        // The way back is used once.
        $response->assertSessionMissing('google_oauth_return');
    }

    public function test_the_google_account_is_read_from_its_id_token_whatever_its_name(): void
    {
        // A token's payload is base64url. A name with a letter outside ASCII is enough to put
        // a "-" or "_" in it, and read as plain base64 the payload stopped being JSON: the
        // account was stored with no id.
        $idToken = $this->idToken(['sub' => '110169484474386276334', 'email' => 'owner@example.com', 'name' => 'Олег Петров ???>>>']);
        $this->assertMatchesRegularExpression('/[-_]/', explode('.', $idToken)[1]);

        $this->googleAnswers(['id_token' => $idToken] + $this->token(self::READ));
        $this->withSession($this->returning())
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']))
            ->assertRedirect($this->importPage());

        $this->assertSame('110169484474386276334', $this->owner->fresh()->google_id);
    }

    public function test_a_grant_that_cannot_list_calendars_is_not_a_connection_for_the_import_page(): void
    {
        $working = $this->connect($this->owner, null);
        $callback = route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']);

        // The full request asks for two calendar permissions and Google lets a person tick
        // either alone. "Edit events" by itself cannot list calendars (403), which is the first
        // thing the import page does. Compared as a substring it passed: it contains "calendar".
        $editOnly = Calendar::CALENDAR_EVENTS.' '.self::IDENTITY;
        foreach ([$editOnly, 'https://www.googleapis.com/auth/calendar.events.readonly '.self::IDENTITY] as $granted) {
            $this->googleAnswers($this->token($granted));
            $this->withSession($this->returning())->get($callback)
                ->assertRedirect($this->importPage())
                ->assertSessionHas('google_import_error', __('messages.google_connect_no_calendar_access'));
            $this->assertSame($working->google_token, $this->owner->fresh()->google_token, 'a working connection is not replaced by one that cannot be used here');
        }

        // The whole calendar scope lists calendars too.
        $this->googleAnswers($this->token(Calendar::CALENDAR.' '.self::IDENTITY));
        $this->withSession($this->returning())->get($callback)
            ->assertRedirect($this->importPage())->assertSessionMissing('google_import_error');
        $this->assertSame('fresh-access', $this->owner->fresh()->google_token);

        // Started from a schedule's settings, a connection that can send events is kept, as it
        // always was.
        $this->owner->forceFill(['google_token' => 'older'])->save();
        $this->googleAnswers($this->token($editOnly));
        $this->withSession($this->returning('settings'))->get($callback)->assertSessionMissing('error');
        $this->assertSame('fresh-access', $this->owner->fresh()->google_token);
        $this->assertTrue($this->owner->fresh()->googleCanWrite());
    }

    public function test_a_connection_is_made_and_forgotten_before_the_scopes_column_exists(): void
    {
        // A deploy serves this code for a moment before its migration has run. An UPDATE that
        // names a column not there yet fails as a whole.
        // (Asked first, and remembered: the mock below has no database to ask about tables.)
        CalendarArrival::tablesReady();
        Schema::partialMock()->shouldReceive('hasColumn')->with('users', 'google_token_scopes')->andReturnFalse();

        // A grant withdrawn at Google is forgotten all the same. (The column does exist here,
        // so "not named in the UPDATE" shows as its value being left alone.)
        $this->connect($this->owner, self::READ);
        app(GoogleCalendarService::class)->forgetAuthorization($this->owner, false);
        $this->assertNull($this->owner->fresh()->google_token);
        $this->assertSame(self::READ, $this->owner->fresh()->google_token_scopes);

        // And a connection made in that moment is made.
        $this->googleAnswers($this->token(self::READ.' '.Calendar::CALENDAR_EVENTS));
        $this->withSession($this->returning())
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']))
            ->assertRedirect($this->importPage())->assertSessionMissing('google_import_error');
        $this->assertSame('fresh-access', $this->owner->fresh()->google_token);
        $this->assertSame(self::READ, $this->owner->fresh()->google_token_scopes);
    }

    public function test_what_a_connection_may_do_follows_what_google_granted(): void
    {
        $this->assertFalse($this->owner->googleCanWrite(), 'not connected');
        $this->assertFalse($this->connect($this->owner, self::READ)->googleCanWrite());
        $this->assertTrue($this->connect($this->owner, self::READ.' '.Calendar::CALENDAR_EVENTS)->googleCanWrite());
        $this->assertTrue($this->connect($this->owner, Calendar::CALENDAR)->googleCanWrite());
        // Connected before the grant was recorded: every connection then asked for everything.
        $this->assertTrue($this->connect($this->owner, null)->googleCanWrite());
        // Not something a form can set.
        $this->assertNotContains('google_token_scopes', (new User)->getFillable());
    }

    public function test_a_connection_that_did_not_happen_says_so_on_the_page_it_was_started_from(): void
    {
        // Cancel on Google's screen: no code comes back.
        $this->googleAnswers($this->token(self::READ));
        $this->withSession($this->returning())
            ->get(route('google.calendar.callback', ['error' => 'access_denied', 'state' => 'state-1']))
            ->assertRedirect($this->importPage())
            ->assertSessionHas('google_import_error', __('messages.google_connect_cancelled'))
            ->assertSessionMissing('error');

        // The calendar permission unticked on Google's screen: nothing a connection could do.
        $working = $this->connect($this->owner, null);
        $this->googleAnswers($this->token(self::IDENTITY));
        $this->withSession($this->returning())
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']))
            ->assertRedirect($this->importPage())
            ->assertSessionHas('google_import_error', __('messages.google_connect_no_calendar_access'));
        $this->assertSame($working->google_token, $this->owner->fresh()->google_token, 'a working connection is not replaced by a useless one');

        // Google's own words for a failure stay in the log.
        $this->googleAnswers(['error' => 'invalid_grant', 'error_description' => 'Bad Request: code was already redeemed']);
        $response = $this->withSession($this->returning())
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']));
        $response->assertSessionHas('google_import_error', __('messages.google_connect_failed'));
        $this->assertStringNotContainsString('redeemed', (string) session('google_import_error'));

        // A state that does not match is somebody else's request.
        $this->withSession($this->returning())
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'other']))
            ->assertSessionHas('google_import_error', __('messages.google_connect_failed'));
    }

    /** Google's answer is taken once, and only by the session that was sent there with that state. */
    public function test_an_answer_without_this_sessions_state_connects_nobody(): void
    {
        $sent = function (string $address): string {
            parse_str((string) parse_url((string) $this->get($address)->headers->get('Location'), PHP_URL_QUERY), $query);

            return $query['state'] ?? '';
        };
        $first = $sent(route('google.calendar.redirect'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertSame(session('google_oauth_state'), $first);
        $this->connect($this->owner, null);
        $second = $sent(route('google.calendar.reauthorize'));
        $this->assertSame(session('google_oauth_state'), $second);
        $this->assertNotSame($first, $second);

        User::whereKey($this->owner->id)->update(['google_token' => null, 'google_refresh_token' => null]);
        $this->actingAs($this->owner->fresh());
        $this->googleAnswers($this->token(self::READ));
        $answer = fn (array $query) => $this->get(route('google.calendar.callback', ['code' => 'c'] + $query));
        foreach ([['state' => $first], [], ['state' => $second]] as $query) {
            $answer($query);
            $this->assertNull($this->owner->fresh()->google_token, 'another state, then none, then the right one after it was spent');
        }
        $this->withSession(['google_oauth_state' => 'mine']);
        $answer(['state' => 'mine']);
        $this->assertSame('fresh-access', $this->owner->fresh()->google_token);
    }

    public function test_a_connection_started_in_settings_or_long_ago_lands_in_settings_as_before(): void
    {
        $this->googleAnswers($this->token(self::READ.' '.Calendar::CALENDAR_EVENTS));

        $this->withSession(['google_oauth_state' => 'state-1'])
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']))
            ->assertRedirect($this->settings())
            ->assertSessionHas('message', __('messages.google_connect_done'));

        // The way back is good for half an hour.
        $this->withSession($this->returning('import', now()->subMinutes(45)->getTimestamp()))
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']))
            ->assertRedirect($this->settings());

        // From a schedule's settings, back to its integrations.
        $this->withSession($this->returning('settings'))
            ->get(route('google.calendar.callback', ['code' => 'c', 'state' => 'state-1']))
            // The Google row of the Integrations tab, opened: a link to the tab alone lands on closed rows.
            ->assertRedirect(route('role.edit', ['subdomain' => $this->role->subdomain]).'#integration-tab-google')
            ->assertSessionHas('message', __('messages.google_connect_done'));
        $this->assertTrue($this->owner->fresh()->googleCanWrite());
    }

    public function test_the_import_page_offers_google_to_the_owner_where_google_is_set_up(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        $page = fn (array $query = []) => $this->get(route('event.show_import_ai', ['subdomain' => $this->role->subdomain] + $query))->assertOk()->getContent();
        $connect = e(route('google.calendar.redirect', ['from' => 'import', 'subdomain' => $this->role->subdomain]));

        $html = $page();
        $this->assertStringContainsString('@click="openGoogle"', $html);
        $this->assertStringContainsString($connect, $html);
        $this->assertStringContainsString(__('messages.import_google_read_only'), $html);
        // It opens on the box unless asked for Google, and says what went wrong on the way back (the
        // page's data island, which resources/js/pages/event-import.js reads).
        $this->assertStringContainsString('get source() { return "box"; }', $html);
        $this->assertStringContainsString('get source() { return "google"; }', $page(['source' => 'google']));
        $failed = $this->withSession(['google_import_error' => 'It did not connect.'])
            ->get(route('event.show_import_ai', ['subdomain' => $this->role->subdomain, 'source' => 'google']))->getContent();
        $this->assertStringContainsString('get googleError() { return "It did not connect."; }', $failed);

        // An editor who is not the owner: the connection would not be theirs to use.
        $admin = $this->createOwner();
        $this->followRole($admin, $this->role, 'admin');
        $theirs = $this->actingAs($admin)->get(route('event.show_import_ai', ['subdomain' => $this->role->subdomain, 'source' => 'google']))->assertOk()->getContent();
        $this->assertStringNotContainsString('@click="openGoogle"', $theirs);
        $this->assertStringNotContainsString($connect, $theirs);
        $this->assertStringContainsString('get source() { return "box"; }', $theirs);

        // An install with no Google credentials offers nothing it could not do.
        config(['services.google.client_id' => null]);
        $without = $this->actingAs($this->owner)->get(route('event.show_import_ai', ['subdomain' => $this->role->subdomain, 'source' => 'google']))->assertOk()->getContent();
        $this->assertStringNotContainsString('@click="openGoogle"', $without);
        $this->assertStringContainsString('get source() { return "box"; }', $without);
    }

    public function test_the_calendars_are_listed_for_the_owner_with_googles_own_left_out(): void
    {
        $url = route('google.calendar.import_calendars', ['subdomain' => $this->role->subdomain]);

        // Not connected: the page offers the button.
        $this->getJson($url)->assertOk()->assertExactJson(['connected' => false]);

        $this->connect($this->owner, self::READ);
        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listImportCalendars')->andReturn([
                ['id' => 'owner@example.com', 'name' => 'owner@example.com', 'color' => '#9fe1e7', 'primary' => true, 'access' => 'owner'],
                ['id' => 'en.usa#holiday@group.v.calendar.google.com', 'name' => 'Holidays', 'color' => null, 'primary' => false, 'access' => 'reader'],
                ['id' => 'classes@group.calendar.google.com', 'name' => 'Studio classes', 'color' => '#f691b2', 'primary' => false, 'access' => 'owner'],
            ]);
        });

        $this->getJson($url)->assertOk()->assertJson([
            'connected' => true,
            'account' => 'owner@example.com',
            'can_switch_account' => true,
            'calendars' => [
                ['id' => 'classes@group.calendar.google.com', 'name' => 'Studio classes', 'primary' => false, 'read_only' => false],
                ['id' => 'owner@example.com', 'primary' => true],
            ],
        ])->assertJsonCount(2, 'calendars');

        // An editor who is not the owner has no business with the owner's Google connection.
        $admin = $this->connect($this->createOwner(), self::READ);
        $this->followRole($admin, $this->role, 'admin');
        $this->actingAs($admin)->getJson($url)->assertStatus(403);
        $this->actingAs($admin)->postJson(route('google.calendar.import_events', ['subdomain' => $this->role->subdomain]), ['calendar_id' => 'x'])->assertStatus(403);
    }

    public function test_google_failing_is_not_the_same_as_having_no_calendars(): void
    {
        $this->connect($this->owner, self::READ);
        $url = route('google.calendar.import_calendars', ['subdomain' => $this->role->subdomain]);

        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listImportCalendars')->andThrow(new \RuntimeException('backendError: secret detail'));
        });
        $response = $this->getJson($url)->assertStatus(422)->assertJson(['connected' => true, 'error' => __('messages.google_import_load_failed')]);
        $this->assertStringNotContainsString('secret detail', $response->getContent());

        // A connection that no longer works is one to make again.
        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(false);
            $mock->shouldNotReceive('listImportCalendars');
        });
        $this->getJson($url)->assertOk()->assertJson(['connected' => false, 'error' => __('messages.google_import_reconnect')]);
    }

    public function test_googles_own_refusals_are_told_apart(): void
    {
        $this->connect($this->owner, self::READ);
        $calendars = route('google.calendar.import_calendars', ['subdomain' => $this->role->subdomain]);
        $events = route('google.calendar.import_events', ['subdomain' => $this->role->subdomain]);
        $refuse = fn (\Throwable $with) => $this->fakeGoogle(function ($mock) use ($with) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listImportCalendars')->andThrow($with);
            $mock->shouldReceive('listUpcomingEvents')->andThrow($with);
        });

        // A grant withdrawn in the Google account, while our copy of the token still looks
        // good: the button comes back. "Try again in a moment" would never work.
        $refuse($this->googleError(401, 'authError', 'Invalid Credentials'));
        $this->getJson($calendars)->assertOk()->assertExactJson(['connected' => false, 'error' => __('messages.google_import_reconnect')]);
        $this->postJson($events, ['calendar_id' => 'x'])->assertStatus(422)
            ->assertExactJson(['error' => __('messages.google_import_reconnect'), 'reason' => 'reconnect']);

        // A grant that does not cover calendars.
        $refuse($this->googleError(403, 'insufficientPermissions', 'Request had insufficient authentication scopes.'));
        $this->getJson($calendars)->assertOk()->assertExactJson(['connected' => false, 'error' => __('messages.google_connect_no_calendar_access')]);
        $this->postJson($events, ['calendar_id' => 'x'])->assertStatus(422)
            ->assertExactJson(['error' => __('messages.google_connect_no_calendar_access'), 'reason' => 'reconnect']);

        // A calendar deleted, or no longer shared with this account, since it was listed.
        foreach ([$this->googleError(404, 'notFound', 'Not Found'), $this->googleError(410, 'deleted', 'Resource has been deleted'), $this->googleError(403, 'forbidden', 'Forbidden')] as $gone) {
            $refuse($gone);
            $this->postJson($events, ['calendar_id' => 'x'])->assertStatus(422)
                ->assertExactJson(['error' => __('messages.google_import_calendar_gone'), 'reason' => 'calendar_gone']);
        }

        // Anything else is Google having a bad moment, and none of its words are shown.
        foreach ([$this->googleError(403, 'rateLimitExceeded', 'Rate Limit Exceeded: quota internals'), $this->googleError(500, 'backendError', 'Backend Error: quota internals')] as $moment) {
            $refuse($moment);
            $response = $this->getJson($calendars)->assertStatus(422)->assertExactJson(['connected' => true, 'error' => __('messages.google_import_load_failed')]);
            $this->assertStringNotContainsString('internals', $response->getContent());
            $response = $this->postJson($events, ['calendar_id' => 'x'])->assertStatus(422)
                ->assertExactJson(['error' => __('messages.google_import_load_failed'), 'reason' => 'failed']);
            $this->assertStringNotContainsString('internals', $response->getContent());
        }
    }

    public function test_a_calendar_is_read_a_page_at_a_time_and_says_when_it_stopped_early(): void
    {
        $from = now('America/New_York')->startOfDay();
        $item = fn (string $id) => ['id' => $id, 'status' => 'confirmed', 'summary' => $id,
            'start' => ['dateTime' => $from->copy()->addDays(3)->setTime(19, 0)->toRfc3339String()],
            'end' => ['dateTime' => $from->copy()->addDays(3)->setTime(21, 0)->toRfc3339String()]];

        // Two pages and no more: read whole.
        $asked = [];
        $service = $this->serviceReadingPages([
            ['summary' => 'Studio classes', 'timeZone' => 'America/New_York', 'items' => [$item('a')], 'nextPageToken' => 'second'],
            ['items' => [$item('b')]],
        ], $asked);
        $read = $service->listUpcomingEvents('classes', $from, $from->copy()->addDays(365));

        $this->assertSame(['a', 'b'], array_column($read['events'], 'id'));
        $this->assertFalse($read['truncated']);
        $this->assertSame('Studio classes', $read['name']);
        $this->assertSame('America/New_York', $read['timezone']);
        // As many as Google gives on a page, the rule and not its dates, and only the
        // calendar's own reply out of a guest list.
        $this->assertSame(['2500', 'false', '1'], [$asked[0]['maxResults'], $asked[0]['singleEvents'], $asked[0]['maxAttendees']]);
        $this->assertArrayNotHasKey('pageToken', $asked[0]);
        $this->assertSame('second', $asked[1]['pageToken']);

        // A calendar that keeps answering "there is more", with pages that come back short:
        // the read stops, and says it did.
        $asked = [];
        $endless = array_map(fn ($n) => ['items' => [$item('e'.$n)], 'nextPageToken' => 'page-'.$n], range(1, 40));
        $read = $this->serviceReadingPages($endless, $asked)->listUpcomingEvents('classes', $from, $from->copy()->addDays(365));

        $this->assertTrue($read['truncated']);
        $this->assertCount(count($asked), $read['events']);
        $this->assertLessThan(10, count($asked));
    }

    public function test_a_long_calendar_says_it_was_cut_short(): void
    {
        $this->connect($this->owner, self::READ);
        $listed = fn (bool $truncated) => $this->fakeGoogle(function ($mock) use ($truncated) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listUpcomingEvents')->andReturn([
                'name' => 'Studio classes', 'timezone' => 'America/New_York', 'truncated' => $truncated,
                'events' => [$this->entry(['id' => 'show', 'summary' => 'Friday show']), $this->entry(['id' => 'no', 'summary' => 'Declined', 'declined' => true])],
            ]);
        });
        $url = route('google.calendar.import_events', ['subdomain' => $this->role->subdomain]);

        $listed(true);
        $this->postJson($url, ['calendar_id' => 'classes'])->assertOk()
            ->assertJsonPath('meta.calendar_truncated', true)
            // An invitation the owner declined is not one of their events.
            ->assertJsonCount(1, 'parsed')->assertJsonPath('parsed.0.event_name', 'Friday show');

        $listed(false);
        $this->postJson($url, ['calendar_id' => 'classes'])->assertOk()->assertJsonPath('meta.calendar_truncated', false);

        // Cut short with nothing in what was read is not "no upcoming events": it is not known.
        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listUpcomingEvents')->andReturn(['name' => 'Huge', 'timezone' => 'UTC', 'truncated' => true, 'events' => []]);
        });
        $this->postJson($url, ['calendar_id' => 'huge'])->assertStatus(422)
            ->assertExactJson(['error' => __('messages.google_import_load_failed'), 'reason' => 'failed']);

        // Nor is it when what was read holds only what is never offered: a declined invitation.
        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listUpcomingEvents')->andReturn(['name' => 'Huge', 'timezone' => 'UTC', 'truncated' => true,
                'events' => [$this->entry(['id' => 'no', 'summary' => 'Declined', 'declined' => true])]]);
        });
        $this->postJson($url, ['calendar_id' => 'huge'])->assertStatus(422)
            ->assertExactJson(['error' => __('messages.google_import_load_failed'), 'reason' => 'failed']);

        // What the page does with either (the note in the list, the Connect button coming back
        // when a read answers "reconnect") is ImportPageBehaviourTest's, which runs its script.
    }

    public function test_a_calendars_events_are_previewed_like_a_feed_and_saved_as_google(): void
    {
        $this->connect($this->owner, self::READ);
        $this->get(route('event.show_import_ai', ['subdomain' => $this->role->subdomain]))->assertOk();

        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listUpcomingEvents')->once()
                ->withArgs(fn ($calendarId, $from, $to) => $calendarId === 'classes@group.calendar.google.com'
                    && $from->format('H:i') === '00:00' && (int) round($from->diffInDays($to)) === 365)
                ->andReturn([
                    'name' => 'Studio classes',
                    'timezone' => 'America/New_York',
                    'events' => [
                        $this->entry(['id' => 'show', 'summary' => 'Friday show', 'location' => 'The Blue Note, 131 W 3rd St, New York']),
                        $this->entry(['id' => 'dentist', 'summary' => 'Dentist', 'visibility' => 'private']),
                        $this->entry(['id' => 'second', 'summary' => 'Second show']),
                    ],
                ]);
        });

        $response = $this->postJson(route('google.calendar.import_events', ['subdomain' => $this->role->subdomain]), ['calendar_id' => 'classes@group.calendar.google.com'])
            ->assertOk()
            ->assertJsonCount(2, 'parsed')
            ->assertJsonPath('meta.source', Event::IMPORT_GOOGLE)
            ->assertJsonPath('meta.host', 'Studio classes')
            ->assertJsonPath('meta.skipped.private', 1)
            ->assertJsonPath('meta.timezone', 'America/New_York');
        $this->assertStringNotContainsString('Dentist', $response->getContent());

        // Saved through the same path as any import, and labelled with where it came from.
        $row = $response->json('parsed.0');
        $this->postJson(route('event.import', ['subdomain' => $this->role->subdomain]), [
            'name' => $row['event_name'],
            'starts_at' => $row['event_date_time'].':00',
            'duration' => 2,
            'schedule_type' => 'one_time',
            'import_token' => $response->json('meta.import_token'),
        ])->assertOk();

        $event = Event::query()->latest('id')->firstOrFail();
        $this->assertSame(Event::IMPORT_GOOGLE, $event->import_source);
        $this->assertNotNull($event->import_batch);
    }

    public function test_a_calendar_with_nothing_upcoming_or_that_google_will_not_give_says_so(): void
    {
        $this->connect($this->owner, self::READ);
        $url = route('google.calendar.import_events', ['subdomain' => $this->role->subdomain]);

        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listUpcomingEvents')->andReturn(['name' => 'Empty', 'timezone' => 'UTC', 'events' => []]);
        });
        $this->postJson($url, ['calendar_id' => 'empty'])->assertStatus(422)
            ->assertJson(['error' => __('messages.link_import_calendar_empty'), 'reason' => 'calendar_empty']);

        $this->fakeGoogle(function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('listUpcomingEvents')->andThrow(new \RuntimeException('404 Not Found: calendar internals'));
        });
        $response = $this->postJson($url, ['calendar_id' => 'gone'])->assertStatus(422)
            ->assertJson(['error' => __('messages.google_import_load_failed'), 'reason' => 'failed']);
        $this->assertStringNotContainsString('internals', $response->getContent());

        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('calendar_id');
    }

    public function test_a_read_only_connection_is_never_asked_to_write(): void
    {
        $this->connect($this->owner, self::READ);
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);

        // The job that sends an event to Google stops before it reaches Google.
        $service = $this->fakeGoogle(function ($mock) {
            $mock->shouldNotReceive('ensureValidToken');
            $mock->shouldNotReceive('createEvent');
            $mock->shouldNotReceive('updateEvent');
            $mock->shouldNotReceive('deleteEvent');
        });
        (new SyncEventToGoogleCalendar($event, $this->role->fresh(), 'create'))->handle($service);

        // Asking for a direction that writes is refused, and says what to do.
        $this->postJson(route('google.calendar.sync', ['subdomain' => $this->role->subdomain]), ['sync_direction' => 'both'])
            ->assertStatus(422)->assertJson(['error' => __('messages.google_needs_edit_access')]);
        $this->assertNull($this->role->fresh()->sync_direction);

        // Nor is one event sent by hand, or a team member's own calendar pointed at a schedule.
        $this->postJson(route('google.calendar.sync_event', ['subdomain' => $this->role->subdomain, 'eventId' => UrlUtils::encodeId($event->id)]))
            ->assertStatus(422)->assertJson(['error' => __('messages.google_needs_edit_access')]);
        $elsewhere = $this->createRole($this->createOwner(), 'venue');
        $this->followRole($this->owner, $elsewhere, 'admin');
        $this->postJson(route('google.calendar.member_sync', ['subdomain' => $elsewhere->subdomain]), ['google_calendar_id' => 'mine@example.com'])
            ->assertStatus(422)->assertJson(['error' => __('messages.google_needs_edit_access')]);
        $this->assertNull(RoleUser::where('role_id', $elsewhere->id)->where('user_id', $this->owner->id)->first()->google_calendar_id);

        // A settings save that asks for it anyway keeps the half the connection can carry.
        $this->fakeGoogle(fn ($mock) => $mock->shouldIgnoreMissing());
        $save = fn (string $direction) => $this->put(route('role.update', ['subdomain' => $this->role->subdomain]), [
            'name' => $this->role->name,
            'email' => $this->role->email,
            'timezone' => $this->role->timezone,
            'new_subdomain' => $this->role->subdomain,
            'google_integration_submitted' => '1',
            'google_calendar_id' => 'classes@group.calendar.google.com',
            'sync_direction' => $direction,
        ])->assertRedirect();
        $save('to');
        $this->assertNull($this->role->fresh()->sync_direction, '"to Google" alone is nothing a read-only connection can do');
        $save('both');
        $this->assertSame('from', $this->role->fresh()->sync_direction, '"both ways" keeps the reading half');

        // The settings page turns those two choices off and offers the way to allow them.
        $page = $this->get(route('role.edit', ['subdomain' => $this->role->subdomain]))->assertOk()->getContent();
        $this->assertStringContainsString(__('messages.google_allow_edit_access'), $page);
        $this->assertStringContainsString(e(route('google.calendar.redirect', ['from' => 'settings', 'subdomain' => $this->role->subdomain])), $page);
        $this->assertSame(2, preg_match_all('/name="sync_direction"\s+value="(to|both)"\s+disabled/', $page));

        // With the full grant none of that applies. (On the signed-in instance: the guard keeps
        // the model it was given.)
        $this->connect($this->owner, null);
        $page = $this->get(route('role.edit', ['subdomain' => $this->role->subdomain]))->assertOk()->getContent();
        $this->assertStringNotContainsString(__('messages.google_allow_edit_access'), $page);
        $this->assertSame(0, preg_match_all('/name="sync_direction"\s+value="(to|both)"\s+disabled/', $page));
    }
}
