// "In your time" (resources/js/agenda-maker/timezone.js). Run by EventAgendaMakerModulesTest.
import assert from 'node:assert/strict';

const T = await import(`${process.argv[2]}/timezone.js`);
const iso = (ms) => new Date(ms).toISOString();
const row = (id, day, start, duration) => ({ id, day, start, duration, title: id, who: '', where: '', note: '' });

// Wall time to instant, across DST: a time in the spring gap moves forward, a repeated one is the first.
assert.equal(iso(T.wallToInstant('2026-06-14', 540, 'Asia/Jerusalem')), '2026-06-14T06:00:00.000Z');
assert.equal(iso(T.wallToInstant('2026-03-08', 150, 'America/New_York')), '2026-03-08T07:30:00.000Z'); // 2:30 does not exist, 3:30 EDT
assert.equal(iso(T.wallToInstant('2026-11-01', 90, 'America/New_York')), '2026-11-01T05:30:00.000Z'); // 1:30 EDT, the first 1:30
assert.equal(iso(T.wallToInstant('2026-06-14', 1500, 'UTC')), '2026-06-15T01:00:00.000Z'); // past midnight
assert.equal(iso(T.wallToInstant('2026-10-04', 150, 'Australia/Sydney')), '2026-10-03T16:30:00.000Z'); // southern spring gap
assert.equal(T.wallToInstant('2026-06-14', 540, 'Not/AZone'), null);
assert.equal(T.isValidZone('Europe/London'), true);
assert.equal(T.isValidZone('<script>'), false);

// London agenda on the eve of the UK change, seen from Los Angeles (already on summer time) and Tokyo.
const state = {
    name: 'x', date: '2026-03-28', days: 2, layout: 'agenda', clock: '24',
    rows: [row('a', 1, '09:00', '60'), row('b', 1, '23:30', '90'), row('c', 2, '09:00', ''), row('d', 2, '', '')],
};
let out = T.inYourTime(state, 'Europe/London', 'America/Los_Angeles');
assert.equal(out.agendaLabel, 'GMT');
assert.equal(out.viewerLabel, 'PDT');
assert.equal(out.approximate, false);
assert.deepEqual(out.items.map((i) => [i.id, i.label, i.dayShift, i.weekday]), [
    ['a', '02:00 to 03:00', 0, ''],
    ['b', '16:30 to 18:00', 0, ''], // ends at 01:00 GMT = 02:00 BST: the UK clocks go forward inside it
    ['c', '01:00', 0, ''], // day 2 is on BST, eight hours ahead of Los Angeles
]);
out = T.inYourTime(state, 'Europe/London', 'Asia/Tokyo', { clock: '12' });
assert.deepEqual(out.items.map((i) => [i.label, i.dayShift, i.endDayShift, i.weekday, i.date]), [
    ['6:00 PM to 7:00 PM', 0, 0, '', '2026-03-28'],
    ['8:30 AM to 10:00 AM', 1, 1, 'Sun', '2026-03-29'], // crosses midnight into the viewer's next day
    ['5:00 PM', 0, 0, '', '2026-03-29'],
]);
// Viewer behind the agenda: an early start is the previous evening.
out = T.inYourTime({ ...state, rows: [row('e', 1, '01:00', '120')] }, 'Asia/Tokyo', 'America/New_York');
assert.deepEqual(out.items.map((i) => [i.label, i.dayShift, i.weekday]), [['12:00 to 14:00', -1, 'Fri']]);

// Nothing to say: the same zone, two names for the same clock, or a zone that is not one.
assert.equal(T.inYourTime(state, 'Europe/Paris', 'Europe/Paris'), null);
assert.equal(T.inYourTime(state, 'Europe/Paris', 'Europe/Berlin'), null);
assert.equal(T.inYourTime(state, 'Bad/Zone', 'UTC'), null);
assert.equal(T.inYourTime(state, 'UTC', 'Bad/Zone'), null);
// London and Lisbon share a clock, except that is not true everywhere: same offsets give null.
assert.equal(T.inYourTime(state, 'Europe/London', 'Europe/Lisbon'), null);

// An undated agenda is read on a reference date, and says it is approximate.
out = T.inYourTime({ ...state, date: '', days: 1, rows: [row('f', 1, '12:00', '')] }, 'America/New_York', 'Europe/London', { referenceDate: new Date('2026-07-01T12:00:00Z') });
assert.equal(out.approximate, true);
assert.deepEqual(out.items.map((i) => i.label), ['17:00']);

assert.equal(typeof T.viewerZone(), 'string');
console.log('ok');
