<?php

namespace Tests\Feature\Characterization;

use App\Http\Sessions\WaitingSocialLink;
use App\Models\AuditLog;
use App\Models\BlocklistEntry;
use App\Models\Referral;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\AccountBlockService;
use App\Services\Accounts\Blocklist;
use App\Services\Admin\AuditService;
use App\Services\Marketing\HeroExperiment;
use App\Support\LastSignInMethod;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Contracts\Factory;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * SocialAuthController::handleLoginCallback(), pinned before the method is shaped into named steps
 * (docs/REFACTOR_PLAN.md, lane 14l): who is signed in, who is linked, who is refused and with what
 * words, and the whole row a new account is made with. Nothing reaches Google or Facebook: the
 * provider is stood in for. FacebookAuthTest, PublicRegistrationTest, SignupConsentRecordTest and
 * AccountBlockTest hold the reasons.
 */
class SocialSignInCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** The return address each provider was asked to use. */
    private array $returnTo = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true, 'app.is_nexus' => true,
            'services.facebook.client_id' => 'fb-app-id', 'services.facebook.client_secret' => 'fb-app-secret',
        ]);
        Http::preventStrayRequests();
    }

    public static function providers(): array
    {
        return ['google' => ['google'], 'facebook' => ['facebook']];
    }

    private static function column(string $provider): string
    {
        return $provider === 'google' ? 'google_oauth_id' : 'facebook_id';
    }

    /** Come back from the provider as this person. */
    private function comeBack(string $provider, ?string $email = 'sam.social@gmail.com', string $id = 'their-id', ?string $avatar = null, array $raw = [], ?\Throwable $fails = null): TestResponse
    {
        $person = \Mockery::mock(\Laravel\Socialite\Two\User::class);
        $person->shouldReceive('getId')->andReturn($id);
        $person->shouldReceive('getEmail')->andReturn($email);
        $person->shouldReceive('getName')->andReturn('Sam Social');
        $person->shouldReceive('getAvatar')->andReturn($avatar);
        $person->user = $raw;

        $driver = \Mockery::mock(AbstractProvider::class);
        $driver->shouldReceive('redirectUrl')->andReturnUsing(function (string $url) use ($driver) {
            $this->returnTo[] = $url;

            return $driver;
        });
        $fails ? $driver->shouldReceive('user')->andThrow($fails) : $driver->shouldReceive('user')->andReturn($person);

        Socialite::swap($factory = \Mockery::mock(Factory::class));
        $factory->shouldReceive('driver')->with($provider)->andReturn($driver);

        return $this->get(route('auth.'.$provider.'.callback'));
    }

    private function account(string $email = 'sam.social@gmail.com'): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function nobody(string $email = 'sam.social@gmail.com'): void
    {
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertSame(0, AuditLog::where('action', 'like', 'auth.%')->count());
    }

    // Before anybody is known

    #[DataProvider('providers')]
    public function test_pressing_cancel_goes_back_to_where_the_button_was(string $provider): void
    {
        $cancelled = route('auth.'.$provider.'.callback', ['error' => 'access_denied']);

        $this->get($cancelled)->assertRedirect(route('login'))->assertSessionHasNoErrors();
        $this->withSession(['social_auth_origin' => 'login'])->get($cancelled)->assertRedirect(route('login'));
        $this->withSession(['social_auth_origin' => 'sign_up'])->get($cancelled)->assertRedirect(route('sign_up'))->assertSessionHasNoErrors();
        $this->assertFalse(session()->has('social_auth_origin'));
    }

    #[DataProvider('providers')]
    public function test_a_provider_that_fails_says_so_where_the_button_was(string $provider): void
    {
        $said = ['email' => __('messages.'.$provider.'_auth_failed')];

        $this->withSession(['social_auth_origin' => 'sign_up']);
        $this->comeBack($provider, fails: new InvalidStateException)->assertRedirect(route('sign_up'))->assertSessionHasErrors($said);
        $this->assertFalse(session()->has('social_auth_origin'));

        $this->comeBack($provider, fails: new \RuntimeException('no network'))->assertRedirect(route('login'))->assertSessionHasErrors($said);
        $this->nobody();
    }

    #[DataProvider('providers')]
    public function test_the_provider_is_given_this_callbacks_address_and_the_origin_is_forgotten(string $provider): void
    {
        $this->withSession(['social_auth_origin' => 'sign_up']);

        $this->comeBack($provider);

        $this->assertSame([route('auth.'.$provider.'.callback')], $this->returnTo);
        $this->assertFalse(session()->has('social_auth_origin'));
    }

    #[DataProvider('providers')]
    public function test_somebody_with_no_address_is_asked_for_one(string $provider): void
    {
        $this->comeBack($provider, email: null)
            ->assertRedirect(route('login'))
            ->assertSessionHas('social_email_required', $provider)
            ->assertSessionHasNoErrors();

        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    // An account this provider already signs in

    #[DataProvider('providers')]
    public function test_a_linked_account_is_signed_in_whatever_its_address_says(string $provider): void
    {
        $user = User::factory()->create(['email' => 'old@gmail.com', self::column($provider) => 'their-id']);
        User::factory()->create(['email' => 'sam.social@gmail.com']);

        $this->comeBack($provider, id: 'their-id')
            ->assertRedirect(route('home', absolute: false))
            ->assertCookie(LastSignInMethod::COOKIE, $provider);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->remember_token);
        $this->assertSame(2, User::count());

        $audit = AuditLog::where('action', $provider === 'google' ? AuditService::AUTH_GOOGLE_LOGIN : AuditService::AUTH_FACEBOOK_LOGIN)->sole();
        $this->assertSame([$user->id, null], [$audit->user_id, $audit->metadata]);
    }

    public function test_a_linked_account_with_no_address_from_the_provider_is_signed_in(): void
    {
        $user = User::factory()->create(['facebook_id' => 'their-id']);

        $this->comeBack('facebook', email: null);

        $this->assertAuthenticatedAs($user);
    }

    public function test_one_providers_id_is_not_the_others(): void
    {
        User::factory()->create(['email' => 'old@gmail.com', 'google_oauth_id' => 'their-id']);

        $this->comeBack('facebook', id: 'their-id');

        $this->assertAuthenticatedAs($this->account());
        $this->assertSame(2, User::count());
    }

    #[DataProvider('providers')]
    public function test_a_blocked_account_is_not_signed_in(string $provider): void
    {
        $user = User::factory()->create([self::column($provider) => 'their-id']);
        app(AccountBlockService::class)->block($user, $this->createOwner(admin: true));
        AuditLog::query()->delete();

        $this->comeBack($provider)->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('messages.account_blocked')]);

        $this->assertGuest();
        $this->assertSame(0, AuditLog::where('action', 'like', 'auth.%')->count());
    }

    public function test_a_blocked_waiting_account_is_not_signed_in(): void
    {
        $stub = User::factory()->create(['email' => 'sam.social@gmail.com', 'password' => null]);
        app(AccountBlockService::class)->block($stub, $this->createOwner(admin: true));

        $this->comeBack('google')->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('messages.account_blocked')]);

        $this->assertGuest();
    }

    // An account with this address

    #[DataProvider('providers')]
    public function test_an_address_linked_to_another_of_the_providers_accounts_is_refused(string $provider): void
    {
        $user = User::factory()->create(['email' => 'sam.social@gmail.com', 'password' => null, self::column($provider) => 'another-id']);

        $this->comeBack($provider)->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('messages.'.$provider.'_account_already_linked')]);

        $this->assertGuest();
        $this->assertSame('another-id', $user->fresh()->{self::column($provider)});
    }

    public function test_google_does_not_open_an_account_that_has_a_password(): void
    {
        $user = User::factory()->create(['email' => 'sam.social@gmail.com', 'password' => Hash::make('their-own')]);

        $this->comeBack('google')->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('messages.google_link_requires_password_login')]);

        $this->assertGuest();
        $this->assertNull($user->fresh()->google_oauth_id);
    }

    public function test_google_opens_an_account_that_has_no_password_and_links_it(): void
    {
        $user = User::factory()->create(['email' => 'sam.social@gmail.com', 'password' => null, 'facebook_id' => 'fb-1', 'email_verified_at' => null, 'profile_image_url' => null]);

        $this->comeBack('google', email: 'Sam.Social@Gmail.com', avatar: 'https://pictures.test/sam.png')->assertRedirect(route('home', absolute: false));

        $this->assertAuthenticatedAs($user);
        $user = $user->fresh();
        $this->assertSame(['their-id', 'fb-1'], [$user->google_oauth_id, $user->facebook_id]);
        $this->assertNotNull($user->email_verified_at);
        $this->assertStringContainsString('sam.png', (string) $user->getRawOriginal('profile_image_url'));
        $this->assertNull(AuditLog::where('action', AuditService::AUTH_GOOGLE_LOGIN)->sole()->metadata);
    }

    public function test_linking_keeps_the_picture_and_the_verification_there_were(): void
    {
        $user = User::factory()->create(['email' => 'sam.social@gmail.com', 'password' => null, 'email_verified_at' => '2026-01-02 03:04:05', 'profile_image_url' => 'own.png']);

        $this->comeBack('google', avatar: 'https://pictures.test/sam.png');

        $user = $user->fresh();
        $this->assertSame('2026-01-02 03:04:05', $user->email_verified_at->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('own.png', (string) $user->getRawOriginal('profile_image_url'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_facebook_opens_only_a_waiting_account(): void
    {
        $stub = User::factory()->create(['email' => 'sam.social@gmail.com', 'password' => null, 'email_verified_at' => null]);

        $this->comeBack('facebook', avatar: 'https://pictures.test/sam.png');

        $this->assertAuthenticatedAs($stub);
        $stub = $stub->fresh();
        $this->assertSame('their-id', $stub->facebook_id);
        $this->assertNotNull($stub->email_verified_at);
        $this->assertEmpty($stub->getRawOriginal('profile_image_url'));
    }

    public static function realAccounts(): array
    {
        return ['a password' => [['password' => 'their-own']], 'Google' => [['password' => null, 'google_oauth_id' => 'g-1']]];
    }

    #[DataProvider('realAccounts')]
    public function test_facebook_waits_for_the_owner_of_a_real_account_to_sign_in(array $account): void
    {
        $user = User::factory()->create(['email' => 'sam.social@gmail.com'] + $account);

        $this->comeBack('facebook', email: 'Sam.Social@gmail.com')
            ->assertRedirect(route('login', ['email' => 'sam.social@gmail.com']))
            ->assertSessionHas('social_link_pending', 'facebook')
            ->assertSessionHasNoErrors();

        $this->assertGuest();
        $this->assertNull($user->fresh()->facebook_id);
        $stashed = session(WaitingSocialLink::KEY);
        $this->assertSame(['facebook', 'their-id', 'sam.social@gmail.com'], [$stashed['provider'], $stashed['id'], $stashed['email']]);
        $this->assertEqualsWithDelta(now()->addMinutes(10)->timestamp, $stashed['expires'], 5);
    }

    // Whether a new account may be made

    public static function doors(): array
    {
        return [
            'selfhost, open' => [true, false, true, true],
            'selfhost, closed' => [false, false, true, false],
            'selfhost, closed, nobody yet' => [false, false, false, true],
            'the test suite' => [false, true, true, true],
        ];
    }

    #[DataProvider('doors')]
    public function test_a_new_account_is_made_where_registration_is_open(bool $open, bool $testing, bool $somebody, bool $made): void
    {
        if ($somebody) {
            User::factory()->create();
        }
        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.allow_registration' => $open, 'app.is_testing' => $testing]);
        config(['app.url' => config('app.url') ?: 'http://localhost']);

        $response = $this->comeBack('google');

        if ($made) {
            $this->assertSame('their-id', $this->account()->google_oauth_id);

            return;
        }

        $response->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('messages.account_creation_disabled')]);
        $this->nobody();
    }

    #[DataProvider('providers')]
    public function test_the_operators_list_refuses_a_new_account_by_its_address(string $provider): void
    {
        $this->list(Blocklist::EMAIL, 'sam.social@gmail.com');

        $this->comeBack($provider)->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('messages.signup_refused_email')]);

        $this->nobody();
        $this->assertSame(1, (int) BlocklistEntry::value('refused_count'));
    }

    public function test_the_operators_list_refuses_a_new_account_by_where_it_comes_from(): void
    {
        $this->list(Blocklist::IP, '127.0.0.1');

        $this->comeBack('google')->assertRedirect(route('login'))->assertSessionHasErrors(['email' => __('messages.signup_refused_address')]);

        $this->nobody();
    }

    public function test_the_operators_list_does_not_touch_an_account_that_exists(): void
    {
        $this->list(Blocklist::EMAIL, 'sam.social@gmail.com');
        $stub = User::factory()->create(['email' => 'sam.social@gmail.com', 'password' => null]);

        $this->comeBack('google');

        $this->assertAuthenticatedAs($stub);
    }

    private function list(string $type, string $value): void
    {
        Blocklist::add($type, $value);
        $this->assertSame(1, BlocklistEntry::count());
    }

    // The new account

    #[DataProvider('providers')]
    public function test_the_row_a_new_account_is_made_with(string $provider): void
    {
        $this->withSession([
            'utm_params' => ['utm_source' => 'news', 'utm_medium' => 'mail', 'utm_campaign' => 'autumn', 'utm_content' => 'top', 'utm_term' => 'tickets'],
            'utm_referrer_url' => 'https://session.example.org/',
            'utm_landing_page' => 'from-the-session',
            'signup_arrival_intent' => 'sell',
            'signup_role_type' => 'venue',
            'signup_schedule_name' => 'blue-room',
            'pending_request' => 'somebody',
            HeroExperiment::SESSION_KEY => array_key_first(HeroExperiment::VARIANTS),
        ])->withUnencryptedCookie('browser_timezone', 'Europe/Berlin');

        $this->comeBack($provider, email: 'Sam.Social@Gmail.com', avatar: 'https://pictures.test/sam.png');

        $user = $this->account();
        $google = $provider === 'google';
        $this->assertSame([
            'name' => 'Sam Social',
            'email' => 'sam.social@gmail.com',
            'google_oauth_id' => $google ? 'their-id' : null,
            'facebook_id' => $google ? null : 'their-id',
            'password' => null,
            'timezone' => 'Europe/Berlin',
            'language_code' => 'en',
            'utm_source' => 'news',
            'utm_medium' => 'mail',
            'utm_campaign' => 'autumn',
            'utm_content' => 'top',
            'utm_term' => 'tickets',
            'referrer_url' => 'https://session.example.org/',
            'landing_page' => 'from-the-session',
            'hero_variant' => array_key_first(HeroExperiment::VARIANTS),
            'signup_intent' => 'request',
            'arrival_intent' => 'sell',
            'pending_schedule_type' => 'venue',
            'pending_schedule_name' => 'blue-room',
            'referred_by_user_id' => null,
            'signup_ip' => '127.0.0.1',
        ], $user->only([
            'name', 'email', 'google_oauth_id', 'facebook_id', 'password', 'timezone', 'language_code', 'utm_source', 'utm_medium', 'utm_campaign',
            'utm_content', 'utm_term', 'referrer_url', 'landing_page', 'hero_variant', 'signup_intent', 'arrival_intent', 'pending_schedule_type',
            'pending_schedule_name', 'referred_by_user_id', 'signup_ip',
        ]));
        $this->assertTrue((bool) $user->use_24_hour_time);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertTrue((bool) $user->is_subscribed);
        $this->assertFalse((bool) $user->follow_consent_dismissed);
        $this->assertFalse((bool) $user->is_admin);
        $this->assertSame($google, str_contains((string) $user->getRawOriginal('profile_image_url'), 'sam.png'), "Facebook's picture address expires");
    }

    public function test_the_consented_cookies_come_after_the_session(): void
    {
        $this->withCookie('utm_params', json_encode(['utm_source' => 'cookie', 'utm_term' => 'kept']))
            ->withCookie('utm_referrer_url', 'https://cookie.example.org/')
            ->withCookie('utm_landing_page', 'from-the-cookie');

        $this->comeBack('google');

        $this->assertSame(
            ['cookie', null, 'kept', 'https://cookie.example.org/', 'from-the-cookie'],
            array_values($this->account()->only(['utm_source', 'utm_medium', 'utm_term', 'referrer_url', 'landing_page'])),
        );
        auth()->logout();

        $this->withSession(['utm_params' => ['utm_source' => 'session'], 'utm_referrer_url' => 'https://session.example.org/', 'utm_landing_page' => 'from-the-session']);
        $this->comeBack('google', email: 'second.social@gmail.com', id: 'second');

        $this->assertSame(
            ['session', null, 'https://session.example.org/', 'from-the-session'],
            array_values($this->account('second.social@gmail.com')->only(['utm_source', 'utm_term', 'referrer_url', 'landing_page'])),
        );
    }

    public function test_a_spoiled_cookie_is_no_tags_at_all(): void
    {
        $this->withCookie('utm_params', '{not json');

        $this->comeBack('google');

        $this->assertNull($this->account()->utm_source);
    }

    public static function languages(): array
    {
        // Provider, its locale, the session's language, the browser's, and what is stored.
        return [
            'the whole locale' => ['google', 'pt-PT', 'fr', 'de', 'pt-PT'],
            'the whole locale, underscored' => ['google', 'pt_PT', 'fr', 'de', 'pt-PT'],
            'its language' => ['google', 'de-AT', 'fr', 'es', 'de'],
            'the page before' => ['google', 'xx', 'fr', 'de', 'fr'],
            'the browser' => ['google', null, 'xx', 'de', 'de'],
            'the browser, no page before' => ['google', null, null, 'de', 'de'],
            'neither' => ['google', null, null, 'xx', 'en'],
            'Facebook sends none' => ['facebook', 'de', null, 'fr', 'fr'],
        ];
    }

    #[DataProvider('languages')]
    public function test_the_language_is_the_first_one_that_is_known(string $provider, ?string $locale, ?string $session, string $browser, string $stored): void
    {
        $this->withUnencryptedCookie('browser_language', $browser);
        if ($session) {
            $this->withSession(['guest_language' => $session]);
        }

        $this->comeBack($provider, raw: ['locale' => $locale]);

        $this->assertSame($stored, $this->account()->language_code);
    }

    public function test_the_timezone_is_the_browsers_or_new_york(): void
    {
        $this->comeBack('google');
        $this->assertSame('America/New_York', $this->account()->timezone);
        $this->assertFalse((bool) $this->account()->use_24_hour_time);
        auth()->logout();

        $this->withUnencryptedCookie('browser_timezone', 'Asia/Calcutta');
        $this->comeBack('google', email: 'second.social@gmail.com', id: 'second');
        $this->assertSame('Asia/Kolkata', $this->account('second.social@gmail.com')->timezone);
        $this->assertTrue((bool) $this->account('second.social@gmail.com')->use_24_hour_time);
    }

    public function test_what_was_ticked_before_the_provider_is_kept_once(): void
    {
        $this->withSession(['pending_follow_consent_dismissed' => true, 'pending_no_product_updates' => true]);

        $this->comeBack('google');

        $this->assertTrue((bool) $this->account()->follow_consent_dismissed);
        $this->assertFalse((bool) $this->account()->is_subscribed);
        $this->assertFalse(session()->has('pending_follow_consent_dismissed'));
        $this->assertFalse(session()->has('pending_no_product_updates'));
    }

    #[DataProvider('providers')]
    public function test_a_follow_ticked_before_the_provider_is_kept_with_an_account_that_exists(string $provider): void
    {
        $member = User::factory()->create([self::column($provider) => 'their-id', 'email' => 'sam.social@gmail.com']);
        $this->withSession(['pending_follow_consent_dismissed' => true]);

        $this->comeBack($provider);

        $this->assertAuthenticatedAs($member);
        $this->assertTrue((bool) $member->fresh()->follow_consent_dismissed);
        $this->assertFalse(session()->has('pending_follow_consent_dismissed'));
    }

    public function test_selfhost_asks_for_no_consent_and_no_referral(): void
    {
        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.allow_registration' => true]);
        User::factory()->create(['referral_code' => 'REFER123']);
        $this->withSession(['pending_no_product_updates' => true, 'referral_code' => 'REFER123']);

        $this->comeBack('google');

        $user = $this->account();
        $this->assertNull($user->terms_accepted_at);
        $this->assertTrue((bool) $user->is_subscribed);
        $this->assertNull($user->referred_by_user_id);
        $this->assertSame(0, Referral::count());
    }

    public function test_a_referral_is_linked(): void
    {
        $referrer = User::factory()->create(['referral_code' => 'REFER123']);
        $this->withSession(['referral_code' => 'REFER123']);

        $this->comeBack('google');

        $this->assertSame($referrer->id, $this->account()->referred_by_user_id);
        $this->assertSame([$referrer->id, $this->account()->id, 'pending'], array_values(Referral::sole()->only(['referrer_user_id', 'referred_user_id', 'status'])));
        auth()->logout();

        $this->withSession(['referral_code' => 'NOBODY12']);
        $this->comeBack('google', email: 'second.social@gmail.com', id: 'second');
        $this->assertNull($this->account('second.social@gmail.com')->referred_by_user_id);
        $this->assertSame(1, Referral::count());
    }

    public function test_what_the_visit_carried_is_cleared_from_the_session(): void
    {
        $this->withSession([
            'utm_params' => ['utm_source' => 'news'], 'utm_referrer_url' => 'https://session.example.org/', 'utm_landing_page' => 'x',
            'guest_language' => 'es', 'referral_code' => 'NOBODY12', HeroExperiment::SESSION_KEY => array_key_first(HeroExperiment::VARIANTS),
            'signup_arrival_intent' => 'sell',
        ]);

        $this->comeBack('google');

        $this->assertSame('sell', $this->account()->arrival_intent);
        foreach (['utm_params', 'utm_referrer_url', 'guest_language', 'referral_code', HeroExperiment::SESSION_KEY, 'signup_arrival_intent'] as $key) {
            $this->assertFalse(session()->has($key), $key.' was left in the session');
        }
        // This callback's own address is a landing page to CaptureUtmParameters, after the controller.
        $this->assertNotSame('x', session('utm_landing_page'));
    }

    #[DataProvider('providers')]
    public function test_a_new_account_is_announced_signed_in_remembered_and_audited(string $provider): void
    {
        $order = [];
        Event::listen(Registered::class, function (Registered $event) use (&$order) {
            $order[] = 'registered '.(auth()->check() ? 'signed in' : 'signed out').' '.($event->user->fresh()->terms_accepted_at ? 'saved' : 'unsaved');
        });
        Event::listen(Login::class, function (Login $event) use (&$order) {
            $order[] = 'signed in '.($event->remember ? 'and remembered' : 'once').' '.AuditLog::where('action', 'like', 'auth.%')->count();
        });

        $this->comeBack($provider)
            ->assertRedirect(route('getting-started', absolute: false))
            ->assertCookie(LastSignInMethod::COOKIE, $provider);

        $user = $this->account();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['registered signed out saved', 'signed in and remembered 0'], $order);

        $audit = AuditLog::where('action', 'like', 'auth.%')->sole();
        $this->assertSame(
            [$provider === 'google' ? AuditService::AUTH_GOOGLE_LOGIN : AuditService::AUTH_FACEBOOK_LOGIN, $user->id, 'User', $user->id, 'new_account'],
            [$audit->action, $audit->user_id, $audit->model_type, $audit->model_id, $audit->metadata],
        );
    }

    public function test_a_new_account_is_given_what_was_waiting_for_its_address_and_goes_home(): void
    {
        $waiting = $this->createRole($this->createOwner(), 'talent', ['email' => 'sam.social@gmail.com']);
        Role::whereKey($waiting->id)->update(['user_id' => null, 'email_verified_at' => null]);
        $waiting->users()->detach();

        $this->comeBack('google')->assertRedirect(route('home', absolute: false));

        $this->assertSame($this->account()->id, $waiting->fresh()->user_id);
    }

    public function test_a_phone_claim_begun_before_the_provider_is_finished_once(): void
    {
        Cache::put('sms_signup_tok', '+14155550103', 600);
        $this->withSession(['sms_token' => 'tok']);

        $this->comeBack('google');

        $this->assertSame('claim', $this->account()->signup_intent);
        $this->assertSame('+14155550103', $this->account()->phone);
        $this->assertFalse(Cache::has('sms_signup_tok'));
        $this->assertFalse(session()->has('sms_token'));
    }

    public function test_a_page_that_asked_for_the_sign_in_wins_over_the_chooser(): void
    {
        $this->withSession(['url.intended' => 'http://localhost/wanted', 'signup_role_type' => 'venue']);

        $this->comeBack('google')->assertRedirect('http://localhost/wanted');

        $this->assertFalse(session()->has('signup_role_type'), 'the type is used up either way');
    }
}
