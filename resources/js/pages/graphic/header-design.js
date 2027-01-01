// What the header's editor works out about a design (App\Services\Graphics\HeaderDesign) without
// drawing it: where the handles go, and where a new picture is put. Every place is a share of the
// header's width or height, from its start at the left in every language.

const clamp = (value, least, most) => Math.min(most, Math.max(least, value));
export const round = (value) => Math.round(value * 10000) / 10000;

export const LIMITS = { picture: [0.05, 1.5], text: [0.04, 1] };

/** The design as it is sent: without the editor's own keys. */
export function plain(design) {
    return Object.assign({}, design, { items: design.items.map(({ key, ...item }) => item) });
}

export function moved(item, x, y) {
    item.x = round(clamp(x, 0, 1));
    item.y = round(clamp(y, 0, 1));
}

export function sized(item, size) {
    item.size = round(clamp(size, LIMITS[item.kind][0], LIMITS[item.kind][1]));
}

/**
 * Where an item stands now: what it covered when the server last drew it (`drawn`), carried to
 * its present place and size. Before it has been drawn, a square of its height, or a text's line.
 */
export function boxOf(item, drawn, height) {
    if (! drawn) {
        const wide = item.kind === 'text' ? item.size * height * Math.max(2, item.text.length * 0.5) : item.size * height;
        return { x: item.x - wide / 2, y: item.y - item.size / 2, w: wide, h: item.size };
    }
    const scale = item.size / drawn.item.size;
    const w = drawn.box.w * scale;
    const h = drawn.box.h * scale;
    return {
        x: drawn.box.x + drawn.box.w / 2 + (item.x - drawn.item.x) - w / 2,
        y: drawn.box.y + drawn.box.h / 2 + (item.y - drawn.item.y) - h / 2,
        w, h,
    };
}

/** The nearest line to hold to, the middle of the header or of another item, within `reach`; null for none. */
export function snap(value, lines, reach) {
    let best = null;
    lines.forEach((line) => {
        if (Math.abs(line - value) <= reach && (best === null || Math.abs(line - value) < Math.abs(best - value))) { best = line; }
    });
    return best;
}

/**
 * A new picture: as large and as shaped as the last one, beside it, and on a row of its own where
 * that one is full. The first stands in the middle, or at the start of a header that holds something.
 */
export function placed(picture, items, height, rtl) {
    const last = items.filter((item) => item.kind === 'picture').pop();
    const size = last ? last.size : 0.6;
    const step = size * height * 1.12;
    const edge = (away) => rtl ? 1 - away : away;
    if (! last) { return Object.assign({ x: items.length ? round(edge(step * 0.65)) : 0.5, y: 0.5, size, round: false, ring: '' }, picture); }
    const fits = edge(last.x) + step * 1.5 <= 1;
    return Object.assign({
        x: round(edge(fits ? edge(last.x) + step : step * 0.65)),
        y: round(fits ? last.y : clamp(last.y + last.size * 1.12, 0, 1)),
        size: last.size, round: last.round, ring: last.ring,
    }, picture);
}

/** The pictures that stand on one line with this one, from the left. */
export function rowOf(item, items) {
    return items.filter((other) => other.kind === 'picture' && Math.abs(other.y - item.y) < 0.04).sort((a, b) => a.x - b.x);
}

/** The same step from each picture of a row to the next, the first and the last staying where they are. */
export function spaceOut(row) {
    const step = (row[row.length - 1].x - row[0].x) / (row.length - 1);
    const line = row[0].y;
    row.forEach((item, i) => { moved(item, row[0].x + step * i, line); });
}

/** The contrast of two colors, 1 to 21 (WCAG). */
export function contrast(a, b) {
    const light = (hex) => {
        const [r, g, b_] = [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16) / 255).map((c) => c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4));
        return 0.2126 * r + 0.7152 * g + 0.0722 * b_;
    };
    const [x, y] = [light(a), light(b)].sort((m, n) => n - m);
    return (x + 0.05) / (y + 0.05);
}
