<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form draws for push notifications on this device (Settings > Notifications): a card with
 * the device's status line, Enable, Send test (hidden until push is on) and the line a test's answer is written
 * in, and what the page's script starts from in the island (whether it runs, the two addresses it posts to and
 * the six words it says). All of it only where OneSignal is set up (services.onesignal.app_id and
 * rest_api_key), on any plan, and the same after a save the server refused for another field. No browser test
 * reaches it, because nothing configures OneSignal per Dusk test: the script is compared in a browser by a walk
 * with OneSignal set up on the served copy (docs/REFACTOR_PLAN.md, F2b step 12d).
 */
class SchedulePushFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private const WORDS = ['push_enabled_device', 'push_not_enabled', 'push_blocked', 'push_enable_device', 'push_test_sent', 'push_test_failed'];

    private function configure(bool $on): void
    {
        config(['services.onesignal.app_id' => $on ? 'test-app-id' : null, 'services.onesignal.rest_api_key' => $on ? 'test-rest-key' : null]);
    }

    private function page(Role $role, array $old = []): string
    {
        $request = $this->actingAs($this->owner);
        if ($old) {
            $request = $request->withSession(['_old_input' => $old, 'errors' => (new ViewErrorBag)->put('default', new MessageBag(['subdomain' => ['taken']]))]);
        }

        return $request->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    /** The push card as drawn, from its opening tag to the rule under it, or null. */
    private function card(string $html): ?string
    {
        if (! preg_match('/<div class="mb-6 ap-card rounded-xl p-4" id="push-settings-section">.*?<hr class="my-6 border-gray-200 dark:border-gray-700">/s', $html, $m)) {
            return null;
        }

        return $m[0];
    }

    /** The island's push values, printed as keys of their own or inside `pushSetup`. */
    private function island(string $html): array
    {
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));
        if (preg_match('/^\s*pushSetup: (\{.*\}),$/m', $island, $m)) {
            $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);

            return ['on' => $setup['pushOn'], 'subscribe' => $setup['pushSubscribeUrl'] ?? null, 'test' => $setup['pushTestUrl'] ?? null, 't' => $setup['t'] ?? []];
        }
        $this->assertSame(1, preg_match('/^\s*pushOn: (true|false),$/m', $island, $on), 'pushOn in the island');
        $url = fn (string $key) => preg_match('/^\s*get '.$key.'\(\) \{ return \'([^\']*)\'; \},$/m', $island, $u) ? html_entity_decode($u[1]) : null;
        $t = [];
        foreach (self::WORDS as $word) {
            if (preg_match('/^\s*'.$word.'_u: (".*"),$/m', $island, $w)) {
                $t[$word.'_u'] = json_decode($w[1], true, 512, JSON_THROW_ON_ERROR);
            }
        }

        return ['on' => $on[1] === 'true', 'subscribe' => $url('pushSubscribeUrl'), 'test' => $url('pushTestUrl'), 't' => $t];
    }

    private function words(): array
    {
        $t = [];
        foreach (self::WORDS as $word) {
            $t[$word.'_u'] = __('messages.'.$word);
        }

        return $t;
    }

    public function test_where_onesignal_is_set_up_the_card_and_the_island_are_drawn(): void
    {
        $this->configure(true);
        $this->owner = $this->createOwner();
        $role = $this->createRole($this->owner, 'venue');
        $html = $this->page($role);

        $card = $this->card($html);
        $this->assertNotNull($card, 'the push card is drawn');
        $this->assertSame(1, substr_count($html, 'id="push-settings-section"'));
        // It sits in the Notifications row, ahead of the first switch.
        $pane = strpos($html, 'id="settings-tab-notifications"');
        $this->assertGreaterThan($pane, strpos($html, 'id="push-settings-section"'));
        $this->assertLessThan(strpos($html, 'id="notification_new_request_section"'), strpos($html, 'id="push-settings-section"'));

        $this->assertStringContainsString('<h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">'.e(__('messages.push_notifications')).'</h3>', $card);
        $this->assertStringContainsString('<p class="text-sm text-gray-500 dark:text-gray-400 mt-1">'.e(__('messages.push_notifications_help')).'</p>', $card);
        $this->assertStringContainsString('<p id="push-status" class="text-sm font-medium mt-2"></p>', $card);
        $this->assertMatchesRegularExpression('/<button type="button" id="push-enable-btn"\s+class="[^"]*focus:ring-\[var\(--brand-blue\)\] transition-all duration-200">\s*'.preg_quote(e(__('messages.push_enable_device')), '/').'\s*<\/button>/', $card);
        $this->assertMatchesRegularExpression('/<button type="button" id="push-test-btn"\s+class="[^"]*transition-all duration-200 hidden">\s*'.preg_quote(e(__('messages.push_send_test')), '/').'\s*<\/button>/', $card);
        $this->assertStringContainsString('<div id="push-result" class="mt-2 hidden"></div>', $card);
        $this->assertStringContainsString('<p class="text-xs text-gray-400 dark:text-gray-500 mt-3">'.e(__('messages.push_disclosure')).'</p>', $card);
        // The order the script finds them in.
        $at = fn (string $id) => strpos($card, 'id="'.$id.'"');
        $this->assertTrue($at('push-status') < $at('push-enable-btn') && $at('push-enable-btn') < $at('push-test-btn') && $at('push-test-btn') < $at('push-result'));

        $this->assertSame([
            'on' => true,
            'subscribe' => route('push.subscribe'),
            'test' => route('push.test'),
            't' => $this->words(),
        ], $this->island($html));

        // The layout gives the script the device's push helpers (partials/onesignal), and the token it posts with.
        $this->assertStringContainsString('window.esPush = {', $html);
        $this->assertMatchesRegularExpression('/<meta name="csrf-token" content="[^"]+"/', $html);
    }

    public function test_on_a_free_plan_and_in_hebrew_it_is_drawn_too(): void
    {
        $this->configure(true);
        $this->owner = $this->createOwner();
        $this->owner->forceFill(['language_code' => 'he'])->save();
        $role = $this->createRole($this->owner, 'talent', ['plan_type' => 'free', 'plan_expires' => null]);
        $html = $this->page($role);

        $this->assertNotNull($this->card($html));
        app()->setLocale('he');
        $island = $this->island($html);
        $this->assertTrue($island['on']);
        $this->assertSame($this->words(), $island['t']);
        $this->assertNotSame('Push notifications enabled on this device', $island['t']['push_enabled_device_u']);
    }

    public function test_without_onesignal_nothing_of_it_is_drawn(): void
    {
        $this->configure(false);
        $this->owner = $this->createOwner();
        $role = $this->createRole($this->owner, 'venue');
        $html = $this->page($role);

        $this->assertNull($this->card($html));
        foreach (['push-settings-section', 'push-status', 'push-enable-btn', 'push-test-btn', 'push-result'] as $id) {
            $this->assertStringNotContainsString('id="'.$id.'"', $html);
        }
        $island = $this->island($html);
        $this->assertFalse($island['on']);
        $this->assertNull($island['subscribe']);
        $this->assertNull($island['test']);
        $this->assertStringNotContainsString('window.esPush', $html);
        $this->assertStringNotContainsString('onesignal', strtolower($html));
    }

    public function test_after_a_refused_save_it_is_drawn_as_before(): void
    {
        $this->configure(true);
        $this->owner = $this->createOwner();
        $role = $this->createRole($this->owner, 'venue');
        $plain = $this->page($role);
        $refused = $this->page($role, ['name' => 'Changed', 'subdomain' => 'taken', 'notification_new_request' => '1']);

        $this->assertStringContainsString('Changed', $refused);
        $this->assertNotNull($this->card($refused));
        $this->assertSame($this->card($plain), $this->card($refused));
        $this->assertSame($this->island($plain), $this->island($refused));
    }
}
