<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * An install with no Google keys, which is how every selfhost install starts, offers no Connect
 * button: "Connect Google Calendar" was a 500 and "Connect Google account" ended on Google's own
 * error page. It says so instead, as the Outlook panel beside it does.
 */
class GoogleNotConfiguredTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.hosted' => false, 'services.google.client_id' => null, 'services.google.client_secret' => null]);
        $this->owner = $this->createOwner();
        $this->actingAs($this->owner);
    }

    private function settings(): string
    {
        return $this->get(route('profile.edit'))->assertOk()->getContent();
    }

    public function test_settings_say_google_is_not_configured_and_offer_no_button(): void
    {
        $page = $this->settings();

        $this->assertStringContainsString(e(__('messages.google_not_configured')), $page);
        $this->assertStringContainsString(marketing_url('/docs/selfhost/google-calendar'), $page);
        $this->assertStringNotContainsString(route('auth.google.connect'), $page);
        $this->assertStringNotContainsString(route('google.calendar.redirect'), $page);

        config(['services.google.client_id' => 'client-id']);
        $page = $this->settings();

        $this->assertStringNotContainsString(e(__('messages.google_not_configured')), $page);
        $this->assertStringContainsString(route('auth.google.connect'), $page);
        $this->assertStringContainsString(route('google.calendar.redirect'), $page);
    }

    /** The keys were taken out while an account was connected: it can still be disconnected. */
    public function test_a_connection_made_before_can_still_be_ended(): void
    {
        $this->owner->forceFill(['google_token' => 'token'])->save();
        $page = $this->settings();

        $this->assertStringContainsString(route('google.calendar.disconnect'), $page);
        $this->assertStringContainsString(e(__('messages.google_not_configured')), $page);
        $this->assertStringNotContainsString(route('auth.google.connect'), $page);
    }

    public function test_the_schedule_form_leads_to_the_settings_and_not_to_google(): void
    {
        $role = $this->createRole($this->owner, 'venue');
        $page = $this->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $this->assertStringNotContainsString('/google-calendar/redirect', $page);
        $this->assertStringContainsString('#section-google-calendar', $page);
    }

    /** The address itself: an old page, a bookmark. */
    public function test_the_addresses_answer_with_the_same_sentence(): void
    {
        foreach (['google.calendar.redirect', 'google.calendar.reauthorize', 'auth.google.connect'] as $route) {
            $this->get(route($route))
                ->assertRedirect(route('profile.edit').'#section-google-calendar')
                ->assertSessionHas('error', __('messages.google_not_configured'));
        }
    }
}
