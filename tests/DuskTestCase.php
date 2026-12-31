<?php

namespace Tests;

use App\Models\Setting;
use Closure;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Exception\NoAlertOpenException;
use Facebook\WebDriver\Exception\NoSuchAlertException;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\Exception\UnexpectedAlertOpenException;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Facebook\WebDriver\WebDriverBy;
use Illuminate\Support\Collection;
use Laravel\Dusk\Browser;
use Laravel\Dusk\OperatingSystem;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

abstract class DuskTestCase extends BaseTestCase
{
    /**
     * Keep /admin/realtime off in the served app. Both Dusk configs set IS_NEXUS=true, where it
     * defaults ON, and turning it on shows the cookie banner - fixed to the bottom corner, where
     * WebDriver scrolls the element it is about to click, so it can intercept clicks no journey was
     * written to expect (GeneralTest and TicketTest happen to pass either way; this keeps every
     * journey on the page it was written against). After parent::setUp(), because
     * DatabaseTruncation empties `settings` there (and its afterTruncatingDatabase() hook is skipped
     * on the first test, which runs migrate:fresh instead). Setting::set() also clears the cached
     * map the served app reads.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('realtime_enabled', '0');
    }

    /**
     * A page with none of the app on it: a box to type into and a button that marks itself pressed.
     */
    private const INPUT_PROBE_PAGE = 'data:text/html;charset=utf-8,'
        .'%3Cinput%20id%3D%22p%22%3E%3Cbutton%20id%3D%22b%22%20onclick%3D%22this.dataset.hit%3D1%22%3Eb%3C%2Fbutton%3E';

    /** PHPUnit makes a new instance per test method, so this is "probed in this test yet". */
    private bool $inputProbed = false;

    /**
     * Check that WebDriver input reaches the page before a test drives it, and replace a Chrome
     * session where it does not.
     *
     * A session can have its input dead: pages load, script() runs and Vue mounts, but click(),
     * type() and the Actions API go nowhere, with no error, and each journey reads as an app bug: a
     * typed plan name that "never saved", seats that were "never held". A one-major driver gap does
     * it (below), and so did Chrome's own password dialog until CHROME_PREFERENCES turned it off
     * (SeatingTest, 6 of 10 on 2026-10-15 and 8 of 10 on 2026-10-17, run 39049248104).
     * setupTestAccount()'s repair of the sign-up fields hides it at the start of every journey, so
     * nothing fails until the first type() with no repair behind it.
     *
     * The probe types and clicks on a data: page, so a failure there cannot be the app's doing and
     * replacing the browser cannot hide an app bug. It runs on the first browse() of each test
     * only: VenueMapJourneyTest and the event form journeys call browse() again mid-test and carry
     * on from the page they are on. A page the last test left unsaved may ask before it lets go,
     * which the probe answers, as the next test's own visit() would have to.
     */
    protected function createBrowsersFor(Closure $callback)
    {
        $browsers = parent::createBrowsersFor($callback);

        if ($this->inputProbed) {
            return $browsers;
        }

        $this->inputProbed = true;

        if (($dead = static::deadInput($browsers)) === null) {
            return $browsers;
        }

        fwrite(STDERR, "\nWebDriver input reached nothing on a blank page ({$dead}); replacing this Chrome session.\n");

        static::closeAll();
        $browsers = parent::createBrowsersFor($callback);

        if (($dead = static::deadInput($browsers)) !== null) {
            $this->fail(
                "WebDriver input reached nothing on a blank page in two Chrome sessions running ({$dead}). "
                .'This is the browser, not the app: see guardAgainstChromeDriverDrift() and createBrowsersFor() in tests/DuskTestCase.php.'
            );
        }

        return $browsers;
    }

    /** Why the first browser of `$browsers` whose input is dead is dead, or null if none is. */
    private static function deadInput(Collection $browsers): ?string
    {
        foreach ($browsers as $browser) {
            if (($dead = static::probeInput($browser->driver)) !== null) {
                return $dead;
            }
        }

        return null;
    }

    private static function probeInput(RemoteWebDriver $driver): ?string
    {
        try {
            for ($attempt = 0; $attempt < 2; $attempt++) {
                try {
                    $driver->get(self::INPUT_PROBE_PAGE);

                    if (str_starts_with($driver->getCurrentURL(), 'data:')) {
                        break;
                    }
                } catch (UnexpectedAlertOpenException) {
                    // The beforeunload prompt of a page left with unsaved changes.
                }

                try {
                    $driver->switchTo()->alert()->accept();
                } catch (NoSuchAlertException|NoAlertOpenException) {
                }
            }

            $driver->findElement(WebDriverBy::id('p'))->sendKeys('probe');
            $driver->findElement(WebDriverBy::id('b'))->click();

            $seen = $driver->executeScript('return { typed: document.getElementById("p").value, clicked: document.getElementById("b").dataset.hit === "1" };');
        } catch (Throwable $e) {
            return get_class($e).': '.strtok($e->getMessage(), "\n");
        }

        if (($seen['typed'] ?? null) === 'probe' && ($seen['clicked'] ?? false) === true) {
            return null;
        }

        return 'typed '.json_encode($seen['typed'] ?? null).', click '.(($seen['clicked'] ?? false) ? 'arrived' : 'did not arrive');
    }

    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail()) {
            static::guardAgainstChromeDriverDrift();

            static::startChromeDriver(['--port=9515']);
        }
    }

    /**
     * Refuse to run when ChromeDriver and Chrome are a major version apart.
     *
     * A TWO-major gap is loud: ChromeDriver refuses the session and every test dies on
     * SessionNotCreatedException. docs/TEST_COVERAGE.md records that happening at driver v147
     * against Chrome v149.
     *
     * A ONE-major gap is not. The session IS created, pages load, navigation works, script()
     * runs and Vue mounts - but ChromeDriver's synthesized input quietly goes nowhere, so
     * click(), type() and the Actions API all become silent no-ops while everything driven
     * through script() keeps working. SeatingTest lost 7 of its 10 journeys to that on Chrome
     * 153 against ChromeDriver 152, and every one of them read as an app bug: a plan name that
     * "never saved", a section that "did not move", seats that "were never held".
     *
     * Chrome auto-updates and the vendored binary does not, so a dev machine drifts into this
     * about every four weeks. CI never sees it - .github/workflows/test.yml runs
     * `dusk:chrome-driver --detect` on every run, which is also the fix here.
     *
     * Anything this cannot determine is skipped rather than failed: a remote driver, a Chrome
     * installed somewhere Dusk does not look, a binary that will not answer --version. The
     * guard must never itself be the reason a suite fails.
     */
    protected static function guardAgainstChromeDriverDrift(): void
    {
        // Read the raw layers rather than env(): this runs in a #[BeforeClass] hook, before
        // setUp() has booted the application that would have loaded .env.
        $remote = $_SERVER['DUSK_DRIVER_URL'] ?? $_ENV['DUSK_DRIVER_URL'] ?? getenv('DUSK_DRIVER_URL');

        if (! empty($remote)) {
            return;
        }

        $driver = static::chromeDriverMajorVersion();
        $chrome = static::chromeMajorVersion();

        if ($driver === null || $chrome === null || $driver === $chrome) {
            return;
        }

        throw new RuntimeException(
            "Chrome is {$chrome} but ChromeDriver is {$driver}. Across that gap WebDriver input "
            .'(click, type, drag) silently does nothing, so the browser tests fail as though the '
            ."app were broken.\nRun: php artisan dusk:chrome-driver --detect"
        );
    }

    /**
     * The major version of the ChromeDriver binary Dusk is about to start.
     *
     * buildChromeProcess() is Dusk's own resolution, so this asks the exact binary that will be
     * launched - including a useChromedriver() override - rather than guessing at a path.
     */
    protected static function chromeDriverMajorVersion(): ?int
    {
        try {
            $process = static::buildChromeProcess(['--version']);
            $process->run();

            return static::majorVersionIn($process->getOutput());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The major version of the installed Chrome, found the way dusk:chrome-driver --detect finds it.
     */
    protected static function chromeMajorVersion(): ?int
    {
        try {
            $commands = OperatingSystem::chromeVersionCommands(OperatingSystem::id());
        } catch (Throwable) {
            return null;
        }

        foreach ($commands as $command) {
            $process = Process::fromShellCommandline($command);
            $process->run();

            if ($major = static::majorVersionIn($process->getOutput())) {
                return $major;
            }
        }

        return null;
    }

    /**
     * Pull the leading number out of a "153.0.8010.48" anywhere in the output.
     *
     * The same pattern ChromeDriverCommand::detectChromeVersion() uses, which is what makes this
     * work on the Windows `reg query` output as well as on a --version line.
     */
    protected static function majorVersionIn(string $output): ?int
    {
        preg_match('/(\d+)(\.\d+){3}/', $output, $matches);

        return isset($matches[1]) ? (int) $matches[1] : null;
    }

    /**
     * The switches Puppeteer and Playwright start every Chrome with, for the input they deliver.
     *
     * They were added on 2026-11-30 for the input CI kept losing, and did not stop it: that was the
     * dialog CHROME_PREFERENCES turns off, below. Each closes another way to lose input.
     *
     * Without --allow-pre-commit-input, Chrome drops input that reaches a page before its first
     * compositor commit, and a busy runner can hold that commit back (paint holding keeps the old
     * page on screen until the new one paints). The backgrounding switches keep a headless page that
     * Chrome judges hidden or occluded drawing frames, and --disable-dev-shm-usage stops a small
     * /dev/shm on the Linux runners starving the renderer. None of them changes what the app does.
     */
    private const AUTOMATION_ARGUMENTS = [
        '--allow-pre-commit-input',
        '--disable-features=PaintHolding',
        '--disable-background-timer-throttling',
        '--disable-backgrounding-occluded-windows',
        '--disable-renderer-backgrounding',
        '--disable-ipc-flooding-protection',
        '--disable-hang-monitor',
        '--disable-dev-shm-usage',
    ];

    /**
     * Do a step that needs real input, and wait for the step's own answer. When the answer never
     * comes AND the page says no real input ever reached it, load the page afresh and do the step
     * once more.
     *
     * The Chrome switches above made a lost input rare, not impossible: on 2026-11-30 CartTest's
     * typed buyer was lost once more, on a page loaded ten seconds earlier, with the input probe
     * of createBrowsersFor() passed and every earlier step of the same test typed. Its
     * `-input.json` said `hasBeenActive: false` with the cursor in the field, which is the browser
     * dropping the keystrokes and not the app ignoring them, since a keydown is what activates a
     * page. Nothing a test does on that page brings its input back, and a new page is the smallest
     * thing that does, so `$again` loads it (and sets up whatever the step needs on it).
     *
     * Only on that evidence: an answer that did not come on a page that DID take input is the
     * app's failure, and is left for the test's own check to report. Each retry is written to
     * STDERR, so the CI log says how often Chrome still loses input.
     */
    protected function withRealInput(Browser $browser, Closure $step, string $answer, Closure $again, int $seconds = 5): void
    {
        $step($browser);

        try {
            $browser->waitUntil($answer, $seconds);

            return;
        } catch (TimeoutException) {
        }

        [$activated, $url] = $browser->script('return [navigator.userActivation ? navigator.userActivation.hasBeenActive : null, location.href];')[0];

        if ($activated !== false) {
            return;
        }

        fwrite(STDERR, "\n".static::class.': real input never reached '.$url.'; loading it again and repeating the step.'."\n");

        $again($browser);
        $step($browser);
    }

    /**
     * Beside the screenshot of a failure, what the page knew about input: whether any real input
     * ever reached it (`userActivation.hasBeenActive`), whether it was visible and focused, and when
     * it first painted. A lost WebDriver input and an app that ignored it look the same on a
     * screenshot; this says which it was.
     */
    protected function captureFailuresFor($browsers)
    {
        parent::captureFailuresFor($browsers);

        $browsers->each(function ($browser, $key) {
            try {
                $seen = $browser->driver->executeScript('return {
                    url: location.href,
                    hasBeenActive: navigator.userActivation ? navigator.userActivation.hasBeenActive : null,
                    visibilityState: document.visibilityState,
                    hasFocus: document.hasFocus(),
                    activeElement: document.activeElement ? (document.activeElement.id || document.activeElement.tagName) : null,
                    paint: performance.getEntriesByType("paint").map(function (e) { return [e.name, Math.round(e.startTime)]; }),
                    sinceLoad: Math.round(performance.now()),
                };');
                $seen['windows'] = count($browser->driver->getWindowHandles());
            } catch (Throwable $e) {
                $seen = ['error' => get_class($e).': '.strtok($e->getMessage(), "\n")];
            }

            $dir = Browser::$storeConsoleLogAt;
            if ($dir && is_dir($dir)) {
                file_put_contents($dir.'/'.$this->getCallerName().'-'.$key.'-input.json', json_encode($seen, JSON_PRETTY_PRINT));
            }
        });
    }

    /**
     * Chrome's own settings for the test browser: its check of a submitted password against known
     * breaches is off.
     *
     * After every sign-up Chrome asks Google whether that email and password are in a breach. Often
     * the answer is 429 and nothing happens. When it is "breached", as "test@gmail.com" with
     * "password" would be, Chrome opens its "Change your password" dialog over the tab, and a tab
     * under such a dialog takes no input at all: click(), type() and the Actions API go nowhere with
     * no error, while script() and Vue go on working. The dialog outlives every
     * navigation to the same host, a screenshot of the page does not show it, and Chrome opens it
     * once per session, so one test of a file lost its input and the rest of the file passed
     * (SeatingTest twice on 2026-12-31). Answered "breached" on purpose, the designer and the
     * sold-seat journeys failed every time on the lines they failed on in CI.
     */
    private const CHROME_PREFERENCES = [
        'profile.password_manager_leak_detection' => false,
    ];

    protected function chromeOptions(): ChromeOptions
    {
        return (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            ...self::AUTOMATION_ARGUMENTS,
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all())->setExperimentalOption('prefs', self::CHROME_PREFERENCES);
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $this->chromeOptions()
            )
        );
    }
}
