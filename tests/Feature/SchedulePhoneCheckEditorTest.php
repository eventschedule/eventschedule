<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's check of its phone number starts from: `phoneCheckSetup` (App\View\Schedules\PhoneCheckEditor)
 * in the island, read by resources/js/pages/role-edit/phone-check.js and by nothing else. A code is asked for and
 * typed back in a browser by ScheduleFormShellJourneyTest.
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
}
