// Paste to import (resources/js/agenda-maker/parse.js). Run by EventAgendaMakerModulesTest:
// node parse.mjs <resources/js/agenda-maker>. Prints "ok" or fails an assertion.
import assert from 'node:assert/strict';

const { parseAgenda, parseDuration, looksLikeName } = await import(`${process.argv[2]}/parse.js`);

const rows = (text) => parseAgenda(text).items.map((i) => [i.day, i.start, i.duration, i.title, i.who, i.where, i.note]);

// Bullets, am/pm, ranges, a speaker after " - ", in parentheses and after "with", a place after
// "@" and in a "|" column, a length in parentheses, an indented note, the 12-hour rule.
let r = parseAgenda(`Community Day 2026
Saturday 14 June 2026
• 9am Doors open (30 min)
• 9:30 - 10:15 Welcome - Sam Rivera
• 10.15 Coffee @ Front hall
• 10:30 to 11:30 Keynote: The future of news (Dr. Ana Ruiz)
   Slides will be shared after.
• 11:30-12:30pm Lunch
• 1:00 Workshops | Priya Shah | Room B
• 6:30 pm Dinner
• 7:00 Awards with Dana Lee
Sunday 15 June
1. 9:00 AM - Yoga with Sam
2. Breakfast
3. 10:00 Hike
Speaker: Trail guide
Room: Trailhead`);
assert.equal(r.name, 'Community Day 2026');
assert.equal(r.date, '2026-06-14');
assert.equal(r.clock, '12');
assert.deepEqual(r.days.map((d) => d.label), ['Saturday 14 June 2026', 'Sunday 15 June']);
assert.deepEqual(r.items.map((i) => [i.day, i.start, i.duration, i.title, i.who, i.where, i.note]), [
    [1, '09:00', '30', 'Doors open', '', '', ''],
    [1, '09:30', '45', 'Welcome', 'Sam Rivera', '', ''],
    [1, '10:15', '15', 'Coffee', '', 'Front hall', ''],
    [1, '10:30', '60', 'Keynote: The future of news', 'Dr. Ana Ruiz', '', 'Slides will be shared after.'],
    [1, '11:30', '60', 'Lunch', '', '', ''],
    [1, '13:00', '', 'Workshops', 'Priya Shah', 'Room B', ''],
    [1, '18:30', '30', 'Dinner', '', '', ''],
    [1, '19:00', '', 'Awards', 'Dana Lee', '', ''], // 7:00 after 6:30 pm stays evening
    [2, '09:00', '', 'Yoga', 'Sam', '', ''],
    [2, '', '', 'Breakfast', '', '', ''],
    [2, '10:00', '', 'Hike', 'Trail guide', 'Trailhead', ''],
]);
assert.ok(r.items.every((i) => typeof i.id === 'string' && i.id));

// Every time format, each pasted on its own, including "Welcome 9:00" (time at the end) and em dashes.
const one = (line) => {
    const item = parseAgenda(line).items[0];

    return [item.start, item.title];
};
assert.deepEqual(['9am Doors', '9 a.m. Doors', '9:00 Doors', '09:00 Doors', '9.30 Doors', '21:00 Doors', '9h30 Doors', '9:00:00 AM Doors',
    '9:00 AM - Doors', 'Doors 9:00', 'Doors at 9:00', 'Doors (9:00)', '• 9:00 Doors', '- 9:00 Doors', '1. 9:00 Doors', '— 09:00 — Doors'].map(one), [
    ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:30', 'Doors'], ['21:00', 'Doors'], ['09:30', 'Doors'],
    ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:00', 'Doors'], ['09:00', 'Doors'],
    ['09:00', 'Doors'], ['09:00', 'Doors'],
]);
assert.equal(parseAgenda('— 09:00 — Talk — Dana Lee').items[0].who, 'Dana Lee');

// Ranges: the end decides an unmarked start, and each form gives a length.
assert.deepEqual(rows('9-10:30 A\n9:00-10:30 B\n9:00 to 10:30 C\n9am-5pm D\n11-1pm E\n7-9pm F\n9:00 AM - 10:30 AM G\n10:30-11 H').map((x) => [x[1], x[2], x[3]]), [
    ['09:00', '90', 'A'], ['09:00', '90', 'B'], ['09:00', '90', 'C'], ['09:00', '480', 'D'],
    ['11:00', '120', 'E'], ['19:00', '120', 'F'], ['09:00', '90', 'G'], ['10:30', '30', 'H'],
]);

// The 12-hour rule: first time of a day 7-11 morning, 12 noon, 1-6 afternoon (with a warning);
// later times never go back, and past midnight is said.
r = parseAgenda('6:00 Sunrise yoga\n6:30 pm Dinner\n7:00 Speeches\n11:30 Last call\n12:15 Taxi');
assert.deepEqual(r.items.map((i) => i.start), ['18:00', '18:30', '19:00', '23:30', '00:15']);
assert.deepEqual(r.warnings.map((w) => [w.code, w.line]), [['assumed-pm', 1], ['past-midnight', 5]]);
assert.deepEqual(parseAgenda('Run of show\n7:30 Doors\n11:30 Set\n12:30 Encore\n1:00 Curtain').items.map((i) => i.start), ['07:30', '11:30', '12:30', '13:00']);
// A 24-hour paste: 12:00 is noon, and a new day starts its clock again.
r = parseAgenda('יום ראשון\n09:00 - 09:30 התכנסות\nהפסקה 12:00\nיום שני\n10:00 סיור');
assert.equal(r.clock, '24');
assert.deepEqual(r.items.map((i) => [i.day, i.start, i.title]), [[1, '09:00', 'התכנסות'], [1, '12:00', 'הפסקה'], [2, '10:00', 'סיור']]);
assert.deepEqual(r.days.map((d) => d.label), ['יום ראשון', 'יום שני']);

// Hebrew and Arabic with Latin digits, bidi marks, speakers after a title or "with", places by word.
r = parseAgenda('‏09:00 - 09:30 התכנסות וקפה‏\n09:30 פתיחה - ד"ר דנה כהן\n10:00 הרצאה עם דנה כהן\n13:00 סדנה (חדר 2)\nاليوم الثاني\n09:00 افتتاح مع أحمد علي\n10:00 محاضرة (قاعة 2)');
assert.deepEqual(r.items.map((i) => [i.day, i.start, i.title, i.who, i.where]), [
    [1, '09:00', 'התכנסות וקפה', '', ''],
    [1, '09:30', 'פתיחה', 'ד"ר דנה כהן', ''],
    [1, '10:00', 'הרצאה', 'דנה כהן', ''],
    [1, '13:00', 'סדנה', '', 'חדר 2'],
    [2, '09:00', 'افتتاح', 'أحمد علي', ''],
    [2, '10:00', 'محاضرة', '', 'قاعة 2'],
]);

// Day headings in their many forms each start a day; two headings in a row name one day.
r = parseAgenda('## Day 1\n9:00 A\n**Day 2: Arrival**\n9:00 B\nSat 14 June\n9:00 C\nJune 15, 2026\n9:00 D\nיום ב\'\n9:00 E\nTHURSDAY\nThursday, 18 June\n9:00 F');
assert.deepEqual(r.days.map((d) => d.label), ['Day 1', 'Day 2: Arrival', 'Sat 14 June', 'June 15, 2026', 'יום ב\'', 'THURSDAY, Thursday, 18 June']);
assert.deepEqual(r.items.map((i) => i.day), [1, 2, 3, 4, 5, 6]);
assert.equal(r.days[3].date, '2026-06-15');
// "Saturday brunch" is an item, not a heading; "Sun 14.06" is a heading, not 14:06.
r = parseAgenda('9:00 Coffee\nSaturday brunch\nSun 14.06\n9:00 Walk');
assert.deepEqual(r.items.map((i) => [i.day, i.title]), [[1, 'Coffee'], [1, 'Saturday brunch'], [2, 'Walk']]);

// A spreadsheet copy: a header row maps the columns (track and day included); without one,
// time, end, title, speaker, place and notes are read by position.
r = parseAgenda('Day\tTime\tSession\tSpeaker\tTrack\tRoom\nSat 14 June\t9:00\tOpening\tSam Rivera\tMain\tHall A\nSat 14 June\t9:30\tTalk A\t\tDesign\tRoom 1\nSat 14 June\t9:30\tTalk B\t\tCode\tRoom 2\nSun 15 June\t10:00\tBrunch\t\t\tTerrace');
assert.deepEqual(r.items.map((i) => [i.day, i.start, i.duration, i.title, i.who, i.where, i.track || '']), [
    [1, '09:00', '30', 'Opening', 'Sam Rivera', 'Hall A', 'Main'],
    [1, '09:30', '', 'Talk A', '', 'Room 1', 'Design'],
    [1, '09:30', '', 'Talk B', '', 'Room 2', 'Code'],
    [2, '10:00', '', 'Brunch', '', 'Terrace', ''],
]);
assert.deepEqual(r.days.map((d) => d.label), ['Sat 14 June', 'Sun 15 June']);
assert.deepEqual(rows('9:00\t10:30\tWorkshop\tDana Lee\tStudio 2\tBring a laptop\n10:30\t11:00\tBreak\n11:00\t\tPanel\tSam Rivera, Priya Shah\t\t'), [
    [1, '09:00', '90', 'Workshop', 'Dana Lee', 'Studio 2', 'Bring a laptop'],
    [1, '10:30', '30', 'Break', '', '', ''],
    [1, '11:00', '', 'Panel', 'Sam Rivera, Priya Shah', '', ''],
]);
assert.deepEqual(rows('| Time | Title | Speaker |\n|---|---|---|\n| 9:00 | Welcome | Sam Rivera |'), [[1, '09:00', '', 'Welcome', 'Sam Rivera', '', '']]);

// WhatsApp: the message stamp is not the agenda's time.
assert.deepEqual(rows('[14/06/26, 10:02:11] Dana: Day 1\n[14/06/26, 10:02:15] Dana: 9-10:30 Registration\n14/06/2026, 10:03 - Dana: Welcome 11:00').map((x) => [x[1], x[3]]), [['09:00', 'Registration'], ['11:00', 'Welcome']]);

// A time on its own line takes the next line as its title; later plain lines are notes or items.
assert.deepEqual(rows('9:00\nWelcome and coffee\n9:30\nOpening talk\nthe main room is upstairs\nLunch'), [
    [1, '09:00', '30', 'Welcome and coffee', '', '', ''],
    [1, '09:30', '', 'Opening talk', '', '', 'the main room is upstairs'],
    [1, '', '', 'Lunch', '', '', ''],
]);
// No times at all: every line is an item, with lengths from the text; the "Agenda" heading is skipped.
assert.deepEqual(rows('Agenda:\n\n1) Introductions (10 min)\n2) Budget review - 20 minutes\n3) Next steps, 15 min\n4) AOB').map((x) => [x[1], x[2], x[3]]), [
    ['', '10', 'Introductions'], ['', '20', 'Budget review'], ['', '15', 'Next steps'], ['', '', 'AOB'],
]);

// Words that are not people stay in the title; only an obvious name moves.
assert.deepEqual(rows('9:00 Q&A - Panel discussion\n9:30 Coffee with the team\n10:00 Talk - The Future Of News\n10:30 Keynote (Optional)\n11:00 Lunch (Main hall)').map((x) => [x[3], x[4], x[5]]), [
    ['Q&A - Panel discussion', '', ''], ['Coffee with the team', '', ''], ['Talk - The Future Of News', '', ''],
    ['Keynote (Optional)', '', ''], ['Lunch', '', 'Main hall'],
]);
assert.equal(looksLikeName('Ludwig van Beethoven'), true);
assert.equal(looksLikeName('Sam Rivera and Priya Shah'), true);
assert.equal(looksLikeName('Lunch Break'), false);
assert.equal(looksLikeName('Sam'), false);
assert.equal(looksLikeName('Sam', true), true);

// Not times: a price, a count, a deadline, a year.
assert.deepEqual(rows('Doors open at 9:00\nWelcome drinks until 18:00\nPrice is $12.50\nWe meet 2-3 times\nSince 2026').map((x) => [x[1], x[3]]), [
    ['09:00', 'Doors open'], ['', 'Welcome drinks until 18:00'], ['', 'Price is $12.50'], ['', 'We meet 2-3 times'], ['', 'Since 2026'],
]);
assert.equal(parseDuration('1h30'), 90);
assert.equal(parseDuration('1.5 hours'), 90);
assert.equal(parseDuration("45'"), 45);
assert.equal(parseDuration('90 דקות'), 90);
assert.equal(parseDuration('שעה'), 60);

// Limits and junk: never throws, caps rows and days, says why.
for (const junk of [null, undefined, 42, {}, '', '\n\n\t', '|||', '----', '((((', '\u0000\u0001']) {
    const out = parseAgenda(junk);
    assert.ok(Array.isArray(out.items) && out.days.length >= 1 && Array.isArray(out.warnings));
}
assert.equal(parseAgenda('').warnings[0].code, 'nothing-found');
let many = '';
for (let i = 0; i < 200; i += 1) {
    many += `${9 + Math.floor(i / 60)}:${String(i % 60).padStart(2, '0')} Item ${i}\n`;
}
r = parseAgenda(many);
assert.equal(r.items.length, 150);
assert.deepEqual(r.warnings.map((w) => w.code), ['too-many-rows']);
let longTrip = '';
for (let i = 1; i <= 20; i += 1) {
    longTrip += `Day ${i}\n9:00 Walk\n`;
}
r = parseAgenda(longTrip);
assert.equal(r.days.length, 14);
assert.deepEqual(r.warnings.map((w) => w.code), ['too-many-days']);
assert.equal(parseAgenda('x'.repeat(200000)).warnings[0].code, 'truncated');

// Inputs built to make a regular expression backtrack finish at once.
const started = Date.now();
['1'.repeat(69) + 'x', `Saturday ${'1 '.repeat(30)}x`, `Day 1 ${'1,'.repeat(30)}x`, `9:00 ${'a - '.repeat(500)}`, `${'\t'.repeat(5000)}9:00`, `9:00 ${'('.repeat(500)}`]
    .forEach((evil) => parseAgenda(Array(50).fill(evil).join('\n')));
assert.ok(Date.now() - started < 3000, 'a crafted paste took too long');

console.log('ok');
