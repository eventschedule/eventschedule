<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedPush;
use App\Models\AnalyticsAppearancesDaily;
use App\Models\AnalyticsDaily;
use App\Models\AnalyticsReferrersDaily;
use App\Models\AuditLog;
use App\Models\BoostCampaign;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Demo\DemoService;
use App\Services\Promotions\PromotionBillingService;
use App\Services\Schedules\DigitalOceanService;
use App\Services\Ticketing\InstallmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Stripe\Exception\ApiConnectionException;
use Stripe\StripeClient;
use Stripe\Subscription;
use Symfony\Component\Mime\Email;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The two doors through which an owner deletes their own schedule: the form
 * (RoleController::delete()) and the API (ApiScheduleController::destroy()), pinned step by step
 * before they became one Action (docs/REFACTOR_PLAN.md, lane 12).
 *
 * They did not do the same teardown until the owner decided (2026-12-01) that the API's delete is
 * the website's: the row is deleted, and the sponsor logos, a direct custom domain, the installment
 * plans of the schedule's sales and the owner's push go with it on both. Billing comes first on
 * both (DeletingCancelsBillingTest); the Outlook subscription is MicrosoftCalendarReviewFixesTest's.
 */
class ScheduleDeleteDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('filesystems.default'));
        config(['mail.default' => 'array']);
    }

    private function apiKey(User $user): string
    {
        $raw = 'testapikey_'.Str::random(24);
        $user->api_key = substr(hash('sha256', $raw), 0, 8);
        $user->api_key_hash = Hash::make($raw);
        $user->save();

        return $raw;
    }

    private function stored(string $name): string
    {
        return config('filesystems.default') == 'local' ? 'public/'.$name : $name;
    }

    /** A schedule with everything the doors tear down, and a member besides its owner. */
    private function fullSchedule(User $owner, string $type = 'talent', array $attrs = []): Role
    {
        $role = $this->createRole($owner, $type, array_merge([
            'profile_image_url' => 'profile_abc.png',
            'header_image_url' => 'header_abc.png',
            'background_image_url' => 'background_abc.png',
            'sponsor_logos' => json_encode([['name' => 'A', 'logo' => 'sponsor_abc.png'], ['name' => 'B', 'logo' => '']]),
        ], $attrs));

        foreach (['profile_abc.png', 'header_abc.png', 'background_abc.png', 'sponsor_abc.png'] as $file) {
            Storage::put($this->stored($file), 'x');
        }

        $member = User::factory()->create(['email' => 'member@gmail.com', 'name' => 'Member']);
        $role->users()->attach($member->id, ['level' => 'admin']);

        $date = now()->toDateString();
        AnalyticsDaily::create(['role_id' => $role->id, 'date' => $date, 'desktop_views' => 1, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);
        AnalyticsReferrersDaily::create(['role_id' => $role->id, 'date' => $date, 'source' => 'direct', 'domain' => 'x.com', 'views' => 1]);
        AnalyticsAppearancesDaily::create(['role_id' => $role->id, 'schedule_role_id' => $role->id, 'date' => $date, 'desktop_views' => 1, 'mobile_views' => 0, 'tablet_views' => 0, 'unknown_views' => 0]);

        return $role->fresh();
    }

    /** A credit-funded boost on an event that outlives the delete (an event's own delete stops its boosts). */
    private function boost(Role $role, User $owner, Event $event): BoostCampaign
    {

        $campaign = BoostCampaign::create(array_merge([
            'event_id' => $event->id,
            'role_id' => $role->id,
            'user_id' => $owner->id,
            'channel' => 'network',
            'name' => 'Promo',
            'status' => 'active',
            'moderation_status' => 'approved',
            'billing_status' => 'charged',
            'user_budget' => 100,
            'total_charged' => 100,
            'pricing_model' => 'cpm',
            'unit_rate_micros' => PromotionBillingService::toMicros(2.00),
            'budget_micros' => PromotionBillingService::toMicros(100),
        ]));
        $campaign->markup_rate = 0;
        $campaign->save();

        return $campaign;
    }

    private function analyticsLeft(Role $role): int
    {
        return AnalyticsDaily::where('role_id', $role->id)->count()
            + AnalyticsReferrersDaily::where('role_id', $role->id)->count()
            + AnalyticsAppearancesDaily::where('role_id', $role->id)->count();
    }

    /** @return array<int, Email> */
    private function sentMail(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($m) => $m->getOriginalMessage())->all();
    }

    private function mockGoogle(bool $expectDelete): void
    {
        $google = Mockery::mock(GoogleCalendarService::class);
        $google->shouldReceive('ensureValidToken')->andReturn(true);
        if ($expectDelete) {
            $google->shouldReceive('deleteWebhook')->once()->with('hook-1', 'res-1')->andReturn(true);
        } else {
            $google->shouldReceive('deleteWebhook')->never();
        }
        $this->app->instance(GoogleCalendarService::class, $google);
    }

    // The form

    public function test_the_form_refuses_a_member_who_is_not_the_owner(): void
    {
        $owner = $this->createOwner();
        $role = $this->fullSchedule($owner);
        $member = User::where('email', 'member@gmail.com')->first();

        $this->actingAs($member)->from('/somewhere')
            ->delete(route('role.delete', ['subdomain' => $role->subdomain]))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertNotNull(Role::find($role->id));
        Storage::assertExists($this->stored('profile_abc.png'));
    }

    public function test_the_form_refuses_the_demo_schedule(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['subdomain' => DemoService::DEMO_ROLE_SUBDOMAIN]);

        $this->actingAs($owner)->from('/somewhere')
            ->delete(route('role.delete', ['subdomain' => $role->subdomain]))
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.demo_mode_settings_disabled'));

        $this->assertNotNull(Role::find($role->id));
    }

    public function test_the_form_tears_everything_down_and_deletes_the_row(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['google_token' => 'tok', 'name' => 'Aaron'])->save();
        $role = $this->fullSchedule($owner, 'talent', [
            'google_webhook_id' => 'hook-1',
            'google_webhook_resource_id' => 'res-1',
            'custom_domain_mode' => 'direct',
            'custom_domain_host' => 'events.example.org',
        ]);
        $subdomain = $role->subdomain;

        $this->mockGoogle(true);
        $do = Mockery::mock(DigitalOceanService::class);
        $do->shouldReceive('isConfigured')->andReturn(true);
        $do->shouldReceive('removeDomain')->once()->with('events.example.org')->andReturn(true);
        $this->app->instance(DigitalOceanService::class, $do);
        Cache::put('custom_domain:events.example.org', 'cached', 600);

        // A talent's event with no other performer goes with it; one with a second performer stays.
        $alone = $this->createEvent($role);
        $other = $this->createRole($this->createOwner(), 'talent');
        $shared = $this->createEvent($role);
        $shared->roles()->attach($other->id, ['is_accepted' => true]);

        $campaign = $this->boost($role, $owner, $shared);

        $installments = Mockery::spy(InstallmentService::class);
        $this->app->instance(InstallmentService::class, $installments);

        $this->actingAs($owner)
            ->delete(route('role.delete', ['subdomain' => $subdomain]))
            ->assertRedirect(route('home'))
            ->assertSessionHas('message', __('messages.deleted_schedule'));

        $this->assertNull(Role::find($role->id));

        foreach (['profile_abc.png', 'header_abc.png', 'background_abc.png', 'sponsor_abc.png'] as $file) {
            Storage::assertMissing($this->stored($file));
        }

        $this->assertFalse(Cache::has('custom_domain:events.example.org'));
        $this->assertNull(Event::find($alone->id));
        $this->assertNotNull(Event::find($shared->id));
        $this->assertSame(0, $this->analyticsLeft($role));

        $audit = AuditLog::where('action', AuditService::SCHEDULE_DELETE)->where('model_id', $role->id)->sole();
        $this->assertSame($owner->id, (int) $audit->user_id);
        $this->assertSame('Role', $audit->model_type);
        $this->assertSame('Test Schedule', $audit->metadata);

        $this->assertSame('cancelled', $campaign->fresh()->status);
        $this->assertSame('refunded', $campaign->fresh()->billing_status, 'the unspent credit is given back');

        $installments->shouldHaveReceived('cancelPlansForSales')->once()
            ->withArgs(fn ($ids, $reason) => $reason === 'schedule_deleted');

        $mail = $this->sentMail();
        $this->assertCount(1, $mail);
        $this->assertEqualsCanonicalizing(['member@gmail.com', $owner->email], collect($mail[0]->getTo())->map->getAddress()->all(),
            'the members, owner included');
        $this->assertStringContainsString('subdomain='.$subdomain.'>', $mail[0]->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
    }

    public function test_the_form_pushes_to_the_owner(): void
    {
        config(['services.onesignal.app_id' => 'app', 'services.onesignal.rest_api_key' => 'key']);
        $owner = $this->createOwner();
        $owner->forceFill(['push_settings' => ['enabled' => true]])->save();
        $role = $this->createRole($owner, 'venue', ['name' => 'Pushed']);

        Bus::fake([SendQueuedPush::class]);

        $this->actingAs($owner)->delete(route('role.delete', ['subdomain' => $role->subdomain]))->assertRedirect(route('home'));

        Bus::assertDispatched(SendQueuedPush::class, 1);
    }

    public function test_the_form_tears_down_a_venue_without_touching_its_events(): void
    {
        $owner = $this->createOwner();
        $role = $this->fullSchedule($owner, 'venue');
        $event = $this->createEvent($role);
        $this->mockGoogle(false);

        $this->actingAs($owner)->delete(route('role.delete', ['subdomain' => $role->subdomain]))->assertRedirect(route('home'));

        $this->assertNull(Role::find($role->id));
        $this->assertNotNull(Event::find($event->id));
    }

    // The API

    public function test_the_api_answers_404_for_a_schedule_the_caller_does_not_own(): void
    {
        $owner = $this->createOwner();
        $role = $this->fullSchedule($owner);
        $member = User::where('email', 'member@gmail.com')->first();

        $this->deleteJson('/api/schedules/'.$role->subdomain, [], ['X-API-Key' => $this->apiKey($member)])
            ->assertStatus(404)->assertExactJson(['error' => 'Schedule not found']);

        $this->assertFalse((bool) $role->fresh()->is_deleted);
        Storage::assertExists($this->stored('profile_abc.png'));
    }

    public function test_the_api_answers_404_for_a_schedule_already_deleted(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['is_deleted' => true]);

        $this->deleteJson('/api/schedules/'.$role->subdomain, [], ['X-API-Key' => $this->apiKey($owner)])
            ->assertStatus(404);
    }

    public function test_the_api_answers_502_when_billing_will_not_cancel(): void
    {
        $owner = $this->createOwner();
        $role = $this->fullSchedule($owner, 'venue');

        DB::table('roles')->where('id', $role->id)->update(['stripe_id' => 'cus_x']);
        DB::table('subscriptions')->insert([
            'role_id' => $role->id, 'type' => 'default', 'stripe_id' => 'sub_x', 'stripe_status' => 'active',
            'stripe_price' => 'price_pro_monthly', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app->bind(StripeClient::class, fn () => new class
        {
            public object $subscriptions;

            public function __construct()
            {
                $this->subscriptions = new class
                {
                    public function cancel($id, $params = null, $opts = null)
                    {
                        throw new ApiConnectionException('down');
                    }

                    public function retrieve($id, $params = null, $opts = null)
                    {
                        return Subscription::constructFrom(['id' => $id, 'status' => 'active']);
                    }
                };
            }
        });

        $this->deleteJson('/api/schedules/'.$role->subdomain, [], ['X-API-Key' => $this->apiKey($owner)])
            ->assertStatus(502)->assertExactJson(['error' => __('messages.delete_subscription_cancel_failed')]);

        $this->assertFalse((bool) Role::find($role->id)->is_deleted);
        Storage::assertExists($this->stored('profile_abc.png'));
    }

    /**
     * The owner's decision (2026-12-01): a delete through the API is the website's Delete. Until
     * then the API kept the row and released its address, and left the sponsor logos, a direct
     * custom domain, the installment plans of the schedule's sales and the owner's push alone.
     */
    public function test_the_api_tears_down_and_deletes_the_row_as_the_form_does(): void
    {
        config([
            'services.digitalocean.api_token' => 'test-token',
            'services.digitalocean.app_id' => 'app-123',
        ]);
        $sentDomains = null;
        Http::fake([
            'api.digitalocean.com/v2/apps/*' => function ($request) use (&$sentDomains) {
                if ($request->method() === 'PUT') {
                    $sentDomains = array_column($request->data()['spec']['domains'] ?? [], 'domain');

                    return Http::response(['app' => ['spec' => ['domains' => []]]], 200);
                }

                $domains = [['domain' => 'eventschedule.com', 'type' => 'PRIMARY', 'zone' => ''], ['domain' => 'events.example.org', 'type' => 'ALIAS', 'zone' => '']];

                return Http::response(['app' => [
                    'spec' => ['name' => 'eventschedule', 'domains' => $domains],
                    'domains' => array_map(fn ($domain) => ['spec' => $domain, 'phase' => 'ACTIVE'], $domains),
                ]], 200);
            },
        ]);

        $owner = $this->createOwner();
        $owner->forceFill(['google_token' => 'tok', 'name' => 'Aaron'])->save();
        $role = $this->fullSchedule($owner, 'talent', [
            'google_webhook_id' => 'hook-1',
            'google_webhook_resource_id' => 'res-1',
            'custom_domain_mode' => 'direct',
            'custom_domain_host' => 'events.example.org',
        ]);
        $subdomain = $role->subdomain;

        $this->mockGoogle(true);
        Cache::put('custom_domain:events.example.org', 'cached', 600);

        $alone = $this->createEvent($role);
        $other = $this->createRole($this->createOwner(), 'talent');
        $shared = $this->createEvent($role);
        $shared->roles()->attach($other->id, ['is_accepted' => true]);
        $campaign = $this->boost($role, $owner, $shared);

        $installments = Mockery::spy(InstallmentService::class);
        $this->app->instance(InstallmentService::class, $installments);

        config(['services.onesignal.app_id' => 'app', 'services.onesignal.rest_api_key' => 'key']);
        $owner->forceFill(['push_settings' => ['enabled' => true]])->save();
        Bus::fake([SendQueuedPush::class]);

        $response = $this->deleteJson('/api/schedules/'.$subdomain, [], ['X-API-Key' => $this->apiKey($owner)]);
        $response->assertOk();
        $this->assertSame(json_encode(['data' => ['message' => 'Schedule deleted successfully']], JSON_PRETTY_PRINT), $response->getContent());

        $this->assertNull(Role::find($role->id), 'the row is deleted, as the form deletes it');

        foreach (['profile_abc.png', 'header_abc.png', 'background_abc.png', 'sponsor_abc.png'] as $file) {
            Storage::assertMissing($this->stored($file));
        }

        $this->assertSame(['eventschedule.com'], $sentDomains, 'the direct custom domain is given back to DigitalOcean');
        $this->assertFalse(Cache::has('custom_domain:events.example.org'));
        $this->assertNull(Event::find($alone->id));
        $this->assertNotNull(Event::find($shared->id));
        $this->assertSame(0, $this->analyticsLeft($role));

        $audit = AuditLog::where('action', AuditService::SCHEDULE_DELETE)->where('model_id', $role->id)->sole();
        $this->assertSame($owner->id, (int) $audit->user_id);
        $this->assertSame('Role', $audit->model_type);
        $this->assertSame('Test Schedule', $audit->metadata);

        $this->assertSame('cancelled', $campaign->fresh()->status);
        $this->assertSame('refunded', $campaign->fresh()->billing_status, 'the unspent credit is given back');
        $installments->shouldHaveReceived('cancelPlansForSales')->once()
            ->withArgs(fn ($ids, $reason) => $reason === 'schedule_deleted');
        Bus::assertDispatched(SendQueuedPush::class, 1);

        $mail = $this->sentMail();
        $this->assertCount(1, $mail);
        $this->assertEqualsCanonicalizing(['member@gmail.com', $owner->email], collect($mail[0]->getTo())->map->getAddress()->all(),
            'the members, owner included');
        $this->assertStringContainsString('subdomain='.$subdomain.'>', $mail[0]->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
    }

    public function test_the_api_ends_the_outlook_subscription(): void
    {
        config()->set('services.microsoft', [
            'client_id' => 'test-client-id', 'client_secret' => 'test-secret',
            'redirect' => 'https://app.test/microsoft-calendar/callback', 'tenant' => 'common',
            'webhook_secret' => 'test-webhook-secret',
        ]);
        $owner = $this->createOwner();
        $owner->forceFill(['microsoft_token' => 'owner-token', 'microsoft_refresh_token' => 'r', 'microsoft_token_expires_at' => now()->addHour()])->save();
        $role = $this->createRole($owner, 'venue', ['microsoft_webhook_id' => 'sub-api', 'microsoft_webhook_expires_at' => now()->addDay()]);

        Http::fake(['graph.microsoft.com/*' => Http::response('', 204)]);

        $this->deleteJson('/api/schedules/'.$role->subdomain, [], ['X-API-Key' => $this->apiKey($owner)])->assertOk();

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), '/subscriptions/sub-api'));
    }

    public function test_the_api_leaves_a_venues_events(): void
    {
        $owner = $this->createOwner();
        $role = $this->fullSchedule($owner, 'venue');
        $event = $this->createEvent($role);

        $this->deleteJson('/api/schedules/'.$role->subdomain, [], ['X-API-Key' => $this->apiKey($owner)])->assertOk();

        $this->assertNotNull(Event::find($event->id));
    }
}
