<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Schedules\BookingForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Following a schedule (RoleFollowController::follow()), pinned before it is shaped
 * (docs/REFACTOR_PLAN.md, lane 12): the visitor not signed in, the demo account, the consent
 * step's choice, a person already on the schedule, and the stop on the way to a booking request
 * that HomeController sends through here. StateChangingAddressTest, GuestFunnelTest and the
 * placeholder guards hold the rest.
 */
class FollowScheduleCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function follow(?User $user, string $subdomain, array $post = [], array $session = [])
    {
        $request = $user ? $this->actingAs($user) : $this;

        return $request->withSession($session)->post(route('role.follow', ['subdomain' => $subdomain]), $post);
    }

    public function test_a_visitor_is_sent_to_sign_up_in_the_schedules_language_with_the_follow_kept(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['subdomain' => 'followme', 'language_code' => 'he', 'translation_language_code' => 'en']);

        $this->follow(null, 'followme', ['follow_consent_dismissed' => '1'])
            ->assertRedirectContains('lang=he')
            ->assertSessionHas('pending_follow', 'followme')
            ->assertSessionHas('pending_follow_consent_dismissed', true);

        $this->follow(null, 'followme', [], ['translate' => true])
            ->assertRedirectContains('lang=en')
            ->assertSessionHas('pending_follow_consent_dismissed', false);
    }

    public function test_the_demo_account_follows_nobody(): void
    {
        $this->createRole($this->createOwner(), 'talent', ['subdomain' => 'followme']);
        $demo = User::factory()->create(['email' => DemoService::DEMO_EMAIL]);

        $this->follow($demo, 'followme')
            ->assertRedirectContains('/following')
            ->assertSessionHas('error', __('messages.demo_mode_restriction'));

        $this->assertFalse(DB::table('role_user')->where('user_id', $demo->id)->exists());
    }

    public function test_a_follower_is_made_told_and_their_consent_choice_kept(): void
    {
        $role = $this->createRole($this->createOwner(), 'talent', ['subdomain' => 'followme', 'name' => 'Follow Me']);
        $fan = User::factory()->create(['follow_consent_dismissed' => false]);

        $this->follow($fan, 'followme', ['follow_consent_dismissed' => '1'], ['pending_follow' => 'followme'])
            ->assertRedirectContains('/following')
            ->assertSessionHas('message', str_replace(':name', 'Follow Me', __('messages.followed_role')))
            ->assertSessionMissing('pending_follow');

        $this->assertTrue((bool) $fan->fresh()->follow_consent_dismissed);
        $this->assertSame('follower', DB::table('role_user')->where('role_id', $role->id)->where('user_id', $fan->id)->value('level'));

        // Without the tick the stored choice is left alone, and following again adds no row.
        $this->follow($fan->fresh(), 'followme')->assertRedirectContains('/following');
        $this->assertTrue((bool) $fan->fresh()->follow_consent_dismissed);
        $this->assertSame(1, DB::table('role_user')->where('role_id', $role->id)->where('user_id', $fan->id)->count());
    }

    public function test_a_consent_already_dismissed_is_not_written_again(): void
    {
        $this->createRole($this->createOwner(), 'talent', ['subdomain' => 'followme']);
        $fan = User::factory()->create(['follow_consent_dismissed' => true]);
        DB::table('users')->where('id', $fan->id)->update(['updated_at' => '2026-01-01 00:00:00']);

        $this->follow($fan->fresh(), 'followme', ['follow_consent_dismissed' => '1']);

        $this->assertSame('2026-01-01 00:00:00', DB::table('users')->where('id', $fan->id)->value('updated_at'));
    }

    public function test_an_owner_is_not_made_a_follower_of_their_own_schedule(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['subdomain' => 'mine']);

        $this->follow($owner, 'mine')->assertRedirectContains('/following');

        $this->assertSame(['owner'], DB::table('role_user')->where('role_id', $role->id)->where('user_id', $owner->id)->pluck('level')->all());
    }

    public function test_booking_a_performer_with_no_venue_goes_on_to_make_one(): void
    {
        $this->createRole($this->createOwner(), 'talent', ['subdomain' => 'bookme']);
        $booker = User::factory()->create();

        $this->follow($booker, 'bookme', [], ['pending_request' => 'bookme'])
            ->assertRedirectContains('/new/venue')
            ->assertSessionHas('pending_request', 'bookme')
            ->assertSessionHas('pending_request_form', 'import');
    }

    public function test_booking_a_performer_goes_on_to_the_event_form_of_the_bookers_venue(): void
    {
        $this->createRole($this->createOwner(), 'talent', ['subdomain' => 'bookme']);
        $booker = $this->createOwner();
        $this->createVenueWithAddress($booker, ['subdomain' => 'bookersvenue']);

        $this->follow($booker, 'bookme', [], ['pending_request' => 'bookme', 'pending_request_form' => 'manual', 'pending_request_allow_guest' => true])
            ->assertRedirectContains('/bookersvenue/add-event')
            ->assertSessionHas('pending_request_form', 'manual')
            ->assertSessionHas('pending_request_allow_guest', true);
    }

    public function test_booking_a_venue_with_no_performer_goes_on_to_make_one_and_then_to_its_form(): void
    {
        $owner = $this->createOwner();
        $this->createVenueWithAddress($owner, ['subdomain' => 'bookhall']);
        $booker = User::factory()->create();

        $this->follow($booker, 'bookhall', [], ['pending_request' => 'bookhall'])
            ->assertRedirectContains('/new/talent');

        $this->createRole($booker, 'talent', ['subdomain' => 'bookersband']);
        $this->follow($booker->fresh(), 'bookhall', [], ['pending_request' => 'bookhall'])
            ->assertRedirectContains('/bookersband/add-event');
    }

    /** With no choice in the session, whether a guest may book is the schedule's booking form's. */
    public function test_whether_a_guest_may_book_falls_back_to_the_booking_form(): void
    {
        $this->createRole($this->createOwner(), 'talent', ['subdomain' => 'bookme']);
        $booker = User::factory()->create();

        $response = $this->follow($booker, 'bookme', [], ['pending_request' => 'bookme']);

        $role = Role::where('subdomain', 'bookme')->sole();
        $response->assertSessionHas('pending_request_allow_guest', ! (new BookingForm($role))->bookingFormRequiresAccount());
    }
}
