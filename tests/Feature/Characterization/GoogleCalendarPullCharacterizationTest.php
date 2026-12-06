<?php

namespace Tests\Feature\Characterization;

use App\Models\CalendarSyncSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\GoogleCalendarService;
use Carbon\Carbon;
use Google\Service\Calendar\Event as GoogleEvent;
use Google\Service\Calendar\Events;
use Google\Service\Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * GoogleCalendarService::syncFromGoogleCalendar(), held before it is cut into steps (lane 14k): what
 * Google is asked for, page by page, and what is kept afterwards (the sync token, the place of an
 * unfinished full read, the settings row). Google is a script of answers here and an entry read is
 * only written down; what becomes of an entry is CalendarSyncArrivalTest's and CalendarReReadTest's.
 *
 * Not held: a full read that stops because it has run two minutes, which a test would have to wait
 * for, and the pages' count starting over with the read, which needs more than fifty pages.
 */
class GoogleCalendarPullCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const WINDOW = ['timeMin' => '2026-11-02T15:00:00+00:00', 'timeMax' => '2027-12-02T15:00:00+00:00'];

    private const PLAIN = ['singleEvents' => true, 'maxResults' => 2500];

    private User $owner;

    private Role $role;

    private GoogleCalendarService $service;

    /** @var array<int, array{0: string, 1: array}> each question put to Google */
    public array $asked = [];

    /** @var array<int, mixed> the answers it gives, in order */
    public array $answers = [];

    public bool $askedTooOften = false;

    /** @var array<int, array> each entry read, with whether this was the first or the full read and how long the lock has */
    public array $read = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Log::spy();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['sync_direction' => 'from']);
        $this->service = $this->service();
    }

    protected function assertPostConditions(): void
    {
        // Said here because the read catches what its calendar throws.
        $this->assertFalse($this->askedTooOften, 'the calendar was asked once too often');
        parent::assertPostConditions();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): GoogleCalendarService
    {
        $service = new class($this) extends GoogleCalendarService
        {
            public bool $connected = true;

            public function __construct(private GoogleCalendarPullCharacterizationTest $test)
            {
                parent::__construct();
                $this->calendarService = (object) ['events' => new class($test)
                {
                    public function __construct(private GoogleCalendarPullCharacterizationTest $test) {}

                    public function listEvents($calendarId, $params)
                    {
                        return $this->test->answer($calendarId, $params);
                    }
                }];
            }

            public function refreshTokenIfNeeded(User $user): bool
            {
                return $this->connected;
            }

            protected function processInboundGoogleEvent(GoogleEvent $googleEvent, Role $role, string $calendarId, array &$results): void
            {
                $lock = Cache::getStore()->locks['google-role-sync-'.$role->id]['expiresAt'] ?? null;
                $this->test->read[] = [$googleEvent->getId(), $this->inboundFirstPull, $this->inboundRereading, $lock ? (int) round(now()->diffInSeconds($lock)) : null];

                if ($googleEvent->getId() === 'broken') {
                    throw new \Error('cannot be read');
                }
                $results['created']++;
                $results['held'] = ($results['held'] ?? 0) + 1;
            }
        };

        return $service;
    }

    public function answer(string $calendarId, array $params): Events
    {
        $this->asked[] = [$calendarId, $params];
        $this->askedTooOften = $this->askedTooOften || $this->answers === [];
        $answer = array_shift($this->answers) ?? new Events;

        if ($answer instanceof \Closure) {
            $answer = $answer();
        }
        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    private function page(array $ids, ?string $next = null, ?string $token = null): Events
    {
        $page = new Events;
        $page->setItems(array_map(function ($id) {
            $entry = new GoogleEvent;
            $entry->setId($id);

            return $entry;
        }, $ids));
        $page->setNextPageToken($next);
        $page->setNextSyncToken($token);

        return $page;
    }

    private function refusal(int $code): Exception
    {
        return new Exception('refused '.$code, $code);
    }

    private function results(int $created = 0, int $errors = 0): array
    {
        return ['created' => $created, 'updated' => 0, 'deleted' => 0, 'errors' => $errors] + ($created ? ['held' => $created] : []);
    }

    /** A read with these answers: what it returned. */
    private function pull(array $answers, ?string $token = null): array
    {
        $this->asked = $this->read = [];
        $this->answers = $answers;
        if ($token !== null) {
            $this->role->writeOperationalColumns(['google_sync_token' => $token ?: null]);
        }

        return $this->service->syncFromGoogleCalendar($this->owner, $this->role, 'primary');
    }

    /** What Google was asked, the two parts every question has left out. */
    private function questions(): array
    {
        return array_map(function ($asked) {
            $this->assertSame('primary', $asked[0]);
            $this->assertSame(self::PLAIN, array_intersect_key($asked[1], self::PLAIN));

            return array_diff_key($asked[1], self::PLAIN);
        }, $this->asked);
    }

    private function settings(): ?CalendarSyncSetting
    {
        return CalendarSyncSetting::where('role_id', $this->role->id)->first();
    }

    private function cursor(): ?array
    {
        return json_decode((string) CalendarArrival::rereadCursor($this->role, CalendarArrival::GOOGLE), true);
    }

    private function assertTokenAndLockFree(?string $token): void
    {
        $this->assertSame($token, $this->role->fresh()->google_sync_token);
        $this->assertSame([], $this->answers, 'every answer was asked for');
        $lock = Cache::lock('google-role-sync-'.$this->role->id, 5);
        $this->assertTrue($lock->get(), 'the lock is given back');
        $lock->release();
    }

    private function assertLogged(string $level, string $message, int $times = 1): void
    {
        Log::shouldHaveReceived($level)->withArgs(fn ($said) => $said === $message)->times($times);
    }

    public function test_the_first_read_is_of_the_whole_window(): void
    {
        CalendarSyncSetting::create(['role_id' => $this->role->id, 'google_publishes' => true]);

        $results = $this->pull([
            // The window is the one the read started with, however long a page takes.
            fn () => tap($this->page(['a', 'broken', 'b'], 'page-2', 'not yet'), fn () => Carbon::setTestNow(now()->addMinutes(1))),
            $this->page(['c'], null, 'token-1'),
        ]);

        $this->assertSame($this->results(3, 1), $results);
        $this->assertSame([self::WINDOW, self::WINDOW + ['pageToken' => 'page-2']], $this->questions());
        $this->assertSame([['a', true, false, 60], ['broken', true, false, 60], ['b', true, false, 60], ['c', true, false, 60]], $this->read);
        $this->assertTokenAndLockFree('token-1');
        $this->assertLogged('error', 'Failed to sync individual Google Calendar event');

        $settings = $this->settings();
        $this->assertSame([3, 3], [$settings->google_last_pull['created'], $settings->google_first_pull['held']]);
        $this->assertNotNull($settings->google_reread_at, 'a read of everything is the full read');
        $this->assertNotNull($settings->google_publish_binding, 'a sync that publishes is bound to the calendar it reads');

        // A read that starts over later is not the first one.
        $this->pull([$this->page(['a'], null, 'token-2')], '');
        $this->assertSame([['a', false, false, 120]], $this->read);
        $this->assertSame(3, $this->settings()->google_first_pull['created']);
    }

    public function test_every_later_read_is_of_what_changed(): void
    {
        $this->assertSame($this->results(2), $this->pull([$this->page(['a'], 'page-2'), $this->page(['b'], null, 'token-2')], 'token-1'));

        $this->assertSame([
            ['syncToken' => 'token-1', 'showDeleted' => true],
            ['syncToken' => 'token-1', 'showDeleted' => true, 'pageToken' => 'page-2'],
        ], $this->questions());
        $this->assertSame([['a', false, false, 120], ['b', false, false, 120]], $this->read);
        $this->assertTokenAndLockFree('token-2');
        $this->assertSame(2, $this->settings()->google_last_pull['created']);
        $this->assertSame([null, null], [$this->settings()->google_first_pull, $this->settings()->google_reread_at]);

        // No new token (Google gives one on the last page): nothing is recorded, and the old one stays.
        $this->settings()->forceFill(['google_last_pull' => null])->save();
        $this->pull([$this->page(['c'])]);
        $this->assertTokenAndLockFree('token-2');
        $this->assertNull($this->settings()->google_last_pull);
    }

    public function test_a_token_google_refuses_is_dropped_and_the_window_read_once(): void
    {
        foreach ([400, 410] as $code) {
            $this->settings()?->delete();
            $this->assertSame($this->results(2), $this->pull([$this->page(['a'], 'page-2'), $this->refusal($code), $this->page(['b'], null, 'fresh')], 'stale'));
            $this->assertSame([['syncToken' => 'stale', 'showDeleted' => true], ['syncToken' => 'stale', 'showDeleted' => true, 'pageToken' => 'page-2'], self::WINDOW], $this->questions());
            $this->assertTokenAndLockFree('fresh');
            $this->assertNotNull($this->settings()->google_reread_at);
            $this->assertNull($this->settings()->google_first_pull);
        }

        // Refused again, it waits for the next run, with no token.
        $this->assertSame($this->results(0, 1), $this->pull([$this->refusal(410), $this->refusal(410)], 'stale'));
        $this->assertTokenAndLockFree(null);
        $this->assertLogged('error', 'Failed to list Google Calendar events');
        $this->assertSame($this->results(0, 1), $this->pull([$this->refusal(410)], ''));
        $this->assertSame($this->results(1, 1), $this->pull([$this->page(['a'], 'page-2'), $this->refusal(410)], ''));

        // Any other refusal keeps the token.
        $this->assertSame($this->results(1, 1), $this->pull([$this->page(['a'], 'page-2'), $this->refusal(403)], 'token-1'));
        $this->assertTokenAndLockFree('token-1');
    }

    public function test_nothing_is_read_without_the_lock_or_the_account(): void
    {
        $lock = Cache::lock('google-role-sync-'.$this->role->id, 60);
        $lock->get();
        $this->assertSame($this->results(), $this->pull([], 'token-1'));
        $lock->release();

        $this->service->connected = false;
        $this->assertSame($this->results(0, 1), $this->pull([], 'token-1'));
        $this->assertSame([], $this->asked);
        $this->assertTokenAndLockFree('token-1');
    }

    public function test_an_answer_that_fails_altogether_gives_the_lock_back(): void
    {
        $this->assertSame($this->results(1, 1), $this->pull([$this->page(['a'], 'page-2'), new \RuntimeException('no network')], 'token-1'));
        $this->assertTokenAndLockFree('token-1');
        $this->assertLogged('error', 'Failed to sync from Google Calendar');

        try {
            $this->pull([new \Error('a bug')], 'token-1');
            $this->fail('an Error is not swallowed');
        } catch (\Error $e) {
            $this->assertSame('a bug', $e->getMessage());
        }
        $this->assertTokenAndLockFree('token-1');
    }

    public function test_a_calendar_of_too_many_pages_stops_at_fifty(): void
    {
        $pages = fn () => array_map(fn ($n) => $this->page([], 'page-'.$n), range(1, GoogleCalendarService::MAX_SYNC_PAGES));

        $this->assertSame($this->results(), $this->pull($pages(), 'token-1'));
        $this->assertCount(50, $this->asked);
        $this->assertTokenAndLockFree('token-1');
        $this->assertNull($this->settings()?->google_reread_cursor);
        $this->assertLogged('warning', 'Google sync pagination cap hit');

        // The one full read saves its place, with the window it began with, and goes on from there.
        $this->service->rereadAllowed = true;
        $this->pull([$this->page(['a'], null, 'token-2'), ...$pages()]);
        $this->assertTokenAndLockFree('token-2');
        $this->assertSame(['page' => 'page-50', 'min' => self::WINDOW['timeMin'], 'max' => self::WINDOW['timeMax']], $this->cursor());
        $this->assertNull($this->settings()->google_reread_at);

        Carbon::setTestNow(now()->addDay());
        $this->pull([$this->page([], null, 'token-3'), $this->page(['z'], null, 'window')]);
        $this->assertSame([['syncToken' => 'token-2', 'showDeleted' => true], self::WINDOW + ['pageToken' => 'page-50']], $this->questions());
        $this->assertTokenAndLockFree('token-3');
        $this->assertNotNull($this->settings()->google_reread_at);
        $this->assertNull($this->cursor());
    }

    public function test_the_one_full_read_reads_what_changed_first(): void
    {
        $this->service->rereadAllowed = true;

        $results = $this->pull([$this->page(['a'], null, 'token-2'), $this->page(['b', 'c'], null, 'never kept')], 'token-1');

        $this->assertSame($this->results(3), $results, 'both reads in one answer');
        $this->assertSame([['syncToken' => 'token-1', 'showDeleted' => true], self::WINDOW], $this->questions());
        $this->assertSame([['a', false, false, 120], ['b', false, true, 900], ['c', false, true, 900]], $this->read);
        $this->assertTrue($this->service->rereadAllowed);
        $this->assertTokenAndLockFree('token-2');
        $this->assertNotNull($this->settings()->google_reread_at);

        // Owed once.
        $this->pull([$this->page(['d'], null, 'token-3')]);
        $this->assertSame([['d', false, false, 120]], $this->read);

        // And by nobody who has not read before, or was not asked to.
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['google_reread_at' => null]);
        $this->pull([$this->page(['e'], null, 'token-4')], '');
        $this->assertSame([['e', true, false, 120]], $this->read);
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['google_reread_at' => null]);
        $this->service->rereadAllowed = false;
        $this->pull([$this->page(['f'], null, 'token-5')]);
        $this->assertCount(1, $this->asked);
        $this->assertFalse($this->service->rereadAllowed);
    }

    public function test_the_full_read_waits_when_the_read_of_changes_did_not_go_well(): void
    {
        $this->service->rereadAllowed = true;

        // It failed.
        $this->assertSame($this->results(0, 1), $this->pull([$this->refusal(403)], 'token-1'));
        $this->assertSame($this->results(0, 1), $this->pull([$this->page(['broken'], null, 'token-2')]));
        $this->assertNull($this->settings()->google_reread_at);

        // Its token was refused, so the whole window has just been read.
        $this->assertSame($this->results(1), $this->pull([$this->refusal(410), $this->page(['a'], null, 'token-3')]));
        $this->assertNotNull($this->settings()->google_reread_at);

        // Nor when it left no token behind (refused, and then no end to the pages).
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['google_reread_at' => null]);
        $this->assertSame($this->results(1), $this->pull([$this->refusal(410), $this->page(['a'])]));
        $this->assertTokenAndLockFree(null);

        // A bug in it is passed on, with the full read still owed.
        try {
            $this->pull([new \Error('a bug')], 'token-4');
            $this->fail('an Error is not swallowed');
        } catch (\Error) {
            $this->assertTrue($this->service->rereadAllowed);
        }

        // Somebody else took the lock in between: what changed is still the answer.
        $this->service->rereadAllowed = true;
        Role::retrieved(fn () => $this->asked && Cache::lock('google-role-sync-'.$this->role->id, 60)->get());
        $this->assertSame($this->results(1), $this->pull([$this->page(['a'], null, 'token-5')]));
    }

    public function test_a_full_reads_saved_place_that_went_stale_is_started_over_once(): void
    {
        $this->service->rereadAllowed = true;
        $save = fn () => CalendarArrival::saveRereadCursor($this->role, CalendarArrival::GOOGLE, json_encode(['page' => 'page-9', 'min' => 'min', 'max' => 'max']));
        $saved = ['timeMin' => 'min', 'timeMax' => 'max'];

        foreach ([400, 410] as $code) {
            $this->settings()?->delete();
            $save();
            $this->pull([$this->page([], null, 'token-2'), $this->refusal($code), $this->page(['a'], null, 'window')], 'token-1');
            $this->assertSame([$saved + ['pageToken' => 'page-9'], self::WINDOW], array_slice($this->questions(), 1));
            $this->assertNotNull($this->settings()->google_reread_at);
            $this->assertTokenAndLockFree('token-2');
        }

        // Twice in one run, or any other refusal, and it waits for the next.
        $this->settings()->delete();
        $save();
        $this->assertSame($this->results(0, 1), $this->pull([$this->page([], null, 'token-3'), $this->refusal(410), $this->page([], 'page-2'), $this->refusal(410)]));
        $this->assertNull($this->cursor());
        $save();
        $this->assertSame($this->results(0, 1), $this->pull([$this->page([], null, 'token-4'), $this->refusal(500)]));
        $this->assertSame('page-9', $this->cursor()['page']);
        $this->assertNull($this->settings()->google_reread_at);

        // A saved place with a part missing is no place.
        foreach (['page', 'min', 'max'] as $part) {
            CalendarArrival::saveRereadCursor($this->role, CalendarArrival::GOOGLE, json_encode(array_diff_key(['page' => 'page-9', 'min' => 'min', 'max' => 'max'], [$part => 1])));
            CalendarSyncSetting::where('role_id', $this->role->id)->update(['google_reread_at' => null]);
            $this->pull([$this->page([], null, 'token-5'), $this->page([], null, 'window')]);
            $this->assertSame(self::WINDOW, $this->questions()[1], $part);
        }

        // Refused on its very first question, it has no place to drop.
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['google_reread_at' => null]);
        $this->assertSame($this->results(0, 1), $this->pull([$this->page([], null, 'token-6'), $this->refusal(410)]));
    }
}
