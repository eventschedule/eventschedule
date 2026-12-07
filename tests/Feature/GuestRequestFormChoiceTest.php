<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * Which form a visitor who submits without an account is given, when the owner chose "AI import".
 *
 * Until 2026-12 a selfhost install with no AI key showed such a visitor the operator's "Setup
 * Required: Gemini API Key" steps, and a visitor with no flyer and nothing to paste had only the AI
 * box. Now the booking form stands in where there is no key, and the AI box links to it.
 */
class GuestRequestFormChoiceTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function aiImportCurator(array $attributes = []): Role
    {
        return $this->createRole($this->createOwner(), 'curator', array_merge([
            'accept_requests' => true,
            'require_account' => false,
            'event_request_form' => 'import',
        ], $attributes));
    }

    public function test_with_no_ai_key_the_router_sends_a_visitor_to_the_booking_form(): void
    {
        config(['services.google.gemini_key' => null, 'services.openai.api_key' => null]);
        $role = $this->aiImportCurator();

        $this->get(route('role.request', ['subdomain' => $role->subdomain]))
            ->assertRedirect(route('event.booking_request', ['subdomain' => $role->subdomain]));

        $this->get(route('event.guest_import', ['subdomain' => $role->subdomain]))
            ->assertRedirect(route('role.request', ['subdomain' => $role->subdomain]));

        $this->get(route('event.booking_request', ['subdomain' => $role->subdomain]))
            ->assertOk()
            ->assertDontSee('Gemini API Key');
    }

    public function test_with_an_ai_key_the_box_is_offered_and_links_to_the_booking_form(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        $role = $this->aiImportCurator();

        $this->get(route('role.request', ['subdomain' => $role->subdomain]))
            ->assertRedirect(route('event.guest_import', ['subdomain' => $role->subdomain]));

        $this->get(route('event.guest_import', ['subdomain' => $role->subdomain]))
            ->assertOk()
            ->assertSee(__('messages.drag_drop_image_or_type_text'))
            ->assertSee(__('messages.fill_in_details_yourself'))
            ->assertSee(route('event.booking_request', ['subdomain' => $role->subdomain]), false);

        // The link opens: the booking form is offered beside the AI box.
        $this->get(route('event.booking_request', ['subdomain' => $role->subdomain]))->assertOk();
    }

    public function test_a_schedule_that_requires_an_account_still_never_shows_the_booking_form(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        $role = $this->aiImportCurator(['require_account' => true]);

        $this->get(route('event.booking_request', ['subdomain' => $role->subdomain]))->assertNotFound();
    }

    public function test_the_schedule_form_says_ai_import_needs_a_key_only_when_there_is_none(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'curator', ['accept_requests' => true, 'require_account' => false]);

        config(['services.google.gemini_key' => null, 'services.openai.api_key' => null]);
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertOk()
            ->assertSee(__('messages.ai_import_needs_key'))
            ->getContent();

        // In the panel every warning of the portal stands in, not in amber text.
        $before = substr($html, 0, strpos($html, e(__('messages.ai_import_needs_key'))));
        $this->assertStringContainsString('border-amber-200 dark:border-amber-700 rounded-lg p-3', substr($before, -1000));

        config(['services.google.gemini_key' => 'test-key']);
        $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertOk()
            ->assertDontSee(__('messages.ai_import_needs_key'));
    }

    public function test_an_editor_previewing_the_form_sees_what_a_visitor_gets(): void
    {
        config(['services.google.gemini_key' => 'test-key']);
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'curator', [
            'accept_requests' => true,
            'require_account' => true,
            'event_request_form' => 'import',
        ]);

        // Without the flag an editor is sent to their own Add event form, as before.
        $this->actingAs($owner)->get(route('role.request', ['subdomain' => $role->subdomain]))
            ->assertRedirectContains('/add-event');

        $this->actingAs($owner)->get(route('role.request', ['subdomain' => $role->subdomain, 'preview' => 1]))
            ->assertRedirect(route('event.guest_submit', ['subdomain' => $role->subdomain]));

        $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertOk()
            ->assertSee(__('messages.preview_request_form'))
            ->assertSee(route('role.request', ['subdomain' => $role->subdomain, 'preview' => 1]), false);
    }
}
