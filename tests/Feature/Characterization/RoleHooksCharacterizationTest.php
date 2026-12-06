<?php

namespace Tests\Feature\Characterization;

use App\Http\Controllers\MarketingController;
use App\Jobs\GenerateRoleImageVariants;
use App\Jobs\RegenerateRoleTranslations;
use App\Models\BoostCampaign;
use App\Models\GalleryImage;
use App\Models\Role;
use App\Models\Setting;
use App\Services\Media\ImageUtils;
use App\Services\Schedules\ScheduleAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what Role's model hooks do, one behaviour at a time, ahead of P16 (REFACTOR_PLAN.md rule
 * 5(f)), which moves Role::boot()'s closures into RoleObserver. Each test names the hook it holds;
 * the planted breaks the other suites did not catch are what these were written for.
 */
class RoleHooksCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function venue(array $attrs = []): Role
    {
        return $this->createRole($this->createOwner(), 'venue', $attrs);
    }

    // saving: contact fields, website, agenda prompt

    public function test_saving_normalises_the_phone_and_the_country(): void
    {
        $role = $this->venue(['phone' => '+1 (202) 555-0123', 'country_code' => 'USA']);

        $this->assertSame('+12025550123', $role->phone);
        $this->assertSame('us', $role->country_code);
    }

    public function test_an_edited_website_and_agenda_prompt_are_cleaned_on_an_update(): void
    {
        $role = $this->venue();

        $role->website = 'https://example.org/'.str_repeat('a', 300);
        $role->agenda_ai_prompt = "first\r\nsecond".str_repeat('b', 600);
        $role->save();

        $fresh = $role->fresh();
        $this->assertSame(255, mb_strlen($fresh->website));
        $this->assertSame(500, mb_strlen($fresh->agenda_ai_prompt));
        $this->assertStringStartsWith("first\nsecond", $fresh->agenda_ai_prompt);
    }

    public function test_an_untouched_website_and_agenda_prompt_are_left_as_stored(): void
    {
        $role = $this->venue();
        DB::table('roles')->where('id', $role->id)->update(['website' => 'blueroom.test/?a=1 ', 'agenda_ai_prompt' => "one\r\ntwo"]);

        $role = Role::find($role->id);
        $role->short_description = 'Something else';
        $role->save();

        $raw = DB::table('roles')->where('id', $role->id)->first();
        $this->assertSame('blueroom.test/?a=1 ', $raw->website);
        $this->assertSame("one\r\ntwo", $raw->agenda_ai_prompt);
    }

    // saving: the name

    public function test_a_name_cleared_on_an_update_is_taken_from_the_address(): void
    {
        $role = $this->venue(['name' => 'The Hall', 'address1' => '12 Market Street', 'city' => 'Springfield']);

        $role->name = '';
        $role->save();

        $this->assertSame('12 Market Street', $role->fresh()->name);
    }

    public function test_a_venue_that_is_only_an_address_follows_its_address(): void
    {
        $role = $this->venue(['name' => '', 'address1' => '12 Market Street', 'city' => 'Springfield']);
        $this->assertSame('12 Market Street', $role->name);

        $role->address1 = '40 Mill Road';
        $role->save();

        $this->assertSame('40 Mill Road', $role->fresh()->name);
    }

    public function test_a_venue_given_a_name_and_a_new_address_together_keeps_the_name(): void
    {
        $role = $this->venue(['name' => '', 'address1' => '12 Market Street', 'city' => 'Springfield']);

        $role->name = 'The Hall';
        $role->address1 = '40 Mill Road';
        $role->save();

        $this->assertSame('The Hall', $role->fresh()->name);
    }

    public function test_only_a_venue_follows_its_address(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => '', 'address1' => '12 Market Street', 'city' => 'Springfield']);

        $role->address1 = '40 Mill Road';
        $role->save();

        $this->assertSame('12 Market Street', $role->fresh()->name);
    }

    public function test_a_nameless_row_of_another_type_is_not_named_when_its_address_moves(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'Jane Doe', 'address1' => '12 Market Street', 'city' => 'Springfield']);
        DB::table('roles')->where('id', $role->id)->update(['name' => '']);

        $role = Role::find($role->id);
        $role->address1 = '40 Mill Road';
        $role->save();

        $this->assertSame('', DB::table('roles')->where('id', $role->id)->value('name'));
    }

    public function test_a_venue_with_a_name_of_its_own_keeps_it_when_the_address_moves(): void
    {
        $role = $this->venue(['name' => 'The Hall', 'address1' => '12 Market Street', 'city' => 'Springfield']);

        $role->address1 = '40 Mill Road';
        $role->save();

        $this->assertSame('The Hall', $role->fresh()->name);
    }

    public function test_a_narrowed_select_never_renames_a_venue(): void
    {
        $role = $this->venue(['name' => 'The Hall', 'address1' => '12 Market Street', 'city' => 'Springfield']);

        $narrow = Role::select(['id', 'type', 'address1', 'city', 'updated_at'])->find($role->id);
        $narrow->address1 = '40 Mill Road';
        $narrow->save();

        $this->assertSame('The Hall', $role->fresh()->name);
    }

    // saving: the match columns, the rendered HTML, the style columns

    public function test_every_match_column_follows_its_source_and_an_empty_one_is_null(): void
    {
        $role = $this->venue(['name' => 'The Hall', 'name_en' => 'The Hall EN', 'city' => 'Springfield', 'address1' => '12 Market Street', 'address1_en' => '12 Market St EN']);

        foreach (['name', 'name_en', 'city', 'address1', 'address1_en'] as $source) {
            $this->assertNotNull($role->{$source.'_normalized'}, $source);
        }

        $role = Role::find($role->id);
        $role->forceFill(['name_en' => 'Other Hall', 'address1_en' => '9 Other Street', 'city' => '***'])->save();
        $fresh = $role->fresh();

        $this->assertStringContainsString('other', $fresh->name_en_normalized);
        $this->assertStringContainsString('other', $fresh->address1_en_normalized);
        $this->assertNull($fresh->city_normalized);
    }

    public function test_every_markdown_source_is_rendered(): void
    {
        $role = $this->venue([
            'description_en' => 'Desc **en**',
            'banner_message' => 'Banner **here**',
            'banner_message_en' => 'Banner **en**',
        ]);

        $this->assertStringContainsString('<strong>en</strong>', $role->description_html_en);
        $this->assertStringContainsString('<strong>here</strong>', $role->banner_message_html);
        $this->assertStringContainsString('<strong>en</strong>', $role->banner_message_html_en);
    }

    public function test_style_columns_are_sanitised(): void
    {
        $role = $this->venue(['custom_css' => 'body { color: red; } @import url(x.css);', 'accent_color' => '#ffffff']);
        DB::table('roles')->where('id', $role->id)->update(['sponsor_background_color' => '']);

        $role = Role::find($role->id);
        $role->short_description = 'Touch';
        $role->save();

        $raw = DB::table('roles')->where('id', $role->id)->first();
        $this->assertStringNotContainsString('@import', $raw->custom_css);
        $this->assertSame('#000000', $raw->accent_color);
        $this->assertNull($raw->sponsor_background_color);
    }

    // saving: the geocode columns

    public function test_an_address_removed_clears_every_geocode_column_and_the_map_images(): void
    {
        $role = $this->venue(['address1' => '12 Market Street', 'city' => 'Springfield']);
        DB::table('roles')->where('id', $role->id)->update([
            'geo_address' => '12 Market Street, Springfield', 'geo_lat' => 1.5, 'geo_lon' => 2.5,
            'formatted_address' => '12 Market St', 'google_place_id' => 'place-1',
        ]);
        @mkdir(storage_path('app/map_cache'), 0777, true);
        $file = storage_path('app/map_cache/'.$role->id.'_test.png');
        file_put_contents($file, 'x');

        $role = Role::find($role->id);
        $role->forceFill(['address1' => null, 'address2' => null, 'city' => null, 'state' => null, 'postal_code' => null, 'country_code' => null])->save();

        $raw = DB::table('roles')->where('id', $role->id)->first();
        $this->assertNull($raw->geo_address);
        $this->assertNull($raw->geo_lat);
        $this->assertNull($raw->geo_lon);
        $this->assertNull($raw->formatted_address);
        $this->assertNull($raw->google_place_id);
        $this->assertFileDoesNotExist($file);
    }

    private function fakeGoogle(float ...$lats): void
    {
        $sequence = Http::sequence();
        foreach ($lats as $lat) {
            $sequence->push(['status' => 'OK', 'results' => [[
                'formatted_address' => '12 Market St, Springfield',
                'place_id' => 'ChIJ-fixture',
                'geometry' => ['location' => ['lat' => $lat, 'lng' => -89.6501]],
            ]]]);
        }
        Http::fake(['maps.googleapis.com/*' => $sequence]);
    }

    public function test_new_coordinates_forget_the_map_images(): void
    {
        config(['services.google.backend' => 'test-key']);
        Cache::flush();
        $this->fakeGoogle(39.7817, 40.1234);
        $role = $this->venue(['address1' => '12 Market Street', 'city' => 'Springfield']);
        $this->assertEqualsWithDelta(39.7817, (float) $role->geo_lat, 0.00001);
        @mkdir(storage_path('app/map_cache'), 0777, true);
        $file = storage_path('app/map_cache/'.$role->id.'_moved.png');
        file_put_contents($file, 'x');

        $role = Role::find($role->id);
        $role->address1 = '40 Mill Road';
        $role->save();

        $this->assertEqualsWithDelta(40.1234, (float) $role->fresh()->geo_lat, 0.00001);
        $this->assertFileDoesNotExist($file);
    }

    public function test_a_resolved_address_is_not_asked_again_even_with_nothing_cached(): void
    {
        config(['services.google.backend' => 'test-key']);
        Cache::flush();
        // A second answer is there to be asked for: an exhausted sequence records no request.
        $this->fakeGoogle(39.7817, 39.7817);
        $role = $this->venue(['address1' => '12 Market Street', 'city' => 'Springfield']);
        $this->assertCount(1, Http::recorded());

        Cache::flush();
        Cache::store('array')->flush();
        $role = Role::find($role->id);
        $role->short_description = 'Touch';
        $role->save();

        $this->assertCount(1, Http::recorded());
    }

    public function test_an_address_too_long_for_its_column_is_stored_as_a_watermark(): void
    {
        config(['services.google.backend' => 'test-key']);
        Cache::flush();
        $this->fakeGoogle(39.7817);
        $role = $this->venue(['address1' => str_repeat('Long Street ', 20), 'address2' => 'Building 7', 'city' => 'Springfield']);

        $address = (new ScheduleAddress($role))->fullAddressRaw();
        $this->assertGreaterThan(255, mb_strlen($address));
        $this->assertSame(mb_substr($address, 0, 214).'#'.sha1($address), $role->geo_address);
    }

    public function test_geocoding_a_new_schedule_touches_no_other_map_image(): void
    {
        config(['services.google.backend' => 'test-key']);
        Cache::flush();
        $this->fakeGoogle(39.7817);
        @mkdir(storage_path('app/map_cache'), 0777, true);
        $stray = storage_path('app/map_cache/_stray.png');
        file_put_contents($stray, 'x');

        $this->venue(['address1' => '12 Market Street', 'city' => 'Springfield']);

        $this->assertFileExists($stray);
        @unlink($stray);
    }

    // deleting

    public function test_deleting_purges_the_gallery_files_of_the_schedule_and_its_events(): void
    {
        Storage::fake(config('filesystems.default'));
        $role = $this->venue();
        $event = $this->createEvent($role);
        $event->forceFill(['creator_role_id' => $role->id])->saveQuietly();

        $files = [];
        // The event's picture filed under another schedule: only the events arm reaches it.
        $other = $this->venue();
        foreach ([['role_id' => $role->id], ['role_id' => $other->id, 'event_id' => $event->id]] as $owner) {
            $filename = 'gallery_'.strtolower(Str::random(32)).'.jpg';
            Storage::put(ImageUtils::storagePathFor($filename), 'bytes');
            GalleryImage::create($owner + ['user_id' => $role->user_id, 'filename' => $filename, 'width' => 10, 'height' => 10]);
            $files[] = ImageUtils::storagePathFor($filename);
        }

        $role->delete();

        foreach ($files as $file) {
            Storage::assertMissing($file);
        }
    }

    public function test_deleting_cancels_an_open_boost_deletes_it_at_meta_and_refunds_a_charged_one(): void
    {
        config(['services.meta.access_token' => 'test-token']);
        Http::fake();
        $role = $this->venue();
        $event = $this->createEvent($role);
        $campaign = BoostCampaign::create([
            'name' => 'Open Boost',
            'event_id' => $event->id,
            'role_id' => $role->id,
            'user_id' => $role->user_id,
            'status' => 'active',
            'user_budget' => 20,
        ]);
        $campaign->forceFill(['meta_campaign_id' => '987654321', 'billing_status' => 'charged', 'total_charged' => 20])->save();

        $role->delete();

        $fresh = BoostCampaign::find($campaign->id);
        $this->assertSame('cancelled', $fresh->status);
        $this->assertSame('DELETED', $fresh->meta_status);
        $this->assertSame('refunded', $fresh->billing_status);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && str_contains($request->url(), '987654321'));
    }

    public function test_deleting_leaves_a_settled_boost_alone(): void
    {
        $role = $this->venue();
        $event = $this->createEvent($role);
        $campaign = BoostCampaign::create([
            'name' => 'Settled Boost',
            'event_id' => $event->id,
            'role_id' => $role->id,
            'user_id' => $role->user_id,
            'status' => 'rejected',
            'user_budget' => 20,
        ]);

        $role->delete();

        $this->assertSame('rejected', BoostCampaign::whereKey($campaign->id)->value('status'));
    }

    // updating

    public function test_a_blank_email_on_hosted_is_saved_without_a_verification_mail(): void
    {
        Notification::fake();
        config(['app.hosted' => true]);
        $role = $this->venue();

        $role->email = null;
        $role->save();

        $this->assertNull($role->fresh()->email);
        $this->assertNull($role->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_off_hosted_an_email_change_keeps_its_verification_and_sends_nothing(): void
    {
        Notification::fake();
        config(['app.hosted' => false]);
        $role = $this->venue();

        $role->email = 'changed@gmail.com';
        $role->save();

        $this->assertNotNull($role->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_the_phone_verification_follows_the_number(): void
    {
        config(['app.hosted' => true]);
        $role = $this->venue(['phone' => '+12025550123']);
        $role->forceFill(['phone_verified_at' => now()])->saveQuietly();

        $role = Role::find($role->id);
        $role->phone = '+12025550199';
        $role->save();
        $this->assertNull($role->fresh()->phone_verified_at, 'a new number is unverified on hosted');

        $role = Role::find($role->id);
        $role->phone = '+12025550100';
        $role->phone_verified_at = now();
        $role->save();
        $this->assertNotNull($role->fresh()->phone_verified_at, 'unless the same save verified it');

        config(['app.hosted' => false]);
        $role = Role::find($role->id);
        $role->phone = '+12025550111';
        $role->save();
        $this->assertNotNull($role->fresh()->phone_verified_at, 'off hosted a new number keeps its mark');

        $role = Role::find($role->id);
        $role->phone = null;
        $role->save();
        $this->assertNull($role->fresh()->phone_verified_at, 'a removed number is never verified');
    }

    public function test_each_changed_source_drops_its_translation_and_resets_the_attempts(): void
    {
        $sources = [
            'short_description' => ['short_description_en'],
            'description' => ['description_en', 'description_html_en'],
            'address1' => ['address1_en'],
            'address2' => ['address2_en'],
            'city' => ['city_en'],
            'state' => ['state_en'],
            'request_terms' => ['request_terms_en'],
            'banner_message' => ['banner_message_en', 'banner_message_html_en'],
        ];

        foreach ($sources as $source => $translations) {
            $role = $this->venue(['name' => 'The Hall']);
            $role->forceFill(array_fill_keys($translations, 'kept') + ['translation_attempts' => 3])->saveQuietly();

            $role = Role::find($role->id);
            $role->{$source} = 'Changed '.$source;
            $role->save();

            $fresh = $role->fresh();
            foreach ($translations as $translation) {
                $this->assertNull($fresh->{$translation}, $source.' -> '.$translation);
            }
            $this->assertSame(0, (int) $fresh->translation_attempts, $source);
        }
    }

    public function test_a_translation_saved_with_its_source_is_kept(): void
    {
        $role = $this->venue(['name' => 'The Hall']);

        $role = Role::find($role->id);
        $role->name = 'The New Hall';
        $role->name_en = 'The New Hall EN';
        $role->save();

        $this->assertSame('The New Hall EN', $role->fresh()->name_en);
    }

    // saving: the federation switch off the nexus

    public function test_off_the_nexus_the_switch_is_refused_only_while_the_install_is_off_the_network(): void
    {
        config(['app.is_nexus' => false]);
        Setting::set('federation_enabled', '0');
        $role = $this->venue();

        $role->federation_enabled = true;
        $role->save();
        $this->assertFalse((bool) $role->fresh()->federation_enabled);

        Setting::set('federation_enabled', '1');
        $role = Role::find($role->id);
        $role->federation_enabled = true;
        $role->save();
        $this->assertTrue((bool) $role->fresh()->federation_enabled);
    }

    // created / updated

    public function test_a_new_image_queues_its_variants_except_a_demo_or_a_remote_one(): void
    {
        $owner = $this->createOwner();
        $this->createRole($owner, 'venue', ['profile_image_url' => 'profile_new.png']);
        Queue::assertPushed(GenerateRoleImageVariants::class, 1);

        $this->createRole($owner, 'venue', ['profile_image_url' => 'demo_profile.png']);
        $this->createRole($owner, 'venue', ['profile_image_url' => 'https://cdn.test/profile.png']);
        Queue::assertPushed(GenerateRoleImageVariants::class, 1);

        $role = $this->venue();
        $role->header_image_url = 'header_new.png';
        $role->save();
        Queue::assertPushed(GenerateRoleImageVariants::class, 2);
    }

    public function test_a_new_photo_forgets_the_wall_and_a_new_target_language_regenerates(): void
    {
        $role = $this->venue();
        Cache::put(MarketingController::wallCacheKey(), 'wall');

        $role->profile_image_url = 'profile_new.png';
        $role->save();
        $this->assertFalse(Cache::has(MarketingController::wallCacheKey()));

        $role->translation_language_code = 'fr';
        $role->save();
        Queue::assertPushed(RegenerateRoleTranslations::class);
    }

    public function test_a_federation_field_change_requeues_the_events_unless_the_schedule_is_deleted(): void
    {
        $role = $this->venue(['name' => 'The Hall']);
        $event = $this->createEvent($role);
        DB::table('events')->where('id', $event->id)->update(['federated_at' => now(), 'federated_skipped_at' => now()]);

        $role = Role::find($role->id);
        $role->name = 'The New Hall';
        $role->save();
        $row = DB::table('events')->where('id', $event->id)->first();
        $this->assertNull($row->federated_at);
        $this->assertNull($row->federated_skipped_at);

        DB::table('events')->where('id', $event->id)->update(['federated_at' => null, 'federated_skipped_at' => now()]);
        $role = Role::find($role->id);
        $role->name = 'The Newer Hall';
        $role->save();
        $this->assertNull(DB::table('events')->where('id', $event->id)->value('federated_skipped_at'));

        DB::table('events')->where('id', $event->id)->update(['federated_at' => now()]);
        $role = Role::find($role->id);
        $role->forceFill(['is_deleted' => true, 'name' => 'Gone Hall'])->save();
        $this->assertNotNull(DB::table('events')->where('id', $event->id)->value('federated_at'));
    }
}
