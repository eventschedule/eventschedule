<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\View\Schedules\AddressEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Feature\Concerns\ForcesEnvironment;
use Tests\TestCase;

/**
 * The schedule form's address editor (Settings) where only hosted draws it: the three domain modes,
 * which the editor's script reads to show its parts, and the hostname's copy button, drawn with a
 * DigitalOcean app. No selfhost browser journey reaches either, so this file renders the form with
 * hosted forced the way the app boots it (the environment, not config()) and pins every attribute
 * and value their script reads; the rest of the editor is driven in a browser by
 * tests/Browser/ScheduleAddressJourneyTest.
 */
class ScheduleAddressEditorTest extends TestCase
{
    use CreatesScheduleData;
    use ForcesEnvironment;
    use RefreshDatabase;

    private const HOST = 'apps.hosting-example.test';

    protected function setUp(): void
    {
        $this->forceEnv('IS_HOSTED', 'true');
        parent::setUp();
        $this->pinAppUrl('https://eventschedule.test');
        config(['services.digitalocean.app_hostname' => self::HOST]);
    }

    private function form(User $user, string $mode): string
    {
        $role = $this->createRole($user, 'talent', ['custom_domain' => 'https://events.example.org', 'custom_domain_mode' => $mode]);

        return $this->actingAs($user)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    public function test_hosted_draws_the_three_modes_and_the_hostnames_copy_button(): void
    {
        $this->assertTrue(config('app.hosted'), 'fixture: the app was built hosted');
        $html = $this->form($this->createOwner(), 'redirect');

        $this->assertSame(3, preg_match_all('/<input type="radio" name="custom_domain_mode_choice" value="(subdomain|redirect|direct)" data-domain-mode\b[^>]*>/', $html, $m));
        $this->assertSame(['subdomain', 'redirect', 'direct'], $m[1], 'the three modes, each a radio the script reads by data-domain-mode');
        $this->assertStringContainsString('checked', $m[0][1], 'the stored mode is the one chosen');
        $this->assertStringNotContainsString('checked', $m[0][0].$m[0][2]);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="custom_domain_mode" id="custom_domain_mode" value="redirect">/', $html);

        $this->assertSame(1, preg_match_all('/<button type="button" data-action="copy-hostname"[^>]*>/', $html), 'the hostname has its copy button');
        $this->assertMatchesRegularExpression('/appHostname\b[^\n]*?\W'.preg_quote(self::HOST, '/').'\W/', $html, 'and the island hands its script the hostname');
        $this->assertSame(1, substr_count($html, 'id="subdomain-edit"'));
        $this->assertSame(1, substr_count($html, 'id="custom_domain"'));
        $this->assertSame(1, substr_count($html, 'data-domain-typed'));
        $this->assertSame(2, substr_count($html, 'data-main-address'));

        // And the script reads each of those by the name the page gives it.
        $script = ScheduleFormShellTest::formScript();
        foreach (["'[data-domain-mode]:checked'", "getElementById('custom_domain_mode')", "getElementById('custom_domain')", "'[data-main-address]:checked'", "'[data-domain-part]'", "'[data-domain-typed]'", "e.target.matches('[data-domain-mode]')", "getElementById('subdomain-edit')", "getElementById('new_subdomain')", "case 'copy-hostname':"] as $read) {
            $this->assertStringContainsString($read, $script);
        }
    }

    public function test_the_island_gives_the_address_and_the_hostname(): void
    {
        $owner = $this->createOwner();
        $html = $this->form($owner, 'redirect');
        $role = $owner->roles()->first();

        $this->assertSame(1, preg_match('/^\s*addressSetup: (\{.*\}),$/m', $html, $m), 'one island key for the address');
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['appHostname' => self::HOST, 'scheduleUrl' => $role->getGuestUrl(true)], $setup);

        $module = file_get_contents(resource_path('js/pages/role-edit/schedule-url.js'));
        preg_match_all('/\bsetup\.([A-Za-z_]+)/', $module, $read);
        $this->assertSame(['appHostname', 'scheduleUrl'], array_values(array_unique($read[1])), 'the module reads what the island gives, and both');
        $this->assertSame('', (new AddressEditor(new Role))->setup()['scheduleUrl'], 'a schedule not saved yet has no address to copy');
        config(['services.digitalocean.app_hostname' => null]);
        $this->assertSame('', (new AddressEditor($role))->setup()['appHostname'], 'no app, no hostname: an empty string, as the page printed it');
    }

    public function test_without_a_digitalocean_app_there_is_no_direct_mode_or_hostname(): void
    {
        config(['services.digitalocean.app_hostname' => null]);
        $html = $this->form($this->createOwner(), 'redirect');

        $this->assertSame(2, preg_match_all('/name="custom_domain_mode_choice"/', $html));
        $this->assertStringNotContainsString('data-action="copy-hostname"', $html);
    }

    public function test_selfhost_draws_no_mode_buttons(): void
    {
        config(['app.hosted' => false]);
        $html = $this->form($this->createOwner(), 'direct');

        $this->assertStringNotContainsString('data-domain-mode', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" name="custom_domain_mode" id="custom_domain_mode" value="direct">/', $html, 'the stored mode rides in the hidden field the script reads instead');
    }
}
