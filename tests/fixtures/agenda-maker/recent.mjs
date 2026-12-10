// Recent agendas (resources/js/agenda-maker/recent.js). Run by EventAgendaMakerModulesTest.
import assert from 'node:assert/strict';

const dir = process.argv[2];
const R = await import(`${dir}/recent.js`);
const A = await import(`${dir}/agenda.js`);

const memory = () => {
    const data = {};

    return { getItem: (k) => (k in data ? data[k] : null), setItem: (k, v) => { data[k] = String(v); }, data };
};

const agenda = (name, title = 'Coffee') => ({
    name, date: '', days: 1, layout: 'agenda', clock: '12',
    rows: [{ id: 'x', day: 1, start: '09:00', duration: '30', title, who: '', where: '', note: '', track: '' }],
});

// Nothing stored, a broken entry or another version: an empty list, never an error.
const store = memory();
assert.deepEqual(R.readRecent(store), []);
store.setItem(R.RECENT_KEY, '{not json');
assert.deepEqual(R.readRecent(store), []);
store.setItem(R.RECENT_KEY, JSON.stringify({ v: 99, items: [{ state: agenda('A') }] }));
assert.deepEqual(R.readRecent(store), []);

// An empty agenda is not kept; one is put on top; the same agenda twice is one entry; five at most.
let list = R.keep([], A.emptyState());
assert.equal(list.length, 0);
list = R.keep(list, agenda('First'), 1);
list = R.keep(list, agenda('Second'), 2);
list = R.keep(list, agenda('First'), 3);
assert.deepEqual(list.map((i) => i.name), ['First', 'Second']);
for (let i = 0; i < 8; i++) {
    list = R.keep(list, agenda(`Agenda ${i}`), 10 + i);
}
assert.equal(list.length, R.MAX_RECENT);
assert.equal(list[0].name, 'Agenda 7');

// It round-trips through storage, each state checked by cleanState(), and an entry can be taken out.
assert.equal(R.writeRecent(store, list), true);
const back = R.readRecent(store);
assert.deepEqual(back.map((i) => i.name), list.map((i) => i.name));
assert.equal(back[0].state.rows[0].title, 'Coffee');
assert.equal(R.without(back, back[1].id).length, R.MAX_RECENT - 1);

// A hand-edited entry is cleaned: a bad row is dropped, a field is cut to length, a nameless one is named by its first item.
store.setItem(R.RECENT_KEY, JSON.stringify({ v: 1, items: [
    { id: 'ok1', at: 5, state: { name: 'N'.repeat(500), rows: [{ title: 'T', start: '99:99' }, null, 'x'] } },
    { id: 'bad id!', state: { name: '', rows: [{ title: 'Only item' }] } },
    { id: 'empty', state: { name: '', rows: [{ title: '' }] } },
    { state: 'nope' },
] }));
const cleaned = R.readRecent(store);
assert.equal(cleaned.length, 2);
assert.equal(cleaned[0].name.length, 200);
assert.equal(cleaned[0].state.rows[0].start, '');
assert.notEqual(cleaned[1].id, 'bad id!');
assert.equal(R.recentLabel(cleaned[1]), 'Only item');

// A browser that refuses to store says so.
assert.equal(R.writeRecent({ setItem: () => { throw new Error('full'); } }, list), false);

// Locale defaults: the 12-hour clock and US Letter for American English, 24 hours and A4 elsewhere.
const S = await import(`${dir}/styles.js`);
assert.equal(A.defaultClock('en-US'), '12');
assert.equal(A.defaultClock('en-GB'), '24');
assert.equal(A.defaultClock('he-IL'), '24');
assert.equal(A.defaultClock(''), '24');
assert.equal(S.defaultPaper('en-us'), 'letter');
assert.equal(S.defaultPaper('de-DE'), 'a4');

console.log('ok');
