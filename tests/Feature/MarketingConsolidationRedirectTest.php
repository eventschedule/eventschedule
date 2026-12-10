<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The first half of the SEO consolidation (2026-12-10): marketing pages that earned no search
 * click in 26 weeks, the fewest impressions first, answer with a 301 to the closest page that
 * does earn clicks, or to their hub. The other half was left alone on purpose, as the control.
 *
 * Each old address must land in ONE hop on a page that answers 200, never on another redirect,
 * and nothing the site publishes (the sitemap, a marketing view, llms.txt, the related strips,
 * the keyword map) may still send a reader or a crawler to it.
 */
class MarketingConsolidationRedirectTest extends TestCase
{
    use RefreshDatabase;

    public const FOLDED = [
        '/for-theater-performers' => '/for-theaters',
        '/for-dance-groups' => '/for-theaters',
        '/for-workshop-instructors' => '/use-cases',
        '/for-schools' => '/use-cases',
        '/for-sports-leagues' => '/use-cases',
        '/for-meetup-groups' => '/use-cases',
        '/for-watch-parties' => '/for-bars',
        '/for-food-trucks-and-vendors' => '/for-farmers-markets',
        '/for-museums' => '/for-art-galleries',
        '/for-visual-artists' => '/for-art-galleries',
        '/for-musicians' => '/for-live-concerts',
        '/timely-alternative' => '/compare',
        '/the-events-calendar-alternative' => '/compare',
        '/bandsintown-alternative' => '/compare',
        '/posh-alternative' => '/compare',
        '/partiful-alternative' => '/compare',
        '/facebook-events-alternative' => '/compare',
        '/zeffy-alternative' => '/compare',
        '/tockify-alternative' => '/compare',
        '/mobilizon-alternative' => '/compare',
        '/ticketleap-alternative' => '/compare',
        '/allevents-alternative' => '/compare',
        '/universe-alternative' => '/compare',
        '/trello-replacement' => '/replace',
        '/google-forms-replacement' => '/replace',
        '/canva-replacement' => '/replace',
        '/surveymonkey-replacement' => '/replace',
    ];

    /** Older addresses that already redirected to one of the folded pages, and now skip it. */
    private const LEGACY = [
        '/wordpress-replacement' => '/compare',
        '/asana-replacement' => '/replace',
        '/trello-alternative' => '/replace',
        '/google-forms-alternative' => '/replace',
        '/canva-alternative' => '/replace',
        '/surveymonkey-alternative' => '/replace',
    ];

    public function test_each_folded_page_lands_on_a_live_page_in_one_hop(): void
    {
        foreach (self::FOLDED + self::LEGACY as $from => $to) {
            $this->assertArrayNotHasKey($to, self::FOLDED, "{$from} would land on {$to}, which is folded too");

            $this->get($from)->assertStatus(301)->assertRedirect(url($to));
            $this->get($to)->assertOk();
        }
    }

    public function test_nothing_the_site_publishes_still_links_a_folded_page(): void
    {
        $sitemap = $this->get('/sitemap-pages.xml')->assertOk()->streamedContent();
        $llms = File::get(public_path('llms.txt'));
        $related = collect(config('marketing_related'))->flatten(1)->pluck('path')->all();

        foreach (array_keys(self::FOLDED) as $path) {
            $this->assertStringNotContainsString(url($path).'<', $sitemap, "{$path} is still in the sitemap");
            $this->assertStringNotContainsString('eventschedule.com'.$path.')', $llms, "{$path} is still in llms.txt");
            $this->assertNotContains($path, $related, "{$path} is still in a related strip");
            $this->assertArrayNotHasKey(ltrim($path, '/'), config('marketing_related'));
            $this->assertArrayNotHasKey($path, config('marketing_keywords'));
            $this->assertArrayNotHasKey($path, config('sitemap_lastmod'));
        }

        $pattern = '~[\'"(/]('.implode('|', array_map(fn ($p) => preg_quote(ltrim($p, '/'), '~'), array_keys(self::FOLDED))).')[\'")]~';

        foreach (File::allFiles(resource_path('views/marketing')) as $view) {
            // Notes in a comment name a page's design neighbours; only a link is a problem, and a
            // link here is always a quoted path.
            $this->assertDoesNotMatchRegularExpression($pattern, preg_replace('/\{\{--.*?--\}\}/s', '', $view->getContents()), $view->getRelativePathname().' still links a folded page');
        }
    }
}
