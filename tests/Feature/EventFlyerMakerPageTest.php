<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * /event-flyer-maker, the free event flyer and poster maker.
 *
 * The page is a marketing page like /event-agenda-maker (nexus only, in the sitemap and the
 * keyword map), and the tool on it runs in the visitor's browser alone: nothing typed is sent or
 * rendered by the server, and the pictures are never uploaded. What can be checked without a
 * browser is run here in Node: the state a reload restores, the contrast rules the designs draw
 * with, the crop around a focal point and the date in the flyer's language.
 */
class EventFlyerMakerPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_renders_with_its_keyword_in_the_title_and_the_h1(): void
    {
        $html = $this->get('/event-flyer-maker')->assertOk()->getContent();

        preg_match('~<title>(.*?)</title>~s', $html, $title);
        preg_match('~<h1\b[^>]*>(.*?)</h1>~s', $html, $h1);

        $keyword = config('marketing_keywords./event-flyer-maker.keyword');
        $this->assertSame('event flyer maker', $keyword);
        $this->assertStringContainsStringIgnoringCase($keyword, html_entity_decode($title[1] ?? ''));
        $this->assertStringContainsStringIgnoringCase($keyword, preg_replace('/\s+/', ' ', strip_tags($h1[1] ?? '')));
    }

    public function test_the_tool_mounts_on_an_element_with_no_template_in_it(): void
    {
        $html = $this->get('/event-flyer-maker')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<div id="event-flyer-maker" data-vue-root ~', $html);
        preg_match('~<div id="event-flyer-maker" data-vue-root[^>]*>(.*?)</section>~s', $html, $mount);
        $this->assertNotEmpty($mount, 'the mount element is missing');
        $this->assertStringNotContainsString('{{', $mount[1], 'Vue would compile a mustache inside the mount');
        $this->assertStringNotContainsString('<form', $mount[1], 'the tool sends nothing, so it has no form');
    }

    public function test_the_fonts_are_this_sites_own_and_the_languages_are_the_apps(): void
    {
        $html = $this->get('/event-flyer-maker')->assertOk()->getContent();

        preg_match('~<div id="event-flyer-maker"[^>]*data-font-base="([^"]+)"[^>]*data-languages="([^"]+)"~', $html, $m);
        $this->assertNotEmpty($m, 'the mount carries no font base or language list');
        $this->assertSame(asset('vendor/fonts'), html_entity_decode($m[1]));
        $this->assertSame(array_keys(config('app.supported_languages')), json_decode(html_entity_decode($m[2]), true));

        // Every face a pairing names is one of the local copies, so nothing is fetched from a font host.
        $fonts = file_get_contents(resource_path('js/flyer-maker/fonts.js'));
        preg_match_all("~face\\('([^']+)'~", $fonts, $display);
        preg_match_all("~(?:latin|he|ar): '([^']+)'~", $fonts, $text);
        $families = array_unique(array_merge($display[1], $text[1]));
        $this->assertGreaterThan(20, count($families), 'fixture: the pairings name their faces');
        foreach ($families as $family) {
            $this->assertFileExists(public_path('vendor/fonts/'.str_replace(' ', '_', $family).'/font.css'), "{$family} has no local copy");
        }
        $this->assertStringNotContainsString('fonts.googleapis', $fonts.file_get_contents(resource_path('js/flyer-maker/render.js')));
    }

    public function test_the_page_carries_the_guide_the_questions_and_the_way_to_publish(): void
    {
        $this->get('/event-flyer-maker')
            ->assertOk()
            ->assertSee('What makes a flyer', false)
            ->assertSee('One next step: a link or a QR code')
            ->assertSee('How do I print the flyer or save it as a PDF?')
            ->assertSee('Make the event page', false)
            ->assertSee(app_url('/sign_up'), false);
    }

    public function test_the_guide_is_a_short_read(): void
    {
        $html = $this->get('/event-flyer-maker')->assertOk()->getContent();
        preg_match('~<section id="guide"[^>]*>(.*?)</section>~s', $html, $guide);
        $words = str_word_count(html_entity_decode(strip_tags($guide[1] ?? '')));

        $this->assertGreaterThanOrEqual(400, $words);
        $this->assertLessThanOrEqual(700, $words);
    }

    public function test_the_page_describes_itself_and_carries_no_faq_or_howto_markup(): void
    {
        $html = $this->get('/event-flyer-maker')->assertOk()->getContent();

        $this->assertStringContainsString('"@type":"WebPage"', str_replace(' ', '', $html));
        $this->assertStringNotContainsString('FAQPage', $html);
        $this->assertStringNotContainsString('HowTo', $html);
    }

    public function test_it_is_listed_in_the_sitemap_and_in_llms_txt(): void
    {
        $sitemap = $this->get('/sitemap-pages.xml')->assertOk()->streamedContent();
        $this->assertStringContainsString(url('/event-flyer-maker').'</loc>', $sitemap);
        $this->assertArrayHasKey('/event-flyer-maker', config('sitemap_lastmod'));

        $this->assertStringContainsString(
            '(https://eventschedule.com/event-flyer-maker)',
            file_get_contents(public_path('llms.txt'))
        );
    }

    public function test_the_print_stylesheet_prints_the_flyer_alone(): void
    {
        $html = $this->get('/event-flyer-maker')->assertOk()->getContent();

        $this->assertStringContainsString('body > *:not(#fm-print-root) { display: none !important; }', $html);
        $this->assertStringContainsString('id="fm-print-root"', file_get_contents(resource_path('js/components/FlyerMaker.vue')));
    }

    /**
     * The state a reload restores, the colour rules, the crop, the dates and the file name, worked
     * in Node from the modules the browser runs. Not skipped when node is missing, for the reason
     * TicketFeesTest gives.
     */
    public function test_the_browser_works_out_the_state_the_colours_the_crop_and_the_dates(): void
    {
        $out = $this->node(<<<'JS'
            const F = await import(process.argv[1] + '/flyer.js');
            const stored = F.cleanState({ title: 'A'.repeat(500), design: 'nope', size: 'a4', accent: 'red', start: '25:00', end: '23:30', zoom: 9, focusX: -2, lang: 'he' });
            const base = { ...F.sampleState(), date: '2027-03-12', start: '20:00', end: '23:30' };
            const en = F.buildContentParts(base, 'en');
            const he = F.buildContentParts({ ...base, title: 'ערב ג׳אז בנמל' }, 'en');
            const ar = F.buildContentParts({ ...base, title: 'أمسية جاز' }, 'en');
            const custom = F.buildContentParts({ ...base, when: 'Every Friday in June' }, 'en');
            console.log(JSON.stringify({
                stored: [stored.title.length, stored.design, stored.size, stored.accent, stored.start, stored.end, stored.zoom, stored.focusX, stored.lang],
                bad: F.cleanState('nope'),
                en: [en.dir, en.when.long, en.when.time, en.when.weekdayShort, en.when.day, en.when.monthShort],
                he: [he.dir, he.lang, he.when.time],
                ar: [ar.dir, ar.lang],
                custom: [custom.when.long, custom.when.time],
                inkOnYellow: F.inkOn('#f2b705'),
                inkOnBlue: F.inkOn('#2e6be6'),
                readable: F.contrast(F.readableOn('#f2b705', '#ffffff'), '#ffffff'),
                readableDark: F.contrast(F.readableOn('#111111', '#0d0d0f'), '#0d0d0f'),
                scrims: [F.scrimAlpha(0.05), F.scrimAlpha(1), F.scrimAlpha(0.5)],
                crop: F.coverCrop(4000, 3000, 1080, 1080, 0.9, 0.5, 1),
                cropZoom: F.coverCrop(4000, 3000, 1080, 1920, 0.5, 0.2, 2),
                qr: [F.qrTarget('harborarts.org/jazz'), F.qrTarget('https://x.org'), F.qrTarget('@handle'), F.linkLabel('https://www.example.com/')],
                file: F.fileName('Ünïty Night: 2027!', 'gig', 'story', 'png'),
            }));
            JS);

        $this->assertSame([160, 'spotlight', 'a4', '#f05a28', '', '23:30', 3, 0, 'he'], $out['stored']);
        $this->assertNull($out['bad']);

        $this->assertSame(['ltr', 'Friday, March 12', '8 PM – 11:30 PM', 'Fri', '12', 'Mar'], $out['en']);
        // A Hebrew or Arabic name lays the flyer out right to left, with the date in that language,
        // and a 24-hour clock keeps its minutes ("20:00", never a bare "20").
        $this->assertSame(['rtl', 'he', '20:00 – 23:30'], $out['he']);
        $this->assertSame(['rtl', 'ar'], $out['ar']);
        $this->assertSame(['Every Friday in June', ''], $out['custom']);

        $this->assertSame('#16120f', $out['inkOnYellow'], 'dark text on a light accent');
        $this->assertSame('#ffffff', $out['inkOnBlue']);
        $this->assertGreaterThanOrEqual(4.5, $out['readable']);
        $this->assertGreaterThanOrEqual(4.5, $out['readableDark']);

        // A dark photo still gets a base; a white one gets a scrim dark enough for white to read.
        [$dark, $white, $mid] = $out['scrims'];
        $this->assertSame(0.35, $dark);
        $this->assertGreaterThanOrEqual(0.53, $white);
        $this->assertGreaterThan($dark, $mid);
        foreach ([[1, $white], [0.5, $mid]] as [$l, $a]) {
            $behind = $l * (1 - $a) ** 2.2;
            $this->assertGreaterThanOrEqual(4.5, 1.05 / ($behind + 0.05), "white on a scrim of {$a} over luminance {$l}");
        }

        // The square is cut from the far right, where the focal point is, and stays inside the photo.
        $this->assertSame(['sx' => 1000, 'sy' => 0, 'sw' => 3000, 'sh' => 3000], $out['crop']);
        $this->assertEqualsWithDelta(843.75 / 2, $out['cropZoom']['sw'] / 2, 0.01);
        $this->assertGreaterThanOrEqual(0, $out['cropZoom']['sy']);

        $this->assertSame(['https://harborarts.org/jazz', 'https://x.org', '', 'example.com'], $out['qr']);
        $this->assertSame('unity-night-2027-flyer-gig-story.png', $out['file']);
    }

    /**
     * The QR code is the agenda maker's encoder, which EventAgendaMakerModulesTest holds module for
     * module to BaconQrCode's, so the flyer maker has no second encoder of its own to drift.
     */
    public function test_the_qr_code_comes_from_the_shared_encoder(): void
    {
        $render = file_get_contents(resource_path('js/flyer-maker/render.js'));

        $this->assertStringContainsString("import { encodeQr } from '../agenda-maker/qr.js';", $render);
        $this->assertFileDoesNotExist(resource_path('js/flyer-maker/qr.js'));
    }

    private function node(string $script): array
    {
        $process = new Process(['node', '--input-type=module', '-e', $script, resource_path('js/flyer-maker')]);
        $process->run();
        $this->assertTrue(
            $process->isSuccessful(),
            "The flyer maker did not run in Node. If node is missing, install it.\n".$process->getErrorOutput()
        );

        return json_decode($process->getOutput(), true);
    }
}
