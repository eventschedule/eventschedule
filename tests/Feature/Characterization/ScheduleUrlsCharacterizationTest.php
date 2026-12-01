<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Services\Schedules\ScheduleUrls;
use App\Support\HomeSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins the parts of where a schedule lives that the URL suites do not reach, ahead of their move
 * out of the model (REFACTOR_PLAN.md P-B): the claim URL, which custom domains count as served,
 * the ?lang= suffix of a schedule with no second language, and the base a home schedule's sub-pages
 * hang off.
 */
class ScheduleUrlsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_a_placeholder_is_claimed_at_its_guest_route(): void
    {
        $role = new Role;
        $role->subdomain = 'placeholder-hall';
        $role->type = 'venue';
        $role->name = 'Placeholder Hall';
        $role->timezone = 'America/New_York';
        $role->save();

        $this->assertSame(route('role.view_guest', ['subdomain' => 'placeholder-hall']), $role->getClaimUrl());
        $this->assertSame('', $role->getGuestUrl());
    }

    public function test_only_an_active_direct_domain_is_served(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        $role->forceFill(['custom_domain' => 'https://served.test', 'custom_domain_mode' => 'redirect', 'custom_domain_status' => 'active']);
        $this->assertFalse((new ScheduleUrls($role))->servesOnCustomDomain());

        $role->forceFill(['custom_domain' => null, 'custom_domain_mode' => 'direct', 'custom_domain_status' => 'active']);
        $this->assertFalse((new ScheduleUrls($role))->servesOnCustomDomain());

        $role->forceFill(['custom_domain' => 'https://served.test', 'custom_domain_mode' => 'direct', 'custom_domain_status' => 'active']);
        $this->assertTrue((new ScheduleUrls($role))->servesOnCustomDomain());
    }

    public function test_a_schedule_with_no_second_language_never_carries_lang(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['language_code' => 'en', 'translation_language_code' => 'en']);

        $this->assertSame('', (new ScheduleUrls($role))->langQuerySuffix('es'));
    }

    public function test_sub_pages_hang_off_the_handed_out_address(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['custom_domain' => 'https://handed.test', 'custom_domain_mode' => 'redirect']);

        $this->assertSame('https://handed.test', (new ScheduleUrls($role))->guestPathBase(true));
        $this->assertSame($role->getGuestUrl(), (new ScheduleUrls($role))->guestPathBase());
    }

    public function test_an_unclaimed_home_schedule_has_no_base(): void
    {
        config(['app.hosted' => false, 'app.is_nexus' => false]);
        $role = $this->createRole($this->createOwner(), 'venue', ['email_verified_at' => null]);
        HomeSchedule::set($role->id);

        $this->assertSame('', (new ScheduleUrls($role->fresh()))->guestPathBase());
    }
}
