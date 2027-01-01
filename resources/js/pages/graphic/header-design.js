// What the header's editor works out about a design (App\Services\Graphics\HeaderDesign) without
// drawing it: where the handles go, and where a new thing is put. Every place is a share of the
// header's width or height, from its start at the left in every language.
//
// What takes up room is told by `box(item)`, in the same shares: what the item covered when the
// server last drew it (boxOf()). Laying things out is done in shares of the WIDTH, both ways, since a
// header's height changes while what stands on it keeps its size.

const clamp = (value, least, most) => Math.min(most, Math.max(least, value));
export const round = (value) => Math.round(value * 10000) / 10000;

export const LIMITS = { picture: [0.05, 1.5], text: [0.04, 1], strip: [0.02, 1] };
const TALLEST = 0.5;

/** The air between two things, and between one and the header's edge. */
const GAP = 0.012;

/** The design as it is sent: without what only the editor knows of an item. */
export function plain(design) {
    return Object.assign({}, design, { items: design.items.map(({ key, ratio, free, ...item }) => item) });
}

export function moved(item, x, y) {
    item.x = round(clamp(x, 0, 1));
    item.y = round(clamp(y, 0, 1));
}

export function sized(item, size) {
    item.size = round(clamp(size, LIMITS[item.kind][0], LIMITS[item.kind][1]));
}

/**
 * Where an item stands now: what it covered when the server last drew it (`drawn`: the item, its
 * box and the header's height then), carried to its present place and size. Before it has been
 * drawn, a square of its height, or a text's line.
 */
export function boxOf(item, drawn, height) {
    if (item.kind === 'strip') { return { x: item.x - item.width / 2, y: item.y - item.size / 2, w: item.width, h: item.size }; }
    if (! drawn) {
        const wide = item.kind === 'text' ? item.size * height * Math.max(2, item.text.length * 0.5) : item.size * height;
        return { x: item.x - wide / 2, y: item.y - item.size / 2, w: wide, h: item.size };
    }
    const scale = item.size / drawn.item.size;
    const w = drawn.box.w * scale * height / drawn.height;
    const h = drawn.box.h * scale;
    return {
        x: drawn.box.x + drawn.box.w / 2 + (item.x - drawn.item.x) - w / 2,
        y: drawn.box.y + drawn.box.h / 2 + (item.y - drawn.item.y) - h / 2,
        w, h, ratio: drawn.box.ratio,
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
 * The logos that are laid out together: those that came in as venues' logos and still stand in a
 * row. One that was dragged off on its own is where its owner wants it, and is left there.
 */
export function inRow(items) {
    const all = items.filter((item) => item.kind === 'picture' && item.row);
    return all.filter((item) => all.length === 1 || all.some((other) => other !== item && Math.abs(other.y - item.y) < Math.max(other.size, item.size) / 2));
}

/** Things that take up room: a strip is there to be stood on. */
const solid = (items) => items.filter((item) => item.kind !== 'strip');

/** How far down the header its things reach, in shares of the width. */
function floorOf(items, box, height) {
    return Math.max(0, ...solid(items).map((item) => (box(item).y + box(item).h) * height));
}

/**
 * Make `need` of room (in shares of the width) under `rest`, and say where it starts. The header
 * grows where there is not enough, and what stands on it keeps its place and size; at the tallest
 * a header can be, the rest gives way instead.
 */
function roomUnder(design, rest, need, box) {
    const was = design.height;
    const floor = floorOf(rest, box, was);
    const less = floor + need > TALLEST ? (TALLEST - need) / floor : 1;
    const height = round(clamp(floor * less + need, was, TALLEST));
    if (height !== was || less !== 1) {
        rest.forEach((item) => {
            moved(item, item.x, item.y * was * less / height);
            sized(item, item.size * was * less / height);
        });
        design.height = height;
    }
    return floor * less;
}

/** Lay `logos` out in one even row, or two from thirteen on, under everything else. */
export function arrange(design, logos, box, rtl) {
    const rest = design.items.filter((item) => logos.indexOf(item) === -1);
    const was = design.height;
    const lines = logos.length > 12 ? 2 : 1;
    const long = Math.ceil(logos.length / lines);
    const most = lines === 1 ? 0.07 : 0.055;
    const step = Math.min((1 - 2 * GAP) / long, most * 1.7);
    const tall = Math.min(most, step - GAP);
    const shapes = logos.map((item) => item.round ? 1 : ratioOf(item, box, was));
    const floor = roomUnder(design, rest, lines * (tall + GAP) + GAP, box);
    const height = design.height;

    const top = (floor + height - (lines * tall + (lines - 1) * GAP)) / 2;
    logos.forEach((item, i) => {
        const line = Math.floor(i / long);
        const here = Math.min(long, logos.length - line * long);
        const x = 0.5 + (i - line * long - (here - 1) / 2) * step;
        // A wide logo that is not in a circle is as wide as its place, and less tall.
        sized(item, Math.min(tall, (step - GAP) / shapes[i]) / height);
        moved(item, rtl ? 1 - x : x, (top + tall / 2 + line * (tall + GAP)) / height);
    });
}

/** How wide a picture is for its height. */
function ratioOf(item, box, height) {
    if (item.ratio) { return item.ratio; }
    const at = box(item);
    return at.ratio || at.w / (at.h * height);
}

/** Whether the logos still stand just as arrange() leaves them, so one more can be laid out with them. */
function untouched(design, logos, box, rtl) {
    const copy = JSON.parse(JSON.stringify(design));
    const same = logos.map((item) => copy.items[design.items.indexOf(item)]);
    arrange(copy, same, (item) => box(design.items[copy.items.indexOf(item)]), rtl);
    return same.every((item, i) => ['x', 'y', 'size'].every((side) => Math.abs(item[side] - logos[i][side]) < 0.02));
}

/** The free place nearest to `near` for a thing this wide and tall, its middle; null when there is none. All in shares of the width. */
export function freeSpot(wide, tall, height, taken, near) {
    let best = null;
    for (let y = GAP + tall / 2; y <= height - GAP - tall / 2 + 0.0001; y += 0.004) {
        for (let x = GAP + wide / 2; x <= 1 - GAP - wide / 2 + 0.0001; x += 0.008) {
            const away = Math.hypot(x - near.x, y - near.y);
            if (best && away >= best.away) { continue; }
            if (taken.every((at) => Math.abs(x - at.x) >= (wide + at.w) / 2 + GAP * 0.99 || Math.abs(y - at.y) >= (tall + at.h) / 2 + GAP * 0.99)) { best = { x, y, away }; }
        }
    }
    return best;
}

/** The things on the header as boxes around their middles, in shares of the width. */
function takenBy(items, box, height) {
    return solid(items).map((item) => {
        const at = box(item);
        return { x: at.x + at.w / 2, y: (at.y + at.h / 2) * height, w: at.w, h: at.h * height };
    });
}

/**
 * One picture (`ratio` wide for its height), as large as the header has room for, in the free place
 * nearest to its middle; under the rest when there is none. Never over a text, never past an edge.
 */
export function place(design, picture, box, rtl) {
    const taken = takenBy(design.items.filter((item) => item !== picture), box, design.height);
    const near = { x: 0.5 + (rtl ? 0.001 : -0.001), y: design.height / 2 };
    for (let tall = Math.min(0.6 * design.height, 0.12); tall >= Math.max(0.03, 0.25 * design.height); tall *= 0.92) {
        const wide = Math.min(tall * (picture.round ? 1 : picture.ratio), 0.9);
        const spot = freeSpot(wide, wide / (picture.round ? 1 : picture.ratio), design.height, taken, near);
        if (spot) {
            sized(picture, wide / (picture.round ? 1 : picture.ratio) / design.height);
            moved(picture, spot.x, spot.y / design.height);
            return;
        }
    }
    arrange(design, [picture], box, rtl);
}

/**
 * A line of text, in the free place nearest to the middle; on a line of its own under the rest when
 * there is none. `wide` is how wide it is drawn for the height of its letters, once it has been.
 */
export function placeText(design, text, box, rtl, wide) {
    const rest = design.items.filter((item) => item !== text);
    const taken = takenBy(rest, box, design.height);
    // As long as its letters will come to, with something to spare: it has not been drawn yet.
    const long = (size) => Math.min(0.9, size * design.height * (wide || Math.max(2, text.text.length * 0.7)));
    for (const size of [0.22, 0.18, 0.15]) {
        const spot = freeSpot(long(size), size * design.height * 1.3, design.height, taken, { x: 0.5 + (rtl ? 0.001 : -0.001), y: design.height / 2 });
        if (spot) {
            sized(text, size);
            moved(text, spot.x, spot.y / design.height);
            return;
        }
    }
    const tall = 0.18 * design.height;
    const floor = roomUnder(design, rest, tall * 1.3 + 2 * GAP, box);
    sized(text, tall / design.height);
    moved(text, 0.5, (floor + design.height) / 2 / design.height);
}

/**
 * More logos for the row. Where the row was not touched they are laid out with it; where its owner
 * has arranged it, a single one goes beside the last, as large, and only a row with no room left is
 * laid out again.
 */
export function addToRow(design, added, box, rtl) {
    const row = inRow(design.items).filter((item) => added.indexOf(item) === -1);
    const last = row[row.length - 1];
    if (last && added.length === 1 && ! untouched(Object.assign({}, design, { items: design.items.filter((item) => added.indexOf(item) === -1) }), row, box, rtl)) {
        const logo = added[0];
        const tall = last.size * design.height;
        const taken = takenBy(design.items.filter((item) => item !== logo), box, design.height);
        const beside = { x: last.x + (rtl ? -1 : 1) * tall * 1.2, y: last.y * design.height };
        const spot = freeSpot(tall * (logo.round ? 1 : logo.ratio), tall, design.height, taken, beside);
        if (spot) {
            sized(logo, last.size);
            moved(logo, spot.x, spot.y / design.height);
            return;
        }
    }
    arrange(design, row.concat(added), box, rtl);
}

/**
 * A line that was never moved by hand makes room for itself: typed longer, it would run into what
 * stands beside it. Answers whether it had to go anywhere.
 */
export function refit(design, text, box, rtl) {
    const at = box(text);
    const hits = (other) => at.x < other.x + other.w && other.x < at.x + at.w && at.y < other.y + other.h && other.y < at.y + at.h;
    if (! solid(design.items).some((other) => other !== text && hits(box(other)))) { return false; }
    placeText(design, text, box, rtl, at.w / (text.size * design.height));
    return true;
}

/** Where a strip goes to lie behind the line of text it is for, and all that stands beside it. */
export function underLine(design, text, box) {
    const line = solid(design.items).map(box).filter((at) => Math.abs(at.y + at.h / 2 - text.y) < text.size / 2);
    const [from, to] = [Math.min(...line.map((at) => at.x)), Math.max(...line.map((at) => at.x + at.w))];
    const width = clamp(to - from + 0.06, 0.3, 1);
    return { x: round(clamp((from + to) / 2, width / 2, 1 - width / 2)), y: text.y, width: round(width), size: round(clamp(text.size * 2, 0.3, 1)) };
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

/** The strip a line of text stands on, if any. */
export function stripUnder(text, design) {
    return design.items.slice(0, design.items.indexOf(text)).reverse().find((item) => item.kind === 'strip'
        && Math.abs(item.x - text.x) <= item.width / 2 && Math.abs(item.y - text.y) <= item.size / 2);
}

/** Whether a line, or its words in the second color, are hard to read where they stand. Over a picture that cannot be told. */
export function isFaint(text, design) {
    const ground = groundOf(text, design);
    return !! ground && [text.color, text.text.indexOf('*') === -1 ? '' : text.mark].some((ink) => ink && contrast(ink, ground) < 3);
}

/**
 * What a line of text is read against: its own background, the strip it stands on, or the plain
 * header. '' where that is a picture, which cannot be told.
 */
export function groundOf(text, design) {
    if (text.band) { return text.band; }
    const strip = stripUnder(text, design);
    return strip ? strip.color : (design.picture ? '' : design.color);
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

/** A color for a few words of a line: one that reads on its ground and is not the line's own. */
export function secondColor(ground, own) {
    const colors = ['#f6c445', '#b45309', '#1d4ed8', '#ffffff', '#000000'];
    return colors.filter((color) => color !== own).sort((a, b) => (contrast(b, ground) >= 4 ? 1 : 0) - (contrast(a, ground) >= 4 ? 1 : 0))[0];
}

/** A strip's first color: the header's own, darker or lighter, whichever leaves the letters on it readable. */
export function stripColor(header, letters) {
    const mix = (toward) => '#' + [1, 3, 5].map((at) => Math.round(parseInt(header.slice(at, at + 2), 16) * 0.6 + toward * 0.4).toString(16).padStart(2, '0')).join('');
    const [dark, light] = [mix(0), mix(255)];
    // A header near black has nothing darker to show.
    return contrast(dark, header) < 1.15 || contrast(light, letters) > contrast(dark, letters) ? light : dark;
}

/** A line as it reads today, to name it by: the codes are in its field, where they are written. */
export function spoken(text, tokens, dates) {
    return tokens.reduce((line, { token, value, label }) => line.replaceAll(token, value || dates[token] || label), text.replace(/\*/g, ''));
}

/**
 * A line with the words from `from` to `to` of it between stars, or without theirs when they all had
 * them already. A variable is taken whole, and nothing chosen is the word at the cursor.
 */
export function marked(line, from, to) {
    const parts = line.split('*');
    if (parts.length % 2 === 0) { parts.push(parts.splice(-2).join('*')); }
    const text = [];
    const stars = [];
    const places = [];
    let at = 0;
    parts.forEach((part, i) => {
        part.split('').forEach((letter, j) => { text.push(letter); stars.push(i % 2 === 1); places.push(at + j); });
        at += part.length + 1;
    });

    let first = places.findIndex((place) => place >= from);
    let end = places.findIndex((place) => place >= to);
    if (first === -1) { first = text.length; }
    if (end === -1) { end = text.length; }
    if (first === end) {
        const word = (i) => i >= 0 && i < text.length && text[i] !== ' ';
        if (! word(first) && word(first - 1)) { first--; end--; }
        while (word(first - 1)) { first--; }
        while (word(end)) { end++; }
    }
    (text.join('').match(/\{[a-z_]+\}/g) || []).reduce((after, token) => {
        const open = text.join('').indexOf(token, after);
        const close = open + token.length;
        if (open < end && close > first) { first = Math.min(first, open); end = Math.max(end, close); }
        return close;
    }, 0);
    while (first < end && text[first] === ' ') { first++; }
    while (end > first && text[end - 1] === ' ') { end--; }
    if (first === end) { return line; }

    const on = ! stars.slice(first, end).every(Boolean);
    for (let i = first; i < end; i++) { stars[i] = on; }

    // A star with no partner was a letter of the line, and would take one of these for it.
    return text.map((letter, i) => (stars[i] !== (i > 0 && stars[i - 1]) ? '*' : '') + (letter === '*' ? '' : letter)).join('') + (stars[text.length - 1] ? '*' : '');
}
