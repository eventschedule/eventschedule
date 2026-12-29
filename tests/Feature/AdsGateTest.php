<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\Demo\DemoService;
use App\Services\Promotions\AdsService;
use App\Services\Schedules\SchedulePlan;
use App\Support\AdVisits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The monetization gate: who sees ads, and - much more importantly - who does not.
 *
 * Every guard here exists for a concrete reason (AdSense policy, a downgrade edge case, or
 * not undermining the schedule owner), so each gets its own test rather than being folded
 * into one happy-path assertion.
 */
class AdsGateTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Plan gates only exist on hosted installs; selfhost resolves to enterprise.
        config(['app.hosted' => true, 'app.is_nexus' => false, 'ads.enabled' => true]);

        Setting::set('ads_adsense_enabled', '1');
        Setting::set('ads_adsense_client_id', 'ca-pub-1234567890123456');
        Setting::set('ads_adsense_slot_id', '1234567890');
    }

    private function freeRole()
    {
        return $this->createRole($this->createOwner(), 'venue', [
            'plan_type' => 'free',
            'plan_expires' => now()->subDay()->format('Y-m-d'),
        ]);
    }

    /** A request that looks like a real browser, so the bot heuristics do not fire. */
    private function visitorRequest(array $query = []): Request
    {
        $request = Request::create('https://sub.eventschedule.test/'.($query ? '?'.http_build_query($query) : ''), 'GET');
        $request->headers->set('Accept-Language', 'en-US,en;q=0.9');
        $request->headers->set('Accept', 'text/html,application/xhtml+xml');
        $request->headers->set('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120 Safari/537.36');

        return $request;
    }

    /**
     * The selling exclusion survives paid selling becoming a Pro feature.
     *
     * It is keyed on canOfferTickets(), not canSellTickets(): the latter now returns false for a
     * free schedule's priced rows, which would have switched ads back ON for exactly the pages the
     * rule exists to protect - a $0 row and a grandfathered event both still have a live buy
     * button. Keying it on tickets_enabled alone would be worse again: that flag is
     * organizer-controlled, so it would be a free ad-blocker.
     */
    public function test_no_ads_beside_a_live_buy_button_on_a_free_schedule(): void
    {
        $service = app(AdsService::class);

        // A $0 row: still selling, so still no ads.
        $role = $this->freeRole();
        $free = $this->createEvent($role, ['tickets_enabled' => true]);
        $this->createTicket($free, ['price' => 0, 'quantity' => 50]);
        $this->assertNull($service->resolveSlot($role, $free->fresh(), AdVisits::of($this->visitorRequest())));

        // Grandfathered: still selling, so still no ads.
        $stamped = $this->createEvent($role, ['tickets_enabled' => true]);
        $this->createTicket($stamped, ['price' => 20, 'quantity' => 50]);
        $stamped->forceFill(['tickets_grandfathered_at' => now()])->saveQuietly();
        $this->assertNull($service->resolveSlot($role, $stamped->fresh(), AdVisits::of($this->visitorRequest())));

        // A free schedule's PRICED row: the gate refuses it, so there is no buy button to sit
        // beside and the page is monetized like any other.
        $gated = $this->createEvent($role, ['tickets_enabled' => true]);
        $this->createTicket($gated, ['price' => 20, 'quantity' => 50]);
        $this->assertNotNull($service->resolveSlot($role, $gated->fresh(), AdVisits::of($this->visitorRequest())));
    }

    /**
     * A finished event carries no buy button, so it is monetized like any other archive page.
     *
     * canOfferTickets() has no date logic by design, so keying the suppression on it alone would
     * have taken ads off every past event a free schedule has ever run - the long tail, and the
     * only pages that schedule earns from.
     */
    public function test_a_past_event_is_still_monetized(): void
    {
        $role = $this->freeRole();
        $past = $this->createEvent($role, [
            'tickets_enabled' => true,
            'starts_at' => now()->subMonth()->format('Y-m-d H:i:s'),
        ]);
        $this->createTicket($past, ['price' => 0, 'quantity' => 50]);

        $this->assertFalse($past->fresh()->canSellTickets(), 'sanity check: it has finished');
        $this->assertNotNull(
            app(AdsService::class)->resolveSlot($role, $past->fresh(), AdVisits::of($this->visitorRequest()))
        );
    }

    public function test_a_free_schedule_is_monetized(): void
    {
        $this->assertTrue((new SchedulePlan($this->freeRole()))->showAds());
        $this->assertTrue(app(AdsService::class)->isEligible($this->freeRole(), AdVisits::of($this->visitorRequest())));
    }

    public function test_paid_tiers_are_never_monetized(): void
    {
        $owner = $this->createOwner();

        foreach (['pro', 'enterprise'] as $tier) {
            $role = $this->createRole($owner, 'venue', [
                'plan_type' => $tier,
                'plan_expires' => now()->addYear()->format('Y-m-d'),
            ]);

            $this->assertFalse((new SchedulePlan($role))->showAds(), "A {$tier} schedule must not show ads - that is the whole upgrade incentive.");
        }
    }

    public function test_selfhost_is_never_monetized(): void
    {
        // actualPlanTier() returns 'enterprise' off hosted, so a single-tenant install has
        // no free tier and therefore no inventory.
        config(['app.hosted' => false]);

        $this->assertFalse((new SchedulePlan($this->freeRole()))->showAds());
    }

    public function test_the_nexus_stays_ad_free(): void
    {
        config(['app.is_nexus' => true]);

        $this->assertFalse((new SchedulePlan($this->freeRole()))->showAds());
    }

    public function test_nothing_is_monetized_without_the_env_gate(): void
    {
        // The database toggles are all on; only ADS_ENABLED is not.
        config(['ads.enabled' => false]);

        $this->assertFalse((new SchedulePlan($this->freeRole()))->showAds());
        $this->assertFalse(AdsService::adSenseConfigured());
    }

    public function test_embeds_and_graphic_captures_are_excluded(): void
    {
        $role = $this->freeRole();
        $service = app(AdsService::class);

        // An embed renders inside a third party's iframe; ?graphic=1 renders a share image.
        $this->assertFalse($service->isEligible($role, AdVisits::of($this->visitorRequest(['embed' => 'true']))));
        $this->assertFalse($service->isEligible($role, AdVisits::of($this->visitorRequest(['graphic' => '1']))));
    }

    public function test_password_gated_pages_are_excluded(): void
    {
        $this->assertFalse(
            app(AdsService::class)->isEligible($this->freeRole(), AdVisits::of($this->visitorRequest()), passwordGate: true)
        );
    }

    public function test_a_lapsed_enterprise_schedule_on_its_own_domain_is_excluded(): void
    {
        // RoleController only blocks CHANGING custom_domain, so a schedule that downgrades
        // keeps the domain it already had. Serving AdSense on a domain the operator does
        // not own would breach AdSense policy.
        $role = $this->freeRole();

        $request = $this->visitorRequest();
        $request->attributes->set('custom_domain_host', 'events.acme.test');

        $this->assertFalse(app(AdsService::class)->isEligible($role, AdVisits::of($request)));
    }

    public function test_members_do_not_see_their_own_ads(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', [
            'plan_type' => 'free',
            'plan_expires' => now()->subDay()->format('Y-m-d'),
        ]);

        $this->actingAs($owner);

        // AdSense policy prohibits publishers viewing their own ads, and owners reload
        // their own guest page constantly.
        $this->assertFalse(app(AdsService::class)->isEligible($role, AdVisits::of($this->visitorRequest())));

        // ...but they can deliberately preview what visitors see.
        $this->assertFalse(AdsService::isPreview(AdVisits::of($this->visitorRequest()), $role), 'only when they ask to');
        $this->assertTrue(app(AdsService::class)->isEligible($role, AdVisits::of($this->visitorRequest(['preview_ads' => '1']))));
    }

    public function test_bots_are_excluded_but_google_ad_crawlers_are_not(): void
    {
        $role = $this->freeRole();
        $service = app(AdsService::class);

        $bot = $this->visitorRequest();
        $bot->headers->set('User-Agent', 'Mozilla/5.0 (compatible; SemrushBot/7~bl)');
        $this->assertFalse($service->isEligible($role, AdVisits::of($bot)));

        // Mediapartners-Google is how AdSense reads the page to pick contextually relevant
        // ads. Hiding the unit from it costs real revenue with no visible symptom.
        $adsCrawler = $this->visitorRequest();
        $adsCrawler->headers->set('User-Agent', 'Mozilla/5.0 (compatible; Mediapartners-Google/2.1; +http://www.google.com/bot.html)');
        $this->assertTrue($service->isEligible($role, AdVisits::of($adsCrawler)));
    }

    public function test_opting_out_suppresses_adsense_not_just_native_promotions(): void
    {
        // promotions_opt_out was only read in PromotionService, so a schedule that switched it
        // off still carried Google ads - and the toggle is only rendered when the network is on,
        // so an AdSense-only instance offered no way to decline at all.
        $role = $this->freeRole();

        $this->assertTrue(app(AdsService::class)->isEligible($role, AdVisits::of($this->visitorRequest())));

        $role->forceFill(['promotions_opt_out' => true])->save();

        $this->assertFalse(app(AdsService::class)->isEligible($role->fresh(), AdVisits::of($this->visitorRequest())));
    }

    public function test_the_demo_schedule_stays_ad_free(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', [
            'subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN,
            'plan_type' => 'free',
            'plan_expires' => now()->subDay()->format('Y-m-d'),
        ]);

        $this->assertFalse((new SchedulePlan($role))->showAds(), 'The demo schedule is a sales surface.');
    }

    public function test_boolean_settings_stored_as_zero_beat_a_truthy_env_default(): void
    {
        // Storing null for "off" would fall through to the config default and silently
        // re-enable the feature. '0' must win.
        config(['ads.adsense_enabled' => true]);
        Setting::set('ads_adsense_enabled', '0');

        $this->assertFalse(AdsService::boolSetting('adsense_enabled'));
        $this->assertFalse(AdsService::adSenseConfigured());
    }

    public function test_non_personalized_ads_are_the_default_and_gpc_is_honoured(): void
    {
        $this->assertTrue(AdsService::requestNonPersonalizedAds(AdVisits::of($this->visitorRequest())));

        Setting::set('ads_personalized', '1');
        $this->assertFalse(AdsService::requestNonPersonalizedAds(AdVisits::of($this->visitorRequest())));

        // Global Privacy Control overrides the operator's preference.
        $gpc = $this->visitorRequest();
        $gpc->headers->set('Sec-GPC', '1');
        $this->assertTrue(AdsService::requestNonPersonalizedAds(AdVisits::of($gpc)));
    }

    /** A guest page as a browser opens it. */
    private function page(string $address, array $with = []): string
    {
        return $this->call('GET', $address, server: $with + [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120 Safari/537.36',
            'HTTP_ACCEPT' => 'text/html,application/xhtml+xml', 'HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9',
        ])->assertOk()->getContent();
    }

    /** Each night of a series has a page of its own, and the one that is over sells nothing. */
    public function test_a_night_of_a_series_is_judged_by_the_date_in_its_address(): void
    {
        $role = $this->freeRole();
        $series = $this->createEvent($role, [
            'tickets_enabled' => true, 'days_of_week' => '1111111', 'creator_role_id' => $role->id,
            'starts_at' => now()->subDays(20)->setTime(12, 0)->format('Y-m-d H:i:s'),
        ]);
        $this->createTicket($series, ['price' => 0, 'quantity' => 50]);
        $address = fn (int $days) => $this->guestEventUrl($role, $series, now()->addDays($days)->format('Y-m-d'));

        $this->assertStringContainsString('data-es-ad-slot', $this->page($address(-5)));
        $this->assertStringNotContainsString('data-es-ad-slot', $this->page($address(5)));

        // The date may ride in the query string as well.
        $asked = $this->visitorRequest(['date' => now()->subDays(5)->format('Y-m-d')]);
        $this->assertNotNull(app(AdsService::class)->resolveSlot($role, $series->fresh(), AdVisits::of($asked)));
        $this->assertNull(app(AdsService::class)->resolveSlot($role, $series->fresh(), AdVisits::of($this->visitorRequest(['date' => now()->addDays(5)->format('Y-m-d')]))));
    }

    public function test_a_page_asks_google_for_plain_ads_when_the_browser_sends_the_privacy_signal(): void
    {
        Setting::set('ads_personalized', '1');
        $address = route('role.view_guest', ['subdomain' => $this->freeRole()->subdomain]);
        $plain = 'requestNonPersonalizedAds = 1';

        $this->assertStringNotContainsString($plain, $this->page($address));
        $this->assertStringContainsString($plain, $this->page($address, ['HTTP_SEC_GPC' => '1']));
    }

    public function test_a_request_no_browser_makes_is_shown_none(): void
    {
        $asked = $this->visitorRequest();
        $asked->headers->remove('Accept-Language');

        $this->assertFalse(app(AdsService::class)->isEligible($this->freeRole(), AdVisits::of($asked)));
    }
}
