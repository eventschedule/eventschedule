<?php

namespace Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * The page somebody gets when the app itself fails, most often because its database has stopped.
 * (Not RefreshDatabase: nothing here may need one.)
 */
class ServerErrorPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
    }

    /** The app as it is with its database stopped: every connection is refused. */
    private function stopTheDatabase(): void
    {
        foreach (array_keys(config('database.connections')) as $name) {
            DB::purge($name);
            Config::set("database.connections.{$name}.host", '127.0.0.1');
            Config::set("database.connections.{$name}.port", 1);
        }
        config(['cache.default' => 'database', 'session.driver' => 'database']);
    }

    public function test_a_selfhosted_site_tells_a_visitor_to_come_back_and_its_owner_where_to_look(): void
    {
        config(['app.hosted' => false]);
        $this->stopTheDatabase();

        $page = $this->get('/some-page', ['Accept-Language' => 'en'])->assertStatus(500)
            ->assertSee('This site has a problem right now')
            ->assertSee('Please try again in a few minutes.')
            ->assertSee('Do you run this site?')
            ->assertSee('storage/logs/laravel.log')
            ->assertDontSee('/accessibility');

        $this->assertStringNotContainsString('Check /storage/logs', $page->getContent());
        $this->assertGreaterThan(strpos($page->getContent(), 'Please try again'), strpos($page->getContent(), 'storage/logs'), 'a visitor is spoken to first');
    }

    public function test_it_speaks_the_visitors_language(): void
    {
        config(['app.hosted' => false]);
        $this->stopTheDatabase();

        $this->get('/some-page', ['Accept-Language' => 'he,en;q=0.5'])->assertStatus(500)
            ->assertSee('<html lang="he" dir="rtl">', false)
            ->assertSee(__('messages.error_page_title', [], 'he'));
        $this->get('/some-page', ['Accept-Language' => 'pt-PT'])->assertSee('lang="pt-PT"', false);
    }

    public function test_hosted_keeps_its_own(): void
    {
        config(['app.hosted' => true]);

        $page = app(ExceptionHandler::class)->render(Request::create('/'), new RuntimeException('it failed'));

        $this->assertSame(500, $page->getStatusCode());
        $this->assertStringContainsString('Server Error', $page->getContent());
        $this->assertStringContainsString('/accessibility', $page->getContent());
        $this->assertStringNotContainsString('storage/logs', $page->getContent());
    }
}
