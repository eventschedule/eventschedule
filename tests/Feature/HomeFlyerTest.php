<?php

namespace Tests\Feature;

use App\Http\Middleware\CacheableMarketingResponse;
use App\Http\Middleware\TrackMarketingVisit;
use App\Http\Sessions\WaitingHandoff;
use App\Models\BlocklistEntry;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\Blocklist;
use App\Services\Ai\FlyerReader;
use App\Services\Ai\GeminiClient;
use App\Services\Events\FlyerHandoff;
use App\Services\Events\FlyerPage;
use App\Services\Events\FlyerReads;
use App\Services\Events\ToolHandoff;
use App\Services\GuestPages\LightsDesign;
use App\Services\GuestPages\PageDesign;
use App\Services\Marketing\HeroExperiment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Drop your flyer here" on the homepage (HomeFlyerController): a flyer is read for whoever drops
 * it, and "Start free" takes it, the page's name, its design and the flyer's own colours through
 * sign-up to a schedule that is live with the event on it.
 *
 * Reading costs money and anybody may ask, so most of this is who is turned away, and that a
 * refusal never costs a reading. No test here reaches the AI provider: GeminiClient::fakeResponses()
 * stands in, and counts.
 */
class HomeFlyerTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private int $readings = 0;

    private const SAID = ['page' => 'The Boathouse', 'about' => 'Live soul nights with a full band.', 'title' => 'Harbor Soul Night', 'date' => '2027-01-16', 'start' => '21:00', 'end' => '01:00', 'venue' => 'The Boathouse', 'address' => '14 Pier Road', 'price' => '$15'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
        $this->travelTo('2026-12-22 12:00:00');
        $this->gemini(self::SAID);
    }

    protected function tearDown(): void
    {
        GeminiClient::fakeResponses(null);
        parent::tearDown();
    }

    private function gemini(?array $row): void
    {
        GeminiClient::fakeResponses(function () use ($row) {
            $this->readings++;

            return $row === null ? null : [$row];
        });
    }

    private function picture(int $shade = 0, int $width = 600, int $height = 800): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, $shade % 256, 40));
        $path = tempnam(sys_get_temp_dir(), 'flyer');
        imagejpeg($image, $path);

        return new UploadedFile($path, 'flyer.jpg', 'image/jpeg', null, true);
    }

    private function read(array $payload = [], array $headers = [])
    {
        return $this->post('/flyer/read', $payload + ['image' => $this->picture()], $headers + ['Accept' => 'application/json']);
    }

    private function keep(array $payload = [], array $headers = [])
    {
        return $this->post('/flyer/keep', $payload + [
            'title' => 'Harbor Soul Night', 'date' => '2027-01-16', 'start' => '21:00', 'end' => '01:00',
            'venue' => 'The Boathouse', 'address' => '14 Pier Road', 'price' => '$15',
            'page_name' => 'Harbor Nights', 'page_about' => 'Live soul nights with a full band.', 'design' => 'lights', 'colors' => ['#e5572e', '#f6ca37', '#24f0ed'],
            'image' => $this->picture(),
        ], $headers + ['Accept' => 'application/json']);
    }

    private function token(array $payload = []): string
    {
        $url = $this->keep($payload)->assertOk()->json('url');
        $this->assertMatchesRegularExpression('~/flyer-maker/start/[A-Za-z0-9]{40}$~', $url);

        return substr($url, -40);
    }

    // ------------------------------------------------------------- reading

    public function test_a_flyer_is_read_and_nothing_of_it_is_kept(): void
    {
        $said = $this->read()->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('flyer');

        $this->assertSame(array_keys(FlyerReader::FIELDS), array_keys($said));
        $this->assertSame('Harbor Soul Night', $said['title']);
        $this->assertSame('', $said['link'], 'what the flyer does not say is empty, and never missing');
        $this->assertSame([], Storage::disk(config('filesystems.default'))->allFiles());
        $this->assertSame(0, Event::count() + Role::count());
    }

    public function test_the_same_picture_is_paid_for_once(): void
    {
        $this->read()->assertOk();
        $this->read()->assertOk()->assertJsonPath('flyer.title', 'Harbor Soul Night');
        $this->assertSame(1, $this->readings);

        $this->read(['image' => $this->picture(90)])->assertOk();
        $this->assertSame(2, $this->readings);
    }

    /** A flyer is a stranger's words: they come back as short plain text whatever they are. */
    public function test_what_a_flyer_says_is_cut_to_plain_short_text(): void
    {
        $this->gemini(['title' => str_repeat('Long ', 200), 'page' => ['not', 'text'], 'date' => 'soon', 'start' => '9pm', 'venue' => "<script>alert(1)</script>Room\n\n2", 'other' => 'dropped']);
        $said = $this->read()->assertOk()->json('flyer');

        $this->assertLessThanOrEqual(FlyerReader::FIELDS['title'], mb_strlen($said['title']));
        $this->assertSame('', $said['page']);
        $this->assertSame('', $said['date']);
        $this->assertSame('', $said['start']);
        $this->assertStringNotContainsString('<', $said['venue']);
        $this->assertArrayNotHasKey('other', $said);
    }

    public function test_one_visitor_has_so_many_readings_and_everybody_together_so_many_a_day(): void
    {
        for ($i = 0; $i < FlyerReads::PER_HOUR; $i++) {
            $this->read(['image' => $this->picture($i * 10)])->assertOk();
        }
        $this->read(['image' => $this->picture(250)])->assertStatus(429)->assertJsonStructure(['message']);
        $this->assertSame(FlyerReads::PER_HOUR, $this->readings, 'a refusal is not paid for');

        // Another visitor still can, until the day's share for everybody is gone.
        config(['marketing.flyer_reads_per_day' => FlyerReads::PER_HOUR + 1]);
        $other = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->read(['image' => $this->picture(120 + (int) $ip)]);
        $other('198.51.100.7')->assertOk();
        $other('203.0.113.9')->assertStatus(429);
        $this->assertSame(FlyerReads::PER_HOUR + 1, $this->readings);
    }

    public function test_reading_can_be_switched_off(): void
    {
        config(['marketing.flyer_reads_per_day' => 0]);
        $this->read()->assertStatus(429);
        $this->assertSame(0, $this->readings);
    }

    public function test_bots_other_sites_blocked_networks_and_what_is_no_picture_cost_nothing(): void
    {
        $this->read(['website' => 'http://spam.example'])->assertStatus(422);
        $this->read([], ['Sec-Fetch-Site' => 'cross-site'])->assertStatus(422);
        $this->read(['image' => UploadedFile::fake()->create('flyer.pdf', 40, 'application/pdf')])->assertStatus(422);
        $this->read(['image' => UploadedFile::fake()->create('flyer.jpg', FlyerReads::MAX_KB + 1)])->assertStatus(422);
        $this->read(['image' => $this->picture(0, FlyerReads::MAX_SIDE + 100, 200)])->assertStatus(422);
        $this->post('/flyer/read', [], ['Accept' => 'application/json'])->assertStatus(422);

        BlocklistEntry::forceCreate(['type' => Blocklist::IP, 'value' => '127.0.0.1', 'match_key' => '127.0.0.1']);
        cache()->flush();
        $this->read()->assertStatus(422);
        $this->keep()->assertStatus(422);

        $this->assertSame(0, $this->readings);
    }

    /** The captcha is asked of the reading, where the install has one, before anything is counted. */
    public function test_where_there_is_a_captcha_a_reading_needs_it(): void
    {
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret', 'app.is_testing' => false]);

        // With no answer at all it is refused before Cloudflare is asked, so no test calls out.
        $this->read()->assertStatus(422);
        $this->assertSame(0, $this->readings);
    }

    public function test_when_nobody_can_read_it_the_visitor_is_told_nothing_technical(): void
    {
        $this->gemini(null);
        $message = $this->read()->assertStatus(503)->json('message');
        $this->assertStringNotContainsString('Gemini', $message);
    }

    /** Both are posted by the edge's one copy of the page, which has no session and no token. */
    public function test_both_are_posts_that_need_no_session_and_start_none(): void
    {
        foreach (['read', 'keep'] as $door) {
            $this->assertContains($this->get('/flyer/'.$door)->status(), [404, 405]);
            $this->assertContains('home_flyer.'.$door, CacheableMarketingResponse::STATELESS_ROUTES);
            $this->assertContains('home_flyer.'.$door, TrackMarketingVisit::NON_PAGE_ROUTES);
        }
        $this->assertSame([], $this->read()->assertOk()->headers->getCookies());
    }

    // ------------------------------------------------------------- making it real

    public function test_the_page_waits_with_its_flyer_and_leads_to_sign_up_with_its_name_and_design(): void
    {
        $token = $this->token(['design' => 'classic']);

        $page = FlyerPage::find($token);
        $this->assertSame(['Harbor Nights', 'classic', ['#e5572e', '#f6ca37', '#24f0ed']], [$page['name'], $page['design'], $page['colors']]);
        $this->assertSame('private', Storage::disk(config('filesystems.default'))->getVisibility($page['flyer']['image']));

        $to = $this->get('/flyer-maker/start/'.$token)->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('schedule=harbor-nights', $to);
        $this->assertStringContainsString('design=classic', $to);
        $this->actingAs($this->createOwner())->withSession([WaitingHandoff::KEY => $token])->get(route('new', ['type' => 'talent']))
            ->assertOk()->assertSee('name="page_design" value="classic"', false);
    }

    /** A flyer put on by the place it is at makes a venue, with its address filled in. */
    public function test_a_venues_own_flyer_makes_a_venue(): void
    {
        $this->assertSame('talent', FlyerPage::scheduleType(FlyerPage::find($this->token())), 'the place is somebody else');
        $this->assertSame('talent', FlyerPage::scheduleType(null));

        $token = $this->token(['page_name' => 'the boathouse']);
        $to = $this->get('/flyer-maker/start/'.$token)->headers->get('Location');
        $this->assertStringContainsString('type=venue', $to);

        $form = $this->actingAs($this->createOwner())->get('/flyer-maker/start/'.$token)->assertRedirect(route('new', ['type' => 'venue']));
        $this->get($form->headers->get('Location'))->assertOk()->assertSee('value="14 Pier Road"', false);
    }

    public function test_what_is_posted_with_it_is_checked(): void
    {
        $this->keep(['title' => ''])->assertStatus(422);
        $this->keep(['design' => 'neon'])->assertStatus(422);
        $this->keep(['colors' => ['red']])->assertStatus(422);
        $this->keep(['colors' => ['#111111', '#222222', '#333333', '#444444']])->assertStatus(422);
        $this->keep(['image' => UploadedFile::fake()->create('flyer.jpg', 30)])->assertStatus(422);
        $this->keep(['website' => 'x'])->assertStatus(422);
        $this->keep([], ['Sec-Fetch-Site' => 'cross-site'])->assertStatus(422);
        $this->assertSame([], Storage::disk(config('filesystems.default'))->allFiles());
    }

    public function test_keeping_has_a_limit_of_its_own(): void
    {
        for ($i = 0; $i < FlyerHandoff::PER_HOUR; $i++) {
            $this->keep()->assertOk();
        }
        $this->keep()->assertStatus(429);
    }

    /** The whole of it: from the flyer to a public page in its colours, with the event and the flyer on it. */
    public function test_the_first_schedule_goes_live_with_the_flyers_event_in_the_flyers_colours(): void
    {
        foreach (['venue', 'talent', 'curator'] as $type) {
            $user = User::factory()->create(['timezone' => 'America/New_York']);
            $role = $this->makeItReal($user, $type, $this->token());

            $this->assertSame('Harbor Nights', $role->name);
            $this->assertSame('Live soul nights with a full band.', $role->short_description);
            $this->assertTrue(PageDesign::of($role)->key === 'lights');
            $this->assertSame(['#e5572e', '#f6ca37', '#24f0ed'], array_map('strtolower', LightsDesign::lights($role)));

            $event = $role->events()->sole();
            $this->assertSame('Harbor Soul Night', $event->name);
            $this->assertSame('2027-01-16 21:00', $event->getStartDateTime(null, true)->format('Y-m-d H:i'), 'the hour on the flyer is the hour where the event is');
            $this->assertNotEmpty($event->flyer_image_url);
            $this->assertSame(1, (int) $role->events()->sole()->pivot->is_accepted);

            auth()->logout();
            $this->flushSession();
            $html = $this->get('/'.$role->subdomain)->assertOk()->getContent();
            $this->assertStringContainsString('Harbor Soul Night', $html, "{$type}: the event is not on the page");
            $this->assertStringContainsString('gk-lights', $html);
        }
    }

    /** The address over the page on the homepage is the one it gets, however long its name. */
    public function test_a_page_with_a_long_name_gets_the_address_it_was_shown(): void
    {
        $this->assertSame('harbor-nights', FlyerPage::slugOf('Harbor Nights'));
        $this->assertSame('the-harbor-society-for', FlyerPage::slugOf('The Harbor Society for Contemporary Sound'));
        $this->assertSame('orchestrionmuseumsgesellschaft', FlyerPage::slugOf('Orchestrionmuseumsgesellschaftsabend'));
        $this->assertNull(FlyerPage::slugOf('★'));

        $token = $this->token(['page_name' => 'The Harbor Society for Contemporary Sound']);
        $this->assertStringContainsString('schedule=the-harbor-society-for&', $this->get('/flyer-maker/start/'.$token)->headers->get('Location'));
        $this->actingAs(User::factory()->create())->withSession(['signup_schedule_design' => 'lights', 'signup_schedule_name' => 'the-harbor-society-for', WaitingHandoff::KEY => $token]);
        $role = $this->submitNewScheduleForm('talent');

        $this->assertSame(['The Harbor Society for Contemporary Sound', 'the-harbor-society-for'], [$role->name, $role->subdomain]);
    }

    /** Its picture gone, the flyer is spent all the same: the old form cannot publish it again. */
    public function test_a_published_flyer_is_spent_without_its_picture(): void
    {
        $token = $this->token();
        Storage::disk(config('filesystems.default'))->delete(FlyerPage::find($token)['flyer']['image']);
        $role = $this->makeItReal(User::factory()->create(), 'talent', $token);

        $this->assertSame('Harbor Soul Night', $role->events()->sole()->name);
        $this->assertNull(FlyerPage::find($token));
    }

    private function makeItReal(User $user, string $type, string $token): Role
    {
        $this->actingAs($user)->withSession(['signup_schedule_design' => 'lights', 'signup_schedule_name' => 'harbor-nights', WaitingHandoff::KEY => $token]);
        $role = $this->submitNewScheduleForm($type);
        $this->scheduleStoreResponse->assertSessionHasNoErrors()->assertRedirect($role->getGuestUrl())->assertSessionMissing(WaitingHandoff::KEY);

        return $role->fresh();
    }

    /**
     * What goes up is what the person read above the button, and nothing made of it: the price as it
     * is written, the ticket link, and a place of its own, whoever else has one of the same name.
     */
    public function test_what_is_published_is_what_was_shown(): void
    {
        $other = $this->createRole($this->createOwner(), 'venue', ['name' => 'The Boathouse', 'address1' => '1 Canal St', 'city' => 'Leeds', 'country_code' => 'gb', 'accept_requests' => true, 'require_approval' => false]);
        $user = User::factory()->create();
        $token = $this->token(['price' => '£10 (18+)', 'link' => 'tickets.example/harbor']);

        $form = $this->actingAs($user)->withSession([WaitingHandoff::KEY => $token])->get(route('new', ['type' => 'talent']))->assertOk();
        foreach (['Saturday, January 16, 2027, 9:00 PM - 1:00 AM', 'The Boathouse, 14 Pier Road', '£10 (18+)', 'tickets.example/harbor'] as $fact) {
            $form->assertSee('<bdi>'.$fact.'</bdi>', false);
        }

        $event = $this->makeItReal($user, 'talent', $token)->events()->sole();
        $this->assertSame('https://tickets.example/harbor', $event->registration_url);
        $this->assertNull($event->ticket_price);
        $this->assertStringContainsString('£10 (18+)', $event->description);
        $this->assertNotSame($other->id, $event->venue->id);
        $this->assertSame('14 Pier Road', $event->venue->address1);
        $this->assertSame(0, $other->events()->count());
        $this->assertFalse($user->fresh()->roles()->where('roles.id', $other->id)->exists(), 'followed a stranger with no word about it');
    }

    /** The form publishes the flyer it showed, whatever another tab has brought since. */
    public function test_with_two_flyers_waiting_the_form_publishes_its_own(): void
    {
        $user = User::factory()->create();
        $first = $this->token();
        $second = $this->token(['title' => 'Another Night']);
        $this->actingAs($user)->withSession([WaitingHandoff::KEY => $second]);
        $role = $this->submitNewScheduleForm('venue', ['publish_flyer' => $first]);

        $this->assertSame('Harbor Soul Night', $role->events()->sole()->name);
        $this->assertNotNull(FlyerPage::find($second));
    }

    /** A save that fails on its last rows leaves no half of the event, and the form opens with the flyer. */
    public function test_a_publish_that_breaks_half_way_leaves_no_event_and_opens_the_form_with_the_flyer(): void
    {
        $user = User::factory()->create();
        $token = $this->token();
        // Its agenda, the last rows a save writes.
        DB::connection()->beforeExecuting(fn (string $sql) => str_starts_with($sql, 'delete from `event_parts`') ? throw new \RuntimeException('the agenda') : null);
        $this->actingAs($user)->withSession([WaitingHandoff::KEY => $token]);
        $role = $this->submitNewScheduleForm('venue', ['publish_flyer' => $token]);

        $this->assertSame(0, Event::count());
        $this->scheduleStoreResponse->assertRedirect(route('event.create', ['subdomain' => $role->subdomain, 'flyer' => $token]));
        $this->get($this->scheduleStoreResponse->headers->get('Location'))->assertOk()->assertSee('Harbor Soul Night');
        $this->assertFalse(WaitingHandoff::exists());
    }

    /** The homepage's measure rides the address the button leads to, and is there when they sign up. */
    public function test_a_sign_up_from_a_flyer_is_the_homepages(): void
    {
        config(['app.is_nexus' => true]);
        $this->get('/flyer-maker/start/'.$this->token().'?hero='.HeroExperiment::DEFAULT, ['Referer' => marketing_url('/')])->assertRedirect();

        $this->assertSame(HeroExperiment::DEFAULT, session(HeroExperiment::SESSION_KEY));
    }

    /** Somebody who never makes an account leaves nothing behind: not the picture, and not what it said. */
    public function test_without_an_account_the_flyer_is_gone_within_three_hours(): void
    {
        $token = $this->token();
        $this->assertCount(1, Storage::disk(config('filesystems.default'))->allFiles());

        // Both rails prune every hour (CronRailSyncTest), so the wait is the hand-off's time and one hour at most.
        $this->travel(ToolHandoff::TTL_MINUTES + 1)->minutes();
        $this->artisan('app:prune-tool-handoffs')->assertSuccessful();

        $this->assertSame([], Storage::disk(config('filesystems.default'))->allFiles());
        $this->assertNull(FlyerPage::find($token));
        $this->read()->assertOk();
        $this->travel(61)->minutes();
        $this->read()->assertOk();
        $this->assertSame(2, $this->readings, 'the words outlived their hour');
    }

    /** A flyer with no date on it cannot be an event yet: the event form opens with the rest filled in. */
    public function test_a_flyer_with_no_date_opens_the_event_form(): void
    {
        $user = User::factory()->create();
        $token = $this->token(['date' => '']);
        $this->actingAs($user)->withSession([WaitingHandoff::KEY => $token])->get(route('new', ['type' => 'venue']))
            ->assertOk()->assertSee(__('messages.flyer_page_next'))->assertDontSee('name="publish_flyer"', false);

        $this->actingAs($user)->withSession([WaitingHandoff::KEY => $token])
            ->post(route('role.store'), ['name' => 'Harbor Nights', 'type' => 'venue', 'email' => $user->email, 'timezone' => 'UTC', 'language_code' => 'en', 'publish_flyer' => $token]);
        $this->assertSame(0, Event::count(), 'an event with no date was published');
    }

    /** A flyer from the flyer maker says nothing of a page, and goes on as it always did. */
    public function test_the_flyer_makers_own_flyers_are_no_page(): void
    {
        $this->assertNull(FlyerPage::find(FlyerHandoff::store(['title' => 'Jazz'], $this->picture(), 'jpg')));
        $this->assertNull(FlyerPage::find('nothing'));
        $this->assertNull(FlyerPage::find(null));
    }
}
