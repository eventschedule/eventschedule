<?php

namespace Tests\Feature\Characterization;

use App\Models\AnalyticsDaily;
use App\Models\AnalyticsLocationsDaily;
use App\Models\Event;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Mockery;
use ReflectionMethod;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The analytics page (AnalyticsController::index()), held before its reads move to page
 * view-models: which schedule and event each tab is narrowed to, the window and the grouping,
 * every question it asks AnalyticsService (with its arguments) and what it hands the view.
 *
 * A golden master. Each request below is answered by the real service over a small fixture, with
 * a few answers made richer than the fixture (a second currency-free revenue figure, promo sales,
 * a newsletter that brought views, a month of revenue on All Time), so the branches that need
 * data are taken. The record of each request is compared with tests/Feature/Characterization/
 * golden/analytics_page.json; ids are written as the fixture's names, so the record does not
 * depend on the database's counters. ANALYTICS_GOLDEN_WRITE=1 writes the file afresh: do that
 * only for a change that is meant to change the page, and read the diff.
 *
 * Two plants in index() no test can see, on purpose: the realtime tab's own check that the
 * selected schedule is one the person manages, and the realtime tab's `$selectedRoleId =
 * $realtimeRoleId`. A selected schedule has already passed the same manageableRoles() test, or
 * the page answered 403, so both read the value they would have had anyway.
 */
class AnalyticsPageCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const GOLDEN = __DIR__.'/golden/analytics_page.json';

    /** @var array<int, string> */
    private array $roleLabels = [];

    /** @var array<int, string> */
    private array $eventLabels = [];

    /** @var array<int, string> */
    private array $userLabels = [];

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // The record is the selfhost page, as CI runs it (.env.example), whatever the developer's
        // .env says: on hosted the plan gates and addresses differ.
        config(['app.hosted' => false]);
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));
        Setting::set('realtime_enabled', '1');
        Setting::set('realtime_owner_view', '1');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_every_tab_asks_and_shows_what_it_did(): void
    {
        $owner = $this->createOwner();
        $this->userLabels[$owner->id] = 'owner';
        // Named so the realtime picker's natural sort (9 before 10) differs from the database's.
        $talent = $this->label($this->createRole($owner, 'talent', ['name' => 'Zeta Band']), 'talent');
        $venue = $this->label($this->createRole($owner, 'venue', ['name' => 'Hall 9']), 'venue');
        $curator = $this->label($this->createRole($owner, 'curator', ['name' => 'Hall 10']), 'curator');

        $stranger = $this->createOwner();
        $this->userLabels[$stranger->id] = 'stranger';
        $theirs = $this->label($this->createRole($stranger, 'venue', ['name' => 'Their Club']), 'theirs');

        $solo = $this->createOwner();
        $this->userLabels[$solo->id] = 'solo';
        $only = $this->label($this->createRole($solo, 'talent', ['name' => 'Solo Act']), 'only');

        // The talent's own show, also listed by the curator; a stranger's show the curator lists.
        $own = $this->event($this->createEvent($talent, ['name' => 'Own Show', 'creator_role_id' => $talent->id, 'starts_at' => '2026-11-10 20:00:00']), 'own');
        $own->roles()->attach($curator->id, ['is_accepted' => true]);
        $listed = $this->event($this->createEvent($theirs, ['name' => 'Listed Show', 'creator_role_id' => $theirs->id, 'starts_at' => '2026-11-20 20:00:00']), 'listed');
        $listed->roles()->attach($curator->id, ['is_accepted' => true]);
        $this->event($this->createEvent($only, ['name' => 'Solo Show', 'creator_role_id' => $only->id, 'starts_at' => '2026-11-12 20:00:00']), 'solo show');

        // Views on three days, and a country, for the talent.
        foreach (['2026-03-04 10:00:00', '2026-11-25 10:00:00', '2026-12-01 10:00:00'] as $day) {
            Carbon::setTestNow(Carbon::parse($day));
            AnalyticsDaily::incrementView($talent->id, 'desktop');
            AnalyticsLocationsDaily::incrementView($talent->id, 'US');
        }
        Carbon::setTestNow(Carbon::parse('2026-12-02 15:00:00'));

        $this->spyOnTheService();

        $o = fn (array $q) => ['owner', $q];
        $requests = [
            'web, all schedules' => $o([]),
            'web, period weekly' => $o(['period' => 'weekly']),
            'web, period not offered' => $o(['period' => 'hourly']),
            'web, last month' => $o(['range' => 'last_month']),
            'web, this year' => $o(['range' => 'this_year']),
            'web, all time' => $o(['range' => 'all_time']),
            'web, all time weekly' => $o(['range' => 'all_time', 'period' => 'weekly']),
            'web, all time daily' => $o(['range' => 'all_time', 'period' => 'daily']),
            'web, all time, a schedule with no views' => $o(['range' => 'all_time', 'role_id' => $venue->encodeId()]),
            'web, the talent' => $o(['role_id' => $talent->encodeId()]),
            'web, the talent, its show' => $o(['role_id' => $talent->encodeId(), 'event_id' => UrlUtils::encodeId($own->id)]),
            'web, the curator' => $o(['role_id' => $curator->encodeId()]),
            'web, the venue and a show not on it' => $o(['role_id' => $venue->encodeId(), 'event_id' => UrlUtils::encodeId($own->id)]),
            'web, a listed show' => $o(['event_id' => UrlUtils::encodeId($listed->id)]),
            'revenue, all schedules' => $o(['tab' => 'revenue']),
            'revenue, last month' => $o(['tab' => 'revenue', 'range' => 'last_month']),
            'revenue, all time' => $o(['tab' => 'revenue', 'range' => 'all_time']),
            'revenue, weekly' => $o(['tab' => 'revenue', 'period' => 'weekly']),
            'revenue, monthly' => $o(['tab' => 'revenue', 'period' => 'monthly']),
            'revenue, the talent, its show' => $o(['tab' => 'revenue', 'role_id' => $talent->encodeId(), 'event_id' => UrlUtils::encodeId($own->id)]),
            'revenue, the curator, a show it lists' => $o(['tab' => 'revenue', 'role_id' => $curator->encodeId(), 'event_id' => UrlUtils::encodeId($own->id)]),
            'revenue, a stranger\'s show' => $o(['tab' => 'revenue', 'event_id' => UrlUtils::encodeId($listed->id)]),
            'checkins' => $o(['tab' => 'checkins']),
            'checkins, last month' => $o(['tab' => 'checkins', 'range' => 'last_month']),
            'checkins, the venue' => $o(['tab' => 'checkins', 'role_id' => $venue->encodeId()]),
            'realtime' => $o(['tab' => 'realtime']),
            'realtime, the venue' => $o(['tab' => 'realtime', 'role_id' => $venue->encodeId()]),
            'a tab not offered' => $o(['tab' => 'nope']),
            'one schedule, picked for them' => ['solo', []],
            'one schedule, revenue' => ['solo', ['tab' => 'revenue']],
            'somebody else\'s schedule' => $o(['role_id' => $theirs->encodeId()]),
            'somebody else\'s show' => ['solo', ['event_id' => UrlUtils::encodeId($listed->id)]],
        ];

        $users = ['owner' => $owner, 'solo' => $solo];
        $record = [];
        foreach ($requests as $name => [$who, $query]) {
            $this->calls = [];
            $response = $this->actingAs($users[$who])->get('/analytics'.($query ? '?'.http_build_query($query) : ''));
            $entry = ['status' => $response->status()];
            if ($response->status() === 200) {
                $entry['view'] = $this->viewData($response->original->getData());
            }
            $entry['asked'] = $this->calls;
            $record[$name] = $entry;
        }

        // Addresses and links carry the random subdomains and slugs, and encoded ids.
        $scrub = [];
        foreach (Role::whereIn('id', array_keys($this->roleLabels))->get() as $role) {
            $scrub[$role->subdomain] = '{'.$this->roleLabels[$role->id].'}';
            $scrub[UrlUtils::encodeId($role->id)] = '{'.$this->roleLabels[$role->id].' id}';
        }
        foreach (Event::whereIn('id', array_keys($this->eventLabels))->get() as $event) {
            $scrub[$event->slug] = '{'.$this->eventLabels[$event->id].'}';
            $scrub[UrlUtils::encodeId($event->id)] = '{'.$this->eventLabels[$event->id].' id}';
        }
        $json = strtr(json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $scrub)."\n";
        $record = json_decode($json, true);
        if (getenv('ANALYTICS_GOLDEN_WRITE')) {
            @mkdir(dirname(self::GOLDEN), 0777, true);
            file_put_contents(self::GOLDEN, $json);
        }

        $this->assertFileExists(self::GOLDEN);
        $golden = json_decode(file_get_contents(self::GOLDEN), true);
        foreach ($golden as $name => $expected) {
            $this->assertSame($expected, $record[$name] ?? null, $name);
        }
        $this->assertSame(array_keys($golden), array_keys($record));
    }

    /**
     * The real service answers, through a spy that writes down every question. A few answers are
     * richer than the fixture so the branches that need data are taken.
     */
    private function spyOnTheService(): void
    {
        $real = new AnalyticsService;
        $spy = Mockery::mock(AnalyticsService::class)->makePartial();

        foreach ((new \ReflectionClass(AnalyticsService::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->isConstructor() || $method->getDeclaringClass()->getName() !== AnalyticsService::class) {
                continue;
            }
            $name = $method->getName();
            $params = array_map(fn ($p) => $p->getName(), $method->getParameters());

            $spy->shouldReceive($name)->andReturnUsing(function (...$args) use ($real, $name, $params) {
                $named = [];
                foreach ($args as $i => $arg) {
                    $named[$params[$i] ?? $i] = $this->plain($arg, (string) ($params[$i] ?? ''));
                }
                $this->calls[] = [$name => $named];

                $answer = $real->{$name}(...$args);

                return match ($name) {
                    'getConversionStats' => ['promo_sales' => 2, 'currency_count' => 1, 'primary_currency' => 'USD', 'total_revenue' => 155.55] + $answer,
                    'getRevenueTotal' => 100.0,
                    'getRevenueByPeriod' => $args[1] === 'monthly' && $args[2]->lt(Carbon::parse('2017-01-01')) ? ['2026-03' => 10.0] : $answer,
                    'getNewsletterStats' => ['has_data' => true, 'total_sent' => 40, 'total_opens' => 20, 'total_clicks' => 5,
                        'open_rate' => 50.0, 'click_rate' => 12.5, 'newsletter_views' => 9, 'newsletter_sales' => 1,
                        'newsletter_revenue' => 25.0, 'newsletter_revenue_by_currency' => [['amount' => 25.0, 'currency_code' => 'USD']],
                        'currency_count' => 1, 'primary_currency' => 'USD', 'campaigns' => []] + $answer,
                    default => $answer,
                };
            });
        }

        $this->app->instance(AnalyticsService::class, $spy);
    }

    private function label(Role $role, string $label): Role
    {
        $this->roleLabels[$role->id] = $label;

        return $role;
    }

    private function event(Event $event, string $label): Event
    {
        $this->eventLabels[$event->id] = $label;

        return $event;
    }

    private function viewData(array $data): array
    {
        unset($data['errors']);
        if (isset($data['realtime'])) {
            // The live payloads carry per-session hashes; the picker and the selection are the page's.
            $data['realtime'] = array_intersect_key($data['realtime'], array_flip(['schedules', 'selected', 'planBlockedRoles']));
        }
        ksort($data);

        return $this->plain($data, '');
    }

    /** A value as plain data, with every id the fixture made written as its name. */
    private function plain(mixed $value, string $key): mixed
    {
        $idKey = (bool) preg_match('/(^id$|_id$|Id$|^selected$|^roleIds$)/', $key);

        if ($value instanceof Role) {
            return 'role:'.($this->roleLabels[$value->id] ?? '?');
        }
        if ($value instanceof Event) {
            return 'event:'.($this->eventLabels[$value->id] ?? '?');
        }
        if ($value instanceof User) {
            return 'user:'.($this->userLabels[$value->id] ?? '?');
        }
        if ($value instanceof Carbon) {
            return $value->format('Y-m-d H:i:s');
        }
        if ($value instanceof Model) {
            return $this->plain($value->attributesToArray(), $key);
        }
        if ($value instanceof Collection) {
            $value = $value->all();
        }
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->plain($v, is_string($k) ? $k : $key);
            }

            return $out;
        }
        if ($idKey && (is_int($value) || (is_string($value) && ctype_digit($value)))) {
            return $this->idLabel((int) $value, $key);
        }
        if ($idKey && is_string($value) && $value !== '') {
            $decoded = UrlUtils::decodeId($value);

            return $decoded ? 'encoded:'.$this->idLabel((int) $decoded, $key) : $value;
        }

        return $value;
    }

    /**
     * Only where the key says what the id is of: a bare `id` or another table's id is written as
     * '#', since the database's counters differ from run to run (and an event and a schedule can
     * share a number).
     */
    private function idLabel(int $id, string $key): string
    {
        $key = strtolower($key);

        if (str_contains($key, 'event')) {
            return isset($this->eventLabels[$id]) ? 'event:'.$this->eventLabels[$id] : '#';
        }
        if (str_contains($key, 'role') || $key === 'selected') {
            return isset($this->roleLabels[$id]) ? 'role:'.$this->roleLabels[$id] : '#';
        }
        if (str_contains($key, 'user')) {
            return isset($this->userLabels[$id]) ? 'user:'.$this->userLabels[$id] : '#';
        }

        return '#';
    }
}
