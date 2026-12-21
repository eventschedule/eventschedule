<?php

namespace Tests\Browser;

use App\Models\Event;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * The schedule form's Merge venue section, drawn for a venue nobody has claimed when the person editing
 * it runs another venue: Merge asks for a venue first, then asks the server what the merge would move
 * and puts that in its question (the events, both names, and the events the two already share), and
 * merges only on yes; a refusal or a failure is said in a message.
 */
class ScheduleMergeVenueJourneyTest extends DuskTestCase
{
    use DatabaseTruncation;

    private User $owner;

    private Role $source;

    private Role $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->source = $this->venue('oldhall', 'Old Hall', null);
        $this->target = $this->venue('newhall', 'New Hall', now());
        $this->venue('otherhall', 'Other Hall', now());

        // Three events on the old hall, one of them on the new hall too.
        foreach (['One', 'Two', 'Three'] as $i => $name) {
            $event = new Event;
            $event->forceFill(['name' => $name, 'slug' => strtolower($name), 'user_id' => $this->owner->id, 'creator_role_id' => $this->source->id, 'starts_at' => now()->addDays($i + 3)->format('Y-m-d H:i:s'), 'duration' => 2])->save();
            $event->roles()->attach($this->source->id, ['is_accepted' => true]);
            if ($i === 2) {
                $event->roles()->attach($this->target->id, ['is_accepted' => true]);
            }
        }
    }

    private function venue(string $sub, string $name, $verified): Role
    {
        $venue = new Role;
        $venue->forceFill([
            'subdomain' => $sub, 'user_id' => $this->owner->id, 'type' => 'venue', 'name' => $name,
            'email' => $sub.'@gmail.com', 'timezone' => 'America/New_York', 'email_verified_at' => $verified,
            'address1' => '1 Main Street', 'city' => 'Springfield', 'country_code' => 'us',
        ])->save();
        $venue->users()->attach($this->owner->id, ['level' => 'owner']);

        return $venue->fresh();
    }

    private function open(Browser $browser): void
    {
        $browser->script('window._skipUnsavedWarning = true;');
        $browser->loginAs($this->owner)
            ->visit('/oldhall/edit?visit='.uniqid().'#section-merge')
            ->waitFor('#edit-form', 15)
            ->waitUntil('window.FormKit !== undefined && window.FormSaveBar !== undefined && window.FormKit.isArmed()', 15)
            ->pause(150);
        // Every message and question is written down; a question is answered as told; every request
        // is written down and passed on, unless an answer is set for it.
        $browser->script('
            window._skipUnsavedWarning = true;
            window.__said = []; window.__asked = []; window.__answer = false; window.__fetched = []; window.__reply = null;
            window.alert = function (message) { window.__said.push(message); };
            window.confirm = function (message) { window.__asked.push(message); return window.__answer; };
            var realFetch = window.fetch;
            window.fetch = function (url, options) {
                window.__fetched.push(String(url) + " " + JSON.stringify(options || {}));
                if (window.__reply === "throw") { return Promise.reject(new Error("offline")); }
                if (window.__reply) { var r = window.__reply; return Promise.resolve(new Response(JSON.stringify(r.body), { status: r.status, headers: { "Content-Type": "application/json" } })); }
                return realFetch.apply(this, arguments);
            };
        ');
    }

    private function js(Browser $browser, string $expression)
    {
        return $browser->script('return '.$expression.';')[0];
    }

    private function choose(Browser $browser, string $value): void
    {
        $browser->script('var el = document.getElementById("merge_target_subdomain"); el.value = '.json_encode($value).'; el.dispatchEvent(new Event("change", { bubbles: true }));');
        $browser->pause(100);
    }

    private function merge(Browser $browser): void
    {
        $browser->script('document.getElementById("merge-venue-button").click();');
        $browser->pause(900);
    }

    /** The question: the number of events and both names, wherever the sentence names them. */
    private function question(string $count, string $source, string $target): string
    {
        return strtr(__('messages.confirm_merge_venue'), [':count' => $count, ':source' => $source, ':target' => $target]);
    }

    private function seen(Browser $browser): array
    {
        return $this->js($browser, '{ said: window.__said.slice(), asked: window.__asked.slice(), fetched: window.__fetched.slice() }');
    }

    public function test_merge_asks_for_a_venue_then_asks_with_what_it_would_move(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->assertSame('', $this->js($browser, 'document.getElementById("merge_target_subdomain").value'), 'no venue suggested for another name');

            // No venue chosen: said so, nothing asked of the server.
            $this->merge($browser);
            $this->assertEquals(['said' => [__('messages.please_select')], 'asked' => [], 'fetched' => []], $this->seen($browser));

            // A venue chosen: the server is asked what would move, and the question says it.
            $this->choose($browser, 'newhall');
            $this->merge($browser);
            $seen = $this->seen($browser);
            $this->assertCount(1, $seen['fetched']);
            $this->assertSame(route('role.merge_preview', ['subdomain' => 'oldhall']).'?target_subdomain=newhall {"headers":{"Accept":"application/json"}}', $seen['fetched'][0]);
            $question = $this->question('3', 'Old Hall', 'New Hall')
                ."\n\n".str_replace(':count', '1', __('messages.merge_overlap_warning'));
            $this->assertSame([$question], $seen['asked']);
            $this->assertSame([__('messages.please_select')], $seen['said']);

            // Said no: nothing merged, still here.
            $this->assertStringEndsWith('/oldhall/edit', parse_url($browser->driver->getCurrentURL(), PHP_URL_PATH));
            $this->assertFalse((bool) $this->source->fresh()->is_deleted);

            // A venue with no shared events: no second paragraph; an address-like name is escaped
            // in the request.
            $this->choose($browser, 'otherhall');
            $this->merge($browser);
            $seen = $this->seen($browser);
            $this->assertStringEndsWith('?target_subdomain=otherhall {"headers":{"Accept":"application/json"}}', $seen['fetched'][1]);
            $this->assertSame($this->question('3', 'Old Hall', 'Other Hall'), $seen['asked'][1]);
            $browser->script('var o = document.createElement("option"); o.value = "a b&c"; document.getElementById("merge_target_subdomain").appendChild(o);');
            $browser->script('window.__reply = { status: 200, body: { event_count: 0, source_name: "S", target_name: "T", overlap_count: 0 } };');
            $this->choose($browser, 'a b&c');
            $this->merge($browser);
            $this->assertStringEndsWith('?target_subdomain=a%20b%26c {"headers":{"Accept":"application/json"}}', $this->seen($browser)['fetched'][2]);

            // Names are written as they are, whatever they hold, and one never fills in for another.
            $browser->script('window.__reply = { status: 200, body: { event_count: 2, source_name: "Cash $& Carry :target", target_name: "The $1 Room", overlap_count: 0 } };');
            $this->merge($browser);
            $this->assertSame($this->question('2', 'Cash $& Carry :target', 'The $1 Room'), $this->seen($browser)['asked'][3]);

            // Said yes: merged into the venue chosen.
            $this->assertStringContainsString('"Old Hall". ', $this->seen($browser)['asked'][0], 'the venue it deletes is named');
            $browser->script('window.__reply = null; window.__answer = true;');
            $this->choose($browser, 'newhall');
            $this->merge($browser);
            $browser->waitForLocation('/following', 30);
        });

        $this->assertTrue((bool) $this->source->fresh()->is_deleted, 'the old hall is merged away');
        $this->assertSame(3, $this->target->fresh()->events()->count());
    }

    public function test_a_refusal_or_a_failure_is_said(): void
    {
        $this->browse(function (Browser $browser) {
            $this->open($browser);
            $this->choose($browser, 'newhall');

            // Refused with a reason: the reason.
            $browser->script('window.__reply = { status: 422, body: { error: "Not this one" } };');
            $this->merge($browser);
            $this->assertSame(['Not this one'], $this->seen($browser)['said']);

            // Refused without one: the general message.
            $browser->script('window.__reply = { status: 403, body: {} };');
            $this->merge($browser);
            $this->assertSame(['Not this one', __('messages.an_error_occurred')], $this->seen($browser)['said']);

            // No answer at all: the general message.
            $browser->script('window.__reply = "throw";');
            $this->merge($browser);
            $seen = $this->seen($browser);
            $this->assertSame(['Not this one', __('messages.an_error_occurred'), __('messages.an_error_occurred')], $seen['said']);
            $this->assertSame([], $seen['asked'], 'nothing asked after a refusal');
            $this->assertCount(3, $seen['fetched']);
        });

        $this->assertFalse((bool) $this->source->fresh()->is_deleted);
    }
}
