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
            ->assertSee('docs/selfhost/email#smtp', false);
    }

    public function test_the_rows_wait_for_the_first_event_unless_every_link_is_wrong(): void
    {
        $open = fn (string $seen = 'https://events.example.org') => app(YourSite::class)->card($this->admin, $seen)['open'];

        $this->assertNull($open());
        $this->assertSame('address', $open('https://tickets.example.org'));
        $page = fn () => $this->actingAs($this->admin)->get(route('home'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="your-site"\s+open/', $page());

        $role = $this->admin->roles()->firstOrFail();
        $this->createEvent($role, ['creator_role_id' => $role->id]);
        $this->assertSame('email', $open());
        $this->assertMatchesRegularExpression('/name="your-site"\s+open/', $page());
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
            $this->assertTrue($row($inside)['done'] && $row($inside)['inside'], $inside);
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
        // Once, in its place: what is still undone, and the way back.
        $this->get(route('home'))->assertOk()->assertDontSee('id="your-site"', false)
            ->assertSee(__('messages.your_site_still_email'))->assertSee(__('messages.your_site_still_tasks'))
            ->assertDontSee(__('messages.your_site_still_address'))->assertSee('value="show"', false);
        $this->get(route('home'))->assertOk()->assertDontSee(__('messages.your_site_hidden'));

        $this->post(route('home.your_site'), ['do' => 'show'])->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk()->assertSee('id="your-site"', false);
        $this->post(route('home.your_site'), ['do' => 'hide']);
        // Another admin has not answered yet.
        $this->assertNotNull(app(YourSite::class)->card($second, 'https://events.example.org'));

        config(['mail.default' => 'smtp']);
        $this->tick();
        $this->assertNull(app(YourSite::class)->card($second, 'https://events.example.org'));
    }

    public function test_the_cron_line_is_the_panels_command_with_its_time(): void
    {
        $this->assertSame('/usr/bin/php8.3 /var/www/events/artisan schedule:run > /dev/null 2>&1', ServerCommands::cronCommand('/usr/bin/php8.3', '/var/www/events/artisan'));
        $this->assertSame('* * * * * '.ServerCommands::cronCommand(), ServerCommands::cronLine());
        $this->assertStringContainsString(base_path('artisan'), ServerCommands::cronLine());
        $this->assertStringNotContainsString('fpm', ServerCommands::cronLine());
    }

    /** Both are run for real, from a folder whose name a shell and cron each read their own way. */
    public function test_both_run_from_a_folder_with_a_space_and_a_percent_sign(): void
    {
        $folder = sys_get_temp_dir()."/es cron 100% & it's ".uniqid();
        mkdir($folder);
        file_put_contents($folder.'/artisan', '<?php file_put_contents(__DIR__."/ran", implode(" ", array_slice($argv, 1))."\n", FILE_APPEND); echo "out"; fwrite(STDERR, "err");');

        try {
            // A panel that keeps its own clock hands the command to a shell as it stands.
            $panel = ServerCommands::cronCommand(PHP_BINARY, $folder.'/artisan');
            // Cron takes the five fields off, stops at a bare % and takes the backslash of \% away.
            $this->assertStringStartsWith('* * * * * ', $line = ServerCommands::cronLine(PHP_BINARY, $folder.'/artisan'));
            $cron = str_replace('\\%', '%', preg_split('/(?<!\\\\)%/', substr($line, 10))[0]);

            foreach ([$panel, $cron] as $command) {
                exec('/bin/sh -c '.escapeshellarg($command).' 2>&1', $said, $code);
                $this->assertSame([0, []], [$code, $said], $command);
            }
            $this->assertSame("schedule:run\nschedule:run\n", file_get_contents($folder.'/ran'));
        } finally {
            array_map('unlink', glob(str_replace(['[', ']'], ['\\[', '\\]'], $folder).'/*') ?: []);
            rmdir($folder);
        }
    }

    public function test_the_docker_image_is_given_no_cron_line(): void
    {
        $html = view('home._your-site', ['yourSite' => ['done' => 2, 'open' => 'tasks', 'rows' => [
            ['key' => 'address', 'done' => true, 'inside' => false, 'address' => 'events.example.org'],
            ['key' => 'email', 'done' => true],
            ['key' => 'tasks', 'done' => false, 'last' => null, 'container' => true, 'line' => ServerCommands::containerLog(), 'command' => ServerCommands::cronCommand(), 'runs_as' => 'www-data'],
        ]]])->render();

        $this->assertStringContainsString(ServerCommands::containerLog(), $html);
        $this->assertStringNotContainsString('schedule:run', $html);
        $this->assertStringNotContainsString('#cron-url', $html);
    }
}
