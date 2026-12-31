<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * An install with no mail server writes its mail to storage/logs/laravel.log, as the email guide
 * says, whatever LOG_LEVEL is.
 *
 * The log mailer writes at "debug" and .env.example ships LOG_LEVEL=warning, so nothing was written:
 * the only admin of such an install, with a forgotten password, had no way to the reset link.
 */
class MailLogTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = sys_get_temp_dir().'/mail-log-'.bin2hex(random_bytes(6)).'.log';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);

        parent::tearDown();
    }

    /** The install .env.example makes, writing to a file of the test's own. */
    private function installWithNoMailServer(): void
    {
        foreach (config('logging.channels') as $name => $channel) {
            if (($channel['path'] ?? null) === storage_path('logs/laravel.log')) {
                config(["logging.channels.{$name}.path" => $this->file]);
            }
        }

        config([
            'mail.default' => 'log',
            'logging.default' => 'stack',
            'logging.channels.stack.channels' => ['single'],
            'logging.channels.single.level' => 'warning',
        ]);
        foreach (['stack', 'single', 'mail'] as $channel) {
            Log::forgetChannel($channel);
        }
    }

    public function test_a_reset_link_is_in_the_log_and_works(): void
    {
        $this->installWithNoMailServer();
        $user = User::factory()->create(['email' => 'sam.owner@example.com']);

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();

        $log = is_file($this->file) ? file_get_contents($this->file) : '';
        $this->assertMatchesRegularExpression('~/update-password/([0-9a-f]{64})\?email=sam\.owner%40example\.com~', $log);
        preg_match('~/update-password/([0-9a-f]{64})~', $log, $link);
        $this->assertTrue(Password::tokenExists($user, $link[1]));

        // The address is masked, as in every other line of the file.
        $this->assertStringNotContainsString($user->email, $log);
        $this->assertStringContainsString('s***@example.com', $log);
    }

    public function test_the_app_own_lines_still_keep_to_the_level_that_was_set(): void
    {
        $this->installWithNoMailServer();

        Log::debug('a line for a developer');
        Log::warning('a line for the operator');

        $log = file_get_contents($this->file);
        $this->assertStringNotContainsString('a line for a developer', $log);
        $this->assertStringContainsString('a line for the operator', $log);
    }

    public function test_an_operator_may_name_another_channel(): void
    {
        $this->assertSame(['mail', 'mail', 'stderr'], array_map(function (?string $channel) {
            $before = $_SERVER['MAIL_LOG_CHANNEL'] ?? null;
            $_SERVER['MAIL_LOG_CHANNEL'] = $channel;
            try {
                return (require config_path('mail.php'))['mailers']['log']['channel'];
            } finally {
                if ($before === null) {
                    unset($_SERVER['MAIL_LOG_CHANNEL']);
                } else {
                    $_SERVER['MAIL_LOG_CHANNEL'] = $before;
                }
            }
        }, [null, '', 'stderr']));
    }
}
