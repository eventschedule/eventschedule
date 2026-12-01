<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Support\SelfhostSupport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Support chat for selfhost admins, the install's side (App\Services\Support\SelfhostSupport):
 * dormant until switched on, never a request on a page view, offered to admins only, hidden when
 * the nexus says no, and every refusal the nexus can give handled the way it asks.
 */
class SelfhostSupportInstallTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const NEXUS = 'https://nexus.test';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
        config([
            'app.hosted' => false,
            'app.is_nexus' => false,
            'app.selfhost_support_chat' => true,
            'app.nexus_url' => self::NEXUS,
        ]);
    }

    private function admin(): User
    {
        return $this->createOwner(true);
    }

    private function as(User $user)
    {
        return $this->withSession(['admin_password_confirmed_at' => now()->timestamp])->actingAs($user);
    }

    private function registerSettings(): void
    {
        Setting::set('support_instance_id', (string) Str::uuid());
        Setting::set('support_secret', str_repeat('a', 64));
        Setting::set('support_registered', '1');
    }

    private function signedWith(Request $request, string $secret): bool
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        return $request->header(SelfhostSupport::SIGNATURE_HEADER)[0] === 'sha256='.hash_hmac('sha256', "POST\n{$path}\n".$request->body(), $secret);
    }

    public function test_switched_off_it_is_not_there_and_nothing_is_asked(): void
    {
        config(['app.selfhost_support_chat' => false]);
        Http::fake();
        $admin = $this->admin();

        $this->as($admin)->get(route('admin.selfhost_support'))->assertNotFound();
        $this->as($admin)->getJson(route('admin.selfhost_support.thread'))->assertNotFound();

        $page = $this->as($admin)->get(route('admin.logs'))->assertOk();
        $page->assertSee('mailto:'.config('app.support_email'), false);
        $page->assertDontSee(route('admin.selfhost_support'), false);

        Artisan::call('app:support-chat-sync');
        Http::assertNothingSent();
        $this->assertNull(Setting::get('support_instance_id'));
    }

    public function test_it_is_never_offered_on_hosted_or_to_someone_who_is_not_an_admin(): void
    {
        $this->assertFalse(SelfhostSupport::offeredTo($this->createOwner()));
        $this->assertTrue(SelfhostSupport::offeredTo($this->admin()));

        config(['app.hosted' => true]);
        $this->assertFalse(SelfhostSupport::offeredTo($this->admin()));
    }

    public function test_the_page_is_drawn_without_asking_the_nexus_and_the_sidebar_leads_to_it(): void
    {
        Http::fake();
        $admin = $this->admin();

        $this->as($admin)->get(route('admin.selfhost_support'))
            ->assertOk()
            ->assertSee('selfhost-support-app', false)
            ->assertSee(__('messages.selfhost_support_lead'));

        $page = $this->as($admin)->get(route('admin.logs'))->assertOk();
        $page->assertSee(route('admin.selfhost_support'), false);
        $page->assertSee(__('messages.selfhost_support_ask_about_errors'));

        Http::assertNothingSent();
    }

    public function test_when_the_nexus_is_not_taking_questions_it_is_hidden_for_a_day(): void
    {
        Http::fake([self::NEXUS.'/api/selfhost-support/status' => Http::response('', 404)]);
        $admin = $this->admin();

        $this->as($admin)->getJson(route('admin.selfhost_support.thread'))
            ->assertOk()->assertJson(['code' => SelfhostSupport::UNAVAILABLE]);

        $this->assertFalse(SelfhostSupport::offeredTo($admin));
        $this->as($admin)->get(route('admin.selfhost_support'))->assertNotFound();
        $this->as($admin)->get(route('admin.logs'))->assertSee('mailto:'.config('app.support_email'), false);
    }

    public function test_an_unreachable_nexus_says_so_and_hides_nothing(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));
        $admin = $this->admin();

        $response = $this->as($admin)->getJson(route('admin.selfhost_support.thread'))->assertOk();
        $response->assertJson(['code' => SelfhostSupport::UNREACHABLE]);
        $this->assertStringNotContainsString('timed out', $response->getContent());
        $this->assertTrue(SelfhostSupport::offeredTo($admin));
    }

    public function test_the_first_message_registers_this_install_and_every_request_is_signed(): void
    {
        Http::fake([
            self::NEXUS.'/api/selfhost-support/register' => Http::response(['registered' => true], 201),
            self::NEXUS.'/api/selfhost-support/messages' => Http::response(['message' => [
                'id' => 'abc', 'from' => 'you', 'body' => 'Help with cron', 'has_logs' => true, 'at' => now()->toIso8601String(),
            ]], 201),
        ]);
        $admin = $this->admin();

        $this->as($admin)->postJson(route('admin.selfhost_support.send'), [
            'client_id' => (string) Str::uuid(),
            'body' => 'Help with cron',
            'name' => 'Dana',
            'email' => 'dana@example.org',
            'attachment' => "System details\nkey sk_live_abcdefgh12345678 at 203.0.113.7",
        ])->assertOk()->assertJsonPath('message.body', 'Help with cron');

        $secret = (string) Setting::get('support_secret');
        $this->assertSame(64, strlen($secret));
        $this->assertTrue(SelfhostSupport::registered());
        $this->assertTrue(SelfhostSupport::active());

        Http::assertSentInOrder([
            fn (Request $r) => str_ends_with($r->url(), '/register') && $r['secret'] === $secret && $this->signedWith($r, $secret),
            fn (Request $r) => str_ends_with($r->url(), '/messages')
                && $this->signedWith($r, $secret)
                && $r['email'] === 'dana@example.org'
                && $r['site_url'] === rtrim(config('app.url'), '/')
                && ! str_contains($r['logs'], 'sk_live_abcdefgh12345678')
                && ! str_contains($r['logs'], '203.0.113.7')
                && ! isset($r['secret']),
        ]);
    }

    public function test_a_send_replaces_a_lost_identity_once_a_read_never_and_a_block_is_final(): void
    {
        $this->registerSettings();
        $old = Setting::get('support_instance_id');
        Http::fake([
            self::NEXUS.'/api/selfhost-support/thread' => Http::sequence()
                ->push(['error' => 'bad_signature'], 401)
                ->push(['error' => 'blocked'], 403),
            self::NEXUS.'/api/selfhost-support/messages' => Http::sequence()
                ->push(['error' => 'bad_signature'], 401)
                ->push(['message' => ['id' => 'm', 'from' => 'you', 'body' => 'Hi', 'has_logs' => false, 'at' => null]], 201),
            self::NEXUS.'/api/selfhost-support/register' => Http::response(['registered' => true], 201),
        ]);
        $admin = $this->admin();

        // Reading is a GET: it reports the trouble and changes nothing.
        $this->as($admin)->getJson(route('admin.selfhost_support.thread'))->assertJson(['code' => SelfhostSupport::UNREACHABLE]);
        $this->assertSame($old, Setting::get('support_instance_id'));

        $this->as($admin)->postJson(route('admin.selfhost_support.send'), [
            'client_id' => (string) Str::uuid(), 'body' => 'Hi', 'email' => 'dana@example.org',
        ])->assertOk()->assertJsonPath('message.body', 'Hi');
        $this->assertNotSame($old, Setting::get('support_instance_id'));

        $this->as($admin)->getJson(route('admin.selfhost_support.thread'))->assertJson(['code' => SelfhostSupport::BLOCKED]);
        $this->assertFalse(SelfhostSupport::worthChecking(), 'the background check stops asking a nexus that blocked it');
        Http::assertSentCount(5);
    }

    public function test_a_clock_refusal_is_retried_once_on_the_nexus_clock(): void
    {
        $this->registerSettings();
        Http::fake([
            self::NEXUS.'/api/selfhost-support/thread' => Http::sequence()
                ->push(['error' => 'clock', 'now' => time() + 900], 401)
                ->push(['accepting' => true, 'messages' => [], 'unread' => 2]),
        ]);

        $this->as($this->admin())->getJson(route('admin.selfhost_support.thread'))->assertOk()->assertJson(['unread' => 2]);

        $this->assertEqualsWithDelta(900, (int) Cache::get(SelfhostSupport::CLOCK_KEY), 5);
        Http::assertSent(fn (Request $r) => abs($r['ts'] - (time() + 900)) <= 5);
    }

    public function test_a_server_whose_clock_is_off_can_still_register(): void
    {
        Http::fake([
            self::NEXUS.'/api/selfhost-support/register' => Http::sequence()
                ->push(['error' => 'clock', 'now' => time() - 1200], 401)
                ->push(['registered' => true], 201),
            self::NEXUS.'/api/selfhost-support/messages' => Http::response(['message' => ['id' => 'a', 'from' => 'you', 'body' => 'Hi', 'has_logs' => false, 'at' => null]], 201),
        ]);

        $this->as($this->admin())->postJson(route('admin.selfhost_support.send'), [
            'client_id' => (string) Str::uuid(), 'body' => 'Hi', 'email' => 'dana@example.org',
        ])->assertOk()->assertJsonPath('message.body', 'Hi');

        $this->assertTrue(SelfhostSupport::registered());
    }

    public function test_a_401_that_is_not_the_nexus_saying_so_keeps_the_identity(): void
    {
        $this->registerSettings();
        $id = Setting::get('support_instance_id');
        Http::fake([self::NEXUS.'/api/selfhost-support/thread' => Http::response('<html>Unauthorized</html>', 401)]);

        $this->as($this->admin())->getJson(route('admin.selfhost_support.thread'))->assertJson(['code' => SelfhostSupport::UNREACHABLE]);
        $this->assertSame($id, Setting::get('support_instance_id'));
        Http::assertSentCount(1);
    }

    public function test_reading_marks_read_only_from_a_post_and_only_the_page_counts_as_looking(): void
    {
        $this->registerSettings();
        Http::fake([self::NEXUS.'/api/selfhost-support/thread' => Http::response(['accepting' => true, 'messages' => [
            ['id' => 'x1', 'from' => 'us', 'body' => '<b>Run the cron</b>', 'has_logs' => false, 'at' => now()->toIso8601String(), 'extra' => 'dropped'],
        ], 'unread' => 1])]);
        $admin = $this->admin();

        $this->as($admin)->getJson(route('admin.selfhost_support.thread'))
            ->assertOk()->assertJsonPath('messages.0.body', '<b>Run the cron</b>')->assertJsonMissingPath('messages.0.extra');
        Http::assertSent(fn (Request $r) => ($r->data()['looking'] ?? null) === true && ! isset($r->data()['read']));

        $this->as($admin)->postJson(route('admin.selfhost_support.read'))->assertOk();
        Http::assertSent(fn (Request $r) => ($r->data()['read'] ?? null) === true);
    }

    public function test_the_background_check_runs_only_while_a_question_is_open(): void
    {
        $this->registerSettings();
        Http::fake([self::NEXUS.'/api/selfhost-support/thread' => Http::response(['accepting' => true, 'messages' => [], 'unread' => 3])]);

        Artisan::call('app:support-chat-sync');
        Http::assertNothingSent();

        Setting::set('support_chat_active_until', (string) now()->addDay()->timestamp);
        Artisan::call('app:support-chat-sync');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => ! isset($r->data()['looking']) && ! isset($r->data()['read']));
        $this->assertSame(3, SelfhostSupport::unreadCount());
    }

    public function test_the_preview_is_for_admins_who_confirmed_their_password(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->getJson(route('admin.selfhost_support.preview'))->assertStatus(423);
        $this->as($admin)->getJson(route('admin.selfhost_support.preview'))
            ->assertOk()->assertJsonStructure(['text', 'errors', 'label']);
    }
}
