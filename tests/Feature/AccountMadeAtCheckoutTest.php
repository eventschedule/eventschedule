<?php

namespace Tests\Feature;

use App\Actions\Accounts\OpenBuyersAccount;
use App\Models\Sale;
use App\Models\User;
use App\Services\Accounts\Blocklist;
use App\Services\Accounts\SignupArrival;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * "Create an account" beside a ticket or a registration makes an account a person can sign in to,
 * so it is refused for what the sign-up page refuses: the operator's list (/admin/blocked) and
 * the throwaway mail services. Buying or registering WITHOUT an account asks neither.
 */
class AccountMadeAtCheckoutTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const NETWORK = '203.0.113.77';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['app.hosted' => true]);

        Blocklist::add(Blocklist::DOMAIN, 'cheap-pills.test');
        Blocklist::add(Blocklist::IP, '203.0.113.0/24');
    }

    /** @return array{0: string, 1: array<string, mixed>, 2: int} the address, what is posted, the event's id */
    private function door(string $door): array
    {
        $role = $this->createRole($this->createOwner(), 'venue');
        $event = $this->createEvent($role, ['creator_role_id' => $role->id] + ($door === 'checkout' ? ['tickets_enabled' => true] : ['rsvp_enabled' => true]));
        $post = ['name' => 'A Fan', 'event_id' => UrlUtils::encodeId($event->id), 'event_date' => $event->saleEventDateFromStartsAt()];

        if ($door === 'checkout') {
            $post['tickets'] = [UrlUtils::encodeId($this->createTicket($event, ['quantity' => 20, 'price' => 0])->id) => 1];
        }

        return [route('event.'.$door, ['subdomain' => $role->subdomain]), $post, $event->id];
    }

    private const ACCOUNT = ['create_account' => '1', 'password' => 'correct-horse-battery', 'terms' => '1'];

    /** @return array<string, array{0: string}> */
    public static function doors(): array
    {
        return ['a ticket' => ['checkout'], 'a registration' => ['rsvp']];
    }

    #[DataProvider('doors')]
    public function test_an_account_is_refused_for_what_the_sign_up_page_refuses(string $door): void
    {
        [$url, $post, $eventId] = $this->door($door);

        foreach ([
            ['next@cheap-pills.test', '198.51.100.7', 'messages.signup_refused_email'],
            ['honest@eventschedule-test.org', self::NETWORK, 'messages.signup_refused_address'],
            // A throwaway service the shorter list checkout read until 2026-12 did not have.
            ['someone@anonmart.com', '198.51.100.7', 'messages.email_not_permanent'],
        ] as [$email, $ip, $sentence]) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->post($url, ['email' => $email] + self::ACCOUNT + $post)
                ->assertSessionHasErrors(['email' => __($sentence)]);

            $this->assertDatabaseMissing('users', ['email' => $email]);
        }

        $this->assertSame(0, Sale::where('event_id', $eventId)->count(), 'and nothing was sold under it');
        $this->assertGuest();
    }

    #[DataProvider('doors')]
    public function test_anybody_else_gets_the_account_and_the_place(string $door): void
    {
        [$url, $post, $eventId] = $this->door($door);
        $this->freezeSecond();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post($url, ['email' => 'fan@xmail.com'] + self::ACCOUNT + $post)
            ->assertSessionHasNoErrors();

        // When they accepted the Terms, where they were, and a password that signs them in.
        $user = User::where('email', 'fan@xmail.com')->sole();
        $this->assertSame([(string) now(), '198.51.100.7'], [(string) $user->terms_accepted_at, $user->signup_ip]);
        $this->assertTrue(Hash::check('correct-horse-battery', $user->password));
        $this->assertFalse(Hash::check('another-password', $user->password));
        $this->assertSame(1, Sale::where('event_id', $eventId)->count());
    }

    /** Both doors refuse the form without its Terms ticked; an account opened any other way says nobody accepted them. */
    #[DataProvider('doors')]
    public function test_no_consent_is_written_down_that_nobody_gave(string $door): void
    {
        [$url, $post, $eventId] = $this->door($door);

        $this->post($url, ['email' => 'fan@xmail.com', 'terms' => ''] + self::ACCOUNT + $post)->assertSessionHasErrors(['terms']);
        $this->assertDatabaseMissing('users', ['email' => 'fan@xmail.com']);
        $this->assertSame(0, Sale::where('event_id', $eventId)->count());

        $user = app(OpenBuyersAccount::class)->handle('A Fan', 'fan@xmail.com', 'correct-horse-battery', $this->createOwner()->fresh(), new SignupArrival, '198.51.100.7', false);
        $this->assertNull($user->fresh()->terms_accepted_at);
    }

    #[DataProvider('doors')]
    public function test_a_place_without_an_account_asks_neither_list(string $door): void
    {
        [$url, $post, $eventId] = $this->door($door);

        $this->withServerVariables(['REMOTE_ADDR' => self::NETWORK])
            ->post($url, ['email' => 'next@cheap-pills.test'] + $post)
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Sale::where('event_id', $eventId)->count());
        $this->assertDatabaseMissing('users', ['email' => 'next@cheap-pills.test']);
    }
}
