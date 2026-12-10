// "Now and next" (resources/js/agenda-maker/nownext.js). Run by EventAgendaMakerModulesTest with
// TZ=America/New_York, so the device-clock reading is the same on every machine.
import assert from 'node:assert/strict';

const { nowAndNext, timeline } = await import(`${process.argv[2]}/nownext.js`);
const row = (day, start, duration, title) => ({ id: title, day, start, duration, title, who: '', where: '', note: '' });

// Two days, follow-on times, an item with no start that has no time to follow on from, parallel
// tracks, and a run past midnight.
const state = {
    name: 'Fest', date: '2026-06-14', days: 2, layout: 'agenda', clock: '24',
    rows: [
        row(1, '', '', 'No time yet'),
        row(1, '09:00', '30', 'Doors'),
        row(1, '', '60', 'Keynote'), // follows on: 9:30 to 10:30
        row(1, '10:30', '45', 'Track A'),
        row(1, '10:30', '30', 'Track B'),
        row(1, '', '', 'Lunch'), // follows Track B at 11:00, open-ended: until the next start
        row(1, '12:00', '', 'Wrap-up'), // open-ended, the next start is far: three hours at most
        row(1, '23:30', '60', 'Night set'), // to 00:30 on the 15th
        row(2, '10:00', '60', 'Brunch'),
        row(2, '11:00', '', 'Goodbye'), // last of its day, open-ended: 30 minutes
        row(2, '', '', ''), // empty rows are skipped
    ],
};
const at = (text) => new Date(text); // local time, TZ is America/New_York
const pick = (b) => ({
    status: b.status,
    current: b.current?.title ?? null,
    running: b.running.map((i) => i.title),
    next: b.next?.title ?? null,
    upcoming: b.upcoming.map((i) => i.title),
});

assert.deepEqual(timeline(state).map((i) => [i.title, i.date, i.startMin, new Date(i.endsAt).toTimeString().slice(0, 5)]), [
    ['Doors', '2026-06-14', 540, '09:30'],
    ['Keynote', '2026-06-14', 570, '10:30'],
    ['Track A', '2026-06-14', 630, '11:15'],
    ['Track B', '2026-06-14', 630, '11:00'],
    ['Lunch', '2026-06-14', 660, '12:00'],
    ['Wrap-up', '2026-06-14', 720, '15:00'],
    ['Night set', '2026-06-14', 1410, '00:30'],
    ['Brunch', '2026-06-15', 600, '11:00'],
    ['Goodbye', '2026-06-15', 660, '11:30'],
]);

assert.deepEqual(pick(nowAndNext(state, at('2026-06-14T08:00:00'))), { status: 'before', current: null, running: [], next: 'Doors', upcoming: ['Keynote', 'Track A', 'Track B'] });
let b = nowAndNext(state, at('2026-06-14T09:40:00'));
assert.deepEqual(pick(b), { status: 'live', current: 'Keynote', running: ['Keynote'], next: 'Track A', upcoming: ['Track B', 'Lunch', 'Wrap-up'] });
assert.equal(b.current.minutesLeft, 50);
assert.equal(b.next.minutesUntil, 50);
assert.deepEqual(pick(nowAndNext(state, at('2026-06-14T10:45:00'))), { status: 'live', current: 'Track B', running: ['Track A', 'Track B'], next: 'Lunch', upcoming: ['Wrap-up', 'Night set', 'Brunch'] });
assert.deepEqual(pick(nowAndNext(state, at('2026-06-14T11:05:00'))).running, ['Track A', 'Lunch']);
assert.deepEqual(pick(nowAndNext(state, at('2026-06-14T15:45:00'), { upcoming: 1 })), { status: 'between', current: null, running: [], next: 'Night set', upcoming: ['Brunch'] });
// After midnight the night set is still on, on the next date.
assert.deepEqual(pick(nowAndNext(state, at('2026-06-15T00:10:00'))), { status: 'live', current: 'Night set', running: ['Night set'], next: 'Brunch', upcoming: ['Goodbye'] });
assert.deepEqual(pick(nowAndNext(state, at('2026-06-15T11:20:00'))).current, 'Goodbye');
assert.deepEqual(pick(nowAndNext(state, at('2026-06-15T12:00:00'))), { status: 'after', current: null, running: [], next: null, upcoming: [] });
// The boundary: an item that has just ended is not on; one that starts now is.
assert.deepEqual(pick(nowAndNext(state, at('2026-06-14T09:30:00'))).running, ['Keynote']);

// Read in the event's zone: 9:40 in London is 4:40 in New York, and the board says Keynote.
b = nowAndNext({ ...state, timezone: undefined }, new Date('2026-06-14T08:40:00Z'), { timezone: 'Europe/London' });
assert.equal(b.current.title, 'Keynote');

// No date: day 1 is today.
b = nowAndNext({ ...state, date: '', days: 1, rows: [row(1, '09:00', '60', 'Today')] }, at('2026-02-03T09:15:00'));
assert.equal(b.current.title, 'Today');
assert.equal(b.current.date, '2026-02-03');

assert.deepEqual(pick(nowAndNext({ ...state, rows: [row(1, '', '30', 'x')] }, at('2026-06-14T09:00:00'))), { status: 'empty', current: null, running: [], next: null, upcoming: [] });
console.log('ok');
