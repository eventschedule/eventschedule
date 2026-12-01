<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\AuroraSetting;
use App\Models\Role;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Services\AuditService;
use App\Services\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The two doors through which a person makes a schedule they will own, pinned before they become
 * one Action (docs/REFACTOR_PLAN.md, lane 12): the new-schedule page (RoleController::store()) and
 * the API (ApiScheduleController::store()). What the page's own sections do is pinned by the tests
 * that name them (FirstScheduleFormTest, SignupScheduleNameTest, SetupGuideTest,
 * ImportFormFieldsSaveTest, BookingFormSettingsTest, TranslationLanguageTargetTest,
 * ScheduleStoreUploadsCharacterizationTest and the rest); these pin what no test did: the demo
 * account and the hosted limit on both doors, and the row the API makes, column by column.
 */
class ScheduleCreateDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function apiKey(User $user): array
    {
        $raw = 'testapikey_'.Str::random(24);
        $user->api_key = substr(hash('sha256', $raw), 0, 8);
        $user->api_key_hash = Hash::make($raw);
        $user->save();

        return ['X-API-Key' => $raw];
    }

    private function formPost(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Door Hall',
            'type' => 'venue',
            'email' => 'hall@gmail.com',
            'timezone' => 'America/New_York',
            'address1' => '1 Main St',
            'language_code' => 'en',
        ], $overrides);
    }

    /** Fifty schedules the account owns, written by hand: the limit counts the owner rows. */
    private function ownFifty(User $user): void
    {
        $now = now();
        for ($i = 0; $i < 50; $i++) {
            $id = DB::table('roles')->insertGetId([
                'subdomain' => 'mine-'.$i, 'name' => 'Mine '.$i, 'type' => 'talent', 'user_id' => $user->id,
                'timezone' => 'UTC', 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $id, 'level' => 'owner', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function test_the_form_refuses_the_demo_account(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);

        $this->actingAs($demo)->from('/somewhere')
            ->post(route('role.store'), $this->formPost())
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.not_authorized'));

        $this->assertFalse(Role::where('name', 'Door Hall')->exists());
    }

    public function test_on_hosted_the_form_refuses_a_fifty_first_schedule(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $this->ownFifty($owner);

        $this->actingAs($owner)->from('/somewhere')
            ->post(route('role.store'), $this->formPost())
            ->assertRedirect('/somewhere')
            ->assertSessionHas('error', __('messages.schedule_limit'));

        $this->assertFalse(Role::where('name', 'Door Hall')->exists());
    }

    public function test_on_hosted_the_api_refuses_a_fifty_first_schedule(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $this->ownFifty($owner);

        $this->postJson('/api/schedules', ['name' => 'Door Hall', 'type' => 'venue'], $this->apiKey($owner))
            ->assertStatus(422)->assertExactJson(['error' => __('messages.schedule_limit')]);

        $this->assertFalse(Role::where('name', 'Door Hall')->exists());
    }

    public function test_the_form_refuses_an_address_it_will_not_import_from_before_saving(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->from('/somewhere')
            ->post(route('role.store'), $this->formPost(['import_urls' => ['http://127.0.0.1/feed']]))
            ->assertRedirect('/somewhere')
            ->assertSessionHasErrors(['import_urls' => __('messages.invalid_url')])
            ->assertSessionHasInput('name', 'Door Hall');

        $this->assertFalse(Role::where('name', 'Door Hall')->exists());
    }

    /** A custom domain is set on the schedule's own form, never on the new-schedule page. */
    public function test_the_form_stores_no_custom_domain(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'custom_domain' => 'https://events.example.org', 'custom_domain_mode' => 'direct',
        ]))->assertRedirect();

        $role = Role::where('name', 'Door Hall')->sole();
        $this->assertNull($role->custom_domain);
        $this->assertNotSame('direct', $role->custom_domain_mode);
    }

    /** The page's list wording is written beside the fill, as update() writes it. */
    public function test_the_form_keeps_its_list_wording(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'list_wording_submitted' => '1', 'list_wording' => 'custom', 'list_template' => '{event_name}',
        ]))->assertRedirect();

        $settings = Role::where('name', 'Door Hall')->sole()->graphic_settings;
        $this->assertSame('custom', $settings['list_wording']);
        $this->assertSame('{event_name}', $settings['list_template']);
    }

    /** The Google sync direction is held to what the person's connection may do: none, so none. */
    public function test_the_form_holds_the_sync_direction_to_the_connection(): void
    {
        $owner = $this->createOwner();
        $this->assertNull($owner->google_token);

        $this->actingAs($owner)->post(route('role.store'), $this->formPost(['sync_direction' => 'to']))->assertRedirect();

        $this->assertNull(Role::where('name', 'Door Hall')->sole()->sync_direction);
    }

    /** The row the API makes, every column a door could set, on selfhost. */
    public function test_the_api_makes_this_row_on_selfhost(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $owner->forceFill(['timezone' => 'Asia/Jerusalem', 'language_code' => 'he'])->save();

        $response = $this->postJson('/api/schedules', [
            'name' => 'Door Hall', 'type' => 'venue', 'description' => 'Music', 'city' => 'Haifa',
        ], $this->apiKey($owner));
        $response->assertCreated();

        $role = Role::where('name', 'Door Hall')->sole();
        $this->assertSame('venue', $role->type);
        $this->assertSame('Music', $role->description);
        $this->assertSame('Haifa', $role->city);
        $this->assertSame('Asia/Jerusalem', $role->timezone, "the account's timezone when none is sent");
        $this->assertSame('he', $role->language_code, "the account's language when none is sent");
        $this->assertSame('en', $role->translation_language_code, "the model's default target: the API has no second-language switch");
        $this->assertSame('door', $role->subdomain, 'the shortest free prefix of the name');
        $this->assertSame($owner->id, (int) $role->user_id);
        $this->assertNull($role->email);
        $this->assertNotNull($role->email_verified_at, 'selfhost verifies at once');
        $this->assertNull($role->phone_verified_at);
        $this->assertNull($role->sync_direction);
        $this->assertSame('free', $role->plan_type, 'the API makes no Enterprise schedule, testing or not');
        $this->assertNull($role->plan_expires);
        $this->assertSame('aurora', $role->background);
        $this->assertNotEmpty($role->background_colors);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $role->accent_color);
        $this->assertNull($role->default_curator_ids);
        $this->assertNull($role->getAttributes()['import_config'] ?? null);
        $this->assertNull($role->getAttributes()['graphic_settings'] ?? null);
        $this->assertSame(0, $role->groups()->count());

        $aurora = AuroraSetting::where('role_id', $role->id)->sole();
        $this->assertTrue((bool) $aurora->motion);
        $this->assertNull($aurora->colors);
        $this->assertNotEmpty($aurora->palette);

        $pivot = DB::table('role_user')->where('role_id', $role->id)->sole();
        $this->assertSame($owner->id, (int) $pivot->user_id);
        $this->assertSame('owner', $pivot->level);
        $this->assertNull($pivot->google_calendar_id);
        $this->assertNull($pivot->microsoft_calendar_id);

        $this->assertSame($role->id, (int) $owner->fresh()->default_role_id);
        $audit = AuditLog::where('action', AuditService::SCHEDULE_CREATE)->where('model_id', $role->id)->sole();
        $this->assertSame('Door Hall', $audit->metadata);
        $this->assertNull($owner->fresh()->setup_guide, 'no setup guide');
    }

    /** On hosted the API keeps an account's pending choice, and a claimed name is not the API's. */
    public function test_the_api_is_not_onboarding(): void
    {
        config(['app.hosted' => true]);
        Notification::fake();
        $owner = $this->createOwner();
        DB::table('users')->where('id', $owner->id)->update(['pending_schedule_type' => 'venue', 'pending_schedule_name' => 'door-hall-claimed']);

        $this->postJson('/api/schedules', ['name' => 'Door Hall Claimed', 'type' => 'venue', 'email' => 'hall@gmail.com'], $this->apiKey($owner))
            ->assertCreated();

        $role = Role::where('name', 'Door Hall Claimed')->sole();
        $this->assertNotSame('door-hall-claimed', $role->subdomain, 'the shortest free prefix, not the claimed address');
        $this->assertNull($role->email_verified_at);
        $fresh = $owner->fresh();
        $this->assertSame('venue', $fresh->pending_schedule_type);
        $this->assertSame('door-hall-claimed', $fresh->pending_schedule_name);
        Notification::assertSentTo($role, VerifyEmail::class);
    }
}
