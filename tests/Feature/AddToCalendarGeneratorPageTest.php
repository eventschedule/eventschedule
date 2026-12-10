<?php

namespace Tests\Feature;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Sabre\VObject\Reader;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * /add-to-calendar-generator, the free add to calendar link and button generator.
 *
 * The page is a marketing page like /event-agenda-maker (nexus only, in the sitemap and the
 * keyword map), and the tool on it runs in the visitor's browser alone: nothing typed is sent or
 * rendered by the server. The links, the .ics file and the button's code are
 * resources/js/add-to-calendar/calendar-links.js, run here in Node, and the .ics it writes is read
 * back with sabre/vobject (the parser the CalDAV sync uses) in strict mode.
 */
class AddToCalendarGeneratorPageTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/add-to-calendar-generator';

    public function test_the_page_renders_with_its_keyword_in_the_title_and_the_h1(): void
    {
        $html = $this->get(self::PATH)->assertOk()->getContent();

        preg_match('~<title>(.*?)</title>~s', $html, $title);
        preg_match('~<h1\b[^>]*>(.*?)</h1>~s', $html, $h1);

        $keyword = config('marketing_keywords.'.self::PATH.'.keyword');
        $this->assertSame('add to calendar link generator', $keyword);
        $this->assertStringContainsStringIgnoringCase($keyword, html_entity_decode($title[1] ?? ''));
        $this->assertStringContainsStringIgnoringCase($keyword, preg_replace('/\s+/', ' ', strip_tags($h1[1] ?? '')));
    }

    public function test_the_tool_mounts_on_an_element_with_no_template_in_it(): void
    {
        $html = $this->get(self::PATH)->assertOk()->getContent();

        preg_match('~<div id="add-to-calendar-generator" data-vue-root>(.*?)</section>~s', $html, $mount);
        $this->assertNotEmpty($mount, 'the mount element is missing');
        $this->assertStringNotContainsString('{{', $mount[1], 'Vue would compile a mustache inside the mount');
        $this->assertStringNotContainsString('<form', $mount[1], 'the tool sends nothing, so it has no form');
    }

    public function test_the_page_carries_the_guide_the_questions_and_the_way_to_an_event_page(): void
    {
        $this->get(self::PATH)
            ->assertOk()
            ->assertSee('How add to calendar links', false)
            ->assertSee('Common mistakes', false)
            ->assertSee('Why is there no Apple Calendar link?')
            ->assertSee('keep up with your event', false)
            ->assertSee(app_url('/sign_up'), false);
    }

    public function test_the_page_describes_itself_and_carries_no_faq_or_howto_markup(): void
    {
        $html = $this->get(self::PATH)->assertOk()->getContent();

        $this->assertStringContainsString('"@type":"WebPage"', str_replace(' ', '', $html));
        $this->assertStringNotContainsString('FAQPage', $html);
        $this->assertStringNotContainsString('HowTo', $html);
    }

    public function test_it_is_listed_in_the_sitemap_and_in_llms_txt(): void
    {
        $sitemap = $this->get('/sitemap-pages.xml')->assertOk()->streamedContent();
        $this->assertStringContainsString(url(self::PATH).'</loc>', $sitemap);
        $this->assertArrayHasKey(self::PATH, config('sitemap_lastmod'));

        $this->assertStringContainsString(
            '(https://eventschedule.com'.self::PATH.')',
            file_get_contents(public_path('llms.txt'))
        );
    }

    /**
     * The links for each service, the time zone sums (a summer and a winter date, a zone on a
     * half hour, a skipped and a repeated hour), the .ics file and the button's code: worked in
     * Node from the module the browser runs. Not skipped when node is missing, for the reason
     * TicketFeesTest gives.
     */
    public function test_the_browser_builds_the_links_the_file_and_the_button(): void
    {
        $out = $this->runModule(<<<'JS'
            const A = await import(process.argv[1]);
            const base = {
                title: 'Open House; Q&A, "night"', allDay: false,
                startDate: '2026-12-11', startTime: '18:00', endDate: '2026-12-11', endTime: '20:00',
                tz: 'America/New_York', location: '12 Market St, Springfield', url: '',
                description: 'Line one\nLine two, with a comma; and a back\\slash. ' + 'Ünïcødé 日本 '.repeat(8),
                uid: 'abc12345-0000-4000-a000-000000000000', button: A.defaultButton(),
            };
            const ev = (s) => A.resolveEvent({ ...base, ...s });
            const winter = ev({});
            const summer = ev({ startDate: '2026-07-01', endDate: '2026-07-01' });
            const allDay = ev({ allDay: true, startDate: '2026-05-09', endDate: '2026-05-10' });
            const online = ev({ location: '', url: 'zoom.us/j/123?pwd=a b' });
            const online2 = ev({ location: '', url: 'zoom.us/j/123' });
            const gap = ev({ startDate: '2026-03-08', endDate: '2026-03-08', startTime: '02:30', endTime: '04:00' });
            const twice = ev({ startDate: '2026-11-01', endDate: '2026-11-01', startTime: '01:30', endTime: '03:00' });
            const backwards = ev({ endTime: '17:00' });
            const noEnd = ev({ endTime: '', endDate: '' });
            const kolkata = ev({ tz: 'Asia/Kolkata' });
            const utc = ev({ tz: 'UTC' });
            const iso = (r) => new Date(r.event.startMs).toISOString();
            const btn = { ...A.defaultButton(), label: 'Add <it>', style: 'outline', color: 'green', shape: 'pill' };
            const ics = A.toIcs(winter.event, Date.UTC(2026, 11, 10, 12, 0, 5));
            console.log(JSON.stringify({
                links: A.links(winter.event),
                allDayLinks: A.links(allDay.event),
                summer: iso(summer), kolkata: iso(kolkata),
                gap: [iso(gap), gap.notes.map((n) => n.message)],
                twice: [iso(twice), twice.notes.length],
                backwards: backwards.errors.map((e) => e.field),
                noEnd: [new Date(noEnd.event.endMs).toISOString(), noEnd.notes.length],
                badUrl: online.errors.map((e) => e.field),
                online: [online2.event.where, online2.event.details],
                missing: A.resolveEvent({ ...base, title: ' ', startDate: '' }).errors.map((e) => e.field),
                ics,
                allDayIcs: A.toIcs(allDay.event, 0),
                utcIcs: A.toIcs(utc.event, 0),
                lordHoweIcs: A.toIcs(ev({ tz: 'Australia/Lord_Howe', startDate: '2026-10-03', endDate: '2026-10-04', startTime: '23:00', endTime: '03:00' }).event, 0),
                escaped: A.escapeText('a\\b;c,d\r\ne\u0007f'),
                folded: A.fold('X:' + 'é'.repeat(80)),
                button: A.buttonHtml(winter.event, btn, ics),
                hostedButton: A.buttonHtml(winter.event, { ...btn, icsUrl: 'example.com/e.ics' }, ics),
                email: A.emailHtml(winter.event, btn),
                text: A.plainText(winter.event, A.defaultButton()),
                all: A.allLinksText(winter.event, A.defaultButton()),
                stored: A.cleanState({ title: 'x'.repeat(500), startDate: '2026-02-30', startTime: '25:00', tz: 'Mars/Base', uid: '<script>', button: { color: 'pink', style: 'x' } }),
                file: A.fileName('Ünïty Day: 2026!', 'ics'),
            }));
            JS);

        // Google: UTC with a Z, the event's zone as ctz, every value encoded.
        $this->assertSame(
            'https://calendar.google.com/calendar/render?action=TEMPLATE&text=Open%20House%3B%20Q%26A%2C%20%22night%22&dates=20261211T230000Z/20261212T010000Z',
            substr($out['links']['google'], 0, strpos($out['links']['google'], '&details='))
        );
        $this->assertStringEndsWith('&location=12%20Market%20St%2C%20Springfield&ctz=America%2FNew_York', $out['links']['google']);
        parse_str(parse_url($out['links']['google'], PHP_URL_QUERY), $google);
        $this->assertSame('Open House; Q&A, "night"', $google['text']);
        $this->assertStringStartsWith("Line one\nLine two, with a comma; and a back\\slash. Ünïcødé 日本", $google['details']);

        // Outlook.com and Office 365: one link on two hosts.
        $this->assertStringStartsWith('https://outlook.live.com/calendar/0/action/compose?allday=false&subject=Open%20House', $out['links']['outlook']);
        $this->assertStringStartsWith('https://outlook.office.com/calendar/0/action/compose?allday=false&subject=Open%20House', $out['links']['office']);
        $this->assertStringContainsString('&startdt=2026-12-11T23:00:00Z&enddt=2026-12-12T01:00:00Z&path=%2Fcalendar%2Faction%2Fcompose&rru=addevent', $out['links']['office']);

        // Yahoo.
        $this->assertStringStartsWith('https://calendar.yahoo.com/?v=60&title=Open%20House', $out['links']['yahoo']);
        $this->assertStringContainsString('&st=20261211T230000Z&et=20261212T010000Z&desc=', $out['links']['yahoo']);

        // All day: dates only, with the end the day after the last day, except on Yahoo.
        $this->assertStringContainsString('&dates=20260509/20260511&', $out['allDayLinks']['google']);
        $this->assertStringNotContainsString('ctz=', $out['allDayLinks']['google']);
        $this->assertStringContainsString('allday=true', $out['allDayLinks']['outlook']);
        $this->assertStringContainsString('&startdt=2026-05-09&enddt=2026-05-11&', $out['allDayLinks']['outlook']);
        $this->assertStringContainsString('&st=20260509&et=20260510&dur=allday&', $out['allDayLinks']['yahoo']);

        // Time zones: summer time, a half-hour zone, a skipped hour moved forward and said, a
        // repeated hour taken the first time.
        $this->assertSame('2026-07-01T22:00:00.000Z', $out['summer']);
        $this->assertSame('2026-12-11T12:30:00.000Z', $out['kolkata']);
        $this->assertSame('2026-03-08T07:30:00.000Z', $out['gap'][0]);
        $this->assertStringContainsString('Calendars will show it as 03:30', $out['gap'][1][0]);
        $this->assertSame(['2026-11-01T05:30:00.000Z', 1], $out['twice']);
        $this->assertSame(['end'], $out['backwards']);
        $this->assertSame(['2026-12-12T00:00:00.000Z', 1], $out['noEnd']);
        $this->assertSame(['title', 'start'], $out['missing']);

        // An online link: refused when it is not an address, otherwise the place and in the text.
        $this->assertSame(['url'], $out['badUrl']);
        $this->assertSame(['https://zoom.us/j/123', "Line one\nLine two, with a comma; and a back\\slash. ".rtrim(str_repeat('Ünïcødé 日本 ', 8))."\n\nJoin online: https://zoom.us/j/123"], $out['online']);

        // TEXT escaping and folding at 75 octets without splitting a character.
        $this->assertSame('a\\\\b\\;c\\,d\\nef', $out['escaped']);
        foreach (explode("\r\n", $out['folded']) as $i => $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
            $this->assertSame($i > 0, str_starts_with($line, ' '));
        }

        // The file itself.
        $ics = $out['ics'];
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:", $ics);
        $this->assertStringEndsWith("END:VEVENT\r\nEND:VCALENDAR\r\n", $ics);
        $this->assertDoesNotMatchRegularExpression("/[^\r]\n/", $ics, 'every line ends with CRLF');
        $this->assertStringContainsString("UID:abc12345-0000-4000-a000-000000000000\r\nDTSTAMP:20261210T120005Z\r\n", $ics);
        $this->assertStringContainsString("DTSTART;TZID=America/New_York:20261211T180000\r\nDTEND;TZID=America/New_York:20261211T200000\r\n", $ics);
        $this->assertStringContainsString("SUMMARY:Open House\\; Q&A\\, \"night\"\r\n", $ics);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20260509\r\nDTEND;VALUE=DATE:20260511\r\n", $out['allDayIcs']);
        $this->assertStringNotContainsString('VTIMEZONE', $out['allDayIcs']);
        $this->assertStringContainsString("DTSTART:20261211T180000Z\r\n", $out['utcIcs']);
        $this->assertStringNotContainsString('VTIMEZONE', $out['utcIcs']);

        // The web button: a details menu, escaped, the file inline unless it has an address.
        $this->assertStringContainsString('<summary>', $out['button']);
        $this->assertStringContainsString('Add &lt;it&gt;</summary>', $out['button']);
        $this->assertStringContainsString('href="data:text/calendar;charset=utf-8,BEGIN%3AVCALENDAR', $out['button']);
        $this->assertStringContainsString('download="open-house-q-a-night.ics"', $out['button']);
        $this->assertStringContainsString('&amp;dates=20261211T230000Z/20261212T010000Z', $out['button']);
        $this->assertStringContainsString('border-radius:999px;background:#ffffff;color:#15803d', $out['button']);
        $this->assertStringNotContainsString('<script', $out['button']);
        $this->assertStringContainsString('href="https://example.com/e.ics" target="_blank"', $out['hostedButton']);
        $this->assertStringNotContainsString('data:', $out['hostedButton']);

        // Email and plain text leave out an .ics that has no address.
        $this->assertStringNotContainsString('<style', $out['email']);
        $this->assertStringNotContainsString('Apple', $out['email']);
        $this->assertStringContainsString('>Office 365</a>', $out['email']);
        $this->assertStringStartsWith("Add to calendar: Open House; Q&A, \"night\"\nGoogle Calendar: https://calendar.google.com/", $out['text']);
        $this->assertSame(6, substr_count($out['all'], "\n"), 'the title, a blank line and four links');

        // A stored state that does not fit is put back in shape.
        $this->assertSame(200, strlen($out['stored']['title']));
        $this->assertSame(['', '', 'blue', 'solid'], [$out['stored']['startDate'], $out['stored']['startTime'], $out['stored']['button']['color'], $out['stored']['button']['style']]);
        $this->assertNotSame('Mars/Base', $out['stored']['tz']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9-]{8,64}$/', $out['stored']['uid']);
        $this->assertSame('unity-day-2026.ics', $out['file']);

        // Read back strictly: no repair, no warnings, the instants the links name.
        foreach (['ics' => '2026-12-11T23:00:00+00:00', 'utcIcs' => '2026-12-11T18:00:00+00:00', 'lordHoweIcs' => '2026-10-03T12:30:00+00:00'] as $key => $startUtc) {
            $calendar = Reader::read($out[$key]);
            $this->assertSame([], $calendar->validate(), "{$key} is not a valid iCalendar file");
            $start = $calendar->VEVENT->DTSTART->getDateTime()->setTimezone(new DateTimeZone('UTC'));
            $this->assertSame($startUtc, $start->format(DATE_ATOM), $key);
        }
        $allDay = Reader::read($out['allDayIcs']);
        $this->assertSame([], $allDay->validate());
        $this->assertFalse($allDay->VEVENT->DTSTART->hasTime());
        $this->assertSame("Line one\nLine two, with a comma; and a back\\slash. ".rtrim(str_repeat('Ünïcødé 日本 ', 8)), (string) Reader::read($ics)->VEVENT->DESCRIPTION);

        // The VTIMEZONE the browser wrote changes offset when PHP's zone data says it does.
        $this->assertVtimezoneMatchesPhp($ics, 'America/New_York', 2);
        // Half an hour of summer time, starting the first Sunday of October.
        $this->assertVtimezoneMatchesPhp($out['lordHoweIcs'], 'Australia/Lord_Howe', 3);
    }

    private function assertVtimezoneMatchesPhp(string $ics, string $zone, int $expected): void
    {
        $all = array_merge(Reader::read($ics)->VTIMEZONE->select('STANDARD'), Reader::read($ics)->VTIMEZONE->select('DAYLIGHT'));
        $tz = new DateTimeZone($zone);
        $changes = 0;
        foreach ($all as $observance) {
            $from = $this->offsetMinutes((string) $observance->TZOFFSETFROM);
            $to = $this->offsetMinutes((string) $observance->TZOFFSETTO);
            if ($from === $to) {
                continue;
            }
            $changes++;
            // The onset is written in the clock that was running before it.
            $onset = (new DateTimeImmutable((string) $observance->DTSTART, new DateTimeZone('UTC')))->modify(($from > 0 ? '-' : '+').abs($from).' minutes');
            $this->assertSame($from * 60, $tz->getOffset($onset->modify('-1 minute')), "{$zone} before {$onset->format('c')}");
            $this->assertSame($to * 60, $tz->getOffset($onset), "{$zone} at {$onset->format('c')}");
            $this->assertSame($to > $from ? 'DAYLIGHT' : 'STANDARD', $observance->name);
        }
        $this->assertSame($expected, $changes, "{$zone}: the changes from a year before the event to the day after it");
    }

    private function offsetMinutes(string $offset): int
    {
        $sign = $offset[0] === '-' ? -1 : 1;

        return $sign * ((int) substr($offset, 1, 2) * 60 + (int) substr($offset, 3, 2));
    }

    private function runModule(string $script): array
    {
        $process = new Process(['node', '--input-type=module', '-e', $script, resource_path('js/add-to-calendar/calendar-links.js')]);
        $process->run();
        $this->assertTrue(
            $process->isSuccessful(),
            "The add to calendar generator did not run in Node. If node is missing, install it.\n".$process->getErrorOutput()
        );

        return json_decode($process->getOutput(), true);
    }
}
