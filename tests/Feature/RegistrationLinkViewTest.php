<?php

namespace Tests\Feature;

use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\AnalyticsUtmDaily;
use App\Models\MarketingDailyStat;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A view with no page to report it: an event's address with a slash goes straight to its
 * registration link, so the server counts the visit from the visitor's own request, as the two
 * request forms count theirs. (A page that opens reports itself: GuestViewBeaconTest.)
 */
class RegistrationLinkViewTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1';

    private Role $role;

    private string $address;

    protected function setUp(): void
    {
        parent::setUp();
        // Selfhost, as CI runs: a hosted install sends the app host's slash to the clean address first.
        config(['app.hosted' => false]);
        $this->role = $this->createRole($this->createOwner(), 'venue', ['direct_registration' => true]);
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id, 'registration_url' => 'https://tickets.example.org/e/44']);
        $this->address = $this->guestEventUrl($this->role, $event);
    }

    private function browser(array $with = []): array
    {
        return $with + [
            'HTTP_USER_AGENT' => self::PHONE, 'HTTP_ACCEPT' => 'text/html,application/xhtml+xml', 'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9',
            'HTTP_CF_CONNECTING_IP' => '203.0.113.60', 'REMOTE_ADDR' => '203.0.113.60',
        ];
    }

    private function open(string $query = '?ref=flyer', array $with = []): void
    {
        $this->call('GET', $this->address.'/'.$query, server: $this->browser($with))->assertRedirect('https://tickets.example.org/e/44');
    }

    private function views(): int
    {
        return (int) AnalyticsDaily::where('role_id', $this->role->id)->sum('mobile_views');
    }

    public function test_it_is_filed_under_where_the_visitor_came_from(): void
    {
        $this->open('?utm_campaign=spring', ['HTTP_REFERER' => 'https://www.google.com/']);

        $this->assertSame(1, $this->views(), 'one visit, on a phone');
        $this->assertSame(['search'], AnalyticsReferrersDaily::where('role_id', $this->role->id)->pluck('source')->all());
        $this->assertSame(['spring'], AnalyticsUtmDaily::where('role_id', $this->role->id)->where('param_type', 'campaign')->pluck('param_value')->all());
    }

    public function test_a_robot_and_a_request_no_browser_makes_are_not_visits(): void
    {
        $this->open(with: ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)']);
        $this->open(with: ['HTTP_ACCEPT_LANGUAGE' => '']);
        $this->open(with: ['HTTP_ACCEPT' => '*/*']);
        $this->assertSame(0, $this->views());

        $this->open();
        $this->assertSame(1, $this->views());
    }

    public function test_one_address_counts_ten_times_a_day(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->open();
        }
        $this->assertSame(10, $this->views());

        $this->open(with: ['HTTP_CF_CONNECTING_IP' => '203.0.113.61', 'REMOTE_ADDR' => '203.0.113.61']);
        $this->assertSame(11, $this->views());
    }

    /** "Submit your event" and the booking form count a visitor by the same signs. */
    public function test_a_request_form_counts_only_what_a_browser_opened(): void
    {
        $curator = $this->createCurator($this->createOwner(), ['accept_requests' => true, 'require_account' => true]);
        $url = route('event.guest_submit', ['subdomain' => $curator->subdomain]);
        $count = fn () => (int) (MarketingDailyStat::where('date', now()->toDateString())->value('guest_submit_views') ?? 0);

        $this->call('GET', $url, server: $this->browser(['HTTP_ACCEPT_LANGUAGE' => '']))->assertOk();
        $this->call('GET', $url, server: $this->browser(['HTTP_ACCEPT' => '*/*']))->assertOk();
        $this->assertSame(0, $count());

        $this->call('GET', $url, server: $this->browser())->assertOk();
        $this->call('GET', $url, server: $this->browser(['HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/140 Safari/537.36']))->assertOk();
        $this->assertSame(2, $count(), 'two browsers behind one address are two visitors');
    }
}
