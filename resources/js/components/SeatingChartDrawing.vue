<script setup>
/**
 * The room of the seating chart maker, drawn as SVG: the editor's canvas and the copy that prints
 * and becomes the PNG (SeatingChartMaker.vue).
 *
 * Every colour is a presentation attribute taken from `palette`, never a class: the PNG is this
 * element serialised into an <img>, where the page's stylesheet does not reach, and the print copy
 * must stay light on a dark page.
 *
 * Nothing here listens to anything. An item carries data-item and a seat data-seat, and the editor
 * reads those from the event target, so the copy that prints is the same drawing with no handlers.
 */
import { computed } from 'vue';
import { CHAIR, SEATED, itemName, itemSize, rowLetter, seatPositions, toRoom } from '../seating-chart-maker/chart.js';

const props = defineProps({
    state: { type: Object, required: true },
    palette: { type: Object, required: true },
    viewBox: { type: String, required: true },
    seated: { type: Object, default: () => ({}) },
    selectedId: { type: String, default: null },
    marked: { type: Object, default: () => new Set() },
    dropKey: { type: String, default: null },
    picking: { type: Boolean, default: false },
    showNames: { type: Boolean, default: true },
    grid: { type: Boolean, default: true },
});

const FONT = 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
// Underneath first, so a table can stand on the dance floor's edge and a label over everything.
const ORDER = { dance: 0, stage: 1, bar: 2, door: 3, rows: 4, rect: 5, round: 6, label: 7 };

const items = computed(() => props.state.items
    .map((item, index) => ({ item, index }))
    .sort((a, b) => ORDER[a.item.kind] - ORDER[b.item.kind] || a.index - b.index)
    .map(({ item }) => {
        const size = itemSize(item);
        const seats = SEATED.includes(item.kind) ? seatPositions(item) : [];
        const taken = seats.filter((s) => props.seated[`${item.id}:${s.n}`]).length;

        return { item, size, seats, taken };
    }));

function initials(name) {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '';
    const first = Array.from(parts[0])[0] || '';
    const last = parts.length > 1 ? Array.from(parts[parts.length - 1])[0] || '' : '';

    return (first + last).toUpperCase();
}

// "Olivia Bennett" -> "Olivia B.": the chart has room for a first name, and the lists that print
// beside it carry the whole name.
function shortName(name) {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    const first = Array.from(parts[0] || '');
    const short = first.length > 12 ? `${first.slice(0, 11).join('')}…` : first.join('');
    const last = parts.length > 1 ? Array.from(parts[parts.length - 1])[0] : '';

    return last ? `${short} ${last}.` : short;
}

// The names beside the chairs, upright whatever the table's angle, leaning away from the table.
const outsideNames = computed(() => {
    if (!props.showNames) return [];
    const out = [];
    items.value.forEach(({ item, seats }) => {
        if (item.kind !== 'round' && item.kind !== 'rect') return;
        const a = ((item.rot || 0) * Math.PI) / 180;
        seats.forEach((s) => {
            const guest = props.seated[`${item.id}:${s.n}`];
            if (!guest) return;
            const p = toRoom(item, s.x + s.ox * (CHAIR + 4), s.y + s.oy * (CHAIR + 4));
            const ox = s.ox * Math.cos(a) - s.oy * Math.sin(a);
            const oy = s.ox * Math.sin(a) + s.oy * Math.cos(a);
            if (item.kind === 'rect') {
                // Chairs along a straight edge sit closer than a name is long, so the name runs
                // away from the table, turned so it never reads upside down.
                let deg = (Math.atan2(oy, ox) * 180) / Math.PI;
                const flip = deg > 90 || deg < -90;
                if (flip) deg += 180;
                out.push({ key: `${item.id}:${s.n}`, x: p.x, y: p.y, anchor: flip ? 'end' : 'start', dy: '0.35em', text: shortName(guest.name), rotate: deg });

                return;
            }
            out.push({
                key: `${item.id}:${s.n}`,
                x: p.x,
                y: p.y,
                anchor: ox > 0.35 ? 'start' : (ox < -0.35 ? 'end' : 'middle'),
                dy: oy > 0.35 ? '0.85em' : (oy < -0.35 ? '-0.25em' : '0.35em'),
                text: shortName(guest.name),
                rotate: 0,
            });
        });
    });

    return out;
});

const room = computed(() => props.state.room);
const gridLines = computed(() => {
    if (!props.grid) return { minor: '', major: '' };
    let minor = '';
    let major = '';
    for (let x = 20; x < room.value.w; x += 20) {
        if (x % 100 === 0) major += `M${x} 0V${room.value.h}`;
        else minor += `M${x} 0V${room.value.h}`;
    }
    for (let y = 20; y < room.value.h; y += 20) {
        if (y % 100 === 0) major += `M0 ${y}H${room.value.w}`;
        else minor += `M0 ${y}H${room.value.w}`;
    }

    return { minor, major };
});

// A label that fits inside its shape: a whiteboard is a foot deep, a stage forty feet wide.
function fitFont(item, size) {
    const turned = Math.abs(Math.sin(((item.rot || 0) * Math.PI) / 180)) > 0.7;
    const across = turned ? size.h : size.w;
    const deep = turned ? size.w : size.h;
    const chars = Math.max(1, Array.from(itemName(item)).length);

    return Math.max(8, Math.min(item.kind === 'bar' ? 15 : 22, deep * 0.7, (across * 0.9) / (chars * 0.6)));
}

const transform = (item) => `translate(${item.x} ${item.y}) rotate(${item.rot || 0})`;
const upright = (item) => `rotate(${-(item.rot || 0)})`;
</script>

<template>
    <svg xmlns="http://www.w3.org/2000/svg" :viewBox="viewBox" :font-family="FONT" preserveAspectRatio="xMidYMid meet">
        <rect :x="-20000" :y="-20000" width="40000" height="40000" :fill="palette.outside" />
        <rect x="0" y="0" :width="room.w" :height="room.h" :fill="palette.room" />
        <path v-if="grid" :d="gridLines.minor" :stroke="palette.gridMinor" stroke-width="1" fill="none" />
        <path v-if="grid" :d="gridLines.major" :stroke="palette.gridMajor" stroke-width="1.5" fill="none" />
        <rect x="0" y="0" :width="room.w" :height="room.h" fill="none" :stroke="palette.wall" stroke-width="6" />

        <g v-for="{ item, size, seats, taken } in items" :key="item.id" :transform="transform(item)" :data-item="item.id" class="scm-item">
            <!-- What the item is -->
            <circle v-if="item.kind === 'round'" :r="size.w / 2" :fill="palette.table" :stroke="palette.tableStroke" stroke-width="2" />
            <rect v-else-if="item.kind === 'rect'" :x="-size.w / 2" :y="-size.h / 2" :width="size.w" :height="size.h" rx="4" :fill="palette.table" :stroke="palette.tableStroke" stroke-width="2" />
            <rect v-else-if="item.kind === 'rows'" :x="-size.w / 2 - 8" :y="-size.h / 2 - 8" :width="size.w + 16" :height="size.h + 16" rx="10" :fill="palette.block" />
            <template v-else-if="item.kind === 'stage'">
                <rect :x="-size.w / 2" :y="-size.h / 2" :width="size.w" :height="size.h" rx="6" :fill="palette.stage" :stroke="palette.stageStroke" stroke-width="2" />
            </template>
            <template v-else-if="item.kind === 'dance'">
                <rect :x="-size.w / 2" :y="-size.h / 2" :width="size.w" :height="size.h" rx="4" :fill="palette.dance" :stroke="palette.danceStroke" stroke-width="2" />
                <rect :x="-size.w / 2 + 10" :y="-size.h / 2 + 10" :width="Math.max(0, size.w - 20)" :height="Math.max(0, size.h - 20)" rx="2" fill="none" :stroke="palette.danceStroke" stroke-width="1" stroke-dasharray="6 6" />
            </template>
            <rect v-else-if="item.kind === 'bar'" :x="-size.w / 2" :y="-size.h / 2" :width="size.w" :height="size.h" rx="8" :fill="palette.bar" :stroke="palette.barStroke" stroke-width="2" />
            <template v-else-if="item.kind === 'door'">
                <rect x="-30" y="-30" width="60" height="60" fill="transparent" />
                <line x1="-31" y1="30" x2="31" y2="30" :stroke="palette.room" stroke-width="8" />
                <line x1="-30" y1="30" x2="-30" y2="-30" :stroke="palette.door" stroke-width="3" />
                <path d="M-30 -30 A60 60 0 0 1 30 30" fill="none" :stroke="palette.door" stroke-width="1.5" stroke-dasharray="4 4" />
            </template>

            <!-- The selection outline -->
            <rect v-if="item.id === selectedId"
                :x="-size.w / 2 - (item.kind === 'round' || item.kind === 'rect' ? 36 : 14)"
                :y="-size.h / 2 - (item.kind === 'round' || item.kind === 'rect' ? 36 : 14)"
                :width="size.w + (item.kind === 'round' || item.kind === 'rect' ? 72 : 28)"
                :height="size.h + (item.kind === 'round' || item.kind === 'rect' ? 72 : 28)"
                rx="12" fill="none" :stroke="palette.select" stroke-width="3" stroke-dasharray="10 6" />

            <!-- Chairs -->
            <g v-for="s in seats" :key="s.n" :data-seat="`${item.id}:${s.n}`" class="scm-seat">
                <title>{{ seated[`${item.id}:${s.n}`] ? `${seated[`${item.id}:${s.n}`].name}, ${itemName(item)}, seat ${s.label}` : `${itemName(item)}, seat ${s.label}, free` }}</title>
                <circle :cx="s.x" :cy="s.y" :r="CHAIR"
                    :fill="seated[`${item.id}:${s.n}`] ? palette.taken : palette.seat"
                    :stroke="dropKey === `${item.id}:${s.n}` ? palette.drop : (picking && !seated[`${item.id}:${s.n}`] ? palette.free : (seated[`${item.id}:${s.n}`] ? palette.taken : palette.seatStroke))"
                    :stroke-width="dropKey === `${item.id}:${s.n}` ? 5 : (picking && !seated[`${item.id}:${s.n}`] ? 3 : 2)" />
                <circle v-if="marked.has(`${item.id}:${s.n}`)" :cx="s.x" :cy="s.y" :r="CHAIR + 6" fill="none" :stroke="palette.mark" stroke-width="4" />
                <text v-if="seated[`${item.id}:${s.n}`]" :x="s.x" :y="s.y" dy="0.35em" text-anchor="middle" font-size="10" font-weight="700" :fill="palette.takenText"
                    :transform="`rotate(${-(item.rot || 0)} ${s.x} ${s.y})`">{{ initials(seated[`${item.id}:${s.n}`].name) }}</text>
            </g>

            <!-- Row letters, at the start of each row of a block -->
            <template v-if="item.kind === 'rows'">
                <text v-for="r in item.rows" :key="'r' + r" :x="-size.w / 2 - 14" :y="-size.h / 2 + 17 + (r - 1) * 56" dy="0.35em" text-anchor="middle" font-size="12" font-weight="700" :fill="palette.inkSoft">{{ rowLetter(r - 1) }}</text>
                <text :x="0" :y="-size.h / 2 - 16" text-anchor="middle" font-size="18" font-weight="700" :fill="palette.ink">{{ itemName(item) }} <tspan font-weight="400" :fill="palette.inkSoft">{{ taken }}/{{ seats.length }}</tspan></text>
            </template>

            <!-- The item's name, upright -->
            <g v-if="item.kind === 'round' || item.kind === 'rect'" :transform="upright(item)">
                <text x="0" :y="seats.length ? -3 : 0" :dy="seats.length ? 0 : '0.35em'" text-anchor="middle" :font-size="item.kind === 'round' && size.w < 90 ? 12 : 15" font-weight="700" :fill="palette.ink">{{ itemName(item) }}</text>
                <text v-if="seats.length" x="0" y="15" text-anchor="middle" font-size="12" :fill="palette.inkSoft">{{ taken }}/{{ seats.length }}</text>
            </g>
            <text v-else-if="item.kind === 'stage' || item.kind === 'dance' || item.kind === 'bar'" :transform="upright(item)" x="0" y="0" dy="0.35em" text-anchor="middle" :font-size="fitFont(item, size)" font-weight="700" :fill="palette.ink">{{ itemName(item) }}</text>
            <text v-else-if="item.kind === 'door' && itemName(item) !== 'Door'" :transform="upright(item)" x="0" y="-36" text-anchor="middle" font-size="14" font-weight="600" :fill="palette.inkSoft">{{ itemName(item) }}</text>
            <template v-else-if="item.kind === 'label'">
                <rect :x="-size.w / 2" :y="-size.h / 2" :width="size.w" :height="size.h" fill="transparent" />
                <text x="0" y="0" dy="0.35em" text-anchor="middle" font-size="22" font-weight="700" :fill="palette.ink">{{ itemName(item) }}</text>
            </template>
        </g>

        <g v-if="showNames" pointer-events="none">
            <text v-for="n in outsideNames" :key="n.key" :x="n.x" :y="n.y" :dy="n.dy" :text-anchor="n.anchor" :transform="n.rotate ? `rotate(${n.rotate} ${n.x} ${n.y})` : null" font-size="10.5" :fill="palette.ink"
                :stroke="palette.room" stroke-width="3" paint-order="stroke" stroke-linejoin="round">{{ n.text }}</text>
        </g>
    </svg>
</template>
