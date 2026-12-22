<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form draws for a venue's address check (Address) and for the event URL pattern with its
 * "Update all events" (Settings > New events), and what their script is told: where each asks, and the words it
 * answers in. Validate and Accept are drawn only where a Google key is set, and View map always. The script is
 * driven in a browser by tests/Browser/ScheduleAddressCheckJourneyTest, which puts the two buttons on the page itself.
 */
class ScheduleAddressCheckFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->owner = $this->createOwner();
    }

    private function page(Role $role, array $old = []): string
    {
        $this->flushSession();
        $request = $this->actingAs($this->owner->fresh());
        if ($old) {
            $request = $request->withSession(['_old_input' => $old, 'errors' => (new ViewErrorBag)->put('default', new MessageBag(['subdomain' => ['taken']]))]);
        }

        return $request->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    private function dom(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new \DOMXPath($dom);
    }

    /** The script's data island, its escapes undone. */
    private function island(string $html): string
    {
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));

        return preg_replace_callback('/\\\\u([0-9a-f]{4})/', fn ($m) => mb_chr(hexdec($m[1])), str_replace('\/', '/', $island));
    }

    private function buttons(\DOMXPath $page): array
    {
        return array_map(fn ($button) => $button->getAttribute('id'), iterator_to_array($page->query('//*[@id="section-address"]//button[contains(@id, "_button")]'), false));
    }

    public function test_validate_and_accept_are_drawn_only_with_a_google_key(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['address1' => '1 Main St', 'city' => 'Springfield']);
        $talent = $this->createRole($this->owner, 'talent');
        $this->assertSame(['view_map_button'], $this->buttons($this->dom($this->page($venue))));

        config(['services.google.backend' => 'test-key']);
        Http::fake();
        $html = $this->page($venue);
        $page = $this->dom($html);
        $this->assertSame(['view_map_button', 'validate_button', 'accept_button'], $this->buttons($page));
        // As the journey puts them on its own page.
        foreach (['<x-secondary-button id="validate_button">{{ __("messages.validate_address") }}</x-secondary-button>', '<x-secondary-button id="accept_button" class="hidden">{{ __("messages.accept") }}</x-secondary-button>'] as $button) {
            $this->assertStringContainsString(trim(Blade::render($button)), $html);
        }

        // Each part the script writes to, empty and out of sight until it does.
        $line = $page->query('//*[@id="address_response"]')->item(0);
        $this->assertSame('', trim($line->textContent));
        $this->assertContains('hidden', explode(' ', $line->getAttribute('class')));
        $note = $page->query('//*[@id="address_note"]')->item(0);
        $this->assertSame(['', 'alert'], [trim($note->textContent), $note->getAttribute('role')]);

        $this->assertSame([], $this->buttons($this->dom($this->page($talent))), 'an event schedule has no address');
        Http::assertNothingSent();
    }

    public function test_the_script_is_told_where_to_ask_and_the_words_to_answer_in(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['address1' => '1 Main St', 'city' => 'Springfield']);
        foreach (['en', 'he'] as $language) {
            $this->owner->forceFill(['language_code' => $language])->save();
            $island = $this->island($this->page($venue));
            foreach (['searching', 'address_not_found', 'an_error_occurred', 'please_enter_address'] as $key) {
                $this->assertStringContainsString('"'.__('messages.'.$key, [], $language).'"', $island, $language.' '.$key);
            }
            $this->assertMatchesRegularExpression('/validateAddressUrl\W.*'.preg_quote(route('validate_address'), '/').'[\'"]/', $island);
            $this->assertMatchesRegularExpression('/updateAllSlugsUrl\W.*'.preg_quote(route('role.update_all_slugs', ['subdomain' => $venue->subdomain]), '/').'[\'"]/', $island);
        }
    }

    public function test_a_refused_save_comes_back_with_the_address_and_the_pattern_typed(): void
    {
        $venue = $this->createRole($this->owner, 'venue', ['address1' => '1 Main St', 'city' => 'Springfield', 'state' => 'IL', 'postal_code' => '62701', 'country_code' => 'us', 'slug_pattern' => '{event_name}']);
        $values = function (string $html) {
            $page = $this->dom($html);

            return array_map(fn ($name) => $page->query('//input[@name="'.$name.'"]')->item(0)->getAttribute('value'), ['address1', 'city', 'state', 'postal_code', 'country_code', 'slug_pattern']);
        };

        $this->assertSame(['1 Main St', 'Springfield', 'IL', '62701', 'us', '{event_name}'], $values($this->page($venue)));
        $typed = ['address1' => '2 Side St', 'city' => 'Leeds', 'state' => null, 'postal_code' => 'LS1', 'country_code' => 'gb', 'slug_pattern' => null];
        $html = $this->page($venue, $typed);
        $this->assertSame(array_map('strval', array_values($typed)), $values($html));

        // The pattern's button waits for a change, whatever came back.
        $page = $this->dom($html);
        foreach (['update-all-slugs-btn', 'update-all-slugs-result'] as $id) {
            $this->assertSame('display: none;', $page->query('//*[@id="settings-tab-events"]//*[@id="'.$id.'"]')->item(0)->getAttribute('style'));
        }
    }
}
