/**
 * Recent agendas for the agenda maker: the last few a visitor put aside by starting a new one,
 * kept in this browser's localStorage beside the agenda being edited (agenda.js STORAGE_KEY).
 *
 *   const list = readRecent(localStorage)            // [{ id, name, at, state }], newest first
 *   writeRecent(localStorage, keep(list, state))      // puts an agenda aside
 *   writeRecent(localStorage, without(list, id))      // takes one back out
 *
 * The agenda being edited is never in the list: starting a new one puts it in, and continuing
 * one from the list swaps the two. Stored as { v: RECENT_VERSION, items }, each item's state read
 * back through agenda.js cleanState(), so a hand-edited or older entry cannot break the page.
 * Version 1 of the maker kept only the agenda being edited, under STORAGE_KEY, which stays where
 * it is: it is the first agenda this list ever receives.
 */

import { cleanState, hasContent, newId } from './agenda.js';

export const RECENT_KEY = 'es-agenda-maker:recent';
export const RECENT_VERSION = 1;
export const MAX_RECENT = 5;

/** Whether an agenda is worth keeping: it has a name or an item with anything in it. */
export function worthKeeping(state) {
    return Boolean(state && (String(state.name || '').trim() || (state.rows || []).some((r) => hasContent({
        title: '', who: '', where: '', note: '', track: '', start: '', duration: '', ...r,
    }))));
}

/** The list as stored, checked item by item. */
export function cleanRecent(raw) {
    if (!raw || typeof raw !== 'object' || raw.v !== RECENT_VERSION || !Array.isArray(raw.items)) {
        return [];
    }

    return raw.items.slice(0, MAX_RECENT).map((item) => {
        const state = cleanState(item?.state);
        if (!state || !worthKeeping(state)) {
            return null;
        }

        return {
            id: typeof item.id === 'string' && /^[a-z0-9]{1,40}$/i.test(item.id) ? item.id : newId(),
            name: state.name.trim(),
            at: Number.isFinite(item.at) ? item.at : 0,
            state,
        };
    }).filter(Boolean);
}

export function readRecent(storage) {
    try {
        return cleanRecent(JSON.parse(storage.getItem(RECENT_KEY) || 'null'));
    } catch (e) {
        return [];
    }
}

/** @returns {boolean} false when this browser has no room for it */
export function writeRecent(storage, list) {
    try {
        storage.setItem(RECENT_KEY, JSON.stringify({
            v: RECENT_VERSION,
            items: list.slice(0, MAX_RECENT).map(({ id, at, state }) => ({ id, at, state })),
        }));

        return true;
    } catch (e) {
        return false;
    }
}

/**
 * The list with this agenda put aside at its top, the oldest dropped past MAX_RECENT. An agenda
 * with nothing in it is not kept, and one with the same name and items as an entry replaces it.
 */
export function keep(list, state, at = Date.now()) {
    const copy = cleanState(JSON.parse(JSON.stringify(state)));
    if (!copy || !worthKeeping(copy)) {
        return list.slice();
    }
    const sig = signature(copy);
    const rest = list.filter((item) => signature(item.state) !== sig);

    return [{ id: newId(), name: copy.name.trim(), at, state: copy }, ...rest].slice(0, MAX_RECENT);
}

export function without(list, id) {
    return list.filter((item) => item.id !== id);
}

function signature(state) {
    return JSON.stringify([state.name, state.date, state.days, state.layout, state.rows.map(({ id, ...r }) => r)]);
}

/** How the chooser names an agenda: its name, or its first item when it has none. */
export function recentLabel(item) {
    if (item.name) {
        return item.name;
    }
    const first = item.state.rows.find((r) => r.title.trim());

    return first ? first.title.trim() : 'Untitled agenda';
}
