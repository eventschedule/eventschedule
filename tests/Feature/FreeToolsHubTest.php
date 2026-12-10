<?php

namespace Tests\Feature;

use App\Services\Marketing\FreeTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * /tools, the hub of the free tools.
 *
 * The list is config/marketing_tools.php, and a tool is shown only while its route exists, so
 * entries can be written for tools still being built: each appears the day its page does, and
 * the hub never links a page that is not there.
 */
class FreeToolsHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_renders_with_its_keyword_in_the_title_and_the_h1(): void
    {
        $html = $this->get('/tools')->assertOk()->getContent();

        preg_match('~<title>(.*?)</title>~s', $html, $title);
        preg_match_all('~<h1\b[^>]*>(.*?)</h1>~s', $html, $h1s);

        $keyword = config('marketing_keywords./tools.keyword');
        $this->assertSame('free event planning tools', $keyword);
        $this->assertStringContainsStringIgnoringCase($keyword, html_entity_decode($title[1] ?? ''));
        $this->assertCount(1, $h1s[1]);
        $this->assertStringContainsStringIgnoringCase($keyword, preg_replace('/\s+/', ' ', strip_tags($h1s[1][0])));
    }

    public function test_it_lists_every_tool_whose_page_exists_and_no_other(): void
    {
        $html = $this->get('/tools')->assertOk()->getContent();

        foreach (config('marketing_tools') as $key => $tool) {
            if (Route::has($tool['route'])) {
                $this->assertStringContainsString('id="'.$key.'"', $html, "{$key} has a page and is missing from the hub");
                $this->assertStringContainsString('href="'.route($tool['route']).'"', $html);
                $this->assertStringContainsString(e($tool['description']), $html);
            } else {
                $this->assertStringNotContainsString('id="'.$key.'"', $html, "{$key} has no page yet and must not be listed");
            }
        }

        // The two that are live today.
        foreach (['event-agenda-maker', 'ticket-fee-calculator'] as $key) {
            $this->assertStringContainsString('id="'.$key.'"', $html);
        }

        $this->assertSame(count(FreeTools::available()), substr_count($html, '>Use it free<'));
    }

    public function test_a_tool_appears_the_day_its_route_is_added(): void
    {
        config(['marketing_tools.imaginary-tool' => [
            'route' => 'marketing.imaginary_tool',
            'title' => 'Imaginary Tool',
            'description' => 'A tool that exists only in this test.',
            'icon' => 'M12 4.5v15m7.5-7.5h-15',
            'preview' => 'no-such-preview',
        ]]);

        $this->get('/tools')->assertOk()->assertDontSee('Imaginary Tool');

        Route::get('/imaginary-tool', fn () => 'ok')->name('marketing.imaginary_tool');
        Route::getRoutes()->refreshNameLookups();

        $this->get('/tools')
            ->assertOk()
            ->assertSee('Imaginary Tool')
            ->assertSee('href="'.route('marketing.imaginary_tool').'"', false);
    }

    public function test_every_entry_is_well_formed(): void
    {
        foreach (config('marketing_tools') as $key => $tool) {
            foreach (['route', 'title', 'description', 'icon', 'preview'] as $field) {
                $this->assertIsString($tool[$field] ?? null, "{$key} has no {$field}");
                $this->assertNotSame('', trim($tool[$field]), "{$key} has an empty {$field}");
            }
            $this->assertStringStartsWith('marketing.', $tool['route'], "{$key}: a tool is a marketing page");
            $this->assertStringNotContainsString('—', $tool['description']);
        }
    }

    /** Every row of the grid is full, at two columns and at the laptop's count, for any number of tools. */
    public function test_the_grid_has_no_empty_cell_at_any_width(): void
    {
        for ($count = 1; $count <= 12; $count++) {
            $grid = FreeTools::grid($count);

            $smCols = $count === 1 ? 1 : 2;
            $this->assertSame(0, ($count + $grid['spanSm']) % $smCols, "{$count} tools leave a hole at two columns");
            $this->assertSame(0, ($count + $grid['spanLg']) % $grid['lg'], "{$count} tools leave a hole at {$grid['lg']} columns");
            $this->assertLessThanOrEqual($count, max($grid['spanSm'], $grid['spanLg']));
        }
    }

    public function test_the_page_describes_itself_as_a_collection_of_the_tools(): void
    {
        $html = $this->get('/tools')->assertOk()->getContent();

        preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $blocks);
        $data = collect($blocks[1])
            ->map(fn ($json) => json_decode($json, true))
            ->first(fn ($node) => ($node['@type'] ?? null) === 'CollectionPage');
        $this->assertNotNull($data, 'the CollectionPage block is missing');

        $this->assertSame('CollectionPage', $data['@type']);
        $this->assertSame(count(FreeTools::available()), $data['mainEntity']['numberOfItems']);
        $this->assertSame(
            array_column(FreeTools::available(), 'url'),
            array_column($data['mainEntity']['itemListElement'], 'url')
        );
    }

    public function test_it_is_listed_in_the_sitemap_and_in_llms_txt_and_linked_from_the_tools(): void
    {
        $sitemap = $this->get('/sitemap-pages.xml')->assertOk()->streamedContent();
        $this->assertStringContainsString(url('/tools').'</loc>', $sitemap);
        $this->assertArrayHasKey('/tools', config('sitemap_lastmod'));

        $this->assertStringContainsString('(https://eventschedule.com/tools)', file_get_contents(public_path('llms.txt')));

        foreach (['/ticket-fee-calculator', '/event-agenda-maker'] as $path) {
            $this->get($path)->assertOk()->assertSee('href="'.url('/tools').'"', false);
        }
    }
}
