<script setup>
/**
 * The agenda as a sheet of paper, in one of four layouts and one of the styles in
 * resources/js/agenda-maker/styles.js (the look itself is themes.css, keyed by `amx-t-<style>`).
 *
 * Drawn in four places from the same markup, so what prints is what the preview shows:
 *   - `screen`, beside the editor, scaled down to fit (AgendaMaker wraps it in a sheet);
 *   - `print`, the copy teleported to <body> that only the print stylesheet shows;
 *   - `thumb`, the style gallery, with the first few items only;
 *   - `export`, laid out off screen at a picture's size and drawn into a PNG
 *     (resources/js/agenda-maker/export-image.js), which is why every rule the paper needs lives
 *     in themes.css and none in Tailwind: the picture carries that stylesheet and nothing else.
 *
 * The paper is always light (it is what prints), whatever the page's dark mode. Everything the
 * visitor typed reaches the page as interpolated text inside <bdi>, never as HTML.
 */
import { computed } from 'vue';
import { dayDate, formatDate, formatLength, formatTime, hasContent } from '../agenda-maker/agenda.js';
import { headerKind, lookVars, paperDirection } from '../agenda-maker/styles.js';
import { gridDay } from '../agenda-maker/tracks.js';

const props = defineProps({
    state: { type: Object, required: true },
    groups: { type: Array, required: true },
    look: { type: Object, required: true },
    locale: { type: String, default: 'en' },
    logo: { type: String, default: '' },
    banner: { type: String, default: '' },
    mode: { type: String, default: 'screen' },
    width: { type: Number, default: 0 },
    minHeight: { type: Number, default: 0 },
    maxItems: { type: Number, default: 0 },
    social: { type: Boolean, default: false },
    // Lays a wide sheet out as a column of this width in its middle (a long agenda as a square).
    column: { type: Number, default: 0 },
    // An online event: the zone its times are in ("Times in Pacific Daylight Time").
    zoneNote: { type: String, default: '' },
    // An online event seen from another zone: row id to that row's time where the viewer is.
    localTimes: { type: Object, default: null },
});

function local(row) {
    return props.localTimes && props.localTimes[row.id] ? props.localTimes[row.id] : '';
}

const show = computed(() => props.look.show);
const layout = computed(() => props.state.layout);
const head = computed(() => headerKind(props.look, Boolean(props.banner)));
const dir = computed(() => paperDirection(props.state));

const visibleGroups = computed(() => {
    let groups = props.groups
        .map((g) => ({ ...g, rows: g.rows.filter(hasContent) }))
        .filter((g) => g.rows.length);
    if (props.maxItems) {
        groups = groups.slice(0, 1).map((g) => ({ ...g, rows: g.rows.slice(0, props.maxItems) }));
    }

    return groups.map((g) => ({
        ...g,
        grid: layout.value === 'grid' ? gridDay(g.rows) : null,
    }));
});

const multiDay = computed(() => props.state.days > 1);
const isEmpty = computed(() => visibleGroups.value.length === 0 && !props.state.name.trim());

const rootClass = computed(() => [
    'amx',
    `amx-t-${props.look.style}`,
    `amx-l-${layout.value}`,
    `amx-m-${props.mode}`,
    `amx-h-${head.value}`,
    props.look.density === 'compact' ? 'amx-compact' : '',
    props.look.orientation === 'landscape' ? 'amx-landscape' : '',
    props.look.fonts !== 'style' ? 'amx-pair' : '',
    (props.column || props.width) && (props.column || props.width) < 700 ? 'amx-narrow' : '',
    props.logo ? 'amx-has-logo' : 'amx-no-logo',
    props.look.style === 'festival' ? 'amx-multi' : '',
    props.social ? 'amx-social' : '',
]);

const rootStyle = computed(() => ({
    ...lookVars(props.look),
    width: props.width ? `${props.width}px` : null,
    minHeight: props.minHeight ? `${props.minHeight}px` : null,
    '--am-pad-x': props.column && props.width > props.column ? `${(props.width - props.column) / 2 + 36}px` : null,
}));

const dateLine = computed(() => {
    const first = formatDate(dayDate(props.state.date, 1), props.locale);
    if (!first) {
        return props.state.days > 1 ? `${props.state.days} days` : '';
    }
    if (props.state.days > 1) {
        const last = formatDate(dayDate(props.state.date, props.state.days), props.locale);

        return `${first} to ${last}`;
    }

    return first;
});

const layoutName = computed(() => ({
    agenda: 'Agenda',
    itinerary: 'Itinerary',
    runofshow: 'Run of show',
    grid: 'Program',
}[layout.value] || 'Agenda'));

const showDayHeading = computed(() => multiDay.value || layout.value === 'itinerary');

function dayDateLabel(day) {
    return formatDate(dayDate(props.state.date, day), props.locale, false);
}

function time(minutes) {
    return formatTime(minutes, props.state.clock);
}

function pad(n) {
    return String(n).padStart(2, '0');
}

function hasMeta(row) {
    return (show.value.who && row.who.trim())
        || (show.value.where && row.where.trim())
        || (show.value.track && (row.track || '').trim() && layout.value !== 'grid');
}

function ownTime(row, slot) {
    if (row.startMin === null) {
        return '';
    }
    if (slot && slot.endMin !== null && row.endMin === slot.endMin) {
        return '';
    }
    if (row.endMin === null || !show.value.end) {
        return '';
    }

    return `${time(row.startMin)} to ${time(row.endMin)}`;
}

const rosColumns = computed(() => ({
    who: show.value.who || show.value.where || show.value.track,
    note: show.value.note,
}));
</script>

<template>
    <article :class="rootClass" :style="rootStyle" :dir="dir">
        <p v-if="isEmpty" class="amx-empty">Your agenda appears here as you type.</p>

        <template v-else>
            <header :class="['amx-head', `amx-head-${head}`]">
                <div v-if="head === 'image'" class="amx-banner"><img :src="banner" alt=""></div>
                <div class="amx-head-in">
                    <img v-if="logo" class="amx-logo" :src="logo" alt="Logo">
                    <div class="amx-head-text">
                        <p class="amx-kicker">{{ layoutName }}</p>
                        <h3 v-if="state.name.trim()" class="amx-title"><bdi>{{ state.name }}</bdi></h3>
                        <p v-if="dateLine" class="amx-date">{{ dateLine }}</p>
                        <p v-if="zoneNote" class="amx-date amx-zone">{{ zoneNote }}</p>
                    </div>
                </div>
                <div class="amx-rule" aria-hidden="true"><span></span></div>
            </header>

            <div class="amx-main">
                <section v-for="group in visibleGroups" :key="'d' + group.day" class="amx-day">
                    <h4 v-if="showDayHeading" class="amx-day-h">
                        <span class="amx-day-n">Day {{ group.day }}</span>
                        <span v-if="dayDateLabel(group.day)" class="amx-day-d">{{ dayDateLabel(group.day) }}</span>
                    </h4>

                    <!-- Run of show: a numbered running order for the crew. -->
                    <table v-if="layout === 'runofshow'" class="amx-ros">
                        <colgroup>
                            <col class="amx-col-num">
                            <col class="amx-col-time">
                            <col class="amx-col-len">
                            <col>
                            <col v-if="rosColumns.who" class="amx-col-who">
                            <col v-if="rosColumns.note" class="amx-col-note">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Time</th>
                                <th scope="col">Length</th>
                                <th scope="col">Item</th>
                                <th v-if="rosColumns.who" scope="col">Who and where</th>
                                <th v-if="rosColumns.note" scope="col">Cues and notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in group.rows" :key="row.id" :data-row="row.id" :class="`amx-c${index % 4}`">
                                <td class="amx-ros-num">{{ index + 1 }}</td>
                                <td class="amx-ros-time"><span class="amx-when-in" dir="ltr"><span class="amx-start">{{ time(row.startMin) }}</span><span v-if="show.end && row.endMin !== null" class="amx-end">to {{ time(row.endMin) }}</span><span v-if="local(row)" class="amx-local">{{ local(row) }} your time</span></span></td>
                                <td class="amx-ros-len">{{ formatLength(row.length) }}</td>
                                <td class="amx-ros-item"><p class="amx-name"><bdi>{{ row.title || 'Untitled' }}</bdi></p></td>
                                <td v-if="rosColumns.who" class="amx-ros-who">
                                    <p v-if="show.track && row.track" class="amx-track"><bdi>{{ row.track }}</bdi></p>
                                    <p v-if="show.who && row.who"><bdi>{{ row.who }}</bdi></p>
                                    <p v-if="show.where && row.where" class="amx-ros-where"><bdi>{{ row.where }}</bdi></p>
                                </td>
                                <td v-if="rosColumns.note" class="amx-ros-note"><bdi>{{ row.note }}</bdi></td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Conference grid: a column per track, shared sessions across them all. -->
                    <table v-else-if="group.grid && group.grid.slots" class="amx-gt">
                        <colgroup>
                            <col class="amx-col-gtime">
                            <col v-for="(track, i) in group.grid.tracks" :key="'c' + i">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col" class="amx-gt-time"><span class="amx-sr">Time</span></th>
                                <th v-for="(track, i) in group.grid.tracks" :key="'t' + i" scope="col" :class="['amx-gt-track', `amx-c${i % 4}`]"><bdi>{{ track }}</bdi></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="slot in group.grid.slots" :key="slot.key">
                                <th scope="row" class="amx-gt-time">
                                    <span class="amx-when-in" dir="ltr"><span class="amx-start">{{ time(slot.startMin) }}</span><span v-if="show.end && slot.endMin !== null" class="amx-end">to {{ time(slot.endMin) }}</span></span>
                                </th>
                                <td v-if="slot.plenary.length" :colspan="group.grid.tracks.length" class="amx-gt-all">
                                    <div v-for="row in slot.plenary" :key="row.id" :data-row="row.id" class="amx-sess">
                                        <p class="amx-name"><bdi>{{ row.title || 'Untitled' }}</bdi></p>
                                        <p v-if="ownTime(row, slot)" class="amx-sess-time"><bdi dir="ltr">{{ ownTime(row, slot) }}</bdi></p>
                                        <p v-if="local(row)" class="amx-sess-time amx-local"><bdi dir="ltr">{{ local(row) }} your time</bdi></p>
                                        <p v-if="hasMeta(row)" class="amx-meta">
                                            <span v-if="show.who && row.who" class="amx-who"><bdi>{{ row.who }}</bdi></span>
                                            <span v-if="show.where && row.where" class="amx-where"><bdi>{{ row.where }}</bdi></span>
                                        </p>
                                        <p v-if="show.note && row.note" class="amx-note"><bdi>{{ row.note }}</bdi></p>
                                    </div>
                                </td>
                                <template v-else>
                                    <td v-for="(cell, i) in slot.cells" :key="'s' + i" :class="[`amx-c${i % 4}`, cell.length ? '' : 'amx-gt-empty']">
                                        <div v-for="row in cell" :key="row.id" :data-row="row.id" class="amx-sess">
                                            <p class="amx-name"><bdi>{{ row.title || 'Untitled' }}</bdi></p>
                                            <p v-if="ownTime(row, slot)" class="amx-sess-time"><bdi dir="ltr">{{ ownTime(row, slot) }}</bdi></p>
                                        <p v-if="local(row)" class="amx-sess-time amx-local"><bdi dir="ltr">{{ local(row) }} your time</bdi></p>
                                            <p v-if="hasMeta(row)" class="amx-meta">
                                                <span v-if="show.who && row.who" class="amx-who"><bdi>{{ row.who }}</bdi></span>
                                                <span v-if="show.where && row.where" class="amx-where"><bdi>{{ row.where }}</bdi></span>
                                            </p>
                                            <p v-if="show.note && row.note" class="amx-note"><bdi>{{ row.note }}</bdi></p>
                                        </div>
                                    </td>
                                </template>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Agenda and itinerary (and a grid day with one track): a list. -->
                    <ol v-else class="amx-list">
                        <li v-for="(row, index) in group.rows" :key="row.id" :data-row="row.id" :class="['amx-item', `amx-c${index % 4}`]">
                            <span class="amx-num" aria-hidden="true">{{ pad(index + 1) }}</span>
                            <!-- Times are English and left to right, also on a right-to-left agenda. -->
                            <p class="amx-when"><span class="amx-when-in" dir="ltr"><span class="amx-start">{{ time(row.startMin) }}</span><span v-if="show.end && row.endMin !== null" class="amx-end">to {{ time(row.endMin) }}</span><span v-if="local(row)" class="amx-local">{{ local(row) }} your time</span></span></p>
                            <span class="amx-dot" aria-hidden="true"></span>
                            <div class="amx-what">
                                <p class="amx-name"><bdi>{{ row.title || 'Untitled' }}</bdi></p>
                                <p v-if="hasMeta(row)" class="amx-meta">
                                    <span v-if="show.track && row.track && layout !== 'grid'" class="amx-track"><bdi>{{ row.track }}</bdi></span>
                                    <span v-if="show.who && row.who" class="amx-who"><bdi>{{ row.who }}</bdi></span>
                                    <span v-if="show.where && row.where" class="amx-where">
                                        <svg class="amx-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" /></svg>
                                        <span class="amx-sr">Where: </span><bdi>{{ row.where }}</bdi>
                                    </span>
                                </p>
                                <p v-if="show.note && row.note" class="amx-note"><bdi>{{ row.note }}</bdi></p>
                            </div>
                        </li>
                    </ol>
                </section>
            </div>
        </template>
    </article>
</template>
