<?php

namespace Tests\Feature\Characterization;

use App\Models\CalendarSyncSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\MicrosoftCalendarService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * MicrosoftCalendarService::syncFromMicrosoftCalendar(), held before it is cut into steps (lane 14k):
 * which addresses Outlook is asked, page by page, and what is kept afterwards (the delta link, the
 * place of a read too long for one run, the settings row). Outlook is a script of answers here and an
 * entry read is only written down; what becomes of an entry is MicrosoftCalendarServiceTest's and
 * CalendarSyncArrivalTest's. The Google half is GoogleCalendarPullCharacterizationTest.
 *
 * Not held: a full read that stops because it has run two minutes, which a test would have to wait for.
 */
class MicrosoftCalendarPullCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const WINDOW = self::GRAPH.'/me/calendars/cal/calendarView/delta?startDateTime=2026-11-02T15%3A00%3A00%2B00%3A00&endDateTime=2027-12-02T15%3A00%3A00%2B00%3A00';

    private User $owner;

    private Role $role;

    private MicrosoftCalendarService $service;

    /** @var array<int, string> */
    private array $asked = [];

    /** @var array<int, mixed> */
    private array $answers = [];

    private bool $askedTooOften = false;

    /** @var array<int, array> each entry read, with whether this was the first or the full read and how long the lock has */
    public array $read = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Log::spy();
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        config(['app.hosted' => true]);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'venue', ['microsoft_sync_direction' => 'from']);
        Http::fake(function ($request) {
            $this->asked[] = $request->url();
            $this->askedTooOften = $this->askedTooOften || $this->answers === [];
            $answer = array_shift($this->answers) ?? Http::response([]);

            return $answer instanceof \Closure ? $answer() : $answer;
        });
        $this->service = new class($this) extends MicrosoftCalendarService
        {
            public bool $connected = true;

            public function __construct(private MicrosoftCalendarPullCharacterizationTest $test) {}

            public function ensureValidToken(User $user): bool
            {
                return $this->connected;
            }

            protected function processDeltaItem(array $item, Role $role, ?string $calendarId): string
            {
                $lock = Cache::getStore()->locks['microsoft-role-sync-'.$role->id]['expiresAt'] ?? null;
                $this->test->read[] = [$item['id'] ?? null, $calendarId, $this->inboundFirstPull, $this->inboundRereading, $lock ? (int) round(now()->diffInSeconds($lock)) : null];

                if (($item['id'] ?? null) === 'broken') {
                    throw new \Error('cannot be read');
                }
                $this->inboundCounts['held'] = ($this->inboundCounts['held'] ?? 0) + 1;

                return $item['outcome'];
            }
        };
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

    private function link(string $name): string
    {
        return self::GRAPH.'/me/delta?at='.$name;
    }

    /** A page of entries ('id' => outcome), then the next page or the delta link, if any. */
    private function page(array $items, ?string $next = null, ?string $delta = null)
    {
        return Http::response(array_filter([
            'value' => array_map(fn ($id, $outcome) => ['id' => $id, 'outcome' => $outcome], array_keys($items), $items),
            '@odata.nextLink' => $next === null ? null : $this->link($next),
            '@odata.deltaLink' => $delta === null ? null : $this->link($delta),
        ], fn ($value) => $value !== null));
    }

    private function refusal(int $status, ?string $code = null)
    {
        return Http::response(['error' => ['code' => $code ?? 'refused']], $status);
    }

    private function results(int $created = 0, int $updated = 0, int $errors = 0, int $held = 0): array
    {
        return ['created' => $created, 'updated' => $updated, 'errors' => $errors] + ($held ? ['held' => $held] : []);
    }

    private function pull(array $answers, ?string $token = null): array
    {
        $this->asked = $this->read = [];
        $this->answers = $answers;
        if ($token !== null) {
            $this->role->writeOperationalColumns(['microsoft_sync_token' => $token === '' ? null : $token]);
        }

        return $this->service->syncFromMicrosoftCalendar($this->owner, $this->role, 'cal');
    }

    private function settings(): ?CalendarSyncSetting
    {
        return CalendarSyncSetting::where('role_id', $this->role->id)->first();
    }

    private function cursor(): ?string
    {
        return CalendarArrival::rereadCursor($this->role, CalendarArrival::MICROSOFT);
    }

    private function assertTokenAndLockFree(?string $token): void
    {
        $this->assertSame($token, $this->role->fresh()->microsoft_sync_token);
        $this->assertSame([], $this->answers, 'every answer was asked for');
        $lock = Cache::lock('microsoft-role-sync-'.$this->role->id, 5);
        $this->assertTrue($lock->get(), 'the lock is given back');
        $lock->release();
    }

    private function assertLogged(string $level, string $message, int $times = 1): void
    {
        Log::shouldHaveReceived($level)->withArgs(fn ($said) => $said === $message)->times($times);
    }

    public function test_the_first_read_is_of_the_whole_window(): void
    {
        CalendarSyncSetting::create(['role_id' => $this->role->id, 'microsoft_publishes' => true]);

        $results = $this->pull([
            $this->page(['a' => 'created', 'broken' => 'created', 'b' => 'updated'], 'page-2'),
            $this->page(['c' => 'skipped', 'd' => 'created'], null, 'delta-1'),
        ]);

        $this->assertSame($this->results(2, 1, 1, 4), [...$this->results(), ...$results]);
        $this->assertSame([self::WINDOW, $this->link('page-2')], $this->asked);
        $this->assertSame(['a', 'broken', 'b', 'c', 'd'], array_column($this->read, 0));
        $this->assertSame([['cal', true, false, 300]], array_unique(array_map(fn ($read) => array_slice($read, 1), $this->read), SORT_REGULAR));
        $this->assertTokenAndLockFree($this->link('delta-1'));
        $this->assertSame('2026-12-02 15:00:00', DB::table('roles')->where('id', $this->role->id)->value('microsoft_last_sync_at'));
        $this->assertLogged('error', 'Failed to sync individual Microsoft event');
        $this->assertSame(3, (int) DB::table('usage_daily')->where('operation', 'mscal_sync')->where('role_id', $this->role->id)->sum('count'));

        $settings = $this->settings();
        $this->assertSame([2, 4], [$settings->microsoft_last_pull['created'], $settings->microsoft_first_pull['held']]);
        $this->assertNotNull($settings->microsoft_reread_at, 'a read of everything is the full read');
        $this->assertNotNull($settings->microsoft_publish_binding, 'a sync that publishes is bound to the calendar it reads');

        // A read that starts over later is not the first one.
        $this->pull([$this->page(['a' => 'created'], null, 'delta-2')], '');
        $this->assertSame([['a', 'cal', false, false, 300]], $this->read);
        $this->assertSame(2, $this->settings()->microsoft_first_pull['created']);
    }

    public function test_every_later_read_is_of_what_changed(): void
    {
        $this->assertSame($this->results(1, 0, 0, 1), $this->pull([$this->page(['a' => 'created'], null, 'delta-2')], $this->link('delta-1')));

        $this->assertSame([$this->link('delta-1')], $this->asked);
        $this->assertSame([['a', 'cal', false, false, 300]], $this->read);
        $this->assertTokenAndLockFree($this->link('delta-2'));
        $this->assertSame([null, null], [$this->settings()->microsoft_first_pull, $this->settings()->microsoft_reread_at]);

        // An answer with neither a next page nor a link, or with no entries at all, ends the read.
        $this->settings()->forceFill(['microsoft_last_pull' => null])->save();
        $this->assertSame($this->results(), $this->pull([Http::response([])]));
        $this->assertTokenAndLockFree($this->link('delta-2'));
        $this->assertNull($this->settings()->microsoft_last_pull);
    }

    public function test_a_link_outlook_refuses_is_dropped_and_the_window_read_once(): void
    {
        foreach ([[410, null], [400, 'resyncRequired'], [404, 'syncStateNotFound']] as [$status, $code]) {
            $this->settings()?->delete();
            $seen = null;
            $results = $this->pull([$this->refusal($status, $code), function () use (&$seen) {
                $seen = $this->role->fresh()->microsoft_sync_token;

                return $this->page(['a' => 'created'], null, 'fresh');
            }], $this->link('stale'));

            $this->assertSame($this->results(1, 0, 0, 1), $results);
            $this->assertSame([$this->link('stale'), self::WINDOW], $this->asked);
            $this->assertNull($seen, 'dropped before the window is read');
            $this->assertTokenAndLockFree($this->link('fresh'));
        }

        // Refused again, it waits for the next run, with no link.
        $this->assertSame($this->results(0, 0, 1), $this->pull([$this->refusal(410), $this->refusal(410)], $this->link('stale')));
        $this->assertTokenAndLockFree(null);

        // Any other refusal keeps the link.
        $this->assertSame($this->results(0, 0, 1), $this->pull([$this->refusal(503)], $this->link('delta-1')));
        $this->assertTokenAndLockFree($this->link('delta-1'));
        $this->assertLogged('error', 'Failed to fetch Microsoft delta');
    }

    /** The access token goes to Outlook's own address and nowhere else. */
    public function test_a_link_to_another_host_is_not_followed(): void
    {
        $this->assertSame($this->results(0, 0, 1), $this->pull([], 'https://evil.test/delta'));
        $this->assertSame([], $this->asked);

        $elsewhere = Http::response(['value' => [], '@odata.nextLink' => 'https://evil.test/next']);
        $this->assertSame($this->results(0, 0, 1), $this->pull([$elsewhere], $this->link('delta-1')));
        $this->assertTokenAndLockFree($this->link('delta-1'));
        $this->assertLogged('error', 'Microsoft delta URL is off-host, aborting', 2);
    }

    public function test_nothing_is_read_without_the_lock_or_the_account(): void
    {
        $lock = Cache::lock('microsoft-role-sync-'.$this->role->id, 60);
        $lock->get();
        $this->assertSame($this->results(), $this->pull([], $this->link('delta-1')));
        $lock->release();

        $this->service->connected = false;
        $this->assertSame($this->results(0, 0, 1), $this->pull([], $this->link('delta-1')));
        $this->assertSame([], $this->asked);
        $this->assertTokenAndLockFree($this->link('delta-1'));
    }

    public function test_an_answer_that_fails_altogether_gives_the_lock_back(): void
    {
        $fails = fn () => throw new \Error('a bug');

        $this->assertSame($this->results(1, 0, 1, 1), [...$this->results(), ...$this->pull([$this->page(['a' => 'created'], 'page-2'), $fails], $this->link('delta-1'))]);
        $this->assertTokenAndLockFree($this->link('delta-1'));
        $this->assertLogged('error', 'Failed to sync from Microsoft Calendar');
    }

    public function test_a_calendar_of_too_many_pages_goes_on_in_the_next_run(): void
    {
        $pages = fn () => array_map(fn ($n) => $this->page([], 'page-'.$n), range(1, MicrosoftCalendarService::MAX_DELTA_PAGES));

        $this->assertSame($this->results(), $this->pull($pages(), $this->link('delta-1')));
        $this->assertCount(50, $this->asked);
        $this->assertTokenAndLockFree($this->link('page-50'));
        $this->assertNotNull($this->role->fresh()->microsoft_last_sync_at);
        $this->assertNull($this->settings()?->microsoft_last_pull);
        $this->assertLogged('warning', 'Microsoft delta pagination cap hit');

        // A place on another host is not kept.
        $last = $pages();
        $last[49] = Http::response(['value' => [], '@odata.nextLink' => 'https://evil.test/next']);
        $this->pull($last, $this->link('delta-1'));
        $this->assertTokenAndLockFree($this->link('delta-1'));

        // The one full read saves its place beside the link, which goes on working.
        $this->service->rereadAllowed = true;
        $this->pull([$this->page(['a' => 'created'], null, 'delta-2'), ...$pages()]);
        $this->assertTokenAndLockFree($this->link('delta-2'));
        $this->assertSame($this->link('page-50'), $this->cursor());
        $this->assertNull($this->settings()->microsoft_reread_at);

        $this->pull([$this->page([], null, 'delta-3'), $this->page(['z' => 'skipped'], null, 'window')]);
        $this->assertSame([$this->link('delta-2'), $this->link('page-50')], $this->asked);
        $this->assertTokenAndLockFree($this->link('delta-3'));
        $this->assertNotNull($this->settings()->microsoft_reread_at);

        CalendarSyncSetting::where('role_id', $this->role->id)->update(['microsoft_reread_at' => null]);
        $this->pull([$this->page([], null, 'delta-4'), ...$last]);
        $this->assertNull($this->cursor());
    }

    public function test_the_one_full_read_reads_what_changed_first(): void
    {
        $this->service->rereadAllowed = true;

        $results = $this->pull([$this->page(['a' => 'created'], null, 'delta-2'), $this->page(['b' => 'updated', 'c' => 'skipped'], null, 'never kept')], $this->link('delta-1'));

        $this->assertSame($this->results(1, 1, 0, 3), $results, 'both reads in one answer');
        $this->assertSame([$this->link('delta-1'), self::WINDOW], $this->asked);
        $this->assertSame([['a', 'cal', false, false, 300], ['b', 'cal', false, true, 900], ['c', 'cal', false, true, 900]], $this->read);
        $this->assertTrue($this->service->rereadAllowed);
        $this->assertTokenAndLockFree($this->link('delta-2'));
        $this->assertNotNull($this->settings()->microsoft_reread_at);

        // Owed once.
        $this->pull([$this->page(['d' => 'skipped'], null, 'delta-3')]);
        $this->assertSame([['d', 'cal', false, false, 300]], $this->read);

        // And by nobody who has not read before, or was not asked to.
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['microsoft_reread_at' => null]);
        $this->pull([$this->page([], null, 'delta-4')], '');
        $this->assertSame([self::WINDOW], $this->asked);
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['microsoft_reread_at' => null]);
        $this->service->rereadAllowed = false;
        $this->pull([$this->page([], null, 'delta-5')]);
        $this->assertSame([$this->link('delta-4')], $this->asked);
        $this->assertFalse($this->service->rereadAllowed);
    }

    public function test_the_full_read_waits_when_the_read_of_changes_did_not_go_well(): void
    {
        $this->service->rereadAllowed = true;

        // It failed.
        $this->assertSame($this->results(0, 0, 1), $this->pull([$this->refusal(503)], $this->link('delta-1')));
        $this->assertSame($this->results(0, 0, 1), $this->pull([$this->page(['broken' => ''], null, 'delta-2')]));
        $this->assertNull($this->settings()->microsoft_reread_at);

        // It left no link behind (refused, and then an answer that ends nowhere).
        $this->assertSame($this->results(), $this->pull([$this->refusal(410), $this->page([])]));
        $this->assertTokenAndLockFree(null);

        // It finished the full read itself meanwhile.
        $this->assertSame($this->results(), $this->pull([function () {
            CalendarArrival::finishReread($this->role, CalendarArrival::MICROSOFT);

            return $this->page([], null, 'delta-3');
        }], $this->link('delta-2')));
        $this->assertTokenAndLockFree($this->link('delta-3'));

        // Somebody else took the lock in between: what changed is still the answer.
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['microsoft_reread_at' => null]);
        Role::retrieved(fn () => $this->asked && Cache::lock('microsoft-role-sync-'.$this->role->id, 60)->get());
        $this->assertSame($this->results(1, 0, 0, 1), $this->pull([$this->page(['a' => 'created'], null, 'delta-4')]));
    }

    public function test_a_full_reads_saved_place_that_went_stale_is_started_over(): void
    {
        $this->service->rereadAllowed = true;
        $save = fn () => CalendarArrival::saveRereadCursor($this->role, CalendarArrival::MICROSOFT, $this->link('place'));

        // Expired: the window from the top, once, and the link is kept.
        $save();
        $seen = 'not asked';
        $this->pull([$this->page([], null, 'delta-2'), $this->refusal(410), function () use (&$seen) {
            $seen = $this->cursor();

            return $this->page([], null, 'window');
        }], $this->link('delta-1'));
        $this->assertSame([$this->link('delta-1'), $this->link('place'), self::WINDOW], $this->asked);
        $this->assertNull($seen);
        $this->assertTokenAndLockFree($this->link('delta-2'));
        $this->assertNotNull($this->settings()->microsoft_reread_at);

        // No longer answering: dropped, for the next run to start over.
        CalendarSyncSetting::where('role_id', $this->role->id)->update(['microsoft_reread_at' => null]);
        $save();
        $this->assertSame($this->results(0, 0, 1), $this->pull([$this->page([], null, 'delta-3'), $this->refusal(503)]));
        $this->assertNull($this->cursor());
        $this->assertTokenAndLockFree($this->link('delta-3'));

        // A page after the saved place that does not answer leaves the place alone.
        $save();
        $this->assertSame($this->results(0, 0, 1), $this->pull([$this->page([], null, 'delta-4'), $this->page([], 'page-2'), $this->refusal(503)]));
        $this->assertSame($this->link('place'), $this->cursor());
    }
}
