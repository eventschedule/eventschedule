<?php

namespace Tests\Feature\Characterization;

use App\Mail\SetPassword;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorMap;
use App\Models\VendorMapSpot;
use App\Services\Accounts\Blocklist;
use App\Services\Marketing\HeroExperiment;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What every door that makes an account beside something else reads of the visit, in which order,
 * and what it forgets and when: the submit page and the booking form (an emailed code on hosted),
 * the two forms' account made at once, and a vendor map's emailed code; with the sign-up form,
 * checkout, a registration and the API beside them where a rule is the same for all.
 *
 * Pinned before App\Services\Accounts\GuestAccountService and App\Actions\Accounts\RegisterUser
 * stop reading the request and the session (docs/REFACTOR_PLAN.md, A1 group 2). The session keys
 * are written out here on purpose: a visitor half way through a sign-up during a deploy carries
 * them from the old code to the new.
 */
class AccountDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const EMAIL = 'nora.newcomer@gmail.com';

    /** What a guest form forgets once it has made an account. */
    private const SPENT = ['utm_params', 'utm_referrer_url', 'utm_landing_page', 'guest_language'];

    /** What it leaves for whoever asks for it later. */
    private const KEPT = [
        'referral_code' => 'NOBODY12',
        'signup_arrival_intent' => 'pro',
        HeroExperiment::SESSION_KEY => 'promote_sell',
        'pending_follow_consent_dismissed' => true,
        'signup_role_type' => 'venue',
        'signup_schedule_name' => 'blue-room',
        'sms_token' => 'token-1',
        'something_else' => 'here',
    ];

    private const VISIT = [
        'utm_params' => ['utm_source' => 's-src', 'utm_medium' => 's-med', 'utm_campaign' => 's-cam', 'utm_content' => 's-con', 'utm_term' => 's-ter'],
        'utm_referrer_url' => 'https://session.example.org/',
        'utm_landing_page' => 'from-the-session',
        'guest_language' => 'es',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        config(['app.hosted' => true]);
    }

    /** @return array<string, array{0: string}> the doors that make an account beside what they are for */
    public static function guestDoors(): array
    {
        return ['the submit page' => ['submit'], 'the import page' => ['import'], 'the booking form' => ['booking'], 'the booking form off hosted' => ['booking_selfhost'], 'a vendor map' => ['vendor']];
    }

    /** Make an account at one of them, after $visit has said what the visitor came with. */
    private function arrive(string $door, ?callable $visit = null, array $over = []): TestResponse
    {
        config(['app.hosted' => $door !== 'booking_selfhost']);
        $email = $over['email'] ?? self::EMAIL;
        $vendor = $door === 'vendor' ? $this->vendorCode($email, $over['language_code'] ?? null) : null;

        // JSON requests of the test client send no cookies unless told to.
        $this->withCredentials();
        $visit && $visit();

        return match ($door) {
            'submit' => $this->postJson($this->guestAdd(['require_account' => true]), $this->submitBody($email, $over)),
            'import' => $this->postJson($this->guestAdd(['require_account' => false]), ['create_account' => true] + $this->submitBody($email, $over)),
            'booking', 'booking_selfhost' => $this->postJson(route('event.booking_request.store', ['subdomain' => $this->curator(['event_request_form' => 'booking', 'require_account' => false])->subdomain]), $over + [
                'contact_name' => 'Nora Newcomer', 'contact_email' => $email, 'event_name' => 'Late Night Set', 'date' => '2030-05-10', 'start_time' => '20:00',
                'create_account' => '1', 'password' => 'password-123', 'terms' => 'on',
            ]),
            default => $this->postJson($vendor[0], ['action' => 'verify_code', 'code' => $over['code'] ?? $vendor[1]]),
        };
    }

    private function curator(array $attributes): Role
    {
        return $this->createCurator($this->createOwner(), $attributes + ['accept_requests' => true, 'require_approval' => true, 'country_code' => 'us', 'timezone' => 'Europe/Paris']);
    }

    private function guestAdd(array $attributes): string
    {
        return route('event.guest_import.store', ['subdomain' => $this->curator($attributes)->subdomain]);
    }

    private function submitBody(string $email, array $over = []): array
    {
        return $over + [
            'name' => 'Jazz Night', 'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00', 'duration' => 2,
            'ticket_currency_code' => 'USD', 'coupon_discount_type' => Event::DEFAULT_COUPON_DISCOUNT_TYPE, 'custom_field_values' => [],
            'account_mode' => 'register', 'account_name' => 'Nora Newcomer', 'account_email' => $email, 'account_password' => 'password-123', 'terms' => true,
            'website' => '', 'venue_name' => 'The Blue Room', 'venue_city' => 'Springfield', 'venue_country_code' => 'us',
        ];
    }

    /** Ask a vendor map's link for a code. @return array{0: string, 1: string} the link and the code */
    private function vendorCode(string $email, ?string $language = null): array
    {
        $market = $this->createRole($this->createOwner(), 'venue', ['language_code' => $language ?? 'he', 'timezone' => 'Asia/Jerusalem']);
        $event = $this->createRecurringEvent($market, ['days_of_week' => '0000010', 'starts_at' => Carbon::now('UTC')->next(Carbon::FRIDAY)->setTime(6, 0)->format('Y-m-d H:i:s'), 'creator_role_id' => $market->id]);
        $map = VendorMap::create(['role_id' => $market->id, 'kind' => 'market', 'event_id' => $event->id]);
        $map->ensureClaimToken();
        $spot = VendorMapSpot::create(['vendor_map_id' => $map->id, 'label' => '14', 'x' => 10, 'y' => 10, 'w' => 60, 'h' => 40]);
        $url = route('vendor_map.claim.submit', ['subdomain' => $market->subdomain, 'token' => $map->claim_token]);

        $this->postJson($url, ['action' => 'send_code', 'email' => $email, 'spot' => $spot->id, 'name' => 'Nora Newcomer', 'categories' => ['produce'], 'website' => ''])->assertOk();

        return [$url, (string) Cache::get('guest_code:'.hash('sha256', $email))];
    }

    private function account(string $email = self::EMAIL): User
    {
        return User::where('email', $email)->sole();
    }

    private function assertCameFrom(string $who, User $user): void
    {
        $letter = $who[0];
        $this->assertSame(["$letter-src", "$letter-med", "$letter-cam", "$letter-con", "$letter-ter"], [$user->utm_source, $user->utm_medium, $user->utm_campaign, $user->utm_content, $user->utm_term], 'the tags');
        $this->assertSame("https://$who.example.org/", $user->referrer_url);
        $this->assertSame("from-the-$who", $user->landing_page);
    }

    private function consentedCookies(?string $tags = null): void
    {
        $this->withCookies([
            'utm_params' => $tags ?? json_encode(['utm_source' => 'c-src', 'utm_medium' => 'c-med', 'utm_campaign' => 'c-cam', 'utm_content' => 'c-con', 'utm_term' => 'c-ter']),
            'utm_referrer_url' => 'https://cookie.example.org/',
            'utm_landing_page' => 'from-the-cookie',
        ])->withUnencryptedCookie('cookie_consent', 'v2.marketing.analytics');
    }

    private function browserCookie(): void
    {
        $this->withUnencryptedCookie('es_attribution', json_encode(['utm_source' => 'b-src', 'utm_medium' => 'b-med', 'utm_campaign' => 'b-cam', 'utm_content' => 'b-con', 'utm_term' => 'b-ter', 'referrer' => 'https://browser.example.org/', 'landing' => 'from-the-browser', 'ref' => 'BROWSER1']));
    }

    // What the visit carried, in which order

    #[DataProvider('guestDoors')]
    public function test_the_session_is_read_before_the_cookies(string $door): void
    {
        $this->arrive($door, function () {
            $this->consentedCookies();
            $this->browserCookie();
            $this->withSession(self::VISIT);
        })->assertOk();

        $this->assertCameFrom('session', $this->account());
    }

    #[DataProvider('guestDoors')]
    public function test_the_consented_cookies_are_read_before_the_browsers_own(string $door): void
    {
        $this->arrive($door, function () {
            $this->consentedCookies();
            $this->browserCookie();
        })->assertOk();

        $this->assertCameFrom('cookie', $this->account());
    }

    #[DataProvider('guestDoors')]
    public function test_the_browsers_own_cookie_is_read_last(string $door): void
    {
        $this->arrive($door, fn () => $this->browserCookie())->assertOk();

        $this->assertCameFrom('browser', $this->account());
    }

    /** The one case the middleware does not copy into the session first: a consented cookie nobody can read. */
    #[DataProvider('guestDoors')]
    public function test_a_spoiled_cookie_of_tags_leaves_the_browsers_own(string $door): void
    {
        $this->arrive($door, function () {
            $this->consentedCookies('not json');
            $this->browserCookie();
        })->assertOk();

        $user = $this->account();
        $this->assertSame('b-src', $user->utm_source);
        $this->assertSame('https://cookie.example.org/', $user->referrer_url, 'each of the three is looked for on its own');
        $this->assertSame('from-the-cookie', $user->landing_page);
    }

    public function test_the_sign_up_form_reads_a_spoiled_cookie_the_same_way(): void
    {
        $this->consentedCookies('not json');
        $this->browserCookie();

        $this->post('/sign_up', ['terms' => '1', 'name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123'])->assertSessionHasNoErrors();

        $this->assertSame('b-src', $this->account()->utm_source);
        $this->assertSame('from-the-cookie', $this->account()->landing_page);
    }

    #[DataProvider('guestDoors')]
    public function test_the_language_is_the_pages_unless_it_is_none_the_app_has(string $door): void
    {
        $this->arrive($door, fn () => $this->withSession(['guest_language' => 'es']))->assertOk();
        // A vendor map speaks the market's language first.
        $this->assertSame($door === 'vendor' ? 'he' : 'es', $this->account()->language_code);
        auth()->logout();

        $this->arrive($door, fn () => $this->withSession(['guest_language' => 'klingon']), ['email' => 'second.person@gmail.com'])->assertOk();
        $this->assertSame($door === 'vendor' ? 'he' : 'en', $this->account('second.person@gmail.com')->language_code);
    }

    public function test_a_vendor_map_with_no_language_of_the_apps_takes_the_pages(): void
    {
        $this->arrive('vendor', function () {
            Role::where('language_code', 'he')->update(['language_code' => 'xx']);
            $this->withSession(['guest_language' => 'es']);
        })->assertOk();

        $this->assertSame('es', $this->account()->language_code);
    }

    // What is forgotten, and when

    #[DataProvider('guestDoors')]
    public function test_what_was_read_is_forgotten_once_and_the_rest_is_kept(string $door): void
    {
        $this->arrive($door, fn () => $this->withSession(self::VISIT + self::KEPT))->assertOk();

        $this->assertAuthenticatedAs($this->account());
        foreach (self::SPENT as $key) {
            $this->assertFalse(session()->has($key), $key.' was left in the session');
        }
        foreach (self::KEPT as $key => $value) {
            $this->assertSame($value, session($key), $key.' was not left alone');
        }
    }

    #[DataProvider('guestDoors')]
    public function test_the_sign_in_gives_the_session_a_new_id_and_keeps_what_is_in_it(string $door): void
    {
        $before = null;
        $this->arrive($door, function () use (&$before) {
            $this->withSession(self::VISIT + self::KEPT);
            $before = session()->getId();
            $this->withCookie(config('session.cookie'), $before);
        })->assertOk();

        $this->assertNotSame($before, session()->getId());
        $this->assertSame('blue-room', session('signup_schedule_name'));
    }

    public function test_a_refusal_forgets_nothing(): void
    {
        $visit = fn () => $this->withSession(self::VISIT);

        foreach (['submit', 'import'] as $door) {
            $this->arrive($door, $visit, ['account_password' => 'short'])->assertStatus(422);
            $this->assertSame(self::VISIT['utm_params'], session('utm_params'), $door);
        }
        foreach (['booking', 'booking_selfhost'] as $door) {
            User::factory()->create(['email' => $door.'@gmail.com']);
            $this->arrive($door, $visit, ['contact_email' => $door.'@gmail.com'])->assertStatus(422);
            $this->assertSame('es', session('guest_language'), $door);
        }
        $this->arrive('vendor', $visit, ['code' => 'wrong'])->assertStatus(422);
        $this->assertSame('from-the-session', session('utm_landing_page'));
        $this->assertGuest();
    }

    public function test_signing_in_to_an_account_forgets_nothing_and_changes_nothing_it_came_with(): void
    {
        $member = $this->createOwner();
        $member->forceFill(['password' => Hash::make('their-password'), 'utm_source' => 'long-ago', 'language_code' => 'fr', 'email_verified_at' => null])->save();
        $visit = fn () => $this->withSession(self::VISIT);

        $this->arrive('submit', $visit, ['account_mode' => 'login', 'email' => $member->email, 'account_password' => 'their-password'])->assertOk();
        $this->assertAuthenticatedAs($member);
        $this->assertSame(self::VISIT['utm_params'], session('utm_params'));
        $this->assertNull($member->fresh()->email_verified_at, 'a password proves nothing about the address');
        auth()->logout();

        $this->arrive('vendor', $visit, ['email' => $member->email])->assertOk();
        $this->assertAuthenticatedAs($member);
        $this->assertSame(self::VISIT['utm_params'], session('utm_params'));

        $row = $member->fresh();
        $this->assertSame(['long-ago', 'fr', null], [$row->utm_source, $row->language_code, $row->signup_ip]);
        $this->assertNotNull($row->email_verified_at, 'the emailed code does');
        $this->assertSame([AuditLog::where('user_id', $member->id)->where('action', 'auth.login')->count(), AuditLog::where('action', 'auth.register')->count()], [2, 0]);
    }

    public function test_the_sign_up_form_forgets_its_own_and_keeps_what_the_first_schedule_asks_for(): void
    {
        $this->withSession(self::VISIT + self::KEPT + ['pending_request' => 'some-curator', 'url.intended' => 'https://example.org/back'])
            ->post('/sign_up', ['terms' => '1', 'name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123'])->assertSessionHasNoErrors();

        foreach ([...self::SPENT, 'referral_code', 'signup_arrival_intent', HeroExperiment::SESSION_KEY, 'sms_token', 'pending_follow_consent_dismissed'] as $key) {
            $this->assertFalse(session()->has($key), $key.' was left in the session');
        }
        $this->assertSame(['venue', 'blue-room', 'some-curator', 'here'], [session('signup_role_type'), session('signup_schedule_name'), session('pending_request'), session('something_else')]);
        $this->assertSame(['request', 'pro', 'venue', 'blue-room', true], [
            $this->account()->signup_intent, $this->account()->arrival_intent, $this->account()->pending_schedule_type, $this->account()->pending_schedule_name, (bool) $this->account()->follow_consent_dismissed,
        ], 'read before any of it is forgotten');
    }

    public function test_a_refused_sign_up_forgets_nothing(): void
    {
        User::factory()->create(['email' => self::EMAIL, 'password' => Hash::make('theirs')]);

        $this->withSession(self::VISIT + self::KEPT)
            ->post('/sign_up', ['terms' => '1', 'name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123'])->assertSessionHasErrors('email');

        foreach (self::VISIT + self::KEPT as $key => $value) {
            $this->assertSame($value, session($key), $key);
        }
    }

    // The account

    #[DataProvider('guestDoors')]
    public function test_the_account_each_door_makes(string $door): void
    {
        $remembered = null;
        EventFacade::listen(Login::class, function (Login $event) use (&$remembered) {
            $remembered = $event->remember;
        });

        $this->arrive($door, null, ['timezone' => 'Asia/Calcutta'])->assertOk();

        $user = $this->account();
        $vendor = $door === 'vendor';
        $atOnce = in_array($door, ['import', 'booking_selfhost'], true);
        $this->assertSame('Nora Newcomer', $user->name);
        $this->assertSame($vendor ? 'vendor' : 'request', $user->signup_intent);
        $this->assertSame($atOnce ? 'America/New_York' : ($vendor ? 'Asia/Jerusalem' : 'Asia/Kolkata'), $user->timezone);
        $this->assertSame($vendor, $remembered, 'only the vendor link remembers');
        $this->assertSame($vendor, $user->password === null);
        $vendor || $this->assertTrue(Hash::check('password-123', $user->password));
        $this->assertSame($door === 'import', $user->email_verified_at === null, 'made at once on hosted, nothing has proved the address');
        $this->assertSame($door !== 'booking_selfhost', $user->terms_accepted_at !== null);
        $this->assertNull($user->arrival_intent);
    }

    public function test_a_page_that_sends_no_timezone_gives_the_schedules(): void
    {
        $this->arrive('submit')->assertOk();

        $this->assertSame('Europe/Paris', $this->account()->timezone);
    }

    /** @return array<string, array{0: string}> */
    public static function codeDoors(): array
    {
        return ['the submit page' => ['submit'], 'the booking form' => ['booking'], 'a vendor map' => ['vendor']];
    }

    #[DataProvider('codeDoors')]
    public function test_on_hosted_a_waiting_account_keeps_where_it_came_from_and_takes_the_visit(string $door): void
    {
        $waiting = User::factory()->create(['name' => 'As invited', 'email' => self::EMAIL, 'password' => null, 'email_verified_at' => null, 'signup_intent' => 'team']);

        $this->arrive($door, fn () => $this->withSession(self::VISIT))->assertOk();

        $row = $waiting->fresh();
        $this->assertAuthenticatedAs($waiting);
        $this->assertSame('team', $row->signup_intent);
        $this->assertSame($door === 'vendor' ? 'As invited' : 'Nora Newcomer', $row->name);
        $this->assertNotNull($row->email_verified_at);
        $this->assertNotNull($row->signup_ip);
        $this->assertCameFrom('session', $row);
        $this->assertFalse(session()->has('utm_params'));
    }

    // Who may not have one

    public function test_off_hosted_no_door_hands_over_a_waiting_account(): void
    {
        config(['app.hosted' => false, 'app.allow_registration' => true]);
        $waiting = User::factory()->create(['name' => 'As invited', 'email' => self::EMAIL, 'password' => null, 'email_verified_at' => null]);
        $before = $waiting->fresh()->getAttributes();

        $this->postJson($this->guestAdd(['require_account' => true]), $this->submitBody(self::EMAIL))->assertStatus(422)->assertJsonValidationErrors(['account_email' => __('messages.login_no_password_yet')]);
        $this->postJson($this->guestAdd(['require_account' => false]), ['create_account' => true] + $this->submitBody(self::EMAIL))->assertStatus(422);
        $this->arrive('booking_selfhost')->assertStatus(422);
        $this->post('/sign_up', ['name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123'])->assertSessionHasErrors('email');
        $this->postJson('/api/register', ['name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123'])->assertStatus(422);

        $this->assertGuest();
        $this->assertSame($before, $waiting->fresh()->getAttributes());
        Mail::assertSent(SetPassword::class, 1);
    }

    public function test_the_emailed_code_is_asked_for_on_hosted_and_is_the_addresss_own(): void
    {
        config(['app.is_testing' => false]);
        $post = fn (array $over = []) => $this->postJson($this->guestAdd(['require_account' => true]), $this->submitBody(self::EMAIL, $over));

        $post()->assertStatus(422)->assertJsonValidationErrors('verification_code');

        Cache::put('signup_code_email_111111', 'somebody.else@gmail.com', 600);
        $post(['verification_code' => '111111'])->assertStatus(422)->assertJsonValidationErrors(['verification_code' => __('messages.code_invalid')]);
        $post(['verification_code' => '222222'])->assertStatus(422)->assertJsonValidationErrors(['verification_code' => __('messages.code_invalid')]);
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);

        Cache::put('signup_code_email_333333', 'Nora.Newcomer@gmail.com', 600);
        $post(['verification_code' => '333333'])->assertOk();
        $this->assertAuthenticatedAs($this->account());
        $this->assertFalse(Cache::has('signup_code_email_333333'), 'used once');
    }

    public function test_where_registration_is_closed_no_guest_form_makes_an_account(): void
    {
        config(['app.hosted' => false, 'app.is_testing' => false, 'app.allow_registration' => false]);

        $this->postJson($this->guestAdd(['require_account' => true]), $this->submitBody(self::EMAIL))->assertStatus(422)->assertJsonValidationErrors(['account_email' => __('messages.account_creation_disabled')]);
        $this->postJson($this->guestAdd(['require_account' => false]), ['create_account' => true] + $this->submitBody(self::EMAIL))->assertStatus(422)->assertJsonValidationErrors('account_email');
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    #[DataProvider('guestDoors')]
    public function test_the_operators_list_is_asked_where_an_account_is_made(string $door): void
    {
        if ($door === 'vendor') {
            // Listed between the two steps.
            $this->arrive($door, fn () => Blocklist::add(Blocklist::EMAIL, self::EMAIL))->assertStatus(422);
        } else {
            Blocklist::add(Blocklist::EMAIL, self::EMAIL);
            $this->arrive($door)->assertStatus(422);
        }

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    public function test_the_operators_list_is_not_asked_at_sign_in(): void
    {
        $member = $this->createOwner();
        $member->forceFill(['password' => Hash::make('their-password')])->save();
        Blocklist::add(Blocklist::EMAIL, $member->email);

        $this->arrive('submit', null, ['account_mode' => 'login', 'email' => $member->email, 'account_password' => 'their-password'])->assertOk();
        $this->assertAuthenticatedAs($member);
        auth()->logout();

        $this->arrive('vendor', null, ['email' => $member->email])->assertOk();
        $this->assertAuthenticatedAs($member);
    }

    // Where the visitor is

    #[DataProvider('guestDoors')]
    public function test_the_address_kept_with_an_account_is_the_visitors_and_not_the_edges(string $door): void
    {
        $edge = fn () => $this->withServerVariables(['REMOTE_ADDR' => '172.70.0.1', 'HTTP_DO_CONNECTING_IP' => '198.51.100.20']);

        $this->arrive($door, $edge)->assertOk();

        // Off hosted the header is whatever the caller typed.
        $this->assertSame($door === 'booking_selfhost' ? '172.70.0.1' : '198.51.100.20', $this->account()->signup_ip);
    }

    public function test_the_sign_up_form_and_the_api_keep_the_visitors_address_too(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '172.70.0.1', 'HTTP_DO_CONNECTING_IP' => '198.51.100.20']);

        $this->post('/sign_up', ['terms' => '1', 'name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123'])->assertSessionHasNoErrors();
        $this->assertSame('198.51.100.20', $this->account()->signup_ip);
        auth()->logout();

        $this->postJson('/api/register', ['name' => 'Nora', 'email' => 'by.api@gmail.com', 'password' => 'password-123'])->assertCreated();
        $this->assertSame('198.51.100.20', $this->account('by.api@gmail.com')->signup_ip);
    }

    // The password door

    private function signInBeside(string $email, string $password): TestResponse
    {
        return $this->arrive('submit', null, ['account_mode' => 'login', 'email' => $email, 'account_password' => $password]);
    }

    public function test_the_submit_form_and_the_login_page_share_five_guesses(): void
    {
        EventFacade::fake([Lockout::class]);
        $member = $this->createOwner();
        $member->forceFill(['email' => 'member.person@gmail.com', 'password' => Hash::make('their-password')])->save();

        // Counted by the same address on both pages, whatever a header in front of them says.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9', 'HTTP_DO_CONNECTING_IP' => '198.51.100.20']);
        for ($i = 0; $i < 3; $i++) {
            $this->signInBeside('Member.Person@gmail.com', 'wrong')->assertStatus(422)->assertJsonValidationErrors(['account_password' => __('messages.incorrect_password')]);
        }
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('login'), ['email' => $member->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        }
        EventFacade::assertNotDispatched(Lockout::class);

        // The right password no longer helps, here or there.
        $refused = $this->signInBeside($member->email, 'their-password')->assertStatus(422);
        $this->assertMatchesRegularExpression('/[1-9]\d* seconds/', $refused->json('errors.account_password.0'));
        EventFacade::assertDispatched(Lockout::class, fn (Lockout $event) => $event->request->input('account_email') === $member->email);
        $this->post(route('login'), ['email' => $member->email, 'password' => 'their-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(5, AuditLog::where('action', 'auth.login_failed')->count());

        // Somebody else at another address is not shut out with them.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10']);
        $this->signInBeside($member->email, 'their-password')->assertOk();
        $this->assertAuthenticatedAs($member);
    }

    public function test_the_right_password_gives_the_five_guesses_back(): void
    {
        $member = $this->createOwner();
        $member->forceFill(['password' => Hash::make('their-password')])->save();

        foreach ([1, 2] as $round) {
            for ($i = 0; $i < 4; $i++) {
                $this->signInBeside($member->email, 'wrong')->assertStatus(422);
            }
            $this->signInBeside($member->email, 'their-password')->assertOk();
            auth()->logout();
        }
        $this->assertSame(2, AuditLog::where('action', 'auth.login')->where('user_id', $member->id)->count());
    }

    public function test_the_right_password_of_an_account_that_may_not_sign_in_here_says_why(): void
    {
        $blocked = $this->createOwner();
        $blocked->forceFill(['password' => Hash::make('their-password'), 'blocked_at' => now()])->save();
        $this->signInBeside($blocked->email, 'their-password')->assertStatus(422)->assertJsonValidationErrors(['account_password' => __('messages.account_blocked')]);

        $twoFactor = $this->createOwner();
        $twoFactor->forceFill(['password' => Hash::make('their-password'), 'two_factor_secret' => 'secret', 'two_factor_confirmed_at' => now()])->save();
        $this->signInBeside($twoFactor->email, 'their-password')->assertStatus(422)->assertJsonValidationErrors(['account_password' => __('messages.two_factor_sign_in_first')]);

        $this->assertGuest();
        $this->assertSame(0, Event::where('name', 'Jazz Night')->count());
        $this->assertSame(0, AuditLog::where('action', 'auth.login')->count());
    }

    public function test_the_password_door_wants_both_fields(): void
    {
        $this->arrive('submit', null, ['account_mode' => 'login', 'account_email' => 'not an address', 'account_password' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['account_email', 'account_password']);
    }

    public function test_an_emailed_code_is_no_way_in_for_an_account_that_runs_the_platform(): void
    {
        $member = $this->createOwner();

        $this->arrive('vendor', fn () => $member->forceFill(['is_admin' => true])->save(), ['email' => $member->email])
            ->assertStatus(422)->assertJsonValidationErrors(['email' => __('messages.log_in_first')]);

        $this->assertGuest();
    }

    // Between two requests

    public function test_the_forms_own_sms_token_is_read_before_the_visits(): void
    {
        Cache::put('sms_signup_tok-form', '+14155550101', 600);
        Cache::put('sms_signup_tok-visit', '+14155550102', 600);

        $this->withSession(['sms_token' => 'tok-visit'])
            ->post('/sign_up', ['terms' => '1', 'name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123', 'sms_token' => 'tok-form'])->assertSessionHasNoErrors();

        $this->assertSame('+14155550101', $this->account()->phone);
        $this->assertTrue(Cache::has('sms_signup_tok-visit'));
        $this->assertFalse(session()->has('sms_token'));
    }

    /** What a session and a browser hold from before a deploy, by the names and shapes they have there. */
    private function facebookWaits(array $over = []): User
    {
        $member = $this->createOwner();
        $member->forceFill(['email' => 'member.person@gmail.com', 'password' => Hash::make('their-password')])->save();
        $this->withSession(['pending_social_link' => $over + ['provider' => 'facebook', 'id' => 'fb-1', 'email' => $member->email, 'expires' => now()->addSeconds(60)->timestamp]]);

        return $member;
    }

    /** "Don't ask again", ticked on a Follow button before signing in, is kept with the account once signed in. */
    public function test_a_follow_not_to_be_asked_about_again_is_kept_when_they_sign_in(): void
    {
        $member = $this->createOwner();
        $member->forceFill(['email' => 'member.person@gmail.com', 'password' => Hash::make('their-password')])->save();

        $this->post(route('login'), ['email' => $member->email, 'password' => 'their-password']);
        $this->assertFalse((bool) $member->fresh()->follow_consent_dismissed, 'nothing was ticked');
        auth()->logout();

        $this->withSession(['pending_follow_consent_dismissed' => true])->post(route('login'), ['email' => $member->email, 'password' => 'their-password']);
        $this->assertTrue((bool) $member->fresh()->follow_consent_dismissed);
        $this->assertFalse(session()->has('pending_follow_consent_dismissed'), 'asked once');
    }

    public function test_a_facebook_account_waiting_for_its_owner_is_linked_when_they_sign_in(): void
    {
        $member = $this->facebookWaits();

        $this->post(route('login'), ['email' => $member->email, 'password' => 'their-password'])
            ->assertSessionHas('message', __('messages.facebook_account_connected'))
            ->assertCookie('last_login_method', 'password');

        $this->assertSame('fb-1', $member->fresh()->facebook_id);
        $this->assertFalse(session()->has('pending_social_link'), 'asked once');
    }

    public function test_what_waits_is_linked_to_nothing_it_does_not_fit(): void
    {
        foreach ([['provider' => 'google'], ['provider' => null], ['id' => ''], ['expires' => now()->subSecond()->timestamp], ['email' => 'other@gmail.com']] as $over) {
            $member = $this->facebookWaits($over);
            $this->post(route('login'), ['email' => $member->email, 'password' => 'their-password'])->assertRedirect()->assertSessionMissing('message');

            $this->assertNull($member->fresh()->facebook_id, json_encode($over));
            $this->assertFalse(session()->has('pending_social_link'), 'dropped all the same');
            auth()->logout();
            $member->delete();
        }

        $member = $this->facebookWaits();
        $member->forceFill(['facebook_id' => 'fb-other'])->save();
        $this->post(route('login'), ['email' => $member->email, 'password' => 'their-password']);
        $this->assertSame('fb-other', $member->fresh()->facebook_id, 'an account linked meanwhile keeps its own');
    }

    public function test_the_login_page_marks_the_button_this_browser_used_last(): void
    {
        config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test']);

        $this->withCookie('last_login_method', 'google')->get(route('login'))->assertOk()->assertSee('data-last-used', false);
        $this->withCookie('last_login_method', 'carrier-pigeon')->get(route('login'))->assertOk()->assertDontSee('data-last-used', false);
    }

    // A place or a ticket with an account

    /** @return array<string, array{0: string}> */
    public static function ticketDoors(): array
    {
        return ['a ticket' => ['checkout'], 'a registration' => ['rsvp']];
    }

    #[DataProvider('ticketDoors')]
    public function test_an_account_made_with_a_ticket_takes_the_visit_and_forgets_three_keys(string $door): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id] + ($door === 'checkout' ? ['tickets_enabled' => true] : ['rsvp_enabled' => true]));
        $post = ['name' => 'Nora Newcomer', 'email' => self::EMAIL, 'create_account' => '1', 'password' => 'password-123', 'terms' => '1', 'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt()];
        if ($door === 'checkout') {
            $post['tickets'] = [UrlUtils::encodeId($this->createTicket($event, ['quantity' => 20, 'price' => 0])->id) => 1];
        }

        $this->withServerVariables(['REMOTE_ADDR' => '172.70.0.1', 'HTTP_DO_CONNECTING_IP' => '198.51.100.20']);
        $this->withSession(self::VISIT + self::KEPT)->post(route('event.'.$door, ['subdomain' => $role->subdomain]), $post)->assertSessionHasNoErrors();

        $this->assertCameFrom('session', $this->account());
        $this->assertSame('ticket', $this->account()->signup_intent);
        $this->assertSame('198.51.100.20', $this->account()->signup_ip, 'the visitor, never the edge');
        $this->assertNotNull($this->account()->terms_accepted_at);
        foreach (['utm_params', 'utm_referrer_url', 'utm_landing_page'] as $key) {
            $this->assertFalse(session()->has($key), $key);
        }
        $this->assertSame('es', session('guest_language'), 'the ticket page still speaks it');
        foreach (self::KEPT as $key => $value) {
            $this->assertSame($value, session($key), $key);
        }
        $this->assertGuest();
    }

    public function test_the_api_reads_nothing_of_a_visit(): void
    {
        $this->withCredentials();
        $this->consentedCookies();
        $this->browserCookie();

        $this->postJson('/api/register', ['name' => 'Nora', 'email' => self::EMAIL, 'password' => 'password-123'])->assertCreated();

        $user = $this->account();
        $this->assertSame([null, null, null, 'api'], [$user->utm_source, $user->referrer_url, $user->landing_page, $user->signup_intent]);
        $this->assertGuest();
    }
}
