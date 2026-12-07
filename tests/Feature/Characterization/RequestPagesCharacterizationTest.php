<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Notifications\VerifyEmail as CustomVerifyEmail;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The three pages a visitor sends a schedule something from (the import page, "Submit your event"
 * and the booking form): the language each is drawn in and what it remembers, where each sends a
 * visitor it is not for, and the account made at once beside a request, before the booking form
 * became a controller of its own (docs/REFACTOR_PLAN.md, lane C2).
 */
class RequestPagesCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => false, 'services.google.gemini_key' => 'test-key']);
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function schedule(string $page, array $attrs = []): Role
    {
        return $this->createRole($this->createOwner(), 'curator', $attrs + [
            'language_code' => 'he',
            'translation_language_code' => 'en',
            'accept_requests' => true,
            'require_account' => $page === 'event.guest_submit',
            'event_request_form' => $page === 'event.booking_request' ? 'booking' : 'import',
        ]);
    }

    private function open(string $page, Role $role, array $query = [])
    {
        return $this->get(route($page, ['subdomain' => $role->subdomain] + $query));
    }

    public static function pages(): array
    {
        return [['event.guest_import'], ['event.guest_submit'], ['event.booking_request']];
    }

    #[DataProvider('pages')]
    public function test_the_language_a_request_page_is_drawn_in(string $page): void
    {
        $role = $this->schedule($page);

        // The schedule's own.
        $this->open($page, $role)->assertOk()->assertSessionHas('guest_language', 'he')->assertSessionMissing('translate');
        $this->assertSame('he', app()->getLocale());

        // Its translation, asked for: remembered, for this page and for the account.
        $this->open($page, $role, ['lang' => 'en'])->assertOk()->assertSessionHas('guest_language', 'en')->assertSessionHas('translate', true);
        $this->assertSame('en', app()->getLocale());
        $this->open($page, $role)->assertOk()->assertSessionHas('guest_language', 'en')->assertSessionHas('translate', true);
        $this->assertSame('en', app()->getLocale());

        // Back to its own. The account still remembers what was being read when it was asked.
        $this->open($page, $role, ['lang' => 'he'])->assertOk()->assertSessionHas('guest_language', 'en')->assertSessionMissing('translate');
        $this->assertSame('he', app()->getLocale());
        $this->open($page, $role)->assertSessionHas('guest_language', 'he');

        // A language that is neither: this page, and nothing remembered of a translation.
        $this->open($page, $role, ['lang' => 'fr'])->assertOk()->assertSessionHas('guest_language', 'fr')->assertSessionMissing('translate');
        $this->assertSame('fr', app()->getLocale());

        $url = route($page, ['subdomain' => $role->subdomain]);
        $this->get($url.'?lang=nonsense')->assertRedirect($url);
        $array = $this->get($url.'?lang[]=en');
        $page === 'event.booking_request' ? $array->assertRedirect($url) : $array->assertOk();

        // A schedule whose translation is its own language has none.
        $one = $this->schedule($page, ['language_code' => 'en', 'translation_language_code' => 'en']);
        $this->open($page, $one, ['lang' => 'en'])->assertSessionMissing('translate');
    }

    #[DataProvider('pages')]
    public function test_a_visitor_is_remembered_to_have_asked(string $page): void
    {
        $role = $this->schedule($page);

        $this->open($page, $role)->assertSessionHas('pending_request', $role->subdomain);
        $this->assertSame($page === 'event.booking_request' ? 'booking' : null, session('pending_request_form'));

        $this->flushSession();
        $this->actingAs($this->createOwner())->get(route($page, ['subdomain' => $role->subdomain]))->assertOk()->assertSessionMissing('pending_request');
    }

    public function test_each_page_sends_away_a_visitor_it_is_not_for(): void
    {
        $router = fn (Role $role, array $query = []) => route('role.request', ['subdomain' => $role->subdomain] + $query);

        // The import page: not where an account is asked for, nor where there is nothing to read with.
        $submit = $this->schedule('event.guest_submit');
        $this->open('event.guest_import', $submit)->assertRedirect($router($submit));
        $this->open('event.guest_import', $submit, ['lang' => 'en'])->assertRedirect($router($submit, ['lang' => 'en']));
        $this->open('event.guest_import', $submit, ['lang' => 'nonsense'])->assertRedirect($router($submit));
        $import = $this->schedule('event.guest_import');
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => null]);
        $this->open('event.guest_import', $import, ['lang' => 'en'])->assertRedirect($router($import, ['lang' => 'en']));
        $this->open('event.guest_import', $import, ['lang' => 'nonsense'])->assertRedirect($router($import));

        // "Submit your event": only where an account is asked for, and never in the booking form's place.
        $this->open('event.guest_submit', $import)->assertRedirect($router($import));
        $booked = $this->schedule('event.booking_request', ['require_account' => true]);
        $this->open('event.guest_submit', $booked)->assertRedirect($router($booked));
        $this->open('event.guest_submit', $this->schedule('event.guest_submit', ['accept_requests' => false]))->assertNotFound();

        // The booking form: a visitor who must have an account gets one first.
        $this->open('event.booking_request', $booked)->assertRedirect($router($booked));
        $this->open('event.booking_request', $booked, ['lang' => 'en'])->assertRedirect($router($booked, ['lang' => 'en']));
        $this->open('event.booking_request', $booked, ['lang' => 'nonsense'])->assertRedirect($router($booked));
        $this->assertNull(session('pending_request_form'));
        $this->actingAs($this->createOwner())->get(route('event.booking_request', ['subdomain' => $booked->subdomain]))->assertOk();
        $this->get(route('event.booking_request', ['subdomain' => $submit->subdomain]))->assertNotFound();
        $this->get(route('event.booking_request', ['subdomain' => $this->schedule('event.booking_request', ['accept_requests' => false])->subdomain]))->assertNotFound();
    }

    public function test_what_the_pages_are_given(): void
    {
        $import = $this->open('event.guest_import', $this->schedule('event.guest_import', ['country_code' => 'il']))->original->getData();
        $this->assertSame([true, [], 'ILS'], [$import['isGuest'], $import['venues'], $import['defaultCurrency']]);
        $this->assertNotEmpty($import['currencies']);

        $submit = $this->open('event.guest_submit', $this->schedule('event.guest_submit', ['country_code' => 'il']))->original->getData();
        $this->assertSame([true, true, [], 'ILS'], [$submit['isGuest'], $submit['requireAccount'], $submit['venues'], $submit['defaultCurrency']]);

        config(['app.allow_registration' => true]);
        $this->assertTrue($this->open('event.booking_request', $this->schedule('event.booking_request'))->original->getData()['offerAccount']);
        config(['app.allow_registration' => false]);
        $this->assertFalse($this->open('event.booking_request', $this->schedule('event.booking_request'))->original->getData()['offerAccount']);
    }

    // ---- the account made at once --------------------------------------------------------------

    /** A request to a schedule that asks for no account, with one asked for beside it. */
    private function sendWithAccount(Role $role, array $over = [])
    {
        return $this->postJson(route('event.guest_import.store', ['subdomain' => $role->subdomain]), $over + [
            'name' => 'Jazz Night', 'starts_at' => Carbon::now()->addMonth()->format('Y-m-d H:i:s'), 'duration' => 2, 'website' => '',
            'create_account' => true, 'account_name' => 'Sam Doe', 'account_email' => 'Sam.Doe@Gmail.com', 'account_password' => 'password123', 'terms' => true,
        ]);
    }

    public function test_the_account_made_beside_a_request(): void
    {
        $role = $this->schedule('event.guest_import');
        $this->withSession(['guest_language' => 'fr', 'utm_params' => ['utm_source' => 'news', 'utm_medium' => 'mail', 'utm_campaign' => 'june', 'utm_content' => 'top', 'utm_term' => 'jazz'], 'utm_referrer_url' => 'https://from.example', 'utm_landing_page' => '/landing'])
            ->sendWithAccount($role)->assertOk();

        $user = User::where('email', 'sam.doe@gmail.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertSame(
            ['Sam Doe', 'America/New_York', 'fr', 'news', 'mail', 'june', 'top', 'jazz', 'https://from.example', '/landing', 'request'],
            [$user->name, $user->timezone, $user->language_code, $user->utm_source, $user->utm_medium, $user->utm_campaign, $user->utm_content, $user->utm_term, $user->referrer_url, $user->landing_page, $user->signup_intent]
        );
        $this->assertNotNull($user->signup_ip);
        // Off hosted nothing proves an address anywhere, and nothing records a box that was not shown.
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->terms_accepted_at);
        Notification::assertNotSentTo($user, CustomVerifyEmail::class);
        foreach (['utm_params', 'utm_referrer_url', 'utm_landing_page', 'guest_language'] as $key) {
            $this->assertFalse(session()->has($key), $key);
        }
    }

    public function test_where_an_account_made_beside_a_request_came_from(): void
    {
        $role = $this->schedule('event.guest_import');

        $this->withCredentials()->withCookies(['utm_params' => json_encode(['utm_source' => 'cookie']), 'utm_referrer_url' => 'https://cookie.example', 'utm_landing_page' => '/cookie'])
            ->sendWithAccount($role)->assertOk();

        $user = User::where('email', 'sam.doe@gmail.com')->sole();
        $this->assertSame(['en', 'cookie', null, 'https://cookie.example', '/cookie'], [$user->language_code, $user->utm_source, $user->utm_medium, $user->referrer_url, $user->landing_page]);
    }

    public function test_on_hosted_the_account_waits_for_its_address_to_be_proved(): void
    {
        config(['app.hosted' => true]);
        $this->sendWithAccount($this->schedule('event.guest_import'))->assertOk();

        $user = User::where('email', 'sam.doe@gmail.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull($user->terms_accepted_at);
        Notification::assertSentToTimes($user, CustomVerifyEmail::class, 1);
    }

    /** A mail server that is down must not cost the request the account was made for. */
    public function test_a_verification_mail_that_cannot_be_sent_does_not_stop_the_request(): void
    {
        config(['app.hosted' => true]);
        Notification::swap(new class extends NotificationFake
        {
            public function send($notifiables, $notification)
            {
                if ($notification instanceof CustomVerifyEmail) {
                    throw new \RuntimeException('the mail server is down');
                }

                parent::send($notifiables, $notification);
            }
        });

        $this->sendWithAccount($this->schedule('event.guest_import'))->assertOk();
        $this->assertSame(1, User::where('email', 'sam.doe@gmail.com')->count());
    }

    public function test_the_account_that_is_not_made(): void
    {
        $role = $this->schedule('event.guest_import');
        $refused = fn (array $over, string $field, ?string $words = null) => tap($this->sendWithAccount($role, $over)->assertStatus(422)->assertJsonValidationErrors($field), function ($response) use ($field, $words) {
            $words && $response->assertJsonPath('errors.'.$field.'.0', $words);
            $this->assertGuest();
        });

        $refused(['account_name' => ''], 'account_name');
        $refused(['account_password' => 'short'], 'account_password');
        $refused(['account_email' => 'not an address'], 'account_email');
        User::factory()->create(['email' => 'sam.doe@gmail.com', 'password' => null]);
        $refused([], 'account_email');

        // Off hosted, once somebody has an account, only where the operator opened sign-up.
        config(['app.is_testing' => false, 'app.allow_registration' => false]);
        $this->app->detectEnvironment(fn () => 'testing');
        $refused(['account_email' => 'other@gmail.com'], 'account_email', __('messages.account_creation_disabled'));
        config(['app.allow_registration' => true]);
        $this->sendWithAccount($role, ['account_email' => 'other@gmail.com'])->assertOk();

        // A throwaway address is refused on hosted.
        auth()->logout();
        config(['app.hosted' => true, 'app.is_testing' => true]);
        $refused(['account_email' => 'someone@example.com'], 'account_email');
    }

    /** An older page sends the account under the event's own names. */
    public function test_an_older_pages_names_are_read(): void
    {
        $role = $this->schedule('event.guest_import');
        $this->sendWithAccount($role, ['account_name' => null, 'account_email' => null])->assertStatus(422);

        $this->postJson(route('event.guest_import.store', ['subdomain' => $role->subdomain]), [
            'name' => 'Jazz Night', 'starts_at' => Carbon::now()->addMonth()->format('Y-m-d H:i:s'), 'duration' => 2, 'website' => '',
            'create_account' => true, 'email' => 'old.page@gmail.com', 'password' => 'password123', 'terms' => true,
        ])->assertOk();
        $this->assertSame('Jazz Night', User::where('email', 'old.page@gmail.com')->sole()->name);
    }
}
