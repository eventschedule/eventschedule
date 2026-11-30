<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins Role::toApiData() (the API's schedule resource and the webhooks' payload) and
 * Role::toData() (the schedule as the event form's pickers carry it) key by key, ahead of their
 * move out of the model (REFACTOR_PLAN.md P-B).
 */
class ScheduleApiDataCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function schedule(array $attrs = []): Role
    {
        $owner = $this->createOwner();

        return $this->createRole($owner, 'venue', array_merge([
            'name' => 'Blue Room',
            'email' => 'desk@gmail.com',
            'phone' => '+12025550123',
            'show_phone' => true,
            'website' => 'https://blueroom.test',
            'description' => 'Doors at eight',
            'short_description' => 'Jazz nights',
            'timezone' => 'America/Chicago',
            'language_code' => 'en',
            'address1' => '12 Market Street',
            'city' => 'Springfield',
            'state' => 'IL',
            'postal_code' => '62701',
            'country_code' => 'us',
            'profile_image_url' => 'profile_blue.png',
            'youtube_links' => json_encode([['name' => 'Clip', 'url' => 'https://www.youtube.com/watch?v=abc123']]),
        ], $attrs));
    }

    public function test_the_api_resource_carries_every_field_of_a_pro_schedule(): void
    {
        $role = $this->schedule();
        $group = $role->groups()->create(['name' => 'Main stage', 'slug' => 'main-stage', 'color' => '#ff0000']);

        $data = (array) $role->toApiData();

        $this->assertSame([
            'id', 'subdomain', 'url', 'type', 'name', 'email', 'phone', 'show_phone', 'website',
            'description', 'short_description', 'timezone', 'language_code', 'profile_image_url',
            'address1', 'city', 'state', 'postal_code', 'country_code', 'created_at', 'updated_at',
        ], array_keys($data));
        $this->assertSame(UrlUtils::encodeId($role->id), $data['id']);
        $this->assertSame($role->subdomain, $data['subdomain']);
        $this->assertSame($role->getGuestUrl(), $data['url']);
        $this->assertSame('venue', $data['type']);
        $this->assertSame('Blue Room', $data['name']);
        $this->assertSame('desk@gmail.com', $data['email']);
        $this->assertSame($role->phone, $data['phone']);
        $this->assertTrue((bool) $data['show_phone']);
        $this->assertSame($role->website, $data['website']);
        $this->assertSame('Doors at eight', $data['description']);
        $this->assertSame('Jazz nights', $data['short_description']);
        $this->assertSame('America/Chicago', $data['timezone']);
        $this->assertSame('en', $data['language_code']);
        $this->assertSame($role->profile_image_url, $data['profile_image_url']);
        $this->assertNotNull($data['profile_image_url']);
        $this->assertSame('12 Market Street', $data['address1']);
        $this->assertSame('Springfield', $data['city']);
        $this->assertSame('IL', $data['state']);
        $this->assertSame('62701', $data['postal_code']);
        $this->assertSame('us', $data['country_code']);
        $this->assertSame($role->created_at->toIso8601String(), $data['created_at']);
        $this->assertSame($role->updated_at->toIso8601String(), $data['updated_at']);

        $role->load('groups');
        $groups = $role->toApiData()->groups;
        $this->assertSame([[
            'id' => UrlUtils::encodeId($group->id),
            'name' => 'Main stage',
            'slug' => 'main-stage',
            'color' => '#ff0000',
        ]], $groups->all());
        $this->assertSame([0], $groups->keys()->all());
    }

    public function test_a_schedule_without_a_profile_image_answers_null_for_it(): void
    {
        $role = $this->schedule(['profile_image_url' => null]);

        $this->assertNull($role->toApiData()->profile_image_url);
    }

    public function test_a_free_schedule_answers_an_empty_object_unless_it_was_just_made(): void
    {
        config(['app.hosted' => true]);
        $role = $this->schedule(['plan_type' => 'free', 'plan_expires' => null]);

        $this->assertSame([], (array) $role->toApiData());
        $this->assertSame($role->subdomain, $role->toApiData(true)->subdomain);
    }

    public function test_the_form_payload_is_the_row_with_encoded_ids_and_two_urls(): void
    {
        $role = $this->schedule();

        $data = $role->toData();

        $this->assertSame(UrlUtils::encodeId($role->id), $data['id']);
        $this->assertSame(UrlUtils::encodeId($role->user_id), $data['user_id']);
        $this->assertSame($role->getGuestUrl(), $data['url']);
        $this->assertSame($role->getFirstVideoUrl(), $data['youtube_url']);
        $this->assertNotNull($data['youtube_url']);
        $this->assertSame('Blue Room', $data['name']);
    }
}
