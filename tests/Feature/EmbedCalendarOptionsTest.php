<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Support\EmbedEventView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\TestCase;

/**
 * What an embedded calendar carries beyond its events: the chips that narrow them (?filters=true)
 * and the schedule's own background (?background=true). Both are switches in the Embed dialog and
 * off without the parameter, for code copied before them as well.
 */
class EmbedCalendarOptionsTest extends TestCase
{
    use CreatesScheduleData;
    use RefreshDatabase;

    private const CLEAR = 'html, html body { background: transparent !important; }';

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role = $this->createRole($this->createOwner(), 'venue', ['event_layout' => 'calendar']);
        $this->role->forceFill(['background' => 'gradient', 'background_colors' => '#ffd90f, #009ddc'])->saveQuietly();
        $this->createEvent($this->role);
    }

    private function embed(string $query = ''): string
    {
        return $this->get('/'.$this->role->subdomain.'?embed=true'.$query)->assertOk()->getContent();
    }

    public function test_the_website_shows_around_the_calendar_unless_the_background_is_asked_for(): void
    {
        $plain = $this->embed();
        $this->assertStringContainsString(self::CLEAR, $plain);
        $this->assertStringNotContainsString('class="gp-bg', $plain);

        $asked = $this->embed('&background=true');
        $this->assertStringNotContainsString(self::CLEAR, $asked);
        $this->assertStringContainsString('class="gp-bg', $asked);
    }

    public function test_custom_css_that_styles_the_page_background_keeps_it(): void
    {
        $this->role->forceFill(['custom_css' => 'body { background: #123456; }', 'plan_type' => 'pro', 'plan_expires' => now()->addYear()->format('Y-m-d')])->saveQuietly();

        $html = $this->embed();
        $this->assertStringContainsString('body { background: #123456; }', $html);
        $this->assertStringNotContainsString(self::CLEAR, $html);
    }

    public function test_the_chips_are_there_only_when_asked_for_and_never_the_filter_panels_pills(): void
    {
        $this->assertStringNotContainsString('pickQuickChip', $this->embed());

        $html = $this->embed('&filters=true');
        // The header's copy, for the month on a wide frame, and the one above the events.
        $this->assertSame(2, substr_count($html, 'v-for="chip in quickChips"'));
        // Those open a panel fixed to the window, which a frame fitted to its calendar is not.
        $this->assertStringNotContainsString('v-if="datePillShown"', $html);
        $this->assertStringNotContainsString('v-if="cityFilterShown" type="button" class="gk-pill', $html);
        $this->assertStringNotContainsString('menuPillsShown', $html);

        // The schedule's own page is as it was.
        $page = $this->get('/'.$this->role->subdomain)->assertOk()->getContent();
        $this->assertSame(2, substr_count($page, 'v-if="datePillShown"'));
    }

    public function test_the_way_back_from_an_event_keeps_both(): void
    {
        $this->assertSame(
            ['filters' => 'true', 'background' => 'true'],
            EmbedEventView::carried(Request::create('/?embed=true&filters=1&background=true'))
        );
        $this->assertSame([], EmbedEventView::carried(Request::create('/?embed=true&filters=false&background[]=x')));
    }

    public function test_the_dialog_offers_the_background_only_to_a_schedule_that_has_one(): void
    {
        $url = route('role.view_admin', ['subdomain' => $this->role->subdomain, 'tab' => 'schedule']);

        $html = $this->actingAs($this->role->user)->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('id="embed-filters"', $html);
        $this->assertStringContainsString('id="embed-background"', $html);

        $this->role->forceFill(['background' => 'solid', 'background_color' => null])->saveQuietly();
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('id="embed-filters"', $html);
        $this->assertStringNotContainsString('id="embed-background"', $html);
    }
}
