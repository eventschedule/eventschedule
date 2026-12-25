<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Tests\TestCase;

/**
 * Accepting the terms is a legal record, and until now it was checked and then thrown away.
 *
 * RegisteredUserController::store() validates `terms => accepted` on hosted and wrote the answer
 * nowhere, so the app could not say who had agreed to what or when. SocialAuthController did not
 * ask at all, and that path is roughly half of all accounts.
 */
class SignupConsentRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_hosted_signup_records_when_consent_was_given(): void
    {
        config(['app.hosted' => true]);

        $this->post(route('sign_up'), [
            'name' => 'Test Person',
            'email' => 'organizer@eventschedule-test.org',
            'password' => 'correct-horse-battery',
            'terms' => '1',
        ]);

        $user = User::where('email', 'organizer@eventschedule-test.org')->first();

        $this->assertNotNull($user, 'the account was not created');
        $this->assertNotNull($user->terms_accepted_at, 'consent was validated and then discarded');
    }

    /**
     * Null has to keep meaning "not recorded", not "declined".
     *
     * `terms` is only required on hosted - on selfhost the first account is the operator
     * installing their own software, and a missing field there is a failed install rather than a
     * missing consent.
     */
    public function test_a_selfhost_signup_records_nothing(): void
    {
        config(['app.hosted' => false]);

        $this->post(route('sign_up'), [
            'name' => 'Operator',
            'email' => 'operator@eventschedule-test.org',
            'password' => 'correct-horse-battery',
        ]);

        $user = User::where('email', 'operator@eventschedule-test.org')->first();

        $this->assertNotNull($user);
        $this->assertNull($user->terms_accepted_at);
    }

    /**
     * The column is not fillable, so a request cannot assert its own consent date.
     *
     * Consent is written by the two controllers that collect it. Without this, posting
     * terms_accepted_at alongside the form would let the client choose the record.
     */
    public function test_consent_cannot_be_mass_assigned(): void
    {
        $forged = now()->subYears(5);

        $user = User::create([
            'name' => 'Test Person',
            'email' => 'forged@eventschedule-test.org',
            'password' => 'x',
            'terms_accepted_at' => $forged,
        ]);

        $this->assertNull($user->fresh()->terms_accepted_at);
    }

    /**
     * The consent checkbox has to LINK to what is being accepted.
     *
     * register.blade.php resolves it with str_replace([':terms', ':privacy'], ...), so a locale
     * whose translation names different placeholders renders the literal text and no links at all.
     * Estonian did exactly that in both consent strings, on hosted and on selfhost.
     */
    public function test_every_locale_uses_the_placeholders_the_view_replaces(): void
    {
        foreach (array_keys(config('app.supported_languages')) as $locale) {
            $strings = require base_path('resources/lang/'.$locale.'/messages.php');

            $this->assertStringContainsString(':terms', $strings['i_accept_the_terms_and_privacy'], $locale);
            $this->assertStringContainsString(':privacy', $strings['i_accept_the_terms_and_privacy'], $locale);
            $this->assertStringContainsString(':terms', $strings['i_accept_the_terms'], $locale);
            $this->assertStringContainsString(':terms', $strings['by_continuing_you_accept'], $locale);
            $this->assertStringContainsString(':privacy', $strings['by_continuing_you_accept'], $locale);
        }
    }

    /**
     * The rendered consent line must contain two real links, in every locale.
     *
     * This covers the HOSTED line only, which uses by_continuing_you_accept. The selfhost row
     * is a different key and cannot be reached from here, because closing registration means
     * app.hosted = false, which routes/web.php reads at boot. That one is covered by the
     * placeholder test above - and it is the one Hebrew was broken in.
     */
    public function test_the_consent_row_renders_links_in_every_locale(): void
    {
        foreach (array_keys(config('app.supported_languages')) as $locale) {
            config(['app.hosted' => true, 'app.is_testing' => false]);
            app()->setLocale($locale);

            $html = $this->get(app_url('/sign_up'))->getContent();

            $this->assertMatchesRegularExpression(
                '/<p class="auth-split-terms" data-terms-line>\s*(?:(?!<\/p>).)*?<a href="[^"]+"(?:(?!<\/p>).)*?<a href="[^"]+"/s',
                $html,
                $locale.' renders a consent line that does not link both documents'
            );
        }
    }

    /** A new Google account is a moment of consent, and recorded as one. */
    public function test_a_new_google_account_records_consent(): void
    {
        config(['app.hosted' => true]);

        $this->completeGoogleSignIn('googler@eventschedule-test.org', 'google-oauth-consent-1');

        $user = User::where('email', 'googler@eventschedule-test.org')->first();

        $this->assertNotNull($user);
        $this->assertNotNull($user->terms_accepted_at);
    }

    /**
     * Linking Google to an account that already exists is not.
     *
     * The stamp belongs on the new-account branch only. Put it on the shared path and every
     * existing user who connects Google silently acquires a consent date they never gave, which
     * is worse than having none.
     */
    public function test_linking_google_to_an_existing_account_records_nothing(): void
    {
        config(['app.hosted' => true]);

        $existing = User::factory()->create([
            'email' => 'linker@eventschedule-test.org',
            'password' => null,
            'google_oauth_id' => null,
            'terms_accepted_at' => null,
        ]);

        $this->completeGoogleSignIn('linker@eventschedule-test.org', 'google-oauth-link-1');

        $this->assertNotNull($existing->fresh()->google_oauth_id, 'the accounts were not linked, so this proves nothing');
        $this->assertNull($existing->fresh()->terms_accepted_at);
    }

    private function completeGoogleSignIn(string $email, string $googleId): void
    {
        $socialUser = \Mockery::mock(\Laravel\Socialite\Two\User::class);
        $socialUser->shouldReceive('getId')->andReturn($googleId);
        $socialUser->shouldReceive('getEmail')->andReturn($email);
        $socialUser->shouldReceive('getName')->andReturn('Test Person');
        $socialUser->shouldReceive('getAvatar')->andReturn(null);
        $socialUser->user = ['locale' => 'en'];

        $provider = \Mockery::mock(Provider::class);
        $provider->shouldReceive('redirectUrl')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($socialUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'));
    }

    /**
     * The Google button creates accounts from /login too - SocialAuthController does not know
     * which page sent the visitor - so the disclosure has to be on both.
     */
    public function test_both_auth_pages_state_the_terms_beside_the_google_button(): void
    {
        foreach (['/sign_up', '/login'] as $path) {
            config(['app.hosted' => true, 'app.is_testing' => false, 'services.google.client_id' => 'x']);

            $html = $this->get(app_url($path))->getContent();

            $this->assertStringContainsString(policy_url('terms'), $html, $path);
            $this->assertStringContainsString(policy_url('privacy'), $html, $path);
        }
    }

    /**
     * One line covers every way in: the owner retired the email path's tick box on 2026-12-25.
     * It is on the page once, under the button both steps end in, and nothing asks for a tick.
     */
    public function test_one_line_under_the_button_covers_email_and_google_alike(): void
    {
        config(['app.hosted' => true, 'app.is_testing' => false, 'services.google.client_id' => 'x']);

        $line = str_replace([':terms', ':privacy'], [__('messages.terms_of_service'), __('messages.privacy_policy')], __('messages.by_continuing_you_accept'));

        foreach (['/sign_up' => 'id="create-account-btn"', '/login' => 'id="login-btn"'] as $path => $button) {
            $html = $this->get(app_url($path))->assertOk()->getContent();

            $this->assertSame(1, preg_match_all('/<p class="auth-split-terms" data-terms-line>(.*?)<\/p>/s', $html, $found, PREG_OFFSET_CAPTURE), $path);
            $this->assertSame($line, trim(preg_replace('/\s+/', ' ', strip_tags($found[1][0][0]))), $path);
            $this->assertGreaterThan(strpos($html, $button), $found[1][0][1], $path.': the line is not under the button');
            $this->assertStringNotContainsString('type="checkbox" value="1" required', $html);
            $this->assertStringNotContainsString('id="terms"', $html, $path);
        }
    }

    /**
     * The form says what the line says: store() still refuses a sign-up without `terms`, and
     * records terms_accepted_at from it, so both posts (the script's and a plain one) carry it.
     */
    public function test_the_form_carries_the_acceptance_the_server_records(): void
    {
        config(['app.hosted' => true, 'app.is_testing' => false]);

        $html = $this->get(app_url('/sign_up'))->getContent();

        $this->assertSame(1, preg_match('/<form method="POST" action="[^"]*sign_up"[^>]*>(.*?)<\/form>/s', $html, $form));
        $this->assertSame(1, substr_count($form[1], '<input type="hidden" name="terms" value="1">'));
        $this->assertStringContainsString('new FormData(form)', $html);
        $this->assertStringNotContainsString('requireTerms', $html);
    }

    /** Google first, then the address, the news box, Continue: the order the page is read in. */
    public function test_the_first_step_reads_google_address_news_continue(): void
    {
        config(['app.hosted' => true, 'app.is_testing' => false, 'services.google.client_id' => 'x']);

        $html = $this->get(app_url('/sign_up'))->getContent();

        $order = array_map(fn (string $id) => strpos($html, 'id="'.$id.'"'), ['google-signup-section', 'email', 'name', 'password', 'product-updates-field', 'send-code-btn', 'create-account-btn']);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);

        // Still the objection it was, and still unticked: news is on unless somebody says no.
        $this->assertMatchesRegularExpression('/<input id="no_product_updates" name="no_product_updates" type="checkbox" value="1"\s+class/', $html);
    }
}
