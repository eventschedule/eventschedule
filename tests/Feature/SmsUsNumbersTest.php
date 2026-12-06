<?php

namespace Tests\Feature;

use App\Jobs\SendQueuedSms;
use App\Models\User;
use App\Notifications\AddedMemberNotification;
use App\Services\Messaging\SmsService;
use App\Utils\UrlUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Our A2P 10DLC campaign covers verification codes only, which their owner asks for. A text nobody
 * asked for (a team invite, a page to claim) to a +1 number is dropped by US carriers, and the
 * person is mailed instead. The consent line beside the verify button is what the campaign quotes.
 */
class SmsUsNumbersTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.hosted' => true,
            'services.twilio.sid' => 'AC_test',
            'services.twilio.token' => 'test-token',
            'services.twilio.from' => '+14065550100',
        ]);
    }

    public function test_only_numbers_outside_plus_one_may_be_sent_a_text_nobody_asked_for(): void
    {
        $this->assertFalse(SmsService::mayNotify('+14065550123'));
        $this->assertFalse(SmsService::mayNotify(' +17055550123'));
        $this->assertFalse(SmsService::mayNotify(null));
        $this->assertFalse(SmsService::mayNotify(''));
        $this->assertTrue(SmsService::mayNotify('+447700900123'));
        $this->assertTrue(SmsService::mayNotify('+972501234567'));
    }

    public function test_resending_an_invite_by_text_to_a_us_number_mails_it_instead(): void
    {
        [$owner, $role, $stub] = $this->teamWithStub('+14065550123');
        Bus::fake([SendQueuedSms::class]);
        Notification::fake();

        $this->actingAs($owner)
            ->post(route('role.resend_invite', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($stub->id)]), ['via' => 'sms'])
            ->assertRedirect();

        Bus::assertNotDispatched(SendQueuedSms::class);
        Notification::assertSentTo($stub, AddedMemberNotification::class);
    }

    public function test_resending_an_invite_by_text_elsewhere_still_texts(): void
    {
        [$owner, $role, $stub] = $this->teamWithStub('+447700900123');
        Bus::fake([SendQueuedSms::class]);
        Notification::fake();

        $this->actingAs($owner)
            ->post(route('role.resend_invite', ['subdomain' => $role->subdomain, 'hash' => UrlUtils::encodeId($stub->id)]), ['via' => 'sms'])
            ->assertRedirect();

        Bus::assertDispatched(SendQueuedSms::class);
        Notification::assertNothingSent();
    }

    public function test_the_team_tab_offers_resend_by_text_only_outside_plus_one(): void
    {
        [$owner, $role, $us] = $this->teamWithStub('+14065550123');
        $uk = User::factory()->create(['password' => null, 'phone' => '+447700900123', 'email' => 'uk-stub@gmail.com']);
        $role->users()->attach($uk->id, ['level' => 'admin']);

        $html = $this->actingAs($owner)
            ->get(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'team']))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'name="via" value="sms"'));
    }

    public function test_the_verify_button_carries_the_consent_line_the_campaign_quotes(): void
    {
        $user = $this->createOwner();
        $user->phone = '+14065550123';
        $user->save();

        $this->actingAs($user)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('id="phone-sms-consent"', false)
            ->assertSee('Msg &amp; data rates may apply. Reply STOP to opt out, HELP for help.', false);
    }

    public function test_the_legal_pages_name_the_operator_and_carry_the_sms_wording(): void
    {
        $this->get(route('marketing.privacy'))
            ->assertOk()
            ->assertSee('Invoice Ninja LLC')
            ->assertSee('We do not sell or share your SMS opt-in data or personal information with third parties for marketing purposes.');

        $this->get(route('marketing.terms'))
            ->assertOk()
            ->assertSee('Invoice Ninja LLC')
            ->assertSee('id="sms-terms"', false)
            ->assertSee('SMS Terms')
            ->assertSee('Message and data rates may apply.')
            ->assertDontSee('Event Schedule LLC');
    }

    private function teamWithStub(string $phone): array
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $stub = User::factory()->create(['password' => null, 'phone' => $phone, 'email' => 'stub-'.substr(md5($phone), 0, 6).'@gmail.com']);
        $role->users()->attach($stub->id, ['level' => 'admin']);

        return [$owner, $role, $stub->fresh()];
    }
}
