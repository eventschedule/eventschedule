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
}
