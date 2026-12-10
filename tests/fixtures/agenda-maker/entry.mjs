// Typing times and lengths into the compact rows (resources/js/agenda-maker/entry.js), and what
// the editor says about a day. Run by EventAgendaMakerModulesTest.
import assert from 'node:assert/strict';

const dir = process.argv[2];
const E = await import(`${dir}/entry.js`);
const A = await import(`${dir}/agenda.js`);

const times = {
    '930': '09:30', '0930': '09:30', '1430': '14:30', '9': '09:00', '9:30': '09:30', '9.30': '09:30',
    '9h30': '09:30', '9:30a': '09:30', '9:30 am': '09:30', '9:30pm': '21:30', '9:30 P.M.': '21:30',
    '12am': '00:00', '12pm': '12:00', '12:15 am': '00:15', 'noon': '12:00', 'midnight': '00:00',
    '14:30': '14:30', '00:45': '00:45', '24:00': '00:00', '': '', '  ': '',
};
for (const [typed, want] of Object.entries(times)) {
    assert.equal(E.readTime(typed, { clock: '12' }), want, `"${typed}"`);
}
for (const bad of ['25:00', '9:60', '13pm', '0am', 'abc', '9:3', '12345', '9-10']) {
    assert.equal(E.readTime(bad), null, `"${bad}" is not a time`);
}

// No am or pm: the afternoon from 1 to 6 with nothing above, otherwise not earlier than the item above.
assert.equal(E.readTime('3', { clock: '12' }), '15:00');
assert.equal(E.readTime('8', { clock: '12' }), '08:00');
assert.equal(E.readTime('3', { clock: '12', after: 600 }), '15:00');
assert.equal(E.readTime('11', { clock: '12', after: 690 }), '23:00');
assert.equal(E.readTime('11', { clock: '12', after: 600 }), '11:00');
assert.equal(E.readTime('1', { clock: '12', after: 690 }), '13:00');
// On a 24-hour clock it is read as written.
assert.equal(E.readTime('3', { clock: '24' }), '03:00');
assert.equal(E.readTime('3', { clock: '24', after: 600 }), '03:00');

const lengths = {
    '90': '90', '45m': '45', '45 min': '45', '45 mins.': '45', '1h': '60', '1h30': '90', '1h 30': '90',
    '1 h 30 min': '90', '1:30': '90', '1.5h': '90', '1,5 h': '90', '2 hours': '120', '0': '', '': '',
};
for (const [typed, want] of Object.entries(lengths)) {
    assert.equal(E.readLength(typed), want, `"${typed}"`);
}
for (const bad of ['x', '2000', '1:75', '-5', '1h75']) {
    assert.equal(E.readLength(bad), null, `"${bad}" is not a length`);
}

assert.equal(E.shortLength('45'), '45 min');
assert.equal(E.shortLength('60'), '1 h');
assert.equal(E.shortLength('90'), '1 h 30');
assert.equal(E.shortLength('125'), '2 h 05');
assert.equal(E.shortLength(''), '');
assert.equal(E.showTime('14:30', '12'), '2:30 PM');
assert.equal(E.showTime('14:30', '24'), '14:30');
assert.equal(E.showTime('', '12'), '');

// A day's span and the items that start before the one above has ended.
const row = (id, start, duration, track = '') => ({ id, day: 1, start, duration, title: id, who: '', where: '', note: '', track });
const state = {
    name: 'x', date: '', days: 1, layout: 'agenda', clock: '12', rows: [
        row('a', '09:00', '60'),
        row('b', '09:30', '30'),
        row('c', '', '30'),
        row('d', '10:30', '45', 'Room 1'),
        row('e', '10:30', '45', 'Room 2'),
        row('f', '10:45', '15', 'Room 2'),
    ],
};
const day = A.resolve(state)[0];
assert.equal(E.daySpan(day, '12'), '9:00 AM to 11:15 AM, 2 h 15 min');
assert.equal(E.daySpan(A.resolve({ ...state, rows: [row('a', '09:00', '')] })[0], '24'), 'Starts 09:00');
assert.equal(E.daySpan({ rows: [] }, '12'), '');

const found = E.overlaps(day);
assert.deepEqual(Object.keys(found).sort(), ['b', 'f'], 'b starts inside a; f inside e (same track); d and e run side by side');
assert.equal(found.b.id, 'a');
assert.equal(found.f.id, 'e');

console.log('ok');
