<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The sign-up page of a selfhost install: the setup wizard in two steps, the second by itself where
 * the database is already there (the Docker image), and a plain one where sign-up is open.
 */
class SelfhostSignupPageTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.hosted' => false, 'app.is_nexus' => false]);
    }

    private function wizard(): string
    {
        config(['app.is_testing' => false, 'app.url' => '']);
        $this->assertTrue(selfhost_needs_setup());

        return $this->get('http://localhost/sign_up')->assertOk()->getContent();
    }

    /** What stands in one step, by its id: the labels and the buttons. */
    private function step(string $html, string $id): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $x = new \DOMXPath($dom);
        $step = $x->query("//fieldset[@id='{$id}']")->item(0);
        $this->assertNotNull($step, $id);
        $texts = fn (string $path) => array_map(fn ($n) => trim(preg_replace('/\s+/', ' ', $n->textContent)), iterator_to_array($x->query('.'.$path, $step)));

        return ['labels' => $texts('//label'), 'submits' => $texts("//button[@type='submit']"), 'disabled' => $step->hasAttribute('disabled') && $step->hasAttribute('hidden')];
    }

    public function test_the_wizard_asks_for_the_database_first_and_then_for_the_account(): void
    {
        $html = $this->wizard();
        $database = $this->step($html, 'database-step');
        $account = $this->step($html, 'account-step');

        $this->assertSame(
            [__('messages.setup_database_name'), __('messages.setup_database_user'), __('messages.setup_database_password'), __('messages.setup_database_server'), __('messages.port')],
            $database['labels'],
        );
        $this->assertSame([[__('messages.signup_continue')], [__('messages.setup_create_site')]], [$database['submits'], $account['submits']]);
        // Until the database answers: a required field that is hidden stops a submit without a word.
        $this->assertSame([false, true], [$database['disabled'], $account['disabled']]);

        $this->assertStringContainsString(__('messages.setup_step_of', ['current' => 1, 'total' => 2]), $html);
        $this->assertStringContainsString(__('messages.setup_step_of', ['current' => 2, 'total' => 2]), $html);
        $this->assertStringContainsString(e(__('messages.setup_account_text')), $html);
        $this->assertStringContainsString('name="website"', $html);
        // Where a database is made, for whoever has none: not the page they are on already.
        $this->assertSame(2, substr_count($html, 'docs/selfhost/installation#database"'));
        $this->assertStringContainsString(json_encode(__('messages.setup_migration_interrupted', ['button' => __('messages.setup_create_site')]), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), $html);
    }

    /** What the database says is read on a page in the visitor's language, and was answered in English. */
    public function test_the_wizard_asks_in_the_language_of_the_page(): void
    {
        config(['app.is_testing' => false, 'app.url' => '']);
        $html = $this->get('http://localhost/sign_up?lang=he')->assertOk()->getContent();

        foreach (['test_database', 'sign_up/migrate'] as $address) {
            $this->assertMatchesRegularExpression('~'.preg_quote(str_replace('/', '\\/', $address), '~').'\?lang=he"~', $html);
        }
        $this->assertStringContainsString('action="'.route('sign_up', ['lang' => 'he']).'"', $html);

        $this->postJson('http://localhost/sign_up?lang=he', ['name' => 'Sam Signup', 'email' => 'sam.signup@gmail.com', 'password' => 'password-123']);
        $this->assertSame('he', app()->getLocale());
    }

    public function test_the_first_account_of_an_install_with_a_database_has_one_step(): void
    {
        config(['app.allow_registration' => false]);
        $html = $this->get('/sign_up')->assertOk()->getContent();

        $this->assertSame([__('messages.setup_create_site')], $this->step($html, 'account-step')['submits']);
        $this->assertFalse($this->step($html, 'account-step')['disabled']);
        $this->assertStringContainsString(e(__('messages.setup_account_text')), $html);
        $this->assertStringNotContainsString('database-step', $html);
        // Their first page, so it says where they are.
        $this->assertStringContainsString('class="setup-welcome', $html);
        $this->assertStringNotContainsString(__('messages.setup_step_of', ['current' => 2, 'total' => 2]), $html);
    }

    public function test_a_later_account_is_not_told_that_it_runs_the_site(): void
    {
        $this->createOwner();
        config(['app.allow_registration' => true]);

        $html = $this->get('/sign_up')->assertOk()->getContent();

        $this->assertSame([__('messages.create_account')], $this->step($html, 'account-step')['submits']);
        $this->assertStringNotContainsString(e(__('messages.setup_account_text')), $html);
        $this->assertStringContainsString(route('login'), $html);
        $this->assertStringNotContainsString('class="setup-welcome', $html);
    }

    /** Google and Facebook cannot be reached before the install has a database: the wizard is all there is. */
    public function test_somebody_who_has_an_account_is_shown_the_way_to_log_in(): void
    {
        $page = $this->get('/sign_up')->assertOk();

        $page->assertSee('id="setup-log-in"', false)->assertSee(__('messages.setup_email_help'));
        $page->assertSee('"taken":'.json_encode(__('messages.email_already_registered')), false);
    }

    public function test_a_refused_account_is_answered_in_the_language_of_the_page(): void
    {
        User::factory()->create(['email' => 'sam@example.test']);

        $this->postJson('/sign_up?lang=he', ['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'a-long-pass-9', 'terms' => 'on'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', trans('messages.email_already_registered', [], 'he'));
    }

    public function test_social_sign_up_is_offered_once_there_is_a_database(): void
    {
        config(['services.google.client_id' => 'id', 'app.allow_registration' => true]);
        $this->assertStringContainsString('data-social-login', $this->get('/sign_up')->assertOk()->getContent());

        $this->assertStringNotContainsString('<a href="'.route('auth.google'), $this->wizard());
    }

    /** The page posts with fetch, so a refusal is said in place and the passwords are still typed in. */
    public function test_a_refused_account_is_answered_by_field_and_an_accepted_one_with_where_to_go(): void
    {
        $form = ['name' => 'Sam Signup', 'email' => 'sam.signup@gmail.com', 'password' => 'short', 'terms' => '1'];

        $this->postJson('/sign_up', $form)->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertSame(0, User::count());

        $this->postJson('/sign_up', ['password' => 'password-123'] + $form)->assertOk()->assertJsonStructure(['redirect']);
        $this->assertTrue(User::sole()->isAdmin());
    }

    public function test_the_wizards_refusals_name_the_database_field_to_a_script_too(): void
    {
        config(['app.is_testing' => false, 'app.url' => '']);

        $this->postJson('http://localhost/sign_up', ['name' => 'Sam Signup', 'email' => 'sam.signup@gmail.com', 'password' => 'password-123'])
            ->assertStatus(422)->assertJsonValidationErrors(['database_host', 'database_password']);
    }

    /** A refused form that was posted without the script is kept in the session, the database's password left out. */
    public function test_the_database_password_is_not_written_to_the_session(): void
    {
        config(['app.is_testing' => false, 'app.url' => '']);

        $this->from('http://localhost/sign_up')->post('http://localhost/sign_up', ['database_name' => 'shows', 'database_password' => 'secret'])->assertSessionHasErrors(['database_host']);

        $this->assertSame(['shows', null], [session()->getOldInput('database_name'), session()->getOldInput('database_password')]);
    }
}
