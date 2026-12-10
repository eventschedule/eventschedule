<?php

namespace Tests\Feature;

use App\Exceptions\BoostPartnerException;
use App\Exceptions\MetaApiException;
use App\Jobs\LaunchPartnerBoost;
use App\Models\BoostAdVersion;
use App\Models\BoostCampaign;
use App\Models\BoostPartner;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Promotions\BoostBillingService;
use App\Services\Promotions\BoostPartnerService;
use App\Services\Promotions\BoostPartnerSync;
use App\Services\Promotions\MetaAdsService;
use App\Services\Promotions\MetaAdsServiceFake;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A boost on a partner's schedule is a request: it launches only when the CURRENT version is
 * approved and the CURRENT budget is paid, in either order, and only under the partner's own
 * ad account and Page. Nothing about it is refunded, credited or prepaid to the platform.
 */
class BoostPartnerLifecycleTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $partnerUser;

    private User $business;

    private BoostPartner $partner;

    private Role $role;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        MetaAdsServiceFake::resetRecorder();
        config(['app.hosted' => true, 'services.meta.access_token' => '', 'services.meta.page_id' => 'PLATFORM_PAGE', 'services.meta.ad_account_id' => 'PLATFORM_ACCOUNT']);

        $this->partnerUser = $this->createOwner();
        $this->role = $this->createRole($this->partnerUser, 'venue');
        $this->business = User::factory()->create();
        $this->role->users()->attach($this->business->id, ['level' => 'admin']);
        // A flyer: an ad with no picture is refused when it is asked for (Meta would refuse it at launch).
        $this->event = $this->createEvent($this->role, ['starts_at' => now()->addDays(10)->format('Y-m-d H:i:s'), 'flyer_image_url' => 'demo_flyer_dj.jpg']);

        $this->partner = $this->makePartner($this->partnerUser);
    }

    private function makePartner(User $user, bool $usable = true): BoostPartner
    {
        $partner = new BoostPartner;
        $partner->forceFill([
            'user_id' => $user->id,
            'enabled_at' => now(),
            'connection_method' => BoostPartner::METHOD_PARTNER_SHARE,
            'page_id' => 'PARTNER_PAGE',
            'page_name' => 'Partner Page',
            'ad_account_id' => 'PARTNER_ACCOUNT',
            'ad_account_currency' => 'USD',
            'ad_account_timezone' => 'America/New_York',
            'confirmed_at' => $usable ? now() : null,
        ])->save();

        return $partner;
    }

    private function submit(array $data = []): BoostCampaign
    {
        return app(BoostPartnerService::class)->submit($this->partner, $this->event, $this->role, $this->business, $data + [
            'budget' => 50,
            'headline' => 'Friday Jazz',
            'primary_text' => 'Live trio',
            'description' => 'Free entry',
            'call_to_action' => 'LEARN_MORE',
            'scheduled_end' => now()->addDays(7)->toDateTimeString(),
        ], [
            'scheduled_start' => now(),
            'scheduled_end' => now()->addDays(7),
            'targeting' => ['geo_locations' => ['countries' => ['US']]],
            'headline' => 'x', 'primary_text' => 'x', 'description' => 'x', 'call_to_action' => 'LEARN_MORE',
        ]);
    }

    private function pay(BoostCampaign $c, string $ref = 'pi_1'): BoostCampaign
    {
        return app(BoostPartnerService::class)->confirmPayment($c, ['reference' => $ref, 'amount' => '60.00', 'currency' => 'USD'], $this->partnerUser);
    }

    private function approve(BoostCampaign $c, ?int $version = null): BoostCampaign
    {
        return app(BoostPartnerService::class)->approve($c, $version ?? (int) $c->fresh()->version, null, $this->partnerUser);
    }

    private function launch(BoostCampaign $c): BoostCampaign
    {
        (new LaunchPartnerBoost($c->fresh()))->handle();

        return $c->fresh();
    }

    public function test_a_request_waits_for_approval_and_nothing_goes_to_meta(): void
    {
        $c = $this->submit();

        $this->assertSame('pending_approval', $c->status);
        $this->assertSame(0.0, (float) $c->markup_rate);
        $this->assertSame('partner', $c->billing_status);
        $this->assertSame('PARTNER_ACCOUNT', $c->meta_ad_account_id);
        $this->assertCount(1, $c->versions);
        Queue::assertNotPushed(LaunchPartnerBoost::class);
    }

    public function test_approval_then_payment_launches_and_one_alone_does_not(): void
    {
        $c = $this->approve($this->submit());
        $this->assertSame('awaiting_payment', $c->status);
        Queue::assertNotPushed(LaunchPartnerBoost::class);

        $c = $this->pay($c);
        $this->assertSame('in_review', $c->status);
        Queue::assertPushed(LaunchPartnerBoost::class, 1);
    }

    public function test_payment_then_approval_launches_too(): void
    {
        $c = $this->pay($this->submit());
        $this->assertSame('pending_approval', $c->status);
        Queue::assertNotPushed(LaunchPartnerBoost::class);

        $c = $this->approve($c);
        $this->assertSame('in_review', $c->status);
        Queue::assertPushed(LaunchPartnerBoost::class, 1);
    }

    public function test_repeating_a_step_does_not_launch_twice(): void
    {
        $c = $this->pay($this->approve($this->submit()));
        $this->approve($c, 1);
        $this->pay($c);

        Queue::assertPushed(LaunchPartnerBoost::class, 1);
    }

    public function test_an_approval_of_an_old_version_is_refused(): void
    {
        $c = $this->submit();
        app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'Saturday Jazz']);

        $this->expectException(BoostPartnerException::class);
        $this->approve($c, 1);
    }

    public function test_the_launch_uses_the_partners_account_and_page_never_the_platforms(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));

        $this->assertNotNull($c->meta_campaign_id);
        $this->assertNotNull($c->launched_at);
        $create = collect(MetaAdsServiceFake::$calls)->firstWhere('method', 'createPartnerCampaign');
        $this->assertSame('PARTNER_ACCOUNT', $create['ad_account']);
        $this->assertSame('PARTNER_PAGE', $create['page']);
        $this->assertNotContains('PLATFORM_PAGE', collect(MetaAdsServiceFake::$calls)->pluck('page')->all());
    }

    public function test_an_unconfirmed_partner_holds_a_ready_request_until_confirmed(): void
    {
        $this->partner->forceFill(['confirmed_at' => null])->save();

        $c = $this->pay($this->approve($this->submit()));
        $this->assertSame('ready', $c->status);
        Queue::assertNotPushed(LaunchPartnerBoost::class);

        $this->partner->forceFill(['confirmed_at' => now()])->save();
        app(BoostPartnerService::class)->launchReady($this->partner->fresh());

        $this->assertSame('in_review', $c->fresh()->status);
        Queue::assertPushed(LaunchPartnerBoost::class, 1);
    }

    public function test_a_text_edit_after_launch_pauses_and_needs_approval_but_not_payment(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$calls = [];

        $result = app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'Saturday Jazz']);
        $c = $c->fresh();

        $this->assertTrue($result['needs_approval']);
        $this->assertFalse($result['needs_payment']);
        $this->assertSame('pending_approval', $c->status);
        $this->assertSame(2, (int) $c->version);
        $this->assertTrue($c->isPaidCurrent());
        $pause = collect(MetaAdsServiceFake::$calls)->firstWhere('method', 'setStatus');
        $this->assertSame('PAUSED', $pause['args']['status']);

        // Re-approval resumes with the new creative rather than creating a second campaign.
        $this->approve($c, 2);
        $this->launch($c);
        $methods = collect(MetaAdsServiceFake::$calls)->pluck('method')->all();
        $this->assertContains('updateCreative', $methods);
        $this->assertNotContains('createPartnerCampaign', $methods);
    }

    public function test_a_budget_edit_clears_the_payment(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));

        $result = app(BoostPartnerService::class)->edit($c, $this->business, ['budget' => 80]);
        $c = $c->fresh();

        $this->assertTrue($result['needs_payment']);
        $this->assertFalse($c->isPaidCurrent());
        $this->assertSame('awaiting_payment', $c->status);
    }

    /** A change that needs approval is a new version, written by whoever edited. */
    public function test_a_new_version_names_who_wrote_it(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));

        app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'A new headline']);

        $version = BoostAdVersion::where('boost_campaign_id', $c->id)->where('version', 2)->sole();
        $this->assertSame('A new headline', $version->headline);
        $this->assertSame($this->business->id, $version->created_by);
        $this->assertSame(1, BoostAdVersion::where('boost_campaign_id', $c->id)->where('version', 1)->value('version'));
    }

    /** A change that needs no approval is written onto the version the boost is on. */
    public function test_a_budget_or_end_date_edit_updates_the_current_version(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $end = now()->addDays(9)->startOfMinute();

        $targeting = ['geo_locations' => ['countries' => ['CA']]];
        app(BoostPartnerService::class)->edit($c, $this->business, ['budget' => 80, 'scheduled_end' => $end->toDateTimeString(), 'targeting' => $targeting]);

        $this->assertSame(1, BoostAdVersion::where('boost_campaign_id', $c->id)->count());
        $version = BoostAdVersion::where('boost_campaign_id', $c->id)->sole();
        $this->assertEquals(80, (float) $version->budget);
        $this->assertSame($end->toDateTimeString(), $version->end_date->toDateTimeString());
        $this->assertEquals($targeting, $version->targeting);
    }

    public function test_an_end_date_change_applies_at_meta_directly(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $c->forceFill(['status' => 'active'])->save();
        MetaAdsServiceFake::$calls = [];

        $result = app(BoostPartnerService::class)->edit($c, $this->business, ['scheduled_end' => now()->addDays(9)->toDateTimeString()]);

        $this->assertFalse($result['needs_approval']);
        $this->assertSame('active', $c->fresh()->status);
        $this->assertSame('updateAdSet', MetaAdsServiceFake::$calls[0]['method']);
    }

    public function test_stop_pauses_at_meta_and_never_restarts(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$calls = [];

        $result = app(BoostPartnerService::class)->stop($c, $this->partnerUser, BoostPartnerService::STOP_BY_PARTNER, 'Event cancelled');

        $this->assertTrue($result['paused_at_meta']);
        $this->assertSame('stopped', $result['campaign']->status);
        $this->assertSame('PAUSED', MetaAdsServiceFake::$calls[0]['args']['status']);

        // A repeated approval answers the boost as it stands; it never brings it back.
        $this->assertSame('stopped', $this->approve($c, 1)->status);
        Queue::assertPushed(LaunchPartnerBoost::class, 1);

        $this->expectException(BoostPartnerException::class);
        app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'Again']);
    }

    public function test_a_stop_that_cannot_reach_meta_is_retried_by_the_sync(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$failWith = new MetaApiException('down', 2, null, 500);

        $result = app(BoostPartnerService::class)->stop($c, $this->partnerUser, BoostPartnerService::STOP_BY_PARTNER);
        $this->assertFalse($result['paused_at_meta']);
        $this->assertNotNull($c->fresh()->pause_pending_at);

        app(BoostPartnerSync::class)->run();
        $this->assertNull($c->fresh()->pause_pending_at);
    }

    public function test_the_sync_moves_a_reviewed_ad_to_active_and_records_daily_spend(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$dailySpend = [now('America/New_York')->format('Y-m-d') => 12.5];

        app(BoostPartnerSync::class)->run();
        $c = $c->fresh();

        $this->assertSame('active', $c->status);
        $this->assertSame(12.5, (float) $c->actual_spend);
        $this->assertSame(1, $c->spendDays()->count());
    }

    public function test_a_meta_refusal_marks_the_boost_rejected_and_it_can_be_resent(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$adStates['*'] = ['status' => 'DISAPPROVED', 'rejection_reason' => 'Text in image'];

        app(BoostPartnerSync::class)->run();
        $this->assertSame('rejected', $c->fresh()->status);

        app(BoostPartnerService::class)->edit($c, $this->business, ['primary_text' => 'Live trio tonight']);
        $this->assertSame('pending_approval', $c->fresh()->status);
    }

    public function test_lost_access_needs_attention_first_and_stops_only_after_the_grace(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$failWith = new MetaApiException('token', 190, null, 400);

        app(BoostPartnerSync::class)->run();
        $this->assertNotNull($this->partner->fresh()->needs_attention_at);
        $this->assertSame('in_review', $c->fresh()->status);

        $this->partner->forceFill(['needs_attention_at' => now()->subHours(73)])->save();
        MetaAdsServiceFake::$failWith = new MetaApiException('token', 190, null, 400);
        app(BoostPartnerSync::class)->run();

        $c = $c->fresh();
        $this->assertSame('stopped', $c->status);
        $this->assertSame(BoostPartnerService::STOP_ACCESS_WITHDRAWN, $c->stop_code);
    }

    public function test_no_refund_path_touches_a_partner_boost(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $billing = new BoostBillingService;

        $this->assertFalse($billing->refundOnCancellation($c));
        $this->assertFalse($billing->refundFull($c));
        $this->assertFalse($billing->refundUnspent($c));
        $this->assertFalse($billing->refundCreditRemainder($c));
        $this->assertSame('partner', $c->fresh()->billing_status);
    }

    public function test_deleting_the_event_stops_the_boost_and_never_deletes_it_at_meta(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$calls = [];

        $this->event->delete();

        $c = BoostCampaign::find($c->id);
        $this->assertSame('stopped', $c->status);
        $this->assertSame(BoostPartnerService::STOP_EVENT_REMOVED, $c->stop_code);
        $this->assertSame(['setStatus'], collect(MetaAdsServiceFake::$calls)->pluck('method')->all());
    }

    public function test_deleting_the_schedule_stops_the_boost_and_never_deletes_it_at_meta(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$calls = [];

        $this->role->delete();

        $c = BoostCampaign::find($c->id);
        $this->assertSame('stopped', $c->status);
        $this->assertSame(BoostPartnerService::STOP_EVENT_REMOVED, $c->stop_code);
        $this->assertSame(['setStatus'], collect(MetaAdsServiceFake::$calls)->pluck('method')->all());
    }

    /** Through the door (DeleteSchedule), which reaches the boost before Role's deleting hook does. */
    public function test_deleting_the_schedule_through_its_door_stops_the_boost_and_never_deletes_it_at_meta(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$calls = [];
        Http::fake();

        $this->actingAs($this->partnerUser)->delete(route('role.delete', ['subdomain' => $this->role->subdomain]))->assertRedirect(route('home'));

        $c = BoostCampaign::find($c->id);
        $this->assertSame('stopped', $c->status);
        $this->assertSame(BoostPartnerService::STOP_EVENT_REMOVED, $c->stop_code);
        $this->assertSame('partner', $c->billing_status);
        $this->assertSame(['setStatus'], collect(MetaAdsServiceFake::$calls)->pluck('method')->all());
        Http::assertNothingSent();
    }

    /** Cancelling runs no model hook, so this is EventLifecycleService::cancelBoosts() alone. */
    public function test_cancelling_the_event_stops_the_boost_and_never_deletes_it_at_meta(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$calls = [];
        Http::fake();

        $this->actingAs($this->partnerUser)
            ->post(route('event.cancel', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($this->event->id)]))
            ->assertRedirect();

        $c = BoostCampaign::find($c->id);
        $this->assertSame('stopped', $c->status);
        $this->assertSame(BoostPartnerService::STOP_EVENT_REMOVED, $c->stop_code);
        $this->assertSame('partner', $c->billing_status);
        $this->assertSame(['setStatus'], collect(MetaAdsServiceFake::$calls)->pluck('method')->all());
        Http::assertNothingSent();
    }

    public function test_deleting_the_buyers_account_stops_the_boost_and_never_deletes_it_at_meta(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$calls = [];

        $this->actingAs($this->business)->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

        $c = BoostCampaign::find($c->id);
        $this->assertSame('stopped', $c->status);
        $this->assertSame(BoostPartnerService::STOP_EVENT_REMOVED, $c->stop_code);
        $this->assertSame(['setStatus'], collect(MetaAdsServiceFake::$calls)->pluck('method')->all());
    }

    public function test_cancel_and_pause_routes_are_refused_for_a_partner_boost(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));

        $this->actingAs($this->business)->post(route('boost.cancel', ['hash' => $c->hashedId()]))->assertSessionHas('error');
        $this->actingAs($this->business)->post(route('boost.toggle_pause', ['hash' => $c->hashedId()]))->assertSessionHas('error');
        $this->assertSame('in_review', $c->fresh()->status);
    }

    public function test_the_covering_partner_is_decided_by_the_events_owning_schedule(): void
    {
        $venueOwner = $this->createOwner();
        $otherVenue = $this->createRole($venueOwner, 'venue');
        $this->event->roles()->attach($otherVenue->id, ['is_accepted' => true]);

        $this->assertSame($this->partner->id, BoostPartner::forEvent($this->event)?->id);
        $this->assertNull(BoostPartner::forRole($otherVenue));
    }

    public function test_a_request_the_partner_sends_itself_is_already_approved(): void
    {
        $c = app(BoostPartnerService::class)->submit($this->partner, $this->event, $this->role, $this->partnerUser, ['budget' => 50], [
            'scheduled_start' => now(), 'scheduled_end' => now()->addDays(7), 'targeting' => [],
            'headline' => 'x', 'primary_text' => 'x', 'description' => 'x', 'call_to_action' => 'LEARN_MORE',
        ]);

        $this->assertSame('awaiting_payment', $c->status);
        $this->assertTrue($c->isApprovedCurrent());
    }

    public function test_a_request_made_before_confirmation_launches_on_the_confirmed_account_only(): void
    {
        // The partner first saved a wrong account, then the right one was confirmed.
        $this->partner->forceFill(['ad_account_id' => 'WRONG_ACCOUNT', 'page_id' => 'WRONG_PAGE', 'confirmed_at' => null])->save();
        $c = $this->pay($this->approve($this->submit()));
        $this->assertSame('ready', $c->status);

        $this->partner->forceFill(['ad_account_id' => 'PARTNER_ACCOUNT', 'page_id' => 'PARTNER_PAGE', 'confirmed_at' => now()])->save();
        app(BoostPartnerService::class)->launchReady($this->partner->fresh());
        $this->launch($c);

        $create = collect(MetaAdsServiceFake::$calls)->firstWhere('method', 'createPartnerCampaign');
        $this->assertSame('PARTNER_ACCOUNT', $create['ad_account']);
        $this->assertSame('PARTNER_PAGE', $create['page']);
        $this->assertSame('PARTNER_ACCOUNT', $c->fresh()->meta_ad_account_id);
    }

    public function test_a_launch_on_an_account_in_another_currency_goes_back_for_approval(): void
    {
        $c = $this->pay($this->approve($this->submit()));
        $this->partner->forceFill(['ad_account_currency' => 'EUR'])->save();

        $c = $this->launch($c);

        $this->assertSame('pending_approval', $c->status);
        $this->assertFalse($c->isPaidCurrent());
        $this->assertNull($c->meta_campaign_id);
    }

    public function test_a_failed_connection_check_holds_launches(): void
    {
        $this->partner->forceFill(['connection_error' => 'Ad account disabled'])->save();

        $c = $this->pay($this->approve($this->submit()));

        $this->assertSame('ready', $c->status);
        Queue::assertNotPushed(LaunchPartnerBoost::class);
    }

    public function test_lost_access_at_launch_waits_as_ready_and_is_not_a_rejection(): void
    {
        $c = $this->pay($this->approve($this->submit()));
        MetaAdsServiceFake::$failWith = new MetaApiException('token', 190, null, 400);

        $c = $this->launch($c);

        $this->assertSame('ready', $c->status);
        $this->assertNotNull($this->partner->fresh()->needs_attention_at);
    }

    public function test_access_coming_back_in_the_sync_launches_what_waited(): void
    {
        $live = $this->launch($this->pay($this->approve($this->submit())));
        $this->partner->forceFill(['needs_attention_at' => now()])->save();

        $otherEvent = $this->createEvent($this->role, ['starts_at' => now()->addDays(12)->format('Y-m-d H:i:s'), 'flyer_image_url' => 'demo_flyer_dj.jpg']);
        $this->event = $otherEvent;
        $waiting = $this->pay($this->approve($this->submit()));
        $this->assertSame('ready', $waiting->status);

        app(BoostPartnerSync::class)->run();

        $this->assertNull($this->partner->fresh()->needs_attention_at);
        $this->assertSame('in_review', $waiting->fresh()->status);
        $this->assertNotNull($live->fresh()->meta_campaign_id);
    }

    public function test_one_campaigns_success_does_not_clear_anothers_access_error(): void
    {
        $this->launch($this->pay($this->approve($this->submit())));
        $this->event = $this->createEvent($this->role, ['starts_at' => now()->addDays(12)->format('Y-m-d H:i:s'), 'flyer_image_url' => 'demo_flyer_dj.jpg']);
        $this->launch($this->pay($this->approve($this->submit())));

        // The first campaign's first call fails; the second's calls all answer.
        MetaAdsServiceFake::$failWith = new MetaApiException('gone', 190, null, 400);
        app(BoostPartnerSync::class)->run();

        $this->assertNotNull($this->partner->fresh()->needs_attention_at);
    }

    public function test_an_ad_account_the_partner_left_is_abandoned_and_raises_no_flag(): void
    {
        $old = $this->launch($this->pay($this->approve($this->submit())));
        $old->forceFill(['meta_ad_account_id' => 'OLD_ACCOUNT', 'status' => 'completed'])->save();

        MetaAdsServiceFake::$failWith = new MetaApiException('gone', 100, 33, 400);
        MetaAdsServiceFake::$failForAccount = 'OLD_ACCOUNT';
        app(BoostPartnerSync::class)->run();

        $this->assertNull($this->partner->fresh()->needs_attention_at);
        $this->assertNotNull($old->fresh()->spend_final_at);
    }

    public function test_a_request_made_before_connecting_takes_the_accounts_currency_and_launches(): void
    {
        $this->partner->forceFill(['ad_account_id' => null, 'page_id' => null, 'ad_account_currency' => null, 'confirmed_at' => null])->save();
        $c = $this->pay($this->approve($this->submit()));
        $this->assertSame('ready', $c->status);

        $this->partner->forceFill(['ad_account_id' => 'PARTNER_ACCOUNT', 'page_id' => 'PARTNER_PAGE', 'ad_account_currency' => 'EUR', 'confirmed_at' => now()])->save();
        app(BoostPartnerService::class)->launchReady($this->partner->fresh());
        $c = $this->launch($c);

        $this->assertSame('EUR', $c->currency_code);
        $this->assertNotNull($c->meta_campaign_id);
        $this->assertSame('in_review', $c->status);
    }

    public function test_a_stop_that_lands_while_the_sync_reads_meta_is_not_overwritten(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        MetaAdsServiceFake::$onAdState = function () use ($c) {
            MetaAdsServiceFake::$onAdState = null;
            app(BoostPartnerService::class)->stop($c, $this->partnerUser, BoostPartnerService::STOP_BY_PARTNER);
        };

        app(BoostPartnerSync::class)->run();

        $this->assertSame('stopped', $c->fresh()->status);
    }

    public function test_a_payment_cannot_be_withdrawn_after_launch(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'Saturday Jazz']);

        $this->expectException(BoostPartnerException::class);
        app(BoostPartnerService::class)->withdrawPayment($c->fresh(), $this->partnerUser);
    }

    public function test_a_request_on_a_schedule_that_left_the_partner_cannot_be_resent(): void
    {
        $c = $this->submit();
        $newOwner = $this->createOwner();
        $this->role->forceFill(['user_id' => $newOwner->id])->save();
        app(BoostPartnerService::class)->declineOpenRequestsForRole($this->role);

        $this->expectException(BoostPartnerException::class);
        app(BoostPartnerService::class)->edit($c->fresh(), $this->business, ['headline' => 'Again']);
    }

    public function test_a_removed_team_member_cannot_stop_or_open_the_boost(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $this->role->users()->detach($this->business->id);

        $this->actingAs($this->business)->get(route('boost.show', ['hash' => $c->hashedId()]))->assertForbidden();
        $this->actingAs($this->business)->post(route('boost.partner.stop', ['hash' => $c->hashedId()]))->assertForbidden();
        $this->assertSame('in_review', $c->fresh()->status);
    }

    public function test_the_partner_still_opens_a_campaign_whose_event_was_deleted(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $this->event->delete();

        $this->actingAs($this->partnerUser)->get(route('boost.show', ['hash' => $c->hashedId()]))->assertOk();
    }

    public function test_a_login_partner_without_a_token_never_falls_back_to_the_fake_or_the_platform(): void
    {
        $this->partner->forceFill(['connection_method' => BoostPartner::METHOD_LOGIN, 'meta_token' => null])->save();
        $c = $this->submit();

        $this->expectException(MetaApiException::class);
        MetaAdsService::forCampaign($c->fresh());
    }

    public function test_a_budget_changed_and_changed_back_moves_on_again(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        app(BoostPartnerService::class)->edit($c, $this->business, ['budget' => 80]);
        $this->assertSame('awaiting_payment', $c->fresh()->status);

        app(BoostPartnerService::class)->edit($c->fresh(), $this->business, ['budget' => 50]);

        $this->assertSame('in_review', $c->fresh()->status);
        Queue::assertPushed(LaunchPartnerBoost::class, 2);
    }

    public function test_the_venue_an_event_is_at_cannot_stop_its_boost(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $venueOwner = $this->createOwner();
        $venue = $this->createRole($venueOwner, 'venue');
        $this->event->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->actingAs($venueOwner)->post(route('boost.partner.stop', ['hash' => $c->hashedId()]))->assertForbidden();
        $this->assertSame('in_review', $c->fresh()->status);
    }

    public function test_a_cleared_description_stays_cleared(): void
    {
        $c = $this->submit(['description' => 'Free entry']);
        app(BoostPartnerService::class)->edit($c, $this->business, ['description' => '']);

        $this->assertNull($c->fresh()->currentVersion()->description);
    }

    public function test_meta_budgets_are_whole_units_for_currencies_without_cents(): void
    {
        $this->assertSame(5000, MetaAdsService::minorUnits(50, 'USD'));
        $this->assertSame(5000, MetaAdsService::minorUnits(5000, 'JPY'));
    }

    public function test_disconnect_stops_running_boosts_and_keeps_waiting_requests(): void
    {
        $live = $this->launch($this->pay($this->approve($this->submit())));
        $this->event = $this->createEvent($this->role, ['starts_at' => now()->addDays(12)->format('Y-m-d H:i:s'), 'flyer_image_url' => 'demo_flyer_dj.jpg']);
        $waiting = $this->submit();

        $this->actingAs($this->partnerUser)->post(route('boost.partner.settings.disconnect'))->assertRedirect();

        $this->assertSame('stopped', $live->fresh()->status);
        $this->assertSame('pending_approval', $waiting->fresh()->status);
        $this->assertNull($this->partner->fresh()->ad_account_id);
    }

    // ------------------------------------------------------- what the week's review found

    public function test_a_payment_for_a_budget_changed_since_is_refused(): void
    {
        $c = $this->approve($this->submit());

        // The partner charged for the 50 it read; the Business asked for 500 a minute later.
        app(BoostPartnerService::class)->edit($c, $this->business, ['budget' => 500]);

        try {
            app(BoostPartnerService::class)->confirmPayment($c, ['reference' => 'pi_1', 'amount' => '60.00', 'currency' => 'USD', 'budget' => '50.00'], $this->partnerUser);
            $this->fail('a payment taken for 50 was recorded against 500');
        } catch (BoostPartnerException $e) {
            $this->assertSame('stale_budget', $e->errorCode);
        }

        $this->assertFalse($c->fresh()->isPaidCurrent());
        Queue::assertNotPushed(LaunchPartnerBoost::class);

        // Paid for the budget as it stands, it goes.
        app(BoostPartnerService::class)->confirmPayment($c, ['reference' => 'pi_2', 'amount' => '600.00', 'currency' => 'USD', 'budget' => '500.00'], $this->partnerUser);
        Queue::assertPushed(LaunchPartnerBoost::class, 1);
    }

    public function test_approving_with_a_payment_for_a_changed_budget_does_neither(): void
    {
        $c = $this->submit();
        // A budget edit does not raise the version, so the approval alone cannot see it.
        app(BoostPartnerService::class)->edit($c, $this->business, ['budget' => 500]);
        $this->assertSame(1, (int) $c->fresh()->version);

        try {
            app(BoostPartnerService::class)->approve($c, 1, null, $this->partnerUser, ['reference' => 'pi_1', 'amount' => '60.00', 'currency' => 'USD', 'budget' => '50.00']);
            $this->fail('approved and paid against a budget that was not the one paid for');
        } catch (BoostPartnerException $e) {
            $this->assertSame('stale_budget', $e->errorCode);
        }

        $this->assertNull($c->fresh()->approved_version);
        $this->assertFalse($c->fresh()->isPaidCurrent());
    }

    public function test_a_boost_paused_for_an_edit_cannot_go_below_what_it_spent(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $c->forceFill(['actual_spend' => 30])->save();

        app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'Saturday Jazz']);
        $this->assertSame('pending_approval', $c->fresh()->status);

        // Resumed, Meta would refuse a lifetime budget under what was spent, after approval and payment.
        $this->expectException(BoostPartnerException::class);
        $this->expectExceptionMessage(__('messages.boost_partner_budget_below_spend'));
        app(BoostPartnerService::class)->edit($c->fresh(), $this->business, ['budget' => 20]);
    }

    public function test_a_boost_declined_after_it_ran_is_still_read_to_its_end(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'Saturday Jazz']);
        app(BoostPartnerService::class)->decline($c, 'Not this one', $this->partnerUser);
        $this->assertSame('declined', $c->fresh()->status);

        MetaAdsServiceFake::$dailySpend = [now('America/New_York')->format('Y-m-d') => 7.25];
        app(BoostPartnerSync::class)->run();

        $this->assertSame(1, $c->fresh()->spendDays()->count(), 'what it spent before it was paused is on the statement');
        $this->assertSame(7.25, (float) $c->fresh()->actual_spend);
    }

    public function test_a_boost_paused_for_an_edit_has_its_spend_read_and_is_never_final(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        app(BoostPartnerService::class)->edit($c, $this->business, ['headline' => 'Saturday Jazz']);
        $this->assertSame('pending_approval', $c->fresh()->status);

        MetaAdsServiceFake::$dailySpend = [now('America/New_York')->format('Y-m-d') => 9.5];
        app(BoostPartnerSync::class)->run();

        // What it spent before the pause is what the list and the spend floor read.
        $this->assertSame(9.5, (float) $c->fresh()->actual_spend);

        // Waiting on approval past its end date and with its spend settled: an ended boost would
        // be final now, and this one may still be given a new end and run again.
        $c->fresh()->forceFill(['scheduled_end' => now()->subDays(30)])->saveQuietly();
        app(BoostPartnerSync::class)->run();
        $this->assertNull($c->fresh()->spend_final_at, 'it may run again');
    }

    public function test_a_resent_boost_is_not_final_until_it_ends_again(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $c->forceFill(['status' => 'rejected', 'spend_final_at' => now()])->save();

        app(BoostPartnerService::class)->edit($c, $this->business, ['primary_text' => 'Live trio tonight']);
        $this->approve($c);
        $c = $this->launch($c);

        $this->assertNotNull($c->meta_campaign_id);
        $this->assertNull($c->spend_final_at, 'its last read after it stops again must not be skipped');
    }

    public function test_a_request_with_no_picture_is_refused_when_it_is_made(): void
    {
        $this->event = $this->createEvent($this->role, ['starts_at' => now()->addDays(12)->format('Y-m-d H:i:s')]);

        try {
            $this->submit();
            $this->fail('a request Meta would refuse at launch was taken');
        } catch (BoostPartnerException $e) {
            $this->assertSame(__('messages.boost_partner_image_required'), $e->getMessage());
        }

        $this->assertSame(0, BoostCampaign::where('event_id', $this->event->id)->count());
    }

    public function test_an_edit_to_a_missing_picture_is_refused_before_meta_is_asked(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $c->forceFill(['status' => 'active'])->save();
        Event::whereKey($this->event->id)->update(['flyer_image_url' => null]);
        MetaAdsServiceFake::$calls = [];

        try {
            app(BoostPartnerService::class)->edit($c, $this->business, ['use_event_image' => true]);
            $this->fail('an ad with no picture was sent back for approval');
        } catch (BoostPartnerException) {
        }

        $this->assertSame([], MetaAdsServiceFake::$calls, 'the running ad was not paused for an edit that was refused');
        $this->assertSame('active', $c->fresh()->status);
    }

    public function test_a_boost_stopped_days_ago_is_not_read_over_a_backwards_range(): void
    {
        $c = $this->launch($this->pay($this->approve($this->submit())));
        $c->forceFill(['status' => 'stopped', 'launched_at' => now()->subDays(12), 'stopped_at' => now()->subDays(8)])->save();
        MetaAdsServiceFake::$calls = [];

        app(BoostPartnerSync::class)->run();

        // The last three days begin after the two the read covers past its stop: Meta refuses that.
        $this->assertNotContains('dailySpend', collect(MetaAdsServiceFake::$calls)->pluck('method')->all());
        $this->assertNotNull($c->fresh()->meta_synced_at, 'its totals are still written');
    }
}
