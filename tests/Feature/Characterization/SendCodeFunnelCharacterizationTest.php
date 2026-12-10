<?php

namespace Tests\Feature\Characterization;

use App\Models\MarketingDailyStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pins the filters on the two code counters sendVerificationCode() keeps (RegisteredUserController,
 * signup_code_requests for the sign-up page and guest_submit_code_requests for the submit page),
 * ahead of the count becoming a step of its own: a bot's user agent and a request no browser would
 * send are not counted, and one visitor asking twice in a day is counted once. Each refusal is set
 * beside the same request from a browser, which is counted, so a request that simply failed cannot
 * pass for a filter.
 */
class SendCodeFunnelCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    private function stat(string $column): int
    {
        return (int) (MarketingDailyStat::where('date', now()->toDateString())->value($column) ?? 0);
    }

    private function browser(string $ip, array $overrides = []): array
    {
        return array_merge([
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120 Safari/537.36',
            'HTTP_ACCEPT' => 'text/html,application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9',
            'HTTP_CF_CONNECTING_IP' => $ip,
        ], $overrides);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function doors(): array
    {
        return [
            'sign-up page' => ['sign_up.send_code', 'signup_code_requests'],
            'submit page' => ['event.guest_send_code', 'guest_submit_code_requests'],
        ];
    }

    private function ask(string $route, string $email, array $headers)
    {
        $url = $route === 'sign_up.send_code' ? route($route) : route($route, ['subdomain' => 'a-venue']);

        return $this->postJson($url, ['email' => $email], $headers)->assertOk();
    }

    #[DataProvider('doors')]
    public function test_a_bot_is_not_counted(string $route, string $column): void
    {
        $this->ask($route, 'bot@eventschedule-test.org', $this->browser('203.0.113.20', ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; SomeCrawler/2.1; +http://crawler.test/bot)']));
        $this->assertSame(0, $this->stat($column));

        $this->ask($route, 'person@eventschedule-test.org', $this->browser('203.0.113.21'));
        $this->assertSame(1, $this->stat($column));
    }

    #[DataProvider('doors')]
    public function test_a_request_no_browser_sends_is_not_counted(string $route, string $column): void
    {
        $this->ask($route, 'odd@eventschedule-test.org', $this->browser('203.0.113.30', ['HTTP_ACCEPT_LANGUAGE' => '']));
        $this->assertSame(0, $this->stat($column));

        $this->ask($route, 'person@eventschedule-test.org', $this->browser('203.0.113.31'));
        $this->assertSame(1, $this->stat($column));
    }

    #[DataProvider('doors')]
    public function test_one_visitor_is_counted_once_a_day(string $route, string $column): void
    {
        $this->ask($route, 'first@eventschedule-test.org', $this->browser('203.0.113.40'));
        $this->ask($route, 'second@eventschedule-test.org', $this->browser('203.0.113.40'));
        $this->assertSame(1, $this->stat($column));

        $this->ask($route, 'third@eventschedule-test.org', $this->browser('203.0.113.41'));
        $this->assertSame(2, $this->stat($column));
    }
}
