<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The setup wizard names the thing that is wrong: the PHP extension that is missing, not the
 * database, and what its own address needs before Sign Up can work.
 */
class SetupWizardReasonsTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_a_database_that_does_not_answer_is_said_in_the_readers_language(): void
    {
        app()->setLocale('de');
        config(['app.locale' => 'de']);

        $answer = $this->pressTest(['password' => 'not-the-password']);

        $this->assertSame(__('messages.setup_database_unreachable', locale: 'de'), $answer['error']);
        $this->assertNotSame(__('messages.setup_database_unreachable', locale: 'en'), $answer['error']);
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

        $this->assertStringContainsString('if (response.status === 419) throw '.json_encode(__('messages.signup_page_expired'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $html);
    }
}
