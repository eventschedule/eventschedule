<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\AuroraSetting;
use App\Models\Role;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Services\Admin\AuditService;
use App\Services\Ai\GeminiClient;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Calendars\MicrosoftCalendarService;
use App\Services\Demo\DemoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Mockery;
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

    /** On selfhost the page's schedule is verified at once, its phone too; its address is its name's. */
    public function test_on_selfhost_the_form_verifies_at_once(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'name' => 'Zebrahall', 'phone' => '+15555550123',
        ]))->assertRedirect();

        $role = Role::where('name', 'Zebrahall')->sole();
        $this->assertSame('zebrahall', $role->subdomain);
        $this->assertNotNull($role->email_verified_at);
        $this->assertNotNull($role->phone_verified_at);
        $this->assertSame($owner->id, (int) $role->user_id);
    }

    /** On hosted the schedule's phone is verified when it is the account's own verified phone. */
    public function test_on_hosted_the_form_verifies_the_accounts_own_phone(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        // By hand: on hosted a User save that changes the phone un-verifies it.
        DB::table('users')->where('id', $owner->id)->update(['phone' => '+15555550123', 'phone_verified_at' => now()]);
        $owner = $owner->fresh();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost(['phone' => '+15555550123']))->assertRedirect();

        $this->assertNotNull(Role::where('name', 'Door Hall')->sole()->phone_verified_at);
    }

    /** "Custom" with only its two colours posted, the select left out, is stored as those colours. */
    public function test_the_form_stores_two_custom_colours_without_the_select(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'custom_color1' => '#111111', 'custom_color2' => '#222222',
        ]))->assertRedirect();

        $this->assertSame('#111111, #222222', Role::where('name', 'Door Hall')->sole()->background_colors);
    }

    /** Curators the picker did not offer are dropped, and none left is stored as none, not an empty list. */
    public function test_the_form_keeps_only_offered_curators(): void
    {
        $owner = $this->createOwner();
        $stranger = $this->createRole($this->createOwner(), 'curator');

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'default_curator_ids' => [$stranger->id],
        ]))->assertRedirect();

        $this->assertNull(Role::where('name', 'Door Hall')->sole()->getAttributes()['default_curator_ids'] ?? null);
    }

    /** The addresses and cities to import from are kept, trimmed and lower case. */
    public function test_the_form_keeps_its_import_lists(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'import_urls' => [' https://Example.com/Events '], 'import_cities' => ['Haifa'],
        ]))->assertRedirect();

        $config = Role::where('name', 'Door Hall')->sole()->import_config;
        $this->assertSame(['https://example.com/events'], $config['urls']);
        $this->assertSame(['haifa'], $config['cities']);
    }

    /** The owner's row carries the calendars the page chose, and the make is audited. */
    public function test_the_form_attaches_the_owner_with_the_chosen_calendars(): void
    {
        $owner = $this->createOwner();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'google_calendar_id' => 'g-cal', 'microsoft_calendar_id' => 'm-cal',
        ]))->assertRedirect();

        $role = Role::where('name', 'Door Hall')->sole();
        $pivot = DB::table('role_user')->where('role_id', $role->id)->sole();
        $this->assertSame('owner', $pivot->level);
        $this->assertSame('g-cal', $pivot->google_calendar_id);
        $this->assertSame('m-cal', $pivot->microsoft_calendar_id);
        $this->assertSame('Door Hall', AuditLog::where('action', AuditService::SCHEDULE_CREATE)->where('model_id', $role->id)->sole()->metadata);
    }

    /** A sync that reads from Google is set up for the new schedule with the person's connection. */
    public function test_the_form_sets_up_a_google_sync(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['google_token' => 'tok'])->save();
        $google = Mockery::spy(GoogleCalendarService::class);
        $this->app->instance(GoogleCalendarService::class, $google);

        $this->actingAs($owner)->post(route('role.store'), $this->formPost(['sync_direction' => 'from']))->assertRedirect();

        $this->assertSame('from', Role::where('name', 'Door Hall')->sole()->sync_direction);
        $google->shouldHaveReceived('ensureValidToken');
    }

    /** A first schedule becomes the account's default; a built-in background picture is kept. */
    public function test_the_form_sets_the_default_schedule_and_a_built_in_background(): void
    {
        $owner = $this->createOwner();
        $this->assertNull($owner->default_role_id);

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'background' => 'image', 'background_image' => 'Abstract_Sunrise',
        ]))->assertRedirect();

        $role = Role::where('name', 'Door Hall')->sole();
        $this->assertSame($role->id, (int) $owner->fresh()->default_role_id);
        $this->assertSame('Abstract_Sunrise', $role->background_image);
    }

    /** On hosted an address that is not the account's own is sent the verification mail. */
    public function test_on_hosted_the_form_mails_an_address_to_verify(): void
    {
        config(['app.hosted' => true]);
        Notification::fake();
        $owner = $this->createOwner();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost())->assertRedirect();

        $role = Role::where('name', 'Door Hall')->sole();
        $this->assertNull($role->email_verified_at);
        Notification::assertSentTo($role, VerifyEmail::class);
    }

    /** "Running a market?": a venue opens on its Vendor map tab with the kind chosen; another type does not. */
    public function test_a_venue_chosen_as_a_market_opens_on_its_vendor_map(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'talent');

        $response = $this->actingAs($owner)->post(route('role.store'), $this->formPost(['vendor_map' => 'market']));
        $role = Role::where('name', 'Door Hall')->sole();
        $response->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'vendor-map']).'?kind=market')
            ->assertSessionHas('message', __('messages.created_schedule'));

        $this->actingAs($owner)->post(route('role.store'), $this->formPost(['name' => 'Door Act', 'type' => 'talent', 'vendor_map' => 'market']))
            ->assertRedirect(route('role.view_admin', ['subdomain' => Role::where('name', 'Door Act')->sole()->subdomain, 'tab' => 'schedule']));
    }

    /** A guest-submit visit under way sends a later schedule on to the event form too, with no flash and no seller lane. */
    public function test_a_pending_request_goes_on_to_the_event_form(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['arrival_intent' => 'sell'])->save();

        $first = $this->actingAs($owner)->withSession(['pending_request' => 'some-venue'])
            ->post(route('role.store'), $this->formPost());
        $role = Role::where('name', 'Door Hall')->sole();
        $first->assertRedirect(route('event.create', ['subdomain' => $role->subdomain]))
            ->assertSessionMissing('onboarding_event_redirect');
        $this->assertNull($owner->fresh()->setup_guide, 'no setup guide during a guest-submit visit');

        $later = $this->actingAs($owner)->withSession(['pending_request' => 'some-venue'])
            ->post(route('role.store'), $this->formPost(['name' => 'Door Two']));
        $later->assertRedirect(route('event.create', ['subdomain' => Role::where('name', 'Door Two')->sole()->subdomain]));
    }

    /** An Outlook sync that reads from the calendar is set up for the new schedule with the person's connection. */
    public function test_the_form_sets_up_an_outlook_sync(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['microsoft_token' => 'tok'])->save();
        $microsoft = Mockery::spy(MicrosoftCalendarService::class);
        $this->app->instance(MicrosoftCalendarService::class, $microsoft);

        $this->actingAs($owner)->post(route('role.store'), $this->formPost([
            'microsoft_sync_direction' => 'from', 'microsoft_calendar_id' => 'm-cal',
        ]))->assertRedirect();

        $microsoft->shouldHaveReceived('ensureValidToken');
    }

    /**
     * The sub-schedules the page lists, each with its slug; an English name typed is kept, and
     * where the schedule is translated the rest are given the translation Gemini answers.
     */
    public function test_the_form_makes_its_sub_schedules(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        GeminiClient::fakeResponses(fn ($prompt) => [['Jazz' => 'Jazz EN']]);
        $owner = $this->createOwner();

        try {
            $this->actingAs($owner)->post(route('role.store'), $this->formPost([
                'language_code' => 'he', 'translation_enabled' => '1', 'translation_language_code' => 'en',
                'groups' => [['name' => 'Jazz'], ['name' => 'Blues', 'name_en' => 'Blues typed'], ['name' => '']],
            ]))->assertRedirect();
        } finally {
            GeminiClient::fakeResponses(null);
        }

        $groups = Role::where('name', 'Door Hall')->sole()->groups()->orderBy('id')->get();
        $this->assertSame(['Jazz', 'Blues'], $groups->pluck('name')->all());
        $this->assertSame(['Jazz EN', 'Blues typed'], $groups->pluck('name_en')->all());
        $this->assertSame(['jazz-en', 'blues-typed'], $groups->pluck('slug')->all());
    }

    /**
     * A schedule made in Hebrew is not translated, through either door: the new-schedule page has
     * no second-language switch and posts none (role/partials/create-form), so its target is the
     * schedule's own language, and the API, which has no switch either, gives the same answer. A
     * second language is offered from the schedule's settings.
     */
    public function test_a_hebrew_schedule_made_through_the_api_is_not_translated_as_on_the_page(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $owner->forceFill(['language_code' => 'he'])->save();

        $this->actingAs($owner)->post(route('role.store'), $this->formPost(['name' => 'Page Hall', 'language_code' => 'he']))
            ->assertRedirect();
        $this->postJson('/api/schedules', ['name' => 'Api Hall', 'type' => 'venue', 'language_code' => 'he'], $this->apiKey($owner))
            ->assertCreated();

        $page = Role::where('name', 'Page Hall')->sole();
        $api = Role::where('name', 'Api Hall')->sole();
        $this->assertSame('he', $page->translation_language_code);
        $this->assertFalse($page->offersTranslation());
        $this->assertSame('he', $api->translation_language_code, 'the same target as the page: the schedule\'s own language');
        $this->assertFalse($api->offersTranslation());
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
        $this->assertSame('he', $role->translation_language_code, 'no second language, as on the new-schedule page');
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
