<?php

namespace Tests\Feature;

use App\Http\Middleware\RedirectToAppSubdomain;
use App\Models\User;
use App\Services\AppUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\SkipsCheckoutWalk;
use Tests\TestCase;

/**
 * Settings > App Update visibility, which is issue #106.
 *
 * Commit b9aaf31e added auth()->user()?->isAdmin() to the gate. On a plain selfhost
 * users.is_admin is only ever set on user id 1, so every other signed-in user lost the only
 * in-app way to update - and because that button is the only in-app way to update, the fix
 * could not reach them either. Nothing pinned the behaviour, in part because the /update route
 * used to be registered conditionally and route('app.update') threw while rendering the
 * section under phpunit.
 *
 * Every test pins app.is_nexus, app.is_testing, app.hosted AND app.url. None of the four can
 * be left to the environment: phpunit.xml pins IS_NEXUS/APP_TESTING true, and CI additionally
 * writes IS_HOSTED=true into .env and leaves APP_URL blank (.github/workflows/test.yml), so
 * the "default" differs between a developer's machine and the build.
 */
class SelfUpdateVisibilityTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /**
     * Pin the install type. Also primes the version cache so ProfileController never reaches
     * out to api.github.com from a test.
     */
    private function selfhost(array $overrides = []): void
    {
        config(array_merge([
            'app.is_nexus' => false,
            'app.is_testing' => false,
            'app.hosted' => false,
            // Turning off BOTH hosted and is_testing re-arms selfhost_needs_setup(), which
            // reads a blank APP_URL as a fresh install and has EnsureSelfhostSetup redirect
            // every request to the setup wizard - so the controller under test never runs.
            // CI copies .env.example, where APP_URL is blank, so it cannot be left ambient.
            'app.url' => config('app.url') ?: 'http://localhost',
            'self-update.version_installed' => 'v1.0.100',
        ], $overrides));

        Cache::put(AppUpdateService::CACHE_KEY, 'v1.0.101', 600);
        // The page walks the install's files (AppUpdateService::pageFilesCheck()); a git checkout's
        // own .git holds read-only pack files, so the walk of the checkout is skipped here.
        $this->app->instance(AppUpdateService::class, new class extends AppUpdateService
        {
            use SkipsCheckoutWalk;
        });
    }

    /**
     * Hosted mode sends every non-app.* host to the app subdomain, which is orthogonal to the
     * App Update gate under test here and would turn every assertion into a 302.
     */
    private function actingAsOnHosted(User $user)
    {
        return $this->withoutMiddleware(RedirectToAppSubdomain::class)->actingAs($user);
    }

    public function test_a_non_admin_sees_the_app_update_section_on_a_plain_selfhost(): void
    {
        // The #106 case exactly: a signed-in selfhost user on an install where no account carries
        // the admin flag (its first account predates it).
        $this->selfhost();
        $user = $this->createOwner();
        $this->assertFalse($user->isAdmin());

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('id="section-app"', false);
        $response->assertSee(__('messages.app_update'));
        $response->assertViewHas('version_installed', 'v1.0.100');
    }

    /**
     * Once the install has an admin, the update is theirs. "Any signed-in account" was the #106
     * repair for installs with no admin at all, and with ALLOW_REGISTRATION on it meant anyone who
     * signs up could replace the app's files and run migrate --force.
     * Mutation: return true on a plain selfhost whatever the admins.
     */
    public function test_a_non_admin_does_not_update_a_plain_selfhost_that_has_an_admin(): void
    {
        $this->selfhost();
        $this->createOwner(true);
        $user = $this->createOwner();

        $this->assertFalse(can_self_update($user));
        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('id="section-app"', false);
    }

    public function test_an_admin_sees_the_app_update_section_on_a_plain_selfhost(): void
    {
        $this->selfhost();

        $response = $this->actingAs($this->createOwner(true))->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('id="section-app"', false);
    }

    public function test_an_admin_sees_the_app_update_section_on_a_hosted_mode_selfhost(): void
    {
        $this->selfhost(['app.hosted' => true]);

        $response = $this->actingAsOnHosted($this->createOwner(true))->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('id="section-app"', false);
    }

    public function test_a_tenant_does_not_see_the_app_update_section_on_a_hosted_mode_selfhost(): void
    {
        // A customer on someone else's multi-tenant install must not be able to update the
        // whole platform.
        $this->selfhost(['app.hosted' => true]);

        $response = $this->actingAsOnHosted($this->createOwner())->get(route('profile.edit'));

        $response->assertOk();
        $response->assertDontSee('id="section-app"', false);
    }

    public function test_nobody_sees_the_app_update_section_on_nexus(): void
    {
        $this->selfhost(['app.is_nexus' => true, 'app.hosted' => true]);

        $response = $this->actingAsOnHosted($this->createOwner(true))->get(route('profile.edit'));

        $response->assertOk();
        $response->assertDontSee('id="section-app"', false);
    }

    public function test_the_controller_skips_the_version_lookup_when_the_section_is_hidden(): void
    {
        // If the controller and the Blade guard ever disagree, the cheap direction is a wasted
        // GitHub call and the expensive one is an undefined $version_installed 500.
        $this->selfhost(['app.hosted' => true]);

        $response = $this->actingAsOnHosted($this->createOwner())->get(route('profile.edit'));

        $response->assertOk();
        $response->assertViewMissing('version_installed');
    }

    /**
     * @dataProvider selfUpdateMatrix
     */
    public function test_can_self_update_matrix(bool $isNexus, bool $isTesting, bool $hosted, bool $isAdmin, bool $expected): void
    {
        config([
            'app.is_nexus' => $isNexus,
            'app.is_testing' => $isTesting,
            'app.hosted' => $hosted,
        ]);

        $this->assertSame($expected, can_self_update($this->createOwner($isAdmin)));
    }

    public static function selfUpdateMatrix(): array
    {
        return [
            // Plain selfhost with no admin at all: everyone. This is what #106 restored. (With an
            // admin on the install it is admins only: test_a_non_admin_does_not_update_...)
            'plain selfhost, non-admin' => [false, false, false, false, true],
            'plain selfhost, admin' => [false, false, false, true, true],
            // Hosted-mode selfhost (a self-hosted SaaS): operator only.
            'hosted selfhost, non-admin' => [false, false, true, false, false],
            'hosted selfhost, admin' => [false, false, true, true, true],
            // eventschedule.com deploys from git.
            'nexus, admin' => [true, false, true, true, false],
            'nexus, non-admin' => [true, false, false, false, false],
            // The guard that keeps the test suite from shelling out to GitHub.
            'testing, admin' => [false, true, false, true, false],
            'testing, non-admin' => [false, true, false, false, false],
        ];
    }

    public function test_can_self_update_handles_a_signed_out_visitor(): void
    {
        config(['app.is_nexus' => false, 'app.is_testing' => false, 'app.hosted' => true]);
        $this->assertFalse(can_self_update(null));

        config(['app.hosted' => false]);
        $this->assertTrue(can_self_update(null));
    }

    public function test_the_update_route_is_registered_on_every_install(): void
    {
        // Registered unconditionally on purpose: a route-cached install would otherwise freeze
        // whatever the old registration-time condition evaluated to, and the Blade partial
        // calls route('app.update') whenever the section renders.
        $this->assertTrue(Route::has('app.update'));
    }

    public function test_the_update_route_404s_where_self_update_is_not_allowed(): void
    {
        // is_nexus and is_testing both make can_self_update() false; the controller is what
        // enforces it now that the route itself is always registered.
        // Through the helper, so the app.url pin it carries applies here too.
        $this->selfhost(['app.is_nexus' => true]);

        // An admin with a confirmed session, so the request reaches the controller whether or
        // not the 'admin' middleware was attached at boot (which depends on IS_HOSTED in .env,
        // and CI sets it true).
        $this->withSession(['admin_password_confirmed_at' => now()->timestamp])
            ->actingAs($this->createOwner(true))
            ->post(route('app.update'))
            ->assertNotFound();
    }

    /**
     * /update must not answer a GET.
     *
     * It was Route::match(['get', 'post'], ...), and AppUpdateController::run() downloads a release,
     * overwrites application files and runs migrate --force. A state-changing GET is reachable by
     * an <img src="/update">, a link prefetch or a crawler riding an authenticated session, and
     * CSRF does not apply to GET at all. The in-gate counterpart admin.app_update.run has always
     * been POST-only.
     */
    public function test_the_updater_refuses_a_get(): void
    {
        $route = app('router')->getRoutes()->getByName('app.update');

        $this->assertNotNull($route, 'app.update must stay registered.');

        // Asserted on the route's verbs rather than on a response status. A GET /update now falls
        // through to the {subdomain} guest-portal catch-all, which reads "update" as a schedule
        // slug and answers 302 - so a status assertion would pass for a reason that has nothing
        // to do with this route and would keep passing if the GET verb came back.
        $this->assertSame(
            ['POST'],
            array_values(array_diff($route->methods(), ['HEAD'])),
            'app.update must be POST-only: AppUpdateController::run() overwrites application files '
            .'and runs migrate --force, and CSRF does not apply to a GET.'
        );
    }
}
