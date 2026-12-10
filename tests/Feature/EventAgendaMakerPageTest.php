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

        $this->assertMatchesRegularExpression('~<div id="event-agenda-maker" data-vue-root>~', $html);
        preg_match('~<div id="event-agenda-maker" data-vue-root>(.*?)</section>~s', $html, $mount);
        $this->assertNotEmpty($mount, 'the mount element is missing');
        $this->assertStringNotContainsString('{{', $mount[1], 'Vue would compile a mustache inside the mount');
        $this->assertStringNotContainsString('<form', $mount[1], 'the tool sends nothing, so it has no form');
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
}
