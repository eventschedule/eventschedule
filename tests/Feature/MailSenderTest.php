<?php

namespace Tests\Feature;

use App\Models\User;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\TestCase;

/**
 * Who the install's mail is from when .env does not say (config/mail.php, App\Support\MailSender).
 */
class MailSenderTest extends TestCase
{
    use ForcesEnvironment;
    use RefreshDatabase;

    private function senderWith(array $env): array
    {
        foreach ($env as $key => $value) {
            $this->forceEnv($key, $value);
        }

        return (require config_path('mail.php'))['from'];
    }

    public function test_a_mail_server_and_no_from_address_still_sends_a_reset_link(): void
    {
        config(['mail.from' => $this->senderWith([
            'MAIL_FROM_ADDRESS' => '', 'MAIL_FROM_NAME' => '', 'MAIL_USERNAME' => '', 'APP_URL' => 'https://events.example.org',
        ])]);
        Mail::purge('array');
        $user = User::factory()->create();

        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect()->assertSessionHasNoErrors();

        $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame('"Event Schedule" <hello@events.example.org>', $sent[0]->getOriginalMessage()->getFrom()[0]->toString());
    }

    public static function addresses(): array
    {
        return [
            'what .env says' => ['tickets@example.org', 'mailer@example.net', 'https://events.example.org', 'tickets@example.org'],
            'the mail account' => ['', 'mailer@example.net', 'https://events.example.org', 'mailer@example.net'],
            'a user name that is no address' => ['', 'apikey', 'https://www.example.org/events', 'hello@example.org'],
            'an install on this machine' => ['', '', 'http://localhost:8080', 'hello@example.com'],
            'an install at a bare address' => ['', '', 'http://192.168.1.20:8080', 'hello@example.com'],
            'no address yet' => ['', '', '', 'hello@example.com'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_the_address(string $address, string $username, string $appUrl, string $expected): void
    {
        $this->assertSame($expected, $this->senderWith([
            'MAIL_FROM_ADDRESS' => $address, 'MAIL_USERNAME' => $username, 'APP_URL' => $appUrl,
        ])['address']);
    }

    public static function names(): array
    {
        return [['', 'Event Schedule'], ['Laravel', 'Event Schedule'], ['Example', 'Event Schedule'], ['The Blue Room', 'The Blue Room']];
    }

    #[DataProvider('names')]
    public function test_the_name(string $name, string $expected): void
    {
        $this->assertSame($expected, $this->senderWith(['MAIL_FROM_NAME' => $name])['name']);
    }

    /** The name a new install really gets: MAIL_FROM_NAME there is "${APP_NAME}". */
    public function test_a_new_install_sends_as_event_schedule(): void
    {
        $shipped = Dotenv::parse(file_get_contents(base_path('.env.example')));

        $this->assertSame('Event Schedule', $this->senderWith(['MAIL_FROM_NAME' => $shipped['MAIL_FROM_NAME']])['name']);
    }
}
