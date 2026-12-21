<?php

namespace Tests\Feature;

use App\View\Schedules\PushEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's push card starts from: one island key, `pushSetup` (App\View\Schedules\PushEditor,
 * read by resources/js/pages/role-edit/push.js and by nothing else). What the page draws for the card is held by
 * SchedulePushFormTest; the script is compared in a browser by a walk with OneSignal set up (F2b step 12d).
 */
class SchedulePushEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const WORDS = ['push_enabled_device', 'push_not_enabled', 'push_blocked', 'push_enable_device', 'push_test_sent', 'push_test_failed'];

    private function setupOn(string $html): array
    {
        $this->assertSame(1, preg_match('/^\s*pushSetup: (\{.*\}),$/m', $html, $m), 'one island key pushSetup');

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /** The island of the page, from its first key to its end. */
    private function island(string $html): string
    {
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));

        return substr($island, 0, strpos($island, '</script>'));
    }

    private function page(): string
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        return $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    public function test_the_island_gives_the_module_what_it_reads(): void
    {
        config(['services.onesignal.app_id' => 'test-app-id', 'services.onesignal.rest_api_key' => 'test-rest-key']);
        $html = $this->page();

        $setup = $this->setupOn($html);
        $words = [];
        foreach (self::WORDS as $word) {
            $words[$word.'_u'] = __('messages.'.$word);
        }
        $this->assertSame([
            'pushOn' => true,
            'pushSubscribeUrl' => route('push.subscribe'),
            'pushTestUrl' => route('push.test'),
            't' => $words,
        ], $setup);
        $this->assertSame($setup, (new PushEditor)->setup());

        // The module reads what the island gives, and all of it.
        $source = file_get_contents(resource_path('js/pages/role-edit/push.js'));
        preg_match_all('/\bsetup\.(?:t\.)?([A-Za-z_]+)/', $source, $read);
        $this->assertEqualsCanonicalizing(
            array_merge(['pushOn', 'pushSubscribeUrl', 'pushTestUrl'], array_keys($words)),
            array_values(array_unique(array_diff($read[1], ['t'])))
        );

        // The entry no longer reads them off the island, and the island no longer prints them on their own.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.(pushOn|pushSubscribeUrl|pushTestUrl|t\.push_)/', $entry);
        $this->assertDoesNotMatchRegularExpression('/^\s*(pushOn|get pushSubscribeUrl|get pushTestUrl|push_[a-z_]+_u):/m', $this->island($html));
        $this->assertDoesNotMatchRegularExpression('/^\s*get push(Subscribe|Test)Url\(\)/m', $this->island($html));
    }

    public function test_without_onesignal_it_is_off_and_says_nothing_more(): void
    {
        config(['services.onesignal.app_id' => null, 'services.onesignal.rest_api_key' => null]);
        $this->assertSame(['pushOn' => false], $this->setupOn($this->page()));

        // Both settings are needed.
        config(['services.onesignal.app_id' => 'test-app-id']);
        $this->assertFalse((new PushEditor)->setup()['pushOn']);
        config(['services.onesignal.app_id' => null, 'services.onesignal.rest_api_key' => 'test-rest-key']);
        $this->assertFalse((new PushEditor)->setup()['pushOn']);
    }
}
