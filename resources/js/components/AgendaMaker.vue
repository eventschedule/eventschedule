<script setup>
/**
 * The free event agenda maker on /event-agenda-maker.
 *
 * Client-side only until the visitor presses Publish as a live event (AgendaPublish.vue), which is
 * the one request the tool makes; the work is kept in this browser's localStorage so a refresh
 * does not lose it. The arithmetic and the text and calendar outputs are in
 * resources/js/agenda-maker/agenda.js; the preview, drawn here and again in the copy that
 * prints, is AgendaPreview.vue.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import flatpickr from 'flatpickr';
import AgendaPreview from './AgendaPreview.vue';
import PaperSheet from '../agenda-maker/PaperSheet.vue';
import StylePanel from '../agenda-maker/StylePanel.vue';
import { useLook } from '../agenda-maker/look.js';
import { paperSize } from '../agenda-maker/styles.js';
import { trackNames } from '../agenda-maker/tracks.js';
import AgendaPublish from './AgendaPublish.vue';
import {
    MAX_DAYS, MAX_ROWS, STORAGE_KEY, blankRow, cleanState, emptyState, fileName,
    formatTime, resolve, sampleState, toIcs, toPlainText,
} from '../agenda-maker/agenda.js';

const locale = document.documentElement.lang || 'en';

function load() {
    try {
        const saved = cleanState(JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null'));
        if (saved) {
            return saved;
        }
    } catch (e) {
        // Private mode or a broken entry: start from the example.
    }

    return sampleState();
}

const state = reactive(load());
// The style, colour, paper and pictures: kept beside the agenda, see agenda-maker/look.js.
const { look, pictures, setPicture } = useLook();
const sheetWidth = computed(() => paperSize(look).width);
const trackList = computed(() => trackNames(state.rows));
const showTrack = computed(() => state.layout === 'grid' || state.rows.some((r) => (r.track || '').trim()));
const groups = computed(() => resolve(state));
const resolvedById = computed(() => {
    const map = {};
    groups.value.forEach((g) => g.rows.forEach((r) => { map[r.id] = r; }));

    return map;
});
const editorGroups = computed(() => Array.from({ length: state.days }, (_, i) => ({
    day: i + 1,
    rows: state.rows.filter((r) => r.day === i + 1),
})));
const dayOptions = computed(() => Array.from({ length: state.days }, (_, i) => i + 1));
const status = ref('');
const dateInput = ref(null);
let picker = null;
let saveTimer = null;
let statusTimer = null;

const layouts = [
    { value: 'agenda', label: 'Agenda', hint: 'For guests: times, sessions and who is speaking.' },
    { value: 'itinerary', label: 'Itinerary', hint: 'Day by day, with places: trips, retreats, weddings.' },
    { value: 'runofshow', label: 'Run of show', hint: 'For the crew: a numbered running order with cues.' },
    { value: 'grid', label: 'Conference grid', hint: 'Parallel sessions: a column for each track or room.' },
];

const noteLabel = computed(() => (state.layout === 'runofshow' ? 'Cue or note' : 'Note'));

watch(state, () => {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        } catch (e) {
            // Storage full or turned off: the tool still works, it just will not survive a refresh.
        }
    }, 250);
}, { deep: true });

watch(() => state.days, (days) => {
    state.rows.forEach((r) => {
        if (r.day > days) {
            r.day = days;
        }
    });
});

function say(message) {
    status.value = '';
    clearTimeout(statusTimer);
    // A fresh write each time, so a screen reader announces the same message twice in a row.
    nextTick(() => {
        status.value = message;
        statusTimer = setTimeout(() => { status.value = ''; }, 6000);
    });
}

function focusById(id) {
    nextTick(() => document.getElementById(id)?.focus());
}

function addRow(day) {
    if (state.rows.length >= MAX_ROWS) {
        say(`An agenda can hold up to ${MAX_ROWS} items.`);

        return;
    }
    const row = blankRow(day);
    // At the end of that day's items, which keeps each day's items together in the list.
    let at = state.rows.length;
    for (let i = state.rows.length - 1; i >= 0; i--) {
        if (state.rows[i].day <= day) {
            at = i + 1;
            break;
        }
        at = i;
    }
    state.rows.splice(at, 0, row);
    focusById(`am-title-${row.id}`);
}

function removeRow(row) {
    const sameDay = state.rows.filter((r) => r.day === row.day);
    const position = sameDay.indexOf(row);
    state.rows.splice(state.rows.indexOf(row), 1);
    if (!state.rows.length) {
        state.rows.push(blankRow(1));
    }
    const next = sameDay[position + 1] || sameDay[position - 1];
    say(`Removed ${row.title.trim() ? `"${row.title.trim()}"` : 'the item'}.`);
    if (next && state.rows.includes(next)) {
        focusById(`am-title-${next.id}`);
    } else {
        focusById(`am-add-${Math.min(row.day, state.days)}`);
    }
}

function move(row, step) {
    const sameDay = state.rows.filter((r) => r.day === row.day);
    const other = sameDay[sameDay.indexOf(row) + step];
    if (!other) {
        return;
    }
    const a = state.rows.indexOf(row);
    const b = state.rows.indexOf(other);
    state.rows.splice(a, 1, other);
    state.rows.splice(b, 1, row);
    const edge = sameDay.indexOf(row) + step === (step < 0 ? 0 : sameDay.length - 1);
    // Keep the keyboard where it was, or on the other arrow once this one has nothing to do.
    focusById(edge ? `am-${step < 0 ? 'down' : 'up'}-${row.id}` : `am-${step < 0 ? 'up' : 'down'}-${row.id}`);
}

function itemLabel(row) {
    return row.title.trim() ? `"${row.title.trim()}"` : 'this item';
}

function whenText(row) {
    const r = resolvedById.value[row.id];
    if (!r || r.startMin === null) {
        return row.duration ? 'Add a start time to the first item' : '';
    }
    const start = formatTime(r.startMin, state.clock);
    const text = r.endMin !== null ? `${start} to ${formatTime(r.endMin, state.clock)}` : `Starts ${start}`;

    return r.startAuto ? `${text}, after the item above` : text;
}

function clearAll() {
    if (!window.confirm('Clear this agenda and start a new one? This cannot be undone.')) {
        return;
    }
    Object.assign(state, emptyState(state));
    picker?.clear();
    say('Cleared. Start with the event name.');
    focusById('am-name');
}

function loadExample() {
    Object.assign(state, sampleState());
    picker?.clear();
    say('The example agenda is back.');
}

async function copyText() {
    const text = toPlainText(state, locale);
    let done = false;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            done = true;
        }
    } catch (e) {
        done = false;
    }
    if (!done) {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try {
            done = document.execCommand('copy');
        } catch (e) {
            done = false;
        }
        area.remove();
    }
    say(done ? 'Copied as text. Paste it into a message, an email or a notes app.' : 'Your browser did not allow copying. Select the preview and copy it instead.');
}

function download(text, name, type) {
    const url = URL.createObjectURL(new Blob([text], { type }));
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function downloadIcs() {
    if (!state.date) {
        say('Pick the date first, so the calendar knows which day each item is on.');
        focusById('am-date');

        return;
    }
    const { text, count } = toIcs(state);
    if (!count) {
        say('Give at least one item a start time, then download again.');

        return;
    }
    download(text, fileName(state.name, 'ics'), 'text/calendar;charset=utf-8');
    say(`Downloaded a calendar file with ${count} ${count === 1 ? 'item' : 'items'}. Open it to add them to your calendar.`);
}

function printAgenda() {
    window.print();
}

onMounted(() => {
    if (!dateInput.value) {
        return;
    }
    picker = flatpickr(dateInput.value, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'M j, Y',
        defaultDate: state.date || null,
        disableMobile: true,
        onReady: (selected, str, instance) => {
            // The label names the box people type in, which is flatpickr's alt input.
            instance.input.removeAttribute('id');
            instance.altInput.id = 'am-date';
            instance.altInput.setAttribute('aria-describedby', 'am-date-hint');
        },
        onChange: (selected, str) => {
            state.date = str;
        },
    });
});

onBeforeUnmount(() => {
    picker?.destroy();
});

const field = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500 dark:[color-scheme:dark]';
const label = 'mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300';
const iconButton = 'inline-flex h-11 w-11 items-center justify-center rounded-lg border border-gray-200 text-gray-600 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-gray-200 disabled:hover:text-gray-600 dark:border-white/15 dark:text-gray-300 dark:hover:text-white';
const toolButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
</script>

<template>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-start">
        <!-- The styles, and what can be changed about them -->
        <StylePanel class="order-1 lg:order-none lg:col-span-2" :state="state" :groups="groups" :look="look" :pictures="pictures" :set-picture="setPicture" :locale="locale" @say="say" />

        <!-- The editor -->
        <section aria-labelledby="am-edit-title" class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="am-edit-title" class="text-xl font-bold text-gray-900 dark:text-white">Your event</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Saved in this browser only
                    <a href="#am-preview" class="ms-2 font-semibold text-[#2f5fd0] underline-offset-4 hover:underline dark:text-[#7aa2ff] lg:hidden">See the preview</a>
                </p>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_9rem]">
                <div class="sm:col-span-2">
                    <label for="am-name" :class="label">Event name</label>
                    <input id="am-name" v-model="state.name" type="text" maxlength="200" dir="auto" autocomplete="off" placeholder="Spring members' meeting" :class="field">
                </div>
                <div>
                    <label for="am-date" :class="label">First day</label>
                    <input ref="dateInput" id="am-date" type="text" placeholder="Pick a date" :class="field">
                    <p id="am-date-hint" class="mt-1 text-xs text-gray-500 dark:text-gray-400">Optional. Needed for the calendar file.</p>
                </div>
                <div>
                    <label for="am-days" :class="label">Days</label>
                    <select id="am-days" v-model.number="state.days" :class="field">
                        <option v-for="n in MAX_DAYS" :key="n" :value="n">{{ n === 1 ? '1 day' : `${n} days` }}</option>
                    </select>
                </div>
            </div>

            <fieldset class="mt-5">
                <legend :class="label">Layout</legend>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <label v-for="option in layouts" :key="option.value"
                        :class="['flex cursor-pointer flex-col rounded-xl border p-3 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', state.layout === option.value ? 'border-[#4E81FA] bg-blue-50 dark:border-[#4E81FA] dark:bg-blue-500/10' : 'border-gray-200 hover:border-gray-300 dark:border-white/10 dark:hover:border-white/25']">
                        <span class="flex items-center gap-2">
                            <input v-model="state.layout" type="radio" name="am-layout" :value="option.value" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]">
                            <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ option.label }}</span>
                        </span>
                        <span class="mt-1 text-xs leading-snug text-gray-600 dark:text-gray-400">{{ option.hint }}</span>
                    </label>
                </div>
            </fieldset>

            <fieldset class="mt-4">
                <legend :class="label">Clock</legend>
                <div class="flex flex-wrap gap-4">
                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                        <input v-model="state.clock" type="radio" name="am-clock" value="12" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> 12-hour (2:30 PM)
                    </label>
                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                        <input v-model="state.clock" type="radio" name="am-clock" value="24" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> 24-hour (14:30)
                    </label>
                </div>
            </fieldset>

            <h2 class="mt-6 text-xl font-bold text-gray-900 dark:text-white">Items</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Give the first item a start time and every item a length. An item with no start time begins when the one above it ends.</p>
            <p v-if="state.layout === 'grid'" class="mt-1 text-sm text-gray-600 dark:text-gray-400">For sessions that run side by side, give each one a track or room and the same start time. An item with no track runs across all of them.</p>
            <datalist id="am-tracks"><option v-for="t in trackList" :key="t" :value="t"></option></datalist>

            <div v-for="group in editorGroups" :key="'d' + group.day" class="mt-4">
                <h3 v-if="state.days > 1" class="mb-2 text-sm font-bold uppercase tracking-wide text-gray-700 dark:text-gray-300">Day {{ group.day }}</h3>
                <ol class="space-y-3">
                    <li v-for="(row, index) in group.rows" :key="row.id" class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <p class="min-w-0 text-sm">
                                <span class="font-semibold text-gray-900 dark:text-white">Item {{ index + 1 }}</span>
                                <span v-if="whenText(row)" class="ms-2 text-gray-600 dark:text-gray-400"><span dir="ltr">{{ whenText(row) }}</span></span>
                            </p>
                            <div class="flex shrink-0 gap-1.5">
                                <button :id="`am-up-${row.id}`" type="button" :class="iconButton" :disabled="index === 0" :aria-label="`Move ${itemLabel(row)} up`" @click="move(row, -1)">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7" /></svg>
                                </button>
                                <button :id="`am-down-${row.id}`" type="button" :class="iconButton" :disabled="index === group.rows.length - 1" :aria-label="`Move ${itemLabel(row)} down`" @click="move(row, 1)">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                                </button>
                                <button type="button" :class="iconButton" :aria-label="`Delete ${itemLabel(row)}`" @click="removeRow(row)">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" /></svg>
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
                            <div class="col-span-2 sm:col-span-6">
                                <label :for="`am-title-${row.id}`" :class="label">What happens</label>
                                <input :id="`am-title-${row.id}`" v-model="row.title" type="text" maxlength="200" dir="auto" autocomplete="off" placeholder="Opening talk" :class="field">
                            </div>
                            <div :class="state.days > 1 ? 'sm:col-span-2' : 'sm:col-span-3'">
                                <label :for="`am-start-${row.id}`" :class="label">Start</label>
                                <input :id="`am-start-${row.id}`" v-model="row.start" type="time" step="300" :class="field">
                            </div>
                            <div :class="state.days > 1 ? 'sm:col-span-2' : 'sm:col-span-3'">
                                <label :for="`am-length-${row.id}`" :class="label">Length (minutes)</label>
                                <input :id="`am-length-${row.id}`" v-model="row.duration" type="number" min="0" max="1440" step="5" inputmode="numeric" :class="field">
                            </div>
                            <div v-if="state.days > 1" class="col-span-2 sm:col-span-2">
                                <label :for="`am-day-${row.id}`" :class="label">Day</label>
                                <select :id="`am-day-${row.id}`" v-model.number="row.day" :class="field">
                                    <option v-for="d in dayOptions" :key="d" :value="d">Day {{ d }}</option>
                                </select>
                            </div>
                            <div v-if="showTrack" class="col-span-2 sm:col-span-2">
                                <label :for="`am-track-${row.id}`" :class="label">Track or room <span class="font-normal text-gray-500 dark:text-gray-400">(optional)</span></label>
                                <input :id="`am-track-${row.id}`" v-model="row.track" type="text" maxlength="100" dir="auto" autocomplete="off" placeholder="Main stage" list="am-tracks" :class="field">
                            </div>
                            <div :class="['col-span-2', showTrack ? 'sm:col-span-2' : 'sm:col-span-3']">
                                <label :for="`am-who-${row.id}`" :class="label">Speaker or host <span class="font-normal text-gray-500 dark:text-gray-400">(optional)</span></label>
                                <input :id="`am-who-${row.id}`" v-model="row.who" type="text" maxlength="200" dir="auto" autocomplete="off" :class="field">
                            </div>
                            <div :class="['col-span-2', showTrack ? 'sm:col-span-2' : 'sm:col-span-3']">
                                <label :for="`am-where-${row.id}`" :class="label">Location <span class="font-normal text-gray-500 dark:text-gray-400">(optional)</span></label>
                                <input :id="`am-where-${row.id}`" v-model="row.where" type="text" maxlength="200" dir="auto" autocomplete="off" :class="field">
                            </div>
                            <div class="col-span-2 sm:col-span-6">
                                <label :for="`am-note-${row.id}`" :class="label">{{ noteLabel }} <span class="font-normal text-gray-500 dark:text-gray-400">(optional)</span></label>
                                <textarea :id="`am-note-${row.id}`" v-model="row.note" rows="2" maxlength="1000" dir="auto" :class="field"></textarea>
                            </div>
                        </div>
                    </li>
                </ol>
                <button :id="`am-add-${group.day}`" type="button" :class="[toolButton, 'mt-3 w-full border-dashed']" @click="addRow(group.day)">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                    {{ state.days > 1 ? `Add an item to day ${group.day}` : 'Add an item' }}
                </button>
            </div>

            <div class="mt-5 flex flex-wrap gap-x-5 gap-y-2 border-t border-gray-200 pt-4 text-sm dark:border-white/10">
                <button type="button" class="min-h-[44px] font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white" @click="clearAll">Clear and start over</button>
                <button type="button" class="min-h-[44px] font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white" @click="loadExample">Show the example</button>
            </div>
        </section>

        <!-- The preview and what to do with it -->
        <section id="am-preview" aria-labelledby="am-preview-title" class="order-2 scroll-mt-24 lg:sticky lg:top-24 lg:order-none">
            <AgendaPublish :state="state" class="mb-4" />
            <div class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6">
                <h2 id="am-preview-title" class="text-xl font-bold text-gray-900 dark:text-white">Preview</h2>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" :class="toolButton" @click="printAgenda">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" /></svg>
                        Print or save as PDF
                    </button>
                    <button type="button" :class="toolButton" @click="copyText">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75" /></svg>
                        Copy as text
                    </button>
                    <button type="button" :class="toolButton" @click="downloadIcs">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z" /></svg>
                        Add to calendar (.ics)
                    </button>
                </div>
                <p role="status" aria-live="polite" class="mt-3 min-h-[1.25rem] text-sm font-medium text-emerald-700 dark:text-emerald-400">{{ status }}</p>

                <div class="mt-2 rounded-2xl bg-gray-100 p-3 dark:bg-black/40 sm:p-4">
                    <PaperSheet :width="sheetWidth">
                        <AgendaPreview :state="state" :groups="groups" :look="look" :locale="locale" :logo="pictures.logo" :banner="pictures.banner" :width="sheetWidth" :min-height="paperSize(look).height" />
                    </PaperSheet>
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Nothing you type here is sent to us unless you press Publish as a live event: it stays in this browser, so you can close the tab and come back to it.</p>
            </div>
        </section>

        <Teleport to="body">
            <div id="am-print-root" aria-hidden="true">
                <AgendaPreview :state="state" :groups="groups" :look="look" :locale="locale" :logo="pictures.logo" :banner="pictures.banner" mode="print" />
            </div>
        </Teleport>
    </div>
</template>
