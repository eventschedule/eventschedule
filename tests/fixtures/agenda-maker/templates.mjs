// Starter templates (resources/js/agenda-maker/templates.js). Run by EventAgendaMakerModulesTest.
import assert from 'node:assert/strict';

const dir = process.argv[2];
const { TEMPLATES, templateState, blank, findTemplate } = await import(`${dir}/templates.js`);
const A = await import(`${dir}/agenda.js`);

assert.deepEqual(TEMPLATES.map((t) => t.id), ['conference', 'wedding', 'workshop', 'festival', 'retreat', 'church-service', 'school-day', 'team-meeting']);

const seen = new Set();
for (const t of TEMPLATES) {
    assert.ok(t.name && t.description && t.eventName, t.id);
    assert.ok(A.LAYOUTS.includes(t.layout), t.id);
    assert.ok(t.rows.length >= 5, `${t.id} has real content`);
    const text = JSON.stringify(t);
    assert.ok(!/[—–]/.test(text), `${t.id} has no em or en dash`);
    assert.ok(!/lorem|ipsum|TODO|xxx/i.test(text), `${t.id} has no filler`);

    const state = templateState(t.id, { clock: '24', date: '2026-06-14' });
    assert.equal(state.date, '2026-06-14');
    assert.equal(state.clock, '24');
    // The state is exactly what the editor stores: cleanState() keeps every row as it is.
    const clean = A.cleanState(state);
    assert.deepEqual(clean.rows.map(({ id, ...r }) => r), state.rows.map(({ id, ...r }) => ({ ...r, track: r.track || '' })), t.id);
    assert.equal(clean.days, t.days);
    assert.equal(clean.layout, t.layout);
    state.rows.forEach((r) => {
        assert.ok(r.day >= 1 && r.day <= t.days, `${t.id}: ${r.title} is on a real day`);
        assert.ok(!seen.has(r.id), 'every row id is fresh');
        seen.add(r.id);
    });
    // Every day starts with a typed time, and every row then has a time.
    A.resolve(state).forEach((group) => {
        assert.ok(group.rows.length, `${t.id} day ${group.day} has items`);
        assert.ok(group.rows.every((r) => r.startMin !== null), `${t.id} day ${group.day}: every item has a time`);
    });
    assert.ok(A.toIcs(state).count === state.rows.length, `${t.id} exports every item to a calendar`);
}

// Multi-day templates and the conference's tracks, which run side by side.
assert.equal(findTemplate('festival').days, 3);
assert.equal(findTemplate('retreat').days, 2);
const conference = templateState('conference');
const tracks = conference.rows.filter((r) => r.track);
assert.ok(new Set(tracks.map((r) => r.track)).size >= 2);
assert.ok(tracks.some((a) => tracks.some((b) => a !== b && a.start === b.start && a.where !== b.where)), 'two rooms at once');
assert.deepEqual(new Set(TEMPLATES.map((t) => t.layout)), new Set(['agenda', 'itinerary', 'runofshow']));

// Two loads are two agendas.
assert.notEqual(templateState('wedding').rows[0].id, templateState('wedding').rows[0].id);
assert.equal(templateState('nope'), null);

const empty = blank({ clock: '12' });
assert.deepEqual({ ...empty, rows: empty.rows.map(({ id, ...r }) => r) }, {
    name: '', date: '', days: 1, layout: 'agenda', clock: '12',
    rows: [{ day: 1, start: '', duration: '', title: '', who: '', where: '', note: '', track: '' }],
});
console.log('ok');
