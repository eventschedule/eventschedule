<?php

namespace Tests\Feature;

use App\Http\Middleware\CacheableMarketingResponse;
use App\Http\Sessions\WaitingHandoff;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Events\AgendaHandoff;
use App\Services\Events\FlyerHandoff;
use App\Services\Events\ToolHandoff;
use App\Services\Storage\StoredFiles;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Publish as a live event" on the free flyer maker (/event-flyer-maker), through the tools' shared
 * hand-off (ToolHandoff): the tool posts the flyer's details and the flyer as a picture, the server
 * keeps the details two hours under a token and the picture privately on the disk beside them
 * (FlyerHandoff), and the address it answers with leads a signed-in person to a filled event form
 * and anybody else through sign-up and their first schedule to the same form. The form shows the
 * flyer as the event's picture, and Save makes it the event's flyer through the form's own path.
 */
class FlyerMakerPublishTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
    }

    private function flyer(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Midnight Jazz Session',
            'tagline' => 'Standards, new work and a late jam',
            'date' => '2027-03-12',
            'start' => '20:00',
            'end' => '23:30',
            'when' => '',
            'mode' => 'venue',
            'venue' => 'The Blue Room',
            'address' => '214 Harbor Street',
            'online' => '',
            'price' => '$15 advance, $20 at the door',
            'line' => 'Doors 7:30 PM. All ages.',
            'host' => 'Harbor Arts Collective',
            'link' => 'harborarts.org/jazz',
            'image' => UploadedFile::fake()->image('flyer.jpg', 1080, 1080),
        ], $overrides);
    }

    private function publish(array $payload = []): string
    {
        $url = $this->post(route('flyer_maker.publish'), $payload ?: $this->flyer(), ['Accept' => 'application/json'])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->json('url');

        $this->assertMatchesRegularExpression('~/flyer-maker/start/[A-Za-z0-9]{40}$~', $url);
        $this->assertStringNotContainsString('Jazz', $url, 'the flyer itself never rides in an address');

        return substr($url, -40);
    }

    private function postFlyer(array $payload)
    {
        return $this->post(route('flyer_maker.publish'), $payload, ['Accept' => 'application/json']);
    }

    private function disk()
    {
        return Storage::disk(config('filesystems.default'));
    }

    /** A file of these bytes under a picture's name and type, as a browser would send it. */
    private function upload(string $bytes, string $name = 'flyer.jpg', string $type = 'image/jpeg'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'flyer');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, $type, null, true);
    }

    private function hiddenValue(string $html, string $name): string
    {
        preg_match('/<input type="hidden" name="'.$name.'" id="'.$name.'" value="([^"]*)"/', $html, $m);

        return html_entity_decode($m[1] ?? '', ENT_QUOTES);
    }

    private function inputValue(string $html, string $id): string
    {
        preg_match('/id="'.$id.'"[^>]*value="([^"]*)"/', $html, $m);

        return $m[1] ?? '';
    }

    /** One value of the form's EventEditConfig island, as JSON. */
    private function config(string $html, string $key): mixed
    {
        $this->assertMatchesRegularExpression('/\n\s+'.$key.': (.*),\n/', $html, "{$key} is not in the form's data");
        preg_match('/\n\s+'.$key.': (.*),\n/', $html, $m);

        return json_decode($m[1], true);
    }

    // ---- The endpoint ------------------------------------------------------------------------

    public function test_publish_keeps_the_details_and_the_picture_privately(): void
    {
        $token = $this->publish();

        $kept = FlyerHandoff::find($token);
        $this->assertSame('flyer', $kept['kind']);
        $this->assertSame('Midnight Jazz Session', $kept['title']);
        $this->assertSame('The Blue Room', $kept['venue']);
        $this->assertArrayNotHasKey('website', $kept);

        // The picture waits on the disk, not in the cache (a database table on hosted), and privately.
        $this->assertTrue(FlyerHandoff::isHandoffPath($kept['image']));
        $this->disk()->assertExists($kept['image']);
        $this->assertSame('private', $this->disk()->getVisibility($kept['image']));
        $this->assertNull(AgendaHandoff::find($token), 'a flyer is no agenda');
    }

    public function test_publish_is_a_post_needing_no_csrf_token_and_starts_no_session(): void
    {
        $this->assertContains($this->get('/event-flyer-maker/publish')->status(), [404, 405]);
        $route = Route::getRoutes()->getByName('flyer_maker.publish');
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains(ValidateCsrfToken::class, $route->excludedMiddleware());
        $this->assertContains('flyer_maker.publish', CacheableMarketingResponse::STATELESS_ROUTES);
        $this->post('/flyer-maker/start/'.str_repeat('a', 40))->assertStatus(405);
    }

    public function test_publish_refuses_what_the_tool_would_never_send(): void
    {
        $cases = [
            'title' => ['title' => ''],
            'date' => ['date' => '12/03/2027'],
            'start' => ['start' => '25:00'],
            'mode' => ['mode' => 'teleport'],
            'price' => ['price' => str_repeat('9', 81)],
            'link' => ['link' => str_repeat('a', 301)],
            'image' => ['image' => null],
        ];
        foreach ($cases as $field => $override) {
            $this->postFlyer($this->flyer($override))->assertStatus(422)->assertJsonValidationErrors($field);
        }
        $this->assertSame([], $this->disk()->allFiles(FlyerHandoff::DIR), 'nothing refused is kept');
    }

    /** By the bytes, not the name or the type the browser claims: no SVG, no script, nothing tiny or huge. */
    public function test_publish_takes_only_a_real_picture_of_a_flyers_size(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="800"><script>alert(1)</script></svg>';
        $refused = [
            'an svg' => $this->upload($svg, 'flyer.svg', 'image/svg+xml'),
            'an svg named a jpeg' => $this->upload($svg),
            'text named a jpeg' => $this->upload('<?php echo "not a picture";'),
            'a gif' => UploadedFile::fake()->image('flyer.gif', 800, 800),
            'too small' => UploadedFile::fake()->image('flyer.jpg', 120, 120),
            'too large a side' => UploadedFile::fake()->image('flyer.png', 4200, 900),
        ];
        foreach ($refused as $what => $image) {
            $this->postFlyer($this->flyer(['image' => $image]))->assertStatus(422)->assertJsonMissing(['url']);
        }

        $this->postFlyer($this->flyer(['image' => UploadedFile::fake()->create('flyer.jpg', FlyerHandoff::MAX_IMAGE_KB + 10, 'image/jpeg')]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('image');

        $this->assertSame([], $this->disk()->allFiles(FlyerHandoff::DIR));

        // A PNG is taken as well as a JPEG.
        $this->assertNotNull(FlyerHandoff::find($this->publish($this->flyer(['image' => UploadedFile::fake()->image('flyer.png', 900, 1600)]))));
    }

    public function test_publish_refuses_an_oversized_body_before_reading_it(): void
    {
        $this->call('POST', route('flyer_maker.publish'), $this->flyer(), [], [], ['CONTENT_LENGTH' => FlyerHandoff::MAX_BYTES + 1, 'HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)
            ->assertJsonMissing(['url']);
    }

    public function test_the_honeypot_stops_a_bot(): void
    {
        $this->postFlyer($this->flyer(['website' => 'https://spam.example']))->assertStatus(422)->assertJsonMissing(['url']);
        $this->assertSame([], $this->disk()->allFiles(FlyerHandoff::DIR));
    }

    public function test_publish_is_limited_per_visitor(): void
    {
        for ($i = 0; $i < FlyerHandoff::PER_HOUR; $i++) {
            $this->postFlyer($this->flyer())->assertOk();
        }

        $this->postFlyer($this->flyer())->assertStatus(429)->assertJsonMissing(['url']);
    }

    // ---- Signed in -------------------------------------------------------------------------

    public function test_signed_in_it_opens_the_event_form_filled_in_with_the_flyer_attached(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'Europe/London', 'country_code' => 'US']);
        $token = $this->publish();

        $this->actingAs($owner)->get('/flyer-maker/start/'.$token)
            ->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]));

        $html = $this->get(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]))
            ->assertOk()
            ->assertSee('value="Midnight Jazz Session"', false)
            ->assertSee('data-handoff-guide="flyer"', false)
            ->assertSee(__('messages.flyer_guide_step_details'))
            ->assertSee(__('messages.flyer_guide_tickets_link'))
            ->assertSee(__('messages.flyer_guide_where_venue'))
            ->assertSee('data-flyer-guide-picture', false)
            ->getContent();

        // 8 PM to 11:30 PM on March 12, in the schedule's own clock.
        $this->assertSame('2027-03-12 20:00:00', $this->hiddenValue($html, 'starts_at'));
        $this->assertSame('3.5', $this->hiddenValue($html, 'duration'));
        $this->assertStringContainsString('handoffGuide: true', $html);
        $this->assertSame('Standards, new work and a late jam', html_entity_decode($this->inputValue($html, 'short_description'), ENT_QUOTES));
        $this->assertMatchesRegularExpression('/<textarea v-pre id="description"[^>]*>Doors 7:30 PM\. All ages\.<\/textarea>/', $html);

        // The venue as a new one, typed in, saved only by Save; in person.
        $this->assertSame('create_new', $this->config($html, 'venueType'));
        $this->assertSame('The Blue Room', $this->config($html, 'venueName'));
        $this->assertSame('214 Harbor Street', $this->config($html, 'venueAddress1'));
        $this->assertSame('in_person', $this->config($html, 'handoffWhere'));
        $this->assertSame(0, Role::where('type', 'venue')->count(), 'opening the form makes no venue');

        // The link is where tickets are sold, with the flyer's price range.
        $event = $this->config($html, 'eventForPage');
        $this->assertSame('https://harborarts.org/jazz', $event['registration_url']);
        $this->assertEquals(15, $event['ticket_price']);
        $this->assertEquals(20, $event['ticket_price_max']);

        // The flyer is attached: shown, and its token posted back by Save.
        $this->assertSame($token, $this->hiddenValue($html, 'handoff_flyer'));
        $this->assertStringContainsString('src="'.route('flyer_maker.image', ['token' => $token]).'"', $html);
        $image = $this->get(route('flyer_maker.image', ['token' => $token]))->assertOk();
        $this->assertSame('image/jpeg', $image->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $image->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $image->headers->get('X-Content-Type-Options'));
        $this->assertSame(0, Event::count(), 'opening a form saves nothing');
    }

    public function test_the_picture_is_shown_only_to_somebody_signed_in_and_only_for_a_flyer(): void
    {
        $token = $this->publish();
        $agenda = AgendaHandoff::store(['name' => 'A', 'days' => 1, 'items' => [['day' => 1, 'title' => 'A']]]);

        $this->get(route('flyer_maker.image', ['token' => $token]))->assertRedirect();
        $this->actingAs($this->createOwner());
        $this->get(route('flyer_maker.image', ['token' => $agenda]))->assertNotFound();
        $this->get(route('flyer_maker.image', ['token' => str_repeat('Z', 40)]))->assertNotFound();
    }

    public function test_save_makes_the_handed_off_flyer_the_events_flyer_and_lets_it_go(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'UTC']);
        $token = $this->publish();
        $picture = FlyerHandoff::find($token)['image'];

        $this->actingAs($owner)->post(route('event.store', ['subdomain' => $role->subdomain]), [
            'name' => 'Midnight Jazz Session',
            'starts_at' => '2027-03-12 20:00:00',
            'duration' => 3.5,
            'schedule_type' => 'one_time',
            'handoff_flyer' => $token,
        ])->assertRedirect();

        $event = Event::where('name', 'Midnight Jazz Session')->firstOrFail();
        $this->assertMatchesRegularExpression('/^flyer_[a-z0-9]{32}\.jpg$/', (string) $event->getAttributes()['flyer_image_url']);
        $this->disk()->assertExists(StoredFiles::path($event->getAttributes()['flyer_image_url']));

        // Used: the waiting picture and the hand-off are gone, so a second save cannot reuse it.
        $this->disk()->assertMissing($picture);
        $this->assertNull(FlyerHandoff::find($token));
    }

    /** Removed on the form, or replaced by an upload: the save does what the person chose. */
    public function test_a_flyer_removed_or_replaced_on_the_form_is_not_used(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'UTC']);
        $base = ['starts_at' => '2027-03-12 20:00:00', 'duration' => 2, 'schedule_type' => 'one_time'];

        $removed = $this->publish();
        $this->actingAs($owner)->post(route('event.store', ['subdomain' => $role->subdomain]), $base + ['name' => 'Removed'])->assertRedirect();
        $this->assertNull(Event::where('name', 'Removed')->firstOrFail()->getAttributes()['flyer_image_url']);
        $this->assertNotNull(FlyerHandoff::imagePath(FlyerHandoff::find($removed)), 'unused, it waits for the prune');

        $replaced = $this->publish();
        $this->post(route('event.store', ['subdomain' => $role->subdomain]), $base + [
            'name' => 'Replaced',
            'handoff_flyer' => $replaced,
            'flyer_image' => UploadedFile::fake()->image('mine.png', 600, 800),
        ])->assertRedirect();
        $this->assertStringEndsWith('.png', (string) Event::where('name', 'Replaced')->firstOrFail()->getAttributes()['flyer_image_url']);
        $this->assertNotNull(FlyerHandoff::imagePath(FlyerHandoff::find($replaced)));

        // Or by a flyer the AI drew, or a copy's: neither was issued here, so the event has none.
        foreach (['ai_flyer_image', 'clone_flyer_image'] as $i => $field) {
            $kept = $this->publish();
            $this->post(route('event.store', ['subdomain' => $role->subdomain]), $base + ['name' => 'Other '.$i, 'handoff_flyer' => $kept, $field => 'flyer_other.png'])->assertRedirect();
            $this->assertNull(Event::where('name', 'Other '.$i)->firstOrFail()->getAttributes()['flyer_image_url'], $field);
            $this->assertNotNull(FlyerHandoff::imagePath(FlyerHandoff::find($kept)), $field);
        }
    }

    public function test_a_stale_foreign_or_made_up_token_is_harmless(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $agenda = AgendaHandoff::store(['name' => 'An agenda', 'days' => 1, 'items' => [['day' => 1, 'title' => 'A']]]);
        $expired = $this->publish();
        $this->travel(ToolHandoff::TTL_MINUTES + 1)->minutes();

        foreach ([$expired, $agenda, str_repeat('Z', 40), '../../etc', 'x'] as $token) {
            $this->actingAs($owner)
                ->get(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]))
                ->assertOk()
                ->assertDontSee('data-handoff-guide', false)
                ->assertDontSee('name="handoff_flyer"', false)
                ->assertDontSee('Midnight Jazz Session');

            $this->post(route('event.store', ['subdomain' => $role->subdomain]), [
                'name' => 'Posted with '.substr($token, 0, 4), 'starts_at' => '2027-03-12 20:00:00', 'duration' => 2, 'schedule_type' => 'one_time',
                'handoff_flyer' => $token,
            ])->assertRedirect();
        }

        $this->assertSame(0, Event::whereNotNull('flyer_image_url')->count(), 'no token that is not a waiting flyer gives an event a flyer');
        $this->get('/flyer-maker/start/'.$expired)->assertRedirect(route('home'))->assertSessionHas('error', __('messages.flyer_handoff_expired'));
        // An agenda's token is no flyer's: the flyer maker's start address does not take it.
        $this->get('/flyer-maker/start/'.$agenda)->assertRedirect(route('home'));
        auth()->logout();
        $this->get('/flyer-maker/start/'.str_repeat('Q', 40))->assertRedirect(marketing_url('/event-flyer-maker'));
    }

    /** What the flyer says, as far as the form can say it truly. */
    public function test_free_a_written_date_online_and_a_price_without_a_link(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['timezone' => 'UTC']);
        $this->actingAs($owner);

        $free = $this->publish($this->flyer(['price' => 'Free', 'link' => '', 'when' => 'Every Friday in June, 8 PM', 'mode' => 'online', 'online' => 'https://zoom.us/j/123']));
        $html = $this->get(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $free]))->assertOk()
            ->assertSee(__('messages.flyer_guide_tickets_free'))
            ->assertSee(__('messages.flyer_guide_intro_no_date'))
            ->assertSee('Every Friday in June, 8 PM')
            ->assertSee(__('messages.flyer_guide_where_online'))
            ->getContent();
        $this->assertSame('', $this->hiddenValue($html, 'starts_at'), 'a date written out is not guessed at');
        $this->assertSame('online', $this->config($html, 'handoffWhere'));
        $event = $this->config($html, 'eventForPage');
        $this->assertSame('https://zoom.us/j/123', $event['event_url']);
        $this->assertEmpty($event['registration_url'] ?? null);
        $this->assertNull($event['ticket_price'] ?? null);

        $priced = $this->publish($this->flyer(['price' => '€12,50', 'link' => '', 'venue' => '', 'address' => '']));
        $html = $this->get(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $priced]))->assertOk()
            ->assertSee(e(__('messages.flyer_guide_tickets_price', ['price' => '€12,50'])), false)
            ->getContent();
        $this->assertStringContainsString(__('messages.price').': €12,50', html_entity_decode($html, ENT_QUOTES));
        $event = $this->config($html, 'eventForPage');
        $this->assertEmpty($event['registration_url'] ?? null, 'a price alone does not say where tickets are sold');
        $this->assertNull($this->config($html, 'handoffWhere'), 'no venue on the flyer: the last choice stands');
    }

    /** Signed in with no schedule of their own: the schedule first, then the form. */
    public function test_signed_in_without_a_schedule_the_schedule_comes_first(): void
    {
        $user = $this->createOwner();
        $token = $this->publish();

        $this->actingAs($user)->get('/flyer-maker/start/'.$token)
            ->assertRedirect(route('new', ['type' => 'talent']))
            ->assertSessionHas(WaitingHandoff::KEY, $token);

        $role = $this->submitNewScheduleForm('talent', ['name' => 'Harbor Arts']);

        $this->scheduleStoreResponse->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]));
        $this->assertFalse(session()->has(WaitingHandoff::KEY));
    }

    // ---- Signed out: through sign-up ----------------------------------------------------------

    public function test_signed_out_the_flyer_survives_sign_up_and_fills_the_first_event(): void
    {
        $token = $this->publish();

        $this->get('/flyer-maker/start/'.$token)->assertRedirect(route('sign_up', ['flyer' => $token]));
        config(['app.hosted' => true]);
        $this->get(route('sign_up', ['flyer' => $token]))
            ->assertOk()
            ->assertSee(__('messages.flyer_signup_note'))
            ->assertDontSee(__('messages.agenda_signup_note'));
        $this->assertSame($token, session(WaitingHandoff::KEY));

        config(['app.hosted' => true, 'app.is_testing' => false]);
        Notification::fake();
        Cache::put('signup_code_email_654321', 'flyer@eventschedule-test.org', now()->addMinutes(10));

        $this->post(app_url('/sign_up'), [
            'name' => 'Flyer Person',
            'email' => 'flyer@eventschedule-test.org',
            'password' => 'correct-horse-battery',
            'verification_code' => '654321',
            'terms' => '1',
        ], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120 Safari/537.36'])
            ->assertRedirect(route('new', ['type' => 'talent'], false));

        config(['app.is_testing' => true]);
        $user = User::where('email', 'flyer@eventschedule-test.org')->firstOrFail();
        $this->actingAs($user);

        $role = $this->submitNewScheduleForm('talent', ['name' => 'Harbor Arts']);
        $this->scheduleStoreResponse->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]));

        $html = $this->get(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]))
            ->assertOk()
            ->assertSee(__('messages.next_step_add_first_event'))
            ->assertSee('data-handoff-guide="flyer"', false)
            ->assertSee('value="Midnight Jazz Session"', false)
            ->getContent();
        $this->assertSame($token, $this->hiddenValue($html, 'handoff_flyer'));
        $this->assertStringNotContainsString('<section class="import-options', $html, 'the import band stands aside for a flyer already brought in');
        // The first event keeps the flyer row open, so the picture is in view.
        $this->assertMatchesRegularExpression('/<div id="event-flyer-body"[^>]*v-show="flyerOpen"\s*>/', $html);
    }

    /** Somebody with an account who signs in from the sign-up page's link instead. */
    public function test_signing_in_on_the_way_goes_to_the_form_of_their_schedule(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $token = $this->publish();

        $this->get(route('sign_up', ['flyer' => $token]))->assertOk();

        $this->actingAs($owner)->get(route('home'))
            ->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]));
        $this->assertFalse(session()->has(WaitingHandoff::KEY));
    }

    // ---- Cleaning up -------------------------------------------------------------------------

    public function test_the_hourly_prune_deletes_pictures_whose_time_has_passed(): void
    {
        $old = FlyerHandoff::find($this->publish())['image'];
        $this->travel(ToolHandoff::TTL_MINUTES + 1)->minutes();
        $fresh = FlyerHandoff::find($this->publish())['image'];
        $this->disk()->put(FlyerHandoff::DIR.'/notes.txt', 'not ours');

        Artisan::call('app:prune-tool-handoffs');

        $this->disk()->assertMissing($old);
        $this->disk()->assertExists($fresh);
        $this->disk()->assertExists(FlyerHandoff::DIR.'/notes.txt');
    }

    public function test_the_tool_offers_publish_and_says_what_it_sends(): void
    {
        $this->get('/event-flyer-maker')
            ->assertOk()
            ->assertSee('data-publish-url="'.route('flyer_maker.publish').'"', false)
            ->assertSee('unless you choose to publish it as a live event')
            ->assertDontSee('nothing you add leaves your browser.', false);

        $vue = file_get_contents(resource_path('js/components/FlyerMaker.vue'));
        $this->assertStringContainsString('<PublishLiveEvent', $vue);
        $this->assertStringContainsString("Creates a free event page people can follow; we'll bring your flyer and details in.", $vue);
        $this->assertStringContainsString('Publish as a live event', file_get_contents(resource_path('js/components/PublishLiveEvent.vue')));
        // Both tools send through the one shared request.
        $this->assertStringContainsString("from '../tools/handoff.js'", file_get_contents(resource_path('js/flyer-maker/publish.js')));
        $this->assertStringContainsString("from '../tools/handoff.js'", file_get_contents(resource_path('js/agenda-maker/publish.js')));
    }
}
