<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\TestCase;

/**
 * "Report errors to the developers", ticked at the first sign-up of an install that never saw the
 * setup wizard: the Docker image, whose .env is written anew on every start. The box was shown and
 * its answer went nowhere.
 */
class ErrorReportConsentTest extends TestCase
{
    use CreatesScheduleData;
    use ForcesEnvironment;
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        // The answer is a file in storage/, and on a developer's machine that folder is real.
        $this->storage = sys_get_temp_dir().'/report-errors-'.bin2hex(random_bytes(6));
        mkdir($this->storage.'/app', 0755, true);
        $this->app->useStoragePath($this->storage);

        $this->forceEnv('IS_HOSTED', 'false');
        $this->forceEnv('IS_NEXUS', 'false');
        config(['app.hosted' => false, 'app.is_nexus' => false]);
        $this->environmentSays('');
    }

    protected function tearDown(): void
    {
        @unlink($this->storage.'/app/report_errors');
        rmdir($this->storage.'/app');
        rmdir($this->storage);

        parent::tearDown();
    }

    private function environmentSays(string $value): void
    {
        $this->forceEnv('REPORT_ERRORS', $value);
        config(['app.report_errors_said' => $this->nextStart('app')['report_errors_said'] ?? null]);
    }

    /** A config file as the next request reads it. */
    private function nextStart(string $file): array
    {
        return require config_path($file.'.php');
    }

    private function assertReports(bool $on): void
    {
        $this->assertSame($on, $this->nextStart('app')['report_errors'], 'the browser errors');
        $this->assertSame($on, $this->nextStart('app')['sentry_browser_dsn'] !== null, 'where the browser errors go');
        $this->assertSame($on, $this->nextStart('sentry')['dsn'] !== null, 'the server errors');
    }

    private function signUp(array $more = []): void
    {
        $this->post('/sign_up', $more + ['name' => 'Sam Signup', 'email' => 'sam.signup@gmail.com', 'password' => 'password-123', 'terms' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, User::where('email', 'sam.signup@gmail.com')->count());
    }

    public function test_the_box_ticked_at_the_first_sign_up_turns_the_reports_on(): void
    {
        $this->get('/sign_up')->assertOk()->assertSee('name="report_errors"', false);
        $this->assertReports(false);

        $this->signUp(['report_errors' => '1']);

        $this->assertReports(true);

        // And the environment can still say no.
        $this->environmentSays('false');
        $this->assertReports(false);
    }

    public function test_the_box_left_alone_sends_nothing(): void
    {
        $this->signUp();

        $this->assertReports(false);
    }

    public function test_the_box_is_not_offered_where_it_would_do_nothing(): void
    {
        // The environment has decided.
        $this->environmentSays('false');
        $this->get('/sign_up')->assertOk()->assertDontSee('name="report_errors"', false);
        $this->environmentSays('true');
        $this->assertReports(true);
        $this->get('/sign_up')->assertOk()->assertDontSee('name="report_errors"', false);

        // Somebody else runs the install: a visitor's sign-up does not answer for them.
        $this->environmentSays('');
        $this->createOwner();
        $this->get('/sign_up')->assertOk()->assertDontSee('name="report_errors"', false);
        $this->signUp(['report_errors' => '1']);
        $this->assertReports(false);
    }
}
