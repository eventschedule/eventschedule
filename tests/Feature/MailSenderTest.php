<?php

namespace Tests\Feature;

use Dotenv\Dotenv;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\TestCase;

/**
 * Who the install's mail is from when .env does not say (config/mail.php, App\Support\MailSender).
 */
class MailSenderTest extends TestCase
{
    use ForcesEnvironment;

    private function senderWith(array $env): array
    {
        foreach ($env as $key => $value) {
            $this->forceEnv($key, $value);
        }

        return (require config_path('mail.php'))['from'];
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
