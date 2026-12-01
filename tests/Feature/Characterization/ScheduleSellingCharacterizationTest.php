<?php

namespace Tests\Feature\Characterization;

use App\Models\Role;
use App\Models\User;
use App\Services\Schedules\ScheduleSelling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Pins what a schedule may sell beyond tickets, ahead of the move of Role's selling gates
 * (REFACTOR_PLAN.md P-B group GS): gift cards need the settings, amounts and Pro, a payment method
 * the owner can take, and on hosted the schedule's own mail server; seating is Enterprise, not Pro;
 * bookable appointments follow the bookable types.
 */
class ScheduleSellingCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const MAIL = ['host' => 'smtp.test.dev', 'port' => 587, 'username' => 'mailer', 'password' => 'secret'];

    private function selling(array $attrs = [], ?User $owner = null): Role
    {
        return $this->createRole($owner ?? $this->createOwner(), 'venue', $attrs + [
            'gift_cards_enabled' => true,
            'gift_card_amounts' => [25, 50],
            'gift_card_payment_method' => 'cash',
        ]);
    }

    public function test_gift_cards_are_on_with_settings_amounts_and_pro(): void
    {
        config(['app.hosted' => true]);

        $this->assertTrue((new ScheduleSelling($this->selling()))->giftCardsEnabled());
        $this->assertFalse((new ScheduleSelling($this->selling(['gift_cards_enabled' => false])))->giftCardsEnabled());
        $this->assertFalse((new ScheduleSelling($this->selling(['gift_card_amounts' => []])))->giftCardsEnabled());
        $this->assertFalse((new ScheduleSelling($this->selling(['plan_type' => 'free', 'plan_expires' => now()->subYear()->format('Y-m-d')])))->giftCardsEnabled());
    }

    public function test_seating_is_enterprise_not_pro(): void
    {
        config(['app.hosted' => true]);

        $this->assertTrue((new ScheduleSelling($this->createRole($this->createOwner())))->seatingEnabled());
        $this->assertFalse((new ScheduleSelling($this->createRole($this->createOwner(), 'venue', ['plan_type' => 'pro'])))->seatingEnabled());

        config(['app.hosted' => false]);
        $this->assertTrue((new ScheduleSelling($this->createRole($this->createOwner(), 'venue', ['plan_type' => 'free'])))->seatingEnabled());
    }

    public function test_the_payment_method_the_owner_can_take(): void
    {
        config(['app.hosted' => true]);

        $this->assertFalse((new ScheduleSelling((new Role(['gift_card_payment_method' => 'cash']))))->giftCardPaymentMethodAvailable());
        $this->assertTrue((new ScheduleSelling($this->selling()))->giftCardPaymentMethodAvailable());

        $owner = $this->createOwner();
        $this->assertFalse((new ScheduleSelling($this->selling(['gift_card_payment_method' => 'stripe'], $owner)))->giftCardPaymentMethodAvailable());
        $this->assertFalse((new ScheduleSelling($this->selling(['gift_card_payment_method' => 'invoiceninja'], $owner)))->giftCardPaymentMethodAvailable());
        $this->assertFalse((new ScheduleSelling($this->selling(['gift_card_payment_method' => 'payment_url'], $owner)))->giftCardPaymentMethodAvailable());

        $owner->forceFill(['payment_url' => 'https://pay.test.dev', 'payment_secret' => null])->save();
        $this->assertFalse((new ScheduleSelling($this->selling(['gift_card_payment_method' => 'payment_url'], $owner)))->giftCardPaymentMethodAvailable());

        $owner->forceFill([
            'stripe_completed_at' => now(),
            'invoiceninja_api_key' => 'key',
            'payment_secret' => 'secret',
        ])->save();
        $this->assertTrue((new ScheduleSelling($this->selling(['gift_card_payment_method' => 'stripe'], $owner)))->giftCardPaymentMethodAvailable());
        $this->assertTrue((new ScheduleSelling($this->selling(['gift_card_payment_method' => 'invoiceninja'], $owner)))->giftCardPaymentMethodAvailable());
        $this->assertTrue((new ScheduleSelling($this->selling(['gift_card_payment_method' => 'payment_url'], $owner)))->giftCardPaymentMethodAvailable());
    }

    public function test_selling_gift_cards(): void
    {
        config(['app.hosted' => true]);

        $this->assertTrue((new ScheduleSelling($this->selling(['email_settings' => self::MAIL])))->canSellGiftCards());
        $this->assertFalse((new ScheduleSelling($this->selling(['email_settings' => self::MAIL, 'gift_cards_enabled' => false])))->canSellGiftCards());
        $this->assertFalse((new ScheduleSelling($this->selling(['email_settings' => self::MAIL, 'gift_card_payment_method' => 'stripe'])))->canSellGiftCards());
        $this->assertFalse((new ScheduleSelling($this->selling()))->canSellGiftCards(), 'hosted: no mail server, no delivery');

        config(['app.hosted' => false]);
        $this->assertTrue((new ScheduleSelling($this->selling()))->canSellGiftCards(), 'selfhost: the platform mailer delivers');
    }

    public function test_bookable_appointments_follow_the_bookable_types(): void
    {
        $role = $this->createRole($this->createOwner());
        $this->assertFalse((new ScheduleSelling($role))->hasBookableAppointments());

        $role = $this->createRole($this->createOwner());
        $this->createAppointmentType($role);
        $this->assertTrue((new ScheduleSelling($role->fresh()))->hasBookableAppointments());
    }
}
