<?php

namespace Tests\Feature;

use App\Http\Controllers\SupportChatController;
use App\Models\BackupJob;
use App\Models\LegalDocument;
use App\Models\User;
use App\Services\Admin\AdminAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What people are told, and who may see what: the privacy policy's provider schedule follows the
 * install's config, guests are told who receives their details, a sign-up code request does not
 * reveal whose address it is, and hosted admins use 2FA.
 */
class GdprNoticesTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** A provider row appears exactly when this install can send that provider data. */
    public function test_the_privacy_policy_lists_a_provider_only_where_it_is_configured(): void
    {
        config(['services.onesignal.app_id' => null, 'services.onesignal.rest_api_key' => null, 'services.twilio.sid' => null]);
        $this->get('/privacy')->assertOk()->assertDontSee('>OneSignal<', false)->assertDontSee('>Twilio<', false);

        config(['services.onesignal.app_id' => 'app', 'services.onesignal.rest_api_key' => 'key', 'services.twilio.sid' => 'sid']);
        $this->get('/privacy')->assertOk()->assertSee('>OneSignal<', false)->assertSee('>Twilio<', false);
    }

    public function test_the_privacy_policy_carries_a_date_and_the_rights(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('Last updated')
            ->assertSee('id="your-rights"', false)
            ->assertSee('id="retention"', false)
            ->assertSee('Download my data');
    }

    public function test_checkout_tells_a_guest_who_receives_their_details(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Harbour Hall']);
        $event = $this->createEvent($role, ['creator_role_id' => $role->id, 'tickets_enabled' => true]);
        $this->createTicket($event, ['price' => 10]);

        $this->get($this->guestEventUrl($role, $event))->assertOk()
            ->assertSee(__('messages.guest_privacy_note', ['schedule' => 'Harbour Hall']));
    }

    /** Asking for a code to an address must not say whose it is. */
    public function test_a_code_request_does_not_return_a_stub_accounts_name(): void
    {
        User::factory()->create(['email' => 'buyer@example.com', 'name' => 'Private Person', 'password' => null]);

        $response = $this->postJson(route('sign_up.send_code'), ['email' => 'buyer@example.com']);

        $this->assertStringNotContainsString('Private Person', (string) $response->getContent());
    }

    /**
     * A selfhosted install that collects data still points its visitors at eventschedule.com's
     * policy until the operator writes one: the admin dashboard says so until they do.
     */
    public function test_a_selfhost_install_without_its_own_privacy_policy_is_told_to_publish_one(): void
    {
        config(['app.is_nexus' => false, 'app.cookie_consent_banner' => true]);
        AdminAlertService::flush();

        $types = fn () => AdminAlertService::items()->pluck('type')->all();
        $this->assertContains('privacy_policy_missing', $types());

        LegalDocument::create(['type' => 'privacy', 'content' => '## Our policy']);
        AdminAlertService::flush();
        $this->assertNotContains('privacy_policy_missing', $types());

        config(['app.is_nexus' => true]);
        LegalDocument::query()->delete();
        AdminAlertService::flush();
        $this->assertNotContains('privacy_policy_missing', $types(), 'the nexus publishes the built-in policy itself');
    }

    public function test_hosted_admins_must_turn_on_two_factor(): void
    {
        config(['auth.admin_requires_two_factor' => true]);
        $admin = $this->createOwner(admin: true);

        $this->actingAs($admin)->get('/admin/dashboard')
            ->assertRedirect(route('profile.edit').'#section-two-factor');

        $admin->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();

        $response = $this->actingAs($admin->fresh())->get('/admin/dashboard');
        $this->assertNotSame(route('profile.edit').'#section-two-factor', $response->headers->get('Location'));
    }

    /**
     * The support-chat presence routes sit outside the admin middleware and return visitors'
     * names and message previews, so they must not be the way around the 2FA rule.
     */
    public function test_support_presence_refuses_an_admin_without_two_factor_where_it_is_required(): void
    {
        config(['auth.admin_requires_two_factor' => true]);
        $admin = $this->createOwner(admin: true);
        $this->actingAs($admin);

        try {
            app(SupportChatController::class)->presencePing(request());
            $this->fail('presence answered an admin without two-factor authentication');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /** GDPR Art. 7(3): withdrawing must be as easy as giving, on the pages that ask. */
    public function test_the_cookie_banner_can_be_reopened_from_the_sign_in_pages_but_not_by_an_admin(): void
    {
        config(['services.google.analytics' => 'G-TEST123']);

        $this->get('/login')->assertOk()->assertSee('data-cookie-consent-reopen', false);

        // No banner is rendered for an admin, so a reopen control would do nothing.
        $admin = $this->createOwner(admin: true);
        $html = $this->actingAs($admin)->get(route('profile.edit'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<div data-cookie-consent\s/', $html);
        $this->assertStringNotContainsString('data-cookie-consent-reopen', $html);
    }

    /**
     * The marketing footer's four columns are curated by hand and hold five links each. The
     * control that reopens the banner used to be a sixth entry under Company; it now stands
     * beside the copyright line, still at the foot of every marketing page, which is what the
     * privacy policy ("at the bottom of the page") and the selfhost guide ("in the footer") say.
     */
    public function test_the_marketing_footer_reopens_the_banner_from_its_last_line_not_from_a_column(): void
    {
        config(['services.google.analytics' => 'G-TEST123']);

        $html = $this->get('/about')->assertOk()->getContent();
        $footer = substr($html, strrpos($html, '<footer'));
        $bar = strpos($footer, 'Bottom Bar');
        $this->assertNotFalse($bar, 'the footer no longer marks where its link columns end');

        $columns = substr($footer, 0, $bar);
        $this->assertStringNotContainsString('data-cookie-consent-reopen', $columns,
            'the cookie control is back among the footer links, which makes one column longer than the rest');
        $this->assertSame(1, substr_count(substr($footer, $bar), 'data-cookie-consent-reopen'),
            'a marketing page that shows the banner must be able to reopen it (GDPR Art. 7(3))');

        foreach (['Product', 'Deploy', 'Company'] as $heading) {
            $this->assertSame(1, preg_match('#<h3[^>]*>'.$heading.'</h3>\s*<ul[^>]*>(.*?)</ul>#s', $columns, $match), "the {$heading} column is gone");
            $this->assertSame(5, substr_count($match[1], '<li>'), "the {$heading} column no longer holds five links");
        }

        // Where no banner is shown there is nothing to reopen, and no dead control.
        config(['services.google.analytics' => null]);
        if (! cookie_banner_required()) {
            $this->assertStringNotContainsString('data-cookie-consent-reopen', $this->get('/')->assertOk()->getContent());
        }
    }

    /** And so can the pages of the daylight look, whose footer is their own. */
    public function test_the_daylight_footer_reopens_the_banner(): void
    {
        config(['services.google.analytics' => 'G-TEST123']);

        foreach (['/', '/pricing'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, substr_count(substr($html, strrpos($html, '<footer')), 'data-cookie-consent-reopen'), $path);
        }
    }

    /** ?graphic=1 is turned into an image by a headless browser that can never answer a banner. */
    public function test_a_rendered_graphic_carries_no_banner_and_no_legal_pill(): void
    {
        config(['services.google.analytics' => 'G-TEST123']);
        $role = $this->createRole($this->createOwner());

        $page = $this->get(route('role.view_guest', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $this->assertStringContainsString('data-cookie-consent-reopen', $page, 'the ordinary page has both');

        $graphic = $this->get(route('role.view_guest', ['subdomain' => $role->subdomain, 'graphic' => 1]))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-cookie-consent-reopen', $graphic);
        $this->assertDoesNotMatchRegularExpression('/<div data-cookie-consent\s/', $graphic);
        $this->assertMatchesRegularExpression('/<div data-cookie-consent\s/', $page, 'the ordinary page renders the banner');
    }

    /**
     * The export is delivered only as an emailed link, so an install whose mailer writes to the
     * log offers no button and refuses the request.
     */
    public function test_download_my_data_is_not_offered_where_mail_cannot_be_sent(): void
    {
        config(['app.hosted' => false, 'mail.default' => 'log']);
        $user = $this->createOwner();

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertDontSee('action="'.route('profile.data_export').'"', false);

        $this->actingAs($user)->post(route('profile.data_export'))->assertSessionHas('error');
        $this->assertSame(0, BackupJob::where('user_id', $user->id)->where('type', 'personal')->count());
    }
}
