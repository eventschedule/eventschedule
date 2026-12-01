<?php

namespace Tests\Unit;

use App\Support\FolderInstall;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * public/index.php's fix for an install in a folder of its site (App\Support\FolderInstall): a
 * request that arrived through the root .htaccess gets the folder as its base path, and every
 * request that has a base path today is left exactly as it was.
 */
class FolderInstallTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().'/folder-install-'.bin2hex(random_bytes(4));
        mkdir($this->base.'/storage/framework', 0777, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->base.'/storage/framework/'.basename(FolderInstall::OFF_FILE));
        @unlink($this->base.'/.env');
        @rmdir($this->base.'/storage/framework');
        @rmdir($this->base.'/storage');
        @rmdir($this->base);

        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function server(string $script, string $uri): array
    {
        return [
            'SCRIPT_NAME' => $script,
            'PHP_SELF' => $script,
            'SCRIPT_FILENAME' => '/var/www'.$script,
            'REQUEST_URI' => $uri,
            'HTTP_HOST' => 'example.com',
        ];
    }

    /** @return array{0: string, 1: string, 2: bool} base, path, rewritten */
    private function after(string $script, string $uri): array
    {
        $fixed = FolderInstall::fix($this->server($script, $uri), $this->base);
        $request = new Request([], [], [], [], [], $fixed);

        return [$request->getBaseUrl(), $request->getPathInfo(), isset($fixed[FolderInstall::MARKER])];
    }

    /** @return array<string, array{string, string, string, string, bool}> */
    public static function cases(): array
    {
        return [
            // Through the root .htaccess: the folder becomes the base path.
            'a page in the folder' => ['/events/public/index.php', '/events/laura', '/events', '/laura', true],
            'the folder, no slash' => ['/events/public/index.php', '/events', '/events', '/', true],
            'the folder, with slash' => ['/events/public/index.php', '/events/', '/events', '/', true],
            'the folder and a query' => ['/events/public/index.php', '/events?x=1', '/events', '/', true],
            'an absolute-form request' => ['/events/public/index.php', 'https://example.com/events/laura?a=b', '/events', '/laura', true],
            'an encoded folder' => ['/~me/ev/public/index.php', '/%7Eme/ev/laura', '/%7Eme/ev', '/laura', true],
            'a folder with a space' => ['/my events/public/index.php', '/my%20events/laura', '/my%20events', '/laura', true],
            'a nested folder' => ['/a/b/public/index.php', '/a/b/laura/x', '/a/b', '/laura/x', true],
            // Already served at "/public": untouched.
            'a page under /public' => ['/events/public/index.php', '/events/public/laura', '/events/public', '/laura', false],
            'the old front page, no slash' => ['/events/public/index.php', '/events/public', '/events/public', '/', false],
            'the old front page and a query' => ['/events/public/index.php', '/events/public?x', '/events/public', '/', false],
            // Not this folder: untouched.
            'a sibling folder with the same start' => ['/events/public/index.php', '/eventsx/laura', '', '/eventsx/laura', false],
            // A site-root install, and a server whose document root is public/: untouched.
            'a root install' => ['/public/index.php', '/laura', '', '/laura', false],
            'a root install under /public' => ['/public/index.php', '/public/laura', '/public', '/laura', false],
            'document root on public/' => ['/index.php', '/laura', '', '/laura', false],
        ];
    }

    #[DataProvider('cases')]
    public function test_the_base_path_each_request_gets(string $script, string $uri, string $base, string $path, bool $rewritten): void
    {
        $this->assertSame([$base, $path, $rewritten], $this->after($script, $uri));
    }

    public function test_the_kill_switch_file_leaves_every_request_as_it_was(): void
    {
        touch($this->base.'/'.FolderInstall::OFF_FILE);

        $this->assertSame(['', '/events/laura', false], $this->after('/events/public/index.php', '/events/laura'));
        $this->assertFalse(FolderInstall::enabled($this->base));
    }

    public function test_the_kill_switch_line_in_env_is_read_before_the_app_boots(): void
    {
        file_put_contents($this->base.'/.env', "APP_URL=https://example.com/events/public\nES_FOLDER_FIX=false\n");
        $this->assertSame(['', '/events/laura', false], $this->after('/events/public/index.php', '/events/laura'));

        file_put_contents($this->base.'/.env', "ES_FOLDER_FIX=\"true\"\n");
        $this->assertTrue(FolderInstall::enabled($this->base));
        $this->assertSame(['/events', '/laura', true], $this->after('/events/public/index.php', '/events/laura'));
    }

    public function test_iis_requests_are_left_alone(): void
    {
        $server = $this->server('/events/public/index.php', '/events/laura') + ['UNENCODED_URL' => '/events/laura'];

        $this->assertSame($server, FolderInstall::fix($server, $this->base));
    }

    public function test_index_php_runs_the_fix_guarded(): void
    {
        $index = (string) file_get_contents(dirname(__DIR__, 2).'/public/index.php');

        // After the autoloader, before the request is captured, inside class_exists and a catch.
        $this->assertStringContainsString('use App\\Support\\FolderInstall;', $index);
        $this->assertMatchesRegularExpression(
            '/vendor\/autoload\.php.*class_exists\(FolderInstall::class\).*try \{.*FolderInstall::fix\(\$_SERVER.*catch \(Throwable\).*Request::capture\(\)/s',
            $index
        );
    }
}
