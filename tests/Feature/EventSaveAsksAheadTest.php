<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Characterization\Concerns\SavesEventsOverHttp;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An event's save asks the translator, the map service and noembed for what it needs of them before
 * it writes its first row, asks for nothing it does not use, and asks for nothing twice: not when
 * the answer was no answer either.
 */
class EventSaveAsksAheadTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;
    use SavesEventsOverHttp;

    private User $owner;

    private Role $role;

    /** @var array<string, int> */
    private array $asked = [];

    /** @var list<string> what was asked once a row had been written, or was about to be */
    private array $late = [];

    private bool $written = false;

    private bool $away = false;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true, 'services.google.gemini_key' => 'test-key', 'services.google.backend' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'maps.googleapis.com/*' => fn () => $this->ask('map') ? Http::response(['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => 40.1, 'lng' => -73.9]], 'formatted_address' => 'x', 'place_id' => 'p']]]) : Http::response('', 500),
            'noembed.com/*' => fn () => $this->ask('video') ? Http::response(['title' => 'Live']) : Http::response('', 500),
        ]);
        GeminiClient::fakeResponses(fn () => $this->ask('names') ? [['Room' => 'Salle', 'Size' => 'Taille']] : null);

        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner, 'talent', ['language_code' => 'en', 'translation_language_code' => 'fr', 'country_code' => 'us']);
        DB::connection()->beforeExecuting(function (string $sql) {
            // The daily count of what the translator was asked is kept as it is asked.
            $this->written = $this->written || (preg_match('/^\s*(insert|update|delete)\b/i', $sql) && ! str_contains($sql, 'usage_daily'));
        });
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);

        parent::tearDown();
    }

    private function ask(string $what): bool
    {
        $this->asked[$what] = ($this->asked[$what] ?? 0) + 1;
        // Nor by the hook of a venue on its way to the database, which is the first row of many a save.
        if ($this->written || in_array('normalizeAndGeocode', array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 'function'), true)) {
            $this->late[] = $what;
        }

        return ! $this->away;
    }

    /** @param  array<string, int>  $asked */
    private function save(array $asked, array $body, ?Event $event = null): Event
    {
        [$this->asked, $this->late, $this->written] = [[], [], false];

        $answer = $event ? $this->putUpdateEvent($this->owner->fresh(), $this->role, $event, $body) : $this->postCreateEvent($this->owner->fresh(), $this->role, $body);

        $this->assertInstanceOf(TestResponse::class, $answer->assertRedirect()->assertSessionHasNoErrors());
        ksort($this->asked);
        $this->assertSame($asked, $this->asked);
        $this->assertSame([], $this->late, 'asked with rows written');

        return $event ? $event->fresh() : $this->latestEvent();
    }

    private function placeholder(string $type, array $with = []): Role
    {
        $role = $this->createRole($this->createOwner(), $type, $with + ['name' => 'Stored', 'email' => null, 'country_code' => 'us']);
        DB::table('role_user')->where('role_id', $role->id)->update(['level' => 'follower', 'user_id' => $this->owner->id]);
        DB::table('roles')->where('id', $role->id)->update(['user_id' => null, 'email_verified_at' => null]);

        return $role->fresh();
    }

    private function questions(string ...$names): string
    {
        return json_encode(array_combine(array_map(fn (int $i) => 'f'.($i + 1), array_keys($names)), array_map(fn (string $name, int $i) => ['name' => $name, 'type' => 'string', 'index' => $i + 1], $names, array_keys($names))));
    }

    public function test_a_new_venue_is_looked_up_first_and_once(): void
    {
        $venue = ['venue_name' => 'New hall', 'venue_address1' => '9 New Street', 'venue_city' => 'Newtown', 'venue_country_code' => 'us'];

        $this->assertSame('40.1', (string) (float) $this->save(['map' => 1], $venue)->venue->geo_lat);
        // It is found the next time, whatever address is typed: nothing is made, so nobody is asked.
        $this->save([], ['venue_address1' => '10 Other Street'] + $venue);
    }

    public function test_a_venue_with_no_address_asks_nobody(): void
    {
        $this->assertNull($this->save([], ['venue_name' => 'Somewhere', 'venue_country_code' => 'us'])->venue->geo_lat);
    }

    public function test_the_new_address_of_a_venue_nobody_runs_is_looked_up_first_and_once(): void
    {
        $venue = $this->placeholder('venue', ['address1' => '1 Old Street', 'city' => 'Oldtown']);
        $picked = ['venue_id' => UrlUtils::encodeId($venue->id), 'venue_details_editable' => '1', 'venue_name' => 'Stored', 'venue_city' => 'Oldtown', 'venue_country_code' => 'us'];

        $this->save(['map' => 1], $picked + ['venue_address1' => '2 New Street']);
        $this->assertSame('2 New Street, Oldtown, us', $venue->fresh()->geo_address);
        $this->save([], $picked + ['venue_address1' => '2 New Street']);
        // One somebody runs keeps its own.
        $theirs = $this->createRole($this->createOwner(), 'venue', ['name' => 'Theirs', 'address1' => '3 Street', 'city' => 'Oldtown', 'country_code' => 'us']);
        $this->save([], ['venue_id' => UrlUtils::encodeId($theirs->id), 'venue_address1' => '4 Street'] + $picked);
    }

    public function test_a_venue_that_went_away_is_not_looked_up(): void
    {
        $venue = $this->placeholder('venue', ['address1' => '1 Old Street', 'is_deleted' => true]);
        DB::table('roles')->where('id', $venue->id)->update(['is_deleted' => true]);

        $this->assertNull($this->save([], ['venue_id' => UrlUtils::encodeId($venue->id), 'venue_name' => 'Gone', 'venue_address1' => '9 New Street'])->venue);
    }

    public function test_a_performers_video_and_the_place_of_a_stored_one_are_asked_first_and_once(): void
    {
        $act = $this->placeholder('talent', ['address1' => '5 Street', 'city' => 'Town']);
        DB::table('roles')->where('id', $act->id)->update(['geo_address' => null, 'geo_lat' => null]);
        $taken = $this->createRole($this->createOwner(), 'talent', ['name' => 'Taken', 'address1' => '6 Street']);
        DB::table('roles')->where('id', $taken->id)->update(['geo_address' => null, 'geo_lat' => null]);
        cache()->flush();

        $event = $this->save(['map' => 2, 'video' => 2], ['venue_name' => 'New hall', 'venue_address1' => '9 New Street', 'venue_country_code' => 'us', 'members' => [
            UrlUtils::encodeId($act->id) => ['name' => 'Stored', 'youtube_url' => 'https://93.184.216.34/a'],
            UrlUtils::encodeId($taken->id) => ['name' => 'Taken', 'youtube_url' => 'https://93.184.216.34/b'],
            'new_1' => ['name' => 'Newcomer', 'youtube_url' => 'https://93.184.216.34/c'],
        ]]);

        $this->assertSame('5 Street, Town, us', $act->fresh()->geo_address);
        $this->assertNull($taken->fresh()->youtube_links);
        $this->assertSame([['Live', 'https://93.184.216.34/c']], array_map(fn ($link) => [$link['name'], $link['url']], json_decode($event->roles->firstWhere('name', 'Newcomer')->youtube_links, true)));
    }

    public function test_the_names_of_the_questions_are_asked_first_and_once_a_list(): void
    {
        $event = $this->save(['names' => 3], [
            'tickets_enabled' => '1', 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'custom_fields' => $this->questions('Room', 'Size'),
            'tickets' => [['type' => 'A', 'price' => '1', 'custom_fields' => $this->questions('Size')], ['type' => 'B', 'price' => '2', 'custom_fields' => $this->questions('Size')], ['type' => 'C', 'price' => '3']],
        ]);

        $this->assertSame(['Salle', 'Taille'], array_column($event->custom_fields, 'name_en'));
        $this->assertSame(['Taille', 'Taille'], $event->tickets()->reorder('id')->take(2)->get()->map(fn (Ticket $ticket) => $ticket->custom_fields['f1']['name_en'])->all());

        // The same names again are kept as they are; a changed one is asked for.
        $rows = $event->tickets()->reorder('id')->get()->map(fn (Ticket $ticket, int $i) => ['id' => $ticket->id, 'type' => $ticket->type, 'price' => $ticket->price] + ($i < 2 ? ['custom_fields' => $this->questions($i ? 'Room' : 'Size')] : []))->all();
        $event = $this->save(['names' => 1], ['tickets_enabled' => '1', 'custom_fields' => $this->questions('Room', 'Size'), 'tickets' => $rows], $event);
        $this->assertSame(['Taille', 'Salle'], $event->tickets()->reorder('id')->take(2)->get()->map(fn (Ticket $ticket) => $ticket->custom_fields['f1']['name_en'])->all());

        // Nothing is asked for ticket types that are not saved.
        $this->save([], ['tickets_enabled' => '0', 'tickets' => [['type' => 'D', 'price' => '1', 'custom_fields' => $this->questions('Room')]]], $event);
    }

    public function test_a_translation_is_not_read_from_another_events_ticket_type(): void
    {
        $other = $this->createTicket($this->createEvent($this->createRole($this->createOwner())), ['custom_fields' => ['f1' => ['name' => 'Size', 'name_en' => 'Theirs', 'index' => 1]]]);
        $event = $this->save([], ['tickets_enabled' => '1', 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'tickets' => [['type' => 'A', 'price' => '1']]]);

        $this->save(['names' => 1], ['tickets_enabled' => '1', 'tickets' => [['id' => $other->id, 'type' => 'A', 'custom_fields' => $this->questions('Size')]]], $event);

        $this->assertSame('Theirs', $other->fresh()->custom_fields['f1']['name_en']);
    }

    public function test_no_answer_is_an_answer_for_the_rest_of_the_save(): void
    {
        $this->away = true;

        $body = [
            'members' => ['new_1' => ['name' => 'Newcomer', 'youtube_url' => 'https://93.184.216.34/c']],
            'tickets_enabled' => '1', 'ticket_currency_code' => 'USD', 'payment_method' => 'cash', 'custom_fields' => $this->questions('Room'),
            'tickets' => [['type' => 'A', 'price' => '1', 'custom_fields' => $this->questions('Size')]],
        ];

        $event = $this->save(['map' => 1, 'names' => 2, 'video' => 1], $body + ['venue_name' => 'New hall', 'venue_address1' => '9 New Street', 'venue_country_code' => 'us']);

        $this->assertNull($event->venue->geo_lat);
        $this->assertArrayNotHasKey('name_en', $event->tickets()->sole()->custom_fields['f1']);

        // And only of it: the next save asks again.
        $this->away = false;
        $event = $this->save(['names' => 2, 'video' => 1], $body);
        $this->assertSame('Taille', $event->tickets()->sole()->custom_fields['f1']['name_en']);
    }

    public function test_an_install_with_no_keys_asks_nobody(): void
    {
        config(['services.google.gemini_key' => null, 'services.google.backend' => null]);
        $act = $this->placeholder('talent', ['address1' => '5 Street']);

        $this->save([], ['venue_name' => 'New hall', 'venue_address1' => '9 New Street', 'members' => [UrlUtils::encodeId($act->id) => ['name' => 'Stored']]]);
    }
}
