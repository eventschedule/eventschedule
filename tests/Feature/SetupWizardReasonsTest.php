<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupController;
use App\Services\Install\DatabaseProbe;
use App\Services\Install\ReadySchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use PDO;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/**
 * The setup wizard names the thing that is wrong: the PHP extension that is missing, not the
 * database, and what its own address needs before Sign Up can work.
 */
class SetupWizardReasonsTest extends TestCase
{
    use RefreshDatabase;

    private ?string $probeSchema = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        config(['app.hosted' => false, 'app.is_nexus' => false, 'app.is_testing' => false, 'app.url' => '']);
        $this->assertTrue(selfhost_needs_setup());
    }

    /** The database this test runs on, as the wizard's Test button sends it. */
    private function pressTest(array $more = []): array
    {
        $mysql = config('database.connections.mysql');

        return $this->postJson('http://localhost/test_database', $more + [
            'host' => $mysql['host'], 'port' => $mysql['port'], 'database' => $mysql['database'],
            'username' => $mysql['username'], 'password' => $mysql['password'],
        ])->assertOk()->json();
    }

    public function test_a_php_without_pdo_mysql_does_not_pass_the_database_test(): void
    {
        $this->app->bind(SetupController::class, fn () => new class extends SetupController
        {
            protected function databaseDrivers(): array
            {
                return ['sqlite'];
            }
        });

        $answer = $this->pressTest();
        $this->assertFalse($answer['success']);
        $this->assertStringContainsString('pdo_mysql', $answer['error']);
    }

    public function test_a_database_that_answers_passes(): void
    {
        $this->assertSame(['success' => true], $this->pressTest());
    }

    public function test_what_is_wrong_is_said_in_the_readers_language(): void
    {
        app()->setLocale('de');
        config(['app.locale' => 'de']);

        $answer = $this->pressTest(['password' => 'not-the-password']);

        $this->assertSame('login', $answer['reason']);
        $this->assertSame(__('messages.setup_db_login_title', locale: 'de'), $answer['title']);
        $this->assertNotSame(__('messages.setup_db_login_title', locale: 'en'), $answer['title']);
    }

    /** Each has a sentence of its own, and none carries what MySQL said. */
    public function test_the_page_is_told_which_of_the_values_is_wrong(): void
    {
        $user = config('database.connections.mysql.username');

        $login = $this->pressTest(['password' => 'not-the-password']);
        $this->assertSame([false, 'login', __('messages.setup_db_login_text', ['user' => $user])], [$login['success'], $login['reason'], $login['error']]);

        $server = $this->pressTest(['host' => '127.0.0.1', 'port' => 1]);
        $this->assertSame(['server', __('messages.setup_db_server_title', ['server' => '127.0.0.1:1'])], [$server['reason'], $server['title']]);

        $missing = $this->pressTest(['database' => 'eventschedule_test_no_such_schema']);
        $this->assertSame(['missing', __('messages.setup_db_missing_title', ['name' => 'eventschedule_test_no_such_schema'])], [$missing['reason'], $missing['title']]);

        foreach ([$login, $server, $missing] as $answer) {
            $this->assertStringNotContainsString('SQLSTATE', json_encode($answer));
        }
    }

    public function test_every_code_of_mysql_finds_its_sentence(): void
    {
        $of = function (int $code): string {
            $e = new PDOException('SQLSTATE[HY000] ['.$code.'] said by the server');
            $e->errorInfo = ['HY000', $code, ''];

            return DatabaseProbe::reasonOf($e);
        };

        $this->assertSame(['login', 'login', 'denied', 'missing', 'server', 'server', 'other'], array_map($of, [1045, 1698, 1044, 1049, 2002, 2005, 1040]));
        $this->assertSame('other', DatabaseProbe::reasonOf(new RuntimeException('no code')));
    }

    /** A database of its own, with what another app left in it. */
    private function askAbout(array $statements): array
    {
        $this->probeSchema ??= 'eventschedule_test_probe'.bin2hex(random_bytes(4));
        $mysql = config('database.connections.mysql');
        $server = new PDO("mysql:host={$mysql['host']};port={$mysql['port']}", $mysql['username'], $mysql['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $server->exec("DROP DATABASE IF EXISTS `{$this->probeSchema}`; CREATE DATABASE `{$this->probeSchema}`; USE `{$this->probeSchema}`");
        foreach ($statements as $statement) {
            $server->exec($statement);
        }

        return $this->pressTest(['database' => $this->probeSchema]);
    }

    protected function tearDown(): void
    {
        if ($this->probeSchema) {
            $mysql = config('database.connections.mysql');
            (new PDO("mysql:host={$mysql['host']};port={$mysql['port']}", $mysql['username'], $mysql['password']))->exec("DROP DATABASE IF EXISTS `{$this->probeSchema}`");
        }

        parent::tearDown();
    }

    public function test_another_apps_tables_are_said_before_ours_are_put_among_them(): void
    {
        $this->assertSame(['success' => true], $this->askAbout([]), 'an empty one');

        // A shared host's only database: its owner may still choose it.
        $shared = $this->askAbout(['CREATE TABLE wp_posts (id INT)']);
        $this->assertSame([false, 'shared', true, __('messages.setup_db_other_app_title', ['name' => $this->probeSchema])], [$shared['success'], $shared['reason'], $shared['can_continue'], $shared['title']]);

        // Every Laravel app has these two. Ours could not be made beside them.
        $laravel = $this->askAbout([
            'CREATE TABLE users (id INT)', 'INSERT INTO users VALUES (1)', 'CREATE TABLE migrations (id INT, migration VARCHAR(255), batch INT)',
            "INSERT INTO migrations VALUES (1, '2019_05_05_000000_create_shops_table', 1)",
        ]);
        $this->assertSame([false, 'other_app', false], [$laravel['success'], $laravel['reason'], isset($laravel['can_continue'])]);
    }

    public function test_an_install_of_ours_is_told_from_one_that_was_cut_off(): void
    {
        $ours = ['CREATE TABLE users (id INT)', 'CREATE TABLE migrations (id INT, migration VARCHAR(255), batch INT)'];
        $name = basename(Arr::first(glob(database_path('migrations/*.php'))), '.php');

        $this->assertSame(['success' => true], $this->askAbout([...$ours, "INSERT INTO migrations VALUES (1, '{$name}', 1)"]), 'its tables, and no account');
        $this->assertSame(['success' => true], $this->askAbout([...$ours, "INSERT INTO migrations VALUES (1, '".ReadySchema::MARKER."abc', 0)"]), 'cut off while the tables were made');
        $this->assertSame('installed', $this->askAbout([...$ours, "INSERT INTO migrations VALUES (1, '{$name}', 1)", 'INSERT INTO users VALUES (1)'])['reason']);
    }

    /** Which of the two notices the page opens with, before the browser has had its say. */
    private function noticeShown(string $address, array $headers = []): array
    {
        $html = $this->withHeaders($headers)->get($address)->assertOk()->getContent();
        $shown = [];
        foreach (['setup-proxy-notice' => 'TRUSTED_PROXIES=*', 'setup-cookie-notice' => 'SESSION_SECURE_COOKIE=false'] as $id => $line) {
            $this->assertMatchesRegularExpression('~<div id="'.$id.'" ( ?hidden ?)?>.*?<code[^>]*>'.preg_quote($line, '~').'</code>~s', $html);
            if (! preg_match('~<div id="'.$id.'"\s+hidden\s*>~', $html)) {
                $shown[] = $id;
            }
        }

        return $shown;
    }

    public function test_plain_http_with_an_https_only_cookie_is_said_before_sign_up_is_refused(): void
    {
        config(['session.secure' => true]);
        $this->assertSame(['setup-cookie-notice'], $this->noticeShown('http://events.example.org/sign_up'));
        // Browsers keep an https-only cookie of localhost.
        $this->assertSame([], $this->noticeShown('http://localhost/sign_up'));
        $this->assertSame([], $this->noticeShown('https://events.example.org/sign_up'));

        config(['session.secure' => false]);
        $this->assertSame([], $this->noticeShown('http://events.example.org/sign_up'));
    }

    public function test_an_https_proxy_nobody_trusts_yet_is_said_and_stays_untrusted(): void
    {
        config(['session.secure' => true, 'trustedproxy.proxies' => null]);

        $this->assertSame(['setup-proxy-notice'], $this->noticeShown('http://events.example.org/sign_up', ['X-Forwarded-Proto' => 'https']));
        // A proxy that says nothing: a browser sends this header to an https address only.
        $this->flushHeaders();
        $this->assertSame(['setup-proxy-notice'], $this->noticeShown('http://events.example.org/sign_up', ['Sec-Fetch-Site' => 'none']));
        $this->assertFalse(request()->isSecure());
    }

    /** A refused form (419) was told as "could not create the tables", and sent people to their database. */
    public function test_a_form_refused_as_expired_is_not_blamed_on_the_database(): void
    {
        $html = $this->get('http://localhost/sign_up')->assertOk()->getContent();

        $this->assertStringContainsString('"expired":'.json_encode(__('messages.signup_page_expired'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $html);
        $this->assertStringContainsString('if (status === 419) return config.t.expired;', file_get_contents(resource_path('js/pages/selfhost-signup.js')));
    }
}
