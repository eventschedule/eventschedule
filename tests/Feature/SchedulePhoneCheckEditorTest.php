<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's check of its phone number starts from: `phoneCheckSetup` (App\View\Schedules\PhoneCheckEditor)
 * in the island, read by resources/js/pages/role-edit/phone-check.js and by nothing else. A code is asked for and
 * typed back in a browser by ScheduleFormShellJourneyTest, on markup that test puts in the page itself, because only a
 * hosted install draws the check: what a hosted page draws is held here.
 */
class SchedulePhoneCheckEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    public function test_the_island_gives_the_module_what_it_reads(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));

        $this->assertSame(1, preg_match('/^\s*phoneCheckSetup: (\{.*\}),$/m', $island, $m));
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['sendCodeUrl', 'verifyCodeUrl', 'csrfToken', 't'], array_keys($setup));
        $this->assertSame(route('role.phone.send_code', ['subdomain' => $role->subdomain]), $setup['sendCodeUrl']);
        $this->assertSame(route('role.phone.verify_code', ['subdomain' => $role->subdomain]), $setup['verifyCodeUrl']);
        $this->assertNotEmpty($setup['csrfToken']);
        $this->assertSame(['verify_u' => __('messages.verify')], $setup['t']);

        // The module reads what the island gives, and all of it; the entry and the island no longer carry it loose.
        preg_match_all('/\bsetup\.([A-Za-z]+)/', file_get_contents(resource_path('js/pages/role-edit/phone-check.js')), $read);
        $this->assertEqualsCanonicalizing(array_keys($setup), array_values(array_unique($read[1])));
        $loose = '(phoneSendCodeUrl|phoneVerifyCodeUrl|csrfToken|t)';
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.'.$loose.'\b/', file_get_contents(resource_path('js/pages/role-edit.js')));
        $this->assertDoesNotMatchRegularExpression('/^\s*(get )?'.$loose.'\b/m', $island);
    }

    /** The module looks its parts up by id, and a part that is not found is a button that does nothing or throws. */
    public function test_a_hosted_page_draws_every_part_the_module_looks_up(): void
    {
        config([
            'app.hosted' => true,
            'services.twilio.sid' => 'AC-test',
            'services.twilio.token' => 'test',
            'services.twilio.from' => '+15005550006',
        ]);
        Http::preventStrayRequests();

        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue', ['phone' => '+14155552671']);
        $this->assertNull($role->phone_verified_at);

        preg_match_all("/getElementById\('([^']+)'\)/", file_get_contents(resource_path('js/pages/role-edit/phone-check.js')), $looked);
        $ids = array_values(array_unique($looked[1]));
        $this->assertCount(6, $ids, 'the module looks up: '.implode(', ', $ids));

        $page = fn (): string => $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $drawn = fn (string $html): array => array_values(array_filter($ids, fn ($id) => substr_count($html, ' id="'.$id.'"') === 1));

        $html = $page();
        $this->assertSame($ids, $drawn($html));
        // What the form's watch for unsaved changes leaves alone (role-edit/summaries.js): the code is not part of a save.
        $this->assertStringContainsString('<div id="role-phone-verify-section" data-no-dirty>', $html);

        // A verified number has nothing to check, and the module finds nothing to wire.
        $role->forceFill(['phone_verified_at' => now()])->save();
        $this->assertSame([], $drawn($page()));
    }
}
