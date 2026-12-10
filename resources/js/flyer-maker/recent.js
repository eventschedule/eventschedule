/**
 * Recent flyers for the flyer maker: the last few a visitor put aside by starting a new one, kept
 * in this browser's localStorage beside the flyer being edited (flyer.js STORAGE_KEY). The list is
 * the free tools' shared one (../tools/recent.js).
 *
 * Only the words and the look are kept. The pictures live in one slot (flyer.js IMAGE_KEY) that
 * belongs to the flyer being edited, so an entry notes that it had a photo (`meta.photo`) and a
 * flyer reopened from the list asks for it again.
 */
import { recentList } from '../tools/recent.js';
import { cleanState, hasContent } from './flyer.js';

export const RECENT_KEY = 'es-flyer-maker:recent';
export const MAX_RECENT = 5;

function signature(state) {
    const { focusX, focusY, zoom, ...rest } = state;

    return JSON.stringify(rest);
}

export const { cleanRecent, readRecent, writeRecent, keep, without } = recentList({
    key: RECENT_KEY,
    max: MAX_RECENT,
    clean: cleanState,
    worth: hasContent,
    signature,
    name: (state) => state.title.trim(),
});

/** How the chooser names a flyer: its name, or its tagline or venue when it has none. */
export function recentLabel(item) {
    const s = item.state;

    return item.name || s.tagline.trim() || s.venue.trim() || 'Untitled flyer';
}
