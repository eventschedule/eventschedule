<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An account with no password yet (a ticket buyer's, an invited member's) can be blocked like any
 * other. On hosted an emailed code takes such an account up at sign-up, on the submit page and on
 * the booking form, and none of the three asked whether it was blocked: EnsureAccountNotBlocked
 * signs the person out after the request, by which time the event was filed under a blocked
 * account, and the schedules waiting for its address were handed to it.
 */
class BlockedWaitingAccountTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $blocked;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => true]);
        Mail::fake();
        Notification::fake();
        $this->blocked = User::factory()->create(['name' => 'As it was', 'email' => 'shut.out@gmail.com', 'password' => null, 'email_verified_at' => null]);
        $this->blocked->forceFill(['blocked_at' => now()])->save();
        $this->assertTrue($this->blocked->fresh()->isStub(), 'sanity check: no password yet');
    }

    private function curator(array $attributes): string
    {
        return $this->createCurator($this->createOwner(), $attributes + ['accept_requests' => true, 'country_code' => 'us'])->subdomain;
    }

    private function assertUntouched(): void
    {
        $this->assertGuest();
        $this->assertSame(0, Event::count(), 'an event was filed under a blocked account');
        $row = $this->blocked->fresh();
        $this->assertSame(['As it was', null, null], [$row->name, $row->password, $row->email_verified_at?->toDateTimeString()]);
    }

    public function test_the_submit_page_files_nothing_for_it(): void
    {
        $answer = $this->postJson(route('event.guest_import.store', ['subdomain' => $this->curator(['require_account' => true])]), [
            'name' => 'Jazz Night', 'starts_at' => now()->addDays(10)->format('Y-m-d').' 19:15:00', 'duration' => 2,
            'ticket_currency_code' => 'USD', 'coupon_discount_type' => Event::DEFAULT_COUPON_DISCOUNT_TYPE, 'custom_field_values' => [],
            'account_mode' => 'register', 'account_name' => 'Back Again', 'account_email' => 'shut.out@gmail.com', 'account_password' => 'password-123', 'terms' => true,
            'website' => '', 'venue_name' => 'The Blue Room', 'venue_city' => 'Springfield', 'venue_country_code' => 'us',
        ]);

        $this->assertUntouched();
        $answer->assertStatus(422)->assertJsonValidationErrors(['account_email' => __('messages.account_blocked')]);
    }

    public function test_the_booking_form_files_nothing_for_it(): void
    {
        $answer = $this->postJson(route('event.booking_request.store', ['subdomain' => $this->curator(['require_account' => false, 'event_request_form' => 'booking'])]), [
            'contact_name' => 'Back Again', 'contact_email' => 'shut.out@gmail.com', 'event_name' => 'Late Night Set', 'date' => '2030-05-10', 'start_time' => '20:00',
            'create_account' => '1', 'password' => 'password-123', 'terms' => 'on',
        ]);

        $this->assertUntouched();
        $answer->assertStatus(422)->assertJsonValidationErrors(['account_email' => __('messages.account_blocked')]);
    }

    public function test_the_sign_up_form_hands_it_nothing(): void
    {
        $page = $this->createRole($this->createOwner(), 'venue', ['email' => 'shut.out@gmail.com']);
        $page->forceFill(['user_id' => null, 'email_verified_at' => null])->save();
        $page->users()->detach();

        $this->post('/sign_up', ['terms' => '1', 'name' => 'Back Again', 'email' => 'shut.out@gmail.com', 'password' => 'password-123'])
            ->assertSessionHasErrors(['email' => __('messages.account_blocked')]);

        $this->assertNull($page->fresh()->user_id, 'the schedule waiting for its address was handed to it');
        $this->assertUntouched();
    }

    public function test_the_api_makes_it_no_key(): void
    {
        $this->postJson('/api/register', ['name' => 'Back Again', 'email' => 'shut.out@gmail.com', 'password' => 'password-123'])
            ->assertForbidden()->assertJson(['error' => 'Account blocked']);

        $this->assertUntouched();
        $this->assertNull($this->blocked->fresh()->api_key);
    }
}
