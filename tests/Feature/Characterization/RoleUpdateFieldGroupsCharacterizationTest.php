<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Schedules\ScheduleMailServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the start of RoleController::update() keeps as stored before the form is filled in, pinned
 * before S2.2 moves it into ScheduleSaveGuard (docs/REFACTOR_PLAN.md).
 *
 * Planted one at a time, 25 of 44 breaks in that prelude passed every schedule-save test there
 * was: the Pro gates on custom CSS, the banner, feedback, carpool, the sponsor colour and logo
 * upload, the gift card payment method and the custom field and label lists; the Enterprise gate
 * on the custom domain; what demo mode holds; the tidying of gift card amounts; and three of the
 * four questions the stored-mail-password check asks. Each test reads back the schedule a save
 * left behind. One finding is pinned as it is (R4): demo mode does not stop an image upload.
 * Three of the 44 still pass when broken, each held a second time elsewhere: the form request
 * refuses a gift card amount that is not positive, and the sponsor block asks for Pro and no demo
 * mode itself; the demo profile image is the finding above.
 */
class RoleUpdateFieldGroupsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => true]);
    }

    private function save(User $user, Role $role, array $fields = [], array $files = []): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('role.edit', ['subdomain' => $role->subdomain]))
            ->call('PUT', route('role.update', ['subdomain' => $role->subdomain]), array_merge([
                'name' => $role->name,
                'email' => $role->email,
                'timezone' => $role->timezone,
                'new_subdomain' => $role->subdomain,
            ], $fields), [], $files);
    }

    private const STORED_PRO = [
        'custom_css' => '.stored { color: red; }',
        'banner_enabled' => false,
        'banner_on_event_pages' => false,
        'banner_message' => 'The stored banner',
        'feedback_enabled' => false,
        'feedback_delay_hours' => 24,
        'feedback_public' => false,
        'carpool_enabled' => false,
        'sponsor_background_color' => '#111111',
        'gift_cards_enabled' => false,
        'gift_card_payment_method' => 'stripe',
    ];

    private const POSTED_PRO = [
        'custom_css' => '.posted { color: blue; }',
        'banner_enabled' => '1',
        'banner_on_event_pages' => '1',
        'banner_message' => 'A posted banner',
        'feedback_enabled' => '1',
        'feedback_delay_hours' => '48',
        'feedback_public' => '1',
        'carpool_enabled' => '1',
        'sponsor_background_color' => '#222222',
        'gift_cards_enabled' => '1',
        'gift_card_payment_method' => 'cash',
    ];

    public function test_a_free_schedule_keeps_every_pro_setting_as_it_is_stored(): void
    {
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner, 'talent', self::STORED_PRO);
        $this->assertFalse($role->fresh()->isPro(), 'sanity check: the schedule is free');

        $this->save($owner, $role, self::POSTED_PRO)->assertSessionHasNoErrors();

        $role->refresh();
        foreach (self::STORED_PRO as $field => $stored) {
            $this->assertEquals($stored, $role->{$field}, $field.' was taken from the form on a free schedule');
        }
    }

    public function test_a_pro_schedule_takes_them_from_the_form(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['plan_type' => 'pro'] + self::STORED_PRO);

        $this->save($owner, $role, self::POSTED_PRO)->assertSessionHasNoErrors();

        $role->refresh();
        $this->assertSame('.posted { color: blue; }', $role->custom_css);
        $this->assertSame('A posted banner', $role->banner_message);
        $this->assertEquals(48, $role->feedback_delay_hours);
        $this->assertSame('#222222', $role->sponsor_background_color);
        $this->assertSame('cash', $role->gift_card_payment_method);
    }

    public function test_a_free_schedule_keeps_its_custom_fields_and_labels_even_with_their_markers(): void
    {
        $owner = $this->createOwner();
        $storedFields = ['field_1' => ['name' => 'Stored field', 'type' => 'string']];
        $storedLabels = ['our_sponsors' => ['value' => 'Stored friends']];
        $role = $this->createFreeRole($owner, 'talent', ['event_custom_fields' => $storedFields, 'custom_labels' => $storedLabels]);

        $this->save($owner, $role, [
            'event_custom_fields_submitted' => '1',
            'event_custom_fields' => ['field_9' => ['name' => 'Posted field', 'type' => 'string']],
            'custom_labels_submitted' => '1',
            'custom_labels' => ['our_sponsors' => ['value' => 'Posted friends']],
        ])->assertSessionHasNoErrors();

        $role->refresh();
        $this->assertEquals($storedFields, $role->event_custom_fields);
        $this->assertEquals($storedLabels, $role->custom_labels);
    }

    public function test_a_free_schedule_cannot_upload_a_sponsor_logo(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $role = $this->createFreeRole($owner, 'talent');
        $before = $role->sponsor_logos;

        $this->save($owner, $role, ['existing_sponsors' => '[]'], ['new_sponsor_logos' => [UploadedFile::fake()->image('logo.png', 200, 100)]])
            ->assertSessionHasNoErrors();

        $this->assertEquals($before, $role->fresh()->sponsor_logos);
    }

    public function test_the_custom_domain_is_enterprise_only(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['plan_type' => 'pro', 'custom_domain' => null, 'custom_domain_mode' => null]);
        $this->assertFalse($role->fresh()->isEnterprise(), 'sanity check: Pro, not Enterprise');

        $this->save($owner, $role, ['custom_domain' => 'https://events.gmail.com', 'custom_domain_mode' => 'redirect']);

        $role->refresh();
        $this->assertNull($role->custom_domain);
        $this->assertNull($role->custom_domain_mode);
    }

    /** A non-positive amount never gets this far: the form request refuses it first. */
    public function test_gift_card_amounts_are_kept_unique_rounded_and_sorted(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['plan_type' => 'pro']);

        $this->save($owner, $role, [
            'gift_card_amounts_submitted' => '1',
            'gift_card_amounts' => ['25', '10.555', '25'],
        ])->assertSessionHasNoErrors();

        $this->assertEquals([10.56, 25.0], array_map('floatval', (array) $role->fresh()->gift_card_amounts));
    }

    public function test_demo_mode_holds_the_settings_a_visitor_must_not_change_and_the_uploads(): void
    {
        Storage::fake(config('filesystems.default'));
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);
        $role = $this->createRole($demo, 'talent', ['timezone' => 'America/New_York']);
        $subdomain = $role->subdomain;
        $image = $role->profile_image_url;

        $this->save($demo, $role, [
            'timezone' => 'Europe/Berlin',
            'new_subdomain' => 'renamed-by-a-visitor',
            'email_settings' => ['host' => 'smtp.gmail.com', 'port' => '587', 'username' => 'visitor', 'password' => 'visitor-secret', 'from_address' => 'visitor@gmail.com'],
        ], ['profile_image' => UploadedFile::fake()->image('face.png', 300, 300)]);

        $role->refresh();
        $this->assertSame('America/New_York', $role->timezone);
        $this->assertSame($subdomain, $role->subdomain);
        $this->assertEmpty($role->getEmailSettings()['host'] ?? null);
        // Stored anyway until the owner approved the fix (2026-11-30): the prelude took the upload
        // out of $request->files, which the form request had already read and kept a copy of.
        $this->assertSame($image, $role->profile_image_url);
    }

    public function test_demo_mode_keeps_the_owners_google_calendar(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);
        $role = $this->createRole($demo, 'talent');
        RoleUser::where('role_id', $role->id)->where('user_id', $demo->id)->update(['google_calendar_id' => 'stored@group.calendar.google.com']);

        $this->save($demo, $role, ['google_integration_submitted' => '1', 'google_calendar_id' => 'visitor@group.calendar.google.com']);

        $this->assertSame('stored@group.calendar.google.com', RoleUser::where('role_id', $role->id)->where('user_id', $demo->id)->value('google_calendar_id'));
    }

    private function withStoredMailServer(): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        (new ScheduleMailServer($role))->setEmailSettings(['host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'box', 'password' => 'the-stored-secret', 'encryption' => 'tls', 'from_address' => 'box@gmail.com']);
        $role->save();

        return [$owner, $role->fresh()];
    }

    public function test_another_port_with_the_masked_password_is_refused(): void
    {
        [$owner, $role] = $this->withStoredMailServer();

        $this->save($owner, $role, ['email_settings' => ['host' => 'smtp.gmail.com', 'port' => '2525', 'username' => 'box', 'encryption' => 'tls', 'password' => str_repeat('•', 10), 'from_address' => 'box@gmail.com']])
            ->assertSessionHasErrors(['email_settings.password' => __('messages.email_settings_password_again')]);

        $this->assertEquals(587, $role->fresh()->getEmailSettings()['port']);
    }

    public function test_a_setting_the_form_did_not_send_is_not_a_change(): void
    {
        [$owner, $role] = $this->withStoredMailServer();

        $this->save($owner, $role, ['email_settings' => ['host' => 'smtp.gmail.com', 'username' => 'box', 'password' => str_repeat('•', 10), 'from_address' => 'box@gmail.com']])
            ->assertSessionDoesntHaveErrors(['email_settings.password']);
    }

    public function test_with_no_password_stored_a_new_server_needs_none(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        (new ScheduleMailServer($role))->setEmailSettings(['host' => 'smtp.gmail.com', 'port' => 587, 'username' => 'box', 'from_address' => 'box@gmail.com']);
        $role->save();

        $this->save($owner, $role->fresh(), ['email_settings' => ['host' => 'mail.gmail.com', 'port' => '587', 'username' => 'box', 'from_address' => 'box@gmail.com']])
            ->assertSessionDoesntHaveErrors(['email_settings.password']);
    }
}
