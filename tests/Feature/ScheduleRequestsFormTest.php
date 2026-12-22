<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form draws for the switches that decide what else is asked: Engagement > Requests by
 * schedule type, the booking form's options, the approved schedules, Feedback and what its script is told, and
 * the default category (Settings > New events) with its "Update all events"; each as stored, and as the page
 * posted it after a save the server refused for another field. The page's script is driven in a browser by
 * tests/Browser/ScheduleRequestsJourneyTest; ScheduleFeedbackFormTest holds what goes with the feedback switch.
 */
class ScheduleRequestsFormTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private User $owner;

    private const EMAIL = ['host' => 'smtp.test', 'username' => 'u', 'password' => 'p', 'port' => 587, 'from_address' => 'sched@example.com', 'from_name' => 'Sched'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createOwner();
    }

    private function page(Role $role, array $old = []): string
    {
        $this->flushSession();
        $request = $this->actingAs($this->owner);
        if ($old) {
            $request = $request->withSession(['_old_input' => $old, 'errors' => (new ViewErrorBag)->put('default', new MessageBag(['subdomain' => ['taken']]))]);
        }

        return $request->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
    }

    private function row(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new \DOMXPath($dom);
    }

    /** The names of what is ticked among the given switches. */
    private function ticked(\DOMXPath $page, array $names): array
    {
        return array_values(array_filter($names, fn ($name) => $page->query('//input[@type="checkbox"][@name="'.$name.'"][@checked]')->length === 1));
    }

    private function sections(\DOMXPath $page): array
    {
        $names = [];
        foreach ($page->query('//*[@id="engagement-tab-requests"]//*[contains(@id, "_section")]') as $section) {
            $this->assertFalse($section->hasAttribute('style'), $section->getAttribute('id').' is put away by the script, never by the server');
            $names[] = $section->getAttribute('id');
        }

        return $names;
    }

    /** The approved schedules as posted and as named. */
    private function approved(\DOMXPath $page): array
    {
        $rows = [];
        foreach ($page->query('//*[@id="approved-subdomains-items"]/div') as $row) {
            $rows[$page->query('.//input[@name="approved_subdomains[]"]', $row)->item(0)->getAttribute('value')] = $page->query('.//input[@data-subdomain-search]', $row)->item(0)->getAttribute('value');
        }

        return $rows;
    }

    /** What the script is told, printed as keys of the island's own or inside the sections' setups. */
    private function island(string $html): array
    {
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));
        if (preg_match('/^\s*feedbackSetup: (\{.*\}),$/m', $island, $feedback)) {
            $this->assertSame(1, preg_match('/^\s*defaultCategorySetup: (\{.*\}),$/m', $island, $category));
            $feedback = json_decode($feedback[1], true, 512, JSON_THROW_ON_ERROR);
            $category = json_decode($category[1], true, 512, JSON_THROW_ON_ERROR);

            return ['disabled' => $feedback['feedbackDisabled'], 'hint' => $feedback['feedbackDelayHint'], 'update' => $category['updateAllCategoriesUrl']];
        }
        $this->assertSame(1, preg_match('/^\s*get feedbackDisabled\(\) \{ return (true|false); \},$/m', $island, $disabled));
        $this->assertSame(1, preg_match('/^\s*get feedbackDelayHint\(\) \{ return (".*"); \},$/m', $island, $hint));
        $this->assertSame(1, preg_match('/^\s*get updateAllCategoriesUrl\(\) \{ return \'([^\']*)\'; \},$/m', $island, $update));

        return ['disabled' => $disabled[1] === 'true', 'hint' => json_decode($hint[1], true, 512, JSON_THROW_ON_ERROR), 'update' => html_entity_decode($update[1])];
    }

    public function test_the_requests_row_is_drawn_for_the_schedules_type_as_stored(): void
    {
        $all = ['require_account_section', 'event_request_form_section', 'booking_form_section', 'require_approval_section', 'approved_subdomains_section', 'request_terms_section'];
        $switches = ['accept_requests', 'require_account', 'require_approval', 'booking_allow_online', 'booking_ask_phone', 'booking_required_fields[event_name]', 'booking_required_fields[date_time]', 'booking_required_fields[description]', 'booking_required_fields[location]', 'booking_required_fields[phone]'];
        $attrs = [
            'accept_requests' => true, 'require_account' => false, 'require_approval' => true, 'request_terms' => 'Load in <at> five.', 'event_request_form' => 'booking',
            'booking_form_config' => ['required_fields' => ['description' => true, 'location' => true], 'allow_online' => false, 'ask_phone' => false],
        ];

        foreach (['venue', 'curator', 'talent'] as $type) {
            $role = $this->createRole($this->owner, $type, $attrs);
            $page = $this->row($this->page($role));

            $this->assertSame($type === 'talent' ? ['booking_form_section', 'request_terms_section'] : $all, $this->sections($page), $type);
            $this->assertSame(array_values(array_filter([
                'accept_requests', $type === 'talent' ? null : 'require_approval', 'booking_required_fields[description]', $type === 'venue' ? null : 'booking_required_fields[location]',
            ])), $this->ticked($page, $switches), $type);
            $this->assertSame($type === 'talent' ? '1' : '0', $page->query('//*[@id="booking_form_section"]')->item(0)->getAttribute('data-always-booking'));
            $this->assertSame($type === 'talent' ? 0 : 1, $page->query('//input[@name="event_request_form"][@value="booking"][@checked]')->length);
            $this->assertSame('ms-14 mt-2 hidden', $page->query('//*[@id="booking-require-phone-row"]')->item(0)->getAttribute('class'));
            $this->assertSame('Load in <at> five.', $page->query('//textarea[@id="request_terms"]')->item(0)->textContent);
            $labels = [];
            foreach ($page->query('//*[@id="booking_form_section"]//label[input[@type="checkbox"][starts-with(@id, "booking_required_")]]/span') as $label) {
                $labels[] = $label->textContent;
            }
            $this->assertSame(array_values(array_filter([__('messages.event_name'), __('messages.date_and_time'), __('messages.description'), $type === 'venue' ? null : __('messages.location')])), $labels, $type);
        }
    }

    public function test_the_phone_requirement_is_drawn_while_the_number_is_asked_for(): void
    {
        $role = $this->createRole($this->owner, 'venue', ['accept_requests' => true, 'booking_form_config' => ['required_fields' => ['phone' => true], 'allow_online' => true, 'ask_phone' => true]]);

        $page = $this->row($this->page($role));

        $this->assertSame('ms-14 mt-2', trim($page->query('//*[@id="booking-require-phone-row"]')->item(0)->getAttribute('class')));
        $this->assertSame(['booking_allow_online', 'booking_ask_phone', 'booking_required_fields[phone]'], $this->ticked($page, ['booking_allow_online', 'booking_ask_phone', 'booking_required_fields[phone]']));
    }

    public function test_a_refused_save_brings_the_requests_row_back_as_it_was_sent(): void
    {
        $friend = $this->createRole($this->owner, 'venue', ['name' => 'Friend Hall']);
        $other = $this->createRole($this->owner, 'venue', ['name' => 'Other Hall']);
        $role = $this->createRole($this->owner, 'curator', [
            'accept_requests' => false, 'require_account' => true, 'require_approval' => false, 'event_request_form' => 'import', 'request_terms' => 'Old terms',
            'approved_subdomains' => [$friend->subdomain, $other->subdomain],
            'booking_form_config' => ['required_fields' => ['description' => true], 'allow_online' => true, 'ask_phone' => false],
        ]);

        $page = $this->row($this->page($role, [
            'accept_requests' => '1', 'require_account' => '0', 'require_approval' => '1', 'event_request_form' => 'booking', 'request_terms' => 'New terms',
            'booking_form_submitted' => '1', 'booking_allow_online' => '0', 'booking_ask_phone' => '1',
            'booking_required_fields' => ['event_name' => '1', 'date_time' => '0', 'description' => '0', 'location' => '0', 'phone' => '1'],
            'approved_subdomains_submitted' => '1', 'approved_subdomains' => [$other->subdomain],
        ]));

        $this->assertSame(['accept_requests', 'require_approval', 'booking_ask_phone', 'booking_required_fields[event_name]', 'booking_required_fields[phone]'], $this->ticked($page, [
            'accept_requests', 'require_account', 'require_approval', 'booking_allow_online', 'booking_ask_phone',
            'booking_required_fields[event_name]', 'booking_required_fields[date_time]', 'booking_required_fields[description]', 'booking_required_fields[location]', 'booking_required_fields[phone]',
        ]));
        $this->assertSame(1, $page->query('//input[@name="event_request_form"][@value="booking"][@checked]')->length);
        $this->assertSame(0, $page->query('//input[@name="event_request_form"][@value="import"][@checked]')->length);
        $this->assertSame('ms-14 mt-2', trim($page->query('//*[@id="booking-require-phone-row"]')->item(0)->getAttribute('class')));
        $this->assertSame('New terms', $page->query('//textarea[@id="request_terms"]')->item(0)->textContent);
        $this->assertSame([$other->subdomain => 'Other Hall ('.$other->subdomain.')'], $this->approved($page));
    }

    public function test_the_feedback_script_is_told_whether_the_row_is_locked_and_how_the_hint_reads(): void
    {
        $locked = $this->createRole($this->owner, 'venue', ['feedback_enabled' => true]);
        $open = $this->createRole($this->owner, 'venue', ['feedback_enabled' => true, 'feedback_delay_hours' => 6, 'email_settings' => self::EMAIL]);
        $delay = fn (\DOMXPath $page) => $page->query('//select[@id="feedback_delay_hours"]')->item(0);

        // On hosted a schedule without email settings of its own cannot send it.
        config(['app.hosted' => true]);
        $html = $this->page($locked);
        $page = $this->row($html);
        $this->assertTrue($this->island($html)['disabled']);
        $this->assertTrue($delay($page)->hasAttribute('disabled'));
        $this->assertSame(1, $page->query('//input[@type="checkbox"][@name="feedback_enabled"][@disabled]')->length);
        $this->assertSame(1, $page->query('//input[@type="checkbox"][@name="feedback_public"][@disabled]')->length);
        foreach (['feedback-delay-wrapper', 'feedback-public-wrapper', 'feedback-test-wrapper'] as $id) {
            $this->assertSame('display: none;', $page->query('//*[@id="'.$id.'"]')->item(0)->getAttribute('style'), $id);
        }

        $html = $this->page($open);
        $page = $this->row($html);
        $this->assertFalse($this->island($html)['disabled']);
        $this->assertFalse($delay($page)->hasAttribute('disabled'));
        $this->assertSame('6', $page->query('.//option[@selected]', $delay($page))->item(0)->getAttribute('value'));
        $this->assertSame(__('messages.feedback_delay_hint', ['time' => '__TIME__']), $this->island($html)['hint']);
        $this->assertStringContainsString('__TIME__', $this->island($html)['hint']);

        // A selfhosted install sends through its own mail server.
        config(['app.hosted' => false]);
        $this->assertFalse($this->island($this->page($locked))['disabled']);
    }

    public function test_the_default_category_is_drawn_with_its_button_as_stored_and_as_sent(): void
    {
        $role = $this->createRole($this->owner, 'venue', ['default_category_id' => 2]);
        $chosen = function (string $html) {
            $options = [];
            foreach ($this->row($html)->query('//select[@id="default_category_id"]/option[@selected]') as $option) {
                $options[] = [$option->getAttribute('value'), $option->textContent, $option->hasAttribute('disabled')];
            }

            return $options;
        };

        $html = $this->page($role);
        $names = get_translated_categories($role);
        $this->assertSame([['2', $names[2], false]], $chosen($html));
        $this->assertSame(1 + count($names), $this->row($html)->query('//select[@id="default_category_id"]/option')->length);
        $this->assertSame(route('role.update_all_categories', ['subdomain' => $role->subdomain]), $this->island($html)['update']);
        $button = $this->row($html)->query('//button[@id="update-all-categories-btn"]')->item(0);
        $this->assertSame([__('messages.update_all_events_category'), 'display: none;'], [trim($button->textContent), $button->getAttribute('style')]);
        $this->assertStringNotContainsString(e(__('messages.default_category_disabled_warning')), $html);

        $this->assertSame([['3', $names[3], false]], $chosen($this->page($role, ['default_category_id' => '3'])));
        $this->assertSame([], $chosen($this->page($role, ['name' => 'X', 'default_category_id' => null])), 'None chosen and refused stays None');

        // A default whose category was taken off the list is said, and cannot be posted again.
        $role->forceFill(['event_categories' => [['id' => 1, 'name' => $names[1]], ['id' => 3, 'name' => $names[3]]]])->save();
        $html = $this->page($role->fresh());
        $orphan = $chosen($html);
        $this->assertCount(1, $orphan);
        $this->assertSame(['2', true], [$orphan[0][0], $orphan[0][2]]);
        $this->assertStringEndsWith(' ('.__('messages.removed').')', $orphan[0][1]);
        $this->assertStringContainsString(e(__('messages.default_category_disabled_warning')), $html);
    }
}
