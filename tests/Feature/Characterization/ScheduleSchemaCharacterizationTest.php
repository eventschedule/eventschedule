<?php

namespace Tests\Feature\Characterization;

use App\Models\Event;
use App\Models\GalleryImage;
use App\Models\Role;
use App\View\Schedules\ScheduleSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the parts of Role's schema.org nodes the guest-page suites do not reach, ahead of their
 * move out of the model (REFACTOR_PLAN.md P-B): what a deleted or nameless schedule says, the
 * gallery, the rows the upcoming list skips, and the place, address, geo and description rules.
 */
class ScheduleSchemaCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_deleted_schedule_has_no_canonical_to_link(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'Jane Doe']);
        $this->assertNotNull((new ScheduleSchema($role))->schemaCanonicalUrl());

        $role->forceFill(['is_deleted' => true])->saveQuietly();

        $this->assertNotSame('', $role->getCanonicalUrl());
        $this->assertNull((new ScheduleSchema($role))->schemaCanonicalUrl());
        $this->assertSame(['@type' => 'Person', 'name' => 'Jane Doe'], (new ScheduleSchema($role))->schemaAgent('en'));
    }

    private function blank(Role $role): Role
    {
        DB::table('roles')->where('id', $role->id)->update(['name' => '', 'name_en' => null]);

        return Role::find($role->id);
    }

    public function test_a_nameless_schedule_is_no_agent_and_no_site(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', [
            'name' => 'Jane Doe',
            'language_code' => 'en',
            'custom_domain' => 'https://nameless-node.test',
            'custom_domain_mode' => 'direct',
            'custom_domain_status' => 'active',
        ]);
        $this->assertNotNull((new ScheduleSchema($role))->websiteSchemaNode('en'));

        $role = $this->blank($role);

        $this->assertNull((new ScheduleSchema($role))->schemaAgent('en'));
        $this->assertNull((new ScheduleSchema($role))->websiteSchemaNode('en'));
    }

    public function test_an_agent_takes_the_type_it_is_given(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['name' => 'Jane Doe']);

        $this->assertSame('Organization', (new ScheduleSchema($role))->schemaAgent('en', 'Organization')['@type']);
    }

    public function test_the_gallery_and_the_upcoming_rows_on_the_node(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Blue Room']);
        // The first photo is also the share image; only the gallery list carries the second.
        GalleryImage::create(['role_id' => $role->id, 'user_id' => $role->user_id, 'filename' => 'gallery_blue.jpg', 'width' => 1200, 'height' => 800, 'sort_order' => 1]);
        GalleryImage::create(['role_id' => $role->id, 'user_id' => $role->user_id, 'filename' => 'gallery_two.jpg', 'width' => 1200, 'height' => 800, 'sort_order' => 2]);
        $role = Role::find($role->id);

        $node = (new ScheduleSchema($role))->schemaNode('en', false, collect([['event' => null, 'date' => null], ['date' => '2030-01-01']]));

        $this->assertStringContainsString('gallery_two.jpg', json_encode($node['image'] ?? null));
        $this->assertArrayNotHasKey('event', $node);
    }

    public function test_a_place_with_only_coordinates_is_still_a_place(): void
    {
        $role = $this->blank($this->createRole($this->createOwner(), 'venue', ['name' => 'Blue Room']));
        $role->forceFill(['geo_lat' => 1.5, 'geo_lon' => 2.5])->saveQuietly();

        $place = (new ScheduleSchema(Role::find($role->id)))->schemaPlace('en');

        $this->assertSame(['@type' => 'GeoCoordinates', 'latitude' => 1.5, 'longitude' => 2.5], $place['geo']);
        $this->assertArrayNotHasKey('name', $place);
    }

    public function test_the_address_carries_its_second_line_and_geo_only_real_coordinates(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Blue Room', 'address1' => '12 Market Street', 'address2' => 'Suite 4', 'city' => 'Springfield']);

        $this->assertSame('12 Market Street, Suite 4', (new ScheduleSchema($role))->schemaPlace('en')['address']['streetAddress']);

        foreach ([[1.5, null], [0, 0], [95, 10], [10, 190]] as [$lat, $lon]) {
            $role->forceFill(['geo_lat' => $lat, 'geo_lon' => $lon])->saveQuietly();
            $this->assertArrayNotHasKey('geo', (new ScheduleSchema(Role::find($role->id)))->schemaPlace('en'), json_encode([$lat, $lon]));
        }
    }

    public function test_the_short_description_stands_in_for_the_long_one(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Blue Room', 'short_description' => 'Jazz nights']);

        $this->assertSame('Jazz nights', (new ScheduleSchema($role))->schemaNode('en', false, collect())['description']);
    }

    public function test_a_long_description_is_cut_and_the_social_links_are_trimmed_and_unique(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', [
            'name' => 'Blue Room',
            'description' => str_repeat('Jazz every night. ', 400),
            'social_links' => json_encode([['url' => ' https://social.test/blue '], ['url' => 'https://social.test/blue']]),
        ]);

        $node = (new ScheduleSchema($role))->schemaNode('en', false, collect());

        $this->assertLessThanOrEqual(Event::SCHEMA_DESCRIPTION_MAX, mb_strlen($node['description']));
        $this->assertSame(['https://social.test/blue'], $node['sameAs']);
    }
}
