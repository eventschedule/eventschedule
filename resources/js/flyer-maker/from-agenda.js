/**
 * "From your agenda": a flyer started from the agenda this browser's agenda maker has saved
 * (/event-agenda-maker, agenda.js STORAGE_KEY), so an event typed once there is not typed again
 * here. It takes the agenda's name, its date and its first start time, and the place most of its
 * items are in as the venue. An online agenda (one with a time zone) becomes an online flyer.
 *
 * Nothing is sent anywhere: both tools keep their work in the same browser. No DOM, so the page
 * test runs it in Node.
 */
import { STORAGE_KEY as AGENDA_KEY, cleanState as cleanAgenda, toMinutes } from '../agenda-maker/agenda.js';
import { emptyState } from './flyer.js';

export { AGENDA_KEY };

/** The saved agenda, checked, or null when there is none worth starting from. */
export function readAgenda(storage) {
    let agenda = null;
    try {
        agenda = cleanAgenda(JSON.parse(storage.getItem(AGENDA_KEY) || 'null'));
    } catch (e) {
        return null;
    }
    if (!agenda || !agenda.name.trim()) {
        return null;
    }

    return agenda;
}

/** The place most items are in, or '' (a tie goes to the one that comes first). */
function mainPlace(rows) {
    const counts = new Map();
    rows.forEach((r) => {
        const where = r.where.trim();
        if (where) {
            counts.set(where, (counts.get(where) || 0) + 1);
        }
    });
    let best = '';
    let most = 0;
    counts.forEach((n, where) => {
        if (n > most) {
            best = where;
            most = n;
        }
    });

    return best;
}

/** The first typed start time on the first day, as HH:MM, or ''. */
function firstStart(rows) {
    const day = Math.min(...rows.map((r) => r.day));
    const times = rows.filter((r) => r.day === day && toMinutes(r.start) !== null).map((r) => toMinutes(r.start));
    if (!times.length) {
        return '';
    }
    const m = Math.min(...times);

    return `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
}

/** A flyer state from an agenda (agenda.js shape), keeping the look of `previous`. */
export function flyerFromAgenda(agenda, previous = null) {
    const online = Boolean(agenda.timezone);

    return {
        ...emptyState(previous),
        title: agenda.name.trim().slice(0, 160),
        date: agenda.date || '',
        start: firstStart(agenda.rows),
        mode: online ? 'online' : 'venue',
        venue: online ? '' : mainPlace(agenda.rows).slice(0, 160),
        online: online ? 'Online' : '',
    };
}
