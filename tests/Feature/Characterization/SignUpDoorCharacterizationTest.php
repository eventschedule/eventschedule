<?php

namespace Tests\Feature\Characterization;

use App\Http\Controllers\Auth\SetupWizardRename;
use App\Models\BlocklistEntry;
use App\Models\MarketingDailyStat;
use App\Models\User;
use App\Services\Accounts\Blocklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

require_once __DIR__.'/../../Support/SetupWizardRename.php';

/**
 * RegisteredUserController::store() up to the account, pinned before the method is shaped into
 * named steps (docs/REFACTOR_PLAN.md, lane 14l): the setup wizard's half (the database, the
 * migrations, the .env it writes and everything that stops it), who may sign up at all, what the
 * form is held to, and the emailed code. RegisteredUserStoreCharacterizationTest holds the rest.
 *
 * The wizard writes base_path('.env'), and on a developer's machine that file is real: these tests
 * run it on a folder of their own that stands in for the install (installFolder()), and the
 * commands it calls are only noted down.
 */
class SignUpDoorCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    private const ENV = <<<'ENV'
        APP_NAME=Kept
        APP_ENV=local
        APP_KEY=base64:kept
        APP_URL=
        REPORT_ERRORS=false
        DB_CONNECTION=mysql
        DB_HOST=127.0.0.1
        DB_PORT=3306
        DB_DATABASE=old
        DB_USERNAME=old
        DB_PASSWORD=
        MAIL_MAILER=kept

        ENV;

    private ?string $folder = null;

    private string $realFolder;

    /** The commands the wizard ran, each with the .env as it stood. */
    private array $commands = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->realFolder = $this->app->basePath();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->realFolder);
        SetupWizardRename::$busy = false;

        if ($this->folder) {
            foreach (scandir($this->folder) as $entry) {
                $path = $this->folder.'/'.$entry;
                if (in_array($entry, ['.', '..'], true)) {
                    continue;
                }
                // Links only, never what they point at.
                is_link($path) || is_file($path) ? unlink($path) : rmdir($path);
            }
            rmdir($this->folder);
        }

        parent::tearDown();
    }

    /** An install nobody has set up, in a folder of its own: this checkout, by links, and its own .env. */
    private function installFolder(?string $env = self::ENV): void
    {
        $this->folder = sys_get_temp_dir().'/setup-wizard-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
        foreach (scandir($this->realFolder) as $entry) {
            if (! in_array($entry, ['.', '..'], true) && ! str_starts_with($entry, '.env') && $entry !== '.git') {
                symlink($this->realFolder.'/'.$entry, $this->folder.'/'.$entry);
            }
        }
        if ($env !== null) {
            file_put_contents($this->folder.'/.env', $env);
        }

        // Before anything could be written to the real one.
        $this->app->setBasePath($this->folder);
        $this->assertSame($this->folder.'/.env', base_path('.env'));

        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.is_testing' => false, 'app.allow_registration' => false, 'app.url' => '']);
        $this->assertTrue(selfhost_needs_setup());
    }

    /** Note down the commands instead of running them. */
    private function watchCommands(?string $failing = null): void
    {
        Artisan::shouldReceive('call')->andReturnUsing(function (string $command, array $arguments = []) use ($failing) {
            $this->commands[] = [$command, $arguments, $this->env() === self::ENV ? 'before .env' : 'after .env'];

            if ($command === $failing) {
                throw new \RuntimeException($command.' failed');
            }

            return 0;
        });
    }

    private function env(): ?string
    {
        return is_file($this->folder.'/.env') ? file_get_contents($this->folder.'/.env') : null;
    }

    private function form(array $more = []): array
    {
        return $more + ['name' => 'Sam Signup', 'email' => 'sam.signup@gmail.com', 'password' => 'password-123', 'terms' => '1'];
    }

    /**
     * The wizard's form. What it names is what the open connection already has (the test's own, or
     * what was put in the config), so the wizard does not reconnect and end the test's transaction.
     */
    private function wizard(array $database = [], array $more = []): TestResponse
    {
        config(array_combine(array_map(fn ($key) => 'database.connections.mysql.'.$key, array_keys($database)), $database));
        $mysql = config('database.connections.mysql');

        return $this->from('http://localhost/sign_up')->post('http://localhost/sign_up', $this->form($more + [
            'database_host' => (string) $mysql['host'],
            'database_port' => (string) $mysql['port'],
            'database_name' => (string) $mysql['database'],
            'database_username' => (string) $mysql['username'],
            'database_password' => (string) $mysql['password'],
        ]));
    }

    private function assertNothingMade(): void
    {
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    // The setup wizard

    public function test_the_wizard_migrates_writes_the_env_and_makes_the_first_account(): void
    {
        $this->installFolder();
        $this->watchCommands();

        $this->wizard(['host' => 'db.example.org', 'port' => '3307', 'database' => 'shows', 'username' => 'sam', 'password' => 'secret'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('getting-started', absolute: false));

        $this->assertSame([
            ['migrate', ['--force' => true], 'before .env'],
            ['storage:link', ['--force' => true], 'after .env'],
        ], $this->commands);
        $this->assertSame(<<<'ENV'
            APP_NAME=Kept
            APP_ENV=production
            APP_KEY=base64:kept
            APP_URL="http://localhost"
            REPORT_ERRORS=false
            DB_CONNECTION=mysql
            DB_HOST="db.example.org"
            DB_PORT=3307
            DB_DATABASE="shows"
            DB_USERNAME="sam"
            DB_PASSWORD="secret"
            MAIL_MAILER=kept

            ENV, $this->env());
        $this->assertFileDoesNotExist($this->folder.'/.env.tmp');

        $this->assertAuthenticatedAs(User::sole());
        $this->assertTrue((bool) User::sole()->is_admin);
        $this->assertNull(User::sole()->terms_accepted_at);
    }

    public function test_the_wizard_turns_error_reports_on_when_asked(): void
    {
        $this->installFolder();
        $this->watchCommands();

        $this->wizard([], ['report_errors' => '1']);

        $this->assertStringContainsString("\nREPORT_ERRORS=true\n", $this->env());
    }

    public function test_a_value_cannot_write_a_line_of_its_own_into_the_env(): void
    {
        $this->installFolder();
        $this->watchCommands();

        $this->wizard([
            'host' => "db\nAPP_KEY=stolen", 'database' => "sh\r\nows", 'username' => 'sam"; X="', 'password' => 'a\\b"c$1\\1',
        ]);

        $lines = explode("\n", $this->env());
        $this->assertCount(count(explode("\n", self::ENV)), $lines);
        $this->assertContains('DB_HOST="dbAPP_KEY=stolen"', $lines);
        $this->assertContains('DB_DATABASE="shows"', $lines);
        $this->assertContains('DB_USERNAME="sam\\"; X=\\""', $lines);
        $this->assertContains('DB_PASSWORD="a\\\\b\\"c$1\\\\1"', $lines);
        $this->assertContains('APP_KEY=base64:kept', $lines);
    }

    public static function databaseFields(): array
    {
        return [['database_host'], ['database_port'], ['database_name'], ['database_username'], ['database_password']];
    }

    #[DataProvider('databaseFields')]
    public function test_the_wizard_wants_every_field(string $field): void
    {
        $this->installFolder();
        $this->watchCommands();

        $this->wizard([], [$field => ''])->assertSessionHasErrors([$field]);

        $this->assertSame([[], self::ENV], [$this->commands, $this->env()]);
        $this->assertNothingMade();
    }

    public function test_the_wizard_stops_before_migrating_when_there_is_no_env_to_write(): void
    {
        $this->installFolder(null);
        $this->watchCommands();

        $this->wizard()->assertRedirect('http://localhost/sign_up')->assertSessionHasErrors(['database_host' => __('messages.env_not_writable')]);

        $this->assertSame([], $this->commands);
        $this->assertSame('Sam Signup', session()->getOldInput('name'));
        $this->assertNothingMade();
    }

    public function test_the_wizard_migrates_the_database_it_was_given(): void
    {
        $this->installFolder();
        $before = config('database.connections.mysql');
        // Stopped there: what it was given is not a database.
        $this->watchCommands(failing: 'migrate');

        $this->wizard([], ['database_port' => '3399', 'database_name' => 'elsewhere']);
        $after = config('database.connections.mysql');
        config(['database.connections.mysql' => $before]);
        DB::purge('mysql');
        // Left as RefreshDatabase expects to find it, or the next test migrates from nothing.
        DB::beginTransaction();

        $this->assertSame(['migrate'], array_column($this->commands, 0));
        $this->assertSame(['3399', 'elsewhere'], [$after['port'], $after['database']]);
        $this->assertNothingMade();
    }

    public function test_the_wizard_writes_nothing_when_the_migrations_fail(): void
    {
        $this->installFolder();
        $this->watchCommands(failing: 'migrate');

        $this->wizard()->assertRedirect('http://localhost/sign_up')->assertSessionHasErrors(['database_host' => __('messages.setup_migration_failed')]);

        $this->assertSame(['migrate'], array_column($this->commands, 0));
        $this->assertSame(self::ENV, $this->env());
        $this->assertSame('Sam Signup', session()->getOldInput('name'));
        $this->assertNothingMade();
    }

    public function test_the_wizard_stops_when_the_env_cannot_be_written(): void
    {
        $this->installFolder();
        $this->watchCommands();
        mkdir($this->folder.'/.env.tmp');

        $this->wizard()->assertRedirect('http://localhost/sign_up')->assertSessionHasErrors(['database_host' => __('messages.env_not_writable')]);

        $this->assertSame(['migrate'], array_column($this->commands, 0));
        $this->assertSame(self::ENV, $this->env());
        $this->assertSame('Sam Signup', session()->getOldInput('name'));
        $this->assertNothingMade();
    }

    /**
     * A .env mounted into a container by itself cannot be replaced, only written to. The step that
     * writes to it was never reached: rename()'s warning is an exception here, so the wizard said the
     * settings cannot be saved, and left a second copy of them, the database password among them.
     */
    public function test_the_wizard_writes_to_an_env_that_cannot_be_replaced(): void
    {
        $this->installFolder();
        $this->watchCommands();
        SetupWizardRename::$busy = true;

        $this->wizard()->assertSessionHasNoErrors();

        $this->assertStringContainsString('APP_ENV=production', $this->env());
        $this->assertFileDoesNotExist($this->folder.'/.env.tmp');
        $this->assertAuthenticatedAs(User::sole());
    }

    public function test_the_wizard_goes_on_when_the_pictures_folder_cannot_be_linked(): void
    {
        $this->installFolder();
        $this->watchCommands(failing: 'storage:link');

        $this->wizard()->assertSessionHasNoErrors();

        $this->assertStringContainsString('APP_ENV=production', $this->env());
        $this->assertAuthenticatedAs(User::sole());
    }

    public function test_the_wizard_still_holds_the_form_to_its_rules(): void
    {
        $this->installFolder();
        $this->watchCommands();

        $this->wizard([], ['password' => 'short'])->assertSessionHasErrors(['password']);

        // After the install is configured: the next try starts from there.
        $this->assertStringContainsString('APP_ENV=production', $this->env());
        $this->assertNothingMade();
    }

    public function test_a_bot_does_not_reach_the_wizard(): void
    {
        $this->installFolder();
        $this->watchCommands();

        $this->wizard([], ['website' => 'https://spam.test'])->assertSessionHasErrors(['email' => __('messages.invalid_request')]);

        $this->assertSame([[], self::ENV], [$this->commands, $this->env()]);
        $this->assertNothingMade();
    }

    public function test_an_install_that_is_set_up_is_not_set_up_again(): void
    {
        $this->installFolder();
        config(['app.hosted' => true]);
        config(['app.is_testing' => true]);
        $this->watchCommands();

        $this->wizard()->assertSessionHasNoErrors();

        $this->assertSame([[], self::ENV], [$this->commands, $this->env()]);
        $this->assertAuthenticatedAs(User::sole());
    }

    // Who may sign up

    public static function doors(): array
    {
        return [
            'selfhost, closed' => [false, false, true, false],
            'selfhost, closed, nobody yet' => [false, false, false, true],
            'selfhost, open' => [true, false, true, true],
            'the test suite' => [false, true, true, true],
        ];
    }

    #[DataProvider('doors')]
    public function test_who_may_sign_up(bool $open, bool $testing, bool $somebody, bool $made): void
    {
        if ($somebody) {
            User::factory()->create();
        }
        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.allow_registration' => $open, 'app.is_testing' => $testing]);
        config(['app.url' => config('app.url') ?: 'http://localhost']);

        $response = $this->post(route('sign_up'), $this->form());
        $this->assertSame($made, User::where('email', 'sam.signup@gmail.com')->exists());

        if (! $made) {
            $response->assertRedirect(route('login'))->assertSessionHasNoErrors();
            $this->postJson(route('sign_up'), $this->form())->assertOk()->assertExactJson(['redirect' => route('login')]);
            // Before anything about the form is checked.
            $this->post(route('sign_up'), [])->assertRedirect(route('login'))->assertSessionHasNoErrors();
            $this->assertGuest();
        }
    }

    // What the form is held to

    private function hosted(bool $hosted = true): void
    {
        config(['app.hosted' => $hosted, 'app.is_nexus' => $hosted, 'app.is_testing' => true]);
    }

    public static function badFields(): array
    {
        return [
            'no name' => ['name', ''],
            'a long name' => ['name', str_repeat('n', 256)],
            'a list for a name' => ['name', ['x']],
            'no email' => ['email', ''],
            'not an email' => ['email', 'sam'],
            'a long email' => ['email', str_repeat('e', 250).'@gmail.com'],
            'no password' => ['password', ''],
            'a short password' => ['password', 'seven77'],
            'a list for a password' => ['password', ['password-123']],
            'a long language' => ['language_code', 'pt-PT-x'],
            'a long token' => ['sms_token', str_repeat('t', 61)],
        ];
    }

    #[DataProvider('badFields')]
    public function test_a_field_that_is_not_right_is_refused(string $field, mixed $value): void
    {
        $this->hosted();

        $this->post(route('sign_up'), $this->form([$field => $value]))->assertSessionHasErrors([$field]);
        $this->postJson(route('sign_up'), $this->form([$field => $value]))->assertStatus(422)->assertJsonValidationErrors([$field]);

        $this->assertNothingMade();
    }

    public function test_the_limits_themselves_are_allowed(): void
    {
        $this->hosted();

        $this->post(route('sign_up'), $this->form([
            'name' => str_repeat('n', 255), 'password' => 'eight888', 'language_code' => 'pt-PT', 'sms_token' => str_repeat('t', 60),
        ]))->assertSessionHasNoErrors();

        $this->assertSame('pt-PT', User::sole()->language_code);
    }

    public function test_the_terms_are_accepted_on_hosted_only(): void
    {
        $this->hosted();
        $this->post(route('sign_up'), $this->form(['terms' => '']))->assertSessionHasErrors(['terms' => __('messages.terms_must_be_accepted')]);
        $this->post(route('sign_up'), array_diff_key($this->form(), ['terms' => 1]))->assertSessionHasErrors(['terms']);
        $this->assertNothingMade();

        $this->hosted(false);
        $this->post(route('sign_up'), array_diff_key($this->form(), ['terms' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(1, User::count());
    }

    public function test_a_made_up_address_is_refused_on_hosted_only(): void
    {
        $this->hosted();
        $this->post(route('sign_up'), $this->form(['email' => 'sam@example.com']))->assertSessionHasErrors(['email']);
        $this->assertNothingMade();

        $this->hosted(false);
        $this->post(route('sign_up'), $this->form(['email' => 'sam@example.com']))->assertSessionHasNoErrors();
        $this->assertSame(1, User::count());
    }

    public static function installs(): array
    {
        return ['hosted' => [true], 'selfhost' => [false]];
    }

    #[DataProvider('installs')]
    public function test_the_operators_list_is_asked(bool $hosted): void
    {
        $this->hosted($hosted);
        Blocklist::add(Blocklist::EMAIL, 'sam.signup@gmail.com');

        $this->post(route('sign_up'), $this->form())->assertSessionHasErrors(['email' => __('messages.signup_refused_email')]);

        $this->assertSame(1, (int) BlocklistEntry::value('refused_count'));
        $this->assertNothingMade();
    }

    public function test_the_captcha_is_asked(): void
    {
        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.allow_registration' => true, 'app.is_testing' => false]);
        config(['app.url' => config('app.url') ?: 'http://localhost']);
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']);
        Http::fake(['*' => Http::response(['success' => false])]);

        $this->post(route('sign_up'), $this->form())->assertSessionHasErrors(['cf-turnstile-response']);

        $this->assertNothingMade();
    }

    // The emailed code

    private function postCode(?string $code, array $more = [], array $headers = []): TestResponse
    {
        config(['app.hosted' => true, 'app.is_testing' => false]);

        return $this->postJson(app_url('/sign_up'), $this->form($more + ($code === null ? [] : ['verification_code' => $code])), $headers + [
            'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120 Safari/537.36',
            'Accept-Language' => 'en-GB,en;q=0.9',
        ]);
    }

    private function stat(string $column): int
    {
        return (int) MarketingDailyStat::sum($column);
    }

    public function test_hosted_wants_a_code_of_six_figures(): void
    {
        foreach ([null, '', '12345', '1234567'] as $code) {
            $this->postCode($code)->assertStatus(422)->assertJsonValidationErrors(['verification_code']);
        }

        $this->assertNothingMade();
        $this->assertSame(0, $this->stat('signup_code_invalid'), 'nobody was asked whether it was right');
    }

    public function test_the_code_is_checked_after_the_form_and_lives_until_then(): void
    {
        Cache::put('signup_code_email_654321', 'sam.signup@gmail.com', 600);

        $this->postCode('654321', ['password' => 'short'])->assertStatus(422)->assertJsonMissingValidationErrors(['verification_code']);
        $this->assertTrue(Cache::has('signup_code_email_654321'));

        $this->postCode('654321')->assertOk()->assertExactJson(['redirect' => route('getting-started', absolute: false)]);
        $this->assertFalse(Cache::has('signup_code_email_654321'), 'a code is used once');
        $this->assertSame([1, 0], [$this->stat('signup_code_verified'), $this->stat('signup_code_invalid')]);
    }

    public function test_the_codes_address_is_compared_whatever_its_case(): void
    {
        Cache::put('signup_code_email_654321', 'Sam.Signup@Gmail.com', 600);

        $this->postCode('654321', ['email' => 'SAM.signup@gmail.com'])->assertOk();

        $this->assertSame('sam.signup@gmail.com', User::sole()->email);
    }

    public function test_somebody_elses_code_is_refused_left_to_them_and_counted(): void
    {
        Cache::put('signup_code_email_654321', 'somebody.else@gmail.com', 600);

        $this->postCode('654321')->assertStatus(422)->assertJsonValidationErrors(['verification_code' => __('messages.code_invalid')]);

        $this->assertNothingMade();
        $this->assertTrue(Cache::has('signup_code_email_654321'));
        $this->assertSame([0, 1], [$this->stat('signup_code_verified'), $this->stat('signup_code_invalid')]);
    }

    public function test_a_code_nobody_was_sent_is_refused_and_the_right_one_then_counts_too(): void
    {
        Cache::put('signup_code_email_654321', 'sam.signup@gmail.com', 600);

        $this->postCode('111111')->assertStatus(422)->assertJsonValidationErrors(['verification_code' => __('messages.code_invalid')]);
        $this->assertNothingMade();

        $this->postCode('654321')->assertOk();
        $this->assertSame([1, 1], [$this->stat('signup_code_verified'), $this->stat('signup_code_invalid')], 'one visitor, on both sides');
    }

    public static function notPeople(): array
    {
        return ['a bot' => [['User-Agent' => 'Googlebot/2.1 (+http://www.google.com/bot.html)']], 'a probe' => [['Accept-Language' => '']]];
    }

    #[DataProvider('notPeople')]
    public function test_what_is_not_a_person_signs_up_and_is_not_counted(array $headers): void
    {
        Cache::put('signup_code_email_654321', 'sam.signup@gmail.com', 600);

        $this->postCode('654321', [], $headers)->assertOk();

        $this->assertSame(0, $this->stat('signup_code_verified'));
    }

    public function test_two_accounts_of_one_visitor_are_counted_once(): void
    {
        Cache::put('signup_code_email_654321', 'sam.signup@gmail.com', 600);
        Cache::put('signup_code_email_765432', 'second.signup@gmail.com', 600);

        $this->postCode('654321')->assertOk();
        auth()->logout();
        $this->postCode('765432', ['email' => 'second.signup@gmail.com'])->assertOk();

        $this->assertSame(2, User::count());
        $this->assertSame(1, $this->stat('signup_code_verified'));
    }

    public function test_the_test_suite_and_selfhost_want_no_code(): void
    {
        $this->hosted();
        $this->post(route('sign_up'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('getting-started', absolute: false));
        auth()->logout();

        $this->hosted(false);
        $this->post(route('sign_up'), $this->form(['email' => 'second.signup@gmail.com']))->assertSessionHasNoErrors();

        $this->assertSame(2, User::count());
    }
}
