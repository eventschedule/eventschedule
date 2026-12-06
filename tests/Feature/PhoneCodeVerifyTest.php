<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\PhoneCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A +1 number's code goes through Twilio Verify where the install has a Verify service, because US
 * carriers drop our own number's texts and Twilio still answers "sent". Every other number, and an
 * install without one, keeps the code we write and text ourselves.
 */
class PhoneCodeVerifyTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const US = '+14065550123';

    private const UK = '+447700900123';

    private const SEND = 'https://verify.twilio.com/v2/Services/VA_test/Verifications';

    private const CHECK = 'https://verify.twilio.com/v2/Services/VA_test/VerificationCheck';

    private string $sid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sid = 'VE'.str_repeat('a1', 16);
        Http::preventStrayRequests();
        config([
            'app.hosted' => true,
            'services.twilio.sid' => 'AC_test',
            'services.twilio.token' => 'test-token',
            'services.twilio.from' => '+14065550100',
            'services.twilio.verify_sid' => 'VA_test',
        ]);
    }

    private function userWith(string $phone): User
    {
        $user = $this->createOwner();
        $user->forceFill(['phone' => $phone, 'phone_verified_at' => null])->save();

        return $user;
    }

    private function roleWith(User $owner, string $phone): Role
    {
        $role = $this->createRole($owner, 'venue');
        $role->forceFill(['phone' => $phone, 'phone_verified_at' => null])->save();

        return $role;
    }

    private function fakeVerify(): void
    {
        Http::fake([
            self::SEND => Http::response(['sid' => $this->sid, 'status' => 'pending'], 201),
            self::CHECK => fn (Request $r) => Http::response(['status' => $r['Code'] === '482913' ? 'approved' : 'pending']),
        ]);
    }

    public function test_an_accounts_us_number_is_verified_through_verify(): void
    {
        $this->fakeVerify();
        $user = $this->userWith(self::US);

        $this->actingAs($user)->postJson(route('phone.send_code'), ['phone' => self::US])->assertOk()->assertJson(['success' => true]);
        Http::assertSent(fn (Request $r) => $r->url() === self::SEND && $r['To'] === self::US && $r['Channel'] === 'sms'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('AC_test:test-token')));

        $this->postJson(route('phone.verify_code'), ['code' => '000000'])->assertStatus(422);
        $this->assertNull($user->fresh()->phone_verified_at);

        $this->postJson(route('phone.verify_code'), ['code' => '482913'])->assertOk()->assertJson(['success' => true]);
        $this->assertNotNull($user->fresh()->phone_verified_at);
        Http::assertSent(fn (Request $r) => $r->url() === self::CHECK && $r['VerificationSid'] === $this->sid && $r['Code'] === '482913');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/Messages.json'));
    }

    public function test_a_schedules_us_number_is_verified_through_verify(): void
    {
        $this->fakeVerify();
        $owner = $this->createOwner();
        $role = $this->roleWith($owner, self::US);

        $this->actingAs($owner)->postJson(route('role.phone.send_code', ['subdomain' => $role->subdomain]))->assertOk();
        $this->postJson(route('role.phone.verify_code', ['subdomain' => $role->subdomain]), ['code' => '000000'])->assertStatus(422);
        $this->assertNull($role->fresh()->phone_verified_at);

        $this->postJson(route('role.phone.verify_code', ['subdomain' => $role->subdomain]), ['code' => '482913'])->assertOk();
        $this->assertNotNull($role->fresh()->phone_verified_at);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/Messages.json'));
    }

    public function test_a_number_elsewhere_keeps_our_own_code(): void
    {
        $texted = null;
        Http::fake(['https://api.twilio.com/*' => function (Request $r) use (&$texted) {
            $texted = $r['Body'];

            return Http::response(['sid' => 'SM1'], 201);
        }]);
        $user = $this->userWith(self::UK);

        $this->actingAs($user)->postJson(route('phone.send_code'), ['phone' => self::UK])->assertOk();
        preg_match('/(\d{6})/', (string) $texted, $m);
        $this->postJson(route('phone.verify_code'), ['code' => $m[1]])->assertOk();
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_an_install_without_a_verify_service_is_unchanged(): void
    {
        config(['services.twilio.verify_sid' => null]);
        Http::fake(['https://api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);

        $this->assertFalse(PhoneCodeService::usesVerify(self::US));
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) PhoneCodeService::send(self::US));
    }

    /** A plain text to a +1 number is accepted by Twilio and dropped by the carrier: it would read as sent. */
    public function test_a_failed_send_says_so_and_never_falls_back_to_a_plain_text(): void
    {
        Http::fake([self::SEND => Http::response(['code' => 60410, 'message' => 'blocked'], 403)]);
        $user = $this->userWith(self::US);

        $this->actingAs($user)->postJson(route('phone.send_code'), ['phone' => self::US])->assertStatus(500)->assertJson(['success' => false]);
        $this->assertNull(Cache::get('phone_verify_code_'.self::US));
        Http::assertSentCount(1);
    }

    /** An expired code, an error and an outage are all "wrong code", never a pass. */
    public function test_anything_but_approved_is_refused(): void
    {
        foreach ([[['status' => 'pending'], 200], [['status' => 'canceled'], 200], [[], 200], [['code' => 20404], 404], [['code' => 20500], 500]] as [$body, $status]) {
            Http::swap(new Factory);
            Http::preventStrayRequests();
            Http::fake([self::CHECK => Http::response($body, $status)]);
            $this->assertFalse(PhoneCodeService::matches($this->sid, '482913'));
        }

        Http::swap(new Factory);
        Http::fake([self::CHECK => Http::failedConnection()]);
        $this->assertFalse(PhoneCodeService::matches($this->sid, '482913'));
    }

    /** Five wrong guesses still throw the code away, whichever road sent it. */
    public function test_five_wrong_codes_end_it(): void
    {
        $this->fakeVerify();
        $user = $this->userWith(self::US);
        $this->actingAs($user)->postJson(route('phone.send_code'), ['phone' => self::US])->assertOk();

        foreach (range(1, 5) as $i) {
            $this->postJson(route('phone.verify_code'), ['code' => '00000'.$i])->assertStatus(422);
        }

        $this->postJson(route('phone.verify_code'), ['code' => '482913'])->assertStatus(422);
        $this->assertNull($user->fresh()->phone_verified_at);
    }
}
