<?php

namespace Tests\Feature\Characterization;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\DigitalOceanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The sections of RoleController::update() that S2.3 turns into methods of their own, pinned
 * before they move (docs/REFACTOR_PLAN.md).
 *
 * Planted one at a time, 19 of 33 breaks in those sections passed every schedule-save test there
 * was. No test posted event_categories at all, so the whole of its tidying and its rename of the
 * events filed under a category went unseen; nor did one ask that a new custom field not take an
 * index another holds, a label key to be one the schedule has, a header or background image to be stored or
 * refused, the sponsor limit, or the DigitalOcean side of a custom domain. Each test reads back
 * what a save left behind.
 *
 * One finding is pinned as it is (R4): a rename that moves events flashes "N events updated",
 * and the redirect at the end of update() writes "Schedule updated" over it, so the owner never
 * reads it.
 *
 * Five of the 33 still pass when broken, each explained: a colour that is not #rrggbb is refused by
 * the form request first; a second pass repairs a custom field index that collides; fill() already
 * sets a background picked from the list; the rename message is the finding above; and the warning
 * for a failed AI translation of a field name needs the translation service to fail.
 */
class RoleUpdateSectionsCharacterizationTest extends TestCase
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

    /** A colour that is not #rrggbb, and a blank name, are refused by the form request before this runs. */
    public function test_event_categories_are_tidied_sorted_and_checked(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['event_categories_submitted' => '1', 'event_categories' => [
            ['id' => '1', 'name' => 'Zumba', 'color' => '#FF0000'],
            ['id' => '2', 'name' => 'art', 'color' => ''],
            ['id' => '3', 'name' => 'Old', 'disabled' => '1'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame([
            ['id' => 2, 'name' => 'art'],
            ['id' => 1, 'name' => 'Zumba', 'color' => '#FF0000'],
        ], $role->fresh()->event_categories);
    }

    public function test_a_new_category_never_takes_an_id_an_event_still_carries(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['event_categories' => [['id' => 101, 'name' => 'Kept']]]);
        $this->createEvent($role, ['creator_role_id' => $role->id, 'category_id' => 150, 'category_name' => 'Gone']);

        $this->save($owner, $role, ['event_categories_submitted' => '1', 'event_categories' => [
            ['id' => '101', 'name' => 'Kept'],
            ['id' => '150', 'name' => 'Brand new'],
        ]])->assertSessionHasNoErrors();

        $ids = array_column($role->fresh()->event_categories, 'id', 'name');
        $this->assertSame(101, $ids['Kept']);
        $this->assertSame(151, $ids['Brand new']);
    }

    public function test_a_default_category_that_is_gone_is_cleared_with_a_warning(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['event_categories' => [['id' => 2, 'name' => 'Jazz']], 'default_category_id' => 2]);

        $this->save($owner, $role, ['event_categories_submitted' => '1', 'event_categories' => [['id' => '1', 'name' => 'Rock']]])
            ->assertSessionHas('warning', __('messages.default_category_disabled_warning'));

        $this->assertNull($role->fresh()->default_category_id);
    }

    public function test_a_renamed_category_renames_its_events_and_every_change_is_audited(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['event_categories' => [['id' => 1, 'name' => 'Rock'], ['id' => 2, 'name' => 'Folk']]]);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'category_id' => 1, 'category_name' => 'Rock']);

        $response = $this->save($owner, $role, ['event_categories_submitted' => '1', 'event_categories' => [
            ['id' => '1', 'name' => 'Rock and roll'],
            ['id' => '3', 'name' => 'Blues'],
        ]]);

        $this->assertSame('Rock and roll', $event->fresh()->category_name);
        $audited = fn (string $action) => AuditLog::where('action', $action)->where('model_id', $role->id)->exists();
        $this->assertTrue($audited('category.renamed'));
        $this->assertTrue($audited('category.added'));
        $this->assertTrue($audited('category.removed'));
        // Both facts in the one message (fixed 2026-11-30, on the owner's approval): until then
        // "1 event updated" was flashed and then overwritten by the save's own message.
        $response->assertSessionHas('message', __('messages.updated_schedule_with_renamed_events', ['count' => 1]));
    }

    /**
     * The index is where an event keeps its answer (custom_value_1 and on). By the time this runs the
     * fill has put the posted list on the model, so the index a field keeps is the one its row posts,
     * and a new field is given the first index no other field holds.
     */
    public function test_a_new_custom_field_never_takes_an_index_another_field_holds(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['event_custom_fields' => ['field_a' => ['name' => 'Size', 'type' => 'string', 'index' => 1]]]);

        $this->save($owner, $role, [
            'event_custom_fields_submitted' => '1',
            'event_custom_fields' => [
                'field_a' => ['name' => 'Size', 'type' => 'string', 'index' => '1'],
                'field_b' => ['name' => 'Colour', 'type' => 'string'],
            ],
        ])->assertSessionHasNoErrors();

        $fields = $role->fresh()->event_custom_fields;
        $this->assertSame(1, (int) $fields['field_a']['index']);
        $this->assertSame(2, (int) $fields['field_b']['index']);
    }

    /**
     * Two fields posted with one index (a stale page, or rows copied by hand): the later one is moved
     * to the first index no field holds, and a field after it that the move lands on moves on too.
     */
    public function test_an_index_posted_twice_is_given_to_the_first_field_only(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, [
            'event_custom_fields_submitted' => '1',
            'event_custom_fields' => [
                'field_a' => ['name' => 'Size', 'type' => 'string', 'index' => '1'],
                'field_b' => ['name' => 'Colour', 'type' => 'string', 'index' => '1'],
                'field_c' => ['name' => 'Shape', 'type' => 'string', 'index' => '2'],
            ],
        ])->assertSessionHasNoErrors();

        $fields = $role->fresh()->event_custom_fields;
        $this->assertSame([1, 2, 3], [(int) $fields['field_a']['index'], (int) $fields['field_b']['index'], (int) $fields['field_c']['index']]);
    }

    public function test_only_a_label_the_schedule_has_is_kept(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, [
            'custom_labels_submitted' => '1',
            'custom_labels' => ['our_sponsors' => ['value' => 'Friends'], 'not_a_label' => ['value' => 'Anything']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['our_sponsors'], array_keys((array) $role->fresh()->custom_labels));
    }

    public function test_a_header_image_is_stored_and_one_of_another_type_is_refused_after_the_settings_are_saved(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, [], ['header_image_url' => UploadedFile::fake()->image('header.png', 1200, 400)])->assertSessionHasNoErrors();
        $stored = $role->fresh()->getAttributes()['header_image_url'];
        $this->assertStringStartsWith('header_', (string) $stored);

        $this->save($owner, $role->fresh(), ['name' => 'Renamed before the image'], ['header_image_url' => UploadedFile::fake()->image('header.bmp', 1200, 400)])
            ->assertSessionHasErrors(['header_image_url']);

        $role->refresh();
        $this->assertSame('Renamed before the image', $role->name, 'the settings were saved before the image was refused');
        $this->assertSame($stored, $role->getAttributes()['header_image_url']);
    }

    public function test_a_background_image_is_taken_from_the_list_or_from_an_upload(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['background' => 'image', 'background_image' => 'balloons'])->assertSessionHasNoErrors();
        $this->assertSame('balloons', $role->fresh()->background_image);

        $this->save($owner, $role->fresh(), ['background' => 'image'], ['background_image_url' => UploadedFile::fake()->image('wall.jpg', 1600, 900)])
            ->assertSessionHasNoErrors();
        $this->assertStringStartsWith('background_', (string) $role->fresh()->getAttributes()['background_image_url']);
    }

    public function test_no_sponsor_logo_is_stored_past_the_limit(): void
    {
        Storage::fake(config('filesystems.default'));
        config(['app.max_sponsors' => 1]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $filesBefore = count(Storage::allFiles());

        $this->save($owner, $role, [
            'existing_sponsors' => json_encode([['name' => 'Already here', 'url' => null, 'tier' => '']]),
            'new_sponsor_names' => ['One too many'],
        ], ['new_sponsor_logos' => [UploadedFile::fake()->image('logo.png', 200, 100)]])->assertSessionHasNoErrors();

        $this->assertSame(['Already here'], array_column(json_decode($role->fresh()->getAttributes()['sponsor_logos'], true), 'name'));
        $this->assertSame($filesBefore, count(Storage::allFiles()), 'a logo past the limit is not written to disk either');
    }

    private function fakeDigitalOcean(array $alsoRegistered = []): void
    {
        config(['services.digitalocean.api_token' => 'test-token', 'services.digitalocean.app_id' => 'app-123']);
        $domains = [['domain' => 'eventschedule.com', 'type' => 'PRIMARY', 'zone' => ''], ...array_map(fn ($host) => ['domain' => $host, 'type' => 'ALIAS'], $alsoRegistered)];
        Http::fake(['api.digitalocean.com/v2/apps/*' => function ($request) use (&$domains) {
            if ($request->method() === 'PUT') {
                $domains = $request->data()['spec']['domains'] ?? [];

                return Http::response(['app' => ['spec' => ['domains' => $domains]]], 200);
            }

            return Http::response(['app' => ['spec' => ['name' => 'eventschedule', 'domains' => $domains], 'domains' => []]], 200);
        }]);
    }

    public function test_a_direct_custom_domain_is_added_to_the_app_and_marked_pending(): void
    {
        $this->fakeDigitalOcean();
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct'])->assertSessionHasNoErrors();

        $this->assertSame('pending', $role->fresh()->custom_domain_status);
        $put = Http::recorded(fn ($request) => $request->method() === 'PUT')->last();
        $this->assertContains('tickets.myvenue.org', array_column($put[0]->data()['spec']['domains'], 'domain'));
    }

    public function test_leaving_direct_mode_takes_the_domain_out_and_clears_its_state(): void
    {
        $this->fakeDigitalOcean();
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct']);
        $role->forceFill(['custom_domain_status' => 'active', 'custom_domain_error' => 'old'])->saveQuietly();

        $this->save($owner, $role->fresh(), ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'redirect'])->assertSessionHasNoErrors();

        $role->refresh();
        $this->assertNull($role->custom_domain_status);
        $this->assertNull($role->custom_domain_error);
    }

    public function test_a_new_direct_domain_replaces_the_old_one_in_one_write(): void
    {
        $this->fakeDigitalOcean(['tickets.myvenue.org']);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct']);
        $role->forceFill(['custom_domain_status' => 'active'])->saveQuietly();
        $this->assertSame('tickets.myvenue.org', $role->fresh()->custom_domain_host);

        $this->save($owner, $role->fresh(), ['custom_domain' => 'https://shows.myvenue.org', 'custom_domain_mode' => 'direct'])->assertSessionHasNoErrors();

        $this->assertCount(1, Http::recorded(fn ($request) => $request->method() === 'PUT'), 'one spec write for both sides');

        $domains = array_column(Http::recorded(fn ($request) => $request->method() === 'PUT')->last()[0]->data()['spec']['domains'], 'domain');
        $this->assertContains('shows.myvenue.org', $domains);
        $this->assertNotContains('tickets.myvenue.org', $domains);
        $this->assertSame('pending', $role->fresh()->custom_domain_status);
    }

    public function test_a_direct_domain_that_failed_is_tried_again_by_the_next_save(): void
    {
        $this->fakeDigitalOcean();
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct']);
        $role->forceFill(['custom_domain_status' => 'failed', 'custom_domain_error' => 'earlier'])->saveQuietly();

        $this->save($owner, $role->fresh(), ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct'])->assertSessionHasNoErrors();

        $this->assertSame('pending', $role->fresh()->custom_domain_status);
        $this->assertNull($role->fresh()->custom_domain_error);
    }

    public function test_a_direct_domain_the_platform_refuses_is_marked_failed(): void
    {
        config(['services.digitalocean.api_token' => 'test-token', 'services.digitalocean.app_id' => 'app-123']);
        Http::fake(['api.digitalocean.com/v2/apps/*' => function ($request) {
            if ($request->method() === 'PUT') {
                return Http::response(['message' => 'domain is not valid'], 422);
            }

            return Http::response(['app' => ['spec' => ['name' => 'eventschedule', 'domains' => [['domain' => 'eventschedule.com', 'type' => 'PRIMARY', 'zone' => '']]], 'domains' => []]], 200);
        }]);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct'])->assertSessionHasNoErrors();

        $this->assertSame('failed', $role->fresh()->custom_domain_status);
        $this->assertNotNull($role->fresh()->custom_domain_error);
    }

    public function test_a_direct_domain_whose_provisioning_throws_is_marked_failed(): void
    {
        config(['services.digitalocean.api_token' => 'test-token', 'services.digitalocean.app_id' => 'app-123']);
        $this->mock(DigitalOceanService::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(true);
            $mock->shouldReceive('syncDomains')->andThrow(new \RuntimeException('the platform is away'));
            $mock->shouldIgnoreMissing();
        });
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['custom_domain' => 'https://tickets.myvenue.org', 'custom_domain_mode' => 'direct'])->assertSessionHasNoErrors();

        $this->assertSame('failed', $role->fresh()->custom_domain_status);
        $this->assertSame('the platform is away', $role->fresh()->custom_domain_error);
    }
}
