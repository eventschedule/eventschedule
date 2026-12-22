<?php

namespace Tests\Feature;

use App\Models\Role;
use App\View\Schedules\DefaultCategoryEditor;
use App\View\Schedules\FeedbackEditor;
use App\View\Schedules\RequestsEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What the schedule form's switches that decide what else is asked start from: `feedbackSetup`
 * (App\View\Schedules\FeedbackEditor) and `defaultCategorySetup` (App\View\Schedules\DefaultCategoryEditor) in the
 * island, each read by its own module under resources/js/pages/role-edit/ and by nothing else; the request
 * switches and the announcement bar read the page alone. What the page draws is held by ScheduleRequestsFormTest,
 * and the switches are pressed in a browser by ScheduleRequestsJourneyTest.
 */
class ScheduleRequestsEditorTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private function source(string $module): string
    {
        return file_get_contents(resource_path('js/pages/'.$module.'.js'));
    }

    public static function islands(): array
    {
        return [
            'feedback' => ['feedbackSetup', 'feedback', ['feedbackDisabled', 'feedbackDelayHint']],
            'default category' => ['defaultCategorySetup', 'default-category', ['roleHasSubdomain', 'updateAllCategoriesUrl', 'csrfToken']],
        ];
    }

    #[DataProvider('islands')]
    public function test_the_island_gives_each_module_what_it_reads(string $key, string $module, array $reads): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');
        $html = $this->actingAs($owner)->get(route('role.edit', ['subdomain' => $role->subdomain]))->assertOk()->getContent();
        $island = substr($html, strpos($html, 'window.RoleEditConfig = {'));
        $island = substr($island, 0, strpos($island, '</script>'));

        $this->assertSame(1, preg_match('/^\s*'.$key.': (\{.*\}),$/m', $island, $m), 'one island key '.$key);
        $setup = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($reads, array_keys($setup));
        if ($key === 'defaultCategorySetup') {
            $this->assertTrue($setup['roleHasSubdomain']);
            $this->assertSame(route('role.update_all_categories', ['subdomain' => $role->subdomain]), $setup['updateAllCategoriesUrl']);
            $this->assertNotEmpty($setup['csrfToken']);
        } else {
            $this->assertSame((new FeedbackEditor($role))->setup(), $setup);
        }

        // The module reads what the island gives, and all of it; the entry and the island no longer carry it loose.
        preg_match_all('/\bsetup\.([A-Za-z]+)/', $this->source('role-edit/'.$module), $read);
        $this->assertEqualsCanonicalizing($reads, array_values(array_unique($read[1])));
        $this->assertDoesNotMatchRegularExpression('/RoleEditConfig\.(feedbackDisabled|feedbackDelayHint|updateAllCategoriesUrl)/', $this->source('role-edit'));
        $this->assertDoesNotMatchRegularExpression('/^\s*(get )?(feedbackDisabled|feedbackDelayHint|updateAllCategoriesUrl)\b/m', $island);
    }

    public function test_the_modules_that_read_the_page_alone_are_given_nothing(): void
    {
        foreach (['requests' => 'initRequests();', 'banner' => 'initBanner();'] as $module => $call) {
            $this->assertStringContainsString('export function init() {', $this->source('role-edit/'.$module));
            $this->assertStringNotContainsString('RoleEditConfig', $this->source('role-edit/'.$module));
            $this->assertSame(1, substr_count($this->source('role-edit'), $call));
        }
    }

    public function test_a_schedule_not_saved_yet_has_no_events_to_give_a_category(): void
    {
        $setup = (new DefaultCategoryEditor(new Role(['type' => 'venue'])))->setup();

        $this->assertFalse($setup['roleHasSubdomain']);
        $this->assertNull($setup['updateAllCategoriesUrl']);
    }

    public function test_a_default_category_taken_off_the_list_is_named(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue', ['default_category_id' => 2]);
        $this->assertNull((new DefaultCategoryEditor($role))->removedName());
        $this->assertSame(get_translated_categories($role), (new DefaultCategoryEditor($role))->choices());

        $names = get_translated_categories($role);
        $role->forceFill(['event_categories' => [['id' => 1, 'name' => $names[1]]]])->save();
        $this->assertSame($names[2], (new DefaultCategoryEditor($role->fresh()))->removedName());
        $role->forceFill(['default_category_id' => null])->save();
        $this->assertNull((new DefaultCategoryEditor($role->fresh()))->removedName(), 'no default is nothing removed');
    }

    public function test_feedback_needs_the_plan_and_on_hosted_a_mail_server(): void
    {
        $email = ['host' => 'smtp.test', 'username' => 'u', 'password' => 'p', 'port' => 587, 'from_address' => 'sched@example.com', 'from_name' => 'Sched'];
        $without = $this->createRole($this->createOwner(), 'venue', ['feedback_enabled' => true]);
        $with = $this->createRole($this->createOwner(), 'venue', ['feedback_enabled' => true, 'email_settings' => $email]);

        config(['app.hosted' => true]);
        $this->assertSame([true, true, false], [(new FeedbackEditor($without))->needsEmailSettings(), (new FeedbackEditor($without))->disabled(), (new FeedbackEditor($without))->shown()]);
        $this->assertSame([false, false, true], [(new FeedbackEditor($with))->needsEmailSettings(), (new FeedbackEditor($with))->disabled(), (new FeedbackEditor($with))->shown()]);
        config(['app.hosted' => false]);
        $this->assertFalse((new FeedbackEditor($without))->needsEmailSettings());

        // Below Pro the row is locked whatever the mail settings say.
        config(['app.hosted' => true, 'app.is_testing' => false]);
        $with->forceFill(['plan_type' => 'free', 'plan_expires' => null])->save();
        $this->assertSame([false, true, false], [(new FeedbackEditor($with->fresh()))->needsEmailSettings(), (new FeedbackEditor($with->fresh()))->disabled(), (new FeedbackEditor($with->fresh()))->shown()]);
    }

    public function test_the_fields_a_booking_can_require_leave_out_a_venues_own_location(): void
    {
        $owner = $this->createOwner();
        $this->assertSame(['event_name', 'date_time', 'description'], array_keys((new RequestsEditor($this->createRole($owner, 'venue')))->bookingFields()));
        $this->assertSame(['event_name', 'date_time', 'description', 'location'], array_keys((new RequestsEditor($this->createRole($owner, 'talent')))->bookingFields()));
        $this->assertSame(['required_fields', 'allow_online', 'ask_phone'], array_keys((new RequestsEditor($this->createRole($owner, 'curator')))->bookingOptions()));
    }
}
