<?php

namespace Tests\Feature\RouteAccess;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Support\RouteAccess\Changes;
use Tests\Support\RouteAccess\RouteTable;
use Tests\Support\RouteAccess\StripeStub;
use Tests\Support\RouteAccess\World;
use Tests\TestCase;

/**
 * The permission test over the whole route table (docs/REFACTOR_PLAN.md 0.1d, F-Safe 3).
 *
 * tests/route-access.php says in one word who may use each route. Every route that is not "anyone" is
 * then really asked, with a request that would succeed, by the people who may use it and by everybody
 * who may not. A refusal has to be a refusal (never a validation error, which proves nothing) and must
 * leave nothing: no row in any table, no mail, no job, no outgoing call, and none of the other
 * organizer's words on the page. The people who may use the route get through on the same address in
 * the same run, and are seen to do what the route is for, so a 404 for a missing fixture cannot pass
 * for a refusal. Who asks:
 *
 *   guest      signed out (for the API, without a key)
 *   stranger   an account with no schedule
 *   follower   follows the schedules
 *   viewer     a viewer on the team
 *   removed    was an admin, made the event, and was taken off the team
 *   billed     runs an act that is on the event and said yes: may edit it, and not delete it
 *   rival      owns another organizer's schedules; their venue turned the event down and their curator lists it
 *   mixed      the rival, asking for the other's rows through their own schedule's address, and through
 *              their curator's
 *   closed     the team's admin once the plan no longer includes a team (hosted)
 *
 * The admin, the viewer, the follower and the one who left each run a schedule of their own besides:
 * a check that only asks whether somebody runs a schedule at all lets them through.
 *
 * One class per area. asks() says for each route what to send; furnish() adds the rows it needs. A
 * new route: a line in tests/route-access.php, and an ask in the area it belongs to.
 * RouteAccessListTest fails the build until both are there.
 */
abstract class RouteAccessTestCase extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** Who gets through, and who is refused, for each word of the list. */
    private const WORDS = [
        'owner' => [['owner'], ['guest', 'stranger', 'follower', 'viewer', 'removed', 'admin', 'rival']],
        'editor' => [['owner', 'admin'], ['guest', 'stranger', 'follower', 'viewer', 'removed', 'rival', 'closed']],
        'member' => [['owner', 'admin', 'viewer'], ['guest', 'stranger', 'follower', 'removed', 'rival', 'closed', 'closedViewer']],
        'self' => [['stranger'], ['guest']],
        // Whoever holds the link the server wrote, or signs as the sender: the ask says what a wrong one looks like.
        'link' => [['guest'], []],
        'operator' => [['operator'], ['guest', 'stranger', 'follower', 'viewer', 'admin', 'owner', 'rival']],
    ];

    protected World $a;

    protected World $b;

    private User $stranger;

    private User $operator;

    private Changes $changes;

    private StripeStub $stripe;

    private bool $hosted = false;

    /** @var array<mixed> */
    private array $aiSays = [];

    /** @var array<callable> what the app itself does after a request, as it booted */
    private array $afterRequests = [];

    /** @var array<string, int> the last id of each table before the second organizer was made */
    private array $firstWorldEnds = [];

    /**
     * What to send, per route: "POST /{subdomain}/store-event" => fn (World $at, World $its) => [...].
     * A route that is several ("GET /{subdomain}/{tab}") has an ask for each: "GET /{subdomain}/{tab} #team".
     * $at is whose schedule the address names, $its whose rows are asked for: the same organizer,
     * except when somebody mixes theirs with another's.
     *
     *   to      the address's parameters
     *   with    what is posted (or the query of a GET)
     *   query   what stands after the question mark of an address that is posted to (a signature)
     *   headers what a sender signs its message with
     *   files   uploads
     *   first   a closure that brings the rows into the state the route is for
     *   http    fakes for calls to the outside
     *   ai      what the AI answers (JSON), where the route asks it
     *   stripe  what Stripe answers beyond the plain (StripeStub)
     *   gives   words the answer holds for somebody who may use the route, for one that writes nothing
     *   wrong   for a "link": what to send instead (merged over the rest), once per way of getting it
     *           wrong. Signed out (or as "who"), each must do nothing and show none of the words in "gives"
     *   names   words a wrong link's page may say all the same (whom to ask for the right one)
     *   may     who gets through, where the word of the list does not say it all
     *   not     who is refused, likewise
     *   also    who is refused besides (billed)
     *   as      another word than the list's, for one of several asks of a route
     *   on      'hosted' or 'selfhost', for a route that only does something there
     *   leads   true for a route that only leads to another one: somebody with no right may be led to
     *           that one's address, where they are refused (it has an ask of its own)
     *   mine    true for a page of one's own things that anybody signed in may open: whoever is refused
     *           is answered with a page that holds none of the words in "gives". On a route that writes
     *           ("send all of mine now"), the other organizer does it to their own rows alone
     *   no      the words of a refusal that is answered with a 200
     *   ignores true where a request with another's row in it is not refused: it does its work on the
     *           person's own rows, and the other's must be left alone
     *
     * @return array<string, \Closure(World, World): array<string, mixed>>
     */
    abstract public static function asks(): array;

    /** The rows this area's routes are about, added to each organizer. */
    protected function furnish(World $world): void {}

    /** Settings the area needs, set for each walk. */
    protected function settings(): void {}

    public function test_only_the_right_people_get_through_on_a_selfhost_install(): void
    {
        $this->walk(hosted: false);
    }

    public function test_only_the_right_people_get_through_on_the_hosted_install(): void
    {
        $this->walk(hosted: true);
    }

    private function walk(bool $hosted): void
    {
        $this->hosted = $hosted;
        // The same hour whenever it runs: a door opens and closes with the clock.
        $this->travelTo(now()->startOfDay()->addHours(10));
        config(['app.hosted' => $hosted, 'app.is_nexus' => $hosted]);
        // Nothing the walk forgot to fake may leave the machine: the SDKs that do not go through
        // Laravel's client (Stripe, Google) are given a proxy that is not there.
        foreach (['http_proxy', 'https_proxy', 'HTTPS_PROXY', 'HTTP_PROXY'] as $name) {
            putenv($name.'=http://127.0.0.1:9');
        }

        try {
            Storage::fake('local');
            Storage::fake('public');
            $this->fakeTheAi();
            ApiRequestor::setHttpClient($this->stripe = new StripeStub(fn (string $what) => $this->changes->note($what)));
            $this->settings();
            $this->build();
            $problems = [];

            foreach (static::asks() as $key => $ask) {
                array_push($problems, ...$this->route($key, $ask));
            }
            $this->changes->tidy();
        } finally {
            foreach (['http_proxy', 'https_proxy', 'HTTPS_PROXY', 'HTTP_PROXY'] as $name) {
                putenv($name);
            }
            GeminiClient::fakeTransport(null);
            ApiRequestor::setHttpClient(null);
        }

        $this->assertTrue($problems === [], ($hosted ? 'hosted' : 'selfhost').":\n".implode("\n", $problems));
    }

    /** Asking it is seen like any other thing a request does: a refusal costs nothing. */
    private function fakeTheAi(): void
    {
        config(['services.ai.text_provider' => 'gemini', 'services.google.gemini_key' => 'test-key', 'services.openai.api_key' => null]);
        GeminiClient::fakeTransport(function (): array {
            $this->changes->note('asked the AI');

            return [json_encode(['candidates' => [['content' => ['parts' => [['text' => json_encode($this->aiSays)]]]]]]), 0, 200];
        });
    }

    // ---- the two organizers --------------------------------------------------------------------

    private function build(): void
    {
        Mail::fake();
        Queue::fake();
        Notification::fake();
        Http::fake();
        $this->stranger = $this->person('stranger', 'nobody');
        $this->operator = $this->person('operator', 'the-install');
        $this->operator->forceFill(['is_admin' => true])->save();

        $this->a = $this->world('alder');
        $this->furnish($this->a);
        $this->bill($this->a);
        $this->rememberWhereTheFirstWorldEnds();
        $this->b = $this->world('birch');
        $this->furnish($this->b);
        $this->bill($this->b);

        // The other organizer knows the event: their curator lists it, their venue turned it down
        // and their act was asked. None of that is a right over it.
        $this->a->event->roles()->attach($this->b->curator->id, ['is_accepted' => true]);
        $this->a->event->roles()->attach($this->b->role->id, ['is_accepted' => false]);
        $this->changes = new Changes;
        $this->afterRequests = (fn (): array => $this->terminatingCallbacks)->call($this->app);
    }

    /** An account the walk can ask as, by a name of its own ($world->partner = $this->person('partner', $world->name)). */
    protected function person(string $who, string $world): User
    {
        $user = $this->createOwner();
        $user->forceFill([
            'name' => "{$who}-of-{$world}",
            'email' => "{$who}-of-{$world}@people.dev",
            'api_key' => substr(hash('sha256', "key-{$who}-{$world}"), 0, 8),
            'api_key_hash' => Hash::make("key-{$who}-{$world}"),
            'api_key_expires_at' => now()->addYear(),
        ])->save();
        // A new address is unverified on hosted (the save clears the stamp).
        DB::table('users')->where('id', $user->id)->update(['email_verified_at' => now()]);

        return $user->fresh();
    }

    private function world(string $name): World
    {
        $world = new World($name);

        foreach (['owner', 'admin', 'viewer', 'follower', 'removed', 'billed'] as $who) {
            $world->{$who} = $this->person($who, $name);

            if ($who !== 'owner') {
                $own = $this->createRole($world->{$who}, $who === 'billed' ? 'talent' : 'venue', ['subdomain' => "{$name}{$who}", 'name' => 'Their own', 'email' => "own-{$who}@{$name}.dev"]);
            }
        }
        $world->billedAct = $own;

        foreach (['role' => 'venue', 'curator' => 'curator', 'talent' => 'talent'] as $as => $type) {
            $world->{$as} = $role = $this->createRole($world->owner, $type, [
                'subdomain' => $name.$type,
                'name' => ucfirst($name).' '.$type,
                'email' => "{$type}-of-{$name}@people.dev",
            ]);

            foreach (['admin', 'viewer', 'follower'] as $level) {
                $this->followRole($world->{$level}, $role, $level);
            }
        }

        // Made by the person who left, and sold: an event that has taken money is not handed over
        // when its maker goes (ScheduleTransferService::handOverEventsOf()), so the row still names them.
        $world->event = $this->createEvent($world->role, [
            'name' => ucfirst($name).' night',
            'user_id' => $world->removed->id,
            'creator_role_id' => $world->role->id,
            'tickets_enabled' => true,
            'ticket_currency_code' => 'USD',
        ]);
        $world->ticket = $this->createTicket($world->event, ['price' => 10]);
        $world->sale = $this->createSale($world->event, $world->role, [
            'name' => $world->secret('buyer'),
            'email' => $world->secret('buyer').'@people.dev',
            'payment_amount' => 10,
            'payment_method' => 'cash',
        ], $world->ticket);

        return $world;
    }

    private function bill(World $world): void
    {
        foreach (Event::where('creator_role_id', $world->role->id)->get() as $event) {
            $event->roles()->syncWithoutDetaching([$world->billedAct->id => ['is_accepted' => true]]);
        }
    }

    private function rememberWhereTheFirstWorldEnds(): void
    {
        $tables = DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
            ->where('column_name', 'id')->whereIn('data_type', ['bigint', 'int'])->selectRaw('table_name as name')->pluck('name');
        $all = $tables->map(fn (string $table): string => "select '{$table}' as name, coalesce(max(id), 0) as last from `{$table}`")->implode(' union all ');

        foreach (DB::select($all) as $row) {
            $this->firstWorldEnds[$row->name] = (int) $row->last;
        }
    }

    // ---- one route -----------------------------------------------------------------------------

    /** @return list<string> what is wrong with it */
    private function route(string $key, \Closure $ask): array
    {
        $wanted = $ask($this->a, $this->a);
        $word = $wanted['as'] ?? RouteTable::word(explode(' #', $key)[0]);

        if (isset($wanted['on']) && ($wanted['on'] === 'hosted') !== $this->hosted) {
            return [];
        }

        [$may, $not] = self::WORDS[$word] ?? throw new \LogicException("{$key}: nothing to walk for \"{$word}\"");
        $may = $wanted['may'] ?? $may;
        $not = array_diff(array_merge($wanted['not'] ?? $not, $wanted['also'] ?? []), $may);
        $problems = [];
        $through = null;

        foreach ($may as $who) {
            [$answer, $problem] = $this->ask($key, $wanted, $who);
            $problem ??= $this->notThrough($key, $wanted, $answer);

            if ($problem !== null) {
                $problems[] = "{$key}: {$who} should get through: {$problem}";
            }
        }

        foreach ($not as $who) {
            if (str_starts_with($who, 'closed') && ! $this->hosted) {
                continue;
            }

            [$answer, $problem] = $this->ask($key, $wanted, $who);
            $problem ??= $this->notRefused($who, $wanted, $answer, $this->a);

            if ($problem !== null) {
                $problems[] = "{$key}: {$who} should be refused: {$problem}";
            }
        }

        foreach ($wanted['wrong'] ?? ($word === 'link' ? throw new \LogicException("{$key}: what is a wrong link?") : []) as $as => $wrong) {
            $other = array_replace_recursive($wanted, $wrong);
            [$answer, $problem] = $this->ask($key, $other, $wrong['who'] ?? 'guest');
            $problem ??= $this->didNothing($other, $answer);

            if ($problem !== null) {
                $problems[] = "{$key}: a wrong link ({$as}) should do nothing: {$problem}";
            }
        }

        if (in_array('rival', $not, true)) {
            foreach (['schedule' => $this->b, 'curator' => $this->b->throughCurator()] as $through => $at) {
                $mixed = $ask($at, $this->a);

                if ($this->address($key, $mixed) == $this->address($key, $ask($at, $at)) && ($mixed['with'] ?? []) == ($ask($at, $at)['with'] ?? [])) {
                    continue; // nothing of the other organizer's in it
                }

                [$answer, $problem] = $this->ask($key, $mixed, 'rival');
                $problem ??= ($mixed['ignores'] ?? false) ? $this->touched($this->a) : $this->notRefused('rival', $mixed, $answer, $this->a);

                if ($problem !== null) {
                    $problems[] = "{$key}: the other organizer, through their own {$through}, should be refused: {$problem}";
                }
            }
        }

        return $problems;
    }

    /** @return array{0: ?TestResponse, 1: ?string} the answer, or what went wrong before there was one */
    private function ask(string $key, array $ask, string $who): array
    {
        $this->coldStart($ask);

        try {
            $answer = $this->changes->of(
                function () use ($ask, $who): void {
                    if (isset($ask['first'])) {
                        $ask['first']();
                    }
                    if (str_starts_with($who, 'closed')) {
                        Role::whereIn('id', [$this->a->role->id, $this->a->curator->id, $this->a->talent->id])
                            ->update(['plan_type' => 'free', 'plan_expires' => now()->subYear()->format('Y-m-d'), 'trial_ends_at' => null]);
                    }
                    $this->forgetWhatWasSent($ask);
                },
                fn () => $this->send($key, $ask, $who),
            );
        } catch (\Throwable $e) {
            return [null, 'the ask itself broke: '.$e::class.' '.mb_strimwidth($e->getMessage(), 0, 300, '...').' at '.basename($e->getFile()).':'.$e->getLine()];
        }

        return [$answer, null];
    }

    private function coldStart(array $ask): void
    {
        Cache::flush();
        // One app serves every request of the walk, and it would go on doing what an earlier one
        // left for after its response.
        (function (array $booted): void {
            $this->terminatingCallbacks = $booted;
        })->call($this->app, $this->afterRequests);
        $this->aiSays = $ask['ai'] ?? [];
        $this->stripe->says = $ask['stripe'] ?? [];
        $this->app->forgetInstance('userRoles');
        auth()->forgetGuards();
        $this->flushSession();
        $this->flushHeaders();
    }

    private function forgetWhatWasSent(array $ask): void
    {
        Mail::fake();
        Queue::fake();
        Notification::fake();
        Http::swap(new HttpFactory($this->app['events']));
        Http::fake(($ask['http'] ?? []) + ['*' => Http::response([], 200)]);
    }

    private function send(string $key, array $ask, string $who): TestResponse
    {
        [$method] = explode(' ', $key, 2);
        $method = explode('|', $method)[0];
        $address = $this->address($key, $ask);
        $user = $this->who($who);
        $with = array_merge($ask['with'] ?? [], $ask['files'] ?? []);
        $this->withSession($ask['session'] ?? []);

        if (str_starts_with($address, '/api/') && ! str_starts_with($address, '/api/documentation')) {
            if ($user) {
                [$name, $world] = explode('-of-', $user->name);
                $this->withHeader('X-API-Key', "key-{$name}-{$world}");
            }

            return isset($ask['files'])
                ? $this->withHeader('Accept', 'application/json')->call($method, $address, $with, [], $ask['files'], $this->transformHeadersToServerVars($this->defaultHeaders))
                : $this->json($method, $method === 'GET' ? $address.'?'.http_build_query($with) : $address, $method === 'GET' ? [] : $with);
        }

        if ($user) {
            $this->actingAs($user);
        }

        $this->from('/dashboard');
        $this->withHeaders($ask['headers'] ?? []);

        if ($ask['json'] ?? false) {
            return $this->json($method, $method === 'GET' ? $address.'?'.http_build_query($with) : $address, $method === 'GET' ? [] : $with);
        }

        return $method === 'GET'
            ? $this->get($address.($with ? '?'.http_build_query($with) : ''))
            : $this->call($method, $address, $ask['with'] ?? [], [], $ask['files'] ?? [], $this->transformHeadersToServerVars($this->defaultHeaders));
    }

    private function address(string $key, array $ask): string
    {
        $path = explode(' ', $key)[1];

        foreach ($ask['to'] ?? [] as $name => $value) {
            $path = str_replace(['{'.$name.'}', '{'.$name.'?}'], rawurlencode((string) $value), $path);
        }

        $path = preg_replace('~/\{\w+\?\}~', '', $path);

        if (str_contains((string) $path, '{')) {
            throw new \LogicException("{$key}: the ask names no value for part of the address: {$path}");
        }

        return $path.(isset($ask['query']) ? '?'.http_build_query($ask['query']) : '');
    }

    private function who(string $who): ?User
    {
        $person = match ($who) {
            'guest' => null,
            'stranger' => $this->stranger,
            'operator' => $this->operator,
            'rival' => $this->b->owner,
            'closed' => $this->a->admin,
            'closedViewer' => $this->a->viewer,
            default => $this->a->{$who},
        };

        // Read again each time: manageableRoles() and its like are kept on the instance.
        return $person ? User::findOrFail($person->id) : null;
    }

    // ---- what an answer means ------------------------------------------------------------------

    /** Why the answer is not that of a person who may use the route, or null when it is. */
    private function notThrough(string $key, array $ask, TestResponse $answer): ?string
    {
        if (($trouble = $this->broken($answer)) !== null) {
            return $trouble;
        }

        if ($answer->getStatusCode() >= 400 || $this->errors($answer) !== null || ($answer->isRedirect() && session()->has('error')) || $this->saysNo($ask, $answer)) {
            return 'got '.$this->describe($answer);
        }

        if (isset($ask['gives'])) {
            if (! $this->holds($ask, $answer)) {
                return 'the answer does not hold "'.implode('" and "', (array) $ask['gives']).'": '.$this->describe($answer);
            }
        } elseif ($this->changes->nothing()) {
            return 'nothing was written or sent, so nothing shows the request did its work: '.$this->describe($answer);
        }

        if (isset(RouteTable::listed()['reads'][explode(' #', $key)[0]]) && $this->changes->rows !== []) {
            return 'a route listed as reading only changed something ('.$this->changes->describe().'): it belongs under "writes"';
        }

        return null;
    }

    private function notRefused(string $who, array $ask, TestResponse $answer, World $whose): ?string
    {
        if (($trouble = $this->broken($answer)) !== null) {
            return $trouble;
        }

        // A button for "everything of mine" does its work on the rival's own rows.
        if ($who === 'rival' && ($ask['mine'] ?? false) && ! isset($ask['gives'])) {
            return $this->touched($whose);
        }

        if (! $this->changes->nothing()) {
            return 'it did something: '.$this->changes->describe().' ('.$this->describe($answer).')';
        }

        // The page may say who is asking.
        $body = str_replace("{$who}-of-{$whose->name}", '', $this->body($answer));

        if (! $this->refuses($ask, $answer) && ! ($ask['mine'] ?? false)) {
            return 'that is no refusal: '.$this->describe($answer);
        }

        foreach (($ask['mine'] ?? false) && in_array($who, ['viewer', 'follower', 'removed', 'closed', 'closedViewer'], true) ? (array) ($ask['gives'] ?? []) : ['-of-'.$whose->name] as $words) {
            if (str_contains($body, $words)) {
                return "the answer shows \"{$words}\": ".$this->describe($answer);
            }
        }

        return null;
    }

    /** What a link that is not the one the server wrote still did, or null. */
    private function didNothing(array $ask, TestResponse $answer): ?string
    {
        return match (true) {
            $answer->getStatusCode() >= 500 => $this->broken($answer),
            ! $this->changes->nothing() => 'it did something: '.$this->changes->describe(),
            $answer->getStatusCode() >= 400 => null,
            isset($ask['gives']) && $this->holds($ask, $answer) => 'it answers as the right one does: '.$this->describe($answer),
            // The schedule's own address may stand on any page of its.
            str_contains(str_replace(['venue-of-'.$this->a->name, ...$ask['names'] ?? []], '', $this->body($answer)), '-of-'.$this->a->name) => 'it shows somebody: '.mb_strimwidth(strstr($this->body($answer), '-of-'.$this->a->name, true) ?: '', -60, 60).' '.$this->describe($answer),
            default => null,
        };
    }

    /** Whether the request changed or added anything of that organizer's (the first one built). */
    private function touched(World $whose): ?string
    {
        foreach ($this->changes->rows as $change) {
            $id = $change['row']['id'] ?? null;

            if ($change['how'] !== 'added' && $id !== null && $id <= ($this->firstWorldEnds[$change['table']] ?? 0)) {
                return 'it changed a row of the other organizer: '.$this->changes->describe();
            }

            // Whose a row is, by the most telling thing it names: a curator's own listing of the
            // other's event is the curator's.
            foreach (['role_id' => 'roles', 'sale_id' => 'sales', 'event_id' => 'events', 'user_id' => 'users'] as $column => $table) {
                if (($named = $change['row'][$column] ?? null) === null) {
                    continue;
                }

                if ($named <= $this->firstWorldEnds[$table] && ! in_array((int) $named, [$this->stranger->id, $this->operator->id], true)) {
                    return 'it wrote a row about the other organizer: '.$this->changes->describe();
                }

                break;
            }
        }

        return null;
    }

    private function broken(TestResponse $answer): ?string
    {
        if ($answer->getStatusCode() < 500) {
            return null;
        }

        $why = $answer->exceptions->last();

        return "broke with {$answer->getStatusCode()}".($why ? ': '.$why::class.' '.mb_strimwidth($why->getMessage(), 0, 300, '...').' at '.basename($why->getFile()).':'.$why->getLine() : '');
    }

    /**
     * A 401, 403, 404 or 410, or being sent elsewhere: to sign in, back with a word, or back without one.
     * Not a validation error, and not a redirect that is what the route is for ($ask['gives']).
     */
    private function refuses(array $ask, TestResponse $answer): bool
    {
        if (in_array($answer->getStatusCode(), [401, 403, 404, 410], true) || $this->saysNo($ask, $answer)) {
            return true;
        }

        return $answer->isRedirect() && $this->errors($answer) === null
            && (! isset($ask['gives']) || ($ask['leads'] ?? false) || ! $this->holds($ask, $answer));
    }

    private function saysNo(array $ask, TestResponse $answer): bool
    {
        return isset($ask['no']) && str_contains($this->body($answer), $ask['no']);
    }

    private function holds(array $ask, TestResponse $answer): bool
    {
        foreach ((array) $ask['gives'] as $words) {
            if (! str_contains($this->body($answer), $words)) {
                return false;
            }
        }

        return true;
    }

    private function errors(TestResponse $answer): ?string
    {
        if ($answer->isRedirect() && session()->has('errors')) {
            return implode(' ', session('errors')->all());
        }

        return $answer->getStatusCode() === 422 ? mb_strimwidth((string) $answer->getContent(), 0, 300, '...') : null;
    }

    private function body(TestResponse $answer): string
    {
        if ($answer->baseResponse instanceof BinaryFileResponse) {
            return (string) @file_get_contents($answer->baseResponse->getFile()->getPathname());
        }

        return $answer->baseResponse instanceof StreamedResponse
            ? $answer->streamedContent()
            : (string) $answer->getContent();
    }

    private function describe(TestResponse $answer): string
    {
        $says = $answer->isRedirect()
            ? ' to '.$answer->headers->get('Location').(session()->has('error') ? ' with "'.session('error').'"' : '').(session()->has('message') ? ' saying "'.session('message').'"' : '')
            : (str_starts_with((string) $answer->headers->get('Content-Type'), 'application/json') ? ' '.mb_strimwidth((string) $answer->getContent(), 0, 300, '...') : ' '.$answer->headers->get('Content-Type'));

        return $answer->getStatusCode().$says.(($errors = $this->errors($answer)) !== null ? " [invalid: {$errors}]" : '');
    }
}
