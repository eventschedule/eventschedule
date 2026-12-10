/**
 * Recent agendas for the agenda maker: the last few a visitor put aside by starting a new one,
 * kept in this browser's localStorage beside the agenda being edited (agenda.js STORAGE_KEY).
 *
 *   const list = readRecent(localStorage)            // [{ id, name, at, state }], newest first
 *   writeRecent(localStorage, keep(list, state))      // puts an agenda aside
 *   writeRecent(localStorage, without(list, id))      // takes one back out
 *
 * The list itself is the free tools' shared one (../tools/recent.js); this file says what an
 * agenda worth keeping is, and when two are the same. Each item's state is read back through
 * agenda.js cleanState(), so a hand-edited or older entry cannot break the page. Version 1 of the
 * maker kept only the agenda being edited, under STORAGE_KEY, which stays where it is: it is the
 * first agenda this list ever receives.
 */

import { recentList } from '../tools/recent.js';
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

function signature(state) {
    return JSON.stringify([state.name, state.date, state.days, state.layout, state.rows.map(({ id, ...r }) => r)]);
}

export const { cleanRecent, readRecent, writeRecent, keep, without } = recentList({
    key: RECENT_KEY,
    version: RECENT_VERSION,
    max: MAX_RECENT,
    clean: cleanState,
    worth: worthKeeping,
    signature,
    name: (state) => state.name.trim(),
    newId,
});

/** How the chooser names an agenda: its name, or its first item when it has none. */
export function recentLabel(item) {
    if (item.name) {
        return item.name;
    }
    const first = item.state.rows.find((r) => r.title.trim());

    return first ? first.title.trim() : 'Untitled agenda';
}
