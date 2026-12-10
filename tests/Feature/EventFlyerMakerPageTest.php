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
     * How a flyer starts: the six templates, the recent flyers put aside (the list the free tools
     * share, ../tools/recent.js) and the hand-over from the agenda this browser's agenda maker has
     * saved, worked in Node from the modules the browser runs.
     */
    public function test_a_flyer_starts_from_a_template_a_recent_flyer_or_the_saved_agenda(): void
    {
        $out = $this->node(<<<'JS'
            const dir = process.argv[1];
            const F = await import(dir + '/flyer.js');
            const T = await import(dir + '/templates.js');
            const R = await import(dir + '/recent.js');
            const A = await import(dir + '/from-agenda.js');
            const memory = () => { const data = {}; return { getItem: (k) => (k in data ? data[k] : null), setItem: (k, v) => { data[k] = String(v); }, data }; };

            const mine = { ...F.sampleState(), size: 'story', paper: 'letter', lang: 'de', design: 'minimal', accent: '#123456' };
            const from = new Date(2027, 0, 6);
            const templates = T.TEMPLATES.map((t) => {
                const s = T.templateState(t.id, mine, from);
                const clean = F.cleanState(s);
                return [t.id, t.name, s.design, s.accent, s.size, s.paper, s.lang, s.fonts, s.date > '2027-01-19', new Date(s.date + 'T12:00:00').getDay() === t.weekday, JSON.stringify(clean) === JSON.stringify(s), s.title.length > 0];
            });

            const store = memory();
            let list = R.keep([], F.emptyState(mine));
            const empty = list.length;
            list = R.keep(list, { ...mine, title: 'One' }, 1, { photo: true });
            list = R.keep(list, { ...mine, title: 'Two', focusX: 0.2 }, 2);
            list = R.keep(list, { ...mine, title: 'One', focusX: 0.9 }, 3, { photo: true });
            const early = list.map((i) => [i.name, i.meta]);
            for (let i = 0; i < 8; i++) { list = R.keep(list, { ...mine, title: `Flyer ${i}` }, 10 + i); }
            R.writeRecent(store, list);
            const back = R.readRecent(store);
            store.setItem(R.RECENT_KEY, JSON.stringify({ v: 1, items: [{ id: 'a1', at: 5, state: { title: '', tagline: '', venue: 'Hall' }, meta: { photo: true, evil: 'x', '<b>': true } }, { state: 'nope' }] }));
            const hand = R.readRecent(store);

            const agendaStore = memory();
            const none = A.readAgenda(agendaStore);
            agendaStore.setItem(A.AGENDA_KEY, JSON.stringify({ name: '  ', rows: [{ title: 'x' }] }));
            const nameless = A.readAgenda(agendaStore);
            agendaStore.setItem(A.AGENDA_KEY, JSON.stringify({ name: 'Planning Day', date: '2027-02-03', days: 2, rows: [
                { day: 2, start: '08:00', title: 'Day two' }, { day: 1, start: '', title: 'Coffee', where: 'Lobby' },
                { day: 1, start: '10:15', title: 'Talk', where: 'Main room' }, { day: 1, start: '09:45', title: 'Doors', where: 'Main room' },
            ] }));
            const fromAgenda = A.flyerFromAgenda(A.readAgenda(agendaStore), mine);
            agendaStore.setItem(A.AGENDA_KEY, JSON.stringify({ name: 'Webinar', timezone: 'America/New_York', rows: [{ title: 'Talk', where: 'Zoom' }] }));
            const online = A.flyerFromAgenda(A.readAgenda(agendaStore), mine);

            console.log(JSON.stringify({
                templates,
                recent: [empty, back.length, back.map((i) => i.name).slice(0, 2), early, back[back.length - 1].name],
                hand: [hand.length, hand[0].id, hand[0].meta, R.recentLabel(hand[0])],
                agenda: [none, nameless, fromAgenda.title, fromAgenda.date, fromAgenda.start, fromAgenda.venue, fromAgenda.mode, fromAgenda.design, fromAgenda.size, fromAgenda.paper, fromAgenda.price],
                online: [online.mode, online.online, online.venue, online.start],
            }));
            JS);

        $this->assertSame(['gig', 'party', 'workshop', 'fundraiser', 'meetup', 'market'], array_column($out['templates'], 0));
        $this->assertSame(['Gig', 'Party', 'Workshop', 'Fundraiser', 'Meetup', 'Market'], array_column($out['templates'], 1));
        $this->assertCount(6, array_unique(array_column($out['templates'], 2)), 'each template has a design of its own');
        foreach ($out['templates'] as [$id, , $design, $accent, $size, $paper, $lang, $fonts, $later, $weekday, $clean, $title]) {
            $this->assertNotSame('minimal-#123456', "{$design}-{$accent}", $id);
            // The visitor's size, paper and language of the date are kept; the fonts follow the design.
            $this->assertSame(['story', 'letter', 'de', 'auto'], [$size, $paper, $lang, $fonts], $id);
            $this->assertTrue($later, "{$id} is dated two weeks out or more");
            $this->assertTrue($weekday, "{$id} falls on its own day of the week");
            $this->assertTrue($clean, "{$id} survives a reload unchanged");
            $this->assertTrue($title, $id);
        }

        // An empty flyer is not kept; the same flyer twice is one entry (a moved photo is not a new
        // flyer); five at most, newest first; whether it had a photo rides along.
        [$empty, $count, $newest, $early, $oldest] = $out['recent'];
        $this->assertSame(0, $empty);
        $this->assertSame([['One', ['photo' => true]], ['Two', []]], $early);
        $this->assertSame(5, $count);
        $this->assertSame(['Flyer 7', 'Flyer 6'], $newest);
        $this->assertSame('Flyer 3', $oldest);
        $this->assertSame([1, 'a1', ['photo' => true], 'Hall'], $out['hand'], 'a hand-edited entry is cleaned, its flags kept only when true or false');

        // The agenda: nothing saved, or no name, offers nothing; otherwise its name, date, first
        // start time on the first day and the place most items are in.
        [$none, $nameless] = $out['agenda'];
        $this->assertNull($none);
        $this->assertNull($nameless);
        $this->assertSame(['Planning Day', '2027-02-03', '09:45', 'Main room', 'venue', 'minimal', 'story', 'letter', ''], array_slice($out['agenda'], 2));
        $this->assertSame(['online', 'Online', '', ''], $out['online']);
    }

    /** The caption Copy caption writes, the four size chips and the paper each locale starts on. */
    public function test_the_caption_the_size_chips_and_the_paper(): void
    {
        $out = $this->node(<<<'JS'
            const F = await import(process.argv[1] + '/flyer.js');
            const base = { ...F.sampleState(), date: '2027-03-12', start: '20:00', end: '23:30', link: 'harborarts.org/jazz' };
            console.log(JSON.stringify({
                caption: F.caption(base, 'en'),
                online: F.caption({ ...base, mode: 'online', online: 'Live on YouTube', price: '', link: '' }, 'en'),
                hebrew: F.caption({ ...base, title: 'ערב ג׳אז', link: 'https://x.org/a' }, 'en').split('\n').slice(0, 3),
                empty: F.caption(F.emptyState(base), 'en'),
                chips: ['square', 'story', 'landscape', 'a4', 'letter', 'nope'].map(F.chipOf),
                sizes: [F.sizeOf('post'), F.sizeOf('story'), F.sizeOf('wide'), F.sizeOf('print', 'letter'), F.sizeOf('print', 'a4'), F.sizeOf('print', 'nope')],
                print: ['a4', 'letter', 'square'].map(F.isPrint),
                papers: ['en-US', 'en-CA', 'es-MX', 'en-GB', 'de-DE', 'es-ES', ''].map((l) => F.defaultPaper(l)),
                stored: [F.cleanState({ size: 'letter', paper: 'a4' }).paper, F.cleanState({ size: 'square', paper: 'letter' }).paper, F.cleanState({ size: 'square', paper: 'x' }).paper === F.defaultPaper()],
                has: [F.hasContent(F.emptyState(base)), F.hasContent({ ...F.emptyState(base), venue: 'Hall' })],
            }));
            JS);

        $this->assertSame("Midnight Jazz Session\nFriday, March 12, 8 PM – 11:30 PM\nThe Blue Room, 214 Harbor Street\n\$15 advance, \$20 at the door\nhttps://harborarts.org/jazz", $out['caption']);
        $this->assertSame("Midnight Jazz Session\nFriday, March 12, 8 PM – 11:30 PM\nLive on YouTube", $out['online']);
        $this->assertSame(['ערב ג׳אז', 'יום שישי, 12 במרץ, 20:00 – 23:30', 'The Blue Room, 214 Harbor Street'], $out['hebrew']);
        $this->assertSame('', $out['empty']);
        $this->assertSame(['post', 'story', 'wide', 'print', 'print', 'post'], $out['chips']);
        $this->assertSame(['square', 'story', 'landscape', 'letter', 'a4', 'a4'], $out['sizes']);
        $this->assertSame([true, true, false], $out['print']);
        $this->assertSame(['letter', 'letter', 'letter', 'a4', 'a4', 'a4', 'a4'], $out['papers']);
        $this->assertSame(['letter', 'letter', true], $out['stored']);
        $this->assertSame([false, true], $out['has']);
    }

    /**
     * The tool is laid out like the agenda maker, from the pieces the two share, with the whole
     * flyer always in view; and the copy that went with the old layout is gone.
     */
    public function test_the_maker_is_laid_out_like_the_agenda_maker(): void
    {
        $html = $this->get('/event-flyer-maker')->assertOk()->getContent();
        $vue = file_get_contents(resource_path('js/components/FlyerMaker.vue'));
        $stage = file_get_contents(resource_path('js/flyer-maker/FlyerStage.vue'));

        $this->assertStringContainsString('Free, no account. Download it for Instagram or print it.', $html);
        $this->assertStringContainsString('Choose Print above the flyer, then press Download PDF', $html);
        $this->assertStringContainsString('#es-support-chat-host { display: none !important; }', $html, 'the phone bar is not covered by the chat launcher');
        $this->assertStringContainsString('html.fm-full-open, html.fm-full-open body { overflow: hidden; }', $html);
        $this->assertStringNotContainsString('Eight designs with real typography', $html, 'the hero is one line');

        foreach (["from '../tools/ActionBar.vue'", "from '../tools/StartChooser.vue'", "from '../tools/ToastMessage.vue'", "from '../tools/phone.js'", "from '../tools/toast.js'"] as $shared) {
            $this->assertStringContainsString($shared, $vue);
            $this->assertStringContainsString(str_replace("'../tools/", "'../tools/", $shared), file_get_contents(resource_path('js/components/AgendaMaker.vue')), 'the agenda maker uses the same piece');
        }
        $this->assertStringContainsString("from '../tools/recent.js'", file_get_contents(resource_path('js/flyer-maker/recent.js')));
        $this->assertStringContainsString("from '../tools/recent.js'", file_get_contents(resource_path('js/agenda-maker/recent.js')));

        $this->assertStringContainsString('Saved in this browser. Nothing leaves it unless you publish.', $vue);
        $this->assertStringContainsString('Done. Next: publish it as a free event page', $vue);
        $this->assertStringNotContainsString('window.confirm', $vue, 'starting again is undone, never confirmed');
        $this->assertStringNotContainsString('fm-focus-x', $vue, 'the focus sliders are gone: Adjust sets the point');
        $this->assertStringNotContainsString('name="fm-mode"', $vue, 'in person or online is a link, not a pair of pills');

        // Fitted to both sides of its box, never cropped or scrolled.
        $this->assertStringContainsString('const k = Math.min(w / S.w, h / S.h);', $stage);
        $this->assertStringContainsString('overflow-hidden', $stage);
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
