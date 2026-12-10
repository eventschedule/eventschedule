<script setup>
/**
 * The agenda as it will print, in one of three layouts. Drawn twice by AgendaMaker: once beside
 * the editor (following the page's light or dark mode) and once, as `paper`, in a copy teleported
 * to <body> that only the print stylesheet shows. The paper copy carries no dark: class, so a
 * visitor in dark mode still prints black on white.
 *
 * Everything the visitor typed reaches the page as interpolated text inside <bdi>, never as HTML.
 */
import { computed } from 'vue';
import { dayDate, formatDate, formatLength, formatTime, hasContent } from '../agenda-maker/agenda.js';

const props = defineProps({
    state: { type: Object, required: true },
    groups: { type: Array, required: true },
    locale: { type: String, default: 'en' },
    paper: { type: Boolean, default: false },
});

// A light class, and its dark twin only on screen.
const c = (light, dark) => (props.paper ? light : `${light} ${dark}`);

const visibleGroups = computed(() => props.groups
    .map((g) => ({ ...g, rows: g.rows.filter(hasContent) }))
    .filter((g) => g.rows.length));

const multiDay = computed(() => props.state.days > 1);
const isEmpty = computed(() => visibleGroups.value.length === 0 && !props.state.name.trim());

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

function dayLabel(day) {
    return `Day ${day}`;
}

function dayDateLabel(day) {
    return formatDate(dayDate(props.state.date, day), props.locale, false);
}

function time(minutes) {
    return formatTime(minutes, props.state.clock);
}

function range(row) {
    if (row.startMin === null) {
        return '';
    }

    return row.endMin !== null ? `${time(row.startMin)} to ${time(row.endMin)}` : time(row.startMin);
}

const layoutName = computed(() => ({
    agenda: 'Agenda',
    itinerary: 'Itinerary',
    runofshow: 'Run of show',
}[props.state.layout] || 'Agenda'));
</script>

<template>
    <article :class="['am-paper text-start', paper ? 'text-gray-900' : 'text-gray-900 dark:text-gray-100']">
        <p v-if="isEmpty" :class="c('py-10 text-center text-sm text-gray-500', 'dark:text-gray-400')">
            Add an item on the left and it appears here.
        </p>

        <template v-else>
            <header :class="c('border-b border-gray-200 pb-4', 'dark:border-white/10')">
                <p :class="c('text-xs font-semibold uppercase tracking-wider text-gray-500', 'dark:text-gray-400')">{{ layoutName }}</p>
                <h3 v-if="state.name.trim()" class="mt-1 text-2xl font-bold leading-tight"><bdi>{{ state.name }}</bdi></h3>
                <p v-if="dateLine" :class="c('mt-1 text-sm text-gray-600', 'dark:text-gray-300')">{{ dateLine }}</p>
            </header>

            <!-- Agenda: times on the start side, the session and who runs it beside them. -->
            <template v-if="state.layout === 'agenda'">
                <section v-for="group in visibleGroups" :key="'a' + group.day" class="mt-5">
                    <h4 v-if="multiDay" :class="c('mb-2 text-sm font-bold uppercase tracking-wide text-gray-700', 'dark:text-gray-200')">
                        {{ dayLabel(group.day) }}<span v-if="dayDateLabel(group.day)">: {{ dayDateLabel(group.day) }}</span>
                    </h4>
                    <ol :class="c('divide-y divide-gray-100', 'dark:divide-white/10')">
                        <li v-for="row in group.rows" :key="row.id" class="am-break grid grid-cols-[5.5rem_minmax(0,1fr)] gap-3 py-3 sm:grid-cols-[6.5rem_minmax(0,1fr)]">
                            <p class="text-sm tabular-nums">
                                <span dir="ltr" :class="c('block font-semibold text-gray-800', 'dark:text-gray-200')">{{ time(row.startMin) }}</span>
                                <span v-if="row.endMin !== null" :class="c('block text-xs text-gray-500', 'dark:text-gray-400')">to <span dir="ltr">{{ time(row.endMin) }}</span></span>
                            </p>
                            <div class="min-w-0">
                                <p class="break-words font-semibold"><bdi>{{ row.title || 'Untitled' }}</bdi></p>
                                <p v-if="row.who || row.where" :class="c('mt-0.5 break-words text-sm text-gray-600', 'dark:text-gray-300')">
                                    <bdi v-if="row.who">{{ row.who }}</bdi><span v-if="row.who && row.where">, </span><bdi v-if="row.where">{{ row.where }}</bdi>
                                </p>
                                <p v-if="row.note" :class="c('mt-1 whitespace-pre-line break-words text-sm text-gray-500', 'dark:text-gray-400')"><bdi>{{ row.note }}</bdi></p>
                            </div>
                        </li>
                    </ol>
                </section>
            </template>

            <!-- Itinerary: a heading for every day, and where each thing happens. -->
            <template v-else-if="state.layout === 'itinerary'">
                <section v-for="group in visibleGroups" :key="'i' + group.day" class="mt-6">
                    <h4 :class="c('am-break-after mb-3 flex flex-wrap items-baseline gap-x-2 rounded-lg bg-gray-100 px-3 py-2 text-sm font-bold', 'dark:bg-white/[0.07]')">
                        <span>{{ dayLabel(group.day) }}</span>
                        <span v-if="dayDateLabel(group.day)" :class="c('font-medium text-gray-600', 'dark:text-gray-300')">{{ dayDateLabel(group.day) }}</span>
                    </h4>
                    <ol :class="c('ms-2 border-s-2 border-gray-200 ps-5', 'dark:border-white/15')">
                        <li v-for="row in group.rows" :key="row.id" class="am-break relative pb-4 last:pb-0">
                            <span :class="c('absolute -start-[1.625rem] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-white bg-gray-400', 'dark:border-[#16161d] dark:bg-gray-500')" aria-hidden="true"></span>
                            <p v-if="row.startMin !== null" :class="c('text-sm font-semibold tabular-nums text-gray-700', 'dark:text-gray-300')"><span dir="ltr">{{ range(row) }}</span></p>
                            <p class="break-words font-semibold"><bdi>{{ row.title || 'Untitled' }}</bdi></p>
                            <p v-if="row.where" :class="c('mt-0.5 flex items-start gap-1.5 break-words text-sm text-gray-700', 'dark:text-gray-200')">
                                <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" /></svg>
                                <span class="sr-only">Where: </span><bdi>{{ row.where }}</bdi>
                            </p>
                            <p v-if="row.who" :class="c('mt-0.5 break-words text-sm text-gray-600', 'dark:text-gray-300')"><bdi>{{ row.who }}</bdi></p>
                            <p v-if="row.note" :class="c('mt-1 whitespace-pre-line break-words text-sm text-gray-500', 'dark:text-gray-400')"><bdi>{{ row.note }}</bdi></p>
                        </li>
                    </ol>
                </section>
            </template>

            <!-- Run of show: a numbered running order for the people running it. -->
            <template v-else>
                <section v-for="group in visibleGroups" :key="'r' + group.day" class="mt-5">
                    <h4 v-if="multiDay" :class="c('mb-2 text-sm font-bold uppercase tracking-wide text-gray-700', 'dark:text-gray-200')">
                        {{ dayLabel(group.day) }}<span v-if="dayDateLabel(group.day)">: {{ dayDateLabel(group.day) }}</span>
                    </h4>
                    <div :class="paper ? '' : 'overflow-x-auto'">
                        <table class="w-full table-fixed border-collapse text-sm" :class="paper ? '' : 'min-w-[36rem]'">
                            <colgroup>
                                <col class="w-8">
                                <col class="w-24">
                                <col class="w-20">
                                <col>
                                <col class="w-[22%]">
                                <col class="w-[24%]">
                            </colgroup>
                            <thead>
                                <tr :class="c('border-b-2 border-gray-300 text-xs uppercase tracking-wide text-gray-500', 'dark:border-white/20 dark:text-gray-400')">
                                    <th scope="col" class="w-8 py-2 pe-2 text-start font-semibold">#</th>
                                    <th scope="col" class="py-2 pe-3 text-start font-semibold">Time</th>
                                    <th scope="col" class="py-2 pe-3 text-start font-semibold">Length</th>
                                    <th scope="col" class="py-2 pe-3 text-start font-semibold">Item</th>
                                    <th scope="col" class="py-2 pe-3 text-start font-semibold">Who and where</th>
                                    <th scope="col" class="py-2 text-start font-semibold">Cues and notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, index) in group.rows" :key="row.id" :class="c('am-break border-b border-gray-200 align-top', 'dark:border-white/10')">
                                    <td :class="c('py-2 pe-2 tabular-nums text-gray-500', 'dark:text-gray-400')">{{ index + 1 }}</td>
                                    <td class="whitespace-nowrap py-2 pe-3 font-semibold tabular-nums"><span dir="ltr">{{ time(row.startMin) }}</span></td>
                                    <td class="whitespace-nowrap py-2 pe-3 tabular-nums">{{ formatLength(row.length) }}</td>
                                    <td class="break-words py-2 pe-3 font-semibold"><bdi>{{ row.title || 'Untitled' }}</bdi></td>
                                    <td :class="c('break-words py-2 pe-3 text-gray-700', 'dark:text-gray-300')">
                                        <bdi v-if="row.who">{{ row.who }}</bdi><br v-if="row.who && row.where"><bdi v-if="row.where">{{ row.where }}</bdi>
                                    </td>
                                    <td :class="c('whitespace-pre-line break-words py-2 text-gray-700', 'dark:text-gray-300')"><bdi>{{ row.note }}</bdi></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </template>
    </article>
</template>
