<?php

namespace Tests\Feature\Characterization;

use App\Models\Setting;
use App\Services\Plans\PlatformCurrency;
use App\Services\Scheduler\ScheduledTaskRecorder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What AppServiceProvider::boot() registers that no other test reads directly: the admin portal's
 * navigation composers, the queue worker's memo flush between jobs, and the token-keyed unsubscribe
 * limiters. The net under the provider's split into named steps (docs/REFACTOR_PLAN.md, lane 13).
 */
class AppServiceProviderBootCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_navigation_is_given_the_persons_schedules_by_type(): void
    {
        $user = $this->createOwner();
        $this->createRole($user, 'talent', ['name' => 'Own Band']);
        $this->createRole($user, 'venue', ['name' => 'Own Hall']);
        $this->createCurator($user, ['name' => 'Own Picks']);

        $other = $this->createOwner();
        $teamVenue = $this->createRole($other, 'venue', ['name' => 'Team Hall']);
        $teamVenue->users()->attach($user->id, ['level' => 'viewer']);
        $followed = $this->createRole($other, 'venue', ['name' => 'Followed Hall']);
        $this->followRole($user, $followed);

        $this->actingAs($user);
        app()->forgetInstance('userRoles');
        $view = View::make('home');
        app('view')->callComposer($view);
        $data = $view->getData();

        $this->assertSame(['Own Band'], $data['schedules']->pluck('name')->values()->all());
        $this->assertEqualsCanonicalizing(['Own Hall', 'Team Hall'], $data['venues']->pluck('name')->values()->all());
        $this->assertSame(['Own Picks'], $data['curators']->pluck('name')->values()->all());
        $this->assertFalse($data['hasCarpoolActivity']);
    }

    public function test_the_platform_admins_navigation_is_given_its_badges(): void
    {
        $this->actingAs($this->createOwner(true));
        $view = View::make('admin.partials._navigation');
        app('view')->callComposer($view);
        $this->assertArrayHasKey('adminAlertBadges', $view->getData());

        $this->actingAs($this->createOwner());
        $view = View::make('admin.partials._navigation');
        app('view')->callComposer($view);
        $this->assertArrayNotHasKey('adminAlertBadges', $view->getData());
    }

    public function test_the_marketing_header_is_given_the_star_count(): void
    {
        $view = View::make('marketing.partials.header');
        app('view')->callComposer($view);

        $this->assertArrayHasKey('githubStars', $view->getData());
    }

    public function test_a_queue_worker_forgets_the_platform_currency_between_jobs(): void
    {
        Setting::set('platform_currency', 'EUR');
        PlatformCurrency::flush();
        $this->assertSame('EUR', PlatformCurrency::code());

        // Changed by another process: the memo still answers until the worker loops.
        DB::table('settings')->where('key', 'platform_currency')->update(['value' => 'GBP']);
        cache()->flush();
        $this->assertSame('EUR', PlatformCurrency::code());

        event(new Looping('database', 'default'));
        $this->assertSame('GBP', PlatformCurrency::code());
    }

    public function test_each_scheduled_task_is_recorded_for_the_queue_page(): void
    {
        $raw = app('events')->getRawListeners();

        foreach ([
            ScheduledTaskStarting::class => 'starting',
            ScheduledTaskFinished::class => 'finished',
            ScheduledTaskFailed::class => 'failed',
            ScheduledTaskSkipped::class => 'skipped',
        ] as $event => $method) {
            $this->assertContains([ScheduledTaskRecorder::class, $method], $raw[$event] ?? [], $event);
        }
    }

    public function test_the_unsubscribe_limiters_are_keyed_on_the_token(): void
    {
        foreach (['audience_unsubscribe', 'newsletter_unsubscribe', 'notification_email_unsubscribe'] as $name) {
            $request = Request::create('/x/u/the-token', 'POST');
            $request->setRouteResolver(fn () => (new Route('POST', '/x/u/{token}', []))->bind($request));
            $limit = RateLimiter::limiter($name)($request);

            $this->assertSame(10, $limit->maxAttempts, $name);
            $this->assertSame(120, $limit->decaySeconds, $name);
            $this->assertSame('the-token', $limit->key, $name);
        }

        $request = Request::create('/unsubscribe/one-click?email=a&sig=b', 'GET');
        $limit = RateLimiter::limiter('user_unsubscribe')($request);
        $this->assertSame(10, $limit->maxAttempts);
        $this->assertSame('user_unsubscribe|'.sha1('a|b'), $limit->key);
    }
}
