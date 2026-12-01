<?php

namespace Tests\Feature\Characterization;

use App\Models\SubscriptionCancellation;
use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * User registers three model hooks: `saving` (the address in lower case, the phone in one form, and
 * off hosted a phone counted as verified the moment it is set), `updating` (on hosted a new address
 * or phone is unverified, and the address is sent a verification link) and `deleted` (a
 * cancellation comment goes with its writer). These tests pin each, one behaviour at a time, ahead
 * of P16 (REFACTOR_PLAN.md rule 5(f)), which moves them into UserObserver.
 */
class UserHooksCharacterizationTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['email_verified_at' => now()]);
    }

    public function test_a_save_writes_the_address_in_lower_case(): void
    {
        $user = $this->makeUser(['email' => 'Mixed.Case@GMAIL.com']);
        $this->assertSame('mixed.case@gmail.com', $user->fresh()->email);

        $user->email = 'Another.One@Gmail.COM';
        $user->save();
        $this->assertSame('another.one@gmail.com', $user->fresh()->email);
    }

    public function test_a_save_writes_the_phone_in_one_form(): void
    {
        $user = $this->makeUser(['phone' => '+1 (555) 555-0101']);
        $this->assertSame('+15555550101', $user->fresh()->phone);

        $user->phone = '+1 555.555.0102';
        $user->save();
        $this->assertSame('+15555550102', $user->fresh()->phone);
    }

    public function test_off_hosted_a_phone_set_is_verified_and_a_phone_cleared_is_not(): void
    {
        config(['app.hosted' => false]);

        $user = $this->makeUser(['phone' => '+15555550103']);
        $this->assertNotNull($user->fresh()->phone_verified_at);

        $user->phone = null;
        $user->save();
        $this->assertNull($user->fresh()->phone);
        $this->assertNull($user->fresh()->phone_verified_at);

        $user->phone = '+15555550104';
        $user->save();
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_off_hosted_a_save_that_leaves_the_phone_alone_leaves_its_stamp_alone(): void
    {
        config(['app.hosted' => false]);

        $user = $this->makeUser(['phone' => '+15555550105']);
        $user->forceFill(['phone_verified_at' => null])->saveQuietly();

        $user = $user->fresh();
        $user->name = 'Someone Else';
        $user->save();
        $this->assertNull($user->fresh()->phone_verified_at);

        $user = $this->makeUser();
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_on_hosted_a_phone_set_on_a_new_account_is_not_verified(): void
    {
        config(['app.hosted' => true]);

        $user = $this->makeUser(['phone' => '+15555550106']);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_on_hosted_a_changed_phone_is_unverified(): void
    {
        config(['app.hosted' => true]);

        $user = $this->makeUser(['phone' => '+15555550107']);
        $user->forceFill(['phone_verified_at' => now()])->saveQuietly();

        $user = $user->fresh();
        $user->name = 'Same Phone';
        $user->save();
        $this->assertNotNull($user->fresh()->phone_verified_at);

        $user->phone = '+15555550108';
        $user->save();
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_on_hosted_a_changed_address_is_unverified_and_sent_a_link(): void
    {
        config(['app.hosted' => true]);
        Notification::fake();

        $user = $this->makeUser(['email' => 'first@gmail.com']);
        Notification::assertNothingSent();

        $user->name = 'Same Address';
        $user->save();
        $this->assertNotNull($user->fresh()->email_verified_at);
        Notification::assertNothingSent();

        $user->email = 'second@gmail.com';
        $user->save();
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_off_hosted_a_changed_address_stays_verified_and_is_sent_nothing(): void
    {
        config(['app.hosted' => false]);
        Notification::fake();

        $user = $this->makeUser(['email' => 'third@gmail.com']);
        $user->email = 'fourth@gmail.com';
        $user->save();

        $this->assertNotNull($user->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_off_hosted_a_changed_phone_is_verified_on_an_update(): void
    {
        config(['app.hosted' => false]);

        $user = $this->makeUser();
        $user->forceFill(['phone_verified_at' => null])->saveQuietly();

        $user = $user->fresh();
        $user->phone = '+15555550109';
        $user->save();
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_deleting_an_account_clears_its_cancellation_comments_and_no_one_elses(): void
    {
        $leaving = $this->makeUser();
        $staying = $this->makeUser();
        SubscriptionCancellation::create(['user_id' => $leaving->id, 'stripe_subscription_id' => 'sub_leaving', 'source' => 'app', 'reason' => 'too_expensive', 'comment' => 'my words']);
        SubscriptionCancellation::create(['user_id' => $staying->id, 'stripe_subscription_id' => 'sub_staying', 'source' => 'app', 'reason' => 'not_using', 'comment' => 'their words']);

        $leaving->delete();

        $gone = SubscriptionCancellation::where('stripe_subscription_id', 'sub_leaving')->sole();
        $this->assertNull($gone->comment);
        $this->assertSame('too_expensive', $gone->reason);
        $this->assertSame('their words', SubscriptionCancellation::where('stripe_subscription_id', 'sub_staying')->sole()->comment);
    }
}
