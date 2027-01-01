<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\Admin\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/** app:set-password, the way back in where no reset mail can arrive. */
class SetPasswordCommandTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const ASKS = 'New password (press Enter to have one made)';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false, 'session.driver' => 'database']);
    }

    public function test_it_sets_the_password_typed_and_signs_every_device_out(): void
    {
        $user = $this->createOwner();
        $other = $this->createOwner();
        foreach ([$user, $other] as $one) {
            DB::table('sessions')->insert(['id' => 's'.$one->id, 'user_id' => $one->id, 'payload' => '', 'last_activity' => time()]);
        }
        $remembered = $user->remember_token;

        $this->artisan('app:set-password', ['email' => strtoupper($user->email)])
            ->expectsQuestion(self::ASKS, 'a-good-password')
            ->expectsQuestion('The same password again', 'a-good-password')
            ->doesntExpectOutputToContain('a-good-password')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('a-good-password', $user->password));
        $this->assertNotSame($remembered, $user->remember_token);
        $this->assertSame([$other->id], DB::table('sessions')->pluck('user_id')->all());
        $this->assertSame(1, AuditLog::where('action', AuditService::AUTH_PASSWORD_RESET)->where('user_id', $user->id)->count());
    }

    public function test_it_makes_one_and_prints_it_once(): void
    {
        $user = $this->createOwner();

        $this->assertSame(0, Artisan::call('app:set-password', ['email' => $user->email, '--no-interaction' => true]));
        $said = Artisan::output();

        $this->assertSame(1, preg_match_all('/shown only now\): (\S{16})$/m', $said, $made));
        $this->assertTrue(Hash::check($made[1][0], $user->fresh()->password));
    }

    public function test_it_refuses_a_short_one_two_different_ones_and_an_unknown_address(): void
    {
        $user = $this->createOwner();
        $before = $user->password;

        $this->artisan('app:set-password', ['email' => $user->email])->expectsQuestion(self::ASKS, 'short')->assertFailed();
        $this->artisan('app:set-password', ['email' => $user->email])
            ->expectsQuestion(self::ASKS, 'a-good-password')->expectsQuestion('The same password again', 'another-password')->assertFailed();
        $this->artisan('app:set-password', ['email' => 'nobody@example.test'])->assertFailed();

        $this->assertSame($before, $user->fresh()->password);
    }

    public function test_it_refuses_on_hosted(): void
    {
        config(['app.hosted' => true]);
        $user = $this->createOwner();

        $this->artisan('app:set-password', ['email' => $user->email])->expectsOutputToContain('selfhosted')->assertFailed();
        $this->assertDatabaseMissing('audit_logs', ['action' => AuditService::AUTH_PASSWORD_RESET]);
    }
}
