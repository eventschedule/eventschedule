<?php

namespace Tests\Feature;

use App\Http\Middleware\CacheableMarketingResponse;
use App\Http\Middleware\TrackMarketingVisit;
use App\Mail\SetupCode;
use App\Models\SetupRequest;
use App\Models\User;
use App\Services\Accounts\Blocklist;
use App\Services\Setups\DescribeIt;
use App\Services\Setups\SetupLimits;
use App\Services\Setups\SetupUploads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Describe it", up to the code: the switch, the box on the homepage, and what is taken from it
 * (SetupRequestController::send()). Anybody may ask and a reading costs money, so most of this is who
 * is turned away, and that nothing is read, and no account made, before the address is confirmed.
 */
class DescribeItTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const WORDS = 'A small yoga studio. Weekly classes, 12 places each.';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        config(['app.is_nexus' => true, 'app.hosted' => true, 'services.google.gemini_key' => 'test-key']);
    }

    private function switchOn(int $perDay = DescribeIt::PER_DAY): void
    {
        DescribeIt::save(true, $perDay);
    }

    private function send(array $payload = [], array $headers = [])
    {
        return $this->post('/describe/send', $payload + ['email' => 'maya@people.dev', 'words' => self::WORDS, 'door' => 'words', 'language' => 'en-GB', 'timezone' => 'Europe/Lisbon'], $headers + ['Accept' => 'application/json']);
    }

    private function picture(int $width = 400, int $height = 300): UploadedFile
    {
        return UploadedFile::fake()->image('photo.jpg', $width, $height);
    }

    // ---- the switch ----------------------------------------------------------------------------

    public function test_it_is_off_until_switched_on_and_leaves_no_trace_on_the_homepage(): void
    {
        $this->assertFalse(DescribeIt::on());
        $this->get('/')->assertOk()->assertDontSee('data-setbox', false)->assertDontSee('describe-config', false)
            ->assertDontSee('describe-box', false)->assertDontSee('data-flyer-way', false)->assertSee('data-dropin', false);
        $this->send()->assertStatus(422);
        $this->assertSame(0, SetupRequest::count());
    }

    public function test_it_is_never_on_outside_the_nexus_or_without_a_reader(): void
    {
        $this->switchOn();
        $this->assertTrue(DescribeIt::on());

        config(['services.google.gemini_key' => null]);
        $this->assertFalse(DescribeIt::on());

        config(['services.google.gemini_key' => 'test-key', 'app.is_nexus' => false]);
        $this->assertFalse(DescribeIt::on());

        config(['app.is_nexus' => true, 'app.hosted' => false]);
        $this->assertFalse(DescribeIt::on());
    }

    public function test_the_operator_switches_it_on_and_says_how_many_a_day(): void
    {
        $this->actingAs($this->createOwner())->post(route('admin.settings.update_describe_it'), ['describe_it' => '1', 'describe_it_per_day' => 9]);
        $this->assertFalse(DescribeIt::chosen());

        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($this->createOwner(true));
        $this->get(route('admin.settings'))->assertOk()->assertSee('id="describe-it"', false);
        $this->post(route('admin.settings.update_describe_it'), ['describe_it' => '1', 'describe_it_per_day' => 9])
            ->assertRedirect(route('admin.settings').'#describe-it')->assertSessionHasNoErrors();
        $this->assertTrue(DescribeIt::chosen());
        $this->assertSame(9, DescribeIt::perDay());

        $this->post(route('admin.settings.update_describe_it'), ['describe_it' => '0', 'describe_it_per_day' => 9]);
        $this->assertFalse(DescribeIt::chosen());

        config(['app.is_nexus' => false]);
        $this->get(route('admin.settings'))->assertDontSee('id="describe-it"', false);
        $this->post(route('admin.settings.update_describe_it'), ['describe_it' => '1', 'describe_it_per_day' => 9])->assertNotFound();
    }

    // ---- the homepage --------------------------------------------------------------------------

    public function test_on_it_is_the_main_way_and_the_two_others_stay(): void
    {
        $this->switchOn();
        $page = $this->get('/')->assertOk();

        $page->assertSee('data-setbox', false)->assertSee('Set it up for me')->assertSee('data-door-flyer', false)->assertSee('/sign_up', false)
            ->assertSee('data-dropin', false)->assertSee('describe-config', false);
        // The phrase people search for stays in the page's own h1, and there is one h1.
        $this->assertSame(1, preg_match_all('/<h1[ >]/', $page->getContent()));
        $this->assertMatchesRegularExpression('/<h1[^>]*>.*Free event calendar.*<\/h1>/s', $page->getContent());
        $page->assertDontSee('same day')->assertDontSee('data-hero-variant', false);
    }

    public function test_the_page_with_it_is_still_one_copy_for_everybody(): void
    {
        $this->switchOn();
        $response = $this->get('/');

        $this->assertStringContainsString('s-maxage', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertContains('setup.send', CacheableMarketingResponse::STATELESS_ROUTES);
        $this->assertContains('setup.send', TrackMarketingVisit::NON_PAGE_ROUTES);
        $this->assertSame([], $this->send()->headers->getCookies());
    }

    // ---- sending -------------------------------------------------------------------------------

    public function test_what_is_sent_is_kept_and_the_code_is_mailed(): void
    {
        $this->switchOn();
        $url = $this->send(['pictures' => [$this->picture()], 'email' => ' Maya@People.dev '])->assertOk()->json('url');

        $request = SetupRequest::sole();
        $this->assertStringEndsWith('/setup/'.$request->secret, $url);
        $this->assertSame(['maya@people.dev', self::WORDS, 'en', 'Europe/Lisbon', 'words', SetupRequest::SENT],
            [$request->email, $request->words, $request->language_code, $request->timezone, $request->door, $request->status]);
        $this->assertSame('p1', $request->pictures[0]['id']);
        Storage::disk(config('filesystems.default'))->assertExists($request->pictures[0]['path']);

        // Nobody has an account for having been typed into a box.
        $this->assertSame(0, User::where('email', 'maya@people.dev')->count());
        Mail::assertSent(SetupCode::class, fn (SetupCode $mail) => $mail->hasTo('maya@people.dev'));
    }

    public function test_the_first_mail_says_nothing_of_what_was_sent(): void
    {
        $this->switchOn();
        $this->send(['words' => 'Call Zanzibar5551234 about your refund at zanzibar.example', 'pictures' => [$this->picture()]])->assertOk();

        $mail = null;
        Mail::assertSent(SetupCode::class, function (SetupCode $sent) use (&$mail) {
            $mail = $sent;

            return true;
        });
        $code = Cache::get('guest_code:'.hash('sha256', 'maya@people.dev'));
        $mail->assertSeeInHtml($code)->assertSeeInText($code)->assertHasSubject("{$code} is your code");
        $mail->assertSeeInHtml('/setup/'.SetupRequest::sole()->secret.'?mail#'.$code);

        foreach (['Zanzibar', 'refund', '/picture/', 'example'] as $theirs) {
            $mail->assertDontSeeInHtml($theirs)->assertDontSeeInText($theirs);
        }
        // And the page its button opens keeps quiet too, until the address is confirmed.
        $page = '/setup/'.SetupRequest::sole()->secret;
        $this->get($page.'?mail')->assertOk()->assertDontSee('Zanzibar')->assertDontSee('/picture/');
        $this->get($page)->assertOk()->assertSee('Zanzibar5551234')->assertSee('/picture/p1');
    }

    public function test_the_language_is_the_words_own_script_or_the_browsers(): void
    {
        $this->switchOn();
        $this->send(['words' => 'סטודיו ליוגה עם שיעורים שבועיים', 'language' => 'en-US'])->assertOk();
        $this->send(['words' => 'Ein Yogastudio', 'language' => 'de-AT', 'email' => 'b@people.dev'])->assertOk();
        $this->send(['words' => 'Studio', 'language' => 'xx', 'email' => 'c@people.dev', 'timezone' => 'Nowhere/Here'])->assertOk();

        $this->assertSame(['he', 'de', 'en'], SetupRequest::orderBy('id')->pluck('language_code')->all());
        $this->assertNull(SetupRequest::latest('id')->first()->timezone);
        $this->get('/setup/'.SetupRequest::first()->secret)->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_pictures_alone_are_enough_and_nothing_at_all_is_not(): void
    {
        $this->switchOn();
        $this->send(['words' => '', 'pictures' => [$this->picture()]])->assertOk();
        $this->send(['words' => '  '])->assertStatus(422)->assertJsonPath('message', __('messages.describe_needs_words'));
        $this->assertSame(1, SetupRequest::count());
    }

    public function test_what_is_not_a_picture_is_refused_and_nothing_is_kept(): void
    {
        $this->switchOn();
        $disk = Storage::disk(config('filesystems.default'));

        foreach ([
            UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;'),
            UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->image('x.gif', 200, 200),
            $this->picture(20, 20),
        ] as $file) {
            $this->send(['pictures' => [$this->picture(), $file]])->assertStatus(422);
        }
        $this->send(['pictures' => array_fill(0, DescribeIt::MAX_PICTURES + 1, $this->picture())])->assertStatus(422);

        $this->assertSame(0, SetupRequest::count());
        $this->assertSame([], $disk->allFiles(SetupUploads::DIR));
        Mail::assertNothingSent();
    }

    public function test_a_picture_is_drawn_again_so_nothing_beside_its_pixels_is_kept(): void
    {
        $this->switchOn();
        $file = $this->picture(2400, 1200);
        file_put_contents($file->getRealPath(), 'GPS-41.1579-8.6291', FILE_APPEND);
        $this->send(['pictures' => [$file]])->assertOk();

        $picture = SetupRequest::sole()->pictures[0];
        $this->assertSame([1600, 800], [$picture['width'], $picture['height']]);
        $this->assertStringNotContainsString('GPS-41', Storage::disk(config('filesystems.default'))->get($picture['path']));
    }

    public function test_the_usual_strangers_are_turned_away(): void
    {
        $this->switchOn();
        $this->send(['website' => 'https://bot.example'])->assertStatus(422);
        $this->send([], ['Sec-Fetch-Site' => 'cross-site'])->assertStatus(422);
        $this->send(['email' => 'nobody'])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['email']]);
        Blocklist::add(Blocklist::DOMAIN, 'spam-people.dev');
        $this->send(['email' => 'x@spam-people.dev'])->assertStatus(422);

        $this->assertSame(0, SetupRequest::count());
        Mail::assertNothingSent();
    }

    public function test_one_visitor_has_six_an_hour(): void
    {
        $this->switchOn();
        foreach (range(1, SetupLimits::PER_HOUR) as $n) {
            $this->send(['email' => "a{$n}@people.dev"])->assertOk();
        }
        $this->send(['email' => 'more@people.dev'])->assertStatus(429)->assertJsonPath('message', __('messages.describe_too_many'));
        $this->assertSame(SetupLimits::PER_HOUR, SetupRequest::count());
    }

    public function test_past_the_days_number_it_says_so_and_counts_what_was_confirmed(): void
    {
        $this->switchOn(perDay: 1);
        $this->send()->assertOk();
        // One that was only sent does not close the box for everybody else.
        $this->send(['email' => 'b@people.dev'])->assertOk();

        SetupRequest::first()->update(['status' => SetupRequest::READY, 'confirmed_at' => now()]);
        $this->send(['email' => 'c@people.dev'])->assertStatus(429)->assertJsonPath('message', __('messages.describe_full'));

        $this->travel(25)->hours();
        $this->send(['email' => 'c@people.dev'])->assertOk();
    }

    public function test_an_address_with_an_account_is_answered_like_any_other(): void
    {
        $this->switchOn();
        $owner = User::factory()->create(['email' => 'has@people.dev', 'email_verified_at' => now()]);
        $blocked = User::factory()->create(['email' => 'blocked@people.dev', 'email_verified_at' => now()]);
        $blocked->forceFill(['blocked_at' => now()])->save();
        $admin = User::factory()->create(['email' => 'boss@people.dev', 'email_verified_at' => now()]);
        $admin->forceFill(['is_admin' => true])->save();

        foreach (['new@people.dev', 'has@people.dev', 'blocked@people.dev', 'boss@people.dev'] as $email) {
            $this->assertSame(['url'], array_keys($this->send(['email' => $email])->assertOk()->json()), $email);
        }

        Mail::assertSent(SetupCode::class, 3);
        Mail::assertNotSent(SetupCode::class, fn (SetupCode $mail) => $mail->hasTo('blocked@people.dev'));
        // The platform's own account does not come in by a mailed code.
        Mail::assertSent(SetupCode::class, fn (SetupCode $mail) => $mail->hasTo('boss@people.dev') && $mail->envelope()->subject === __('messages.describe_mail1_subject_sign_in'));
        $this->assertNull(Cache::get('guest_code:'.hash('sha256', 'boss@people.dev')));
    }
}
