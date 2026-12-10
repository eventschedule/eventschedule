// "Copy for your website" (resources/js/agenda-maker/embed.js) and the calendar file of an online
// event (agenda.js toIcs with timezone.js). Run by EventAgendaMakerModulesTest.
import assert from 'node:assert/strict';

const dir = process.argv[2];
const E = await import(`${dir}/embed.js`);
const A = await import(`${dir}/agenda.js`);
const S = await import(`${dir}/styles.js`);
const Z = await import(`${dir}/timezone.js`);

const row = (start, duration, title, who = '', where = '', note = '') => ({ id: title, day: 1, start, duration, title, who, where, note, track: '' });
const state = {
    name: 'Launch <script>alert(1)</script> & "party"', date: '2026-06-14', days: 1, layout: 'agenda', clock: '12', timezone: '',
    rows: [
        row('09:00', '30', 'Doors <b>open</b>', 'Dana "DJ" Lee', 'Hall\'s end', 'Line one\nline two'),
        row('', '45', '<img src=x onerror=alert(1)>'),
        row('', '', ''),
    ],
};
const look = { ...S.defaultLook(), style: 'poster', accent: '#2f7d32' };
const html = E.toHtml(state, look, { siteUrl: 'https://example.test/tool?a=1&b=2', locale: 'en', zoneNote: 'Times in <PDT>' });

// Nothing typed becomes markup: the only tags are the ones the export writes.
assert.ok(!/<script|<img|<b>/i.test(html), 'typed text is escaped');
assert.ok(html.includes('&lt;img src=x onerror=alert(1)&gt;'));
assert.ok(html.includes('Launch &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;party&quot;'));
assert.ok(html.includes('Dana &quot;DJ&quot; Lee'));
assert.ok(html.includes('Times in &lt;PDT&gt;'));
const tags = new Set([...html.matchAll(/<([a-z0-9]+)[\s>]/g)].map((m) => m[1]));
assert.deepEqual([...tags].sort(), ['a', 'br', 'div', 'h2', 'p', 'span', 'strong', 'table', 'td', 'tr'].sort());

// Self-contained: inline styles only, no stylesheet, script, frame, font file or picture, and one link back.
assert.ok(!/<style|<link|<iframe|url\(|@import|@font-face/i.test(html));
assert.equal((html.match(/<a /g) || []).length, 1);
assert.ok(html.includes('href="https://example.test/tool?a=1&amp;b=2"'));
assert.ok(html.includes('Made with <a '));
assert.ok(html.includes('9:00 AM') && html.includes('to 9:30 AM') && html.includes('9:30 AM'), 'times follow on');
assert.ok(html.includes(S.lookVars(look)['--am-accent-ink']), 'the look\'s colours');
assert.ok(!html.includes('style="font-family:"'), 'no attribute is broken by a quoted font name');
assert.equal(E.escapeHtml(`<'&">`), '&lt;&#39;&amp;&quot;&gt;');

// An online event's calendar file: exact moments in UTC, the zone named; without a zone, floating times.
const online = { ...state, timezone: 'America/Los_Angeles' };
const ics = A.toIcs(online, { toInstant: Z.wallToInstant }).text;
assert.ok(ics.includes('X-WR-TIMEZONE:America/Los_Angeles\r\n'));
assert.ok(ics.includes('DTSTART:20260614T160000Z\r\nDTEND:20260614T163000Z\r\n'), '9:00 PDT is 16:00 UTC');
const floating = A.toIcs(state, { toInstant: Z.wallToInstant }).text;
assert.ok(floating.includes('DTSTART:20260614T090000\r\n') && !floating.includes('X-WR-TIMEZONE'));

// The zone is kept with the agenda only when it is a zone's name.
assert.equal(A.cleanState(online).timezone, 'America/Los_Angeles');
assert.equal(A.cleanState({ ...online, timezone: 'Not a zone; DROP' }).timezone, '');
assert.equal(A.cleanState(state).timezone, '');

// A share link carries the zone and the style word, and the recipient's look follows the style.
const Sh = await import(`${dir}/share.js`);
const back = await Sh.decodeShare(await Sh.encodeShare({ ...online, theme: S.lookToTheme(look) }));
assert.equal(back.timezone, 'America/Los_Angeles');
assert.equal(back.theme, 'poster-2f7d32');
const theirs = S.themeToLook(back.theme, S.defaultLook());
assert.equal(theirs.style, 'poster');
assert.equal(theirs.accent, '#2f7d32');

console.log('ok');
