<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\SelfhostSupportController;
use App\Jobs\SendSupportReplyEmail;
use App\Mail\SupportMessageNotification;
use App\Models\SupportConversation;
use App\Models\SupportInstall;
use App\Models\SupportMessage;
use App\Services\Accounts\PersonalDataExportService;
use App\Services\Support\SupportReplies;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The nexus's side of support chat for selfhost admins (Api\SelfhostSupportController): who may
 * speak for an install, what a refusal tells the install to do next, and how a thread reaches
 * /admin/support, app:support-pending and the reply email.
 */
class SelfhostSupportIntakeTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private string $secret;

    private string $instanceId;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['app.hosted' => true, 'app.is_nexus' => true, 'app.selfhost_support_accepting' => true]);

        $this->secret = bin2hex(random_bytes(32));
        $this->instanceId = (string) Str::uuid();
    }

    private function signed(string $path, array $payload, ?string $secret = null)
    {
        $payload += [
            'instance_id' => $this->instanceId,
            'ts' => time(),
            'site_url' => 'https://events.example.org',
            'app_version' => 'v1.0.150',
            'php_version' => '8.3.4',
        ];
        $body = json_encode($payload);

        return $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_'.str_replace('-', '_', strtoupper(SelfhostSupportController::SIGNATURE_HEADER)) => 'sha256='.hash_hmac('sha256', SelfhostSupportController::signedString($path, $body), $secret ?? $this->secret),
        ], $body);
    }

    private function register(): SupportInstall
    {
        $this->signed('/api/selfhost-support/register', ['secret' => $this->secret])->assertCreated();

        return SupportInstall::where('instance_id', $this->instanceId)->firstOrFail();
    }

    private function send(string $body, array $extra = [])
    {
        return $this->signed('/api/selfhost-support/messages', $extra + [
            'client_id' => (string) Str::uuid(),
            'body' => $body,
            'name' => 'Dana',
            'email' => 'dana@events.example.org',
            'locale' => 'de',
        ]);
    }

    /**
     * The nexus takes selfhost questions only once it is launched on purpose: with
     * SELFHOST_SUPPORT_ACCEPTING unset the switch reads closed, and nothing answers.
     */
    public function test_the_nexus_is_closed_unless_the_switch_is_set(): void
    {
        if (env('SELFHOST_SUPPORT_ACCEPTING') !== null) {
            $this->markTestSkipped('SELFHOST_SUPPORT_ACCEPTING is set in this environment.');
        }

        $config = require config_path('app.php');
        $this->assertFalse($config['selfhost_support_accepting']);

        config(['app.selfhost_support_accepting' => $config['selfhost_support_accepting']]);
        $this->getJson('/api/selfhost-support/status')->assertNotFound();
    }

    public function test_nothing_answers_when_the_nexus_is_not_taking_questions(): void
    {
        config(['app.selfhost_support_accepting' => false]);

        $this->getJson('/api/selfhost-support/status')->assertNotFound();
        $this->signed('/api/selfhost-support/register', ['secret' => $this->secret])->assertNotFound();

        config(['app.selfhost_support_accepting' => true]);
        $this->getJson('/api/selfhost-support/status')->assertOk()->assertExactJson(['accepting' => true]);
    }

    public function test_an_install_registers_once_and_only_its_own_secret_speaks_for_it_after(): void
    {
        $install = $this->register();
        $this->assertSame('https://events.example.org', $install->site_url);
        $this->assertSame($this->secret, $install->secret);

        // Somebody who knows the id (it travels in the clear) cannot take it over.
        $this->signed('/api/selfhost-support/register', ['secret' => str_repeat('b', 64)], str_repeat('b', 64))
            ->assertStatus(401)->assertJson(['error' => SelfhostSupportController::ERROR_SIGNATURE]);
        $this->assertSame($this->secret, $install->fresh()->secret);

        $this->signed('/api/selfhost-support/register', ['secret' => $this->secret])->assertOk();
    }

    public function test_each_refusal_says_what_the_install_should_do_next(): void
    {
        $this->signed('/api/selfhost-support/thread', [])
            ->assertStatus(401)->assertJson(['error' => SelfhostSupportController::ERROR_UNKNOWN]);

        $install = $this->register();

        $this->signed('/api/selfhost-support/thread', [], str_repeat('c', 64))
            ->assertStatus(401)->assertJson(['error' => SelfhostSupportController::ERROR_SIGNATURE]);

        $this->signed('/api/selfhost-support/thread', ['ts' => time() - 3600])
            ->assertStatus(401)->assertJson(['error' => SelfhostSupportController::ERROR_CLOCK])
            ->assertJsonStructure(['now']);

        $install->update(['blocked_at' => now()]);
        $this->signed('/api/selfhost-support/thread', [])
            ->assertForbidden()->assertJson(['error' => SelfhostSupportController::ERROR_BLOCKED]);
        $this->send('Still there?')->assertForbidden();
        $this->signed('/api/selfhost-support/register', ['secret' => $this->secret])->assertForbidden();
    }

    /**
     * The fields come from the signed body alone: a query string rides along unsigned.
     */
    public function test_a_body_signed_for_one_endpoint_is_refused_by_another(): void
    {
        $this->register();
        $body = json_encode(['instance_id' => $this->instanceId, 'ts' => time(), 'site_url' => 'https://events.example.org']);

        $this->call('POST', '/api/selfhost-support/thread', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SUPPORT_SIGNATURE' => 'sha256='.hash_hmac('sha256', SelfhostSupportController::signedString('/api/selfhost-support/register', $body), $this->secret),
        ], $body)->assertStatus(401)->assertJson(['error' => SelfhostSupportController::ERROR_SIGNATURE]);
    }

    public function test_a_field_on_the_query_string_is_not_read(): void
    {
        $this->register();
        $payload = [
            'instance_id' => $this->instanceId,
            'ts' => time(),
            'site_url' => 'https://events.example.org',
            'client_id' => (string) Str::uuid(),
        ];
        $body = json_encode($payload);

        $this->call('POST', '/api/selfhost-support/messages?body=sneaked', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SUPPORT_SIGNATURE' => 'sha256='.hash_hmac('sha256', SelfhostSupportController::signedString('/api/selfhost-support/messages', $body), $this->secret),
        ], $body)->assertStatus(422);

        $this->assertSame(0, SupportMessage::count());
    }

    public function test_a_message_opens_one_thread_alerts_the_operator_and_a_retry_adds_nothing(): void
    {
        Mail::fake();
        $admin = $this->createOwner(true);
        $this->register();
        $clientId = (string) Str::uuid();

        $this->send('The scheduler stopped after the update', ['client_id' => $clientId, 'logs' => "[2026-12-01] production.ERROR: boom\n#0 [app]/x.php(1)"])
            ->assertCreated()->assertJsonPath('message.from', 'you')->assertJsonPath('message.has_logs', true);
        $this->send('The scheduler stopped after the update', ['client_id' => $clientId])->assertOk();

        $conversation = SupportConversation::sole();
        $this->assertTrue($conversation->isInstall());
        $this->assertFalse($conversation->isGuest());
        $this->assertSame('Dana', $conversation->guest_name);
        $this->assertSame('dana@events.example.org', $conversation->contactEmail());
        $this->assertSame('support_install_online_'.$conversation->id, $conversation->presenceKey());
        $this->assertStringContainsString('events.example.org', $conversation->displayName());
        $this->assertSame(1, SupportMessage::count());
        $this->assertStringContainsString('boom', SupportMessage::sole()->logs);
        $this->assertSame('de', SupportInstall::sole()->locale);

        Mail::assertQueued(SupportMessageNotification::class, fn ($mail) => $mail->hasTo($admin->email));
    }

    public function test_an_install_is_held_to_its_message_limit(): void
    {
        $this->register();

        for ($i = 0; $i < SelfhostSupportController::MAX_MESSAGES_PER_HOUR; $i++) {
            $this->send('Message '.$i)->assertCreated();
        }

        $this->send('One more')->assertStatus(429);
    }

    public function test_one_address_cannot_open_conversations_for_every_install(): void
    {
        for ($i = 0; $i <= SelfhostSupportController::MAX_NEW_CONVERSATIONS_PER_ADDRESS; $i++) {
            $this->instanceId = (string) Str::uuid();
            $this->register();
            $response = $this->send('Install '.$i);

            $i < SelfhostSupportController::MAX_NEW_CONVERSATIONS_PER_ADDRESS
                ? $response->assertCreated()
                : $response->assertStatus(429);
        }
    }

    public function test_the_background_check_does_not_count_as_looking_but_the_open_page_does(): void
    {
        $this->register();
        $this->send('Hello')->assertCreated();
        $conversation = SupportConversation::sole();

        $this->signed('/api/selfhost-support/thread', [])->assertOk()->assertJsonCount(1, 'messages');
        $this->assertFalse(Cache::has($conversation->presenceKey()));

        $this->signed('/api/selfhost-support/thread', ['looking' => true])->assertOk();
        $this->assertTrue(Cache::has($conversation->presenceKey()));
    }

    public function test_a_reply_reaches_the_thread_and_is_emailed_without_a_link_in_the_installs_language(): void
    {
        Queue::fake();
        $admin = $this->createOwner(true);
        $this->register();
        $this->send('How do I set up the cron?')->assertCreated();
        $conversation = SupportConversation::sole();

        SupportReplies::send($conversation, $admin, 'Run php artisan schedule:run every minute.');
        Queue::assertPushed(SendSupportReplyEmail::class);

        $this->signed('/api/selfhost-support/thread', [])
            ->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonPath('messages.1.from', 'us')
            ->assertJsonPath('messages.1.body', 'Run php artisan schedule:run every minute.');

        Mail::fake();
        (new SendSupportReplyEmail($conversation->id))->handle();

        Mail::assertSent(SupportMessageNotification::class, function ($mail) {
            $html = $mail->render();

            return $mail->hasTo('dana@events.example.org')
                && $mail->locale === 'de'
                && ! str_contains($html, 'events.example.org/')
                && str_contains($html, __('messages.support_install_reply_where', [], 'de'));
        });

        // Read on the open page: marked read, and the badge is gone.
        $this->signed('/api/selfhost-support/thread', ['read' => true, 'looking' => true])->assertOk()->assertJsonPath('unread', 0);
    }

    public function test_the_inbox_and_the_support_skill_see_the_install_and_its_logs(): void
    {
        $admin = $this->createOwner(true);
        $this->register();
        $this->send('Broken after update', ['logs' => 'SQLSTATE[42S22]: Column not found'])->assertCreated();
        $conversation = SupportConversation::sole();
        $id = UrlUtils::encodeId($conversation->id);

        $session = $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($admin);

        $session->getJson(route('admin.support.conversations'))->assertOk()
            ->assertJsonPath('conversations.0.is_install', true)
            ->assertJsonPath('conversations.0.is_guest', false);

        $session->getJson(route('admin.support.messages', ['id' => $id]))->assertOk()
            ->assertJsonPath('user.is_install', true)
            ->assertJsonPath('user.email', 'dana@events.example.org')
            ->assertJsonPath('user.install.site_url', 'https://events.example.org')
            ->assertJsonPath('user.install.app_version', 'v1.0.150')
            ->assertJsonPath('messages.0.logs', 'SQLSTATE[42S22]: Column not found');

        $session->postJson(route('admin.support.block_install', ['id' => $id]), ['blocked' => true])
            ->assertOk()->assertJson(['blocked' => true]);
        $this->assertTrue(SupportInstall::sole()->isBlocked());

        Artisan::call('app:support-pending');
        $row = json_decode(Artisan::output(), true)['waiting'][0];
        $this->assertSame('https://events.example.org', $row['install']['url']);
        $this->assertSame(33, $row['messages'][0]['logs_chars']);
        $this->assertNull($row['messages'][0]['logs']);

        Artisan::call('app:support-pending', ['--logs' => true]);
        $this->assertSame('SQLSTATE[42S22]: Column not found', json_decode(Artisan::output(), true)['waiting'][0]['messages'][0]['logs']);
    }

    public function test_attached_logs_are_emptied_after_thirty_days_and_a_forgotten_install_goes(): void
    {
        $this->register();
        $this->send('Old question', ['logs' => 'old trace'])->assertCreated();
        SupportMessage::query()->update(['created_at' => now()->subDays(31)]);

        $orphan = SupportInstall::create([
            'instance_id' => (string) Str::uuid(),
            'secret' => str_repeat('d', 64),
            'site_url' => 'https://gone.example.org',
            'last_seen_at' => now()->subMonths(13),
        ]);

        $blocked = SupportInstall::create([
            'instance_id' => (string) Str::uuid(),
            'secret' => str_repeat('e', 64),
            'site_url' => 'https://blocked.example.org',
            'last_seen_at' => now()->subMonths(13),
            'blocked_at' => now()->subMonths(13),
        ]);

        Artisan::call('app:prune-personal-data');

        $this->assertNotNull($blocked->fresh(), 'a blocked install is kept, or it could register again unblocked');
        $this->assertNull(SupportMessage::sole()->logs);
        $this->assertSame('Old question', SupportMessage::sole()->body);
        $this->assertNull($orphan->fresh());
        $this->assertNotNull(SupportInstall::where('instance_id', $this->instanceId)->first());
    }

    public function test_an_install_thread_is_not_part_of_a_nexus_account_that_shares_the_address(): void
    {
        $user = $this->createOwner();
        $this->register();
        $this->send('Hi', ['email' => $user->email])->assertCreated();

        $export = app(PersonalDataExportService::class)->build($user);
        $this->assertSame([], $export['support_conversations']);
    }
}
