<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins every setting the demo account's save puts back as stored (ScheduleSaveGuard::apply()),
 * ahead of that block becoming a step of its own: the language and its translation, the custom
 * domain and the custom CSS, the owner's Google calendar (the owner's row, not a member's), and
 * the CalDAV sync direction. RoleUpdateFieldGroupsCharacterizationTest holds the time zone, the
 * address, the mail server and the uploads.
 */
class RoleUpdateDemoCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    private function save(User $user, Role $role, array $fields = []): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('role.edit', ['subdomain' => $role->subdomain]))
            ->call('PUT', route('role.update', ['subdomain' => $role->subdomain]), array_merge([
                'name' => $role->name,
                'email' => $role->email,
                'timezone' => $role->timezone,
                'new_subdomain' => $role->subdomain,
            ], $fields));
    }

    private function demoSchedule(): array
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);
        $role = $this->createRole($demo, 'talent', [
            'language_code' => 'en',
            'translation_language_code' => 'es',
            'custom_domain' => 'https://stored.example.org',
            'custom_css' => '.stored { color: red; }',
            'sync_direction' => 'to',
            'caldav_sync_direction' => 'to',
        ]);

        return [$demo, $role];
    }

    public function test_the_demo_account_keeps_its_language_domain_css_and_caldav_direction(): void
    {
        [$demo, $role] = $this->demoSchedule();

        $this->save($demo, $role, [
            'language_code' => 'de',
            'translation_language_code' => 'fr',
            'custom_domain' => 'https://posted.example.org',
            'custom_css' => '.posted { color: blue; }',
            'caldav_sync_direction' => 'both',
            'caldav_integration_submitted' => '1',
        ]);

        $role->refresh();
        $this->assertSame('en', $role->language_code);
        $this->assertSame('es', $role->translation_language_code);
        $this->assertSame('https://stored.example.org', $role->custom_domain);
        $this->assertSame('.stored { color: red; }', $role->custom_css);
        $this->assertSame('to', $role->caldav_sync_direction);
    }

    public function test_an_owner_who_is_not_the_demo_changes_them(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['language_code' => 'en', 'translation_language_code' => 'es', 'custom_css' => '.stored { color: red; }']);

        $this->save($owner, $role, ['language_code' => 'de', 'translation_language_code' => 'fr', 'custom_css' => '.posted { color: blue; }']);

        $role->refresh();
        $this->assertSame('de', $role->language_code);
        $this->assertSame('fr', $role->translation_language_code);
        $this->assertSame('.posted { color: blue; }', $role->custom_css);
    }

    public function test_the_demo_curator_adds_no_source(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);
        $curator = $this->createCurator($demo);
        $venue = $this->createRole($demo, 'venue');

        $this->save($demo, $curator, ['source_schedules_submitted' => 1, 'source_schedules' => [$venue->subdomain], 'source_groups' => ['']]);

        $this->assertDatabaseMissing('role_sources', ['role_id' => $curator->id]);
    }

    public function test_the_calendar_put_back_is_the_owners_own(): void
    {
        [$demo, $role] = $this->demoSchedule();
        // A member's row with its own calendar, older than the owner's.
        $member = User::factory()->create();
        RoleUser::where('role_id', $role->id)->delete();
        $role->users()->attach($member->id, ['level' => 'admin', 'google_calendar_id' => 'member@group.calendar.google.com']);
        $role->users()->attach($demo->id, ['level' => 'owner', 'google_calendar_id' => 'stored@group.calendar.google.com']);

        $this->save($demo, $role, ['google_integration_submitted' => '1', 'google_calendar_id' => 'visitor@group.calendar.google.com']);

        $this->assertSame('stored@group.calendar.google.com', RoleUser::where('role_id', $role->id)->where('user_id', $demo->id)->value('google_calendar_id'));
        $this->assertSame('member@group.calendar.google.com', RoleUser::where('role_id', $role->id)->where('user_id', $member->id)->value('google_calendar_id'));
    }
}
