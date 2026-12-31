<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * The window "Filter events" opens (role/partials/filter-panel): one partial drawn twice, the
 * dialog from a tablet up and the phone's sheet. Until 2026-12 they were two copies of the same
 * fields, the dialog was as narrow as the sheet, and Done was below the fold in both.
 */
class FilterPanelTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    /** Each panel's own markup, by its suffix, from a page's HTML. */
    private function panels(string $html): array
    {
        $panels = [];
        foreach (['m' => 'showFiltersDrawer', 'd' => 'showDesktopFiltersModal'] as $suffix => $flag) {
            $start = strpos($html, '<div v-cloak v-if="'.$flag.'" class="flt flt-'.$suffix.'">');
            $this->assertNotFalse($start, 'the '.$suffix.' panel');
            $panels[$suffix] = substr($html, $start, strpos($html, '</Teleport>', $start) - $start);
        }

        return $panels;
    }

    public function test_both_panels_keep_the_title_and_done_outside_what_scrolls(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        foreach ($this->panels($this->get('/'.$role->subdomain)->assertOk()->getContent()) as $suffix => $panel) {
            $body = strpos($panel, '<div class="flt-body">');
            $foot = strpos($panel, '<div class="flt-foot">');
            $this->assertLessThan($body, strpos($panel, 'id="filters-title-'.$suffix.'"'));
            $this->assertLessThan($body, strpos($panel, 'v-text="filteredCountLabel"'));
            $this->assertLessThan($body, strpos($panel, 'aria-label="'.__('messages.close').'"'), 'an X that says what it does');
            $this->assertGreaterThan($body, strpos($panel, 'id="filter-search-'.$suffix.'"'));
            $this->assertGreaterThan($foot, strpos($panel, 'flt-done'), 'Done is always in view');

            // The dialog is named by its own title, and Tab stays inside it.
            $this->assertStringContainsString('aria-labelledby="filters-title-'.$suffix.'"', $panel);
            $this->assertStringContainsString('@keydown.tab="keepFocusInFilters($event)"', $panel);
            $this->assertSame(1, substr_count($panel, 'data-date-pick'), 'the calendar is a field of its own');
        }

        $styles = file_get_contents(resource_path('views/partials/filter-panel-styles.blade.php'));
        $this->assertStringContainsString('.flt-body { flex: 1 1 auto; min-height: 0; overflow-y: auto;', $styles);
        $this->assertStringContainsString('.flt-head { flex: none;', $styles);
        $this->assertStringContainsString('.flt-foot { flex: none;', $styles);
        $this->assertStringContainsString('.flt-d .flt-panel:not(.is-few) .flt-body { grid-template-columns: repeat(2, minmax(0, 1fr));', $styles);
    }

    public function test_a_switch_is_a_button_named_by_its_own_words(): void
    {
        $role = $this->createRole($this->createOwner(), 'venue');

        foreach ($this->panels($this->get('/'.$role->subdomain)->assertOk()->getContent()) as $panel) {
            foreach (['showFreeOnly' => 'free_entry', 'showOnlineOnly' => 'online'] as $flag => $word) {
                $this->assertMatchesRegularExpression(
                    '/<button [^>]*role="switch" :aria-checked="'.$flag.'\.toString\(\)" [^>]*>\s*<span>'.preg_quote(__('messages.'.$word), '/').'<\/span>/',
                    $panel
                );
            }
            // Clear goes with the filters it clears, so it hands the focus to the panel.
            $this->assertStringContainsString('@click="clearFiltersInPanel($event)"', $panel);
        }
    }

    public function test_the_stylesheet_is_on_every_page_that_can_open_the_window(): void
    {
        $owner = $this->createOwner();
        $role = $this->createRole($owner, 'venue');

        foreach (['/'.$role->subdomain, '/'.$role->subdomain.'?embed=true'] as $path) {
            $this->assertSame(1, substr_count($this->get($path)->assertOk()->getContent(), '.flt-d .flt-panel {'), $path);
        }
        $admin = $this->actingAs($owner)->get('/'.$role->subdomain.'/schedule')->assertOk()->getContent();
        $this->assertSame(1, substr_count($admin, '.flt-d .flt-panel {'));
        $this->assertStringNotContainsString('data-date-pick', implode('', $this->panels($admin)), 'the month is laid out by date');
    }

    public function test_turning_a_tablet_moves_the_open_filters_to_the_other_panel(): void
    {
        $script = file_get_contents(resource_path('js/pages/schedule-calendar.js'));

        $this->assertStringContainsString("this.showFiltersDrawer = narrow;\n            this.showDesktopFiltersModal = ! narrow;", $script);
        // The page is let go only when neither is open, whichever watcher runs last.
        $this->assertStringContainsString("const anyOpen = this.showFiltersDrawer || this.showDesktopFiltersModal;\n            document.body.style.overflow = anyOpen ? 'hidden' : '';", $script);
    }
}
