<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * A custom label saved with no text is refused, and the refusal says so where it can be fixed: in
 * words (it was the raw rule, "The custom labels.venue.value field is required when custom labels is
 * present.", the same in every language) and in the Custom labels row (Customize > Custom labels),
 * which had no place for a message, so the form opened on Details and showed nothing anywhere.
 * FormKit.routeErrors() opens the tab and the row of the first message inside a `.section-content`;
 * tests/Browser/ScheduleCustomLabelsJourneyTest drives that in a browser.
 */
class ScheduleCustomLabelsMessageTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.hosted' => false]);
    }

    private function save(User $user, Role $role, array $labels): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('role.edit', ['subdomain' => $role->subdomain]))
            ->put(route('role.update', ['subdomain' => $role->subdomain]), [
                'name' => $role->name,
                'email' => $role->email,
                'timezone' => $role->timezone,
                'new_subdomain' => $role->subdomain,
                'custom_labels_submitted' => '1',
                'custom_labels' => $labels,
            ]);
    }

    public function test_an_empty_label_is_refused_in_words_that_name_it(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner, $role, ['venue' => ['value' => ''], 'tickets' => ['value' => 'Passes']])
            ->assertRedirect(route('role.edit', ['subdomain' => $role->subdomain]))
            ->assertSessionHasErrors(['custom_labels.venue.value' => __('messages.custom_label_value_required', ['label' => __('messages.venue')])]);

        $errors = session('errors')->getBag('default');
        $this->assertSame(['custom_labels.venue.value'], $errors->keys(), 'a message for the empty one only');
        $this->assertCount(1, $errors->get('custom_labels.venue.value'), 'and one, not one for each rule it fails');
        $this->assertStringNotContainsString('custom_labels', $errors->first('custom_labels.venue.value'));
        $this->assertStringNotContainsString('custom labels', $errors->first('custom_labels.venue.value'));
        $this->assertNull($role->fresh()->custom_labels, 'nothing was stored');
    }

    public function test_the_message_is_in_the_page_language(): void
    {
        $owner = $this->createOwner();
        $owner->forceFill(['language_code' => 'es'])->save();
        $role = $this->createRole($owner, 'talent');

        $this->save($owner->fresh(), $role, ['venue' => ['value' => '']]);

        app()->setLocale('es');
        $expected = __('messages.custom_label_value_required', ['label' => __('messages.venue')]);
        app()->setLocale('en');
        $this->assertNotSame(__('messages.custom_label_value_required', ['label' => __('messages.venue')]), $expected, 'fixture: Spanish is not English');
        $this->assertSame($expected, session('errors')->getBag('default')->first('custom_labels.venue.value'));
    }

    public function test_the_row_shows_the_message_where_the_form_looks_for_one(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent');
        $message = __('messages.custom_label_value_required', ['label' => __('messages.venue')]);

        $this->save($owner, $role, ['venue' => ['value' => ''], 'tickets' => ['value' => 'Passes']]);
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $start = strpos($html, 'id="customize-tab-custom-labels"');
        $this->assertNotFalse($start);
        $pane = substr($html, $start, strpos($html, '<!-- End Tab Content: Custom Labels -->', $start) - $start);
        $this->assertSame(1, substr_count($pane, e($message)), 'said once in the row (the layout lists it above the page as well)');
        $this->assertMatchesRegularExpression('/<ul class="[^"]*text-red-600[^"]*">\s*<li v-pre>'.preg_quote(e($message), '/').'<\/li>/', $pane, 'in the list FormKit.routeErrors() opens the row for');

        // Under the word's own row, which came back as it was sent.
        $row = substr($pane, strpos($pane, 'data-label-key="venue"'));
        $row = substr($row, 0, strpos($row, 'data-action="remove-custom-label"'));
        $this->assertStringContainsString('name="custom_labels[venue][value]"', $row);
        $this->assertStringContainsString(e($message), $row);
    }

    public function test_an_ordinary_load_draws_the_words_that_are_stored(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'talent', ['custom_labels' => ['venue' => ['value' => 'The hall']]]);

        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();

        $this->assertStringContainsString('data-label-key="venue"', $html);
        $this->assertStringContainsString('value="The hall"', $html);
        $this->assertStringNotContainsString('data-label-key="tickets"', $html);
    }
}
