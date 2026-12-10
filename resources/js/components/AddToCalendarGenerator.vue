<script setup>
/**
 * The free add to calendar link and button generator on /add-to-calendar-generator.
 *
 * Client-side only: no request is made, and the work is kept in this browser's localStorage so a
 * refresh does not lose it. Every link, the .ics file and the button's code come from
 * resources/js/add-to-calendar/calendar-links.js; this file is the form and what is done with
 * what the module returns.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import flatpickr from 'flatpickr';
import {
    COLORS, LONG_LINK, MAX_DESCRIPTION, MAX_PLACE, MAX_TITLE, SERVICES, STORAGE_KEY,
    allLinksText, browserZone, buttonHtml, cleanState, cleanUrl, emailHtml, emptyState, fileName,
    links, plainText, resolveEvent, sampleState, toIcs, zoneList, zoneOffset,
} from '../add-to-calendar/calendar-links.js';

const myZone = browserZone();

function load() {
    try {
        const saved = cleanState(JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null'));
        if (saved) {
            return saved;
        }
    } catch (e) {
        // Private mode or a broken entry: start from the example.
    }

    return sampleState(myZone);
}

const state = reactive(load());
const zones = zoneList(myZone, state.tz);
const resolved = computed(() => resolveEvent(state));
const event = computed(() => resolved.value.event);
const ok = computed(() => resolved.value.ok);
const urls = computed(() => (ok.value ? links(event.value) : null));
const ics = computed(() => (ok.value ? toIcs(event.value) : ''));
const errorFor = (field) => resolved.value.errors.find((e) => e.field === field)?.message || '';
const hostedIcs = computed(() => cleanUrl(state.button.icsUrl));

const status = ref('');
const statusBad = ref(false);
const startInput = ref(null);
const endInput = ref(null);
let startPicker = null;
let endPicker = null;
let saveTimer = null;
let statusTimer = null;

const rows = computed(() => SERVICES.filter((s) => s.id !== 'apple').map((s) => ({
    ...s,
    href: urls.value ? urls.value[s.id] : '',
    hint: {
        google: 'Opens Google Calendar with the event filled in, ready to save.',
        outlook: 'For personal Microsoft accounts: Outlook.com, Hotmail and Live.',
        office: 'For work and school accounts on Microsoft 365.',
        yahoo: 'Opens Yahoo Calendar with the event filled in.',
    }[s.id],
})));
const longLinks = computed(() => rows.value.filter((r) => r.href.length > LONG_LINK).map((r) => r.name));

const offsetLabel = computed(() => {
    if (state.allDay || !ok.value) {
        return '';
    }
    const minutes = zoneOffset(event.value.startMs, state.tz);
    const sign = minutes < 0 ? '\u2212' : '+';
    const abs = Math.abs(minutes);

    return `UTC${sign}${String(Math.floor(abs / 60)).padStart(2, '0')}:${String(abs % 60).padStart(2, '0')} on that date`;
});

/** The start in the visitor's own zone, when the event is in another. */
const inMyZone = computed(() => {
    if (state.allDay || !ok.value || state.tz === myZone) {
        return '';
    }
    try {
        const text = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: myZone }).format(new Date(event.value.startMs));

        return `That starts at ${text} where you are (${myZone.replace(/_/g, ' ')}).`;
    } catch (e) {
        return '';
    }
});

// The button builder.
const tabs = [
    { id: 'web', label: 'Website (HTML)' },
    { id: 'email', label: 'Email (HTML)' },
    { id: 'text', label: 'Plain text' },
];
const tab = ref('web');
const previewDark = ref(false);
const code = computed(() => {
    if (!ok.value) {
        return '';
    }
    if (tab.value === 'email') {
        return emailHtml(event.value, state.button);
    }
    if (tab.value === 'text') {
        return plainText(event.value, state.button);
    }

    return buttonHtml(event.value, state.button, ics.value);
});
const previewDoc = computed(() => {
    const bg = previewDark.value ? '#111318' : '#ffffff';
    const ink = previewDark.value ? '#e5e7eb' : '#111827';
    const body = tab.value === 'text'
        ? `<pre style="margin:0;white-space:pre-wrap;word-break:break-all;font:13px/1.6 ui-monospace,Menlo,Consolas,monospace;color:${ink}">${code.value.replace(/&/g, '&amp;').replace(/</g, '&lt;')}</pre>`
        : code.value;

    return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>Preview</title></head><body style="margin:0;padding:24px;min-height:100vh;box-sizing:border-box;background:${bg};color:${ink}">${body}</body></html>`;
});
const icsUrlError = computed(() => (state.button.icsUrl.trim() && hostedIcs.value === null ? 'That is not a web address. It should look like https://example.com/event.ics.' : ''));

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

// Moving the start moves the end with it, keeping the length, as calendars do.
const naive = (date, time) => (date && /^\d\d:\d\d$/.test(time || '00:00') ? Date.parse(`${date}T${time || '00:00'}:00Z`) : NaN);
let replacing = false;
watch(() => [state.startDate, state.startTime], ([date, time], [oldDate, oldTime]) => {
    if (replacing) {
        return;
    }
    const before = naive(oldDate, state.allDay ? '00:00' : oldTime);
    const end = naive(state.endDate, state.allDay ? '00:00' : state.endTime);
    const now = naive(date, state.allDay ? '00:00' : time);
    if (Number.isNaN(now)) {
        return;
    }
    if (Number.isNaN(before) || Number.isNaN(end) || end < before) {
        if (!state.endDate || state.endDate < date) {
            state.endDate = date;
            endPicker?.setDate(date, false);
        }

        return;
    }
    const moved = new Date(end + (now - before)).toISOString();
    state.endDate = moved.slice(0, 10);
    if (!state.allDay && state.endTime) {
        state.endTime = moved.slice(11, 16);
    }
    endPicker?.setDate(state.endDate, false);
});

function say(message, bad = false) {
    status.value = '';
    statusBad.value = bad;
    clearTimeout(statusTimer);
    // A fresh write each time, so a screen reader announces the same message twice in a row.
    nextTick(() => {
        status.value = message;
        statusTimer = setTimeout(() => { status.value = ''; }, 6000);
    });
}

async function copy(text, done) {
    let copied = false;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            copied = true;
        }
    } catch (e) {
        copied = false;
    }
    if (!copied) {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try {
            copied = document.execCommand('copy');
        } catch (e) {
            copied = false;
        }
        area.remove();
    }
    if (copied) {
        say(done);
    } else {
        say('Your browser did not allow copying. Select the text and copy it instead.', true);
    }
}

function copyLink(row) {
    copy(row.href, `Copied the ${row.name} link.`);
}

function copyAll() {
    copy(allLinksText(event.value, state.button), 'Copied every link, each with its calendar\'s name.');
}

function copyCode() {
    copy(code.value, tab.value === 'text' ? 'Copied the plain text.' : 'Copied the code. Paste it where the button should go.');
}

function downloadIcs() {
    if (!ok.value) {
        return;
    }
    const url = URL.createObjectURL(new Blob([ics.value], { type: 'text/calendar;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = fileName(state.title, 'ics');
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    say(`Downloaded ${link.download}.`);
}

function useMyZone() {
    state.tz = myZone;
    say(`Time zone set to ${myZone.replace(/_/g, ' ')}.`);
}

/** Puts a whole new event in, without the end following the start as it does for a change. */
function replaceWith(next) {
    replacing = true;
    Object.assign(state, next);
    startPicker?.setDate(state.startDate || null, false);
    endPicker?.setDate(state.endDate || null, false);
    nextTick(() => { replacing = false; });
}

function startOver() {
    if (!window.confirm('Clear this event and start a new one? This cannot be undone.')) {
        return;
    }
    replaceWith(emptyState(state));
    say('Cleared. Start with the title.');
    nextTick(() => document.getElementById('atc-title')?.focus());
}

function loadExample() {
    const sample = sampleState(state.tz);
    sample.button = { ...state.button };
    replaceWith(sample);
    say('The example event is back.');
}

function toggleAllDay() {
    state.allDay = !state.allDay;
}

function onTabKey(e, index) {
    const step = { ArrowRight: 1, ArrowLeft: -1, Home: -index, End: tabs.length - 1 - index }[e.key];
    if (step === undefined) {
        return;
    }
    e.preventDefault();
    const rtl = document.documentElement.dir === 'rtl' && (e.key === 'ArrowRight' || e.key === 'ArrowLeft');
    const next = (index + (rtl ? -step : step) + tabs.length) % tabs.length;
    tab.value = tabs[next].id;
    nextTick(() => document.getElementById(`atc-tab-${tabs[next].id}`)?.focus());
}

function datePicker(el, key, altId) {
    return flatpickr(el, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'M j, Y',
        defaultDate: state[key] || null,
        disableMobile: true,
        onReady: (selected, str, instance) => {
            // The label names the box people type in, which is flatpickr's alt input.
            instance.input.removeAttribute('id');
            instance.altInput.id = altId;
        },
        onChange: (selected, str) => {
            state[key] = str;
        },
    });
}

onMounted(() => {
    if (startInput.value) {
        startPicker = datePicker(startInput.value, 'startDate', 'atc-start-date');
    }
    if (endInput.value) {
        endPicker = datePicker(endInput.value, 'endDate', 'atc-end-date');
    }
});

onBeforeUnmount(() => {
    startPicker?.destroy();
    endPicker?.destroy();
});

const field = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500 dark:[color-scheme:dark]';
const label = 'mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300';
const hint = 'mt-1 text-xs text-gray-500 dark:text-gray-400';
const errorText = 'mt-1 text-sm font-medium text-red-700 dark:text-red-400';
const toolButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-not-allowed disabled:opacity-50 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
const mainButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-[#2f5fd0] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-all duration-200 hover:bg-[#244bb0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus-visible:ring-offset-[#0a0a0f]';
const optional = 'font-normal text-gray-500 dark:text-gray-400';
const choice = (on) => ['inline-flex min-h-[44px] cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm font-semibold transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]', on ? 'border-[#4E81FA] bg-blue-50 text-gray-900 dark:bg-blue-500/10 dark:text-white' : 'border-gray-200 text-gray-700 hover:border-gray-300 dark:border-white/10 dark:text-gray-300 dark:hover:border-white/25'];
</script>

<template>
    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-start">
            <!-- The event -->
            <section aria-labelledby="atc-edit-title" class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="atc-edit-title" class="text-xl font-bold text-gray-900 dark:text-white">Your event</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Saved in this browser only
                        <a href="#atc-links" class="ms-2 font-semibold text-[#2f5fd0] underline-offset-4 hover:underline dark:text-[#7aa2ff] lg:hidden">See the links</a>
                    </p>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="atc-title" :class="label">Title</label>
                        <input id="atc-title" v-model="state.title" type="text" :maxlength="MAX_TITLE" dir="auto" autocomplete="off" placeholder="Spring Open House" :class="field" :aria-invalid="errorFor('title') ? 'true' : 'false'" :aria-describedby="errorFor('title') ? 'atc-title-error' : null">
                        <p v-if="errorFor('title')" id="atc-title-error" :class="errorText">{{ errorFor('title') }}</p>
                    </div>

                    <div class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 px-4 py-3 dark:border-white/10">
                        <span id="atc-allday-label" class="text-sm font-medium text-gray-800 dark:text-gray-200">All-day event</span>
                        <button type="button" role="switch" :aria-checked="state.allDay ? 'true' : 'false'" aria-labelledby="atc-allday-label"
                            :class="['relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-[#0a0a0f]', state.allDay ? 'bg-[#2f5fd0]' : 'bg-gray-300 dark:bg-white/20']"
                            @click="toggleAllDay">
                            <span :class="['inline-block h-5 w-5 rounded-full bg-white shadow transition-transform duration-200', state.allDay ? 'translate-x-6 rtl:-translate-x-6' : 'translate-x-1 rtl:-translate-x-1']"></span>
                        </button>
                    </div>

                    <fieldset>
                        <legend :class="label">Starts</legend>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_9rem]">
                            <div>
                                <label for="atc-start-date" class="sr-only">Start date</label>
                                <input ref="startInput" id="atc-start-date" type="text" placeholder="Pick a date" :class="field">
                            </div>
                            <div v-show="!state.allDay">
                                <label for="atc-start-time" class="sr-only">Start time</label>
                                <input id="atc-start-time" v-model="state.startTime" type="time" step="300" :class="field">
                            </div>
                        </div>
                        <p v-if="errorFor('start')" :class="errorText">{{ errorFor('start') }}</p>
                    </fieldset>

                    <fieldset>
                        <legend :class="label">Ends</legend>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_9rem]">
                            <div>
                                <label for="atc-end-date" class="sr-only">End date</label>
                                <input ref="endInput" id="atc-end-date" type="text" placeholder="Same day" :class="field">
                            </div>
                            <div v-show="!state.allDay">
                                <label for="atc-end-time" class="sr-only">End time</label>
                                <input id="atc-end-time" v-model="state.endTime" type="time" step="300" :class="field">
                            </div>
                        </div>
                        <p v-if="errorFor('end')" :class="errorText">{{ errorFor('end') }}</p>
                    </fieldset>

                    <div v-if="!state.allDay">
                        <label for="atc-tz" :class="label">Time zone</label>
                        <select id="atc-tz" v-model="state.tz" :class="field" aria-describedby="atc-tz-hint">
                            <option v-for="zone in zones" :key="zone" :value="zone">{{ zone.replace(/_/g, ' ') }}</option>
                        </select>
                        <p id="atc-tz-hint" :class="hint">
                            Where the event happens. <span v-if="offsetLabel" dir="ltr">{{ offsetLabel }}.</span>
                            <button v-if="state.tz !== myZone" type="button" class="ms-1 font-semibold text-[#2f5fd0] underline underline-offset-4 hover:no-underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-[#7aa2ff]" @click="useMyZone">Use mine ({{ myZone.replace(/_/g, ' ') }})</button>
                        </p>
                        <p v-if="inMyZone" :class="hint">{{ inMyZone }}</p>
                    </div>
                    <p v-else :class="hint">An all-day event has no time zone: it falls on the same dates wherever people open it.</p>

                    <div>
                        <label for="atc-location" :class="label">Location <span :class="optional">(optional)</span></label>
                        <input id="atc-location" v-model="state.location" type="text" :maxlength="MAX_PLACE" dir="auto" autocomplete="off" placeholder="Venue name and street address" :class="field">
                    </div>
                    <div>
                        <label for="atc-url" :class="label">Online link <span :class="optional">(optional)</span></label>
                        <input id="atc-url" v-model="state.url" type="url" inputmode="url" dir="ltr" :maxlength="MAX_PLACE" autocomplete="off" placeholder="https://zoom.us/j/..." :class="field" :aria-describedby="errorFor('url') ? 'atc-url-error' : 'atc-url-hint'" :aria-invalid="errorFor('url') ? 'true' : 'false'">
                        <p v-if="errorFor('url')" id="atc-url-error" :class="errorText">{{ errorFor('url') }}</p>
                        <p v-else id="atc-url-hint" :class="hint">For an online event. It goes in the description, and in the location too when there is no address.</p>
                    </div>
                    <div>
                        <label for="atc-description" :class="label">Description <span :class="optional">(optional)</span></label>
                        <textarea id="atc-description" v-model="state.description" rows="4" :maxlength="MAX_DESCRIPTION" dir="auto" :class="field"></textarea>
                        <p :class="hint">Keep it short: it rides inside every link.</p>
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap gap-x-5 gap-y-2 border-t border-gray-200 pt-4 text-sm dark:border-white/10">
                    <button type="button" class="min-h-[44px] font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white" @click="startOver">Clear and start over</button>
                    <button type="button" class="min-h-[44px] font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white" @click="loadExample">Show the example</button>
                </div>
            </section>

            <!-- The links -->
            <section id="atc-links" aria-labelledby="atc-links-title" class="scroll-mt-24">
                <div class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="atc-links-title" class="text-xl font-bold text-gray-900 dark:text-white">Your links</h2>
                        <button type="button" :class="mainButton" :disabled="!ok" @click="copyAll">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" /></svg>
                            Copy all links
                        </button>
                    </div>
                    <p role="status" aria-live="polite" :class="['mt-2 min-h-[1.25rem] text-sm font-medium', statusBad ? 'text-red-700 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-400']">{{ status }}</p>

                    <div v-if="!ok" class="mt-2 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-100">
                        <p class="font-semibold">To make the links:</p>
                        <ul class="mt-1 list-disc space-y-1 ps-5">
                            <li v-for="e in resolved.errors" :key="e.field + e.message">{{ e.message }}</li>
                        </ul>
                    </div>

                    <ul class="mt-2 space-y-3">
                        <li v-for="row in rows" :key="row.id" class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-gray-900 dark:text-white">{{ row.name }}</h3>
                                    <p class="text-xs text-gray-600 dark:text-gray-400">{{ row.hint }}</p>
                                </div>
                                <div class="flex shrink-0 gap-2">
                                    <button type="button" :class="toolButton" :disabled="!ok" :aria-label="`Copy the ${row.name} link`" @click="copyLink(row)">Copy</button>
                                    <a v-if="ok" :href="row.href" target="_blank" rel="noopener noreferrer" :class="toolButton" :aria-label="`Try the ${row.name} link (opens in a new tab)`">Try it</a>
                                </div>
                            </div>
                            <label :for="`atc-link-${row.id}`" class="sr-only">{{ row.name }} link</label>
                            <input :id="`atc-link-${row.id}`" type="text" readonly dir="ltr" :value="row.href" class="mt-3 block w-full truncate rounded-lg border border-gray-200 bg-white px-3 py-2 font-mono text-xs text-gray-700 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/10 dark:bg-black/30 dark:text-gray-300" @focus="$event.target.select()">
                        </li>
                        <li class="rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-gray-900 dark:text-white">Apple Calendar and other apps (.ics)</h3>
                                    <p class="text-xs text-gray-600 dark:text-gray-400">A calendar file, not a link.</p>
                                </div>
                                <button type="button" :class="toolButton" :disabled="!ok" @click="downloadIcs">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                                    Download .ics
                                </button>
                            </div>
                            <p class="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-400">Apple Calendar has no web address for adding an event. On a Mac, iPhone or iPad, people open this file and Calendar offers to add it. The same file works in Outlook on the desktop, Thunderbird and most other calendar apps. Attach it to an email, or upload it to your site and use its address in the button below.</p>
                        </li>
                    </ul>

                    <div v-if="resolved.notes.length || longLinks.length" class="mt-4 flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-100">
                        <svg class="h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                        <ul class="space-y-1">
                            <li v-for="n in resolved.notes" :key="n.message">{{ n.message }}</li>
                            <li v-if="longLinks.length">The {{ longLinks.join(', ') }} {{ longLinks.length === 1 ? 'link is' : 'links are' }} over {{ LONG_LINK }} characters, which some email and chat apps cut off. A shorter description fixes it.</li>
                        </ul>
                    </div>

                    <div class="mt-4 rounded-2xl border border-gray-200 p-4 text-sm leading-relaxed text-gray-600 dark:border-white/10 dark:text-gray-400">
                        <p><strong class="font-semibold text-gray-900 dark:text-white">These links do not update.</strong> Each one carries the details as they are now. If the time or the place changes, the links you already sent, and every .ics file people saved, still say the old one. Links that stay current need the event to live on a page. <a href="#claim" class="font-semibold text-[#2f5fd0] underline underline-offset-4 hover:no-underline dark:text-[#7aa2ff]">How an event page does it</a></p>
                    </div>
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Nothing you type here is sent to us: the links and the file are made in this browser.</p>
                </div>
            </section>
        </div>

        <!-- The button builder -->
        <section id="atc-button" aria-labelledby="atc-button-title" class="scroll-mt-24 rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6">
            <h2 id="atc-button-title" class="text-xl font-bold text-gray-900 dark:text-white">Add to calendar button</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">A button with a menu of calendars for your website, in HTML and CSS alone, so it works on site builders that do not allow scripts. For emails, use the email or plain text version.</p>

            <div class="mt-5 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                <div class="space-y-4">
                    <div>
                        <label for="atc-btn-label" :class="label">Button text</label>
                        <input id="atc-btn-label" v-model="state.button.label" type="text" maxlength="40" dir="auto" autocomplete="off" :class="field">
                    </div>
                    <fieldset>
                        <legend :class="label">Style</legend>
                        <div class="flex flex-wrap gap-2">
                            <label :class="choice(state.button.style === 'solid')"><input v-model="state.button.style" type="radio" name="atc-style" value="solid" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Solid</label>
                            <label :class="choice(state.button.style === 'outline')"><input v-model="state.button.style" type="radio" name="atc-style" value="outline" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Outline</label>
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend :class="label">Corners</legend>
                        <div class="flex flex-wrap gap-2">
                            <label :class="choice(state.button.shape === 'rounded')"><input v-model="state.button.shape" type="radio" name="atc-shape" value="rounded" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Rounded</label>
                            <label :class="choice(state.button.shape === 'pill')"><input v-model="state.button.shape" type="radio" name="atc-shape" value="pill" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Pill</label>
                            <label :class="choice(state.button.shape === 'square')"><input v-model="state.button.shape" type="radio" name="atc-shape" value="square" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Square</label>
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend :class="label">Color</legend>
                        <div class="flex flex-wrap gap-2">
                            <label v-for="c in COLORS" :key="c.id" :class="choice(state.button.color === c.id)">
                                <input v-model="state.button.color" type="radio" name="atc-color" :value="c.id" class="sr-only">
                                <span class="h-5 w-5 rounded-full ring-1 ring-black/10 dark:ring-white/20" :style="{ background: c.base }" aria-hidden="true"></span>
                                {{ c.name }}
                            </label>
                        </div>
                    </fieldset>
                    <div>
                        <label for="atc-ics-url" :class="label">Address of your .ics file <span :class="optional">(optional)</span></label>
                        <input id="atc-ics-url" v-model="state.button.icsUrl" type="url" inputmode="url" dir="ltr" :maxlength="MAX_PLACE" autocomplete="off" placeholder="https://example.com/event.ics" :class="field" aria-describedby="atc-ics-hint">
                        <p v-if="icsUrlError" :class="errorText">{{ icsUrlError }}</p>
                        <p id="atc-ics-hint" :class="hint">Upload the .ics file to your site and paste its address, and every version links Apple Calendar to it. Without one, the website button carries the file inside the link, which works in most desktop browsers, and the email and text versions leave Apple Calendar out.</p>
                    </div>
                </div>

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div role="tablist" aria-label="Version" class="inline-flex flex-wrap gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/[0.06]">
                            <button v-for="(t, i) in tabs" :id="`atc-tab-${t.id}`" :key="t.id" type="button" role="tab"
                                :aria-selected="tab === t.id ? 'true' : 'false'" aria-controls="atc-code-panel" :tabindex="tab === t.id ? 0 : -1"
                                :class="['min-h-[40px] rounded-lg px-3 py-2 text-sm font-semibold transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA]', tab === t.id ? 'bg-white text-gray-900 shadow-sm dark:bg-white/15 dark:text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white']"
                                @click="tab = t.id" @keydown="onTabKey($event, i)">{{ t.label }}</button>
                        </div>
                        <button type="button" :class="toolButton" :aria-pressed="previewDark ? 'true' : 'false'" @click="previewDark = !previewDark">
                            {{ previewDark ? 'Preview on a light page' : 'Preview on a dark page' }}
                        </button>
                    </div>

                    <div id="atc-code-panel" role="tabpanel" :aria-labelledby="`atc-tab-${tab}`" class="mt-4">
                        <p class="mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Preview</p>
                        <iframe :srcdoc="previewDoc" title="Preview of the add to calendar button" sandbox="allow-popups allow-popups-to-escape-sandbox allow-downloads" loading="lazy" class="block h-[19rem] w-full rounded-2xl border border-gray-200 dark:border-white/10"></iframe>

                        <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                            <label for="atc-code" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ tab === 'text' ? 'Text to paste' : 'Code to paste' }}</label>
                            <button type="button" :class="mainButton" :disabled="!ok" @click="copyCode">{{ tab === 'text' ? 'Copy text' : 'Copy code' }}</button>
                        </div>
                        <textarea id="atc-code" readonly dir="ltr" rows="10" spellcheck="false" :value="code" class="mt-2 block w-full rounded-xl border border-gray-200 bg-gray-50 p-3 font-mono text-xs leading-relaxed text-gray-800 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/10 dark:bg-black/30 dark:text-gray-200" @focus="$event.target.select()"></textarea>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            <template v-if="tab === 'web'">Paste it into an HTML or embed block. The menu opens on a click or a tap, and with Enter or Space from the keyboard.</template>
                            <template v-else-if="tab === 'email'">Paste it into the HTML view of your email tool. Every style is inline, since email apps drop stylesheets and menus.</template>
                            <template v-else>For a plain-text email, a chat message or a newsletter that takes no HTML.</template>
                        </p>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>
