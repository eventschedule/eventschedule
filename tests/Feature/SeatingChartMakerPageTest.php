<?php

namespace Tests\Feature;

use App\Utils\MarkdownUtils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * /seating-chart-maker, the free seating chart maker.
 *
 * The page is a marketing page like /event-agenda-maker (nexus only, in the sitemap and the
 * keyword map), and the tool on it runs in the visitor's browser alone: nothing typed is sent or
 * rendered by the server. The tool's model (where each chair is, who sits where, auto-assign, the
 * lists that print and the CSV) is resources/js/seating-chart-maker/chart.js, run here in Node.
 */
class SeatingChartMakerPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_renders_with_its_keyword_in_the_title_and_the_h1(): void
    {
        $html = $this->get('/seating-chart-maker')->assertOk()->getContent();

        preg_match('~<title>(.*?)</title>~s', $html, $title);
        preg_match('~<h1\b[^>]*>(.*?)</h1>~s', $html, $h1);

        $keyword = config('marketing_keywords./seating-chart-maker.keyword');
        $this->assertSame('seating chart maker', $keyword);
        $this->assertStringContainsStringIgnoringCase($keyword, html_entity_decode($title[1] ?? ''));
        $this->assertStringContainsStringIgnoringCase($keyword, preg_replace('/\s+/', ' ', strip_tags($h1[1] ?? '')));
    }

    public function test_the_tool_mounts_on_a_reserved_element_with_no_template_in_it(): void
    {
        $html = $this->get('/seating-chart-maker')->assertOk()->getContent();

        preg_match('~<div id="seating-chart-maker" data-vue-root>(.*?)</section>~s', $html, $mount);
        $this->assertNotEmpty($mount, 'the mount element is missing');
        $this->assertStringNotContainsString('{{', $mount[1], 'Vue would compile a mustache inside the mount');
        $this->assertStringNotContainsString('<form', $mount[1], 'the tool sends nothing, so it has no form');

        $this->assertContains('seating-chart-maker', MarkdownUtils::RESERVED_IDS, 'a description could carry the id the tool mounts on');
        $this->assertStringContainsString(
            "querySelector('#seating-chart-maker[data-vue-root]')",
            file_get_contents(resource_path('js/seating-chart-maker.js'))
        );
    }

    public function test_the_page_carries_the_guide_the_questions_and_the_way_to_sell_seats(): void
    {
        $this->get('/seating-chart-maker')
            ->assertOk()
            ->assertSee('How to plan', false)
            ->assertSee('Spacing rules of thumb')
            ->assertSee('How do I print the seating chart or save it as a PDF?')
            ->assertSee('Allocated seating is on the Enterprise plan, and on every selfhosted install at no cost.')
            ->assertSee(marketing_url('/features/allocated-seating'), false)
            ->assertSee(app_url('/sign_up'), false);
    }

    public function test_the_page_describes_itself_and_carries_no_faq_or_howto_markup(): void
    {
        $html = $this->get('/seating-chart-maker')->assertOk()->getContent();

        $this->assertStringContainsString('"@type":"WebPage"', str_replace(' ', '', $html));
        $this->assertStringNotContainsString('FAQPage', $html);
        $this->assertStringNotContainsString('HowTo', $html);
    }

    public function test_it_is_listed_in_the_sitemap_and_in_llms_txt(): void
    {
        $sitemap = $this->get('/sitemap-pages.xml')->assertOk()->streamedContent();
        $this->assertStringContainsString(url('/seating-chart-maker').'</loc>', $sitemap);
        $this->assertArrayHasKey('/seating-chart-maker', config('sitemap_lastmod'));

        $this->assertStringContainsString(
            '(https://eventschedule.com/seating-chart-maker)',
            file_get_contents(public_path('llms.txt'))
        );
    }

    public function test_the_print_stylesheet_prints_the_chart_alone(): void
    {
        $html = $this->get('/seating-chart-maker')->assertOk()->getContent();

        $this->assertStringContainsString('body > *:not(#scm-print-root) { display: none !important; }', $html);
        $this->assertStringContainsString('id="scm-print-root"', file_get_contents(resource_path('js/components/SeatingChartMaker.vue')));
    }

    /**
     * Chairs, parties, the find-your-seat order, the CSV and a stored state that does not fit:
     * worked in Node from the module the browser runs. Not skipped when node is missing, for the
     * reason TicketFeesTest gives.
     */
    public function test_the_browser_works_out_the_seats_the_lists_and_the_csv(): void
    {
        $module = resource_path('js/seating-chart-maker/chart.js');
        $script = <<<'JS'
            const A = await import(process.argv[1]);
            const round = A.makeItem('round', { id: 'tA', name: 'Table 2', seats: 4, x: 200, y: 200 });
            const rect = A.makeItem('rect', { id: 'tB', name: 'Table 10', seats: 3, sides: 2, x: 600, y: 200 });
            const rows = A.makeItem('rows', { id: 'tC', name: 'Balcony', rows: 2, perRow: 3, x: 400, y: 600 });
            const state = { v: 1, name: 'Gala', unit: 'ft', sortBy: 'last', names: true, room: { w: 1000, h: 800 }, items: [round, rect, rows], guests: [] };
            state.guests = A.parseGuests('Ana López\nTom Ford\n\nZoe Adams\nMax Adams\nLeo Adams\n\n=cmd|calc\n  \nBo\tignored column', 1);
            const parties = state.guests.map((g) => g.party);
            const seated = A.autoAssign(state);
            const where = Object.fromEntries(A.placements(state).map((p) => [p.guest, `${p.table}:${p.seat}`]));

            // A chair taken away leaves its guest unseated.
            const shrunk = JSON.parse(JSON.stringify(state));
            shrunk.items[0].seats = 1;
            const moved = A.normalize(shrunk);

            const roundSeats = A.seatPositions(round).map((s) => [Math.round(s.x), Math.round(s.y), s.label]);
            const turned = A.toRoom({ x: 100, y: 100, rot: 90 }, 10, 0);
            const stored = A.cleanState({
                v: 1, unit: 'cm', room: { w: 99999, h: 'x' },
                items: [{ kind: 'round', id: 'ok', seats: 500, rot: -30 }, { kind: 'piano' }, { kind: 'rect', id: 'ok', seats: 2 }],
                guests: [{ name: '', seat: 'ok:3' }, { name: 'Kim', seat: 'gone:1' }, { name: 'Lee', seat: 'ok:3' }],
            });
            console.log(JSON.stringify({
                parties,
                seated,
                where,
                moved,
                roundSeats,
                turned: [Math.round(turned.x), Math.round(turned.y)],
                rowLabels: A.seatPositions(rows).map((s) => s.label),
                find: A.findYourSeat(state, 'last').map((p) => p.guest),
                byTable: A.byTable(state).map((t) => [t.table, t.guests.length]),
                csv: A.toCsv(state, 'last'),
                stats: A.stats(state),
                stored: {
                    unit: stored.unit, room: stored.room, items: stored.items.map((i) => [i.kind, i.seats, i.rot]),
                    guests: stored.guests.map((g) => [g.name, g.seat]),
                },
                none: A.cleanState({ v: 2, items: [], guests: [] }),
                diameters: [4, 8, 10].map(A.roundDiameter),
                letters: [0, 25, 26, 27].map(A.rowLetter),
                file: A.fileName('Ünïty Gala: 2026!', 'png'),
                starters: A.STARTERS.map((s) => [s.value, A.stats(A.starterState(s.value)).seats]),
            }));
            JS;

        $process = new Process(['node', '--input-type=module', '-e', $script, $module]);
        $process->run();
        $this->assertTrue(
            $process->isSuccessful(),
            "The seating chart maker did not run in Node. If node is missing, install it.\n".$process->getErrorOutput()
        );
        $out = json_decode($process->getOutput(), true);

        // A blank line starts a party, a run of blank lines starts only one, and a spreadsheet's
        // second column is dropped.
        $this->assertSame([1, 1, 2, 2, 2, 3, 4], $out['parties']);

        // The couple goes to the first table with room; the family of three does not fit beside
        // them at the round of four, so it takes the long table whole; the rest fill what is left.
        $this->assertSame(7, $out['seated']);
        $this->assertSame('Table 2:1', $out['where']['Ana López']);
        $this->assertSame('Table 2:2', $out['where']['Tom Ford']);
        $this->assertSame(['Table 10:1', 'Table 10:2', 'Table 10:3'], [$out['where']['Zoe Adams'], $out['where']['Max Adams'], $out['where']['Leo Adams']]);
        $this->assertSame('Table 2:3', $out['where']['=cmd|calc']);
        $this->assertSame('Table 2:4', $out['where']['Bo']);
        $this->assertSame(3, $out['moved']);

        // Four chairs round a 42-inch table, clockwise from the top; a block's rows are lettered.
        $this->assertSame([[0, -51, '1'], [51, 0, '2'], [0, 51, '3'], [-51, 0, '4']], $out['roundSeats']);
        $this->assertSame([100, 110], $out['turned']);
        $this->assertSame(['A1', 'A2', 'A3', 'B1', 'B2', 'B3'], $out['rowLabels']);

        // Surname order for the door, natural order for the tables ("Table 2" before "Table 10").
        $this->assertSame(['=cmd|calc', 'Leo Adams', 'Max Adams', 'Zoe Adams', 'Bo', 'Tom Ford', 'Ana López'], $out['find']);
        $this->assertSame([['Balcony', 0], ['Table 2', 4], ['Table 10', 3]], $out['byTable']);

        // A byte order mark for Excel, CRLF, a formula defused and quoted when it must be.
        $this->assertStringStartsWith("\u{FEFF}Guest,Table,Seat\r\n", $out['csv']);
        $this->assertStringContainsString("'=cmd|calc,Table 2,3\r\n", $out['csv']);
        $this->assertStringContainsString("Ana López,Table 2,1\r\n", $out['csv']);

        $this->assertSame(13, $out['stats']['seats']);
        $this->assertSame(7, $out['stats']['seated']);
        $this->assertSame(2000, (int) $out['stats']['sqft']);

        // A stored state that does not fit is mended, not trusted.
        $this->assertSame('ft', $out['stored']['unit']);
        $this->assertSame(['w' => 8000, 'h' => 800], $out['stored']['room']);
        $this->assertSame([['round', 24, 330]], $out['stored']['items'], 'an unknown kind and a repeated id are dropped');
        $this->assertSame([['Guest', 'ok:3'], ['Kim', null], ['Lee', null]], $out['stored']['guests']);
        $this->assertNull($out['none'], 'another version of the stored state starts afresh');

        $this->assertSame([70, 100, 120], $out['diameters']);
        $this->assertSame(['A', 'Z', 'AA', 'AB'], $out['letters']);
        $this->assertSame('unity-gala-2026.png', $out['file']);
        $this->assertSame([
            ['wedding', 106], ['gala', 150], ['classroom', 33], ['theater', 288], ['conference', 160], ['empty', 0],
        ], $out['starters']);
    }
}
