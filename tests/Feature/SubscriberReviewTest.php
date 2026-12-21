<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottleRequests;
use App\Jobs\SendQueuedEmail;
use App\Mail\SubscriptionConfirmation;
use App\Models\AudienceSetting;
use App\Models\BackupJob;
use App\Models\NewsletterUnsubscribe;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\UsageDaily;
use App\Models\User;
use App\Services\Admin\UsageTrackingService;
use App\Services\Backups\BackupExporter;
use App\Services\Backups\BackupImporter;
use App\Services\Ticketing\AudienceOptIn;
use App\Utils\HoneypotUtils;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Issue #144: a flood of made-up sign-ups on a schedule's newsletter form, sent to harm the sender's
 * reputation. Two answers. The owner can hold every new sign-up for review (AudienceSetting), so
 * nothing is mailed until they approve it; and where the install has Turnstile keys, the signup
 * forms carry the challenge.
 */
class SubscriberReviewTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createOwner();
        $this->role = $this->createRole($this->owner);
    }

    private function join(array $payload = [], bool $json = false)
    {
        $payload += ['email' => 'fan@fans.test', 'name' => 'A Fan'];
        $url = route('role.audience.join', ['subdomain' => $this->role->subdomain]);

        return $json
            ? $this->postJson($url, $payload)
            : $this->from($this->role->getGuestUrl())->post($url, $payload);
    }

    private function followersTab()
    {
        return $this->actingAs($this->owner)
            ->get(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'followers']));
    }

    public function test_without_review_a_sign_up_is_mailed_as_before(): void
    {
        Queue::fake();

        $this->join();

        $subscriber = RoleSubscriber::sole();
        $this->assertNull($subscriber->held_at);
        $this->assertNotNull($subscriber->confirm_token);
        Queue::assertPushed(SendQueuedEmail::class);
    }

    public function test_a_reviewed_schedule_holds_the_sign_up_and_mails_nobody(): void
    {
        Queue::fake();
        AudienceSetting::storeReviewSignups($this->role, true);

        $this->join([], true)
            ->assertOk()
            ->assertJson(['success' => true, 'message' => __('messages.subscription_awaiting_review')]);

        $subscriber = RoleSubscriber::sole();
        $this->assertNotNull($subscriber->held_at);
        $this->assertNull($subscriber->confirm_token);
        $this->assertNull($subscriber->confirmed_at);
        Queue::assertNotPushed(SendQueuedEmail::class);
    }

    public function test_a_confirmed_subscriber_hears_the_same_sentence_as_a_new_one(): void
    {
        // The form says nothing different about an address already on the list, or it tells a
        // stranger who is subscribed. With review on, that includes the rate-limited and the
        // already-confirmed answers.
        Queue::fake();
        AudienceSetting::storeReviewSignups($this->role, true);
        RoleSubscriber::create([
            'role_id' => $this->role->id,
            'email' => 'old@fans.test',
            'name' => 'Old Fan',
            'confirmed_at' => now(),
            'token' => RoleSubscriber::newToken(),
        ]);

        $this->join(['email' => 'old@fans.test'], true)
            ->assertJson(['message' => __('messages.subscription_awaiting_review')]);
        $this->assertNull(RoleSubscriber::where('email', 'old@fans.test')->value('held_at'));
        Queue::assertNotPushed(SendQueuedEmail::class);
    }

    public function test_a_second_try_at_an_unconfirmed_row_is_held_and_its_old_link_stops_working(): void
    {
        Queue::fake();
        $pending = RoleSubscriber::create([
            'role_id' => $this->role->id,
            'email' => 'fan@fans.test',
            'name' => 'A Fan',
            'token' => RoleSubscriber::newToken(),
            'confirm_token' => RoleSubscriber::newToken(),
        ]);
        AudienceSetting::storeReviewSignups($this->role, true);

        $this->join();

        $pending->refresh();
        $this->assertNotNull($pending->held_at);
        $this->assertNull($pending->confirm_token);
        Queue::assertNotPushed(SendQueuedEmail::class);
    }

    /**
     * Review turned off with a sign-up still waiting, and the person signs up again: they are sent
     * the confirmation, and once they confirm they are a subscriber and nothing else. Left held,
     * the row was mailed by newsletters and still listed under Awaiting your review, where Delete
     * removed a real subscriber.
     */
    public function test_a_held_sign_up_that_is_sent_its_confirmation_and_confirms_is_no_longer_waiting(): void
    {
        Queue::fake();
        AudienceSetting::storeReviewSignups($this->role, true);
        $this->join();
        AudienceSetting::storeReviewSignups($this->role, false);

        $this->join();

        $subscriber = RoleSubscriber::sole();
        $this->assertNull($subscriber->held_at, 'a confirmation sent ends the review');
        Queue::assertPushed(SendQueuedEmail::class);

        // Held again by hand, as a row confirmed under the old code would be: confirming clears it.
        $subscriber->forceFill(['held_at' => now()])->save();
        $this->post(route('subscriber.confirm', ['token' => $subscriber->confirm_token]));

        $subscriber->refresh();
        $this->assertNotNull($subscriber->confirmed_at);
        $this->assertNull($subscriber->held_at, 'confirmed is never also awaiting review');
    }

    /** A buyer who ticks the audience box at checkout confirms a sign-up that was waiting for review. */
    public function test_a_checkout_opt_in_confirms_a_held_sign_up_and_ends_its_review(): void
    {
        Queue::fake();
        AudienceSetting::storeReviewSignups($this->role, true);
        $this->join();
        $event = $this->createEvent($this->role, ['creator_role_id' => $this->role->id]);

        AudienceOptIn::captureAudienceOptIn(true, $event, 'fan@fans.test', 'A Fan');

        $subscriber = RoleSubscriber::sole();
        $this->assertNotNull($subscriber->confirmed_at);
        $this->assertNull($subscriber->held_at);
    }

    public function test_the_panel_says_the_organizer_looks_first(): void
    {
        Queue::fake();
        AudienceSetting::storeReviewSignups($this->role, true);

        $this->join()->assertRedirect();

        $this->withSession(['subscribe_done' => $this->role->subdomain])
            ->get($this->role->getGuestUrl())
            ->assertSee(__('messages.subscribe_review_heading'))
            ->assertDontSee(__('messages.subscribe_done_heading'));
    }

    public function test_the_owner_sees_the_queue_apart_from_the_list(): void
    {
        AudienceSetting::storeReviewSignups($this->role, true);
        RoleSubscriber::create([
            'role_id' => $this->role->id,
            'email' => 'spam@bots.test',
            'name' => 'Spam Bot',
            'token' => RoleSubscriber::newToken(),
            'held_at' => now(),
        ]);

        $this->followersTab()
            ->assertOk()
            ->assertSee(__('messages.subscriber_review_waiting'))
            ->assertSee('spam@bots.test')
            ->assertSee(route('role.subscribers.approve', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId(RoleSubscriber::sole()->id)]), false)
            // Not in the empty state, though no sign-up is on the list yet.
            ->assertDontSee(__('messages.no_followers'));
    }

    public function test_approving_sends_the_confirmation_and_clears_the_hold(): void
    {
        Queue::fake();
        $held = RoleSubscriber::create([
            'role_id' => $this->role->id,
            'email' => 'real@fans.test',
            'name' => 'Real Fan',
            'token' => RoleSubscriber::newToken(),
            'held_at' => now(),
        ]);

        $this->actingAs($this->owner)
            ->post(route('role.subscribers.approve', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($held->id)]))
            ->assertRedirect();

        $held->refresh();
        $this->assertNull($held->held_at);
        $this->assertNotNull($held->confirm_token);
        $this->assertNull($held->confirmed_at, 'approving is not confirming: the person still opens their link');
        Queue::assertPushed(SendQueuedEmail::class, fn ($job) => $this->queuedMailable($job) instanceof SubscriptionConfirmation
            && $this->queuedRecipient($job) === 'real@fans.test');
    }

    public function test_approving_twice_sends_one_email(): void
    {
        Queue::fake();
        $held = RoleSubscriber::create([
            'role_id' => $this->role->id,
            'email' => 'real@fans.test',
            'token' => RoleSubscriber::newToken(),
            'held_at' => now(),
        ]);
        $url = route('role.subscribers.approve', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($held->id)]);

        $this->actingAs($this->owner)->post($url);
        $this->actingAs($this->owner)->post($url);

        Queue::assertPushed(SendQueuedEmail::class, 1);
    }

    public function test_deleting_the_queue_keeps_the_list_and_a_returning_subscriber(): void
    {
        $spam = RoleSubscriber::create(['role_id' => $this->role->id, 'email' => 'spam@bots.test', 'token' => RoleSubscriber::newToken(), 'held_at' => now()]);
        $listed = RoleSubscriber::create(['role_id' => $this->role->id, 'email' => 'listed@fans.test', 'token' => RoleSubscriber::newToken(), 'confirmed_at' => now()]);
        // Confirmed once, unsubscribed, and signed up again while review was on.
        $returning = RoleSubscriber::create(['role_id' => $this->role->id, 'email' => 'back@fans.test', 'token' => RoleSubscriber::newToken(), 'confirmed_at' => now()->subYear(), 'held_at' => now()]);
        NewsletterUnsubscribe::create(['role_id' => $this->role->id, 'email' => 'back@fans.test', 'unsubscribed_at' => now()]);

        $this->actingAs($this->owner)
            ->delete(route('role.subscribers.delete_held', ['subdomain' => $this->role->subdomain]))
            ->assertRedirect();

        $this->assertNull(RoleSubscriber::find($spam->id));
        $this->assertNotNull(RoleSubscriber::find($listed->id));
        $this->assertNotNull($returning->fresh());
        $this->assertNull($returning->fresh()->held_at);
    }

    public function test_the_owner_turns_review_on_and_off(): void
    {
        $url = route('role.subscribers.review_settings', ['subdomain' => $this->role->subdomain]);

        $this->actingAs($this->owner)->post($url, ['review_signups' => '1'])->assertRedirect();
        $this->assertTrue(AudienceSetting::reviewsSignups($this->role));

        $this->followersTab()->assertSee('id="review_signups"', false);

        $this->actingAs($this->owner)->post($url, ['review_signups' => '0']);
        $this->assertFalse(AudienceSetting::reviewsSignups($this->role));
    }

    /** A backup carries the held sign-ups, and without the switch new ones beside them were mailed. */
    public function test_the_review_switch_travels_in_a_backup(): void
    {
        $restore = function (bool $hosted): Role {
            config(['app.hosted' => $hosted]);
            $job = BackupJob::create(['user_id' => $this->owner->id, 'type' => 'export', 'status' => 'processing']);
            $data = json_decode(json_encode(app(BackupExporter::class)->exportSchedules([$this->role->fresh()], false, $job)['json']), true);
            app(BackupImporter::class)->importSchedules($data, [0], $this->owner->id, BackupJob::create(['user_id' => $this->owner->id, 'type' => 'import', 'status' => 'processing']));

            return Role::where('user_id', $this->owner->id)->latest('id')->first();
        };

        $this->assertFalse(AudienceSetting::reviewsSignups($restore(false)));

        AudienceSetting::storeReviewSignups($this->role, true);
        $this->assertTrue(AudienceSetting::reviewsSignups($restore(false)));
        // On hosted the addresses stay behind, and the switch names nobody.
        $this->assertTrue(AudienceSetting::reviewsSignups($restore(true)));
    }

    /** The counts are of the list, and a held sign-up is not on it, whatever it did before. */
    public function test_a_held_sign_up_is_not_counted_among_the_unsubscribed(): void
    {
        foreach (['gone@fans.test' => null, 'back@fans.test' => now()] as $email => $heldAt) {
            RoleSubscriber::create(['role_id' => $this->role->id, 'email' => $email, 'token' => RoleSubscriber::newToken(), 'held_at' => $heldAt]);
            NewsletterUnsubscribe::create(['role_id' => $this->role->id, 'email' => $email, 'unsubscribed_at' => now()]);
        }

        $this->assertSame(1, $this->followersTab()->viewData('subscriberStats')['unsubscribed']);
    }

    public function test_a_viewer_or_a_stranger_cannot_review(): void
    {
        $held = RoleSubscriber::create(['role_id' => $this->role->id, 'email' => 'real@fans.test', 'token' => RoleSubscriber::newToken(), 'held_at' => now()]);
        $stranger = $this->createOwner();

        $this->actingAs($stranger)->post(route('role.subscribers.review_settings', ['subdomain' => $this->role->subdomain]), ['review_signups' => '1'])->assertForbidden();
        $this->actingAs($stranger)->post(route('role.subscribers.approve', ['subdomain' => $this->role->subdomain, 'hash' => UrlUtils::encodeId($held->id)]))->assertForbidden();
        $this->actingAs($stranger)->delete(route('role.subscribers.delete_held', ['subdomain' => $this->role->subdomain]))->assertForbidden();

        $this->assertFalse(AudienceSetting::reviewsSignups($this->role));
        $this->assertNotNull($held->fresh()->held_at);
    }

    public function test_a_held_sign_up_is_never_a_newsletter_recipient(): void
    {
        RoleSubscriber::create(['role_id' => $this->role->id, 'email' => 'spam@bots.test', 'token' => RoleSubscriber::newToken(), 'held_at' => now()]);

        $this->assertSame(0, RoleSubscriber::where('role_id', $this->role->id)->confirmed()->count());
    }

    public function test_the_signup_forms_carry_the_challenge_where_the_install_has_one(): void
    {
        config(['services.turnstile.site_key' => 'test-site-key', 'services.turnstile.secret_key' => 'test-secret']);

        $page = $this->get($this->role->getGuestUrl())->assertOk()->getContent();

        $this->assertStringContainsString('data-subscribe-turnstile', $page);
        $this->assertStringContainsString('window.esTurnstile = ', $page);
        // Fetched when the visitor starts on the form, never with the page.
        $this->assertStringNotContainsString('<script src="https://challenges.cloudflare.com/turnstile/v0/api.js', $page);
    }

    public function test_no_challenge_without_keys(): void
    {
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);

        $page = $this->get($this->role->getGuestUrl())->assertOk()->getContent();

        $this->assertStringNotContainsString('data-subscribe-turnstile', $page);
        $this->assertStringNotContainsString('window.esTurnstile = ', $page);
    }

    /** The request arrives on a custom domain, as ResolveCustomDomain marks it. */
    private function onACustomDomain(): void
    {
        $this->app['events']->listen(RouteMatched::class, fn ($matched) => $matched->request->attributes->set('custom_domain_host', 'events.band.test'));
    }

    public function test_a_custom_domain_shows_the_challenge_in_a_frame_of_ours(): void
    {
        config(['services.turnstile.site_key' => 'test-site-key', 'services.turnstile.secret_key' => 'test-secret']);
        $frame = json_encode(app_url('/sub/challenge?embed=true'));

        $this->assertStringNotContainsString($frame, $this->get($this->role->getGuestUrl())->getContent());

        $this->onACustomDomain();
        $page = $this->get($this->role->getGuestUrl())->assertOk()->getContent();

        $this->assertStringContainsString('data-subscribe-turnstile', $page);
        $this->assertStringContainsString($frame, $page);

        $response = $this->get('/sub/challenge?embed=true')->assertOk()->assertSee('test-site-key')->assertHeaderMissing('X-Frame-Options');
        $this->assertStringContainsString('frame-ancestors *', $response->headers->get('Content-Security-Policy'));
    }

    public function test_a_sign_up_without_the_challenge_is_refused_on_every_host(): void
    {
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        // No token: TurnstileUtils::verify() refuses it without asking Cloudflare.
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret', 'app.is_testing' => false]);

        foreach ([false, true] as $customDomain) {
            if ($customDomain) {
                $this->onACustomDomain();
            }

            $this->join(json: true)->assertOk()->assertJson(['success' => false, 'message' => __('messages.turnstile_verification_failed')]);
            $this->join(['cf-turnstile-response' => ['x']], json: true)->assertJson(['success' => false]);
            $this->postJson(route('role.audience.join_embed', ['subdomain' => $this->role->subdomain]), ['email' => 'fan@fans.test', 'name' => 'A Fan'])->assertJson(['success' => false]);
        }

        $this->assertSame(0, RoleSubscriber::count());
        Queue::assertNothingPushed();
    }

    public function test_each_sign_up_check_is_counted_for_its_schedule(): void
    {
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $count = fn (string $operation) => (int) UsageDaily::where('operation', $operation)->where('role_id', $this->role->id)->sum('count');

        // No challenge on the install: nothing to count.
        config(['app.hosted' => true, 'services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);
        $this->join(json: true)->assertJson(['success' => true]);
        $this->assertSame(0, (int) UsageDaily::where('operation', 'like', 'signup_%')->sum('count'));

        // With one, a sign-up that sends no answer is refused AND counted, on a custom domain too.
        config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret', 'app.is_testing' => false]);
        $this->join(['email' => 'two@fans.test'], json: true)->assertJson(['success' => false]);
        $this->onACustomDomain();
        $this->join(['email' => 'three@fans.test', 'cf-turnstile-response' => ''], json: true)->assertJson(['success' => false]);
        $this->assertSame(2, $count(UsageTrackingService::SIGNUP_CAPTCHA_NO_TOKEN));

        // The honeypot is counted apart, before the challenge is asked.
        $this->join(['email' => 'four@fans.test', HoneypotUtils::FIELD => 'http://spam.test'], json: true)->assertJson(['success' => false]);
        $this->assertSame(1, $count(UsageTrackingService::SIGNUP_HONEYPOT));
        $this->assertSame(2, $count(UsageTrackingService::SIGNUP_CAPTCHA_NO_TOKEN));
        $this->assertSame(0, $count(UsageTrackingService::SIGNUP_CAPTCHA_PASSED) + $count(UsageTrackingService::SIGNUP_CAPTCHA_REJECTED));
    }

    public function test_the_challenge_frame_is_only_there_with_keys(): void
    {
        config(['services.turnstile.site_key' => null, 'services.turnstile.secret_key' => null]);

        $this->get('/sub/challenge?embed=true')->assertNotFound();
    }

    public function test_every_unconfirmed_sign_up_is_cleared_at_once(): void
    {
        $add = fn (string $email, array $attrs = [], ?Role $role = null) => RoleSubscriber::create($attrs + ['role_id' => ($role ?? $this->role)->id, 'email' => $email, 'token' => RoleSubscriber::newToken()]);
        $other = $this->createRole($this->owner);
        $add('spam1@bots.test');
        $add('spam2@bots.test');
        $add('real@fans.test', ['confirmed_at' => now()]);
        $add('held@fans.test', ['held_at' => now()]);
        $add('elsewhere@fans.test', [], $other);
        $url = route('role.subscribers.delete_unconfirmed', ['subdomain' => $this->role->subdomain]);
        $button = trans_choice('messages.unconfirmed_subscribers_delete_all', 2, ['count' => 2]);

        $this->followersTab()->assertOk()->assertSee($button);

        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);
        $this->actingAs($viewer)->delete($url)->assertForbidden();
        $this->assertSame(5, RoleSubscriber::count());

        $this->actingAs($this->owner)->delete($url)
            ->assertRedirect(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'followers']))
            ->assertSessionHas('message', __('messages.unconfirmed_subscribers_deleted'));

        $this->assertSame(['elsewhere@fans.test', 'held@fans.test', 'real@fans.test'], RoleSubscriber::orderBy('email')->pluck('email')->all());
        $this->followersTab()->assertOk()->assertDontSee('subscribers-unconfirmed');
    }

    /** SendQueuedEmail keeps both properties protected. */
    private function queuedMailable($job)
    {
        return (new \ReflectionProperty($job, 'mailable'))->getValue($job);
    }

    private function queuedRecipient($job)
    {
        return (new \ReflectionProperty($job, 'recipient'))->getValue($job);
    }
}
