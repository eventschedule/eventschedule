<?php

namespace Tests\Feature;

use App\Services\Marketing\DiscoveryWalls;
use App\Services\Marketing\HeroExperiment;
use App\Services\Marketing\SeoUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CreatesScheduleData;
use Tests\Support\HomepageHtml;
use Tests\TestCase;

/**
 * Today's homepage and the one before it in one document, for HeroExperiment::PAIR_ROUND.
 *
 * The document is one copy kept at the edge for everybody, so the browser picks. What can go wrong is
 * silent: a pick made after a page is parsed shows one page and then the other, a page that is not
 * walled off has its styles, scripts and ids at work inside its rival, and a rival that lost a link
 * or a name box loses the test for that reason alone.
 */
class HomepagePairTest extends TestCase
{
    use CreatesScheduleData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.is_nexus' => true]);
        Cache::flush();
        HeroExperiment::useVariants(null);
    }

    protected function tearDown(): void
    {
        HeroExperiment::useVariants(null);

        parent::tearDown();
    }

    private function html(): string
    {
        return $this->get('/')->assertOk()->getContent();
    }

    private function xpath(string $html): \DOMXPath
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    /** The pick is made in the head, before the first thing either page prints. */
    public function test_the_pick_is_made_before_either_page_is_parsed(): void
    {
        $html = $this->html();
        $gate = "if (window.esHome === 'full') { document.write('<template>'); }";

        $pick = strpos($html, 'window.esHome = {"pair_lights":"new","pair_classic":"full"}[key]');
        $this->assertNotFalse($pick, 'the picker no longer says which page its variant is');
        $this->assertLessThan(strpos($html, $gate), $pick);
        $this->assertLessThan(strpos($html, '</head>'), $pick);

        // Today's page is closed off twice for a visitor given the old one: its styles, then itself.
        $this->assertSame(2, substr_count($html, $gate));
        $this->assertSame(3, substr_count($html, '</template>'), 'each closing tag has its opening one');
        $this->assertLessThan(strpos($html, 'class="hm"'), strrpos($html, $gate));
        $this->assertLessThan(strpos($html, 'class="hm"'), strpos($html, '</head>'));
    }

    /** With no script a visitor, or a crawler, has today's page: the old one is only in the template. */
    public function test_the_old_page_is_wholly_inside_its_template(): void
    {
        $html = $this->html();
        $old = HomepageHtml::before($html);
        $today = HomepageHtml::today($html);

        $this->assertStringContainsString('hp-hero', $old);
        $this->assertStringContainsString('<h1', $old);
        $this->assertStringNotContainsString('<template', $old, 'a template inside would close the outer one early');

        foreach (['class="es-hero hp-hero"', 'class="hp-finale-poster"', 'es-claim-hero', 'data-cast-pick', 'canvas-confetti'] as $part) {
            $this->assertStringNotContainsString($part, $today, "{$part} is outside the template");
        }

        $this->assertSame(1, substr_count($today, '<h1'));
        $this->assertStringContainsString('data-hm-name', $today);
    }

    public function test_no_id_is_on_the_old_page_twice_or_on_what_is_around_both(): void
    {
        $html = $this->html();
        $ids = fn (string $part) => array_map(fn ($el) => $el->getAttribute('id'), iterator_to_array($this->xpath($part)->query('//*[@id]')));

        $old = $ids('<div>'.HomepageHtml::before($html).'</div>');
        $this->assertSame([], array_keys(array_filter(array_count_values($old), fn ($n) => $n > 1)));

        // The header, the footer and the notices are there with either page.
        $around = preg_replace('~<div class="hm".*?(?=<footer)~s', '', HomepageHtml::today($html));
        $this->assertSame([], array_values(array_intersect($old, $ids($around))));
    }

    /** What the old page sells with: its own words, both name boxes, the film and the fees. */
    public function test_the_old_page_is_whole(): void
    {
        $old = HomepageHtml::before($this->html());
        $x = $this->xpath('<div>'.$old.'</div>');
        $copy = HeroExperiment::copyOf('pair_classic');

        $this->assertSame($copy['line1'], trim($x->query('//*[@data-hero="l1"]')->item(0)->textContent));
        $this->assertSame($copy['subtitle'], trim($x->query('//*[@data-hero="sub"]')->item(0)->textContent));
        $this->assertStringNotContainsString(e(HeroExperiment::copyOf('pair_lights')['subtitle']), $old);

        foreach (['es-claim-hero', 'es-claim-input'] as $id) {
            $this->assertSame(1, $x->query('//input[@id="'.$id.'"]')->length, $id);
            $this->assertSame(1, $x->query('//label[@for="'.$id.'"]')->length, $id);
        }
        foreach (['top', 'showcase', 'features', 'tickets', 'discover', 'claim'] as $section) {
            $this->assertSame(1, $x->query('//*[@id="'.$section.'"]')->length, $section);
        }

        $this->assertGreaterThan(4, $x->query('//a[contains(@href, "/sign_up")]')->length);
        $this->assertSame(1, $x->query('//*[@data-hp-dock]')->length, 'the phone has lost its button');
        $this->assertGreaterThan(0, $x->query('//*[@data-video-open]')->length);
        $this->assertSame(4, $x->query('//*[@data-cast-pick]')->length);
        $this->assertStringContainsString('data-fee-total="eventbrite"', $old);
    }

    /** ?home=new and ?home=old are links to hand to somebody: the page is shown and nothing is counted. */
    public function test_either_page_can_be_asked_for_and_is_not_counted(): void
    {
        $html = $this->html();

        $this->assertStringContainsString("{ 'new': 'new', old: 'full', full: 'full' }", $html);
        $asked = strpos($html, 'if (window.esHomeAsked) {');
        $this->assertNotFalse($asked);
        $this->assertLessThan(strpos($html, 'var weights ='), $asked, 'a forced page must return before the pick and its beacons');

        // The server never reads it: one stored copy answers all three addresses.
        $strip = fn ($body) => preg_replace(['/nonce="[^"]*"/', '/<meta name="csrf-token"[^>]*>/'], '', $body);
        $this->assertSame(strlen($strip($html)), strlen($strip($this->get('/?home=old')->assertOk()->getContent())));

        // And the preview address is no second page to a search engine.
        $this->assertStringContainsString('<link rel="canonical" href="'.SeoUtils::siteUrl(), $this->get('/?home=old')->getContent());
        $this->assertStringNotContainsString('home=old"', $this->get('/?home=old')->getContent());
    }

    public function test_the_picker_is_not_printed_off_the_nexus(): void
    {
        config(['app.is_nexus' => false]);

        $page = HeroExperiment::forPage();
        $this->assertFalse($page['both']);
        $this->assertSame('new', $page['page']);
    }

    /** From the request after an end the kept page is printed alone, in the open. */
    public function test_an_ended_round_prints_the_page_it_was_ended_on_alone(): void
    {
        HeroExperiment::end('pair_classic');
        Cache::flush();

        $old = $this->html();
        $this->assertStringNotContainsString('<template', $old);
        $this->assertStringNotContainsString('data-hm-name', $old);
        $this->assertSame(1, $this->xpath($old)->query('//h1')->length);
        $this->assertSame(1, $this->xpath($old)->query('//input[@id="es-claim-hero"]')->length);

        HeroExperiment::reset();
        HeroExperiment::end('pair_lights');
        Cache::flush();

        $new = $this->html();
        $this->assertStringNotContainsString('<template', $new);
        $this->assertStringNotContainsString('es-claim-hero', $new);
        $this->assertStringContainsString('data-hm-name', $new);
    }

    /** The old wall keeps its rule, one event for each schedule, and follows a change at once. */
    public function test_the_old_wall_has_one_event_for_each_schedule_and_follows_a_change(): void
    {
        config(['marketing.wall_cache_seconds' => 600]);

        $role = $this->createRole($this->createOwner(), 'venue', ['name' => 'Corner Room']);
        $first = $this->createEvent($role, ['name' => 'First Night', 'flyer_image_url' => 'flyer_first.png', 'starts_at' => now()->addDays(2)]);
        $this->createEvent($role, ['name' => 'Second Night', 'flyer_image_url' => 'flyer_second.png', 'starts_at' => now()->addDays(3)]);

        $this->assertSame(['First Night'], DiscoveryWalls::classic()->pluck('name')->all());
        $this->assertTrue(Cache::has(DiscoveryWalls::classicCacheKey()));

        $first->delete();
        $this->assertSame(['Second Night'], DiscoveryWalls::classic()->pluck('name')->all());
    }
}
