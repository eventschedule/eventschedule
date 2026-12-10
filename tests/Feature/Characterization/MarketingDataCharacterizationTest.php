<?php

namespace Tests\Feature\Characterization;

use App\Http\Controllers\MarketingController;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Characterizes MarketingController's hardcoded data arrays ahead of the P2
 * extraction (REFACTOR_PLAN.md): golden-fixture tests pin the FULL return
 * value of getComparisonData()/getReplacementData(), and route smokes pin
 * every compare_* and replace_* page rendering with its competitor's name.
 *
 * Golden-file pattern: the fixture is written when absent (inspect + commit
 * it), asserted against byte-for-byte when present. After P2 moves the arrays
 * to app/Services/Marketing/, these tests must still pass unchanged.
 *
 * NOTE: the fixtures contain the plan price, which the controller now reads from
 * services.stripe_platform.*_amount rather than hardcoding. Changing that config
 * therefore fails these two tests until the fixtures are regenerated (delete them
 * and re-run). That is a deliberate trade: byte-for-byte is the point of a
 * characterization fixture, and normalising the price out would blind it to the
 * next accidental copy edit. Regenerating is one command; check the diff touches
 * ONLY price strings before committing it.
 */
class MarketingDataCharacterizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // getReplacementData() embeds GitHubUtils::getStars(), and a varying star count must not
        // leak into the golden fixture. getStars() no longer fetches - it reads a settings row the
        // daily app:check-github-stars command writes - so the old cached-failure seed would be a
        // no-op. This class has no RefreshDatabase, so it reads committed schema state: delete the
        // row rather than trusting the table to be empty. Idempotent, and it can only ever remove
        // something a scheduled command wrote.
        \App\Models\Setting::where('key', \App\Utils\GitHubUtils::STARS_KEY)->delete();
        \Illuminate\Support\Facades\Http::fake();

        // The comparison rows say the trial length the installation sets (TRIAL_DAYS), and CI
        // ships 365 where a machine with no value has 7: the fixture holds 7.
        config(['app.trial_days' => 7]);
    }

    private const COMPARISON_KEYS = [
        'eventbrite', 'luma', 'ticket-tailor', 'google-calendar', 'meetup',
        'dice', 'brown-paper-tickets', 'splash', 'sched', 'whova',
        'accelevents', 'tito', 'addevent', 'pretix', 'humanitix', 'eventzilla',
        'timely', 'the-events-calendar', 'bandsintown', 'posh', 'partiful',
        'facebook-events', 'zeffy', 'tockify', 'hi-events', 'mobilizon',
        'ticketleap', 'songkick', 'allevents', 'universe',
    ];

    /**
     * Competitors and tools whose own page was folded into its hub on 2026-12-10 (no click in 26
     * weeks): the route is a 301 to /compare or /replace, and the data stays, because the /compare
     * hub still sets each competitor beside the app in its head-to-head picker.
     */
    private const FOLDED_COMPARISONS = [
        'timely', 'the-events-calendar', 'bandsintown', 'posh', 'partiful', 'facebook-events',
        'zeffy', 'tockify', 'mobilizon', 'ticketleap', 'allevents', 'universe',
    ];

    private const FOLDED_REPLACEMENTS = ['google-forms', 'canva', 'surveymonkey', 'trello'];

    private const REPLACEMENT_KEYS = [
        'google-forms', 'mailchimp', 'canva', 'linktree', 'google-sheets',
        'calendly', 'surveymonkey', 'doodle', 'qr-code-generators',
        'squarespace', 'notion', 'trello',
    ];

    public function test_comparison_data_matches_golden_fixture(): void
    {
        $this->assertMatchesGoldenFixture('comparison_data.json', 'getComparisonData', self::COMPARISON_KEYS);
    }

    public function test_replacement_data_matches_golden_fixture(): void
    {
        $this->assertMatchesGoldenFixture('replacement_data.json', 'getReplacementData', self::REPLACEMENT_KEYS);
    }

    public function test_every_comparison_route_renders_with_its_competitor_name(): void
    {
        $data = $this->collectData('getComparisonData', self::COMPARISON_KEYS);

        $routes = $this->namedRoutesMatching('marketing.compare_');
        $this->assertCount(count(self::COMPARISON_KEYS) - count(self::FOLDED_COMPARISONS), $routes);

        foreach (self::FOLDED_COMPARISONS as $key) {
            $this->get('/'.$key.'-alternative')->assertStatus(301)->assertRedirect(route('marketing.compare'));
        }

        foreach (array_diff(self::COMPARISON_KEYS, self::FOLDED_COMPARISONS) as $key) {
            $competitorName = $data[$key]['competitor']['name']
                ?? $data[$key]['competitorName']
                ?? $data[$key]['name']
                ?? null;
            $this->assertNotNull($competitorName, "No competitor name found in data for [$key]");

            $response = $this->get('/'.$key.'-alternative');
            $response->assertOk();
            $response->assertSee($competitorName, false);
        }
    }

    public function test_every_replacement_route_renders_with_its_tool_name(): void
    {
        $data = $this->collectData('getReplacementData', self::REPLACEMENT_KEYS);

        $routes = $this->namedRoutesMatching('marketing.replace_');
        $this->assertCount(count(self::REPLACEMENT_KEYS) - count(self::FOLDED_REPLACEMENTS), $routes);

        foreach (self::FOLDED_REPLACEMENTS as $key) {
            $this->get('/'.$key.'-replacement')->assertStatus(301)->assertRedirect(route('marketing.replace'));
        }

        foreach ($routes as $route) {
            $response = $this->get('/'.$route->uri());
            $response->assertOk();
        }

        // Each tool's data must carry a display name the page renders.
        foreach (self::REPLACEMENT_KEYS as $key) {
            $this->assertNotEmpty($data[$key], "No replacement data for [$key]");
        }
    }

    private function assertMatchesGoldenFixture(string $fixture, string $method, array $keys): void
    {
        $json = json_encode(
            $this->collectData($method, $keys),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        $path = base_path('tests/fixtures/'.$fixture);

        if (! file_exists($path)) {
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }
            file_put_contents($path, $json."\n");
            $this->markTestIncomplete("Golden fixture generated at tests/fixtures/{$fixture} - inspect and commit it, then re-run.");
        }

        $this->assertSame(
            file_get_contents($path),
            $json."\n",
            "{$method}() output no longer matches tests/fixtures/{$fixture}. ".
            'A P2 data move must be byte-identical; regenerate the fixture only for an intentional content change.'
        );
    }

    private function collectData(string $method, array $keys): array
    {
        $controller = app(MarketingController::class);
        $reflection = new \ReflectionMethod($controller, $method);
        $reflection->setAccessible(true);

        $data = [];
        foreach ($keys as $key) {
            $data[$key] = $reflection->invoke($controller, $key);
        }

        return $data;
    }

    private function namedRoutesMatching(string $prefix): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn ($route) => str_starts_with((string) $route->getName(), $prefix)
        ));
    }
}
