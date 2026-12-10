<?php

namespace Tests\Feature;

use App\Services\AppUpdateService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\SkipsCheckoutWalk;
use Tests\TestCase;

/**
 * The one question an install asks GitHub about its releases: which request it sends, and what it
 * makes of the answer when there is none to use. The version check, Check again and an update all
 * ask it, and an install of every version reads the NEXT release this way, so it is pinned as it is
 * asked: the repository's address, a token only when one is set, and what a refusal or a dropped
 * connection leaves behind. Reached through the container, so the test does not depend on which
 * class asks.
 */
class AppUpdateGithubLookupTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<Request> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.is_nexus' => false, 'app.is_testing' => false, 'app.hosted' => false,
            'app.url' => config('app.url') ?: 'http://localhost',
            'self-update.version_installed' => 'v1.0.100',
            'self-update.finish_updates' => true,
            'self-update.repository_types.github.private_access_token' => '',
        ]);
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;

            protected function clearStaleCaches(): void {}
        });
        Http::preventStrayRequests();
    }

    /** GitHub answers $answer to the releases list, and every request is kept. */
    private function github(\Closure|array $answer): void
    {
        Http::fake(['api.github.com/*' => function (Request $request) use ($answer) {
            $this->requests[] = $request;

            return $answer instanceof \Closure ? $answer($request) : Http::response($answer);
        }]);
    }

    private function check(): ?string
    {
        return app()->call([app(AppUpdateService::class), 'versionAvailable'], ['refresh' => true]);
    }

    private function update(): array
    {
        return app()->call([app(AppUpdateService::class), 'performUpdate'], ['forConsole' => true, 'onStep' => null]);
    }

    public function test_the_releases_are_asked_of_the_repository_the_config_names(): void
    {
        $this->github([['tag_name' => 'v1.0.101', 'assets' => []]]);

        $this->assertSame('v1.0.101', $this->check());

        $this->assertCount(1, $this->requests);
        $this->assertSame('GET', $this->requests[0]->method());
        $this->assertSame('https://api.github.com/repos/eventschedule/eventschedule/releases', $this->requests[0]->url());
        $this->assertFalse($this->requests[0]->hasHeader('Authorization'), 'no token, no header');
    }

    public function test_a_fork_is_asked_by_its_own_name_and_a_token_rides_as_a_bearer(): void
    {
        config([
            'self-update.repository_types.github.repository_vendor' => 'someone',
            'self-update.repository_types.github.repository_name' => 'their-fork',
            'self-update.repository_types.github.private_access_token' => 'tok123',
        ]);
        $this->github([['tag_name' => 'v2.0.0', 'assets' => []]]);

        $this->assertSame('v2.0.0', $this->check());

        $this->assertSame('https://api.github.com/repos/someone/their-fork/releases', $this->requests[0]->url());
        $this->assertSame(['Bearer tok123'], $this->requests[0]->header('Authorization'));
    }

    public function test_a_refusal_from_github_is_a_failed_check_kept_for_its_window(): void
    {
        $this->app->make(ExceptionHandler::class)->reportable(fn (\Throwable $e) => false);
        $this->github(fn () => Http::response(['message' => 'API rate limit exceeded'], 403));

        $this->assertNull($this->check());
        $this->assertFalse(Cache::get(AppUpdateService::CACHE_KEY), 'the failure is cached');

        // Not asked again while the failure is kept, unless asked to refresh.
        $this->assertNull(app()->call([app(AppUpdateService::class), 'versionAvailable']));
        $this->assertCount(1, $this->requests);
    }

    public function test_a_refused_list_stops_an_update_before_anything_is_downloaded(): void
    {
        $this->github(fn () => Http::response(['message' => 'Not Found'], 404));
        Artisan::shouldReceive('call')->never();

        $result = $this->update();

        $this->assertSame('error', $result['status']);
        $this->assertSame('messages.version_check_failed', $result['key']);
        $this->assertSame('GitHub answered 404 and no list of releases.', $result['detail']);
        $this->assertCount(1, $this->requests, 'nothing but the list was asked for');
    }

    public function test_a_dropped_connection_is_a_failed_check_and_a_failed_update(): void
    {
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e) use (&$reported) {
            $reported[] = $e;

            return false;
        });
        $this->github(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));
        Artisan::shouldReceive('call')->never();

        $this->assertNull($this->check());
        $this->assertFalse(Cache::get(AppUpdateService::CACHE_KEY));

        $result = $this->update();
        $this->assertSame('error', $result['status']);
        $this->assertSame(__('messages.app_update_failed'), $result['message']);
        $this->assertStringContainsString('Could not resolve host', $result['detail']);
        $this->assertCount(2, $reported);
    }

    public function test_an_install_with_nothing_newer_is_up_to_date_without_a_download(): void
    {
        $this->github([['tag_name' => 'v1.0.100', 'assets' => [['name' => 'eventschedule.zip', 'browser_download_url' => 'https://github.com/x.zip']]]]);
        Artisan::shouldReceive('call')->never();

        $this->assertSame('up_to_date', $this->update()['status']);
        $this->assertCount(1, $this->requests);
    }

    public function test_a_prerelease_or_a_draft_is_passed_over_for_the_release_before_it(): void
    {
        $this->github([
            ['tag_name' => 'v1.0.103', 'draft' => true, 'assets' => []],
            ['tag_name' => 'v1.0.102', 'prerelease' => true, 'assets' => []],
            ['tag_name' => 'v1.0.101', 'assets' => []],
        ]);

        $this->assertSame('v1.0.101', $this->check());
    }

    /**
     * GitLab, Gitea, a server of somebody's own or a branch went through codedge/laravel-selfupdater,
     * which v1.0.155 dropped. An install set to one is told so, and is never given this repository's
     * releases in place of its own.
     */
    public function test_an_install_set_to_another_source_is_told_so_and_github_is_not_asked(): void
    {
        $this->app->make(ExceptionHandler::class)->reportable(fn (\Throwable $e) => false);
        $this->github([['tag_name' => 'v1.0.101', 'assets' => []]]);
        Artisan::shouldReceive('call')->never();

        foreach ([['self-update.default' => 'gitlab'], ['self-update.repository_types.github.use_branch' => 'main']] as $i => $setting) {
            config(['self-update.default' => 'github', 'self-update.repository_types.github.use_branch' => '']);
            config($setting);
            Cache::flush();

            $this->assertNull($this->check());
            $result = $this->update();

            $this->assertSame('messages.version_check_failed', $result['key']);
            $this->assertStringContainsString($i === 0 ? 'SELF_UPDATER_SOURCE=gitlab' : 'SELF_UPDATER_USE_BRANCH', $result['detail']);
        }

        $this->assertSame([], $this->requests);
    }
}
