<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Providers\InstallMailServiceProvider;
use App\Services\Install\YourSite;
use App\Services\Mail\InstallMail;
use App\Services\Mail\InstallMailProblem;
use App\Services\Mail\InstallMailProviders;
use App\Services\Mail\InstallMailSettings;
use App\View\Admin\EmailPage;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Support\FakeSmtpServer;
use Tests\TestCase;

/**
 * A selfhost install's email, set up on /admin/email (App\Services\Mail\InstallMailSettings): kept only
 * once its mail server has accepted a test, in force in every process, behind what .env says, and with
 * its password nowhere but encrypted in its Setting. The mail servers here are real ones, on
 * 127.0.0.1 (tests/Support/fake-smtp-server.php).
 */
class InstallMailSettingsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const SECRET = 'hush-hush-9';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.is_testing' => false]);
        $this->envSays('log');
        $this->boot();

        $this->admin = $this->createOwner(true);
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp]);
    }

    /** .env with this mailer, as a boot reads it. */
    private function envSays(string $mailer): void
    {
        $from = ['address' => 'env@example.test', 'name' => 'From env'];
        config(['mail.default' => $mailer, 'mail.from' => $from, 'mail.configured' => ['default' => $mailer, 'from' => $from]]);
    }

    private function boot(): void
    {
        (new InstallMailServiceProvider($this->app))->boot();
    }

    /** What another process finds: config as .env has it, and then its own boot. */
    private function anotherProcess(string $mailer = 'log'): void
    {
        config(['mail.mailers' => array_diff_key(config('mail.mailers'), ['site' => 1])]);
        Mail::purge('site');
        $this->envSays($mailer);
        $this->boot();
    }

    /** @return array<string, mixed> */
    private function form(FakeSmtpServer $server, array $over = []): array
    {
        return $over + [
            'provider' => 'other', 'host' => '127.0.0.1', 'port' => $server->port, 'encryption' => 'none',
            'username' => 'sam', 'password' => self::SECRET, 'from_address' => 'hello@harbor.test', 'from_name' => 'Harbor Lane',
        ];
    }

    private function send(array $form): TestResponse
    {
        return $this->actingAs($this->admin)->followingRedirects()->post(route('admin.email.save'), $form);
    }

    private function setUpMail(): FakeSmtpServer
    {
        $server = new FakeSmtpServer('accept');
        $this->send($this->form($server))->assertOk();
        $this->assertSame('page', InstallMailSettings::source());

        return $server;
    }

    public function test_what_the_mail_server_accepted_is_kept_and_used(): void
    {
        $this->actingAs($this->admin)->get(route('admin.email'))->assertOk()
            ->assertSee(__('messages.site_email_lead'))->assertDontSee(__('messages.site_email_now'));
        $this->assertFalse(InstallMail::sends());

        $server = new FakeSmtpServer('accept');
        $this->send($this->form($server))->assertOk()
            ->assertSee(__('messages.site_email_done', ['server' => '127.0.0.1', 'email' => $this->admin->email]))
            ->assertSee(__('messages.site_email_now'))
            ->assertDontSee(self::SECRET);

        $heard = $server->heard();
        $this->assertStringContainsString('AUTH PLAIN '.base64_encode("sam\0sam\0".self::SECRET), $heard);
        $this->assertStringContainsString('MAIL FROM:<hello@harbor.test>', $heard);
        $this->assertStringContainsString('RCPT TO:<'.$this->admin->email.'>', $heard);

        // The process that saved it, and every other one.
        $this->anotherProcess();
        $this->assertSame(['site', 'hello@harbor.test', 'Harbor Lane'], [config('mail.default'), config('mail.from.address'), config('mail.from.name')]);
        $this->assertTrue(InstallMail::sends());

        Mail::raw('A ticket', fn ($message) => $message->to('lee@example.test')->subject('Ticket'));
        $this->assertStringContainsString('RCPT TO:<lee@example.test>', $server->heard().$this->closing($server));
    }

    /** The connection is closed with the mailer, which is when the server writes down what it heard. */
    private function closing(FakeSmtpServer $server): string
    {
        Mail::purge('site');
        gc_collect_cycles();
        usleep(300000);

        return $server->heard();
    }

    public function test_the_password_is_nowhere_but_encrypted_in_its_setting(): void
    {
        $this->setUpMail();
        $this->anotherProcess();

        $stored = (string) Setting::get('install_mail');
        $this->assertStringNotContainsString(self::SECRET, $stored);
        $this->assertSame(self::SECRET, Crypt::decryptString(json_decode($stored, true)['password']));

        // Not in config(), which `config:cache` writes to a file as it stands.
        $this->assertStringNotContainsString(self::SECRET, serialize(config()->all()));

        $log = AuditLog::where('action', 'admin.settings_update')->get()->toJson();
        $this->assertStringContainsString('127.0.0.1', $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
        $this->assertStringNotContainsString(json_encode(json_decode($stored, true)['password']), $log);

        $this->actingAs($this->admin)->get(route('admin.email'))->assertOk()->assertDontSee(self::SECRET)
            ->assertSee(__('messages.site_email_password_kept'));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function refusals(): array
    {
        return [
            'the password' => ['bad-password', InstallMailProblem::SIGN_IN],
            'the sender' => ['bad-sender', InstallMailProblem::SENDER],
            'the recipient' => ['bad-recipient', InstallMailProblem::RECIPIENT],
            'the message' => ['refuses-mail', InstallMailProblem::SENDER],
            'for now' => ['busy', InstallMailProblem::LATER],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_refusal_is_said_in_words_and_keeps_nothing(string $mode, string $problem): void
    {
        $server = new FakeSmtpServer($mode);

        $this->send($this->form($server))->assertOk()
            ->assertSee(__('messages.site_email_failed'))
            ->assertSee(e(EmailPage::problem($problem, ['server' => '127.0.0.1', 'port' => $server->port, 'from' => 'hello@harbor.test', 'email' => $this->admin->email])), false)
            ->assertSee('value="hello@harbor.test"', false)
            ->assertDontSee(self::SECRET)->assertDontSee('secret-words-of-the-server')->assertDontSee('Expected response code');

        $this->assertNull(Setting::get('install_mail'));
        $this->assertSame(0, AuditLog::where('action', 'admin.settings_update')->count());
        $this->assertFalse(InstallMail::sends());
    }

    public function test_a_change_that_fails_leaves_the_old_one_in_use(): void
    {
        $this->setUpMail();
        $before = Setting::get('install_mail');

        $this->send($this->form(new FakeSmtpServer('bad-password')))->assertOk()->assertSee(__('messages.site_email_failed'));

        $this->assertSame($before, Setting::get('install_mail'));
        $this->assertTrue(InstallMail::sends());
    }

    public function test_a_server_that_cannot_be_reached(): void
    {
        $server = new FakeSmtpServer('accept');
        $server->stop();

        $this->send($this->form($server))->assertOk()
            ->assertSee(__('messages.site_email_problem_refused', ['server' => '127.0.0.1', 'port' => $server->port]));
    }

    public function test_the_saved_password_is_sent_only_where_it_was_typed_for(): void
    {
        $server = $this->setUpMail();
        $elsewhere = new FakeSmtpServer('accept');

        foreach ([['port' => $elsewhere->port], ['host' => 'localhost'], ['username' => 'lee'], ['encryption' => 'tls']] as $moved) {
            $this->send($this->form($server, ['password' => ''] + $moved))->assertOk()
                ->assertSee(__('messages.site_email_password_again', ['server' => '127.0.0.1']));
        }
        $this->assertSame('127.0.0.1', InstallMailSettings::saved()['host']);

        // Who it is from is nothing of the server's.
        $this->send($this->form($server, ['password' => '', 'from_name' => 'The Harbor']))->assertOk()->assertSee(__('messages.site_email_now'));
        $this->assertSame(['The Harbor', self::SECRET], [InstallMailSettings::saved()['from_name'], InstallMailSettings::password()]);
    }

    public function test_what_env_says_is_used_and_the_page_only_tests_it(): void
    {
        $this->setUpMail();
        $server = new FakeSmtpServer('accept');
        config(['mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => $server->port, 'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.url' => null]);
        $this->anotherProcess('smtp');

        $this->assertSame(['env', 'smtp', 'env@example.test'], [InstallMailSettings::source(), config('mail.default'), config('mail.from.address')]);

        $this->actingAs($this->admin)->get(route('admin.email'))->assertOk()
            ->assertSee('MAIL_MAILER')->assertSee('env@example.test')
            ->assertSee(__('messages.site_email_forget'))
            ->assertDontSee('id="site-email-form"', false);

        $before = Setting::get('install_mail');
        $this->send($this->form($server, ['from_name' => 'Ignored']));
        $this->assertSame($before, Setting::get('install_mail'));

        $this->followingRedirects()->post(route('admin.email.test'))->assertOk()
            ->assertSee(__('messages.site_email_test_ok', ['server' => '127.0.0.1', 'email' => $this->admin->email]));
        $this->assertStringContainsString('MAIL FROM:<env@example.test>', $this->closing($server));
    }

    public function test_a_queue_worker_that_was_running_takes_the_new_settings_and_lets_go_of_them(): void
    {
        $this->setUpMail();
        $saved = Setting::get('install_mail');

        // A worker that booted before anything was saved.
        Setting::set('install_mail', null);
        $this->anotherProcess();
        $this->assertSame('log', config('mail.default'));

        $job = new JobProcessing('sync', new SyncJob($this->app, '{"job":"SendTicket"}', 'sync', 'default'));
        Setting::set('install_mail', $saved);
        event($job);
        $this->assertSame('site', config('mail.default'));

        Setting::set('install_mail', null);
        event($job);
        $this->assertSame(['log', 'env@example.test'], [config('mail.default'), config('mail.from.address')]);
        $this->assertFalse(InstallMail::sends());

        // A mail queued for the page's server while there was one still has somewhere to go.
        $this->assertNotNull(Mail::mailer('site')->getSymfonyTransport());
    }

    public function test_a_config_cached_while_it_was_in_force_is_put_right_by_the_next_boot(): void
    {
        $this->setUpMail();
        $this->anotherProcess();

        // The cached file has `site` as the default, and the settings are gone since.
        Setting::set('install_mail', null);
        $this->boot();

        $this->assertSame(['log', 'env@example.test'], [config('mail.default'), config('mail.from.address')]);
    }

    public function test_a_password_this_site_can_no_longer_read_is_asked_for(): void
    {
        $server = $this->setUpMail();
        $stored = json_decode((string) Setting::get('install_mail'), true);
        $stored['password'] = (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString(self::SECRET);
        Setting::set('install_mail', json_encode($stored));
        $this->anotherProcess();

        $lost = __('messages.site_email_password_lost', ['server' => '127.0.0.1']);
        $this->assertFalse(InstallMail::sends());
        $this->actingAs($this->admin)->get(route('admin.email'))->assertOk()->assertSee($lost);
        $this->send($this->form($server, ['password' => '']))->assertOk()->assertSee($lost);

        $this->send($this->form($server))->assertOk();
        $this->assertTrue(InstallMail::sends());
    }

    public function test_deleting_them_stops_the_mail(): void
    {
        $this->setUpMail();

        $this->actingAs($this->admin)->followingRedirects()->post(route('admin.email.forget'))->assertOk()->assertSee(__('messages.site_email_stopped'));

        $this->assertNull(InstallMailSettings::saved());
        $this->assertFalse(InstallMail::sends());
        $this->assertSame('log', config('mail.default'));
    }

    public function test_the_dashboards_step_is_done_by_an_accepted_test_and_undone_by_a_failed_one(): void
    {
        $step = fn () => collect(app(YourSite::class)->card($this->admin, 'http://other.test')['rows'])->firstWhere('key', 'email');
        $this->assertFalse($step()['done']);
        $this->assertSame(route('admin.email'), InstallMail::setupUrl());

        $this->send($this->form(new FakeSmtpServer('bad-password')));
        $this->assertFalse($step()['done']);

        $server = $this->setUpMail();
        $this->assertTrue($step()['done']);

        $server->stop();
        $this->followingRedirects()->post(route('admin.email.test'))->assertOk()
            ->assertSee(__('messages.site_email_problem_refused', ['server' => '127.0.0.1', 'port' => $server->port]));
        $this->assertSame([false, true], [$step()['done'], $step()['failed']]);
        // One that fails does not switch the mail off.
        $this->assertTrue(InstallMail::sends());
    }

    public function test_it_is_the_site_admins_alone_and_only_on_a_selfhost_install(): void
    {
        $somebody = $this->createOwner();
        $asks = [['get', 'admin.email'], ['post', 'admin.email.save'], ['post', 'admin.email.test'], ['post', 'admin.email.forget']];

        $this->setUpMail();
        $before = Setting::get('install_mail');

        foreach ($asks as [$method, $route]) {
            $this->actingAs($somebody)->{$method}(route($route), $this->form(new FakeSmtpServer('accept')))->assertRedirect(route('home'));
        }

        foreach ([['app.hosted' => true], ['app.hosted' => false, 'app.is_nexus' => true]] as $where) {
            config($where);
            foreach ($asks as [$method, $route]) {
                $got = $this->actingAs($this->admin)->{$method}('https://app.eventschedule.test'.route($route, [], false), []);
                $this->assertSame(404, $got->status(), $route.' '.$got->headers->get('Location'));
            }
            $this->assertStringContainsString('/docs/selfhost/email', InstallMail::setupUrl());
            $this->assertFalse(InstallMailSettings::offered());
        }

        $this->assertSame($before, Setting::get('install_mail'));
    }

    public function test_tests_are_a_few_a_minute(): void
    {
        $server = new FakeSmtpServer('bad-password');

        for ($i = 0; $i < 6; $i++) {
            $this->send($this->form($server))->assertOk()->assertDontSee(__('messages.too_many_attempts'));
        }

        $this->send($this->form($server))->assertOk()->assertSee(__('messages.too_many_attempts'));
    }

    public function test_a_provider_fills_in_what_it_says_and_a_key_is_never_kept_as_a_user_name(): void
    {
        foreach (InstallMailProviders::accounts() + InstallMailProviders::services() as $key => $provider) {
            $this->assertContains($provider['encryption'], ['tls', 'ssl'], $key);
            $this->assertSame($provider['encryption'] === 'ssl' ? 465 : 587, $provider['port'], $key);
        }

        $server = new FakeSmtpServer('accept');
        $here = ['host' => '127.0.0.1', 'port' => $server->port, 'encryption' => 'none'];

        // Gmail shows an app password in four groups, and sends as its own address whatever is typed.
        $this->send(['provider' => 'gmail', 'username' => 'sam@gmail.test', 'password' => 'abcd efgh ijkl mnop', 'from_address' => 'x@y.test'] + $here)->assertOk();
        $this->assertSame(['sam@gmail.test', 'sam@gmail.test', 'abcdefghijklmnop'], [InstallMailSettings::saved()['username'], InstallMailSettings::saved()['from_address'], InstallMailSettings::password()]);

        $this->send(['provider' => 'postmark', 'password' => 'token-of-theirs', 'from_address' => 'a@b.test'] + $here)->assertOk()->assertDontSee('token-of-theirs');
        $this->assertStringNotContainsString('token-of-theirs', (string) Setting::get('install_mail'));
        $this->assertStringContainsString(base64_encode("token-of-theirs\0token-of-theirs\0token-of-theirs"), $this->closing($server));
    }

    public function test_what_was_typed_wrong_is_said_at_its_field(): void
    {
        $this->actingAs($this->admin)->post(route('admin.email.save'), ['provider' => 'other', 'host' => 'smtp://x y', 'port' => 99999, 'username' => 'sam'])
            ->assertSessionHasErrors(['host', 'port', 'from_address']);
        $this->post(route('admin.email.save'), ['provider' => 'nobody'])->assertSessionHasErrors('provider');
        $this->post(route('admin.email.save'), ['provider' => 'gmail', 'username' => 'sam', 'password' => self::SECRET])->assertSessionHasErrors('username');
        $this->post(route('admin.email.save'), ['provider' => 'gmail', 'username' => 'sam@gmail.test'])->assertSessionHasErrors('password');
        $this->assertStringNotContainsString(self::SECRET, serialize(session()->all()));
    }

    public function test_a_boot_without_a_database_goes_on(): void
    {
        Cache::flush();
        $default = config('database.default');
        config(['database.connections.nowhere' => ['port' => 1] + config('database.connections.'.$default), 'database.default' => 'nowhere']);

        try {
            $this->anotherProcess();
        } finally {
            config(['database.default' => $default]);
        }

        $this->assertSame('log', config('mail.default'));
    }
}
