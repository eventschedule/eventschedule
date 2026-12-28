<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * One address cannot take the whole server (the outage of 2026-12-28), and nobody else is refused
 * for it: not another visitor, not a search engine, not an install whose proxy hides the visitors.
 */
class LimitGuestPagesTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36';

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.guest_pages_per_minute' => 3]);
        $this->travelTo(now()->startOfMinute());
        $this->role = $this->createRole($this->createOwner());
    }

    private function open(?string $address, string $agent = self::BROWSER, array $query = [], array $headers = []): TestResponse
    {
        return $this->get(route('role.view_guest', ['subdomain' => $this->role->subdomain] + $query, false),
            array_filter(['do-connecting-ip' => $address, 'User-Agent' => $agent]) + $headers);
    }

    public function test_an_address_that_opens_too_many_pages_waits_a_minute_and_nobody_else_does(): void
    {
        foreach (range(1, 3) as $page) {
            $this->open('203.0.113.7')->assertOk();
        }

        // Another browser's name is the same address.
        $refused = $this->open('203.0.113.7', 'Mozilla/5.0 (X11; Linux x86_64; rv:124.0) Gecko/20100101 Firefox/124.0')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '60')
            ->assertSee('Please wait a minute');
        $this->assertStringContainsString('no-store', $refused->headers->get('Cache-Control'));
        $this->assertSame([], $refused->headers->getCookies(), 'A refusal starts no session.');

        $this->open('203.0.113.8')->assertOk();

        $this->travel(61)->seconds();
        $this->open('203.0.113.7')->assertOk();
    }

    public function test_event_pages_count_with_schedule_pages(): void
    {
        $event = $this->createEvent($this->role);
        $url = $event->getGuestUrl($this->role->subdomain);
        $headers = ['do-connecting-ip' => '203.0.113.7', 'User-Agent' => self::BROWSER];

        $this->open('203.0.113.7')->assertOk();
        $this->get($url, $headers)->assertOk();
        $this->get($url, $headers)->assertOk();
        $this->get($url, $headers)->assertStatus(429);
    }

    public function test_an_ipv6_network_is_one_visitor(): void
    {
        foreach (range(1, 3) as $host) {
            $this->open('2001:db8:1:2::'.$host)->assertOk();
        }

        $this->open('2001:db8:1:2:ffff::9')->assertStatus(429);
        $this->open('2001:db8:1:3::1')->assertOk();
    }

    public function test_a_search_engine_has_more_room(): void
    {
        $google = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

        foreach (range(1, 15) as $page) {
            $this->open('66.249.66.1', $google)->assertOk();
        }

        $this->open('66.249.66.1', $google)->assertStatus(429);
    }

    public function test_without_the_visitors_own_address_or_a_limit_nobody_is_refused(): void
    {
        foreach (range(1, 5) as $page) {
            $this->open(null)->assertOk();
            $this->open('not an address')->assertOk();
        }

        config(['app.guest_pages_per_minute' => 0]);
        foreach (range(1, 5) as $page) {
            $this->open('203.0.113.7')->assertOk();
        }
    }

    public function test_only_pages_are_counted(): void
    {
        $headers = ['do-connecting-ip' => '203.0.113.7', 'User-Agent' => self::BROWSER];
        foreach (range(1, 6) as $call) {
            $this->get(route('role.calendar_events', ['subdomain' => $this->role->subdomain], false), $headers);
            $this->get(route('login', [], false), $headers);
        }

        $this->open('203.0.113.7')->assertOk();
    }

    public function test_the_refusal_speaks_the_visitors_language(): void
    {
        foreach (range(1, 3) as $page) {
            $this->open('203.0.113.7');
        }

        $this->open('203.0.113.7', headers: ['Accept-Language' => 'he-IL,he;q=0.9'])->assertStatus(429)
            ->assertSee('dir="rtl"', false)->assertSee(__('messages.too_many_attempts', [], 'he'));
        $this->open('203.0.113.7', query: ['lang' => 'de'], headers: ['Accept-Language' => 'he'])->assertSee(__('messages.too_many_attempts', [], 'de'));
    }

    public function test_it_is_logged_once_a_minute_without_the_address(): void
    {
        Log::spy();
        foreach (range(1, 7) as $page) {
            $this->open('203.0.113.7');
        }

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context = []) => $message === 'Guest page limit reached'
            && ! str_contains(json_encode($context), '203.0.113.7'));
    }

    public function test_a_cache_that_fails_refuses_nobody(): void
    {
        Cache::partialMock()->shouldReceive('add')->withArgs(fn ($key) => str_starts_with((string) $key, 'guest-pages|'))->andThrow(new \RuntimeException('cache down'));

        foreach (range(1, 5) as $page) {
            $this->open('203.0.113.7')->assertOk();
        }
    }

    public function test_the_limit_is_on_for_the_nexus_and_off_elsewhere(): void
    {
        $this->assertStringContainsString("env('APP_URL')) ? 120 : 0)", file_get_contents(config_path('app.php')));
    }
}
