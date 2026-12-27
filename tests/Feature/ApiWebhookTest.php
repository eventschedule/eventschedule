<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ApiWebhookController;
use App\Models\User;
use App\Models\Webhook;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Webhooks over the API: what lets Zapier, Make or n8n subscribe when somebody turns a workflow
 * on, and unsubscribe when they turn it off.
 */
class ApiWebhookTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** An address that needs no DNS to be judged public. */
    private const URL = 'https://93.184.216.34/hooks/abc';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /** @return array<string, string> */
    private function key(User $user): array
    {
        $raw = 'testapikey_'.Str::random(24);
        $user->api_key = substr(hash('sha256', $raw), 0, 8);
        $user->api_key_hash = Hash::make($raw);
        $user->save();

        return ['X-API-Key' => $raw];
    }

    public function test_an_integration_subscribes_reads_and_unsubscribes(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner);
        $key = $this->key($owner);

        $made = $this->postJson('/api/webhooks', [
            'url' => self::URL,
            'description' => 'Zapier: new sale',
            'event_types' => ['sale.paid', 'follower.created'],
        ], $key)->assertCreated()->json('data');

        $webhook = Webhook::sole();
        $this->assertSame($owner->id, $webhook->user_id);
        $this->assertSame(UrlUtils::encodeId($webhook->id), $made['id']);
        $this->assertSame(['sale.paid', 'follower.created'], $webhook->event_types);
        $this->assertTrue($made['is_active']);
        $this->assertFalse($made['all_events']);
        // The secret verifies the deliveries, and is told this once.
        $this->assertSame($webhook->secret, $made['secret']);

        $list = $this->getJson('/api/webhooks', $key)->assertOk();
        $list->assertJsonCount(1, 'data')->assertJsonPath('data.0.url', self::URL);
        $this->assertStringNotContainsString($webhook->secret, $list->getContent());

        $this->deleteJson('/api/webhooks/'.$made['id'], [], $key)->assertOk();
        $this->assertSame(0, Webhook::count());
        // Turned off twice: gone is gone.
        $this->deleteJson('/api/webhooks/'.$made['id'], [], $key)->assertNotFound();
    }

    public function test_no_types_means_all_of_them_and_the_later_ones(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner);

        $this->postJson('/api/webhooks', ['url' => self::URL], $this->key($owner))->assertCreated()
            ->assertJsonPath('data.all_events', true)
            ->assertJsonPath('data.event_types', Webhook::EVENT_TYPES);

        $this->assertNull(Webhook::sole()->event_types);
    }

    public function test_what_cannot_work_is_refused_by_field(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner);
        $key = $this->key($owner);

        foreach ([
            'url' => [[], ['url' => 'not an address'], ['url' => 'http://127.0.0.1/x'], ['url' => 'http://169.254.169.254/latest'],
                ['url' => ['a']], ['url' => url('/stripe/webhook')]],
            'event_types.0' => [['url' => self::URL, 'event_types' => ['sale.exploded']]],
            'event_types' => [['url' => self::URL, 'event_types' => 'sale.paid']],
        ] as $field => $bodies) {
            foreach ($bodies as $body) {
                $errors = $this->postJson('/api/webhooks', $body, $key)->assertStatus(422)->json('errors');
                $this->assertArrayHasKey($field, $errors, json_encode($body));
            }
        }

        $this->assertSame(0, Webhook::count());
    }

    public function test_an_account_sees_and_deletes_its_own_only(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner);
        $webhook = $owner->webhooks()->create(['url' => self::URL, 'secret' => 'shh']);

        $other = $this->createOwner();
        $this->createRole($other);
        $key = $this->key($other);

        $this->getJson('/api/webhooks', $key)->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/webhooks/'.UrlUtils::encodeId($webhook->id), [], $key)->assertNotFound();
        $this->assertSame(1, Webhook::count());

        $this->getJson('/api/webhooks')->assertUnauthorized();
        $this->postJson('/api/webhooks', ['url' => self::URL])->assertUnauthorized();
    }

    /** A free account's webhook would never send anything, so an integration is told why at once. */
    public function test_a_free_account_is_told_it_needs_pro(): void
    {
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner);
        $this->assertFalse($role->isPro());
        $key = $this->key($owner);

        $this->postJson('/api/webhooks', ['url' => self::URL], $key)->assertForbidden();
        $this->assertSame(0, Webhook::count());

        // What an account made while it paid can still be taken off.
        $webhook = $owner->webhooks()->create(['url' => self::URL, 'secret' => 'shh']);
        $this->deleteJson('/api/webhooks/'.UrlUtils::encodeId($webhook->id), [], $key)->assertOk();
    }

    public function test_an_account_has_so_many_webhooks_and_no_more(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner);

        foreach (range(1, ApiWebhookController::MAX_WEBHOOKS) as $i) {
            $owner->webhooks()->create(['url' => self::URL, 'secret' => 'shh']);
        }

        $this->postJson('/api/webhooks', ['url' => self::URL], $this->key($owner))->assertStatus(422);
        $this->assertSame(ApiWebhookController::MAX_WEBHOOKS, Webhook::count());
    }
}
