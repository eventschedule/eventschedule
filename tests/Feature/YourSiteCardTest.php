<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Install\ServerCommands;
use App\Services\Install\YourSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The dashboard's "Your site" card (App\Services\Install\YourSite): who sees it, what ticks each of its
 * three rows, and what it gives the admin to copy.
 */
class YourSiteCardTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => false, 'app.is_testing' => false, 'mail.default' => 'log']);
        $this->pinAppUrl('https://events.example.org');
        $this->admin = $this->createOwner(true)->fresh();
        $this->createRole($this->admin);
    }

    /** @return array<string, array<string, mixed>> the rows by key */
    private function rows(string $seen = 'https://events.example.org', array $forwarded = ['', '']): array
    {
        return array_column(app(YourSite::class)->card($this->admin, $seen, $forwarded)['rows'] ?? [], null, 'key');
    }

    private function tick(): void
    {
        Cache::put('scheduler.last_run_at', now()->timestamp, now()->addWeek());
    }

    public function test_an_admin_of_a_selfhost_install_sees_what_is_left(): void
    {
        $this->actingAs($this->admin)->get(route('home'))->assertOk()
            ->assertSee('id="your-site"', false)
            ->assertSee(__('messages.setup_guide_n_of_m_done', ['done' => 1, 'total' => 3]))
            ->assertSee(ServerCommands::cronLine())
            ->assertSee('docs/selfhost/email', false);
    }

    public function test_nobody_else_sees_it_or_answers_it(): void
    {
        $member = $this->createOwner()->fresh();
        $this->createRole($member);
        $this->actingAs($member)->get(route('home'))->assertOk()->assertDontSee('id="your-site"', false);
        $this->post(route('home.your_site'), ['do' => 'no_email'])->assertForbidden();

        config(['app.hosted' => true]);
        $this->assertNull(app(YourSite::class)->card($this->admin, 'https://events.example.org'));
        $this->assertFalse(YourSite::isFor($this->admin));
        $this->assertNull(Setting::get('your_site_card'));
    }

    public function test_the_address_is_measured_against_the_one_in_the_browser(): void
    {
        $row = fn (...$at) => $this->rows(...$at)['address'];
        $this->assertTrue($row()['done']);

        $other = $row('https://tickets.example.org');
        $this->assertSame(['other', 'APP_URL=https://tickets.example.org'], [$other['problem'], $other['line']]);

        // What a proxy says the browser asked for counts, trusted or not. Its own inner address does not.
        $this->assertTrue($row('http://app:8080', ['events.example.org', 'https'])['done']);
        $this->assertTrue($row('http://127.0.0.1:8080')['done']);
        $this->assertSame('tickets.example.org', $row('http://app:8080', ['tickets.example.org, inner', 'https'])['seen']);
        $this->assertTrue($row('https://events.example.org', ['<b>no</b>', ''])['done']);

        config(['app.url' => 'http://events.example.org']);
        $this->assertSame('scheme', $row('https://events.example.org')['problem']);
        $this->assertSame('scheme', $row('http://events.example.org', ['', 'https'])['problem']);
        $http = $row('http://events.example.org');
        $this->assertSame(['http', 'APP_URL=https://events.example.org'], [$http['problem'], $http['line']]);

        // No certificate is to be had on somebody's own network.
        foreach (['http://192.168.1.20:8080', 'http://nas.local', 'http://localhost'] as $inside) {
            config(['app.url' => $inside]);
            $this->assertTrue($row($inside)['done'], $inside);
        }
        $this->assertSame('other', $row('http://10.0.0.5')['problem']);
    }

    public function test_email_is_done_when_the_site_sends_or_needs_none(): void
    {
        $this->assertFalse($this->rows()['email']['done']);

        $this->actingAs($this->admin)->post(route('home.your_site'), ['do' => 'no_email'])->assertRedirect(route('home'));
        $this->assertTrue($this->rows()['email']['skipped']);
        $this->get(route('home'))->assertSee(__('messages.setup_guide_skipped'))->assertSee('value="want_email"', false);

        $this->post(route('home.your_site'), ['do' => 'want_email']);
        $this->assertFalse($this->rows()['email']['done']);

        config(['mail.default' => 'smtp']);
        $this->assertSame([true, false], [$this->rows()['email']['done'], $this->rows()['email']['skipped']]);
    }

    public function test_the_tasks_tick_once_they_run_and_open_again_when_they_stop(): void
    {
        $this->assertNull($this->rows()['tasks']['last']);
        $this->assertFalse($this->rows()['tasks']['done']);

        $this->tick();
        $this->assertTrue($this->rows()['tasks']['done']);

        $this->travel(2)->hours();
        $this->assertFalse($this->rows()['tasks']['done']);
        $this->assertNotNull($this->rows()['tasks']['last']);
    }

    public function test_it_goes_when_all_is_done_or_when_it_is_hidden(): void
    {
        $second = $this->createOwner(true)->fresh();
        $this->actingAs($this->admin)->post(route('home.your_site'), ['do' => 'hide'])->assertRedirect(route('home'));
        $this->assertSame([], $this->rows());
        $this->get(route('home'))->assertOk()->assertDontSee('id="your-site"', false);
        // Another admin has not answered yet.
        $this->assertNotNull(app(YourSite::class)->card($second, 'https://events.example.org'));

        config(['mail.default' => 'smtp']);
        $this->tick();
        $this->assertNull(app(YourSite::class)->card($second, 'https://events.example.org'));
    }

    public function test_the_cron_line_can_be_pasted_as_it_is(): void
    {
        $this->assertSame('* * * * * /usr/bin/php8.3 /var/www/events/artisan schedule:run', ServerCommands::cronLine('/usr/bin/php8.3', '/var/www/events/artisan'));
        $this->assertSame("* * * * * php '/srv/my site/100\\%/artisan' schedule:run", ServerCommands::cronLine('php', '/srv/my site/100%/artisan'));
        $this->assertStringContainsString(base_path('artisan'), ServerCommands::cronLine());
        $this->assertStringNotContainsString('fpm', ServerCommands::cronLine());
    }

    public function test_the_docker_image_is_given_no_cron_line(): void
    {
        $html = view('home._your-site', ['yourSite' => ['done' => 2, 'rows' => [
            ['key' => 'address', 'done' => true, 'address' => 'events.example.org'],
            ['key' => 'email', 'done' => true],
            ['key' => 'tasks', 'done' => false, 'last' => null, 'container' => true, 'line' => ServerCommands::containerLog(), 'runs_as' => 'www-data'],
        ]]])->render();

        $this->assertStringContainsString(ServerCommands::containerLog(), $html);
        $this->assertStringNotContainsString('schedule:run', $html);
        $this->assertStringNotContainsString('#cron-url', $html);
    }
}
