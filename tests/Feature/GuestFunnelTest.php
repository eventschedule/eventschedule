<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\MarketingDailyStat;
use App\Models\Role;
use App\Models\Sale;
use App\Services\Analytics\GuestFunnel;
use App\Services\Analytics\GuestVisit;
use App\Services\Demo\DemoService;
use App\Services\Schedules\ScheduleAccess;
use App\Support\GuestVisits;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The seven daily counts of what visitors do on guest pages (App\Services\Analytics\GuestFunnel): what each
 * one counts, that it counts a visitor once a day, and who is left out.
 */
class GuestFunnelTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = $this->createRole($this->createOwner());
        $this->event = $this->createEvent($this->role, [
            'starts_at' => now()->addDays(7)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'creator_role_id' => $this->role->id,
        ]);
    }

    /** A real browser's headers, from one address. A beacon and a fetch do not ask for a document. */
    private function browser(string $ip = '203.0.113.9', bool $document = true): array
    {
        return [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120 Safari/537.36',
            'HTTP_ACCEPT' => $document ? 'text/html,application/xhtml+xml' : '*/*',
            'HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9',
            // Both, so a visitor is the same visitor whatever the machine's .env says about
            // IS_HOSTED: the header is read on the hosted install only, the address elsewhere.
            // With the header alone this file passed on CI and failed on a selfhost-configured
            // machine, where every "other visitor" was the same 127.0.0.1.
            'HTTP_CF_CONNECTING_IP' => $ip,
            'REMOTE_ADDR' => $ip,
        ];
    }

    /** What the doors hand the funnel of a request. */
    private function visit(Request $request): GuestVisit
    {
        return GuestVisits::of($request);
    }

    private function stat(string $column): int
    {
        return (int) (MarketingDailyStat::where('date', now()->toDateString())->value($column) ?? 0);
    }

    private function eventUrl(?Event $event = null, ?Role $role = null): string
    {
        return ($event ?? $this->event)->fresh()->getGuestUrl(($role ?? $this->role)->subdomain);
    }

    private function beacon(string $body, array $server = []): TestResponse
    {
        return $this->call('POST', '/api/guest-count', [], [], [], $server + $this->browser(document: false), $body);
    }

    /** What partials/guest-funnel posts for a stage: its name and the day's token. */
    private function body(string $stage, ?string $token = null): string
    {
        return json_encode(['s' => $stage, 'k' => $token ?? GuestFunnel::beaconToken()]);
    }

    public function test_every_stage_has_a_counter_that_is_written_and_dated(): void
    {
        $this->assertCount(7, GuestFunnel::STAGES);

        foreach (GuestFunnel::STAGES as $stage => $column) {
            $this->assertContains($column, MarketingDailyStat::COLUMNS, $stage);
            $this->assertArrayHasKey($column, MarketingDailyStat::COLUMN_TRACKED_FROM, $stage);
            $this->assertContains($column, (new MarketingDailyStat)->getFillable(), $stage);
        }

        foreach (GuestFunnel::BEACON_STAGES as $stage) {
            $this->assertArrayHasKey($stage, GuestFunnel::STAGES);
        }
    }

    public function test_opening_an_event_page_counts_a_visitor_once_a_day(): void
    {
        $this->get($this->eventUrl(), $this->browser())->assertOk();
        $this->get($this->eventUrl(), $this->browser())->assertOk();
        $this->assertSame(1, $this->stat('gp_event_visitors'), 'the same visitor, twice');

        $this->get($this->eventUrl(), $this->browser('203.0.113.77'))->assertOk();
        $this->assertSame(2, $this->stat('gp_event_visitors'));

        // The schedule's own page is not an event page.
        $this->get('/'.$this->role->subdomain, $this->browser('203.0.113.80'))->assertOk();
        $this->assertSame(2, $this->stat('gp_event_visitors'));
    }

    public function test_the_schedules_own_team_demo_schedules_embeds_and_bots_are_left_out(): void
    {
        // Its owner, signed in.
        $this->actingAs($this->role->user)->get($this->eventUrl(), $this->browser('203.0.113.1'))->assertOk();
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'the owner looking at their own page');
        auth()->logout();

        // An admin of the installation, who is on every schedule's pages for other reasons.
        $admin = $this->createOwner();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin->fresh())->get($this->eventUrl(), $this->browser('203.0.113.11'))->assertOk();
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'an admin');
        auth()->logout();

        // Somebody stopped at the password prompt has not been shown the event.
        $locked = $this->createEvent($this->role, ['name' => 'Members Night', 'event_password' => 'hunter2', 'is_private' => true, 'creator_role_id' => $this->role->id]);
        $this->get($this->eventUrl($locked), $this->browser('203.0.113.12'));
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'the password prompt');

        // An embed is a different page with different traffic.
        $this->get($this->eventUrl().'?embed=true', $this->browser('203.0.113.2'));
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'an embed');

        // A crawler that says what it is, and a client that sends no Accept-Language.
        $this->get($this->eventUrl(), ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'] + $this->browser('203.0.113.3'))->assertOk();
        $this->get($this->eventUrl(), ['HTTP_ACCEPT_LANGUAGE' => ''] + $this->browser('203.0.113.4'))->assertOk();
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'bots');

        // A demo schedule: its visitors come from the marketing site.
        $demo = $this->createRole($this->createOwner(), 'venue', ['email' => DemoService::DEMO_EMAIL]);
        $demoEvent = $this->createEvent($demo, ['creator_role_id' => $demo->id]);
        $this->assertTrue((new ScheduleAccess($demo->fresh()))->isDemoContent());
        $this->get($this->eventUrl($demoEvent, $demo), $this->browser('203.0.113.5'))->assertOk();
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'a demo schedule');

        // And a real visitor still counts, so the zeros above are not a broken counter.
        $this->get($this->eventUrl(), $this->browser('203.0.113.6'))->assertOk();
        $this->assertSame(1, $this->stat('gp_event_visitors'));
    }

    public function test_the_beacon_counts_the_three_stages_a_browser_reports(): void
    {
        foreach (['list_tap' => 'gp_list_taps', 'form_open' => 'gp_form_opens', 'calendar_add' => 'gp_calendar_adds'] as $stage => $column) {
            $this->beacon($this->body($stage))->assertNoContent();
            $this->beacon($this->body($stage))->assertNoContent();
            $this->assertSame(1, $this->stat($column), $stage.': the same visitor, twice');

            $this->beacon($this->body($stage), ['HTTP_CF_CONNECTING_IP' => '203.0.113.77', 'REMOTE_ADDR' => '203.0.113.77'])->assertNoContent();
            $this->assertSame(2, $this->stat($column), $stage);
        }
    }

    public function test_the_beacon_refuses_what_only_the_server_may_count(): void
    {
        // A posted "checkout_done" would be a number anybody could raise.
        foreach (['event_view', 'checkout_start', 'checkout_done', 'follow', 'visitors', ''] as $stage) {
            $this->beacon($this->body($stage))->assertStatus(422);
        }
        $this->beacon('not json')->assertStatus(422);
        $this->beacon(json_encode(['s' => ['list_tap']]))->assertStatus(422);
        $this->beacon(json_encode(['s' => 'list_tap', 'k' => GuestFunnel::beaconToken(), 'pad' => str_repeat('x', 400)]))->assertStatus(422);

        // Another site making its visitors' browsers post here: answered, not counted.
        $this->beacon($this->body('list_tap'), ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertNoContent();
        // A crawler.
        $this->beacon($this->body('list_tap'), ['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])->assertNoContent();
        // Something that never loaded a page that counts: no token, a made-up one, a stale one.
        $this->beacon(json_encode(['s' => 'list_tap']))->assertNoContent();
        $this->beacon($this->body('list_tap', 'abcdefabcdefabcdefabcdef'))->assertNoContent();
        $this->beacon($this->body('list_tap', GuestFunnel::beaconToken(2)))->assertNoContent();
        $this->beacon(json_encode(['s' => 'list_tap', 'k' => ['x']]))->assertNoContent();

        foreach (GuestFunnel::STAGES as $column) {
            $this->assertSame(0, $this->stat($column), $column);
        }
    }

    public function test_a_page_left_open_overnight_still_counts(): void
    {
        $this->beacon($this->body('calendar_add', GuestFunnel::beaconToken(1)))->assertNoContent();

        $this->assertSame(1, $this->stat('gp_calendar_adds'), 'yesterday\'s token, from a tab opened before midnight');
        $this->assertNotSame(GuestFunnel::beaconToken(), GuestFunnel::beaconToken(1));
    }

    public function test_the_beacon_has_its_own_budget_per_real_visitor_address(): void
    {
        // The throttle middleware steps aside under APP_TESTING, so no request here can show a 429.
        // What can be pinned is what the route asks for and what that limiter keys on.
        $route = Route::getRoutes()->getByName('guest_funnel.beacon');
        $this->assertContains('throttle:guest_count', $route->gatherMiddleware(), 'a positional throttle would share one budget with the unsubscribe form, ticket pages and the QR image at the door');

        $limiter = RateLimiter::limiter('guest_count');
        $this->assertNotNull($limiter);

        config(['app.hosted' => true]);
        $key = fn (array $server) => $limiter(Request::create('/api/guest-count', 'POST', server: $server))->key;

        $one = $key(['REMOTE_ADDR' => '198.51.100.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.9']);
        $other = $key(['REMOTE_ADDR' => '198.51.100.1', 'HTTP_CF_CONNECTING_IP' => '203.0.113.10']);
        $this->assertNotSame($one, $other, 'two visitors behind the same edge address do not share a budget');
        $this->assertStringNotContainsString('203.0.113.9', $one, 'and no address is kept in the limiter\'s key');
        $this->assertStringStartsWith('guest-count|', $one);
    }

    public function test_an_address_header_is_believed_only_where_the_edge_sets_it(): void
    {
        // Off the hosted install nothing strips CF-Connecting-IP, so it is whatever the caller
        // typed: believed, a fresh value would be a fresh visitor on every post.
        config(['app.hosted' => false]);

        $this->beacon($this->body('list_tap'), ['HTTP_CF_CONNECTING_IP' => '203.0.113.1']);
        $this->beacon($this->body('list_tap'), ['HTTP_CF_CONNECTING_IP' => '203.0.113.2']);
        $this->beacon($this->body('list_tap'), ['HTTP_CF_CONNECTING_IP' => '203.0.113.3']);

        $this->assertSame(1, $this->stat('gp_list_taps'));
    }

    /** On hosted everybody's request comes through the edge: the beacon counts who is behind it. */
    public function test_the_beacon_tells_visitors_behind_one_edge_address_apart(): void
    {
        config(['app.hosted' => true]);
        $edge = ['HTTP_CF_CONNECTING_IP' => '198.51.100.7', 'REMOTE_ADDR' => '198.51.100.7'];

        foreach (['203.0.113.1', '203.0.113.2', '203.0.113.2'] as $visitor) {
            $this->beacon($this->body('list_tap'), ['HTTP_DO_CONNECTING_IP' => $visitor] + $edge);
        }

        $this->assertSame(2, $this->stat('gp_list_taps'));
    }

    public function test_the_end_of_a_checkout_is_an_order_not_any_return_from_a_payment_page(): void
    {
        $ticket = $this->createTicket($this->event, ['price' => 20, 'quantity' => 50]);
        $n = 0;
        $done = function (array $attrs, bool $placed = false) use ($ticket, &$n) {
            $sale = $this->createSale($this->event, $this->role, $attrs + ['email' => 'b'.(++$n).'@gmail.com'], $ticket);
            // A different visitor each time, so the once-a-day rule is not what answers.
            $request = Request::create('/payments/x/return/1', 'GET', server: $this->browser('203.0.113.'.(100 + $n)));
            $before = $this->stat('gp_checkouts_done');
            GuestFunnel::countCheckoutDone($this->visit($request), $sale, $placed);

            return $this->stat('gp_checkouts_done') - $before;
        };

        $this->assertSame(1, $done(['status' => 'paid']), 'paid');
        $this->assertSame(1, $done(['status' => 'unpaid', 'payment_method' => 'stripe']), 'paid a moment ago: the confirmation is on its way');
        $this->assertSame(1, $done(['status' => 'unpaid', 'payment_method' => 'cash']), 'to be paid at the door: placing the order is the end');
        $this->assertSame(1, $done(['status' => 'unpaid', 'payment_method' => 'invoiceninja'], true), 'an invoice was issued');

        $this->assertSame(0, $done(['status' => 'unpaid', 'payment_method' => 'paypal']), 'back from PayPal with nothing captured');
        $this->assertSame(0, $done(['status' => 'expired', 'payment_method' => 'paypal']), 'refused, and expired on the spot');
        $this->assertSame(0, $done(['status' => 'cancelled']), 'cancelled');
    }

    public function test_the_end_of_a_checkout_reads_the_sale_as_it_stands_not_as_the_caller_last_saw_it(): void
    {
        $ticket = $this->createTicket($this->event, ['price' => 20, 'quantity' => 50]);
        $count = function (Sale $stale, string $ip) {
            $before = $this->stat('gp_checkouts_done');
            GuestFunnel::countCheckoutDone($this->visit(Request::create('/payments/x/return/1', 'GET', server: $this->browser($ip))), $stale);

            return $this->stat('gp_checkouts_done') - $before;
        };

        // A gateway that gives up expires a locked copy and lands the buyer with the one it was
        // handed, which still says unpaid (Payfast, with its credentials gone).
        $refused = $this->createSale($this->event, $this->role, ['status' => 'unpaid', 'payment_method' => 'payfast', 'email' => 'r@gmail.com'], $ticket);
        Sale::whereKey($refused->id)->update(['status' => 'expired']);
        $this->assertSame('unpaid', $refused->status, 'fixture: the model in hand is stale');
        $this->assertSame(0, $count($refused, '203.0.113.201'), 'an order that was just expired is not an order');

        // PayPal marks an order pending with a raw update the model in hand never sees.
        $pending = $this->createSale($this->event, $this->role, ['status' => 'unpaid', 'payment_method' => 'paypal', 'email' => 'p@gmail.com'], $ticket);
        Sale::whereKey($pending->id)->update(['paypal_pending_at' => now()]);
        $this->assertNull($pending->paypal_pending_at, 'fixture: the model in hand is stale');
        $this->assertSame(1, $count($pending, '203.0.113.202'), 'an order whose payment is on its way is one');
    }

    public function test_a_checkout_counts_its_start_and_its_end(): void
    {
        $this->event->update(['tickets_enabled' => true]);
        $ticket = $this->createTicket($this->event, ['price' => 0, 'quantity' => 50]);

        $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'event_date' => Carbon::parse($this->event->starts_at)->format('Y-m-d'),
            'name' => 'Free Buyer',
            'email' => 'free-buyer@gmail.com',
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ], $this->browser())->assertRedirect();

        $this->assertSame(1, $this->stat('gp_checkout_starts'));
        $this->assertSame(1, $this->stat('gp_checkouts_done'), 'a free order ends on its ticket in the same request');
    }

    public function test_a_refused_checkout_counts_nothing(): void
    {
        $this->event->update(['tickets_enabled' => true]);
        $ticket = $this->createTicket($this->event, ['price' => 0, 'quantity' => 50]);

        // No name and no email: the form comes back.
        $this->post(route('event.checkout', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'event_date' => Carbon::parse($this->event->starts_at)->format('Y-m-d'),
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ], $this->browser());

        $this->assertSame(0, $this->stat('gp_checkout_starts'));
        $this->assertSame(0, $this->stat('gp_checkouts_done'));
    }

    public function test_a_sign_up_counts_as_a_checkout_too(): void
    {
        $this->event->update(['rsvp_enabled' => true]);

        $this->post(route('event.rsvp', ['subdomain' => $this->role->subdomain]), [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'event_date' => Carbon::parse($this->event->starts_at)->format('Y-m-d'),
            'name' => 'Guest Name',
            'email' => 'guest-name@gmail.com',
        ], $this->browser())->assertRedirect();

        $this->assertSame(1, $this->stat('gp_checkout_starts'));
        $this->assertSame(1, $this->stat('gp_checkouts_done'));
    }

    public function test_a_follow_and_a_mailing_list_sign_up_count(): void
    {
        $fan = $this->createOwner();

        $this->actingAs($fan)->post(route('role.follow', ['subdomain' => $this->role->subdomain]), [], $this->browser());
        $this->assertTrue($fan->fresh()->isConnected($this->role->subdomain));
        $this->assertSame(1, $this->stat('gp_follows'));

        // Pressing Follow again changes nothing, so it counts nothing (from another address, so
        // this is not the once-a-day rule answering).
        $this->actingAs($fan)->post(route('role.follow', ['subdomain' => $this->role->subdomain]), [], $this->browser('203.0.113.50'));
        $this->assertSame(1, $this->stat('gp_follows'));
        auth()->logout();

        $this->call('POST', route('role.audience.join', ['subdomain' => $this->role->subdomain]), [
            'name' => 'Reader', 'email' => 'reader@gmail.com',
        ], [], [], $this->browser('203.0.113.51'));
        $this->assertSame(2, $this->stat('gp_follows'), 'a new name on the mailing list');

        // Nor is a name taken by the form on somebody's own website: it never saw these pages.
        $this->call('POST', route('role.audience.join_embed', ['subdomain' => $this->role->subdomain]), [
            'name' => 'Elsewhere', 'email' => 'elsewhere@gmail.com',
        ], [], [], $this->browser('203.0.113.53'));
        $this->assertSame(2, $this->stat('gp_follows'), 'the embedded form');

        // A follow made as the stop on the way to a booking request is not somebody choosing to follow.
        $booker = $this->createOwner();
        $this->actingAs($booker)->withSession(['pending_request' => $this->role->subdomain])
            ->post(route('role.follow', ['subdomain' => $this->role->subdomain]), [], $this->browser('203.0.113.52'));
        $this->assertTrue($booker->fresh()->isConnected($this->role->subdomain));
        $this->assertSame(2, $this->stat('gp_follows'));
    }

    public function test_the_page_prints_the_beacon_only_for_a_visit_that_counts(): void
    {
        $html = $this->get($this->eventUrl(), $this->browser())->assertOk()->getContent();
        $this->assertStringContainsString('"\/api\/guest-count"', $html);
        $this->assertSame(0, substr_count($html, "count('form_open')"), 'this event has no form to open');

        $this->assertStringContainsString(json_encode(GuestFunnel::beaconToken()), $html, 'with the day\'s token to send back');

        $list = $this->get('/'.$this->role->subdomain, $this->browser())->assertOk()->getContent();
        $this->assertStringContainsString('"\/api\/guest-count"', $list);
        $this->assertStringContainsString('window.esGuestFunnel = count;', $list, 'what the list calls when a row is tapped');

        // The beacon cannot tell the team from the audience, so their pages do not carry it, and
        // the list's call finds nothing to call.
        $own = $this->actingAs($this->role->user)->get($this->eventUrl(), $this->browser())->assertOk()->getContent();
        $this->assertStringNotContainsString('guest-count', $own);
        $ownList = $this->actingAs($this->role->user)->get('/'.$this->role->subdomain, $this->browser())->assertOk()->getContent();
        $this->assertStringNotContainsString('window.esGuestFunnel = count;', $ownList);
    }

    public function test_a_form_that_opens_with_the_page_is_counted_by_the_page(): void
    {
        $this->event->update(['tickets_enabled' => true]);
        $this->createTicket($this->event, ['price' => 10, 'quantity' => 50]);

        $closed = $this->get($this->eventUrl(), $this->browser())->assertOk()->getContent();
        $this->assertSame(1, substr_count($closed, "count('form_open')"), 'the listener for the button');

        $html = $this->get($this->eventUrl().'?tickets=true', $this->browser())->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, "count('form_open')"), 'the listener, and the call made as the page loads');
    }

    public function test_a_form_that_cannot_lead_to_an_order_is_not_a_step_towards_one(): void
    {
        // Sold out, on a plan with a waitlist: Join waitlist opens the same panel.
        $this->event->update(['tickets_enabled' => true]);
        $ticket = $this->createTicket($this->event, ['price' => 10, 'quantity' => 1]);
        $this->createSale($this->event, $this->role, ['status' => 'paid'], $ticket, 1);

        $html = $this->get($this->eventUrl().'?tickets=true', $this->browser())->assertOk()->getContent();

        $this->assertStringContainsString('show-event-form', $html, 'fixture: the page does have a button that opens the panel');
        $this->assertSame(0, substr_count($html, "count('form_open')"));
    }

    public function test_every_add_to_calendar_link_says_what_it_is(): void
    {
        $html = $this->get($this->eventUrl(), $this->browser())->assertOk()->getContent();

        // All three kinds: Google, Outlook, and Apple (the EVENT's own .ics; the link to the whole
        // schedule's feed is a subscription, not this event added to a calendar).
        $kinds = ['calendar\.google\.com', 'outlook\.(live|office)\.com', preg_quote(parse_url($this->eventUrl(), PHP_URL_PATH), '/').'[^"]*\/ical"'];
        foreach ($kinds as $kind) {
            $links = preg_match_all('/<a [^>]*href="[^"]*'.$kind.'[^>]*>/', $html, $matches);
            $this->assertGreaterThan(0, $links, 'the page offers '.$kind);

            foreach ($matches[0] as $tag) {
                $this->assertStringContainsString('data-funnel="calendar_add"', $tag, $kind);
            }
        }
    }

    /** @return array<string, mixed> the checkout form's fields for one free or paid ticket */
    private function order(int $price, string $email, array $attrs = []): array
    {
        $this->event->update(['tickets_enabled' => true]);
        $ticket = $this->createTicket($this->event, ['price' => $price, 'quantity' => 50]);

        return [
            'event_id' => UrlUtils::encodeId($this->event->id),
            'event_date' => Carbon::parse($this->event->starts_at)->format('Y-m-d'),
            'name' => 'Some Buyer', 'email' => $email,
            'tickets' => [UrlUtils::encodeId($ticket->id) => 1],
        ] + $attrs;
    }

    public function test_an_order_made_in_a_form_on_somebody_elses_site_counts_neither_end(): void
    {
        $checkout = route('event.checkout', ['subdomain' => $this->role->subdomain]);

        $this->post($checkout, $this->order(0, 'framed@gmail.com', ['embed' => '1']), $this->browser('203.0.113.21'))->assertRedirect();
        // The framed event view is counted for its event page alone, whatever address a form is sent to.
        $this->post($checkout.'?embed=true&view=event', $this->order(0, 'framed2@gmail.com'), $this->browser('203.0.113.22'))->assertRedirect();

        $this->assertSame(2, Sale::whereIn('email', ['framed@gmail.com', 'framed2@gmail.com'])->count());
        $this->assertSame(0, $this->stat('gp_checkout_starts'));
        $this->assertSame(0, $this->stat('gp_checkouts_done'));
    }

    public function test_the_framed_view_is_let_through_only_where_it_is_asked_for_and_for_its_own_stage(): void
    {
        $visit = fn (string $query, string $ip) => $this->visit(Request::create('/x'.$query, 'GET', server: $this->browser($ip)));

        GuestFunnel::count('event_view', $visit('?embed=true', '203.0.113.23'), $this->role, true);
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'an embed that is not the framed view');
        GuestFunnel::count('follow', $visit('?embed=true&view=event', '203.0.113.24'), $this->role, true);
        $this->assertSame(0, $this->stat('gp_follows'), 'another stage, from the framed view');
        GuestFunnel::count('event_view', $visit('?embed=true&view=event', '203.0.113.25'), $this->role, true);
        $this->assertSame(1, $this->stat('gp_event_visitors'));
    }

    public function test_an_unknown_schedule_or_stage_counts_nothing_and_reports_nothing(): void
    {
        Exceptions::fake();
        $visit = $this->visit(Request::create('/x', 'GET', server: $this->browser()));

        GuestFunnel::count('follow', $visit, 'no-such-schedule');
        GuestFunnel::count('follow', $visit, null);
        GuestFunnel::count('no-such-stage', $visit, $this->role);
        GuestFunnel::countFromBeacon('checkout_done', GuestFunnel::beaconToken(), $visit);

        $this->assertSame(0, array_sum(array_map($this->stat(...), GuestFunnel::STAGES)));
        Exceptions::assertNothingReported();
    }

    public function test_a_page_is_asked_for_as_a_document_and_a_form_may_be_sent_by_a_script(): void
    {
        $this->get($this->eventUrl(), $this->browser('203.0.113.26', document: false))->assertOk();
        $this->assertSame(0, $this->stat('gp_event_visitors'), 'a page fetched by a script');

        $this->call('POST', route('role.audience.join', ['subdomain' => $this->role->subdomain]), [
            'name' => 'Reader', 'email' => 'script-reader@gmail.com',
        ], [], [], $this->browser('203.0.113.27', document: false));
        $this->assertSame(1, $this->stat('gp_follows'), 'the mailing list form is sent by one');
    }

    public function test_a_visitor_is_an_address_and_a_browser_and_on_hosted_the_address_the_platform_gives(): void
    {
        $url = $this->eventUrl();
        $this->get($url, $this->browser())->assertOk();
        $this->get($url, ['HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Gecko/20100101 Firefox/120.0'] + $this->browser())->assertOk();
        $this->assertSame(2, $this->stat('gp_event_visitors'), 'two browsers at one address');

        config(['app.hosted' => true]);
        foreach (['203.0.113.28', '203.0.113.29'] as $visitor) {
            GuestFunnel::count('follow', $this->visit(Request::create('/x', 'GET', server: ['HTTP_DO_CONNECTING_IP' => $visitor] + $this->browser('198.51.100.7'))), $this->role);
        }
        $this->assertSame(2, $this->stat('gp_follows'), 'two visitors behind one edge address');
    }

    public function test_an_order_paid_at_the_door_and_one_paid_on_the_owners_own_page_are_ends(): void
    {
        $checkout = route('event.checkout', ['subdomain' => $this->role->subdomain]);

        $this->event->update(['payment_method' => 'cash']);
        $this->post($checkout, $this->order(20, 'door@gmail.com'), $this->browser('203.0.113.30'))->assertRedirect();
        $this->assertSame([1, 1], [$this->stat('gp_checkout_starts'), $this->stat('gp_checkouts_done')], 'cash');

        $this->role->user->forceFill(['payment_url' => 'https://pay.example.org/organizer', 'payment_secret' => 'test-payment-secret'])->save();
        $this->event->update(['payment_method' => 'payment_url']);
        $this->post($checkout, $this->order(20, 'link@gmail.com'), $this->browser('203.0.113.31'))->assertRedirect();
        $this->assertSame([2, 1], [$this->stat('gp_checkout_starts'), $this->stat('gp_checkouts_done')], 'sent on to the owner\'s page');

        $sale = Sale::where('email', 'link@gmail.com')->sole();
        $this->get(route('payment_url.success', ['subdomain' => $this->role->subdomain, 'sale_id' => UrlUtils::encodeId($sale->id)]).'?secret=test-payment-secret', $this->browser('203.0.113.31'))->assertRedirect();
        $this->assertSame('paid', $sale->fresh()->status);
        $this->assertSame(2, $this->stat('gp_checkouts_done'), 'back from it, paid');
    }
}
