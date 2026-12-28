<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SignupVerificationCode;
use App\Services\Accounts\SignupCodes;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An emailed sign-up code can be tried five times an address, whichever door it is typed at: the
 * sign-up page's check, the sign-up itself, the submit page and the booking form.
 *
 * The check stopped at five while the three doors that make the account asked for nothing, so they
 * were the way around it. And they took the code away before they compared its address: a wrong
 * guess that happened to be somebody else's code spent theirs.
 */
class SignupCodeGuessingTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const EMAIL = 'nora.newcomer@gmail.com';

    private const RIGHT = '654321';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Notification::fake();
        config(['app.hosted' => true, 'app.is_testing' => false]);
        // As sendVerificationCode() keeps it, written out: a code mailed before a deploy is tried after it.
        Cache::put('signup_code_email_654321', self::EMAIL, 600);
    }

    /** @return array<string, array{0: string}> the doors that make an account of a code */
    public static function doors(): array
    {
        return ['sign-up' => ['sign_up'], 'the submit page' => ['submit'], 'the booking form' => ['booking']];
    }

    private function type(string $door, string $code, string $email = self::EMAIL): TestResponse
    {
        // The routes' own limits are per visitor, and an attacker has more than one address.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.'.random_int(1, 250)]);

        return match ($door) {
            'check' => $this->postJson(app_url('/sign_up/check-code'), ['email' => $email, 'verification_code' => $code]),
            'sign_up' => $this->postJson(app_url('/sign_up'), ['name' => 'Nora Newcomer', 'email' => $email, 'password' => 'password-123', 'terms' => '1', 'verification_code' => $code]),
            'submit' => $this->postJson(route('event.guest_import.store', ['subdomain' => $this->curator(['require_account' => true])]), [
                'name' => 'Jazz Night', 'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00', 'duration' => 2, 'ticket_currency_code' => 'USD', 'custom_field_values' => [],
                'account_mode' => 'register', 'account_name' => 'Nora Newcomer', 'account_email' => $email, 'account_password' => 'password-123', 'terms' => true,
                'website' => '', 'venue_name' => 'The Blue Room', 'venue_city' => 'Springfield', 'venue_country_code' => 'us', 'verification_code' => $code,
            ]),
            'booking' => $this->postJson(route('event.booking_request.store', ['subdomain' => $this->curator(['event_request_form' => 'booking', 'require_account' => false])]), [
                'contact_name' => 'Nora Newcomer', 'contact_email' => $email, 'event_name' => 'Late Night Set', 'date' => '2030-05-10', 'start_time' => '20:00',
                'create_account' => '1', 'password' => 'password-123', 'terms' => 'on', 'verification_code' => $code,
            ]),
        };
    }

    private function curator(array $attributes): string
    {
        return $this->createCurator($this->createOwner(), $attributes + ['accept_requests' => true, 'require_approval' => true, 'country_code' => 'us', 'timezone' => 'Europe/Paris'])->subdomain;
    }

    private function assertRefused(TestResponse $answer, string $message): void
    {
        $answer->assertStatus(422)->assertJsonValidationErrors(['verification_code' => __($message)]);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);
    }

    #[DataProvider('doors')]
    public function test_five_wrong_codes_and_the_right_one_is_refused_until_a_new_one_is_sent(string $door): void
    {
        foreach (['111111', '222222', '333333', '444444', '555555'] as $wrong) {
            $this->assertRefused($this->type($door, $wrong), 'messages.code_invalid');
        }

        $this->assertRefused($this->type($door, self::RIGHT), 'messages.code_invalid_request_new');
        $this->type('check', self::RIGHT)->assertOk()->assertJson(['valid' => false, 'expired' => true]);
        $this->assertTrue(Cache::has('signup_code_email_654321'), 'refused, not spent');

        $this->postJson(route('sign_up.send_code'), ['email' => 'Nora.Newcomer@gmail.com'])->assertOk();
        $sent = null;
        Notification::assertSentTo(new AnonymousNotifiable, SignupVerificationCode::class, function ($mail) use (&$sent) {
            $sent = (fn () => $this->code)->call($mail);

            return true;
        });

        $this->type($door, $sent)->assertOk();
        $this->assertAuthenticatedAs(User::where('email', self::EMAIL)->sole());
    }

    public function test_the_doors_share_the_five(): void
    {
        $this->type('check', '111111')->assertJson(['valid' => false])->assertJsonMissingPath('expired');
        $this->assertRefused($this->type('sign_up', '222222'), 'messages.code_invalid');
        $this->assertRefused($this->type('submit', '333333'), 'messages.code_invalid');
        $this->assertRefused($this->type('booking', '444444'), 'messages.code_invalid');
        $this->assertSame(4, (int) Cache::get('signup_code_checks_'.self::EMAIL), 'kept where it always was');
        $this->type('check', '555555')->assertJson(['valid' => false])->assertJsonMissingPath('expired');

        foreach (['sign_up', 'submit', 'booking'] as $door) {
            $this->assertRefused($this->type($door, self::RIGHT), 'messages.code_invalid_request_new');
        }
    }

    #[DataProvider('doors')]
    public function test_the_fifth_try_may_be_the_right_one(string $door): void
    {
        foreach (['111111', '222222', '333333', '444444'] as $wrong) {
            $this->type('check', $wrong)->assertJson(['valid' => false]);
        }

        // The page checks a right code before it is sent, and may check it again: neither is a wrong try.
        $this->type('check', self::RIGHT)->assertJson(['valid' => true]);
        $this->type('check', self::RIGHT)->assertJson(['valid' => true]);

        $this->type($door, self::RIGHT)->assertOk();
        $this->assertFalse(Cache::has('signup_code_email_654321'), 'used once');
    }

    public function test_the_tries_are_the_addresss_own_and_last_as_long_as_a_code_does(): void
    {
        foreach (['111111', '222222', '333333', '444444', '555555', '666666'] as $wrong) {
            $this->type('sign_up', $wrong, 'NORA.newcomer@gmail.com')->assertStatus(422);
        }

        Cache::put('signup_code_email_777777', 'second.person@gmail.com', 600);
        $this->type('sign_up', '777777', 'second.person@gmail.com')->assertOk();
        auth()->logout();

        $this->travel(9)->minutes();
        $this->assertRefused($this->type('sign_up', self::RIGHT), 'messages.code_invalid_request_new');
        $this->travel(2)->minutes();
        Cache::put('signup_code_email_654321', self::EMAIL, 600);
        $this->type('sign_up', self::RIGHT)->assertOk();
    }

    #[DataProvider('doors')]
    public function test_somebody_elses_code_is_refused_and_stays_theirs(string $door): void
    {
        Cache::put('signup_code_email_888888', 'second.person@gmail.com', 600);

        $this->assertRefused($this->type($door, '888888'), 'messages.code_invalid');

        $this->type($door, '888888', 'second.person@gmail.com')->assertOk();
        $this->assertAuthenticatedAs(User::where('email', 'second.person@gmail.com')->sole());
    }

    /** Whatever a door does with the address, and however many are sent at once: the count is written before the code is read. */
    public function test_a_try_is_counted_before_it_is_compared_and_whatever_the_case(): void
    {
        $codes = new SignupCodes;
        $seen = null;
        Event::listen(function (CacheHit|CacheMissed $event) use (&$seen) {
            if ($event->key === 'signup_code_email_111111') {
                $seen = (int) Cache::get('signup_code_checks_'.self::EMAIL);
            }
        });

        $this->assertSame('wrong', $codes->refusal('Nora.Newcomer@Gmail.com', '111111'));
        $this->assertSame(1, $seen);
        $this->assertNull($codes->refusal('Nora.Newcomer@Gmail.com', self::RIGHT));
        $this->assertSame(1, (int) Cache::get('signup_code_checks_'.self::EMAIL), 'a right code is no try');
    }

    /** The API keeps its code under the address, and takes it away at the first guess, right or wrong. */
    public function test_the_api_gives_one_try_a_code(): void
    {
        $post = fn (string $code) => $this->postJson('/api/register', ['name' => 'Nora Newcomer', 'email' => self::EMAIL, 'password' => 'password-123', 'verification_code' => $code]);

        Cache::put('api_signup_code_for_'.self::EMAIL, '123456', 600);
        $post('111111')->assertStatus(422)->assertJsonPath('errors.verification_code.0', 'Invalid or expired verification code');
        $post('123456')->assertStatus(422)->assertJsonPath('errors.verification_code.0', 'Invalid or expired verification code');
        $post(self::RIGHT)->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => self::EMAIL]);

        Cache::put('api_signup_code_for_'.self::EMAIL, '123456', 600);
        $post('123456')->assertStatus(201);
    }
}
