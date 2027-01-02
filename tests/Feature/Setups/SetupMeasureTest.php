<?php

namespace Tests\Feature\Setups;

use App\Models\SetupRequest;
use App\Services\Growth\GrowthExportService;
use App\Services\Marketing\HeroExperiment;
use App\Services\Setups\DescribeIt;
use App\Services\Setups\SetupTopics;
use Illuminate\Support\Facades\Cache;

/** How "Describe it" is counted: the homepage with the box under its own key, and the requests by door. */
class SetupMeasureTest extends SetupTestCase
{
    private const BROWSER = [
        'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
        'Accept-Language' => 'en-US,en;q=0.9',
        'CF-Connecting-IP' => '203.0.113.20',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.is_testing' => true, 'app.is_nexus' => true, 'app.hosted' => true, 'services.google.gemini_key' => 'test-key']);
        Cache::flush();
    }

    public function test_the_switch_moves_the_homepage_to_a_key_of_its_own_and_both_go_on_counting(): void
    {
        $off = $this->get('/')->assertOk()->assertSee('home_daylight')->assertDontSee('home_describe')->assertDontSee('es:described')->getContent();

        DescribeIt::save(true, 10);
        $this->assertSame(['home_describe'], array_keys(HeroExperiment::variants()));
        $this->assertSame(['home_describe'], array_keys(HeroExperiment::forPage()['weights']));
        $this->get('/')->assertOk()->assertSee('home_describe')->assertSee('es:described')->assertDontSee('"home_daylight"', false);

        // The page the edge still holds for ten minutes, and the one on show.
        foreach (['home_daylight', 'home_describe'] as $key) {
            $this->withHeaders(self::BROWSER)->postJson('/marketing/hero', ['variant' => $key, 'event' => 'view'])->assertNoContent();
            $this->assertDatabaseHas('marketing_experiment_stats', ['variant' => $key, 'visitors' => 1]);
        }
        $this->assertSame(['home_describe'], array_column(HeroExperiment::report()['rows'], 'key'));

        DescribeIt::save(false, 10);
        $this->assertSame(['home_daylight'], array_keys(HeroExperiment::variants()));
        $plain = fn (string $html) => preg_replace(['/nonce="[^"]*"/', '/(csrf-token" content=)"[^"]*"/'], '', $html);
        $this->assertSame($plain($off), $plain($this->get('/')->assertOk()->getContent()));
    }

    public function test_the_growth_payload_counts_requests_by_door_and_never_says_what_they_wrote(): void
    {
        $asked = $this->person();
        $this->request($asked, ['status' => SetupRequest::SENT, 'confirmed_at' => null, 'words' => 'SENTINEL words']);
        $live = $this->request($asked, ['status' => SetupRequest::LIVE, 'live_at' => now(), 'result' => ['topics' => ['till', 'other']]]);
        SetupTopics::wantMail($live, 'till', true);
        $this->request($asked, ['status' => SetupRequest::HELD, 'door' => 'flyer', 'email' => 'sentinel@example.com']);

        $data = app(GrowthExportService::class)->build(now()->subDays(30), now(), now()->subDays(60), now()->subDays(31));
        $month = now()->format('Y-m');
        $this->assertSame([
            ['month' => $month, 'door' => 'flyer', 'sent' => 1, 'confirmed' => 1, 'ready' => 0, 'live' => 0, 'held' => 1, 'refused' => 0, 'failed' => 0],
            ['month' => $month, 'door' => 'words', 'sent' => 2, 'confirmed' => 1, 'ready' => 1, 'live' => 1, 'held' => 0, 'refused' => 0, 'failed' => 0],
        ], $data['setup_requests']['by_month']);
        $this->assertSame([
            ['topic' => 'other', 'requests' => 1, 'requests_30d' => 1, 'want_mail' => 0],
            ['topic' => 'till', 'requests' => 1, 'requests_30d' => 1, 'want_mail' => 1],
        ], $data['setup_requests']['topics']);
        $this->assertStringNotContainsStringIgnoringCase('sentinel', (string) json_encode($data));
    }
}
