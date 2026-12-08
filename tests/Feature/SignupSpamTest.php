<?php

namespace Tests\Feature;

use App\Http\Middleware\ThrottleRequests;
use App\Models\Role;
use App\Models\RoleSubscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** Bots on a schedule's newsletter sign-up: the challenge in front of it, and clearing what they left. */
class SignupSpamTest extends TestCase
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
        $add('elsewhere@fans.test', [], $other);
        $url = route('role.subscribers.delete_unconfirmed', ['subdomain' => $this->role->subdomain]);
        $button = trans_choice('messages.unconfirmed_subscribers_delete_all', 2, ['count' => 2]);

        $this->followersTab()->assertOk()->assertSee($button);

        $viewer = $this->createOwner();
        $this->role->users()->attach($viewer->id, ['level' => 'viewer']);
        $this->actingAs($viewer)->delete($url)->assertForbidden();
        $this->assertSame(4, RoleSubscriber::count());

        $this->actingAs($this->owner)->delete($url)
            ->assertRedirect(route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'followers']))
            ->assertSessionHas('message', __('messages.unconfirmed_subscribers_deleted'));

        $this->assertSame(['elsewhere@fans.test', 'real@fans.test'], RoleSubscriber::orderBy('email')->pluck('email')->all());
        $this->followersTab()->assertOk()->assertDontSee('subscribers-unconfirmed');
    }
}
