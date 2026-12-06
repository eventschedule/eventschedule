<?php

namespace Tests\Feature\Characterization;

use App\Jobs\SendQueuedEmail;
use App\Models\AuditLog;
use App\Models\Referral;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Marketing\HeroExperiment;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What RegisteredUserController::store() does after its validation, pinned before S1.5 moves it
 * into an Action (docs/REFACTOR_PLAN.md).
 *
 * Planted one at a time, 37 of 54 breaks in that half passed every sign-up test there was: the
 * language and timezone defaults, the attribution chain, an address that already has an account,
 * a waiting account keeping what it arrived with, the referral, the consent and objection gates,
 * the first admin, the SMS claim, the session it clears and the sign-in itself. Each test reads
 * back the account a sign-up made.
 *
 * Some of the chain is said twice on purpose: CaptureUtmParameters copies the browser-written
 * es_attribution cookie into the session before store() runs, so store()'s own fallback to that
 * cookie is belt and braces (docs/CACHING.md). These tests hold the outcome either way.
 */
class RegisteredUserStoreCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true, 'app.is_nexus' => true]);
    }

    private function body(array $overrides = []): array
    {
        return $overrides + [
            'terms' => '1',
            'name' => 'Sam Signup',
            'email' => 'sam.signup@gmail.com',
            'password' => 'password-123',
        ];
    }

    private function account(string $email = 'sam.signup@gmail.com'): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_the_language_is_the_posted_one_when_the_install_has_it_and_english_otherwise(): void
    {
        $this->post('/sign_up', $this->body(['language_code' => 'es', 'email' => 'es.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertSame('es', $this->account('es.signup@gmail.com')->language_code);
        auth()->logout();

        $this->post('/sign_up', $this->body(['language_code' => 'xx', 'email' => 'xx.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertSame('en', $this->account('xx.signup@gmail.com')->language_code);
        auth()->logout();

        $this->post('/sign_up', $this->body(['email' => 'none.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertSame('en', $this->account('none.signup@gmail.com')->language_code);
    }

    public function test_the_timezone_defaults_to_new_york_and_sets_the_clock_format(): void
    {
        $this->post('/sign_up', $this->body(['email' => 'ny.signup@gmail.com']))->assertSessionHasNoErrors();
        $ny = $this->account('ny.signup@gmail.com');
        $this->assertSame('America/New_York', $ny->timezone);
        $this->assertFalse((bool) $ny->use_24_hour_time);
        auth()->logout();

        $this->post('/sign_up', $this->body(['email' => 'berlin.signup@gmail.com', 'timezone' => 'Europe/Berlin', 'language_code' => 'de']))->assertSessionHasNoErrors();
        $berlin = $this->account('berlin.signup@gmail.com');
        $this->assertSame('Europe/Berlin', $berlin->timezone);
        $this->assertTrue((bool) $berlin->use_24_hour_time);
    }

    public function test_the_address_is_stored_in_lower_case(): void
    {
        $this->post('/sign_up', $this->body(['email' => 'Sam.Signup@Gmail.com']))->assertSessionHasNoErrors();

        $this->assertSame('sam.signup@gmail.com', User::sole()->email);
    }

    public function test_an_address_that_already_has_an_account_is_refused_and_the_account_is_untouched(): void
    {
        $owner = User::factory()->create(['email' => 'sam.signup@gmail.com', 'name' => 'The real Sam', 'password' => Hash::make('the-real-one')]);

        $this->post('/sign_up', $this->body())->assertSessionHasErrors(['email' => __('messages.email_already_registered')]);

        $this->assertGuest();
        $this->assertSame(1, User::count());
        $owner->refresh();
        $this->assertSame('The real Sam', $owner->name);
        $this->assertTrue(Hash::check('the-real-one', $owner->password));
    }

    public function test_a_waiting_account_keeps_what_it_arrived_with_and_takes_what_the_visit_carried(): void
    {
        $stub = User::factory()->create([
            'email' => 'sam.signup@gmail.com',
            'password' => null,
            'signup_intent' => 'team_invite',
            'arrival_intent' => 'sell',
        ]);
        $this->assertTrue($stub->isStub());

        $this->withSession(['signup_arrival_intent' => 'pro', 'signup_role_type' => 'venue', 'signup_schedule_name' => 'blue-room'])
            ->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $this->assertSame(1, User::count());
        $stub->refresh();
        $this->assertSame('Sam Signup', $stub->name);
        $this->assertTrue(Hash::check('password-123', $stub->password));
        $this->assertSame('team_invite', $stub->signup_intent);
        $this->assertSame('sell', $stub->arrival_intent);
        $this->assertSame('venue', $stub->pending_schedule_type);
        $this->assertSame('blue-room', $stub->pending_schedule_name);
        $this->assertAuthenticatedAs($stub);
    }

    public function test_a_new_account_takes_the_arrival_and_the_schedule_picked_before_signing_up(): void
    {
        $this->withSession(['signup_arrival_intent' => 'pro', 'signup_role_type' => 'curator', 'signup_schedule_name' => 'night-out'])
            ->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $user = User::sole();
        $this->assertSame('pro', $user->arrival_intent);
        $this->assertSame('curator', $user->pending_schedule_type);
        $this->assertSame('night-out', $user->pending_schedule_name);
    }

    /**
     * Pinned as it is: a posted sms_token alone makes an organizer sign-up a claim, whether or not
     * the cache still holds a number for it.
     */
    public function test_an_sms_token_makes_it_a_claim_verifies_the_phone_and_is_used_once(): void
    {
        Cache::put('sms_signup_tok-posted', '+14155550100', 600);

        $this->post('/sign_up', $this->body(['sms_token' => 'tok-posted']))->assertSessionHasNoErrors();

        $user = User::sole();
        $this->assertSame('claim', $user->signup_intent);
        $this->assertSame('+14155550100', $user->phone);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertFalse(Cache::has('sms_signup_tok-posted'));
    }

    public function test_an_sms_token_kept_in_the_session_is_used_and_forgotten(): void
    {
        Cache::put('sms_signup_tok-session', '+14155550101', 600);

        $this->withSession(['sms_token' => 'tok-session'])->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $this->assertSame('+14155550101', User::sole()->phone);
        $this->assertFalse(Cache::has('sms_signup_tok-session'));
        $this->assertFalse(session()->has('sms_token'));
    }

    public function test_a_phone_claim_takes_over_the_schedules_of_the_waiting_account_with_that_number(): void
    {
        $placeholder = User::factory()->create(['email' => 'placeholder@gmail.com', 'password' => null, 'phone' => '+14155550102']);
        $role = $this->createRole($placeholder, 'talent');
        Cache::put('sms_signup_tok-claim', '+14155550102', 600);

        $this->post('/sign_up', $this->body(['sms_token' => 'tok-claim']))->assertSessionHasNoErrors();

        $user = $this->account();
        $this->assertTrue($user->roles()->where('roles.id', $role->id)->exists());
        $this->assertFalse($placeholder->roles()->where('roles.id', $role->id)->exists());
    }

    public function test_the_session_tags_win_and_every_one_is_stored(): void
    {
        $sessionTags = ['utm_source' => 'news', 'utm_medium' => 'mail', 'utm_campaign' => 'autumn', 'utm_content' => 'top', 'utm_term' => 'tickets'];

        $this->withCookie('utm_params', json_encode(['utm_source' => 'cookie']))
            ->withCookie('utm_referrer_url', 'https://cookie.example.org/')
            ->withCookie('utm_landing_page', 'from-the-cookie')
            ->withSession([
                'utm_params' => $sessionTags,
                'utm_referrer_url' => 'https://session.example.org/',
                'utm_landing_page' => 'from-the-session',
            ])
            ->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $user = User::sole();
        $this->assertSame($sessionTags, $user->only(array_keys($sessionTags)));
        $this->assertSame('https://session.example.org/', $user->referrer_url);
        $this->assertSame('from-the-session', $user->landing_page);
    }

    public function test_the_consented_cookies_come_next(): void
    {
        $this->withCookie('utm_params', json_encode(['utm_source' => 'cookie', 'utm_term' => 'kept']))
            ->withCookie('utm_referrer_url', 'https://cookie.example.org/')
            ->withCookie('utm_landing_page', 'from-the-cookie')
            ->withUnencryptedCookie('es_attribution', json_encode(['utm_source' => 'browser', 'referrer' => 'https://browser.example.org/', 'landing' => '/from-the-browser']))
            ->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $user = User::sole();
        $this->assertSame('cookie', $user->utm_source);
        $this->assertSame('kept', $user->utm_term);
        $this->assertSame('https://cookie.example.org/', $user->referrer_url);
        $this->assertSame('from-the-cookie', $user->landing_page);
    }

    public function test_the_browser_written_cookie_is_the_last_carrier(): void
    {
        $this->withUnencryptedCookie('es_attribution', json_encode([
            'utm_source' => 'browser',
            'utm_campaign' => 'edge',
            'referrer' => 'https://browser.example.org/',
            'landing' => '/from-the-browser',
        ]))->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $user = User::sole();
        $this->assertSame('browser', $user->utm_source);
        $this->assertSame('edge', $user->utm_campaign);
        $this->assertNotNull($user->referrer_url);
        $this->assertNotNull($user->landing_page);
    }

    public function test_a_referral_is_linked_on_hosted_from_the_session_or_the_browser_cookie(): void
    {
        $referrer = User::factory()->create(['email' => 'referrer@gmail.com', 'referral_code' => 'REFER123']);

        $this->withSession(['referral_code' => 'REFER123'])->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $user = $this->account();
        $this->assertSame($referrer->id, $user->referred_by_user_id);
        $this->assertTrue(Referral::where('referrer_user_id', $referrer->id)->where('referred_user_id', $user->id)->where('status', 'pending')->exists());
        auth()->logout();

        $this->withUnencryptedCookie('es_attribution', json_encode(['ref' => 'REFER123']))
            ->post('/sign_up', $this->body(['email' => 'second.signup@gmail.com']))->assertSessionHasNoErrors();

        $this->assertSame($referrer->id, $this->account('second.signup@gmail.com')->referred_by_user_id);
    }

    public function test_nobody_refers_themselves_and_selfhost_links_no_referral(): void
    {
        $stub = User::factory()->create(['email' => 'sam.signup@gmail.com', 'password' => null, 'referral_code' => 'MYOWN123']);

        $this->withSession(['referral_code' => 'MYOWN123'])->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $this->assertNull($stub->fresh()->referred_by_user_id);
        $this->assertSame(0, Referral::count());
        auth()->logout();

        config(['app.hosted' => false]);
        User::factory()->create(['email' => 'referrer@gmail.com', 'referral_code' => 'REFER123']);

        $this->withSession(['referral_code' => 'REFER123'])->post('/sign_up', $this->body(['email' => 'selfhost.signup@gmail.com']))->assertSessionHasNoErrors();

        $this->assertNull($this->account('selfhost.signup@gmail.com')->referred_by_user_id);
        $this->assertSame(0, Referral::count());
    }

    public function test_what_the_visit_carried_is_cleared_from_the_session(): void
    {
        $keys = ['utm_params', 'utm_referrer_url', 'utm_landing_page', 'guest_language', 'referral_code', 'signup_arrival_intent', HeroExperiment::SESSION_KEY];

        $this->withSession([
            'utm_params' => ['utm_source' => 'news'],
            'utm_referrer_url' => 'https://session.example.org/',
            'utm_landing_page' => 'from-the-session',
            'guest_language' => 'es',
            'referral_code' => 'NOBODY12',
            'signup_arrival_intent' => 'pro',
            HeroExperiment::SESSION_KEY => 'promote_sell',
        ])->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        foreach ($keys as $key) {
            $this->assertFalse(session()->has($key), $key.' was left in the session');
        }
    }

    public function test_consent_is_stamped_on_hosted_only(): void
    {
        $this->post('/sign_up', $this->body())->assertSessionHasNoErrors();
        $this->assertNotNull($this->account()->terms_accepted_at);
        auth()->logout();

        config(['app.hosted' => false]);
        $this->post('/sign_up', $this->body(['email' => 'selfhost.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertNull($this->account('selfhost.signup@gmail.com')->terms_accepted_at);
    }

    public function test_the_objection_to_product_email_is_taken_from_the_form_or_from_step_one_on_hosted_only(): void
    {
        $this->post('/sign_up', $this->body(['no_product_updates' => '1', 'email' => 'posted.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->account('posted.signup@gmail.com')->is_subscribed);
        auth()->logout();

        Cache::put('signup_no_product_updates_stepone.signup@gmail.com', true, 600);
        $this->post('/sign_up', $this->body(['email' => 'StepOne.Signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->account('stepone.signup@gmail.com')->is_subscribed);
        $this->assertFalse(Cache::has('signup_no_product_updates_stepone.signup@gmail.com'), 'the step-one answer is used once');
        auth()->logout();

        $this->post('/sign_up', $this->body(['email' => 'nobox.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertTrue((bool) $this->account('nobox.signup@gmail.com')->is_subscribed);
        auth()->logout();

        config(['app.hosted' => false]);
        $this->post('/sign_up', $this->body(['no_product_updates' => '1', 'email' => 'selfhost.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertTrue((bool) $this->account('selfhost.signup@gmail.com')->is_subscribed);
    }

    public function test_the_first_account_of_an_install_that_is_not_the_nexus_is_its_admin(): void
    {
        config(['app.is_nexus' => false]);

        $this->post('/sign_up', $this->body(['email' => 'first.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertTrue((bool) $this->account('first.signup@gmail.com')->is_admin);
        auth()->logout();

        $this->post('/sign_up', $this->body(['email' => 'second.signup@gmail.com']))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->account('second.signup@gmail.com')->is_admin);
    }

    public function test_the_first_account_on_the_nexus_is_not_an_admin(): void
    {
        $this->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $this->assertFalse((bool) User::sole()->is_admin);
    }

    public function test_a_follow_consent_dismissed_before_signing_up_is_kept(): void
    {
        $this->withSession(['pending_follow_consent_dismissed' => true])->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $this->assertTrue((bool) User::sole()->follow_consent_dismissed);
        $this->assertFalse(session()->has('pending_follow_consent_dismissed'));
    }

    public function test_the_account_is_announced_signed_in_remembered_and_audited(): void
    {
        Event::fake([Registered::class]);

        $this->post('/sign_up', $this->body())->assertSessionHasNoErrors();

        $user = User::sole();
        Event::assertDispatched(Registered::class, fn (Registered $event) => $event->user->is($user));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->remember_token);
        $this->assertDatabaseHas('audit_logs', ['action' => AuditService::AUTH_REGISTER, 'user_id' => $user->id, 'model_type' => 'User', 'model_id' => $user->id]);
    }

    /** Everything a new account is made with, a waiting one is given too (lane 14l). */
    public function test_a_new_account_and_a_waiting_one_take_the_same_row(): void
    {
        $waiting = User::factory()->create(['email' => 'waiting.signup@gmail.com', 'password' => null, 'signup_intent' => null, 'arrival_intent' => null]);
        $hero = array_key_first(HeroExperiment::variants());

        foreach (['new.signup@gmail.com', 'waiting.signup@gmail.com'] as $email) {
            $this->withSession([
                'utm_params' => ['utm_source' => 'news', 'utm_medium' => 'mail', 'utm_campaign' => 'autumn', 'utm_content' => 'top', 'utm_term' => 'tickets'],
                'utm_referrer_url' => 'https://session.example.org/',
                'utm_landing_page' => 'from-the-session',
                'signup_arrival_intent' => 'sell',
                'signup_role_type' => 'venue',
                'signup_schedule_name' => 'blue-room',
                'pending_request' => 'somebody',
                HeroExperiment::SESSION_KEY => $hero,
            ])->post('/sign_up', $this->body(['email' => $email, 'timezone' => 'Asia/Calcutta', 'language_code' => 'de', 'sms_token' => 'unknown']))->assertSessionHasNoErrors();

            $user = $this->account($email);
            $this->assertSame([
                'name' => 'Sam Signup', 'email' => $email, 'timezone' => 'Asia/Kolkata', 'language_code' => 'de',
                'utm_source' => 'news', 'utm_medium' => 'mail', 'utm_campaign' => 'autumn', 'utm_content' => 'top', 'utm_term' => 'tickets',
                'referrer_url' => 'https://session.example.org/', 'landing_page' => 'from-the-session', 'hero_variant' => $hero,
                'signup_intent' => 'request', 'arrival_intent' => 'sell', 'pending_schedule_type' => 'venue', 'pending_schedule_name' => 'blue-room',
                'signup_ip' => '127.0.0.1',
            ], $user->only([
                'name', 'email', 'timezone', 'language_code', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'referrer_url',
                'landing_page', 'hero_variant', 'signup_intent', 'arrival_intent', 'pending_schedule_type', 'pending_schedule_name', 'signup_ip',
            ]));
            $this->assertTrue((bool) $user->use_24_hour_time);
            $this->assertTrue(Hash::check('password-123', $user->password));
            $this->assertNotNull($user->email_verified_at);
            $this->assertNotNull($user->terms_accepted_at);
            $this->assertAuthenticatedAs($user);
            auth()->logout();
            session()->flush();
        }

        $this->assertSame($waiting->id, $this->account('waiting.signup@gmail.com')->id);
    }

    public function test_off_hosted_a_waiting_account_is_mailed_its_link_and_left_as_it_was(): void
    {
        config(['app.hosted' => false, 'app.is_nexus' => false]);
        Bus::fake([SendQueuedEmail::class]);
        $stub = User::factory()->create(['email' => 'sam.signup@gmail.com', 'password' => null, 'name' => 'Invited']);
        $before = $stub->fresh()->getAttributes();

        $this->post('/sign_up', $this->body())->assertSessionHasErrors(['email' => __('messages.login_no_password_yet')]);
        Bus::assertDispatchedTimes(SendQueuedEmail::class, 1);

        // Asked again at once, it says one is on its way and sends no second.
        $this->post('/sign_up', $this->body())->assertSessionHasErrors(['email' => __('messages.login_password_link_already_sent')]);
        Bus::assertDispatchedTimes(SendQueuedEmail::class, 1);

        $this->assertGuest();
        $this->assertSame($before, $stub->fresh()->getAttributes());
    }

    public function test_an_account_is_given_what_waited_for_its_address_before_it_is_announced_and_signed_in(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['email' => 'sam.signup@gmail.com']);
        Role::whereKey($role->id)->update(['user_id' => null, 'email_verified_at' => null]);
        $role->users()->detach();
        $elsewhere = $this->createRole($this->createOwner());
        $sale = $this->createSale($this->createEvent($elsewhere), $elsewhere, ['email' => 'sam.signup@gmail.com']);
        $order = [];
        Event::listen(Registered::class, function (Registered $event) use ($role, $sale, &$order) {
            $order[] = ['announced', auth()->check(), $event->user->fresh()->signup_ip, $role->fresh()->user_id === $event->user->id, $sale->fresh()->user_id === $event->user->id];
        });
        Event::listen(Login::class, function (Login $event) use (&$order) {
            $order[] = ['signed in', $event->remember, AuditLog::where('action', AuditService::AUTH_REGISTER)->count()];
        });

        $this->post('/sign_up', $this->body())->assertSessionHasNoErrors()->assertRedirect(route('home', absolute: false));

        $this->assertSame([['announced', false, '127.0.0.1', true, true], ['signed in', true, 0]], $order);
    }
}
