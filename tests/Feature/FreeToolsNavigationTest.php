<?php

namespace Tests\Feature;

use App\Services\Marketing\FreeTools;
use App\Services\Marketing\SeoUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The way from one free tool to the others: the trail above each tool's hero that leads back to
 * /tools (components/marketing/tool-breadcrumb), the BreadcrumbList that says the same to search
 * engines (layouts/marketing, FreeTools::isTool()), and the strip of the other tools at the foot
 * of the page (components/marketing/more-tools). Before them, once a visitor was on one tool the
 * rest were only on the hub.
 *
 * Every tool the hub lists is checked, so a tool added to config/marketing_tools.php is held here
 * the day its page lands: its view needs the two components, one line each.
 */
class FreeToolsNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_there_are_tools_to_check(): void
    {
        $this->assertGreaterThanOrEqual(2, count(FreeTools::available()));
    }

    public function test_each_tool_page_leads_back_to_the_hub_above_its_hero(): void
    {
        foreach (FreeTools::available() as $tool) {
            $html = $this->toolPage($tool);

            $this->assertMatchesRegularExpression(
                '~<nav aria-label="Breadcrumb"[^>]*>.*?href="'.preg_quote(url('/tools'), '~').'"[^>]*>Free tools</a>.*?aria-current="page"[^>]*>'.preg_quote(e($tool['title']), '~').'</li>~s',
                $html,
                "{$tool['key']} has no trail back to /tools"
            );

            // Above the hero, not somewhere further down.
            $this->assertLessThan(strpos($html, 'id="top"'), strpos($html, 'aria-label="Breadcrumb"'), "{$tool['key']}'s trail is not above its hero");
        }
    }

    public function test_each_tool_page_places_itself_under_the_hub_in_its_breadcrumb_list(): void
    {
        $site = SeoUtils::siteUrl();

        foreach (FreeTools::available() as $tool) {
            $html = $this->toolPage($tool);

            preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $blocks);
            $lists = collect($blocks[1])
                ->map(fn ($json) => json_decode($json, true))
                ->filter(fn ($node) => ($node['@type'] ?? null) === 'BreadcrumbList')
                ->values();

            $this->assertCount(1, $lists, "{$tool['key']} should print one BreadcrumbList");
            $items = $lists[0]['itemListElement'];

            $this->assertCount(3, $items, "{$tool['key']}'s BreadcrumbList is not Home > Free Tools > the tool");
            $this->assertSame([1, 2, 3], array_column($items, 'position'));
            $this->assertSame('Home', $items[0]['name']);
            $this->assertSame('Free Tools', $items[1]['name']);
            $this->assertSame($site.'/tools', $items[1]['item']);
            $this->assertSame(rtrim($site, '/').parse_url($tool['url'], PHP_URL_PATH), $items[2]['item']);
        }
    }

    public function test_each_tool_page_offers_every_other_tool_and_not_itself(): void
    {
        $tools = FreeTools::available();

        foreach ($tools as $tool) {
            $strip = $this->moreToolsStrip($this->toolPage($tool), $tool['key']);

            foreach ($tools as $other) {
                $link = 'href="'.$other['url'].'"';

                if ($other['key'] === $tool['key']) {
                    $this->assertStringNotContainsString($link, $strip, "{$tool['key']} offers itself as another tool");
                } else {
                    $this->assertStringContainsString($link, $strip, "{$tool['key']} does not offer {$other['key']}");
                    $this->assertStringContainsString(e($other['description']), $strip);
                }
            }

            $this->assertSame(count($tools) - 1, substr_count($strip, '>Use it free<'));
            $this->assertStringContainsString('href="'.url('/tools').'"', $strip, "{$tool['key']}'s strip has no way to the hub");

            // The strip comes before the related strip, so the two are not read as one list.
            $this->assertStringNotContainsString('Keep exploring', $strip);
        }
    }

    public function test_the_strip_is_a_full_grid_at_the_number_of_other_tools(): void
    {
        $tool = FreeTools::available()[0];
        $count = count(FreeTools::others($tool['route']));
        $grid = FreeTools::grid($count);

        $strip = $this->moreToolsStrip($this->toolPage($tool), $tool['key']);

        $this->assertStringContainsString('data-lg="'.$grid['lg'].'"', $strip);
        $this->assertSame($grid['spanSm'], substr_count($strip, 'is-wide-sm'));
        $this->assertSame($grid['spanLg'], substr_count($strip, 'is-wide-lg'));
    }

    public function test_the_related_strip_on_a_tool_page_does_not_repeat_the_tools(): void
    {
        $toolPaths = array_map(fn ($tool) => parse_url($tool['url'], PHP_URL_PATH), FreeTools::available());

        foreach (FreeTools::available() as $tool) {
            $key = ltrim(parse_url($tool['url'], PHP_URL_PATH), '/');
            $paths = array_column(config('marketing_related.'.$key, []), 'path');

            $this->assertNotContains('/tools', $paths, "{$key}'s related strip repeats the hub, which the trail and the strip above it link");
            $this->assertSame([], array_values(array_intersect($paths, $toolPaths)), "{$key}'s related strip repeats a tool the strip above it offers");
        }
    }

    public function test_pages_that_are_not_tools_have_neither(): void
    {
        foreach (['/tools', '/pricing'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringNotContainsString('id="more-tools"', $html, "{$path} shows the other tools");
            $this->assertStringNotContainsString('>Free tools</a>', $html, "{$path} shows a tool's trail");
        }
    }

    private function toolPage(array $tool): string
    {
        return $this->get(parse_url($tool['url'], PHP_URL_PATH))->assertOk()->getContent();
    }

    private function moreToolsStrip(string $html, string $key): string
    {
        $start = strpos($html, '<section id="more-tools"');
        $this->assertNotFalse($start, "{$key} has no strip of the other tools");

        return substr($html, $start, strpos($html, '</section>', $start) - $start);
    }
}
