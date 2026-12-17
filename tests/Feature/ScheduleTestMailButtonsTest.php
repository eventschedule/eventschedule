<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\View\Schedules\TestMailButtons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\TestCase;

/**
 * The schedule form's two test mail buttons: "Send test email" under Integrations > Email settings,
 * drawn on hosted only and only for a saved schedule, and "Send test feedback email" under
 * Engagement > Feedback. The first is out of every selfhost browser journey's reach, so this file
 * renders the form with hosted forced the way the app boots it (the environment, not config()) and
 * pins every id, address and word its script reads; the second is driven in a browser by
 * tests/Browser/ScheduleTestMailJourneyTest.
 */
class ScheduleTestMailButtonsTest extends TestCase
{
    use CreatesScheduleData;
    use ForcesEnvironment;
    use RefreshDatabase;

    /** Every element the two buttons' script finds by id. */
    private const EMAIL_IDS = [
        'send-test-email-btn', 'test-email-result', 'email_settings_from_address', 'email_settings_host',
        'email_settings_port', 'email_settings_encryption', 'email_settings_username', 'email_settings_password',
        'email_settings_from_name',
    ];

    private const FEEDBACK_IDS = ['send-test-feedback-btn', 'test-feedback-result'];

    protected function setUp(): void
    {
        // Before the app is built, so routes, providers and the view all see a hosted install.
        $this->forceEnv('IS_HOSTED', 'true');
        parent::setUp();
        $this->pinAppUrl('https://eventschedule.test');
    }

    private function form(User $user, Role $role): string
    {
        return $this->actingAs($user)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    /** The tag that carries an id, whole. */
    private function tag(string $html, string $id): string
    {
        $this->assertSame(1, preg_match_all('/<[a-z]+\b[^>]*\bid="'.preg_quote($id, '/').'"[^>]*>/', $html, $m), "one element with id {$id}");

        return $m[0][0];
    }

    public function test_hosted_draws_the_test_email_button_with_everything_its_script_reads(): void
    {
        $this->assertTrue(config('app.hosted'), 'fixture: the app was built hosted');
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $html = $this->form($owner, $role);

        foreach (array_merge(self::EMAIL_IDS, self::FEEDBACK_IDS) as $id) {
            $this->tag($html, $id);
        }

        $button = $this->tag($html, 'send-test-email-btn');
        $this->assertStringStartsWith('<button', $button);
        $this->assertStringContainsString('type="button"', $button, 'a button that would submit the form saves it instead');
        $this->assertMatchesRegularExpression('/<button\b[^>]*id="send-test-email-btn"[^>]*>\s*'.preg_quote(e(__('messages.send_test_email')), '/').'\s*<\/button>/', $html, 'its words are the ones it is given back after a send');
        $this->assertSame('<div id="test-email-result" class="mt-2 hidden">', $this->tag($html, 'test-email-result'));
        $this->assertStringContainsString('name="email_settings[from_address]"', $this->tag($html, 'email_settings_from_address'));

        $feedback = $this->tag($html, 'send-test-feedback-btn');
        $this->assertStringStartsWith('<button type="button"', $feedback);
        $this->assertSame('<div id="test-feedback-result" class="mt-2 hidden">', $this->tag($html, 'test-feedback-result'));

        // The addresses the two post to, each the schedule's own.
        foreach (['role.test_email', 'role.test_feedback_email'] as $name) {
            $address = route($name, ['subdomain' => $role->subdomain]);
            $this->assertStringContainsString(str_replace('/', '\\/', $address), $html, "{$name} is in the island, as JSON writes it");
        }
        $this->assertSame(url('/'.$role->subdomain.'/test-email'), route('role.test_email', ['subdomain' => $role->subdomain]));

        // And the script reads every one of those ids.
        $script = ScheduleFormShellTest::formScript();
        foreach (array_merge(self::EMAIL_IDS, self::FEEDBACK_IDS) as $id) {
            $this->assertStringContainsString("getElementById('{$id}')", $script, "the form's script finds {$id}");
        }
    }

    public function test_the_test_email_button_is_hosted_only(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        config(['app.hosted' => false]);
        $html = $this->form($owner, $role);
        $this->assertStringNotContainsString('id="send-test-email-btn"', $html, 'selfhost has no Email settings row');
        $this->assertStringContainsString('id="send-test-feedback-btn"', $html, 'the feedback button is on every install');
    }

    public function test_the_island_gives_the_buttons_their_addresses_token_question_and_words(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $html = $this->form($owner, $role);

        $this->assertSame(1, preg_match('/^\s*testMailSetup: (\{.*\}),$/m', $html, $m), 'one island key for the two buttons');
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(route('role.test_email', ['subdomain' => $role->subdomain]), $setup['testEmailUrl']);
        $this->assertSame(route('role.test_feedback_email', ['subdomain' => $role->subdomain]), $setup['testFeedbackUrl']);
        $this->assertSame(1, preg_match('/<meta name="csrf-token" content="([^"]+)"/', $html, $token));
        $this->assertSame($token[1], $setup['csrfToken']);
        $this->assertSame(__('messages.feedback_test_confirm', ['email' => $owner->email]), $setup['feedbackTestConfirm'], 'the question names the person signed in, who the mail goes to');
        $this->assertSame([
            'please_enter_from_address_u' => __('messages.please_enter_from_address'),
            'invalid_email_address_u' => __('messages.invalid_email_address'),
            'sending_u' => __('messages.sending'),
            'send_test_email_u' => __('messages.send_test_email'),
            'test_email_sent_u' => __('messages.test_email_sent'),
            'failed_to_send_test_email_u' => __('messages.failed_to_send_test_email'),
            'test_email_failed' => __('messages.test_email_failed'),
        ], $setup['t']);
        $this->assertNotSame($setup['t']['test_email_failed'], $setup['t']['failed_to_send_test_email_u'], 'fixture: the two buttons say failure in different words');

        // Every name the module reads is one the island gives.
        $module = file_get_contents(resource_path('js/pages/role-edit/test-mail.js'));
        preg_match_all('/\bsetup\.(?!t\.)([A-Za-z_]+)/', $module, $read);
        $this->assertSame([], array_values(array_diff(array_unique($read[1]), array_keys($setup))));
        preg_match_all('/\bsetup\.t\.([A-Za-z_]+)/', $module, $words);
        $this->assertSame([], array_values(array_diff(array_unique($words[1]), array_keys($setup['t']))));
        $this->assertCount(7, array_unique($words[1]), 'every word is read');

        // And the entry wires the hosted button, which no selfhost journey can press: each init from a
        // DOMContentLoaded handler of its own, the test email's first, as the two handlers stood.
        $entry = file_get_contents(resource_path('js/pages/role-edit.js'));
        $this->assertStringContainsString(
            "document.addEventListener('DOMContentLoaded', function() {\n    initTestEmail(RoleEditConfig.testMailSetup);\n});\n\n"
            ."// Test feedback email functionality\ndocument.addEventListener('DOMContentLoaded', function() {\n    initTestFeedback(RoleEditConfig.testMailSetup);\n});",
            $entry
        );
    }

    public function test_a_schedule_not_saved_yet_gives_neither_button_an_address(): void
    {
        $owner = $this->createOwner();
        $setup = (new TestMailButtons(new Role, $owner))->setup();

        $this->assertNull($setup['testEmailUrl']);
        $this->assertNull($setup['testFeedbackUrl']);
    }
}
