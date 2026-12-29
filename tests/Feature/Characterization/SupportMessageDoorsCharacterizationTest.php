<?php

namespace Tests\Feature\Characterization;

use App\Http\Controllers\Api\SelfhostSupportController;
use App\Jobs\SendQueuedPush;
use App\Mail\SupportMessageNotification;
use App\Models\SupportConversation;
use App\Models\SupportInstall;
use App\Models\SupportMessage;
use App\Models\User;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A question sent to support, through each of its three doors: a signed-in person's chat, a
 * visitor's on the marketing site and a selfhosted install's (App\Actions\Support\
 * ReceiveSupportMessage). Who may write, and how much, is held by SupportChatGuestTest and
 * SelfhostSupportIntakeTest.
 */
class SupportMessageDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private SupportInstall $install;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinAppUrl('https://eventschedule.test');
        Cache::flush();
        Mail::fake();
        Queue::fake([SendQueuedPush::class]);
        config([
            'app.hosted' => true, 'app.is_nexus' => true, 'app.selfhost_support_accepting' => true,
            'services.onesignal.app_id' => 'test-app-id', 'services.onesignal.rest_api_key' => 'test-rest-key',
        ]);

        $this->admin = $this->createOwner(true);
        $this->admin->forceFill(['push_settings' => ['enabled' => true]])->save();
        $this->customer = $this->createOwner();
        $this->install = SupportInstall::create(['instance_id' => (string) Str::uuid(), 'secret' => str_repeat('s', 40), 'site_url' => 'https://events.example.org']);
    }

    /** @return array<string, array{0: string, 1: int}> each door, and how many times two messages in a row are pushed */
    public static function doors(): array
    {
        return ['a signed-in person' => ['account', 2], 'a visitor' => ['guest', 1], 'a selfhosted install' => ['install', 2]];
    }

    private function send(string $door, string $body, array $extra = []): TestResponse
    {
        return match ($door) {
            'account' => $this->actingAs($this->customer)->postJson('/support-chat/messages', ['body' => $body] + $extra),
            'guest' => $this->withHeaders(['X-Support-Chat-Token' => SupportConversation::first()?->guest_token ?? ''])
                ->postJson('/support-chat/guest/messages', ['body' => $body, 'page' => '/pricing', 'email' => 'visitor@example.com', 'name' => 'Vi'] + $extra),
            'install' => $this->signed(['client_id' => (string) Str::uuid(), 'body' => $body, 'email' => 'dana@events.example.org', 'name' => 'Dana'] + $extra),
        };
    }

    private function signed(array $payload): TestResponse
    {
        $path = '/api/selfhost-support/messages';
        $body = json_encode($payload + ['instance_id' => $this->install->instance_id, 'ts' => time(), 'site_url' => 'https://events.example.org']);

        return $this->call('POST', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_'.str_replace('-', '_', strtoupper(SelfhostSupportController::SIGNATURE_HEADER)) => 'sha256='.hash_hmac('sha256', SelfhostSupportController::signedString($path, $body), str_repeat('s', 40)),
        ], $body);
    }

    #[DataProvider('doors')]
    public function test_a_message_is_kept_and_the_admin_told(string $door, int $pushes): void
    {
        $this->send($door, 'We run <50 events a month')->assertSuccessful();
        $conversation = SupportConversation::sole();
        $this->assertSame('open', $conversation->status);

        // Answered and closed, then written to again.
        $conversation->update(['status' => 'closed', 'last_message_at' => now()->subDay()]);
        $this->travel(1)->minutes();
        $this->freezeSecond();
        $this->send($door, 'And another thing')->assertSuccessful();

        $conversation = SupportConversation::sole();
        $this->assertSame(['open', now()->toDateTimeString()], [$conversation->status, $conversation->last_message_at->toDateTimeString()]);
        $this->assertSame([
            'account' => [$this->customer->id, null, null, null],
            'guest' => [null, null, 'Vi', 'visitor@example.com'],
            'install' => [null, $this->install->id, 'Dana', 'dana@events.example.org'],
        ][$door], [$conversation->user_id, $conversation->support_install_id, $conversation->guest_name, $conversation->guest_email]);

        $messages = SupportMessage::orderBy('id')->get();
        $this->assertSame(['We run <50 events a month', 'And another thing'], $messages->pluck('body')->all());
        foreach ($messages as $message) {
            $this->assertSame([$conversation->id, $door === 'account' ? $this->customer->id : null, false, null, null],
                [$message->support_conversation_id, $message->user_id, $message->is_from_admin, $message->read_at, $message->logs]);
            $this->assertSame($door === 'install', $message->client_id !== null);
        }

        // One mail for the burst, and the pushes of today.
        $link = app_url('/admin/support?c='.UrlUtils::encodeId($conversation->id));
        Mail::assertQueuedCount(1);
        Mail::assertQueued(SupportMessageNotification::class, fn ($mail) => $mail->hasTo($this->admin->email));
        Queue::assertPushed(SendQueuedPush::class, $pushes);
        Queue::assertPushed(SendQueuedPush::class, fn ($job) => str_contains(serialize($job), $link)
            && str_contains(serialize($job), 'messages.push_support_message_title') && str_contains(serialize($job), UrlUtils::encodeId($this->admin->id)));
    }

    /** The message is saved: telling somebody about it may fail, and must not make them send it again. */
    #[DataProvider('doors')]
    public function test_a_mail_that_fails_does_not_lose_the_message(string $door): void
    {
        Exceptions::fake();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('no mail today'));

        $this->send($door, 'Hello')->assertSuccessful();

        $this->assertSame('Hello', SupportMessage::sole()->body);
        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'no mail today');
    }

    public function test_what_an_install_attaches_is_kept_and_a_retry_adds_nothing(): void
    {
        $id = (string) Str::uuid();

        $message = ['client_id' => $id, 'body' => 'It broke', 'logs' => "error\x00 here"];
        $this->signed($message)->assertCreated();
        SupportConversation::query()->update(['status' => 'closed']);
        $this->signed($message)->assertOk()->assertJsonPath('message.body', 'It broke');
        $this->assertSame('closed', SupportConversation::sole()->status, 'a retry is not a new question');

        $kept = SupportMessage::sole();
        $this->assertSame(['error here', $id], [$kept->logs, $kept->client_id]);
    }

    /** Two copies of one send at once: the second finds none, and the first is there when it saves. */
    public function test_two_copies_of_one_send_are_one_message(): void
    {
        $this->send('install', 'First')->assertCreated();
        $id = (string) Str::uuid();
        $raced = false;
        DB::listen(function ($query) use ($id, &$raced) {
            if (! $raced && str_starts_with($query->sql, 'select') && in_array($id, $query->bindings, true)) {
                $raced = true;
                SupportMessage::create(['support_conversation_id' => SupportConversation::sole()->id, 'body' => 'Once', 'is_from_admin' => false, 'client_id' => $id]);
            }
        });

        $this->signed(['client_id' => $id, 'body' => 'Once'])->assertOk()->assertJsonPath('message.body', 'Once');

        $this->assertTrue($raced);
        $this->assertSame(1, SupportMessage::where('client_id', $id)->count());
    }

    public function test_the_installs_together_are_held_to_a_days_ceiling(): void
    {
        $other = SupportInstall::create(['instance_id' => (string) Str::uuid(), 'secret' => 'x', 'site_url' => 'https://other.example.org']);
        $thread = SupportConversation::create(['support_install_id' => $other->id, 'status' => 'open', 'last_message_at' => now()]);
        SupportMessage::insert(array_fill(0, SelfhostSupportController::MAX_INSTALL_MESSAGES_PER_DAY, [
            'support_conversation_id' => $thread->id, 'body' => 'x', 'is_from_admin' => false, 'created_at' => now(), 'updated_at' => now(),
        ]));

        $this->send('install', 'One more')->assertStatus(429)->assertExactJson(['error' => 'busy']);
        $this->travel(25)->hours();
        $this->send('install', 'Tomorrow')->assertCreated();
    }

    public function test_a_visitor_can_correct_what_they_said_of_themselves(): void
    {
        $this->send('guest', 'Hello')->assertOk();
        $token = SupportConversation::sole()->guest_token;

        $this->withHeaders(['X-Support-Chat-Token' => $token])
            ->postJson('/support-chat/guest/messages', ['body' => 'Sorry, that was my old address', 'name' => 'Viola', 'email' => 'viola@example.com'])
            ->assertOk()->assertJsonPath('token', null)->assertJsonPath('has_email', true);

        $conversation = SupportConversation::sole();
        $this->assertSame(['Viola', 'viola@example.com', '/pricing'], [$conversation->guest_name, $conversation->guest_email, $conversation->guest_page]);
    }
}
