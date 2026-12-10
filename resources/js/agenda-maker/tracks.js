/**
 * Parallel sessions for the agenda maker's conference grid: a column for each track (or room),
 * a row for each start time, and anything with no track (the keynote, lunch) across every column.
 *
 * Pure, and run in Node by tests/Feature/EventAgendaMakerPageTest.php. It takes one day's rows as
 * agenda.js's resolve() returns them (startMin and endMin worked out).
 */

/** The tracks a day uses, in the order they first appear. Case and spacing do not make a new one. */
export function trackNames(rows) {
    const seen = new Map();
    rows.forEach((row) => {
        const name = String(row.track || '').trim();
        const key = name.toLowerCase().replace(/\s+/g, ' ');
        if (name && !seen.has(key)) {
            seen.set(key, name);
        }
    });

    return [...seen.values()];
}

function trackIndex(tracks, row) {
    const key = String(row.track || '').trim().toLowerCase().replace(/\s+/g, ' ');

    return tracks.findIndex((t) => t.toLowerCase().replace(/\s+/g, ' ') === key);
}

/**
 * One day as a grid. With fewer than two tracks there is nothing to put side by side, and
 * `slots` is null: the day is drawn as an ordinary agenda.
 *
 * Each slot is one start time: `plenary` holds what runs across every track, `cells` one list per
 * track. A time with both is two slots, the shared one first. Items with no start time come last,
 * in the order they were typed. `endMin` is the end every item in the slot shares, or null.
 */
export function gridDay(rows) {
    const tracks = trackNames(rows);
    if (tracks.length < 2) {
        return { tracks, slots: null };
    }

    const times = [];
    const byTime = new Map();
    rows.forEach((row) => {
        const key = row.startMin === null || row.startMin === undefined ? 'none' : row.startMin;
        if (!byTime.has(key)) {
            byTime.set(key, []);
            times.push(key);
        }
        byTime.get(key).push(row);
    });
    times.sort((a, b) => {
        if (a === 'none' || b === 'none') {
            return a === 'none' ? (b === 'none' ? 0 : 1) : -1;
        }

        return a - b;
    });

    const slots = [];
    const commonEnd = (list) => {
        const ends = [...new Set(list.map((r) => r.endMin ?? null))];

        return ends.length === 1 ? ends[0] : null;
    };
    times.forEach((key) => {
        const list = byTime.get(key);
        const startMin = key === 'none' ? null : key;
        const plenary = list.filter((r) => trackIndex(tracks, r) === -1);
        const tracked = list.filter((r) => trackIndex(tracks, r) !== -1);
        if (plenary.length) {
            slots.push({ key: `${key}-all`, startMin, endMin: commonEnd(plenary), plenary, cells: null });
        }
        if (tracked.length) {
            const cells = tracks.map(() => []);
            tracked.forEach((r) => cells[trackIndex(tracks, r)].push(r));
            slots.push({ key: `${key}-t`, startMin, endMin: commonEnd(tracked), plenary: [], cells });
        }
    });

    return { tracks, slots };
}
