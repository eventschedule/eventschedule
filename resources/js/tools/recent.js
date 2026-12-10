/**
 * "Your recent ..." for the free tools (the agenda maker's agenda-maker/recent.js, the flyer
 * maker's flyer-maker/recent.js): the last few pieces of work a visitor put aside by starting a
 * new one, kept in this browser's localStorage beside the one being edited.
 *
 *   const R = recentList({ key, clean, worth, signature, name })
 *   const list = R.readRecent(localStorage)            // [{ id, name, at, state, meta }], newest first
 *   R.writeRecent(localStorage, R.keep(list, state))   // puts one aside
 *   R.writeRecent(localStorage, R.without(list, id))   // takes one back out
 *
 * The work being edited is never in the list: starting a new one puts it in, and continuing one
 * from the list swaps the two. Stored as { v: version, items }, each item's state read back through
 * the tool's own `clean`, so a hand-edited or older entry cannot break the page. `meta` is a small
 * object of true/false flags the tool keeps beside a state (the flyer maker notes that a flyer had a
 * photo, which is not kept with it); anything else in it is dropped.
 *
 * No DOM, so the page tests run it in Node.
 */

let counter = 0;

function defaultId() {
    counter += 1;

    return `r${Date.now().toString(36)}${counter}${Math.random().toString(36).slice(2, 6)}`;
}

function cleanMeta(raw) {
    const meta = {};
    if (raw && typeof raw === 'object') {
        Object.entries(raw).slice(0, 8).forEach(([k, v]) => {
            if (/^[a-z]{1,20}$/i.test(k) && typeof v === 'boolean') {
                meta[k] = v;
            }
        });
    }

    return meta;
}

/**
 * @param {object} o
 * @param {string} o.key        the localStorage key
 * @param {number} [o.version]  the stored format's version
 * @param {number} [o.max]      how many are kept
 * @param {Function} o.clean    raw -> a state, or null
 * @param {Function} o.worth    state -> whether it is worth keeping
 * @param {Function} o.signature state -> a string; two states with the same one are one entry
 * @param {Function} o.name     state -> the name it is listed under
 * @param {Function} [o.newId]
 */
export function recentList({ key, version = 1, max = 5, clean, worth, signature, name, newId = defaultId }) {
    function cleanRecent(raw) {
        if (!raw || typeof raw !== 'object' || raw.v !== version || !Array.isArray(raw.items)) {
            return [];
        }

        return raw.items.slice(0, max).map((item) => {
            const state = clean(item?.state);
            if (!state || !worth(state)) {
                return null;
            }

            return {
                id: typeof item.id === 'string' && /^[a-z0-9]{1,40}$/i.test(item.id) ? item.id : newId(),
                name: name(state),
                at: Number.isFinite(item.at) ? item.at : 0,
                state,
                meta: cleanMeta(item.meta),
            };
        }).filter(Boolean);
    }

    function readRecent(storage) {
        try {
            return cleanRecent(JSON.parse(storage.getItem(key) || 'null'));
        } catch (e) {
            return [];
        }
    }

    /** @returns {boolean} false when this browser has no room for it */
    function writeRecent(storage, list) {
        try {
            storage.setItem(key, JSON.stringify({
                v: version,
                items: list.slice(0, max).map(({ id, at, state, meta }) => (meta && Object.keys(meta).length ? { id, at, state, meta } : { id, at, state })),
            }));

            return true;
        } catch (e) {
            return false;
        }
    }

    /**
     * The list with this state put aside at its top, the oldest dropped past `max`. One with
     * nothing in it is not kept, and one with the same signature as an entry replaces it.
     */
    function keep(list, state, at = Date.now(), meta = {}) {
        const copy = clean(JSON.parse(JSON.stringify(state)));
        if (!copy || !worth(copy)) {
            return list.slice();
        }
        const sig = signature(copy);
        const rest = list.filter((item) => signature(item.state) !== sig);

        return [{ id: newId(), name: name(copy), at, state: copy, meta: cleanMeta(meta) }, ...rest].slice(0, max);
    }

    function without(list, id) {
        return list.filter((item) => item.id !== id);
    }

    return { cleanRecent, readRecent, writeRecent, keep, without };
}

/** "Today", "Yesterday", "3 days ago" or a short date, for when an entry was put aside. */
export function recentWhen(at, now = Date.now(), locale = 'en') {
    if (!at) {
        return '';
    }
    const days = Math.floor((now - at) / 86400000);
    if (days < 1) {
        return 'Today';
    }
    if (days === 1) {
        return 'Yesterday';
    }
    if (days < 7) {
        return `${days} days ago`;
    }

    return new Date(at).toLocaleDateString(locale, { month: 'short', day: 'numeric' });
}
