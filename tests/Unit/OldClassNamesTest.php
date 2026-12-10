<?php

namespace Tests\Unit;

use App\Models\BoostPartner;
use App\Services\Accounts\SpamWatch;
use App\Services\Promotions\BoostPartnerAdminNotifier;
use App\Support\OldClassNames;
use App\Support\RetiredServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Laravel\SerializableClosure\SerializableClosure;
use ReflectionClass;
use ReflectionFunction;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * What an update leaves behind that names a class where it used to be still finds it
 * (App\Support\OldClassNames).
 */
class OldClassNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_class_is_found_by_the_name_it_had(): void
    {
        $this->assertSame(SpamWatch::class, (new ReflectionClass('App\\Services\\SpamWatch'))->getName());
        $this->assertSame('App\\Services\\Docs\\HelpUtils', (new ReflectionClass('App\\Utils\\HelpUtils'))->getName());
        $this->assertFalse(class_exists('App\\Utils\\NeverThere'));
        $this->assertFalse(class_exists('App\\Services\\Utils\\SpamWatch'));
        // A class in its place is Composer's to find.
        $this->assertSame('App\\Utils\\UrlUtils', (new ReflectionClass('App\\Utils\\UrlUtils'))->getName());
    }

    /**
     * The process that updates from v1.0.140-149 runs this version's migrations with Composer's old
     * autoloader and no OldClassNames, which is registered by a provider it booted without.
     */
    public function test_a_past_migration_finds_its_class_in_the_process_of_an_older_version(): void
    {
        $code = <<<'PHP'
            set_error_handler(fn ($level, $message) => throw new ErrorException($message));
            require $argv[1];
            foreach (['App\Utils\EdgeAddress', 'App\Utils\ScheduleTypeLabel'] as $name) {
                echo (new ReflectionClass($name))->getName(), ' ';
            }
            // And beside OldClassNames, whichever name is asked for first, nothing is declared twice.
            App\Support\OldClassNames::register();
            class_exists('App\Services\Accounts\EdgeAddress') && class_exists('App\Utils\EdgeAddress') && print 'once';
            PHP;

        $process = new Process([PHP_BINARY, '-r', $code, '--', base_path('vendor/autoload.php')]);
        $process->run();

        $this->assertSame('App\Services\Accounts\EdgeAddress App\Services\Schedules\ScheduleTypeLabel once', $process->getOutput(), $process->getErrorOutput());
    }

    /** Found by its short name alone, so there can be only one of it. */
    public function test_no_two_folders_hold_a_class_of_the_same_name(): void
    {
        $names = array_map('basename', glob(app_path('Services/*/*.php')));

        $this->assertSame([], array_keys(array_filter(array_count_values($names), fn ($n) => $n > 1)));
    }

    public function test_a_view_compiled_before_the_update_still_draws(): void
    {
        $compiled = Blade::compileString('{{ \\App\\Utils\\PlatformCurrency::code() }}');

        ob_start();
        eval('?>'.$compiled);

        $this->assertSame(platform_currency(), ob_get_clean());
    }

    /** The mail an update finds in the queue, with the class under the name it was queued by. */
    public function test_a_closure_queued_before_the_update_still_runs(): void
    {
        $old = 'App\\Services\\BoostPartnerAdminNotifier';
        $queued = null;
        Queue::fake();

        (new BoostPartnerAdminNotifier)->awaitingConfirmation(new BoostPartner(['ad_account_business_name' => 'Acme']));
        Queue::assertPushed(CallQueuedClosure::class, function ($job) use (&$queued) {
            $queued = $job;

            return true;
        });

        // Unsigned, so that the test may put the old name in.
        $payload = serialize(SerializableClosure::unsigned($queued->closure->getClosure()));
        $was = strlen(BoostPartnerAdminNotifier::class).':"'.BoostPartnerAdminNotifier::class.'"';
        $this->assertStringContainsString($was, $payload, 'A queued closure no longer names its class, so this test can go.');

        $closure = unserialize(str_replace($was, strlen($old).':"'.$old.'"', $payload))->getClosure();

        $this->assertSame(BoostPartnerAdminNotifier::class, (new ReflectionFunction($closure))->getClosureScopeClass()->getName());
        $closure();
    }

    /**
     * A release never writes bootstrap/cache, and Laravel trusts the package list it finds there,
     * building every provider it names before any of the app's own. One cached before the update
     * still names codedge/laravel-selfupdater, which v1.0.155 dropped: the app boots all the same,
     * with a provider that does nothing in its place.
     */
    public function test_a_package_list_cached_before_the_update_still_boots(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('vendor/codedge'), 'the package is not installed, so this proves something');
        $cache = sys_get_temp_dir().'/old-package-list-'.bin2hex(random_bytes(6));
        mkdir($cache);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($cache));
        file_put_contents($cache.'/packages.php', '<?php return '.var_export([
            'codedge/laravel-selfupdater' => ['providers' => ['Codedge\Updater\UpdaterServiceProvider'], 'aliases' => ['Updater' => 'Codedge\Updater\UpdaterFacade']],
        ], true).';');

        $code = <<<'PHP'
            require $argv[1].'/vendor/autoload.php';
            $app = require $argv[1].'/bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            echo implode(',', array_keys(array_filter($app->getLoadedProviders(), fn ($loaded, $name) => str_contains($name, 'Retired') || str_contains($name, 'Codedge'), ARRAY_FILTER_USE_BOTH)));
            PHP;

        $process = new Process([PHP_BINARY, '-r', $code, '--', base_path()], null, [
            'APP_PACKAGES_CACHE' => $cache.'/packages.php',
            'APP_SERVICES_CACHE' => $cache.'/services.php',
        ]);
        $process->run();

        $this->assertSame(RetiredServiceProvider::class, $process->getOutput(), $process->getErrorOutput());
    }

    public function test_it_is_registered_once(): void
    {
        OldClassNames::register();
        OldClassNames::register();

        $this->assertCount(1, array_filter(spl_autoload_functions(), fn ($f) => $f === [OldClassNames::class, 'load']));
    }
}
