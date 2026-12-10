<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Accounts\FirstAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\FacebookProvider;
use Laravel\Socialite\Two\GoogleProvider;
use Mockery;
use Tests\TestCase;

/**
 * The first account of a selfhost install is its admin, whichever way it is made: the sign-up
 * form, or Google or Facebook. Not the API's register, which makes an account for a script.
 *
 * Only when there is no account at all, and decided under one lock (FirstAccount), so two first
 * sign-ups at once make one admin. Hosted and the nexus are unchanged: their first account by
 * Google is an account like any other. An install with accounts takes no new one by Google unless
 * registration is open, and then it is never an admin.
 */
class FirstAccountAdminTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A configured selfhost: `app.is_testing => false` makes the controller's registration gate
     * reachable, and an APP_URL keeps EnsureSelfhostSetup from sending every request to the wizard.
     */
    private function selfhost(bool $allowRegistration = false): void
    {
        config([
            'app.hosted' => false,
            'app.is_nexus' => false,
            'app.allow_registration' => $allowRegistration,
            'app.is_testing' => false,
            'app.url' => config('app.url') ?: 'http://localhost',
            'services.facebook.client_id' => 'fb-app-id',
            'services.facebook.client_secret' => 'fb-app-secret',
        ]);
    }

    private function fake(string $provider, string $email, string $id): void
    {
        $person = Mockery::mock(\Laravel\Socialite\Two\User::class);
        $person->shouldReceive('getId')->andReturn($id);
        $person->shouldReceive('getEmail')->andReturn($email);
        $person->shouldReceive('getName')->andReturn('First Person');
        $person->shouldReceive('getAvatar')->andReturn(null);
        $person->user = ['locale' => 'en'];

        $driver = Mockery::mock($provider === 'google' ? GoogleProvider::class : FacebookProvider::class);
        $driver->shouldReceive('redirectUrl')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($person);

        // One stand-in for the test, handing out the person of the latest sign-in: a second
        // expectation on it would never be reached.
        $this->driver = $driver;
        if (! $this->faked) {
            $this->faked = true;
            Socialite::shouldReceive('driver')->andReturnUsing(fn () => $this->driver);
        }
    }

    private mixed $driver = null;

    private bool $faked = false;

    private function signIn(string $provider, string $email = 'first@gmail.com'): User
    {
        $this->fake($provider, $email, $provider.'-'.$email);
        $response = $this->get(route('auth.'.$provider.'.callback'));

        // Hosted answers the callback on the app's own host.
        if (str_ends_with((string) $response->headers->get('Location'), '/auth/'.$provider.'/callback')) {
            $this->get($response->headers->get('Location'));
        }

        return User::where('email', $email)->firstOrFail();
    }

    public function test_the_first_account_made_with_google_is_the_admin(): void
    {
        $this->selfhost();

        $this->assertTrue($this->signIn('google')->is_admin);
        $this->assertAuthenticated();
    }

    public function test_the_first_account_made_with_facebook_is_the_admin(): void
    {
        $this->selfhost();

        $this->assertTrue($this->signIn('facebook')->is_admin);
    }

    /** With registration open, the next account by Google is an account and no more. */
    public function test_an_account_by_google_after_the_first_is_not_an_admin(): void
    {
        $this->selfhost(allowRegistration: true);
        $first = $this->signIn('google', 'first@gmail.com');
        auth()->logout();

        $this->assertTrue($first->is_admin);
        $this->assertFalse($this->signIn('google', 'second@gmail.com')->is_admin);
        $this->assertSame(1, User::where('is_admin', true)->count());
    }

    /** An install whose accounts all went is taken by whoever comes first, as the sign-up form has always let it be. */
    public function test_an_install_whose_accounts_all_went_is_the_next_ones(): void
    {
        $this->selfhost();
        User::factory()->create()->delete();

        $this->assertTrue($this->signIn('google')->is_admin);
    }

    public function test_on_hosted_and_on_the_nexus_the_first_account_by_google_is_not_an_admin(): void
    {
        foreach ([['app.hosted' => true, 'app.is_nexus' => false], ['app.hosted' => true, 'app.is_nexus' => true]] as $n => $install) {
            $this->selfhost();
            config($install);

            $user = $this->signIn('google', "first{$n}@gmail.com");
            $this->assertFalse($user->is_admin);
            $user->delete();
            auth()->logout();
        }
    }

    /** The decision is taken under the lock every first sign-up takes, so two at once cannot both be first. */
    public function test_a_first_account_waits_for_the_lock_and_is_no_admin_without_it(): void
    {
        $this->selfhost();
        $held = Cache::lock(FirstAccount::LOCK, 60);
        $this->assertTrue($held->get());
        FirstAccount::$waitSeconds = 0;

        try {
            $this->assertFalse($this->signIn('google')->is_admin);
        } finally {
            FirstAccount::$waitSeconds = FirstAccount::WAIT_SECONDS;
            $held->release();
        }
    }

    /** The sign-up form's first account takes the same lock. */
    public function test_the_sign_up_forms_first_account_takes_the_same_lock(): void
    {
        config(['app.hosted' => false, 'app.is_nexus' => false]);
        $form = ['name' => 'First Person', 'email' => 'first@gmail.com', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'];

        $held = Cache::lock(FirstAccount::LOCK, 60);
        $this->assertTrue($held->get());
        FirstAccount::$waitSeconds = 0;

        try {
            $this->post('/sign_up', $form);
            $this->assertFalse(User::where('email', 'first@gmail.com')->firstOrFail()->is_admin);
        } finally {
            FirstAccount::$waitSeconds = FirstAccount::WAIT_SECONDS;
            $held->release();
        }

        User::query()->delete();
        auth()->logout();
        $this->post('/sign_up', $form);
        $this->assertTrue(User::where('email', 'first@gmail.com')->firstOrFail()->is_admin);
    }

    /** The API's register makes an account for a script, never the install's admin. */
    public function test_the_apis_first_account_is_not_an_admin(): void
    {
        config(['app.hosted' => false, 'app.is_nexus' => false]);

        $this->postJson('/api/register', ['name' => 'A Script', 'email' => 'script@gmail.com', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])
            ->assertCreated();

        $this->assertFalse(User::where('email', 'script@gmail.com')->firstOrFail()->is_admin);
    }
}
