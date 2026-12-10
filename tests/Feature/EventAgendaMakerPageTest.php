<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * /event-agenda-maker, the free agenda, itinerary and run-of-show maker.
 *
 * The page is a marketing page like /ticket-fee-calculator (nexus only, in the sitemap and the
 * keyword map), and the tool on it runs in the visitor's browser alone: nothing typed is sent or
 * rendered by the server. The tool's own arithmetic and its two files (the plain text and the
 * .ics) are resources/js/agenda-maker/agenda.js, run here in Node.
 */
class EventAgendaMakerPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_renders_with_its_keyword_in_the_title_and_the_h1(): void
    {
        $html = $this->get('/event-agenda-maker')->assertOk()->getContent();

        preg_match('~<title>(.*?)</title>~s', $html, $title);
        preg_match('~<h1\b[^>]*>(.*?)</h1>~s', $html, $h1);

        $keyword = config('marketing_keywords./event-agenda-maker.keyword');
        $this->assertSame('event agenda maker', $keyword);
        $this->assertStringContainsStringIgnoringCase($keyword, html_entity_decode($title[1] ?? ''));
        $this->assertStringContainsStringIgnoringCase($keyword, preg_replace('/\s+/', ' ', strip_tags($h1[1] ?? '')));
    }

    public function test_the_tool_mounts_on_an_element_with_no_template_in_it(): void
    {
        $html = $this->get('/event-agenda-maker')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~<div id="event-agenda-maker" data-vue-root[ >]~', $html);
        preg_match('~<div id="event-agenda-maker" data-vue-root[^>]*>(.*?)</section>~s', $html, $mount);
        $this->assertNotEmpty($mount, 'the mount element is missing');
        $this->assertStringNotContainsString('{{', $mount[1], 'Vue would compile a mustache inside the mount');
        $this->assertStringNotContainsString('<form', $mount[1], 'the tool posts only its Publish, by script, so it has no form');
    }

    public function test_the_page_carries_the_guide_the_questions_and_the_way_to_publish(): void
    {
        $this->get('/event-agenda-maker')
            ->assertOk()
            ->assertSee('Agenda, itinerary', false)
            ->assertSee('Run of show')
            ->assertSee('How do I save my agenda as a PDF?')
            ->assertSee('Publish this as a live schedule', false)
            ->assertSee(app_url('/sign_up'), false);
    }

    public function test_the_page_describes_itself_and_carries_no_faq_markup(): void
    {
        $html = $this->get('/event-agenda-maker')->assertOk()->getContent();

        $this->assertStringContainsString('"@type":"WebPage"', str_replace(' ', '', $html));
        $this->assertStringNotContainsString('FAQPage', $html);
    }

    public function test_it_is_listed_in_the_sitemap_and_in_llms_txt(): void
    {
        $sitemap = $this->get('/sitemap-pages.xml')->assertOk()->streamedContent();
        $this->assertStringContainsString(url('/event-agenda-maker').'</loc>', $sitemap);
        $this->assertArrayHasKey('/event-agenda-maker', config('sitemap_lastmod'));

        $this->assertStringContainsString(
            '(https://eventschedule.com/event-agenda-maker)',
            file_get_contents(public_path('llms.txt'))
        );
    }

    public function test_the_print_stylesheet_prints_the_agenda_alone(): void
    {
        $html = $this->get('/event-agenda-maker')->assertOk()->getContent();

        $this->assertStringContainsString('body > *:not(#am-print-root) { display: none !important; }', $html);
        $this->assertStringContainsString('id="am-print-root"', file_get_contents(resource_path('js/components/AgendaMaker.vue')));
    }

    /**
     * The times an item without one follows on from, the text a visitor copies, and the calendar
     * file: worked in Node from the module the browser runs. Not skipped when node is missing, for
     * the reason TicketFeesTest gives.
     */
    public function test_the_browser_works_out_the_times_the_text_and_the_calendar_file(): void
    {
        $module = resource_path('js/agenda-maker/agenda.js');
        $script = <<<'JS'
            const A = await import(process.argv[1]);
            const row = (day, start, duration, title, who = '', where = '', note = '') =>
                ({ id: 'x' + title.length, day, start, duration, title, who, where, note });
            const state = {
                name: 'Retreat, day one', date: '2026-04-18', days: 2, layout: 'agenda', clock: '12',
                rows: [
                    row(1, '09:00', '30', 'Coffee'),
                    row(1, '', '45', 'Talk; part one', 'Dana Lee', 'Hall B'),
                    row(1, '', '', 'Lunch'),
                    row(2, '23:30', '90', 'Night walk', '', 'Gate'),
                    row(1, '', '', ''),
                ],
            };
            const groups = A.resolve(state);
            const ics = A.toIcs(state);
            const stored = A.cleanState({ days: 99, layout: 'nope', rows: [{ start: '25:00', duration: 'x', title: 'A' }] });
            console.log(JSON.stringify({
                times: groups.map((g) => g.rows.map((r) => [r.startMin, r.endMin, r.startAuto])),
                text: A.toPlainText(state, 'en'),
                ics: ics.text,
                count: ics.count,
                stored: { days: stored.days, layout: stored.layout, start: stored.rows[0].start, duration: stored.rows[0].duration },
                clock24: A.formatTime(1500, '24'),
                file: A.fileName('Ünïty Day: 2026!', 'ics'),
            }));
            JS;

        $process = new Process(['node', '--input-type=module', '-e', $script, $module]);
        $process->run();
        $this->assertTrue(
            $process->isSuccessful(),
            "The agenda maker did not run in Node. If node is missing, install it.\n".$process->getErrorOutput()
        );
        $out = json_decode($process->getOutput(), true);

        // Day 1: 9:00 typed, then two rows that follow on; Lunch has no length, so the empty row
        // after it has no time. Day 2 keeps its own clock.
        $this->assertSame([
            [[540, 570, false], [570, 615, true], [615, null, true], [null, null, false]],
            [[1410, 1500, false]],
        ], $out['times']);

        $this->assertStringContainsString("9:30 AM to 10:15 AM  Talk; part one\n   Dana Lee, Hall B\n", $out['text']);
        $this->assertStringContainsString('DAY 2: SUNDAY, APRIL 19', $out['text']);

        // A floating time (no zone), past midnight onto the next date, escaped and CRLF-ended.
        $this->assertSame(4, $out['count'], 'every item with a start time, and no empty row');
        $this->assertStringContainsString("DTSTART:20260419T233000\r\nDTEND:20260420T010000\r\n", $out['ics']);
        $this->assertStringContainsString("SUMMARY:Talk\\; part one\r\n", $out['ics']);
        $this->assertStringContainsString("X-WR-CALNAME:Retreat\\, day one\r\n", $out['ics']);
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $out['ics']);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $out['ics']);

        $this->assertSame(['days' => 14, 'layout' => 'agenda', 'start' => '', 'duration' => ''], $out['stored']);
        $this->assertSame('01:00', $out['clock24']);
        $this->assertSame('unity-day-2026.ics', $out['file']);
    }

    /**
     * The styles (resources/js/agenda-maker/styles.js): an older or broken saved look opens on
     * the defaults, and no accent a visitor can pick, from any swatch or the custom picker, puts
     * text on a ground it does not read on.
     */
    public function test_the_styles_read_back_any_saved_look_and_keep_every_colour_readable(): void
    {
        $out = $this->runNode('js/agenda-maker/styles.js', <<<'JS'
            const S = await import(process.argv[1]);
            const grid = [];
            for (let r = 0; r <= 255; r += 51) for (let g = 0; g <= 255; g += 51) for (let b = 0; b <= 255; b += 51) {
                grid.push('#' + [r, g, b].map((v) => v.toString(16).padStart(2, '0')).join(''));
            }
            let worst = { onAccent: 21, accentInk: 21, accentInkSoft: 21, festival: 21, line: 21 };
            for (const style of S.STYLES) {
                for (const accent of [...grid, ...S.SWATCHES.map((s) => s.value)]) {
                    const v = S.lookVars({ ...S.defaultLook(), style: style.id, accent });
                    worst.onAccent = Math.min(worst.onAccent, S.contrast(v['--am-on-accent'], v['--am-accent']));
                    worst.accentInk = Math.min(worst.accentInk, S.contrast(v['--am-accent-ink'], v['--am-paper']));
                    worst.accentInkSoft = Math.min(worst.accentInkSoft, S.contrast(v['--am-accent-ink-soft'], v['--am-accent-soft']));
                    worst.line = Math.min(worst.line, S.contrast(v['--am-accent-line'], v['--am-paper']));
                    for (let i = 0; i < 4; i++) {
                        worst.festival = Math.min(worst.festival, S.contrast(v[`--am-c${i}-ink`], v[`--am-c${i}`]), S.contrast('#15171c', v[`--am-c${i}-soft`]));
                    }
                }
            }
            const old = S.cleanLook({ style: 'gone', accent: 'red', fonts: 'comic', paper: 'a3', show: { end: false, who: 'no' } });
            const kept = S.cleanLook({ style: 'poster', accent: '#ABC', fonts: 'mono', header: 'image', paper: 'letter', orientation: 'landscape', density: 'compact', image: 'story' });
            console.log(JSON.stringify({
                worst,
                ids: S.STYLES.map((s) => s.id),
                families: [...new Set([...S.STYLES.flatMap((s) => [s.fonts.display, s.fonts.body]), ...S.FONT_PAIRS.flatMap((p) => [p.display, p.body])])].map((f) => S.FONTS[f]?.dir || 'missing ' + f),
                old, kept,
                fromNothing: S.cleanLook(null),
                picture: [S.cleanPicture('data:image/png;base64,iVBOR=', 100), S.cleanPicture('data:image/svg+xml;base64,PHN2Zz4=', 100), S.cleanPicture('data:image/png;base64,' + 'A'.repeat(200), 100), S.cleanPicture('javascript:alert(1)', 100)],
                header: [S.headerKind({ ...S.defaultLook(), style: 'poster' }, false), S.headerKind({ ...S.defaultLook(), header: 'image' }, false), S.headerKind({ ...S.defaultLook(), header: 'image' }, true)],
                paper: [S.paperSize({ paper: 'a4', orientation: 'portrait' }), S.paperSize({ paper: 'letter', orientation: 'landscape' })],
                theme: [S.lookToTheme({ ...S.defaultLook(), style: 'poster', accent: '#2F7D32', fonts: 'serif' }), S.lookToTheme(S.defaultLook())],
                fromTheme: ['poster-2f7d32-serif', 'wedding', 'nope-123456', 'mono-zzz'].map((t) => { const l = S.themeToLook(t, { ...S.defaultLook(), paper: 'letter' }); return [l.style, l.accent, l.fonts, l.paper]; }),
                dir: [S.paperDirection({ name: 'כנס קהילה', rows: [] }), S.paperDirection({ name: '2026 Summit', rows: [] }), S.paperDirection({ name: '', rows: [{ title: 'פתיחה' }, { title: 'הפסקה' }, { title: 'Q&A' }] })],
            }));
            JS);

        // WCAG AA for text on every fill, ground and tint; 3:1 for the rules and dots drawn in the accent.
        $this->assertGreaterThanOrEqual(4.5, $out['worst']['onAccent']);
        $this->assertGreaterThanOrEqual(4.5, $out['worst']['accentInk']);
        $this->assertGreaterThanOrEqual(4.5, $out['worst']['accentInkSoft']);
        $this->assertGreaterThanOrEqual(4.5, $out['worst']['festival']);
        $this->assertGreaterThanOrEqual(3, $out['worst']['line']);

        $this->assertGreaterThanOrEqual(8, count($out['ids']));
        $css = file_get_contents(resource_path('js/agenda-maker/themes.css'));
        foreach ($out['ids'] as $id) {
            $this->assertStringContainsString(".amx-t-{$id} ", $css, "the {$id} style has no rules in themes.css");
        }

        // Every font is a file of this site: no font CDN, and nothing the page would fetch from elsewhere.
        foreach ($out['families'] as $dir) {
            $this->assertFileExists(public_path("vendor/fonts/{$dir}/font.css"));
        }
        foreach (['styles.js', 'fonts.js', 'look.js', 'themes.css', 'export-image.js', 'pictures.js', 'StylePanel.vue', 'PaperSheet.vue', 'tracks.js',
            'entry.js', 'recent.js', 'clipboard.js', 'EntryField.vue', 'ItemRows.vue', 'PasteImport.vue',
            'embed.js', 'ShareDialog.vue', 'NowNext.vue'] as $name) {
            $file = resource_path('js/agenda-maker/'.$name);
            $this->assertDoesNotMatchRegularExpression('~https?://(?!www\.w3\.org/)~', file_get_contents($file), basename($file).' reaches outside the site');
        }
        // The pieces the free tools share (the action bar, the start chooser, recent work, the phone layout).
        foreach (glob(resource_path('js/tools/*.{js,vue}'), GLOB_BRACE) as $file) {
            $this->assertDoesNotMatchRegularExpression('~https?://(?!www\.w3\.org/)~', file_get_contents($file), basename($file).' reaches outside the site');
        }

        $this->assertSame('modern', $out['old']['style']);
        $this->assertSame('', $out['old']['accent']);
        $this->assertSame('style', $out['old']['fonts']);
        $this->assertSame('a4', $out['old']['paper']);
        $this->assertFalse($out['old']['show']['end']);
        $this->assertTrue($out['old']['show']['who'], 'a value that is not a boolean keeps the default');
        $this->assertSame(['v' => 1, 'style' => 'poster', 'accent' => '#aabbcc', 'fonts' => 'mono', 'header' => 'image', 'paper' => 'letter', 'orientation' => 'landscape', 'density' => 'compact'], array_intersect_key($out['kept'], array_flip(['v', 'style', 'accent', 'fonts', 'header', 'paper', 'orientation', 'density'])));
        $this->assertSame('story', $out['kept']['image']);
        $this->assertSame($out['old']['show'] + [], $out['old']['show']);
        $this->assertSame('modern', $out['fromNothing']['style']);

        $this->assertSame(['data:image/png;base64,iVBOR=', '', '', ''], $out['picture'], 'only small PNG, JPEG or WebP data URLs are kept; never an SVG');
        $this->assertSame(['band', 'plain', 'image'], $out['header'], 'a picture header with no picture is plain');
        $this->assertSame([['width' => 794, 'height' => 1123, 'css' => 'A4 portrait'], ['width' => 1056, 'height' => 816, 'css' => 'letter landscape']], $out['paper']);
        $this->assertSame(['rtl', 'ltr', 'rtl'], $out['dir']);

        // The style travels in a share link as one word share.js accepts (a-z0-9-, 40 at most).
        $this->assertSame(['poster-2f7d32-serif', 'modern'], $out['theme']);
        $this->assertSame([
            ['poster', '#2f7d32', 'serif', 'letter'],
            ['wedding', '', 'style', 'letter'],
            ['modern', '', 'style', 'letter'],
            ['mono', '', 'style', 'letter'],
        ], $out['fromTheme']);
    }

    /**
     * Tracks: an agenda saved before them still opens, and the conference grid puts parallel
     * sessions side by side, shared ones across every column, and a day with one track back in a list.
     */
    public function test_the_conference_grid_lays_parallel_sessions_side_by_side(): void
    {
        $out = $this->runNode('js/agenda-maker/tracks.js', <<<'JS'
            const T = await import(process.argv[1]);
            const A = await import(process.argv[1].replace('tracks.js', 'agenda.js'));
            const r = (start, duration, title, track = '') => ({ id: title, day: 1, start, duration, title, who: '', where: '', note: '', track });
            const state = { name: 'Conf', date: '2026-04-18', days: 1, layout: 'grid', clock: '24', rows: [
                r('09:00', '30', 'Keynote'),
                r('09:30', '45', 'A1', 'Main stage'),
                r('09:30', '30', 'B1', 'Room 2'),
                r('09:30', '45', 'A1 again', 'main  STAGE'),
                r('10:30', '30', 'Lunch'),
                r('10:30', '30', 'B2', 'Room 2'),
                r('', '', 'Whenever', 'Room 2'),
                r('', '', 'Untimed'),
            ] };
            const day = A.resolve(state)[0];
            const grid = T.gridDay(day.rows);
            const single = T.gridDay(A.resolve({ ...state, rows: state.rows.map((x) => ({ ...x, track: x.track ? 'Only room' : '' })) })[0].rows);
            const v1 = A.cleanState({ name: 'Old', days: 1, layout: 'grid', rows: [{ start: '09:00', duration: '30', title: 'No track here' }] });
            const long = A.cleanState({ rows: [{ title: 'x', track: 'T'.repeat(300) }] });
            console.log(JSON.stringify({
                tracks: grid.tracks,
                slots: grid.slots.map((s) => [s.startMin, s.endMin, s.plenary.map((x) => x.title), s.cells && s.cells.map((c) => c.map((x) => x.title))]),
                single: [single.tracks, single.slots],
                v1: { version: v1.version, layout: v1.layout, track: v1.rows[0].track },
                long: long.rows[0].track.length,
                text: A.toPlainText(state, 'en'),
                ics: A.toIcs(state).text,
            }));
            JS);

        $this->assertSame(['Main stage', 'Room 2'], $out['tracks'], 'the same track typed twice is one column');
        $this->assertSame([
            [540, 570, ['Keynote'], null],
            [570, null, [], [['A1', 'A1 again'], ['B1']]],
            [630, 660, ['Lunch'], null],
            [630, 660, [], [[], ['B2']]],
            [660, null, [], [[], ['Whenever']]],
            [null, null, ['Untimed'], null],
        ], $out['slots']);
        $this->assertSame([['Only room'], null], $out['single'], 'one track is an ordinary list');

        $this->assertSame(['version' => 2, 'layout' => 'grid', 'track' => ''], $out['v1']);
        $this->assertSame(100, $out['long'], 'as long as a share link carries (share.js LIMITS.track)');
        $this->assertStringContainsString("09:30 to 10:15  A1\n   Main stage\n", $out['text']);
        $this->assertStringContainsString("SUMMARY:B1\r\nLOCATION:Room 2\r\n", $out['ics']);
    }

    /** The paper prints exactly as the preview: its own @page size, and its stylesheet carries no Tailwind. */
    public function test_the_paper_prints_at_its_own_size_and_carries_its_own_stylesheet(): void
    {
        $look = file_get_contents(resource_path('js/agenda-maker/look.js'));
        $this->assertStringContainsString('@page { size: ${paperSize(look).css}', $look);
        $this->assertStringContainsString("import themeCss from './themes.css?inline'", $look);

        $preview = file_get_contents(resource_path('js/components/AgendaPreview.vue'));
        preg_match('~<template>(.*)</template>~s', $preview, $template);
        preg_match_all('~(?<![:\w-])class="([^"]+)"~', $template[1], $classes);
        foreach (preg_split('/\s+/', implode(' ', $classes[1])) as $class) {
            $this->assertMatchesRegularExpression('~^amx-~', $class, "the paper uses \"{$class}\", which the picture download would not carry");
        }
    }

    /**
     * A share link carries the whole agenda in the address's hash (#a=...), which browsers never
     * send to a server. Nothing on the page may send it either: every counter and reporter here
     * (the page-view beacon, the page stats, Realtime, Google Analytics, Sentry) builds its address
     * from the path alone, and the maker never puts the agenda into the title, which Realtime sends.
     */
    public function test_no_counter_on_the_page_reads_the_share_link_in_the_hash(): void
    {
        $html = $this->get('/event-agenda-maker')->assertOk()->getContent();

        preg_match_all('~<script\b[^>]*>(.*?)</script>~s', $html, $scripts);
        $senders = array_filter($scripts[1], fn ($js) => preg_match('~sendBeacon|gtag\(|Sentry\.init|fetch\(~', $js));
        $this->assertNotEmpty($senders);
        foreach ($senders as $js) {
            $this->assertDoesNotMatchRegularExpression('~location\.href|location\.hash|document\.URL|document\.location~', $js, 'a script that sends something reads the full address');
        }

        foreach (['components/AgendaMaker.vue', 'agenda-maker/ShareDialog.vue', 'agenda-maker/NowNext.vue', 'agenda-maker/share.js'] as $file) {
            $this->assertStringNotContainsString('document.title', file_get_contents(resource_path('js/'.$file)), "{$file} sets the page title, which Realtime sends");
        }
        foreach (['resources/js/support-chat-boot.js', 'resources/js/components/SupportChatWidget.vue'] as $file) {
            $this->assertDoesNotMatchRegularExpression('~location\.href|document\.URL~', file_get_contents(base_path($file)));
        }

        $maker = file_get_contents(resource_path('js/components/AgendaMaker.vue'));
        $this->assertStringContainsString("history.replaceState(null, '', window.location.pathname + window.location.search)", $maker, 'making a copy takes the shared agenda out of the address');
    }

    /** Runs a module of the agenda maker in Node and returns what it printed, as JSON. */
    private function runNode(string $module, string $script): array
    {
        $process = new Process(['node', '--input-type=module', '-e', $script, resource_path($module)]);
        $process->run();
        $this->assertTrue(
            $process->isSuccessful(),
            "The agenda maker did not run in Node. If node is missing, install it.\n".$process->getErrorOutput()
        );

        return json_decode($process->getOutput(), true);
    }
}
