<?php

namespace Tests\Feature\Characterization;

use App\Jobs\PlaceScheduleVenues;
use App\Models\AuditLog;
use App\Models\AuroraSetting;
use App\Models\CustomDomainSetting;
use App\Models\GalleryImage;
use App\Models\GuestPageSetting;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use App\Services\Calendars\CalendarArrival;
use App\Services\Calendars\GoogleCalendarService;
use App\Services\Demo\DemoService;
use App\Services\GuestPages\Aurora;
use App\Services\Media\ImageUtils;
use App\Services\Schedules\NotificationEmails;
use App\Services\Schedules\ScheduleMailServer;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What a schedule save answers (RoleController::update()), pinned before S2.3(b) makes it a door
 * around an Action that returns values instead of redirects (docs/REFACTOR_PLAN.md).
 *
 * The section tests read back what a save stored; these read the response (which refusals send
 * the form back with what was typed and which do not, what is saved before a refusal, which
 * message the page it lands on is given) and the parts of update() no section owns.
 *
 * Planted one at a time, 23 of 83 breaks in update()'s own body passed the 65 schedule-save test
 * files: the refusals' kept input, the calendar blocks' Outlook calendar, Teams and publish
 * switches and Google's publish switch, webhook and "reading started" note, the link lists, the
 * blank second language, the curators a member can reach, the phone verification, the mail
 * settings merge, the demo account's notification address, the schedule's gallery and its two
 * messages, the page style, the venue map's queue head start, and a refused picture. Each is caught
 * here now, with four of 20 breaks in the helpers update() calls (an empty short link name, a
 * Google direction that is not one, the webhook a sync that starts reading asks for, a curator's
 * audit row for a new source).
 *
 * Added for S2.3(b)'s typed input: what a save that did not draw Aurora, the next-event switch,
 * the ticket reminders or the categories leaves alone, and the pre-approved schedules and import
 * cities saved as posted (seven of 34 breaks in the first two typed steps passed without them).
 *
 * And for the calendar blocks' typed input: Google's, Outlook's and CalDAV's publish switches say
 * nothing when absent, beside no row, or left as the page drew them, and a save that did not draw
 * the Outlook tab leaves its Teams switch alone (six of 16 breaks passed without them).
 *
 * And for the hand-written fields' typed input: the custom background is stored only beside an
 * empty select, and the gallery removes only the photos its page knew of.
 *
 * And before the Action stops asking auth() and is_demo_mode(): a member's own notifications are
 * saved on their own row, the demo account cannot change the sponsors, and a new category is
 * audited under the member who added it.
 *
 * And before the guest page's settings become a step of their own: a ready venue map is announced
 * only on the save that switches it on, and a custom domain's main address is stored only in Direct mode.
 *
 * And before the glossary and the ticket presets become steps: the demo account cannot change the
 * glossary, and a glossary that cannot be saved is reported.
 *
 * And before the calendar values are read into one value: the Schedule tab is told a calendar
 * started reading in for Outlook and for CalDAV (only with a connection), and not for a Google
 * sync that was already reading.
 *
 * And before the notification settings become a step: the shared address is confirmed only when
 * a new one is saved, and keeps a toggle the save did not post.
 *
 * And before custom fields and labels become steps: a custom field name that cannot be translated
 * warns (an English schedule's unchanged label losing its translation is pinned where its test is).
 *
 * And before the categories become steps: a category switched back on is audited as added.
 *
 * The findings this test pinned were fixed on the owner's approval (2026-11-30), each test turned
 * to the fixed behaviour by the commit that fixed it: the Google webhook's id, the demo account's
 * pictures, the rename message, the hosted phone number and an English schedule's custom labels.
 */
class RoleUpdateDoorCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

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

    public function test_a_mail_server_moved_without_its_password_goes_back_with_what_was_typed_and_saves_nothing(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        (new ScheduleMailServer($role))->setEmailSettings(['host' => '127.0.0.1', 'port' => 1, 'username' => 'box', 'password' => 'the-stored-secret', 'from_address' => 'box@gmail.com']);
        $role->save();

        $this->save($owner, $role, [
            'name' => 'Typed But Refused',
            'email_settings' => ['host' => 'localhost', 'port' => 1, 'password' => str_repeat('•', 10)],
        ])->assertRedirect(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertSessionHasErrors('email_settings.password')
            ->assertSessionHasInput('name', 'Typed But Refused');

        $this->assertNotSame('Typed But Refused', $role->fresh()->name);
    }

    public function test_outlook_starting_to_read_with_no_calendar_goes_back_with_what_was_typed_and_saves_nothing(): void
    {
        config()->set('services.microsoft', [
            'client_id' => 'test-client-id', 'client_secret' => 'test-secret',
            'redirect' => 'https://app.test/microsoft-calendar/callback', 'tenant' => 'common', 'webhook_secret' => 'test-webhook-secret',
        ]);
        $owner = $this->createOwner();
        $owner->forceFill(['microsoft_token' => 'owner-token', 'microsoft_refresh_token' => 'owner-refresh', 'microsoft_token_expires_at' => now()->addHour()])->save();
        $role = $this->createRole($owner->fresh(), 'venue');
        Http::fake();

        $this->save($owner, $role, [
            'name' => 'Typed But Refused',
            'microsoft_integration_submitted' => '1',
            'microsoft_sync_direction' => 'from',
            'microsoft_calendar_id' => '',
        ])->assertRedirect(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertSessionHasErrors(['microsoft_calendar_id' => __('messages.calendar_sync_choose_calendar')])
            ->assertSessionHasInput('name', 'Typed But Refused');

        $this->assertNotSame('Typed But Refused', $role->fresh()->name);
        $this->assertNull($role->fresh()->microsoft_sync_direction);
        $this->assertNull(RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->value('microsoft_calendar_id'));
        Http::assertNothingSent();
    }

    /**
     * A picture of a type the app does not store refuses the save before anything is written, and
     * the form goes back with what was typed. Until 2026-12-30 the settings were saved by then, the
     * sponsors, the gallery and the guest page's settings were not, and the form came back without
     * its input (WholeScheduleSaveTest).
     */
    public function test_a_refused_picture_goes_back_with_what_was_typed_and_saves_nothing(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['name' => 'Typed Beside The Picture'], ['header_image_url' => UploadedFile::fake()->image('header.bmp', 1200, 400)])
            ->assertRedirect(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertSessionHasErrors(['header_image_url'])
            ->assertSessionHasInput('name', 'Typed Beside The Picture')
            ->assertSessionMissing('message');

        $this->assertSame($role->name, $role->fresh()->name);
    }

    public function test_the_schedules_gallery_is_committed_and_its_first_photos_are_announced(): void
    {
        Storage::fake(config('filesystems.default'));
        Queue::fake();
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $token = 'abcdefabcdefabcdefabcdefabcdef12';
        $filename = 'gallery_'.strtolower(Str::random(32)).'.jpg';
        Storage::put(ImageUtils::storagePathFor($filename), 'bytes');
        $draft = GalleryImage::create(['role_id' => $role->id, 'user_id' => $owner->id, 'filename' => $filename, 'width' => 1200, 'height' => 800, 'draft_token' => $token]);
        $payload = json_encode([['id' => UrlUtils::encodeId($draft->id)]]);

        $this->save($owner, $role, ['gallery_images' => $payload, 'gallery_draft_token' => $token])
            ->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))
            ->assertSessionHas('gallery_published', fn ($flash) => $flash['count'] === 1 && $flash['name'] === $role->translatedName())
            ->assertSessionHas('message', __('messages.updated_schedule'));

        $this->assertSame([$draft->id], $role->fresh()->galleryImages->pluck('id')->all());

        // A later save that adds nothing new is the plain success line only.
        $this->flushSession();
        $this->save($owner, $role->fresh(), ['gallery_images' => $payload, 'gallery_draft_token' => $token])
            ->assertSessionMissing('gallery_published');
    }

    public function test_a_gallery_over_its_limit_says_so_in_place_of_the_success_line(): void
    {
        Storage::fake(config('filesystems.default'));
        Queue::fake();
        config(['app.max_gallery_images' => 1]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $token = 'abcdefabcdefabcdefabcdefabcdef12';
        $drafts = [];
        foreach ([1, 2] as $n) {
            $filename = 'gallery_'.strtolower(Str::random(32)).'.jpg';
            Storage::put(ImageUtils::storagePathFor($filename), 'bytes');
            $drafts[] = GalleryImage::create(['role_id' => $role->id, 'user_id' => $owner->id, 'filename' => $filename, 'width' => 1200, 'height' => 800, 'draft_token' => $token]);
        }

        $this->save($owner, $role, [
            'gallery_images' => json_encode(array_map(fn ($d) => ['id' => UrlUtils::encodeId($d->id)], $drafts)),
            'gallery_draft_token' => $token,
        ])->assertRedirect(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule']))
            ->assertSessionHas('error', __('messages.gallery_over_limit', ['count' => 1, 'max' => 1]))
            ->assertSessionMissing('message');
    }

    public function test_a_venue_map_switched_on_is_given_a_head_start_from_the_queue(): void
    {
        config(['services.map.geocoder_url' => 'https://lookup.test/search', 'queue.default' => 'database']);
        Http::preventStrayRequests();
        Queue::fake();
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator', ['country_code' => 'il']);
        $venue = $this->createRole($this->createOwner(), 'venue', ['address1' => '1 Main St', 'city' => 'Binyamina', 'country_code' => 'il']);
        $this->createEvent($curator, ['creator_role_id' => $curator->id])->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->save($owner, $curator, ['show_venues_map' => '1'])->assertSessionHas('venue_map_saved');

        Queue::assertPushed(PlaceScheduleVenues::class, 1);
    }

    public function test_a_ready_venue_map_is_announced_only_when_it_is_switched_on(): void
    {
        config(['services.map.geocoder_url' => 'https://lookup.test/search', 'queue.default' => 'database']);
        Http::preventStrayRequests();
        Queue::fake();
        $owner = $this->createOwner();
        $curator = $this->createRole($owner, 'curator', ['country_code' => 'il']);
        $venue = $this->createRole($this->createOwner(), 'venue', ['address1' => '1 Main St', 'city' => 'Binyamina', 'country_code' => 'il']);
        $this->createEvent($curator, ['creator_role_id' => $curator->id])->roles()->attach($venue->id, ['is_accepted' => true]);

        $this->save($owner, $curator, ['show_venues_map' => '1'])->assertSessionHas('venue_map_saved');
        DB::table('venue_map_settings')->where('role_id', $curator->id)->update(['ready_at' => now()]);
        $this->flushSession();

        $this->save($owner, $curator->fresh(), ['show_venues_map' => '1'])->assertSessionHasNoErrors()->assertSessionMissing('venue_map_saved');

        // Switched off and on again, it keeps its first pass, and is announced as switched on.
        $this->save($owner, $curator->fresh(), ['show_venues_map' => '0'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->save($owner, $curator->fresh(), ['show_venues_map' => '1'])->assertSessionHas('venue_map_saved');
    }

    /** The main address of a custom domain is stored only for a schedule served on it directly. */
    public function test_the_main_address_is_stored_only_in_direct_mode(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', [
            'custom_domain' => 'https://main-address.test',
            'custom_domain_host' => 'main-address.test',
            'custom_domain_mode' => 'redirect',
            'custom_domain_status' => 'active',
        ]);

        $this->save($owner, $role, [
            'custom_domain' => 'https://main-address.test',
            'custom_domain_mode' => 'redirect',
            'custom_domain_main_address' => CustomDomainSetting::SUBDOMAIN,
            'custom_domain_main_address_submitted' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, CustomDomainSetting::where('role_id', $role->id)->count());
    }

    // ---- the parts of update() that no section owns ---------------------------------------------

    /**
     * The settings page as an owner opens it, its custom labels posted back as it drew them: an
     * English schedule translated into another language is drawn no second-language box (the page
     * draws one only for a schedule not written in English), so the post carries the labels' own
     * values and nothing else.
     */
    public function test_an_english_schedules_custom_labels_posted_back_as_drawn(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['language_code' => 'en', 'translation_language_code' => 'es']);
        $role->forceFill(['custom_labels' => ['about' => ['value' => 'Shows', 'value_en' => 'Espectaculos']]])->save();

        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        preg_match_all('/name="(custom_labels\[[a-z_]+\]\[[a-z_]+\]|custom_labels_submitted)"[^>]*?value="([^"]*)"/', $html, $fields, PREG_SET_ORDER);
        $this->assertNotEmpty($fields, 'the page draws the labels');
        $this->assertStringNotContainsString('custom_labels[about][value_en]', $html, 'no second-language box on an English schedule');

        $post = [];
        foreach ($fields as [, $name, $value]) {
            if ($name === 'custom_labels_submitted') {
                $post['custom_labels_submitted'] = $value;
            } else {
                preg_match('/custom_labels\[([a-z_]+)\]\[([a-z_]+)\]/', $name, $m);
                $post['custom_labels'][$m[1]][$m[2]] = html_entity_decode($value);
            }
        }
        $post['custom_labels_submitted'] ??= '1';
        $this->assertSame(['about' => ['value' => 'Shows']], $post['custom_labels']);

        $this->save($owner, $role->fresh(), $post)->assertSessionHasNoErrors();

        $this->assertSame(['about' => ['value' => 'Shows', 'value_en' => 'Espectaculos']], $role->fresh()->custom_labels, 'the translation is kept');
    }

    /** A schedule without Pro cannot change its sponsors from the form. */
    public function test_a_schedule_without_pro_cannot_change_its_sponsors(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['plan_type' => 'free', 'plan_expires' => null]);
        $this->assertFalse($role->fresh()->isPro(), 'sanity check');

        $this->save($owner, $role->fresh(), ['existing_sponsors' => json_encode([['name' => 'A Sponsor', 'url' => 'https://example.org', 'logo' => null]])]);

        $this->assertNull($role->fresh()->sponsor_logos);
    }

    /** A background picture is stored only when the background is set to a picture. */
    public function test_a_background_picture_is_stored_only_for_a_picture_background(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['background' => 'gradient'], [
            'background_image_url' => UploadedFile::fake()->image('background.png', 1200, 800),
        ])->assertSessionHasNoErrors();

        $this->assertNull($role->fresh()->getAttributes()['background_image_url']);
        $this->assertSame([], Storage::allFiles());
    }

    /**
     * A rename that moves events tells the owner both that the schedule was saved and how many
     * events took the new name. Until the owner approved the fix (2026-11-30) the count was flashed
     * as a 'message' and the success toast replaced it on every save.
     */
    public function test_a_category_rename_that_moves_events_says_so_with_the_success(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['event_categories' => [['id' => 1, 'name' => 'Jazz', 'color' => '']]])->save();
        $event = $this->createEvent($role, ['creator_role_id' => $role->id]);
        $event->forceFill(['category_id' => 1, 'category_name' => 'Jazz'])->save();

        $this->save($owner, $role->fresh(), ['event_categories_submitted' => '1', 'event_categories' => [['id' => '1', 'name' => 'Blues', 'color' => '']]])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('message', __('messages.updated_schedule_with_renamed_events', ['count' => 1]));

        $this->assertSame('Blues', $event->fresh()->category_name);

        // A save that renames nothing says the schedule was saved, as before.
        $this->flushSession();
        $this->save($owner, $role->fresh(), ['event_categories_submitted' => '1', 'event_categories' => [['id' => '1', 'name' => 'Blues', 'color' => '']]])
            ->assertSessionHas('message', __('messages.updated_schedule'));
    }

    /** A category that was switched off and is switched back on is audited as added again. */
    public function test_a_category_switched_back_on_is_audited_as_added(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['event_categories' => [['id' => 1, 'name' => 'Jazz', 'color' => '', 'disabled' => true]]])->save();

        $this->save($owner, $role->fresh(), ['event_categories_submitted' => '1', 'event_categories' => [['id' => '1', 'name' => 'Jazz', 'color' => '']]])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, AuditLog::where('action', 'category.added')->where('model_id', $role->id)->count());
    }

    /** A new custom field whose name cannot be translated is saved, and the member is warned. */
    public function test_a_custom_field_name_that_cannot_be_translated_warns(): void
    {
        Http::preventStrayRequests();
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['language_code' => 'he', 'translation_language_code' => 'en']);

        $this->save($owner, $role, [
            'event_custom_fields_submitted' => '1',
            'event_custom_fields' => ['new_0' => ['name' => 'Room', 'type' => 'string']],
        ])->assertSessionHasNoErrors()->assertSessionHas('warning', __('messages.translation_failed_warning'));

        $this->assertSame('Room', $role->fresh()->event_custom_fields['new_0']['name'] ?? null);
    }

    /**
     * An unchanged custom label keeps its translation, and a changed one is translated again. Until
     * the owner approved the fix (2026-11-30) the labels were compared with $role->custom_labels
     * after fill(), which by then held the post, so an English schedule translated into another
     * language lost every label's translation on every save, until the translator ran again.
     */
    public function test_an_english_schedules_unchanged_custom_label_keeps_its_translation(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['language_code' => 'en', 'translation_language_code' => 'es']);
        $role->forceFill(['custom_labels' => ['about' => ['value' => 'Shows', 'value_en' => 'Espectaculos']]])->save();

        $this->save($owner, $role->fresh(), ['custom_labels_submitted' => '1', 'custom_labels' => ['about' => ['value' => 'Shows']]])
            ->assertSessionHasNoErrors();

        $this->assertSame(['about' => ['value' => 'Shows', 'value_en' => 'Espectaculos']], $role->fresh()->custom_labels);

        $this->save($owner, $role->fresh(), ['custom_labels_submitted' => '1', 'custom_labels' => ['about' => ['value' => 'Concerts']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['about' => ['value' => 'Concerts']], $role->fresh()->custom_labels, 'a new value is translated again');
    }

    /** A schedule not written in English is drawn the box: sent empty, it asks for a new translation. */
    public function test_a_second_language_box_sent_empty_asks_for_a_new_translation(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['language_code' => 'he', 'translation_language_code' => 'en']);
        $role->forceFill(['custom_labels' => ['about' => ['value' => 'Shows', 'value_en' => 'About us']]])->save();

        $this->save($owner, $role->fresh(), ['custom_labels_submitted' => '1', 'custom_labels' => ['about' => ['value' => 'Shows', 'value_en' => '']]])
            ->assertSessionHasNoErrors();

        $this->assertSame(['about' => ['value' => 'Shows']], $role->fresh()->custom_labels);
    }

    /**
     * The shared notification address: a save that leaves a confirmed address as it was sends no
     * confirmation and keeps a toggle it did not post, and a save that clears it sends none either.
     * Both land on the ordinary success toast.
     */
    public function test_the_shared_address_is_confirmed_only_when_a_new_one_is_saved(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill([
            'notification_email' => 'team@example.org',
            'notification_email_verified_at' => now(),
            'notification_email_settings' => ['new_request' => false],
        ])->save();

        $this->save($owner, $role->fresh(), ['notification_email' => 'team@example.org', 'notification_email_new_sale' => '1'])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error')
            ->assertSessionHas('message', __('messages.updated_schedule'));
        $kept = $role->fresh();
        $this->assertNotNull($kept->notification_email_verified_at);
        $this->assertFalse((new NotificationEmails($kept))->notificationEmailSettings()['new_request'], 'a toggle the save did not post keeps its value, here against its default');
        $this->assertTrue((new NotificationEmails($kept))->notificationEmailSettings()['new_sale']);

        $this->flushSession();
        $this->save($owner, $role->fresh(), ['notification_email' => ''])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error')
            ->assertSessionHas('message', __('messages.updated_schedule'));
        $this->assertNull($role->fresh()->notification_email);
    }

    public function test_the_demo_account_cannot_change_the_glossary(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);
        $role = $this->createRole($demo, 'talent');

        $this->save($demo, $role, ['glossary_submitted' => '1', 'glossary' => [['term' => 'Sneaky', 'translation' => 'Term']]]);

        $this->assertSame(0, DB::table('translation_glossary_entries')->where('role_id', $role->id)->count());
    }

    /**
     * A glossary that cannot be saved takes the whole save with it: the member is told, and has the
     * form back with what was typed. Until 2026-12-30 the rest was saved beside the same message.
     */
    public function test_a_glossary_that_cannot_be_saved_is_reported_and_nothing_else_is_saved(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'translation_glossary_entries')) {
                throw new \RuntimeException('the glossary table is away');
            }
        });

        $this->save($owner, $role, ['name' => 'Renamed Band', 'glossary_submitted' => '1', 'glossary' => [['term' => 'Band', 'translation' => 'Banda']]])
            ->assertRedirect(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertSessionHasErrors(['glossary' => __('messages.an_error_occurred')])
            ->assertSessionHasInput('name', 'Renamed Band')
            ->assertSessionMissing('message');

        $this->assertSame($role->name, DB::table('roles')->where('id', $role->id)->value('name'));
    }

    /**
     * A refused save draws the page again from the post AS SENT, not as ScheduleSaveGuard left it:
     * withInput() reads the app's own request, and the guard's put-backs were made on the form
     * request, whose bags createFrom() copied. So the demo account's typed timezone comes back.
     */
    public function test_a_refused_save_draws_the_page_from_the_post_as_sent(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);
        $role = $this->createRole($demo, 'talent');
        $stored = $role->timezone;
        $this->assertNotSame('Asia/Tokyo', $stored);

        $this->save($demo, $role, ['timezone' => 'Asia/Tokyo', 'import_lists_submitted' => '1', 'import_urls' => ['http://127.0.0.1/feed']])
            ->assertSessionHasErrors('import_urls');

        $this->assertSame('Asia/Tokyo', session()->getOldInput('timezone'));
        $this->assertSame($stored, $role->fresh()->timezone);
    }

    /**
     * The demo account stores no pictures: not a profile image, a header or a background. Until the
     * owner approved the fix (2026-11-30) they were stored: ScheduleSaveGuard took them off the
     * request with `$request->files->remove()`, which validation's allFiles() had already made a
     * no-op, under keys the form does not post for the header and background. (Sponsor logos were
     * never stored for it: the sponsor step asks about demo mode and Pro itself.)
     */
    public function test_the_demo_account_stores_no_pictures(): void
    {
        Storage::fake(config('filesystems.default'));
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);
        $role = $this->createRole($demo, 'talent');

        $this->save($demo, $role, ['background' => 'image'], [
            'profile_image' => UploadedFile::fake()->image('me.png', 400, 400),
            'header_image_url' => UploadedFile::fake()->image('header.png', 1200, 400),
            'background_image_url' => UploadedFile::fake()->image('background.png', 1200, 800),
        ])->assertSessionHasNoErrors();

        $stored = $role->fresh()->getAttributes();
        $this->assertNull($stored['profile_image_url']);
        $this->assertNull($stored['header_image_url']);
        $this->assertNull($stored['background_image_url']);
        $this->assertSame([], Storage::allFiles());
    }

    /** The same pictures from an owner who is not the demo account are stored. */
    public function test_an_owners_pictures_are_stored(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['background' => 'image'], [
            'profile_image' => UploadedFile::fake()->image('me.png', 400, 400),
            'header_image_url' => UploadedFile::fake()->image('header.png', 1200, 400),
            'background_image_url' => UploadedFile::fake()->image('background.png', 1200, 800),
        ])->assertSessionHasNoErrors();

        $stored = $role->fresh()->getAttributes();
        $this->assertNotNull($stored['profile_image_url']);
        $this->assertNotNull($stored['header_image_url']);
        $this->assertNotNull($stored['background_image_url']);
    }

    public function test_a_members_own_notifications_are_saved_on_their_own_row(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->save($admin, $role, ['notification_new_sale' => '0', 'notification_new_request' => '1'])->assertSessionHasNoErrors();

        $mine = json_decode(RoleUser::where('role_id', $role->id)->where('user_id', $admin->id)->value('notification_settings'), true);
        $this->assertSame(['new_sale' => false, 'new_request' => true], $mine);
        $this->assertNotEquals($mine, json_decode((string) RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->value('notification_settings'), true));
    }

    public function test_the_demo_account_cannot_change_the_sponsors(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);
        $role = $this->createRole($demo, 'talent');

        $this->save($demo, $role, ['existing_sponsors' => json_encode([['name' => 'Sneaky Sponsor', 'url' => 'https://example.org', 'logo' => null]])]);

        $this->assertNull($role->fresh()->sponsor_logos);
    }

    public function test_a_new_category_is_audited_under_the_member_who_added_it(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $admin = $this->createOwner();
        $role->users()->attach($admin->id, ['level' => 'admin']);

        $this->save($admin, $role, ['event_categories_submitted' => '1', 'event_categories' => [['id' => '1', 'name' => 'Jazz', 'color' => '']]])->assertSessionHasNoErrors();

        $this->assertSame([$admin->id], AuditLog::where('action', 'category.added')->where('model_id', $role->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }

    /**
     * The custom background: a gradient chosen from the list is kept, the two colours are stored
     * only with the select empty, and the empty select posted alone, with neither colour, stores
     * ", " (the colours it was posted beside were blank).
     */
    public function test_the_custom_background_is_stored_only_beside_an_empty_select(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['background_colors' => '#000000, #ffffff', 'custom_color1' => '#112233', 'custom_color2' => '#445566'])->assertSessionHasNoErrors();
        $this->assertSame('#000000, #ffffff', $role->fresh()->background_colors);

        $this->save($owner, $role->fresh(), ['background_colors' => '', 'custom_color1' => '#112233', 'custom_color2' => '#445566'])->assertSessionHasNoErrors();
        $this->assertSame('#112233, #445566', $role->fresh()->background_colors);

        $other = $this->createRole($owner, 'talent');
        $this->save($owner, $other, ['background_colors' => ''])->assertSessionHasNoErrors();
        $this->assertSame(', ', $other->fresh()->getAttributes()['background_colors']);
    }

    public function test_the_gallery_removes_only_the_photos_the_page_knew_of(): void
    {
        Storage::fake(config('filesystems.default'));
        Queue::fake();
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $photo = function () use ($role, $owner) {
            $filename = 'gallery_'.strtolower(Str::random(32)).'.jpg';
            Storage::put(ImageUtils::storagePathFor($filename), 'bytes');

            return GalleryImage::create(['role_id' => $role->id, 'user_id' => $owner->id, 'filename' => $filename, 'width' => 1200, 'height' => 800]);
        };
        $known = $photo();
        $addedSince = $photo();

        // The page knew of one photo and took it off; the one added from another tab since stays.
        $this->save($owner, $role, ['gallery_images' => '[]', 'gallery_known_ids' => json_encode([UrlUtils::encodeId($known->id)])])->assertSessionHasNoErrors();

        $this->assertSame([$addedSince->id], $role->fresh()->galleryImages->pluck('id')->all());
    }

    public function test_aurora_and_the_next_event_switch_are_left_alone_by_a_save_that_did_not_draw_them(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        Aurora::saveSettings($role, 'custom', '#112233, #445566, #778899', 7, true);
        GuestPageSetting::store($role, ['show_next_event' => false]);

        // The Aurora fields alone, without the row's marker, change nothing; nor does a save with
        // no next-event switch on it.
        $this->save($owner, $role->fresh(), ['aurora_palette' => 'accent', 'aurora_motion' => '0'])->assertSessionHasNoErrors();
        $stored = AuroraSetting::where('role_id', $role->id)->first();
        $this->assertSame('custom', $stored->palette);
        $this->assertTrue((bool) $stored->motion);
        $this->assertFalse((bool) GuestPageSetting::where('role_id', $role->id)->value('show_next_event'));

        $this->save($owner, $role->fresh(), ['aurora_submitted' => '1', 'aurora_palette' => 'accent', 'show_next_event' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('accent', AuroraSetting::where('role_id', $role->id)->value('palette'));
        $this->assertTrue((bool) GuestPageSetting::where('role_id', $role->id)->value('show_next_event'));

        // And a schedule that never chose keeps no row of its own for either.
        $other = $this->createRole($owner, 'talent');
        $this->save($owner, $other, [])->assertSessionHasNoErrors();
        $this->assertSame(0, AuroraSetting::where('role_id', $other->id)->count());
        $this->assertSame(0, GuestPageSetting::where('role_id', $other->id)->count());
        $this->assertNull($other->fresh()->ticketReminderSetting->enabled, 'no reminders switch on the form: not chosen');
    }

    public function test_a_save_that_did_not_draw_the_categories_leaves_them_as_stored(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        // Unsorted, with an entry of the old disabled kind: a save that tidied them would change both.
        $stored = [['id' => 2, 'name' => 'Zumba'], ['id' => 1, 'name' => 'art', 'disabled' => true]];
        DB::table('roles')->where('id', $role->id)->update(['event_categories' => json_encode($stored)]);

        $this->save($owner, $role->fresh(), [])->assertSessionHasNoErrors();

        $this->assertSame($stored, $role->fresh()->event_categories);
    }

    public function test_the_pre_approved_schedules_and_the_import_cities_are_saved_as_posted(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        $this->save($owner, $role, [
            'approved_subdomains_submitted' => '1',
            'approved_subdomains' => [' first-act ', '', 'second-act'],
            'import_lists_submitted' => '1',
            'import_cities' => ['  Tel Aviv ', '', 'HAIFA'],
        ])->assertSessionHasNoErrors();

        $role = $role->fresh();
        $this->assertSame(['first-act', 'second-act'], $role->approved_subdomains);
        $this->assertSame(['tel aviv', 'haifa'], array_values($role->import_config['cities']));
    }

    public function test_on_selfhost_a_new_phone_number_is_taken_as_verified(): void
    {
        config(['app.hosted' => false]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $this->assertNull($role->phone_verified_at, 'sanity check');

        $this->save($owner, $role, ['phone' => '+15551234567'])->assertSessionHasNoErrors();

        $this->assertSame('+15551234567', $role->fresh()->phone);
        $this->assertNotNull($role->fresh()->phone_verified_at);
    }

    /**
     * On hosted, a schedule given the member's own verified number is verified by the save that
     * types it in. Until the owner approved the fix (2026-11-30), Role's updating hook cleared that
     * mark whenever the number changed, so only the next save kept it.
     */
    public function test_on_hosted_the_members_own_verified_number_is_taken_as_verified(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        // By query: User's own hook unverifies a number that changes on the same save.
        DB::table('users')->where('id', $owner->id)->update(['phone' => '+15551234567', 'phone_verified_at' => now()]);
        $this->assertTrue($owner->fresh()->hasVerifiedPhone(), 'sanity check');
        $role = $this->createRole($owner->fresh(), 'talent');

        $this->save($owner->fresh(), $role, ['phone' => '+15551234567'])->assertSessionHasNoErrors();
        $this->assertSame('+15551234567', $role->fresh()->phone);
        $this->assertNotNull($role->fresh()->phone_verified_at, 'the save that types it in');

        $this->save($owner->fresh(), $role->fresh(), ['phone' => '+15551234567'])->assertSessionHasNoErrors();
        $this->assertNotNull($role->fresh()->phone_verified_at, 'and the save after it');

        // Changed again to a number that is not the member's own, it is unverified again.
        $this->save($owner->fresh(), $role->fresh(), ['phone' => '+15550001111'])->assertSessionHasNoErrors();
        $this->assertNull($role->fresh()->phone_verified_at, 'another number is not');

        $other = $this->createRole($owner->fresh(), 'talent');
        $this->save($owner->fresh(), $other, ['phone' => '+15559876543'])->assertSessionHasNoErrors();
        $this->save($owner->fresh(), $other->fresh(), ['phone' => '+15559876543'])->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->phone_verified_at, 'a number that is not the member own is not');
    }

    public function test_mail_settings_keep_what_the_save_did_not_send(): void
    {
        config(['app.hosted' => true]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        (new ScheduleMailServer($role))->setEmailSettings(['host' => '127.0.0.1', 'port' => 1, 'username' => 'box', 'password' => 'old-secret', 'from_address' => 'box@gmail.com', 'from_name' => 'The Box']);
        $role->save();

        $this->save($owner, $role->fresh(), ['email_settings' => ['host' => '127.0.0.1', 'port' => 1, 'username' => 'box', 'password' => 'new-secret']])
            ->assertSessionHasNoErrors();

        $stored = $role->fresh()->getEmailSettings();
        $this->assertSame('new-secret', $stored['password']);
        $this->assertSame('box@gmail.com', $stored['from_address']);
        $this->assertSame('The Box', $stored['from_name']);
    }

    public function test_the_demo_account_cannot_set_the_shared_notification_address(): void
    {
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL, 'email_verified_at' => now()]);
        $role = $this->createRole($demo, 'talent');
        $this->actingAs($demo);
        $this->assertTrue(is_demo_mode(), 'sanity check');

        $this->save($demo, $role, ['notification_email' => 'team@gmail.com']);

        $this->assertNull($role->fresh()->notification_email);
    }

    public function test_the_page_style_and_the_list_picture_size_are_kept_beside_the_schedule(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['page_mode' => 'midnight', 'list_image_size' => 'large'])->assertSessionHasNoErrors();

        $stored = GuestPageSetting::where('role_id', $role->id)->first();
        $this->assertSame('midnight', $stored->page_mode);
        $this->assertSame('large', $stored->list_image_size);
    }

    public function test_a_default_curator_is_one_the_member_saving_can_reach(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $mine = $this->createCurator($owner);
        $strangers = $this->createCurator($this->createOwner());

        $this->save($owner, $role, ['default_curator_ids' => [$mine->id, $strangers->id]])->assertSessionHasNoErrors();

        $this->assertSame([$mine->id], array_map('intval', $role->fresh()->default_curator_ids));
    }

    public function test_a_blank_second_language_is_the_schedules_own(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['language_code' => 'de', 'translation_language_code' => 'en']);

        $this->save($owner, $role, ['language_code' => 'de', 'translation_language_code' => ''])->assertSessionHasNoErrors();

        $this->assertSame('de', $role->fresh()->translation_language_code);
    }

    public function test_the_link_lists_keep_only_links_with_an_address(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $links = json_encode([['name' => 'Kept', 'url' => 'https://example.org/kept'], ['name' => 'Empty', 'url' => '']]);

        $this->save($owner, $role, ['youtube_links' => $links, 'payment_links' => $links])->assertSessionHasNoErrors();

        foreach (['youtube_links', 'payment_links'] as $column) {
            $stored = json_decode($role->fresh()->{$column}, true);
            $this->assertSame(['https://example.org/kept'], array_column($stored, 'url'), $column);
        }
    }

    public function test_a_social_links_scratch_field_never_reaches_the_column(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['social_links' => json_encode([['name' => 'Insta', 'url' => 'https://instagram.com/snap', 'slug' => 'Snap-Gram']])])
            ->assertSessionHasNoErrors();

        $stored = json_decode($role->fresh()->social_links, true);
        $this->assertSame('snap-gram', $stored[0]['slug']);
        $this->assertArrayNotHasKey('slug_input', $stored[0]);
    }

    public function test_a_social_link_with_an_empty_short_name_stores_none(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['social_links' => json_encode([['name' => 'Insta', 'url' => 'https://instagram.com/snap', 'slug' => '']])])
            ->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('slug', json_decode($role->fresh()->social_links, true)[0]);
    }

    public function test_a_curator_adding_a_source_leaves_an_audit_row(): void
    {
        $owner = $this->createOwner();
        $curator = $this->createCurator($owner);
        $source = $this->createRole($this->createOwner(), 'talent');

        $this->save($owner, $curator, ['source_schedules_submitted' => 1, 'source_schedules' => [$source->subdomain]])->assertSessionHasNoErrors();

        $this->assertSame(1, AuditLog::where('action', 'source.added')->where('model_id', $curator->id)->count());
    }

    private function connectGoogle(User $user): User
    {
        $user->forceFill(['google_token' => 'token-'.$user->id, 'google_refresh_token' => 'refresh-'.$user->id, 'google_token_expires_at' => now()->addHour()])->save();

        return $user->fresh();
    }

    public function test_googles_publish_switch_is_saved_and_the_page_says_reading_has_started(): void
    {
        $owner = $this->connectGoogle($this->createOwner());
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'to'])->save();
        $this->mock(GoogleCalendarService::class, fn ($mock) => $mock->shouldIgnoreMissing());

        $this->save($owner, $role->fresh(), [
            'google_integration_submitted' => '1',
            'sync_direction' => 'from',
            'google_calendar_id' => 'cal-owner',
            'google_publish_on_arrival' => '1',
        ])->assertSessionHasNoErrors()->assertSessionHas('calendar_reading_started', CalendarArrival::GOOGLE);

        $this->assertTrue(CalendarArrival::publishes($role->fresh(), CalendarArrival::GOOGLE));
    }

    /**
     * The old webhook is deleted at Google and the schedule forgets it. Until the owner approved the
     * fix (2026-11-30) the schedule kept its id: the three google_webhook_* columns were cleared with
     * update(), and none of them is fillable (GoogleWebhookColumnsTest holds the other writers).
     */
    public function test_a_change_of_googles_direction_takes_the_old_webhook_down(): void
    {
        $owner = $this->connectGoogle($this->createOwner());
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'from', 'google_webhook_id' => 'hook-1', 'google_webhook_resource_id' => 'res-1', 'google_webhook_expires_at' => now()->addDay()])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['google_calendar_id' => 'cal-owner']);
        $this->mock(GoogleCalendarService::class, function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('setAccessToken');
            $mock->shouldReceive('deleteWebhook')->once()->with('hook-1', 'res-1');
            $mock->shouldIgnoreMissing();
        });

        $this->save($owner, $role->fresh(), [
            'google_integration_submitted' => '1',
            'sync_direction' => 'to',
            'google_calendar_id' => 'cal-owner',
        ])->assertSessionHasNoErrors();

        $role = $role->fresh();
        $this->assertNull($role->google_webhook_id);
        $this->assertNull($role->google_webhook_resource_id);
        $this->assertNull($role->google_webhook_expires_at);
    }

    public function test_a_google_sync_already_reading_is_not_told_it_has_started(): void
    {
        $owner = $this->connectGoogle($this->createOwner());
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'from'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['google_calendar_id' => 'cal-owner']);
        $this->mock(GoogleCalendarService::class, fn ($mock) => $mock->shouldIgnoreMissing());

        $this->save($owner, $role->fresh(), [
            'google_integration_submitted' => '1',
            'sync_direction' => 'both',
            'google_calendar_id' => 'cal-owner',
        ])->assertSessionHasNoErrors()->assertSessionMissing('calendar_reading_started');
    }

    private function connectOutlook(User $user): User
    {
        config()->set('services.microsoft', [
            'client_id' => 'test-client-id', 'client_secret' => 'test-secret',
            'redirect' => 'https://app.test/microsoft-calendar/callback', 'tenant' => 'common', 'webhook_secret' => 'test-webhook-secret',
        ]);
        $user->forceFill(['microsoft_token' => 'owner-token', 'microsoft_refresh_token' => 'owner-refresh', 'microsoft_token_expires_at' => now()->addHour()])->save();

        return $user->fresh();
    }

    public function test_outlooks_publish_switch_is_saved_from_its_tab(): void
    {
        $owner = $this->connectOutlook($this->createOwner());
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['microsoft_sync_direction' => 'from'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['microsoft_calendar_id' => 'cal-owner']);
        Http::fake();

        $this->save($owner, $role->fresh(), [
            'microsoft_integration_submitted' => '1',
            'microsoft_sync_direction' => 'from',
            'microsoft_calendar_id' => 'cal-owner',
            'microsoft_publish_on_arrival' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(CalendarArrival::publishes($role->fresh(), CalendarArrival::MICROSOFT));
    }

    public function test_outlooks_calendar_chosen_on_its_tab_is_the_owners(): void
    {
        $owner = $this->connectOutlook($this->createOwner());
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['microsoft_sync_direction' => 'to'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['microsoft_calendar_id' => 'cal-old']);
        Http::fake();

        $this->save($owner, $role->fresh(), [
            'microsoft_integration_submitted' => '1',
            'microsoft_sync_direction' => 'to',
            'microsoft_calendar_id' => 'cal-new',
        ])->assertSessionHasNoErrors();

        $this->assertSame('cal-new', RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->value('microsoft_calendar_id'));
    }

    public function test_a_google_direction_that_is_not_one_is_none(): void
    {
        $owner = $this->connectGoogle($this->createOwner());
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'to'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['google_calendar_id' => 'cal-owner']);
        $this->mock(GoogleCalendarService::class, fn ($mock) => $mock->shouldIgnoreMissing());

        $this->save($owner, $role->fresh(), ['google_integration_submitted' => '1', 'sync_direction' => 'sideways', 'google_calendar_id' => 'cal-owner'])
            ->assertSessionHasNoErrors();

        $this->assertNull($role->fresh()->sync_direction);
    }

    public function test_starting_to_read_from_google_asks_google_for_a_webhook(): void
    {
        $owner = $this->connectGoogle($this->createOwner());
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'to'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['google_calendar_id' => 'cal-owner']);
        $this->mock(GoogleCalendarService::class, function ($mock) {
            $mock->shouldReceive('ensureValidToken')->andReturn(true);
            $mock->shouldReceive('createWebhook')->once()->andReturn(['id' => 'hook-new', 'resourceId' => 'res-new', 'expiration' => now()->addDay()->getTimestampMs()]);
            $mock->shouldIgnoreMissing();
        });

        $this->save($owner, $role->fresh(), ['google_integration_submitted' => '1', 'sync_direction' => 'from', 'google_calendar_id' => 'cal-owner'])
            ->assertSessionHasNoErrors();
    }

    public function test_googles_publish_switch_says_nothing_when_absent_or_left_as_drawn(): void
    {
        $owner = $this->connectGoogle($this->createOwner());
        $role = $this->createRole($owner, 'talent');
        $role->forceFill(['sync_direction' => 'from'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['google_calendar_id' => 'cal-owner']);
        $this->mock(GoogleCalendarService::class, fn ($mock) => $mock->shouldIgnoreMissing());
        $google = ['google_integration_submitted' => '1', 'sync_direction' => 'from', 'google_calendar_id' => 'cal-owner'];

        CalendarArrival::setPublishing($role->fresh(), CalendarArrival::GOOGLE, true);
        // A page from before the switch posts the row and no switch: publishing is not turned off.
        $this->save($owner, $role->fresh(), $google)->assertSessionHasNoErrors();
        $this->assertTrue(CalendarArrival::publishes($role->fresh(), CalendarArrival::GOOGLE));

        CalendarArrival::setPublishing($role->fresh(), CalendarArrival::GOOGLE, false);
        // A tab that drew the switch on and posts it on unchanged gives no word again.
        $this->save($owner, $role->fresh(), $google + ['google_publish_on_arrival' => '1', 'google_publish_rendered' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse(CalendarArrival::publishes($role->fresh(), CalendarArrival::GOOGLE));
    }

    public function test_outlooks_tab_and_publish_switch_say_nothing_when_absent_or_left_as_drawn(): void
    {
        $owner = $this->connectOutlook($this->createOwner());
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['microsoft_sync_direction' => 'from', 'microsoft_create_teams_meetings' => true])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['microsoft_calendar_id' => 'cal-owner']);
        Http::fake();
        $outlook = ['microsoft_integration_submitted' => '1', 'microsoft_sync_direction' => 'from', 'microsoft_calendar_id' => 'cal-owner', 'microsoft_create_teams_meetings' => '1'];

        // A save that did not draw the tab leaves the Teams switch on.
        $this->save($owner, $role->fresh(), [])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $role->fresh()->microsoft_create_teams_meetings);

        CalendarArrival::setPublishing($role->fresh(), CalendarArrival::MICROSOFT, true);
        $this->save($owner, $role->fresh(), $outlook)->assertSessionHasNoErrors();
        $this->assertTrue(CalendarArrival::publishes($role->fresh(), CalendarArrival::MICROSOFT), 'no switch on the page: not turned off');

        CalendarArrival::setPublishing($role->fresh(), CalendarArrival::MICROSOFT, false);
        $this->save($owner, $role->fresh(), $outlook + ['microsoft_publish_on_arrival' => '1', 'microsoft_publish_rendered' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse(CalendarArrival::publishes($role->fresh(), CalendarArrival::MICROSOFT), 'left as drawn: no word given');
    }

    public function test_outlook_starting_to_read_says_so_on_the_schedule_tab(): void
    {
        $owner = $this->connectOutlook($this->createOwner());
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['microsoft_sync_direction' => 'to'])->save();
        RoleUser::where('role_id', $role->id)->where('user_id', $owner->id)->update(['microsoft_calendar_id' => 'cal-owner']);
        Http::fake();

        $this->save($owner, $role->fresh(), [
            'microsoft_integration_submitted' => '1',
            'microsoft_sync_direction' => 'from',
            'microsoft_calendar_id' => 'cal-owner',
        ])->assertSessionHasNoErrors()->assertSessionHas('calendar_reading_started', CalendarArrival::MICROSOFT);
    }

    /** CalDAV starting to read says so only for a schedule that has a CalDAV connection to read from. */
    public function test_caldav_starting_to_read_says_so_only_with_a_connection(): void
    {
        $owner = $this->createOwner();
        $connected = $this->createRole($owner, 'talent');
        $connected->forceFill([
            'caldav_settings' => ['server_url' => 'https://dav.example.org', 'username' => 'me', 'password' => 'p', 'calendar_url' => 'https://dav.example.org/cal'],
        ])->save();
        $unconnected = $this->createRole($owner, 'talent');

        $this->save($owner, $connected->fresh(), ['caldav_sync_direction' => 'from'])
            ->assertSessionHasNoErrors()->assertSessionHas('calendar_reading_started', CalendarArrival::CALDAV);

        $this->flushSession();
        $this->save($owner, $unconnected->fresh(), ['caldav_sync_direction' => 'from'])
            ->assertSessionHasNoErrors()->assertSessionMissing('calendar_reading_started');
    }

    public function test_caldavs_publish_switch_counts_only_beside_its_row(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $role->forceFill([
            'caldav_settings' => ['server_url' => 'https://dav.example.org', 'username' => 'me', 'password' => 'p', 'calendar_url' => 'https://dav.example.org/cal'],
            'caldav_sync_direction' => 'from',
        ])->save();

        $this->save($owner, $role->fresh(), ['caldav_sync_direction' => 'from', 'caldav_publish_on_arrival' => '1'])->assertSessionHasNoErrors();
        $this->assertFalse(CalendarArrival::publishes($role->fresh(), CalendarArrival::CALDAV), 'no row marker: the switch says nothing');

        // Beside its row, a switch left as the page drew it gives no word either.
        $this->save($owner, $role->fresh(), ['caldav_integration_submitted' => '1', 'caldav_sync_direction' => 'from', 'caldav_publish_on_arrival' => '1', 'caldav_publish_rendered' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertFalse(CalendarArrival::publishes($role->fresh(), CalendarArrival::CALDAV), 'left as drawn');

        $this->save($owner, $role->fresh(), ['caldav_integration_submitted' => '1', 'caldav_sync_direction' => 'from', 'caldav_publish_on_arrival' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(CalendarArrival::publishes($role->fresh(), CalendarArrival::CALDAV), 'sanity check: the row and its switch do');
    }

    public function test_outlooks_teams_switch_is_saved_from_its_tab(): void
    {
        $owner = $this->connectOutlook($this->createOwner());
        $role = $this->createRole($owner, 'venue');
        Http::fake();

        $this->save($owner, $role, [
            'microsoft_integration_submitted' => '1',
            'microsoft_sync_direction' => '',
            'microsoft_create_teams_meetings' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue((bool) $role->fresh()->microsoft_create_teams_meetings);
    }
}
