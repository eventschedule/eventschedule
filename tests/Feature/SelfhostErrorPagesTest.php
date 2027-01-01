<?php

namespace Tests\Feature;

use App\Support\HomeSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What somebody's own site answers when a page is missing, closed, too old or asked for too often: its
 * name, what happened and a way back. It was eventschedule.com's page, with its menu and its prices.
 */
class SelfhostErrorPagesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false, 'app.hosted' => false, 'app.is_nexus' => false, 'app.name' => 'Harbor Events']);

        foreach ([403, 404, 419, 429, 503] as $status) {
            Route::middleware('web')->get("/seo/error-page/fixture-{$status}", fn () => abort($status));
        }
        Route::get('/seo/error-page/fixture-why', fn () => abort(403, 'Invalid secret'));
    }

    private function ask(int|string $status, array $headers = []): string
    {
        return $this->get("/seo/error-page/fixture-{$status}", $headers + ['Accept-Language' => 'en'])
            ->assertStatus(is_int($status) ? $status : 403)
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('Harbor Events')
            ->assertDontSee('/pricing')->assertDontSee('/features')->assertDontSee('/accessibility')
            ->assertDontSee(rtrim(config('app.nexus_url'), '/'))
            ->getContent();
    }

    public function test_each_says_what_happened_and_gives_one_way_on(): void
    {
        $missing = $this->ask(404);
        $this->assertStringContainsString('<h1>Page not found</h1>', $missing);
        $this->assertStringContainsString('<a href="'.route('login').'">Log in</a>', $missing);
        $this->assertSame(1, substr_count($missing, '<a '));

        $this->assertStringContainsString('<h1>You cannot open this page</h1>', $this->ask(403));
        $this->assertStringContainsString('<p>Invalid secret</p>', $this->ask('why'));
        $this->assertStringNotContainsString('<a ', $this->ask(503));
    }

    public function test_a_form_sent_too_late_or_too_often_leads_back_to_its_own_page_only(): void
    {
        $page = request()->getSchemeAndHttpHost().'/some/form';

        foreach ([419 => 'What you sent was not saved.', 429 => 'Please wait a minute and try again.'] as $status => $says) {
            $html = $this->ask($status, ['Referer' => $page]);
            $this->assertStringContainsString($says, $html);
            $this->assertStringContainsString('<a href="'.$page.'">Back</a>', $html);

            $this->assertStringNotContainsString('elsewhere.test', $this->ask($status, ['Referer' => 'https://elsewhere.test/form']));
        }
    }

    public function test_the_way_back_is_the_schedule_the_site_opens_with_or_the_dashboard(): void
    {
        $owner = $this->createOwner(admin: true);
        $role = $this->createRole($owner, 'venue', ['name' => 'The Lantern']);
        HomeSchedule::set($role->id);

        $this->get('/seo/error-page/fixture-404', ['Accept-Language' => 'en'])->assertNotFound()
            ->assertSee('<a href="'.url('/').'">Go to The Lantern</a>', false)
            ->assertSee('<a href="'.route('login').'">Log in</a>', false);

        $this->actingAs($owner)->get('/seo/error-page/fixture-403')->assertForbidden()
            ->assertSee('Your account does not have access to it.')
            ->assertSee('<a href="'.route('home').'">Dashboard</a>', false);
    }

    public function test_it_speaks_the_visitors_language_and_stands_without_a_database(): void
    {
        $this->get('/seo/error-page/fixture-404', ['Accept-Language' => 'he,en;q=0.5'])->assertNotFound()
            ->assertSee('<html lang="he" dir="rtl">', false)
            ->assertSee(__('messages.error_not_found_title', [], 'he'));

        foreach (array_keys(config('database.connections')) as $name) {
            Config::set("database.connections.{$name}.port", 1);
        }
        $connection = DB::connection();
        $pdo = $connection->getRawPdo();
        $connection->setPdo(null)->setReadPdo(null);
        $connection->setReconnector(fn () => throw new \PDOException('refused'));

        try {
            $html = view('errors.selfhost', ['status' => 404])->render();
        } finally {
            $connection->setPdo($pdo)->setReadPdo($pdo);
        }
        $this->assertStringContainsString('Harbor Events', $html);
    }

    public function test_hosted_keeps_its_own(): void
    {
        config(['app.hosted' => true]);

        $this->assertStringContainsString('/pricing', view('errors.404', ['exception' => null])->render());
        foreach ([403 => 'Forbidden', 419 => 'Page Expired', 429 => 'Too Many Requests', 503 => 'Service Unavailable'] as $status => $says) {
            $html = view('errors.'.$status, ['exception' => new \Exception])->render();
            $this->assertStringContainsString($says, $html);
            $this->assertStringContainsString('/accessibility', $html);
        }
    }
}
