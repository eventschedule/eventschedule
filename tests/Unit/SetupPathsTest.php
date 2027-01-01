<?php

namespace Tests\Unit;

use App\Support\SetupPaths;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

/**
 * A new install whose folders are closed to the web server names them. Until 2027-01 the first visit
 * was a blank error 500: the app dies before it can draw a page or write to its own log.
 */
class SetupPathsTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/setup-paths-'.bin2hex(random_bytes(6));
        foreach (['storage/app', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache', 'resources'] as $folder) {
            mkdir($this->base.'/'.$folder, 0777, true);
        }
        symlink(dirname(__DIR__, 2).'/resources/lang', $this->base.'/resources/lang');
        file_put_contents($this->base.'/.env', "APP_KEY=\nAPP_URL=\n");

        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('Nothing is closed to root.');
        }
    }

    protected function tearDown(): void
    {
        foreach (['storage/logs', 'storage/framework/views', '.env'] as $path) {
            @chmod($this->base.'/'.$path, 0777);
        }
        @unlink($this->base.'/resources/lang');
        (new Filesystem)->deleteDirectory($this->base);

        parent::tearDown();
    }

    public function test_an_install_with_everything_open_goes_on(): void
    {
        $this->assertNull($this->page());
    }

    public function test_each_folder_that_is_closed_or_missing_is_named_and_no_other(): void
    {
        chmod($this->base.'/storage/logs', 0555);
        rmdir($this->base.'/storage/framework/sessions');

        $page = (string) $this->page();

        $this->assertSame(['storage/framework/sessions', 'storage/logs'], $this->paths($page));
        // Where it stands on the server is for the log.
        $this->assertStringNotContainsString($this->base, $page);
    }

    public function test_an_env_without_a_key_has_to_be_writable_and_one_with_a_key_is_the_wizards_to_speak_of(): void
    {
        chmod($this->base.'/.env', 0444);
        $this->assertSame(['.env'], $this->paths((string) $this->page()));

        chmod($this->base.'/.env', 0644);
        file_put_contents($this->base.'/.env', "APP_KEY=base64:kept\nAPP_URL=\n");
        chmod($this->base.'/.env', 0444);
        $this->assertNull($this->page());
    }

    public function test_an_install_that_runs_never_shows_it(): void
    {
        chmod($this->base.'/storage/logs', 0555);

        file_put_contents($this->base.'/.env', "APP_KEY=\nAPP_URL=\"https://events.example.org\"\n");
        $this->assertNull($this->page());

        file_put_contents($this->base.'/.env', "APP_KEY=\nAPP_URL=\n");
        $this->assertNull($this->page(environment: ['APP_URL' => 'https://events.example.org']));
        $this->assertNotNull($this->page());

        file_put_contents($this->base.'/bootstrap/cache/config.php', '<?php return [];');
        $this->assertNull($this->page());
    }

    public function test_it_speaks_the_language_of_the_address_and_falls_back_to_english(): void
    {
        chmod($this->base.'/storage/logs', 0555);
        $title = fn (string $language) => (require dirname(__DIR__, 2).'/resources/lang/'.$language.'/messages.php')['setup_paths_title'];

        $this->assertStringContainsString('<html lang="he" dir="rtl">', (string) $this->page('he'));
        $this->assertStringContainsString($title('he'), (string) $this->page('he'));

        foreach (['en', 'xx', '../../etc', '"><script>'] as $language) {
            $page = (string) $this->page($language);
            $this->assertStringContainsString($title('en'), $page);
            $this->assertStringNotContainsString('<script>', $page);
        }
    }

    private function page(string $language = 'en', array $environment = []): ?string
    {
        return SetupPaths::page($this->base, $language, $environment);
    }

    public function test_it_says_what_to_set_in_a_panel_and_what_to_run_on_a_server(): void
    {
        $en = require dirname(__DIR__, 2).'/resources/lang/en/messages.php';

        rmdir($this->base.'/storage/framework/sessions');
        chmod($this->base.'/storage/logs', 0555);
        $page = (string) $this->page();
        $this->assertStringContainsString($en['setup_paths_panel'], html_entity_decode($page, ENT_QUOTES));
        $this->assertStringContainsString('<a class="reload" href="">'.$en['reload'].'</a>', $page);
        // Only what is closed, and the .env is not spoken of while it is open.
        $this->assertStringNotContainsString('644', $page);
        $this->assertMatchesRegularExpression('~<pre dir="ltr">sudo mkdir -p storage/framework/sessions &amp;&amp; sudo chown -R [\\w.-]+ storage/framework/sessions storage/logs</pre>~', $page);

        // One file, given a file's numbers.
        mkdir($this->base.'/storage/framework/sessions');
        chmod($this->base.'/storage/logs', 0755);
        chmod($this->base.'/.env', 0444);
        $page = (string) $this->page();
        $this->assertStringContainsString('644', $page);
        $this->assertStringNotContainsString('755', $page);
        $this->assertMatchesRegularExpression('~<pre dir="ltr">sudo chown -R [\\w.-]+ \\.env</pre>~', $page);
    }

    public function test_a_countrys_own_file_is_filled_from_its_languages(): void
    {
        chmod($this->base.'/storage/logs', 0555);
        $pt = require dirname(__DIR__, 2).'/resources/lang/pt/messages.php';
        $own = require dirname(__DIR__, 2).'/resources/lang/pt-PT/messages.php';
        $page = html_entity_decode((string) $this->page('pt-PT'), ENT_QUOTES);

        foreach (['setup_paths_then', 'setup_paths_more', 'reload'] as $key) {
            $this->assertStringContainsString($own[$key] ?? $pt[$key], $page);
        }
    }

    /** @return list<string> */
    private function paths(string $page): array
    {
        preg_match_all('~<code dir="ltr">([^<]+)</code>~', $page, $m);

        return $m[1];
    }
}
