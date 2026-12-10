<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the Eventbrite import's two doors (EventbriteController::connect() and ::import()) ahead of
 * the rows connect() offers and the flyer import() keeps going down to EventbriteService (the size
 * baseline, docs/REFACTOR_PLAN.md A9): who the token belongs to, which organisation is read, and
 * every field of the row the picker is given, each of Eventbrite's shapes (a ticket that is free,
 * a venue with no address, a logo with no original, a show that started and still runs); and the
 * flyer the import keeps from Eventbrite's picture. Eventbrite is played by Http::fake; nothing is
 * reached.
 */
class EventbriteConnectCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow(Carbon::parse('2026-06-15 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Eventbrite, answering users/me with $me, an organisation list with $orgs and its events with $events.
     */
    /** What the fake Eventbrite answers: users/me, the organisation list and the events of org-1. */
    private array $answers = [];

    private bool $faked = false;

    /**
     * Eventbrite, answering users/me with $me, an organisation list with $orgs and its events with
     * $events. Registered once: a second Http::fake() would sit behind the first.
     */
    private function fakeEventbrite(array $me, array $events, array $orgs = []): void
    {
        $this->answers = ['me' => $me, 'events' => $events, 'orgs' => $orgs];
        if ($this->faked) {
            return;
        }
        $this->faked = true;

        Http::fake(function (ClientRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/v3/users/me/') {
                return Http::response($this->answers['me']);
            }
            if (preg_match('#^/v3/users/[^/]+/organizations/$#', $path)) {
                return Http::response(['organizations' => $this->answers['orgs']]);
            }
            if (preg_match('#^/v3/organizations/([^/]+)/events/$#', $path, $m)) {
                return Http::response(['events' => $m[1] === 'org-1' ? $this->answers['events'] : [], 'pagination' => ['has_more_items' => false]]);
            }

            return Http::response(['error' => 'NOT_FOUND', 'error_description' => 'no such thing'], 404);
        });
    }

    private function connect($owner, $schedule)
    {
        return $this->actingAs($owner)->postJson(route('event.eventbrite_connect', ['subdomain' => $schedule->subdomain]), ['token' => 'eb-token']);
    }

    public function test_every_field_of_every_shape_of_event(): void
    {
        $owner = $this->createOwner();
        $owner->timezone = 'America/New_York';
        $owner->save();
        $schedule = $this->createRole($owner, 'talent');

        $this->fakeEventbrite(['name' => 'Eve Organizer', 'organization_id' => 'org-1'], [
            [
                'id' => 'eb-1',
                'name' => ['text' => 'Full Night'],
                'start' => ['utc' => '2026-06-20T18:00:00Z'],
                'end' => ['utc' => '2026-06-20T21:00:00Z'],
                'status' => 'live',
                'currency' => 'usd',
                'category_id' => '103',
                'online_event' => false,
                'logo' => ['url' => 'https://img.example/small.png', 'original' => ['url' => 'https://img.example/original.png']],
                'venue' => ['name' => 'The Hall', 'address' => ['address_1' => '1 Main St', 'address_2' => 'Floor 2', 'city' => 'Springfield', 'region' => 'IL', 'postal_code' => '62701', 'country' => 'US']],
                'ticket_classes' => [
                    ['name' => 'Early bird', 'quantity_total' => 30, 'free' => false, 'cost' => ['major_value' => '12.50'], 'description' => 'First thirty'],
                    ['name' => 'Free pass', 'quantity_total' => 5, 'free' => true, 'cost' => ['major_value' => '9.00']],
                    ['quantity_total' => null, 'cost' => ['major_value' => '7']],
                    ['name' => 'No cost given', 'free' => false],
                ],
            ],
            [
                'id' => 'eb-2',
                'start' => ['utc' => '2026-06-13T12:00:00Z'],
                'end' => ['utc' => '2026-06-16T12:00:00Z'],
                'online_event' => true,
                'category_id' => '999',
                'logo' => ['url' => 'https://img.example/only.png'],
                'venue' => ['name' => 'No Address Place'],
            ],
            [
                'id' => 'eb-3',
                'name' => ['text' => 'Over'],
                'start' => ['utc' => '2026-06-13T12:00:00Z'],
                'end' => ['utc' => '2026-06-13T13:00:00Z'],
                'currency' => '',
                'status' => 'completed',
            ],
            [
                'id' => 'eb-4',
                'name' => ['text' => 'No date'],
                'logo' => ['original' => ['url' => '']],
            ],
            [
                'id' => 'eb-5',
                'name' => ['text' => 'Long and over'],
                'start' => ['utc' => '2026-06-05T00:00:00Z'],
                'end' => ['utc' => '2026-06-06T00:00:00Z'],
            ],
            [
                'id' => 'eb-6',
                'name' => ['text' => 'Open ended'],
                'start' => ['utc' => '2026-06-20T18:00:00Z'],
            ],
            [
                'id' => 'eb-7',
                'name' => ['text' => 'Odd length'],
                'start' => ['utc' => '2026-06-21T18:00:00Z'],
                'end' => ['utc' => '2026-06-21T19:40:00Z'],
                'venue' => [],
                'logo' => [],
            ],
            [
                'id' => 'eb-8',
                'name' => ['text' => 'Started and short'],
                'start' => ['utc' => '2026-06-15T11:00:00Z'],
                'end' => ['utc' => '2026-06-15T13:00:00Z'],
            ],
            [
                'id' => 'eb-9',
                'name' => ['text' => 'A day long and running'],
                'start' => ['utc' => '2026-06-15T00:00:00Z'],
                'end' => ['utc' => '2026-06-16T00:00:00Z'],
            ],
        ]);

        $response = $this->connect($owner, $schedule)->assertOk();
        $json = $response->json();

        $this->assertSame('Eve Organizer', $json['user_name']);
        $this->assertSame([
            [
                'eventbrite_id' => 'eb-1',
                'name' => 'Full Night',
                'start_utc' => '2026-06-20T18:00:00Z',
                'start_local' => '2026-06-20 14:00:00',
                'duration' => 3,
                'status' => 'live',
                'is_upcoming' => true,
                'image_url' => 'https://img.example/original.png',
                'category_id' => 1,
                'currency' => 'USD',
                'tickets' => [
                    ['type' => 'Early bird', 'quantity' => 30, 'price' => 12.5, 'description' => 'First thirty'],
                    ['type' => 'Free pass', 'quantity' => 5, 'price' => 0, 'description' => null],
                    ['type' => 'General Admission', 'quantity' => null, 'price' => 7, 'description' => null],
                    ['type' => 'No cost given', 'quantity' => null, 'price' => 0, 'description' => null],
                ],
                'venue' => [
                    'name' => 'The Hall',
                    'address1' => '1 Main St',
                    'address2' => 'Floor 2',
                    'city' => 'Springfield',
                    'state' => 'IL',
                    'postal_code' => '62701',
                    'country_code' => 'us',
                ],
                'is_online' => false,
            ],
            [
                'eventbrite_id' => 'eb-2',
                'name' => 'Untitled Event',
                'start_utc' => '2026-06-13T12:00:00Z',
                'start_local' => '2026-06-13 08:00:00',
                'duration' => 72,
                'status' => 'draft',
                'is_upcoming' => true,
                'image_url' => 'https://img.example/only.png',
                'category_id' => null,
                'currency' => null,
                'tickets' => [],
                'venue' => [
                    'name' => 'No Address Place',
                    'address1' => null,
                    'address2' => null,
                    'city' => null,
                    'state' => null,
                    'postal_code' => null,
                    'country_code' => null,
                ],
                'is_online' => true,
            ],
            [
                'eventbrite_id' => 'eb-3',
                'name' => 'Over',
                'start_utc' => '2026-06-13T12:00:00Z',
                'start_local' => '2026-06-13 08:00:00',
                'duration' => 1,
                'status' => 'completed',
                'is_upcoming' => false,
                'image_url' => null,
                'category_id' => null,
                'currency' => '',
                'tickets' => [],
                'venue' => null,
                'is_online' => false,
            ],
            [
                'eventbrite_id' => 'eb-4',
                'name' => 'No date',
                'start_utc' => null,
                'start_local' => null,
                'duration' => null,
                'status' => 'draft',
                'is_upcoming' => false,
                'image_url' => null,
                'category_id' => null,
                'currency' => null,
                'tickets' => [],
                'venue' => null,
                'is_online' => false,
            ],
            [
                'eventbrite_id' => 'eb-5',
                'name' => 'Long and over',
                'start_utc' => '2026-06-05T00:00:00Z',
                'start_local' => '2026-06-04 20:00:00',
                'duration' => 24,
                'status' => 'draft',
                'is_upcoming' => false,
                'image_url' => null,
                'category_id' => null,
                'currency' => null,
                'tickets' => [],
                'venue' => null,
                'is_online' => false,
            ],
            [
                'eventbrite_id' => 'eb-6',
                'name' => 'Open ended',
                'start_utc' => '2026-06-20T18:00:00Z',
                'start_local' => '2026-06-20 14:00:00',
                'duration' => null,
                'status' => 'draft',
                'is_upcoming' => true,
                'image_url' => null,
                'category_id' => null,
                'currency' => null,
                'tickets' => [],
                'venue' => null,
                'is_online' => false,
            ],
            [
                'eventbrite_id' => 'eb-7',
                'name' => 'Odd length',
                'start_utc' => '2026-06-21T18:00:00Z',
                'start_local' => '2026-06-21 14:00:00',
                'duration' => 1.67,
                'status' => 'draft',
                'is_upcoming' => true,
                'image_url' => null,
                'category_id' => null,
                'currency' => null,
                'tickets' => [],
                'venue' => null,
                'is_online' => false,
            ],
            [
                'eventbrite_id' => 'eb-8',
                'name' => 'Started and short',
                'start_utc' => '2026-06-15T11:00:00Z',
                'start_local' => '2026-06-15 07:00:00',
                'duration' => 2,
                'status' => 'draft',
                'is_upcoming' => false,
                'image_url' => null,
                'category_id' => null,
                'currency' => null,
                'tickets' => [],
                'venue' => null,
                'is_online' => false,
            ],
            [
                'eventbrite_id' => 'eb-9',
                'name' => 'A day long and running',
                'start_utc' => '2026-06-15T00:00:00Z',
                'start_local' => '2026-06-14 20:00:00',
                'duration' => 24,
                'status' => 'draft',
                'is_upcoming' => true,
                'image_url' => null,
                'category_id' => null,
                'currency' => null,
                'tickets' => [],
                'venue' => null,
                'is_online' => false,
            ],
        ], $json['events']);
    }

    public function test_a_person_with_no_timezone_is_read_in_utc(): void
    {
        $owner = $this->createOwner();
        $owner->timezone = '';
        $owner->save();
        $schedule = $this->createRole($owner, 'talent');

        $this->fakeEventbrite(['first_name' => 'Ada', 'organization_id' => 'org-1'], [
            ['id' => 'eb-1', 'name' => ['text' => 'A'], 'start' => ['utc' => '2026-06-20T18:00:00Z'], 'end' => ['utc' => '2026-06-20T19:30:00Z']],
        ]);

        $json = $this->connect($owner, $schedule)->assertOk()->json();

        $this->assertSame('Ada', $json['user_name']);
        $this->assertSame('2026-06-20 18:00:00', $json['events'][0]['start_local']);
        $this->assertSame(1.5, $json['events'][0]['duration']);
    }

    public function test_the_name_falls_back_to_the_address_and_then_to_a_word(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $events = [['id' => 'eb-1', 'name' => ['text' => 'A']]];

        $this->fakeEventbrite(['first_name' => 'Ada', 'last_name' => 'Lovelace', 'organization_id' => 'org-1'], $events);
        $this->assertSame('Ada Lovelace', $this->connect($owner, $schedule)->json('user_name'));

        $this->fakeEventbrite(['name' => '  ', 'emails' => [['email' => 'eve@gmail.com']], 'organization_id' => 'org-1'], $events);
        $this->assertSame('eve@gmail.com', $this->connect($owner, $schedule)->json('user_name'));

        $this->fakeEventbrite(['organization_id' => 'org-1'], $events);
        $this->assertSame(__('messages.eventbrite_user'), $this->connect($owner, $schedule)->json('user_name'));
    }

    public function test_the_organisation_is_looked_up_when_the_person_does_not_name_one(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        $events = [['id' => 'eb-1', 'name' => ['text' => 'A']]];

        $this->fakeEventbrite(['name' => 'Eve', 'id' => 'u-1'], $events, [['id' => 'org-1'], ['id' => 'org-2']]);
        $this->connect($owner, $schedule)->assertOk()->assertJsonPath('events.0.eventbrite_id', 'eb-1');

        $this->fakeEventbrite(['name' => 'Eve', 'id' => 'u-1'], $events, []);
        $this->connect($owner, $schedule)->assertStatus(422)->assertExactJson(['error' => __('messages.eventbrite_no_organization')]);

        $this->fakeEventbrite(['name' => 'Eve'], $events, [['id' => 'org-1']]);
        $this->connect($owner, $schedule)->assertStatus(422)->assertExactJson(['error' => __('messages.eventbrite_no_organization')]);

        $this->fakeEventbrite(['name' => 'Eve', 'organization_id' => 'org-2'], $events);
        $this->connect($owner, $schedule)->assertStatus(422)->assertExactJson(['error' => __('messages.eventbrite_no_events')]);
    }

    public function test_a_refused_token_is_a_connection_failure(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        Http::fake(['www.eventbriteapi.com/*' => Http::response(['error' => 'INVALID_AUTH'], 401)]);

        $this->connect($owner, $schedule)->assertStatus(422)->assertExactJson(['error' => __('messages.eventbrite_connection_failed')]);
    }

    public function test_the_import_keeps_eventbrites_picture_as_the_flyer(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');

        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        Http::fake([
            'www.eventbriteapi.com/*' => Http::response(['description' => '<p>From Eventbrite</p>']),
            '93.184.216.34/*' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        ]);

        $before = glob(storage_path('app/temp').'/eventbrite_*') ?: [];

        $this->actingAs($owner)
            ->postJson(route('event.eventbrite_import', ['subdomain' => $schedule->subdomain]), [
                'token' => 'eb-token',
                'eventbrite_id' => '12345',
                'name' => 'Pictured Night',
                'start_local' => '2026-09-10 20:00:00',
                'image_url' => 'https://93.184.216.34/flyer.png',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $event = Event::where('name', 'Pictured Night')->sole();
        $stored = $event->getRawOriginal('flyer_image_url');
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.png$/', (string) $stored);
        Storage::disk(config('filesystems.default'))->assertExists((config('filesystems.default') == 'local' ? 'public/' : '').$stored);
        $this->assertSame($before, glob(storage_path('app/temp').'/eventbrite_*') ?: [], 'the downloaded file is removed from temp');
    }

    public function test_an_import_without_a_picture_has_no_flyer(): void
    {
        $owner = $this->createOwner();
        $schedule = $this->createRole($owner, 'talent');
        Http::fake(['www.eventbriteapi.com/*' => Http::response(['description' => '<p>From Eventbrite</p>'])]);

        $this->actingAs($owner)
            ->postJson(route('event.eventbrite_import', ['subdomain' => $schedule->subdomain]), [
                'token' => 'eb-token',
                'eventbrite_id' => '12345',
                'name' => 'Plain Night',
                'start_local' => '2026-09-10 20:00:00',
            ])
            ->assertOk();

        $this->assertNull(Event::where('name', 'Plain Night')->sole()->getRawOriginal('flyer_image_url'));
    }
}
