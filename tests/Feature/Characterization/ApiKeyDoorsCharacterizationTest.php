<?php

namespace Tests\Feature\Characterization;

use App\Actions\Accounts\CreateApiKey;
use App\Http\Middleware\ApiAuthentication;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The three doors an API key is made by (the settings page's switch, the API's own register and login) and
 * the one it is taken away by: the row each leaves, that the key shown is the one that works, the audit
 * line, and what each answers when there is a key already.
 */
class ApiKeyDoorsCharacterizationTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const PASSWORD = 'password-123';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfSecond());
        $this->user = $this->createOwner();
        $this->user->forceFill(['password' => Hash::make(self::PASSWORD)])->save();
    }

    private function switch(bool $on): TestResponse
    {
        $response = $this->actingAs($this->user->fresh())->patch(route('api-settings.update'), ['enable_api' => $on ? '1' : '0'])
            ->assertRedirect(route('profile.edit').'#section-api')
            ->assertSessionHas('message', 'API settings updated successfully');
        auth()->logout();

        return $response;
    }

    private function login(): TestResponse
    {
        return $this->postJson('/api/login', ['email' => $this->user->email, 'password' => self::PASSWORD]);
    }

    /** The key is the account's, good for a year, kept as a hash and its first eight characters, and it opens the API. */
    private function assertWorks(string $key, User $user): void
    {
        $user = $user->fresh();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $key);
        $this->assertSame(substr(hash('sha256', $key), 0, 8), $user->api_key);
        $this->assertTrue(Hash::check($key, $user->api_key_hash));
        $this->assertSame(now()->addYear()->timestamp, $user->api_key_expires_at->timestamp);
        $this->getJson('/api/schedules', ['X-API-Key' => $key])->assertOk();
    }

    /** @return list<array{0: string, 1: ?int}> */
    private function audits(): array
    {
        return AuditLog::whereIn('action', [AuditService::API_KEY_GENERATED, AuditService::API_KEY_DISABLED, AuditService::API_LOGIN, AuditService::API_REGISTER])
            ->orderBy('id')->get()->map(fn ($log) => [$log->action, $log->user_id])->all();
    }

    public function test_the_settings_page_makes_a_key_shows_it_once_and_takes_it_away(): void
    {
        $this->switch(true)->assertSessionHas('show_new_api_key', true);
        $key = session('new_api_key');
        $this->assertWorks($key, $this->user);
        $row = $this->user->fresh()->only(['api_key', 'api_key_hash']);

        // Saved again as it stands: the key stays, and is not shown.
        $this->switch(true)->assertSessionHas('show_new_api_key', false);
        $this->assertNull(session('new_api_key'));
        $this->assertSame($row, $this->user->fresh()->only(['api_key', 'api_key_hash']));

        $this->switch(false)->assertSessionHas('show_new_api_key', false);
        $this->assertSame([null, null, null], array_values($this->user->fresh()->only(['api_key', 'api_key_hash', 'api_key_expires_at'])));
        $this->getJson('/api/schedules', ['X-API-Key' => $key])->assertUnauthorized();
        $this->switch(false);

        $this->assertSame([[AuditService::API_KEY_GENERATED, $this->user->id], [AuditService::API_KEY_DISABLED, $this->user->id]], $this->audits());
    }

    public function test_signing_in_through_the_api_makes_a_key_where_there_is_none_that_works(): void
    {
        $key = $this->login()->assertOk()->assertJsonPath('data.api_key_expires_at', now()->addYear()->toIso8601String())->json('data.api_key');
        $this->assertWorks($key, $this->user);

        // One that works is never replaced behind its holder's back.
        $this->login()->assertStatus(409)->assertJson(['error' => 'An active API key already exists. To generate a new key, disable and re-enable API access in your account settings.']);
        $this->assertWorks($key, $this->user);

        // One that is over is, and the old one is worth nothing.
        $this->travel(366)->days();
        $new = $this->login()->assertOk()->json('data.api_key');
        $this->assertNotSame($key, $new);
        $this->assertWorks($new, $this->user);
        $this->getJson('/api/schedules', ['X-API-Key' => $key])->assertUnauthorized();

        $this->assertSame([[AuditService::API_LOGIN, $this->user->id], [AuditService::API_LOGIN, $this->user->id]], $this->audits());
    }

    public function test_registering_through_the_api_makes_the_account_and_its_key(): void
    {
        $key = $this->postJson('/api/register', ['name' => 'Nora', 'email' => 'nora.newcomer@gmail.com', 'password' => self::PASSWORD])
            ->assertCreated()->assertJsonPath('data.api_key_expires_at', now()->addYear()->toIso8601String())->json('data.api_key');

        $nora = User::where('email', 'nora.newcomer@gmail.com')->sole();
        $this->assertWorks($key, $nora);
        $this->assertNotNull($nora->email_verified_at);
        $this->assertSame([[AuditService::API_REGISTER, $nora->id]], $this->audits());
    }

    /** A key that is gone is no longer remembered as proven, which is what lets a caller past a crowded address. */
    public function test_a_key_that_is_switched_off_is_forgotten(): void
    {
        $this->switch(true);
        $key = session('new_api_key');
        $this->getJson('/api/schedules', ['X-API-Key' => $key])->assertOk();
        $proven = ApiAuthentication::KEY_OWNER_PREFIX.hash('sha256', $key);
        $this->assertSame($this->user->id, (int) Cache::get($proven));

        $this->switch(false);
        $this->assertNull(Cache::get($proven));
    }

    /** Two programs signing in at once: the second is told there is a key, and the first's goes on working. */
    public function test_two_sign_ins_at_once_make_one_key(): void
    {
        $first = null;
        DB::listen(function ($query) use (&$first) {
            // Right after this request has read the account, another one signs in from start to end.
            if ($first === null && str_contains($query->sql, 'from `users` where `email`')) {
                $first = '';
                $first = app(CreateApiKey::class)->handle($this->user->fresh(), unlessItWorks: true);
            }
        });

        $this->login()->assertStatus(409);
        $this->assertWorks($first, $this->user);
    }
}
