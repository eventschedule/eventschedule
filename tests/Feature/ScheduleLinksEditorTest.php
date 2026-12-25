<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Services\Links\ShortLinks;
use App\Services\Links\SocialPlatforms;
use App\View\Schedules\LinksEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the links of the schedule form's Page content tab start from: one island key, `linksSetup`
 * (App\View\Schedules\LinksEditor, read by resources/js/pages/role-edit/links.js and the modules it calls, and by
 * nothing else). What the page draws for them is held by SocialShortLinkTest and ScheduleFormShellTest, and the
 * script is driven in a browser by ScheduleLinksJourneyTest.
 */
class ScheduleLinksEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const MODULES = ['links', 'link-list', 'link-rows', 'link-dialog', 'link-slugs'];

    public function test_the_island_gives_the_modules_what_they_read(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $role->groups()->create(['name' => 'Workshops', 'slug' => 'Workshops']);
        $role->groups()->create(['name' => 'No address yet', 'slug' => null]);
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/^\s*linksSetup: (\{.*\}),$/m', $html, $m), 'one island key linksSetup');
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame((new LinksEditor($role->fresh(), $setup['schedulePathBase']))->setup(), array_merge($setup, ['csrfToken' => csrf_token()]));

        $this->assertStringEndsWith('/'.$role->subdomain, $setup['schedulePathBase'], 'short links hang off the schedule\'s own path');
        $this->assertSame(ShortLinks::LINK_SLUG_MAX, $setup['linkSlugMax']);
        $this->assertSame(route('role.preview_link', ['subdomain' => $role->subdomain]), $setup['previewLinkUrl']);
        $this->assertSame(1, preg_match('/<input type="hidden" name="_token" value="([^"]+)"/', $html, $token));
        $this->assertSame($token[1], $setup['csrfToken']);
        $this->assertSame(ShortLinks::reservedPathSlugs(), $setup['reservedSlugs']);
        $this->assertSame(SocialPlatforms::getUniquePlatforms(), $setup['platformSlugs']);
        $this->assertSame(['workshops'], $setup['groupSlugs'], 'as they are compared: in small letters, and only the ones there are');
        $this->assertSame(__('messages.short_link_invalid', ['slug' => '']), $setup['shortLinkInvalid']);
        $this->assertStringContainsString(':slug', $setup['shortLinkReserved']);
        $this->assertStringContainsString(':slug', $setup['shortLinkTaken']);
        foreach ($setup['t'] as $key => $word) {
            $this->assertSame(__('messages.'.$key), $word);
        }

        // The modules read what the island gives, and all of it.
        $source = implode("\n", array_map(fn ($name) => file_get_contents(resource_path("js/pages/role-edit/{$name}.js")), self::MODULES));
        preg_match_all('/\bsetup\.t\.(\w+)/', $source, $words);
        $this->assertEqualsCanonicalizing(array_keys($setup['t']), array_values(array_unique($words[1])));
        preg_match_all('/\bsetup\.(\w+)/', $source, $read);
        $this->assertEqualsCanonicalizing(array_keys($setup), array_values(array_unique($read[1])));

        // The entry no longer reads them off the island, and the island no longer prints them on their own.
        $keys = 'schedulePathBase|linkSlugMax|previewLinkUrl|reservedSlugs|platformSlugs|groupSlugs|shortLink\w+';
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.('.$keys.')\b/', file_get_contents(resource_path('js/pages/role-edit.js')));
        $this->assertDoesNotMatchRegularExpression('/^\s*(get )?('.$keys.')\b/m', substr($html, (int) strpos($html, 'window.RoleEditConfig = {'), 40000));
    }

    public function test_a_schedule_with_no_address_yet_looks_nothing_up(): void
    {
        $setup = (new LinksEditor(new Role, ''))->setup();
        $this->assertSame(['', '', []], [$setup['previewLinkUrl'], $setup['schedulePathBase'], $setup['groupSlugs']]);
    }
}
