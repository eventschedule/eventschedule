<script setup>
/**
 * The free event agenda maker on /event-agenda-maker.
 *
 * Client-side only until the visitor publishes (AgendaPublish.vue), the one request the tool
 * makes; the work is kept in this browser's localStorage so a refresh does not lose it, with the
 * last few agendas put aside kept beside it (agenda-maker/recent.js).
 *
 * The agenda is always in view. From a laptop up: a panel of two tabs, "1 Write" and "2 Style",
 * beside a sticky preview that fills the window's height, with Download PDF, Share and More above
 * it. On a phone: the preview is pinned small at the top (a strip while the keyboard is open; a
 * tap opens it full screen) and a bar at the foot switches Write and Style and downloads the PDF.
 *
 * A first visit opens on "Start your agenda" (StartChooser.vue) while the preview shows an
 * example; afterwards Write opens on the visitor's own agenda, with New agenda to start again
 * (with an Undo, never a confirm()). The rows are ItemRows.vue, paste to import PasteImport.vue,
 * the Style tab StylePanel.vue, and the paper, drawn here and again in the copy that prints,
 * AgendaPreview.vue.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import flatpickr from 'flatpickr';
import AgendaPreview from './AgendaPreview.vue';
import AgendaPublish from './AgendaPublish.vue';
import ActionBar from '../agenda-maker/ActionBar.vue';
import ItemRows from '../agenda-maker/ItemRows.vue';
import PaperSheet from '../agenda-maker/PaperSheet.vue';
import PasteImport from '../agenda-maker/PasteImport.vue';
import StartChooser from '../agenda-maker/StartChooser.vue';
import StylePanel from '../agenda-maker/StylePanel.vue';
import NowNext from '../agenda-maker/NowNext.vue';
import ShareDialog from '../agenda-maker/ShareDialog.vue';
import { useLook } from '../agenda-maker/look.js';
import { cleanLook, paperSize, themeToLook } from '../agenda-maker/styles.js';
import { toHtml } from '../agenda-maker/embed.js';
import { decodeShare, readShareHash } from '../agenda-maker/share.js';
import { inYourTime, isValidZone, viewerZone, wallToInstant } from '../agenda-maker/timezone.js';
import { copyText, download } from '../agenda-maker/clipboard.js';
import { findTemplate, templateState } from '../agenda-maker/templates.js';
import { keep, readRecent, recentLabel, without, worthKeeping, writeRecent } from '../agenda-maker/recent.js';
import {
    MAX_DAYS, MAX_ROWS, STORAGE_KEY, blankRow, cleanState, fileName, formatTime, hasContent,
    resolve, sampleState, toIcs, toPlainText,
} from '../agenda-maker/agenda.js';

const locale = document.documentElement.lang || 'en';
const NUDGE_KEY = 'es-agenda-maker:nudged';

function store() {
    try {
        return window.localStorage;
    } catch (e) {
        return null;
    }
}

function load() {
    try {
        const saved = cleanState(JSON.parse(store()?.getItem(STORAGE_KEY) || 'null'));
        if (saved) {
            return { state: saved, saved: true };
        }
    } catch (e) {
        // Private mode or a broken entry: start from the example.
    }

    return { state: sampleState(), saved: false };
}

const first = load();
const state = reactive(first.state);
// Until a start is picked, the preview shows an example and nothing is saved.
const isExample = ref(!first.saved);
const choosing = ref(!first.saved);
const recent = ref(store() ? readRecent(store()) : []);
const tab = ref('write');

// The style, colour, paper and pictures: kept beside the agenda, see agenda-maker/look.js.
const { look, pictures, setPicture } = useLook();

// Pointing at a template or a style shows it in the preview before it is picked.
const hoverTemplate = ref(null);
const hoverStyle = ref(null);
const hoverCache = {};
const previewState = computed(() => {
    if (!hoverTemplate.value) {
        return state;
    }
    hoverCache[hoverTemplate.value] ||= templateState(hoverTemplate.value, { clock: state.clock });

    return hoverCache[hoverTemplate.value] || state;
});
const previewLook = computed(() => (hoverStyle.value ? { ...look, style: hoverStyle.value } : look));
const sheetWidth = computed(() => paperSize(look).width);
const groups = computed(() => resolve(state));
const previewGroups = computed(() => (previewState.value === state ? groups.value : resolve(previewState.value)));
const previewBadge = computed(() => {
    if (hoverTemplate.value) {
        return `Template: ${findTemplate(hoverTemplate.value)?.name || ''}`;
    }

    return isExample.value ? 'Example' : '';
});

const hasItems = computed(() => state.rows.some(hasContent));
const pasteOpen = ref(false);
const pasteFromChooser = ref(false);
const itemsMenu = ref(false);
const dateInput = ref(null);
const stylePanel = ref(null);
const publisher = ref(null);
let picker = null;
let saveTimer = null;

/* ---------- saving ---------- */

watch(state, () => {
    if (isExample.value) {
        return;
    }
    clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
        try {
            store()?.setItem(STORAGE_KEY, JSON.stringify(state));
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

function saveRecent(list) {
    recent.value = list;
    if (store()) {
        writeRecent(store(), list);
    }
}

/* ---------- messages ---------- */

const toast = ref(null);
let toastTimer = null;

/**
 * A message for everyone (the toast is the page's one live region), with one action when given
 * one: Undo after something was replaced or removed, or the next step.
 */
function say(message, undo = null, actionLabel = 'Undo') {
    clearTimeout(toastTimer);
    toast.value = null;
    nextTick(() => {
        toast.value = { message, action: undo ? { label: actionLabel, run: undo } : null, undo: actionLabel === 'Undo' };
        toastTimer = setTimeout(() => { toast.value = null; }, undo ? 10000 : 6000);
    });
}

function runToastAction() {
    const current = toast.value;
    toast.value = null;
    if (current?.action) {
        current.action.run();
        if (current.undo) {
            say('Undone.');
        }
    }
}

function focusById(id) {
    nextTick(() => document.getElementById(id)?.focus());
}

/* ---------- starting an agenda ---------- */

function snapshot() {
    return {
        state: JSON.parse(JSON.stringify(state)),
        recent: recent.value.slice(),
        example: isExample.value,
    };
}

function restore(before) {
    Object.assign(state, cleanState(before.state));
    saveRecent(before.recent);
    isExample.value = before.example;
    choosing.value = before.example;
    syncPicker();
}

function syncPicker() {
    picker?.setDate(state.date || null, false);
}

/**
 * Replaces the agenda being edited. The one it replaces is put aside in Recent, and when it had
 * anything in it the visitor gets an Undo.
 */
function startWith(next, message, base = recent.value) {
    const before = snapshot();
    const lose = !isExample.value && worthKeeping(state);
    saveRecent(lose ? keep(base, state) : base);
    Object.assign(state, cleanState(next));
    isExample.value = false;
    choosing.value = false;
    hoverTemplate.value = null;
    tab.value = 'write';
    syncPicker();
    if (scroller.value) {
        scroller.value.scrollTop = 0;
    }
    if (lose) {
        say(message, () => restore(before));
    } else {
        say(message);
    }
}

function startBlank() {
    startWith({
        name: '', date: '', days: 1, layout: isExample.value ? 'agenda' : state.layout, clock: state.clock,
        rows: [blankRow(1), blankRow(1), blankRow(1)],
    }, 'Started a new agenda.');
    focusById('am-name');
}

function startTemplate(id) {
    const next = templateState(id, { clock: state.clock });
    if (!next) {
        return;
    }
    startWith(next, `Started from the ${findTemplate(id).name} template.`);
    focusById('am-name');
}

function continueRecent(id) {
    const item = recent.value.find((r) => r.id === id);
    if (!item) {
        return;
    }
    startWith(item.state, `Opened ${recentLabel(item)}.`, without(recent.value, id));
}

function newAgenda() {
    hoverTemplate.value = null;
    choosing.value = true;
    nextTick(() => document.querySelector('#am-write [data-start="blank"]')?.focus());
}

function backToAgenda() {
    choosing.value = false;
    hoverTemplate.value = null;
    focusById('am-new');
}

function clearItems() {
    itemsMenu.value = false;
    const before = snapshot();
    state.rows.splice(0, state.rows.length, blankRow(1), blankRow(1), blankRow(1));
    say('Cleared all items.', () => restore(before));
    focusById(`am-title-${state.rows[0].id}`);
}

/* ---------- paste to import ---------- */

function openPaste(fromChooser) {
    itemsMenu.value = false;
    pasteFromChooser.value = fromChooser;
    pasteOpen.value = true;
}

function onImport({ result, how }) {
    pasteOpen.value = false;
    const items = result.items.map((item) => ({ ...item }));
    const days = Math.min(MAX_DAYS, Math.max(1, ...items.map((i) => i.day)));
    const count = items.length;
    const noun = `${count} ${count === 1 ? 'item' : 'items'}`;

    if (pasteFromChooser.value || isExample.value) {
        startWith({
            name: result.name || '',
            date: result.date || '',
            days,
            layout: isExample.value ? 'agenda' : state.layout,
            clock: result.clock || state.clock,
            rows: items,
        }, `Added ${noun} from your text. Check the times, then make it yours.`);

        return;
    }

    const before = snapshot();
    if (how === 'append') {
        const kept = state.rows.filter(hasContent);
        state.rows.splice(0, state.rows.length, ...kept, ...items.slice(0, MAX_ROWS - kept.length));
        state.days = Math.max(state.days, days);
    } else {
        state.rows.splice(0, state.rows.length, ...items);
        state.days = days;
        if (result.date && !state.date) {
            state.date = result.date;
            syncPicker();
        }
    }
    if (!state.name.trim() && result.name) {
        state.name = result.name;
    }
    if (result.clock) {
        state.clock = result.clock;
    }
    say(`${how === 'append' ? 'Added' : 'Replaced your items with'} ${noun}.`, () => restore(before));
}

/* ---------- what to do with it ---------- */

const moreItems = computed(() => [
    { id: 'image-page', label: 'Image for printing', hint: 'A PNG of the whole page' },
    { id: 'image-square', label: 'Square image', hint: 'For Instagram and WhatsApp' },
    { id: 'image-story', label: 'Story image', hint: 'For stories and status updates' },
    { id: 'text', label: 'Copy as text', hint: 'For a message, an email or a notes app' },
    { id: 'ics', label: 'Add to calendar', hint: state.date ? 'A calendar file with every item' : 'Add a date first' },
    { id: 'website', label: 'Copy for your website', hint: 'HTML to paste into your site, styles included' },
    { id: 'screen', label: 'Show on a screen', hint: 'Now and next, full screen, for the room' },
    { id: 'publish', label: 'Publish as a live event', hint: 'A free event page guests can follow' },
]);

/* ---------- time zones (an online event) ---------- */

const zones = (() => {
    try {
        return Intl.supportedValuesOf('timeZone');
    } catch (e) {
        return [viewerZone()];
    }
})();

/** "Times in Pacific Daylight Time" for an online event, on its first day (or today). */
function zoneNoteFor(st) {
    if (!st.timezone || !isValidZone(st.timezone)) {
        return '';
    }
    const day = /^\d{4}-\d{2}-\d{2}$/.test(st.date || '') ? st.date : new Date().toISOString().slice(0, 10);
    const at = wallToInstant(day, 12 * 60, st.timezone) ?? Date.now();
    try {
        const part = new Intl.DateTimeFormat(locale, { timeZone: st.timezone, timeZoneName: 'long' })
            .formatToParts(new Date(at)).find((p) => p.type === 'timeZoneName');

        return `Times in ${part ? part.value : st.timezone}`;
    } catch (e) {
        return `Times in ${st.timezone}`;
    }
}

/** Each item's start where the viewer is, for an online event in another zone. */
function localTimesFor(st) {
    if (!st.timezone) {
        return null;
    }
    const local = inYourTime(st, st.timezone, viewerZone(), { locale, clock: st.clock });
    if (!local) {
        return null;
    }
    const map = {};
    local.items.forEach((item) => {
        map[item.id] = `${item.weekday ? `${item.weekday} ` : ''}${formatTime(item.startMin, st.clock)}`;
    });

    return map;
}

const zoneNote = computed(() => zoneNoteFor(previewState.value));

function setOnline(on) {
    state.timezone = on ? (state.timezone || viewerZone()) : '';
}

function printAgenda() {
    if (shared.value) {
        setTimeout(() => window.print(), 50);

        return;
    }
    if (isExample.value) {
        say('This is the example. Pick how to start on the left, then download your own.');
    }
    // After the message is drawn: the print window stops the page until it closes.
    setTimeout(() => {
        window.print();
        if (!isExample.value && !store()?.getItem(NUDGE_KEY)) {
            try {
                store()?.setItem(NUDGE_KEY, '1');
            } catch (e) {
                // Without storage the nudge may come again; that is all.
            }
            say('Done. Next: publish it as a free event page.', () => publisher.value?.publish(), 'Publish');
        } else if (!isExample.value) {
            say('In the print window, choose Save as PDF as the printer.');
        }
    }, 50);
}

async function copyAsText() {
    const done = await copyText(toPlainText(state, locale));
    say(done ? 'Copied as text. Paste it into a message, an email or a notes app.' : 'Your browser did not allow copying. Select the preview and copy it instead.');
}

function share() {
    if (isExample.value) {
        say('This is the example. Pick how to start, then share your own.');

        return;
    }
    fullPreview.value = false;
    shareOpen.value = true;
}

function openDatePicker() {
    fullPreview.value = false;
    tab.value = 'write';
    choosing.value = false;
    nextTick(() => {
        document.getElementById('am-date')?.scrollIntoView({ block: 'center' });
        picker?.open();
    });
}

function downloadIcs(st = state) {
    if (!st.date) {
        say('Add a date first, so the calendar knows which day each item is on.');
        if (st === state) {
            openDatePicker();
        }

        return;
    }
    const { text, count } = toIcs(st, { toInstant: wallToInstant });
    if (!count) {
        say('Give at least one item a start time, then add it to a calendar again.');

        return;
    }
    download(text, fileName(st.name, 'ics'), 'text/calendar;charset=utf-8');
    say(`Downloaded a calendar file with ${count} ${count === 1 ? 'item' : 'items'}. Open it to add them to your calendar.`);
}

function onMore(id) {
    if (id.startsWith('image-')) {
        stylePanel.value?.downloadImage(id.slice(6));
    } else if (id === 'text') {
        copyAsText();
    } else if (id === 'ics') {
        downloadIcs();
    } else if (id === 'website') {
        copyForWebsite();
    } else if (id === 'screen') {
        screenFor.value = state;
    } else if (id === 'publish') {
        publisher.value?.publish();
    }
}

async function copyForWebsite() {
    const siteUrl = document.getElementById('event-agenda-maker')?.dataset.siteUrl || '';
    const html = toHtml(state, look, { siteUrl, locale, zoneNote: zoneNoteFor(state) });
    const done = await copyText(html);
    say(done ? 'Copied the HTML. Paste it into an HTML or embed block on your website.' : 'Your browser did not allow copying.');
}

/* ---------- share links, and an agenda someone shared ---------- */

const shareOpen = ref(false);
const screenFor = ref(null);
const shared = ref(null);
const sharedError = ref('');

async function openFromHash() {
    const hash = window.location.hash || '';
    if (!/(?:^#|&)a=/.test(hash)) {
        shared.value = null;
        sharedError.value = '';

        return;
    }
    try {
        const raw = await decodeShare(readShareHash(hash));
        const st = cleanState(raw);
        shared.value = {
            state: st,
            look: raw.theme ? themeToLook(raw.theme, look) : cleanLook(look),
        };
        sharedError.value = '';
        if (new URLSearchParams(hash.slice(1)).has('display')) {
            screenFor.value = st;
        }
    } catch (e) {
        shared.value = null;
        sharedError.value = e && e.code === 'bad-version'
            ? 'This link was made by a newer version of the agenda maker. Reload the page and try again.'
            : 'This agenda link is broken or incomplete, often because it was cut short when it was pasted. Ask for the link again, or start your own agenda.';
    }
}

function leaveShared() {
    shared.value = null;
    sharedError.value = '';
    screenFor.value = null;
    try {
        history.replaceState(null, '', window.location.pathname + window.location.search);
    } catch (e) {
        window.location.hash = '';
    }
}

function copyShared() {
    const theirs = shared.value;
    if (!theirs) {
        return;
    }
    leaveShared();
    look.style = theirs.look.style;
    look.accent = theirs.look.accent;
    look.fonts = theirs.look.fonts;
    startWith(JSON.parse(JSON.stringify(theirs.state)), 'Made a copy. It is yours to edit, and it stays in this browser.');
}

const sharedGroups = computed(() => (shared.value ? resolve(shared.value.state) : []));
const sharedLocal = computed(() => (shared.value ? localTimesFor(shared.value.state) : null));
const printState = computed(() => (shared.value ? shared.value.state : state));
const printGroups = computed(() => (shared.value ? sharedGroups.value : groups.value));
const printLook = computed(() => (shared.value ? shared.value.look : look));

onMounted(() => {
    openFromHash();
    window.addEventListener('hashchange', openFromHash);
});
onBeforeUnmount(() => window.removeEventListener('hashchange', openFromHash));

/* ---------- the preview follows the editor ---------- */

const scroller = ref(null);
const sheetBox = ref(null);
const ring = ref(null);
let ringTimer = null;

function followRow(id) {
    const box = sheetBox.value;
    const scroll = scroller.value;
    const el = box?.querySelector(`[data-row="${CSS.escape(id)}"]`);
    if (!el || !scroll) {
        ring.value = null;

        return;
    }
    const at = el.getBoundingClientRect();
    const inner = box.getBoundingClientRect();
    ring.value = { top: at.top - inner.top - 4, left: at.left - inner.left - 4, width: at.width + 8, height: at.height + 8 };
    const view = scroll.getBoundingClientRect();
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (at.top < view.top + 8 || at.bottom > view.bottom - 8) {
        const target = scroll.scrollTop + (at.top - view.top) - Math.max(8, (view.height - at.height) / 3);
        scroll.scrollTo({ top: Math.max(0, target), behavior: reduce ? 'auto' : 'smooth' });
    }
    clearTimeout(ringTimer);
    ringTimer = setTimeout(() => { ring.value = null; }, 1800);
}

/* ---------- the phone ---------- */

const narrow = ref(false);
const keyboard = ref(false);
const fullPreview = ref(false);
const makerInView = ref(false);
const barShown = computed(() => Boolean(narrow.value && makerInView.value && !shared.value && !sharedError.value));
const bar = ref(null);
const maker = ref(null);
let makerObserver = null;
let narrowQuery = null;

function showTab(name) {
    tab.value = name;
    fullPreview.value = false;
}

// The accessibility button stands on a bar fixed to the foot of the screen when <html> says so
// (the event page's buy bar and the homepage's phone dock do the same). The support chat's
// launcher is hidden on phones on this page (the page's own stylesheet), so the bar is clear.
function liftLaunchers(height) {
    const root = document.documentElement;
    if (height) {
        root.style.setProperty('--es-a11y-cta-clearance', `${height}px`);
        root.classList.add('es-a11y-cta-offset');
    } else {
        root.classList.remove('es-a11y-cta-offset');
    }
}

watch(barShown, (shown) => {
    nextTick(() => liftLaunchers(shown ? (bar.value?.offsetHeight || 72) : 0));
});

watch(fullPreview, (open) => {
    document.documentElement.classList.toggle('am-full-open', open);
    if (open) {
        nextTick(() => document.getElementById('am-full-close')?.focus());
    }
});

function onViewport() {
    keyboard.value = Boolean(narrow.value && window.visualViewport && window.visualViewport.height < 600
        && document.activeElement && /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName));
}

function onKey(event) {
    if (event.key === 'Escape' && fullPreview.value) {
        fullPreview.value = false;
    }
}

onMounted(() => {
    narrowQuery = window.matchMedia('(max-width: 1023.98px)');
    const update = () => {
        narrow.value = narrowQuery.matches;
        onViewport();
    };
    makerObserver = new IntersectionObserver((entries) => {
        makerInView.value = entries[0].isIntersecting;
    }, { rootMargin: '0px 0px -15% 0px' });
    if (maker.value) {
        makerObserver.observe(maker.value);
    }
    narrowQuery.addEventListener?.('change', update);
    update();
    window.visualViewport?.addEventListener('resize', onViewport);
    document.addEventListener('focusin', onViewport);
    document.addEventListener('focusout', onViewport);
    document.addEventListener('keydown', onKey);

    if (dateInput.value) {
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
            },
            onChange: (selected, str) => {
                state.date = str;
            },
        });
    }
});

onBeforeUnmount(() => {
    picker?.destroy();
    makerObserver?.disconnect();
    window.visualViewport?.removeEventListener('resize', onViewport);
    document.removeEventListener('focusin', onViewport);
    document.removeEventListener('focusout', onViewport);
    document.removeEventListener('keydown', onKey);
    liftLaunchers(0);
});

/* ---------- the tabs ---------- */

// A tab opens at its top: a short Style tab must not leave the page scrolled past it.
watch(tab, () => {
    nextTick(() => {
        const top = maker.value?.getBoundingClientRect().top;
        if (top !== undefined && top < 64) {
            window.scrollTo({ top: window.scrollY + top - 72 });
        }
    });
});

function onTabKey(event) {
    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft' || event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        tab.value = tab.value === 'write' ? 'style' : 'write';
        focusById(`am-tab-${tab.value}`);
    }
}

function toggleItemsMenu() {
    itemsMenu.value = !itemsMenu.value;
    if (itemsMenu.value) {
        nextTick(() => document.querySelector('#am-items-list [role=menuitem]')?.focus());
    }
}

function onItemsMenuKey(event) {
    if (event.key === 'Escape') {
        itemsMenu.value = false;
        focusById('am-items-menu');
    }
}

function closeItemsMenu(event) {
    if (itemsMenu.value && !event.target.closest?.('[data-items-menu]')) {
        itemsMenu.value = false;
    }
}

onMounted(() => document.addEventListener('pointerdown', closeItemsMenu));
onBeforeUnmount(() => document.removeEventListener('pointerdown', closeItemsMenu));

const field = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500 dark:[color-scheme:dark]';
const label = 'mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300';
const quietButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
const menuItem = 'flex min-h-[44px] w-full items-center rounded-lg px-3 text-start text-sm text-gray-800 hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-100 dark:hover:bg-white/10 dark:focus:bg-white/10';
const linkButton = 'min-h-[44px] font-semibold text-[#2f5fd0] underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-[#9bb8ff]';
const card = 'rounded-3xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6 lg:p-5 min-[1440px]:p-6';
const tabClass = (on) => ['flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl text-sm font-semibold transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA]', on ? 'bg-white text-gray-900 shadow-sm dark:bg-white/15 dark:text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white'];
const stepClass = (on) => ['inline-flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold', on ? 'bg-[#2f5fd0] text-white' : 'bg-gray-300 text-gray-700 dark:bg-white/20 dark:text-gray-200'];
</script>

<template>
    <div>
    <!-- An agenda someone shared: read-only, with a copy to edit -->
    <section v-if="shared || sharedError" id="am-shared" aria-labelledby="am-shared-title" class="mx-auto max-w-4xl">
        <div v-if="sharedError" class="rounded-3xl border border-gray-200 bg-white p-6 text-center shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-10">
            <h2 id="am-shared-title" class="text-2xl font-bold text-gray-900 dark:text-white">This link does not open an agenda</h2>
            <p class="mx-auto mt-2 max-w-xl text-gray-600 dark:text-gray-400">{{ sharedError }}</p>
            <button type="button" class="mt-6 inline-flex min-h-[48px] items-center rounded-xl bg-[#2f5fd0] px-5 text-sm font-semibold text-white hover:bg-[#2552bd] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2" @click="leaveShared">Start your own agenda</button>
        </div>
        <template v-else>
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#2f5fd0] dark:text-[#9bb8ff]">Shared agenda</p>
                    <h2 id="am-shared-title" class="mt-1 text-2xl font-bold text-gray-900 dark:text-white sm:text-3xl"><bdi>{{ shared.state.name || 'Agenda' }}</bdi></h2>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" data-shared="copy" class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[#2f5fd0] px-4 text-sm font-semibold text-white shadow-sm hover:bg-[#2552bd] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-[#0a0a0f]" @click="copyShared">Make a copy to edit</button>
                    <button type="button" :class="quietButton" @click="printAgenda">Print or PDF</button>
                    <button type="button" :class="quietButton" @click="downloadIcs(shared.state)">Calendar</button>
                    <button type="button" :class="quietButton" @click="screenFor = shared.state">Show on a screen</button>
                </div>
            </div>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">This agenda came inside the link you opened; nothing was sent to us. A copy you make stays in this browser.</p>
            <div class="mt-4 rounded-3xl bg-gray-100 p-3 dark:bg-black/40 sm:p-5">
                <PaperSheet :width="paperSize(shared.look).width">
                    <AgendaPreview :state="shared.state" :groups="sharedGroups" :look="shared.look" :locale="locale" :width="paperSize(shared.look).width" :min-height="paperSize(shared.look).height"
                        :zone-note="zoneNoteFor(shared.state)" :local-times="sharedLocal" />
                </PaperSheet>
            </div>
        </template>
    </section>

    <div v-show="!shared && !sharedError" ref="maker" :class="['grid grid-cols-1 gap-4 lg:grid-cols-[400px_minmax(0,1fr)] lg:gap-6 min-[1440px]:grid-cols-[480px_minmax(0,1fr)]', barShown ? 'pb-20' : '']">
        <!-- The preview: beside the panel from a laptop up, pinned small at the top on a phone -->
        <section id="am-preview" aria-labelledby="am-preview-title"
            class="min-w-0 max-lg:sticky max-lg:top-16 max-lg:z-30 max-lg:-mx-4 max-lg:border-b max-lg:border-gray-200 max-lg:bg-gray-100 max-lg:dark:border-white/10 max-lg:dark:bg-[#101016] sm:max-lg:-mx-6 lg:sticky lg:top-20 lg:col-start-2 lg:row-start-1 lg:flex lg:h-[calc(100vh-96px)] lg:flex-col">
            <h2 id="am-preview-title" class="sr-only">Your agenda</h2>
            <div class="max-lg:hidden">
                <ActionBar :more="moreItems" @pdf="printAgenda" @share="share" @more="onMore" />
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Saved in this browser. Nothing leaves it unless you publish.</p>
            </div>
            <div class="relative min-h-0 lg:mt-3 lg:flex-1">
                <div ref="scroller" :class="['am-scroller h-full bg-gray-100 dark:bg-black/40 lg:overflow-y-auto lg:rounded-2xl lg:p-4', narrow ? 'overflow-hidden px-4 py-3 sm:px-6' : '']"
                    :style="narrow ? { height: keyboard ? '120px' : '36vh' } : null">
                    <div ref="sheetBox" class="relative">
                        <PaperSheet :width="sheetWidth">
                            <AgendaPreview :state="previewState" :groups="previewGroups" :look="previewLook" :locale="locale" :logo="pictures.logo" :banner="pictures.banner" :width="sheetWidth" :min-height="paperSize(look).height" :zone-note="zoneNote" />
                        </PaperSheet>
                        <div v-if="ring" class="pointer-events-none absolute rounded-lg ring-2 ring-[#4E81FA] ring-offset-2 ring-offset-transparent transition-all duration-200" :style="{ top: `${ring.top}px`, left: `${ring.left}px`, width: `${ring.width}px`, height: `${ring.height}px` }" aria-hidden="true"></div>
                    </div>
                </div>
                <span v-if="previewBadge" class="pointer-events-none absolute end-3 top-3 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900 shadow-sm dark:bg-amber-400/90 dark:text-amber-950 max-lg:end-6 lg:end-6">{{ previewBadge }}</span>
                <button v-if="narrow" type="button" class="absolute inset-0 flex items-end justify-center pb-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4E81FA]" @click="fullPreview = true">
                    <span class="rounded-full bg-gray-900/80 px-3 py-1 text-xs font-semibold text-white shadow dark:bg-white/90 dark:text-gray-900">See the whole agenda</span>
                </button>
            </div>
            <AgendaPublish v-show="!isExample && !narrow" ref="publisher" :state="state" class="mt-1" @say="say" />
        </section>

        <!-- The panel: Write and Style -->
        <div class="min-w-0 lg:col-start-1 lg:row-start-1">
            <div class="max-lg:hidden lg:sticky lg:top-16 lg:z-20 lg:-mt-4 lg:bg-white lg:pb-3 lg:pt-4 lg:dark:bg-[#0a0a0f]">
            <div role="tablist" aria-label="Make your agenda" class="flex gap-1 rounded-2xl bg-gray-100 p-1 dark:bg-white/[0.06]" @keydown="onTabKey">
                <button id="am-tab-write" type="button" role="tab" :aria-selected="tab === 'write' ? 'true' : 'false'" aria-controls="am-write" :tabindex="tab === 'write' ? 0 : -1" :class="tabClass(tab === 'write')" @click="tab = 'write'">
                    <span :class="stepClass(tab === 'write')" aria-hidden="true">1</span> Write
                </button>
                <button id="am-tab-style" type="button" role="tab" :aria-selected="tab === 'style' ? 'true' : 'false'" aria-controls="am-style" :tabindex="tab === 'style' ? 0 : -1" :class="tabClass(tab === 'style')" @click="tab = 'style'">
                    <span :class="stepClass(tab === 'style')" aria-hidden="true">2</span> Style
                </button>
            </div>
            </div>

            <!-- 1 Write -->
            <section v-show="tab === 'write'" id="am-write" role="tabpanel" aria-labelledby="am-tab-write" :class="card">
                <StartChooser v-if="choosing" :recent="recent" :current="isExample ? '' : (state.name.trim() || 'your agenda')"
                    @blank="startBlank" @paste="openPaste(true)" @template="startTemplate" @continue="continueRecent"
                    @hover="hoverTemplate = $event" @cancel="backToAgenda" />

                <div v-show="!choosing">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-xl font-bold text-gray-900 dark:text-white">Your agenda</h2>
                        <button id="am-new" type="button" :class="quietButton" @click="newAgenda">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            New agenda
                        </button>
                    </div>

                    <div class="mt-4 grid grid-cols-[minmax(0,1fr)_5rem] gap-x-2 gap-y-3 sm:grid-cols-[minmax(0,1fr)_8.5rem_5rem] lg:grid-cols-[minmax(0,1fr)_5rem] min-[1440px]:grid-cols-[minmax(0,1fr)_8rem_4.75rem]">
                        <div class="col-span-2 sm:col-span-1 lg:col-span-2 min-[1440px]:col-span-1">
                            <label for="am-name" :class="label">Event name</label>
                            <input id="am-name" v-model="state.name" type="text" maxlength="200" dir="auto" autocomplete="off" placeholder="Members' meeting" :class="field">
                        </div>
                        <div>
                            <label for="am-date" :class="label">Date</label>
                            <input ref="dateInput" id="am-date" type="text" placeholder="Optional" :class="field">
                        </div>
                        <div>
                            <label for="am-days" :class="label">Days</label>
                            <select id="am-days" v-model.number="state.days" :class="field">
                                <option v-for="n in MAX_DAYS" :key="n" :value="n">{{ n }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-3">
                        <div class="flex min-h-[44px] items-center gap-3">
                            <button id="am-online" type="button" role="switch" :aria-checked="state.timezone ? 'true' : 'false'" aria-describedby="am-online-hint"
                                :class="['relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-[#0a0a0f]', state.timezone ? 'bg-[#2f5fd0]' : 'bg-gray-300 dark:bg-white/20']"
                                @click="setOnline(!state.timezone)">
                                <span :class="['pointer-events-none inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform duration-200', state.timezone ? 'translate-x-[1.375rem] rtl:-translate-x-[1.375rem]' : 'translate-x-0.5 rtl:-translate-x-0.5']" aria-hidden="true"></span>
                            </button>
                            <label for="am-online" class="cursor-pointer text-sm font-medium text-gray-800 dark:text-gray-200">Online event</label>
                        </div>
                        <p id="am-online-hint" class="sr-only">Guests in other time zones see each time in their own as well.</p>
                        <div v-if="state.timezone" class="mt-2">
                            <label for="am-zone" :class="label">Time zone of the times you type</label>
                            <select id="am-zone" v-model="state.timezone" :class="field">
                                <option v-for="z in zones" :key="z" :value="z">{{ z.replace(/_/g, ' ') }}</option>
                            </select>
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ state.date ? 'A shared link and the screen show each time in the viewer\'s own zone too, and the calendar file carries the zone.' : 'Add a date too, so each time converts correctly for guests elsewhere.' }}</p>
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-between gap-2">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">Items</h3>
                        <div class="relative" data-items-menu>
                            <button id="am-items-menu" type="button" class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-gray-500 transition-all duration-200 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white"
                                aria-haspopup="menu" :aria-expanded="itemsMenu ? 'true' : 'false'" aria-label="Items menu" @click="toggleItemsMenu">
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><circle cx="4" cy="10" r="1.6" /><circle cx="10" cy="10" r="1.6" /><circle cx="16" cy="10" r="1.6" /></svg>
                            </button>
                            <div v-if="itemsMenu" id="am-items-list" role="menu" aria-labelledby="am-items-menu" class="absolute end-0 top-12 z-30 w-56 rounded-xl border border-gray-200 bg-white p-1 shadow-xl dark:border-white/10 dark:bg-[#1b1b24]" @keydown="onItemsMenuKey">
                                <button type="button" role="menuitem" :class="menuItem" @click="openPaste(false)">Paste a schedule</button>
                                <button type="button" role="menuitem" :class="[menuItem, 'text-red-700 dark:text-red-400']" @click="clearItems">Clear all items</button>
                            </div>
                        </div>
                    </div>

                    <ItemRows :state="state" :groups="groups" @say="say" @undo="say($event.message, $event.undo)" @focus-row="followRow" />

                    <p class="mt-5 border-t border-gray-200 pt-3 text-sm text-gray-600 dark:border-white/10 dark:text-gray-400">
                        Have it written somewhere?
                        <button type="button" :class="linkButton" @click="openPaste(false)">Paste it</button>
                    </p>
                </div>
            </section>

            <!-- 2 Style -->
            <section v-show="tab === 'style'" id="am-style" role="tabpanel" aria-labelledby="am-tab-style" :class="card">
                <StylePanel ref="stylePanel" :state="state" :groups="groups" :look="look" :pictures="pictures" :set-picture="setPicture" :locale="locale"
                    @say="say" @hover-style="hoverStyle = $event" />
            </section>
        </div>

        <PasteImport :open="pasteOpen" :can-append="!pasteFromChooser && !isExample && hasItems" :clock="state.clock" @close="pasteOpen = false" @import="onImport" />

    </div>

    <ShareDialog :open="shareOpen" :state="state" :look="look" @close="shareOpen = false" @say="say" @pdf="shareOpen = false; printAgenda()" @publish="shareOpen = false; publisher?.publish()" />

        <Teleport to="body">
            <!-- The phone's whole preview, with what to do with it -->
            <div v-if="fullPreview" class="fixed inset-0 z-[70] flex flex-col bg-gray-100 dark:bg-[#0b0b10]" role="dialog" aria-modal="true" aria-labelledby="am-full-title">
                <div class="flex items-center justify-between gap-2 border-b border-gray-200 bg-white px-3 py-1.5 dark:border-white/10 dark:bg-[#121219]">
                    <h2 id="am-full-title" class="ps-1 text-base font-bold text-gray-900 dark:text-white">Your agenda</h2>
                    <button id="am-full-close" type="button" class="inline-flex min-h-[44px] items-center gap-1 rounded-xl px-3 text-sm font-semibold text-gray-800 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-100 dark:hover:bg-white/10" @click="fullPreview = false">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        Close
                    </button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto p-3">
                    <PaperSheet :width="sheetWidth">
                        <AgendaPreview :state="state" :groups="groups" :look="look" :locale="locale" :logo="pictures.logo" :banner="pictures.banner" :width="sheetWidth" :min-height="paperSize(look).height" :zone-note="zoneNote" />
                    </PaperSheet>
                </div>
                <div class="border-t border-gray-200 bg-white px-3 pt-2 dark:border-white/10 dark:bg-[#121219]" :style="{ paddingBottom: 'max(0.5rem, env(safe-area-inset-bottom))' }">
                    <ActionBar up :more="moreItems" @pdf="printAgenda" @share="share" @more="onMore" />
                    <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Saved in this browser. Nothing leaves it unless you publish.</p>
                </div>
            </div>

            <!-- The phone's bar: Write, Style and the PDF -->
            <div v-if="barShown && !fullPreview" ref="bar" class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 px-3 pt-2 backdrop-blur dark:border-white/10 dark:bg-[#0f0f15]/95 lg:hidden"
                :style="{ paddingBottom: 'max(0.5rem, env(safe-area-inset-bottom))' }">
                <div class="mx-auto flex max-w-xl items-center gap-2">
                    <div class="flex flex-1 gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/[0.06]" role="group" aria-label="Show">
                        <button type="button" :aria-pressed="tab === 'write' ? 'true' : 'false'" :class="tabClass(tab === 'write')" @click="showTab('write')">Write</button>
                        <button type="button" :aria-pressed="tab === 'style' ? 'true' : 'false'" :class="tabClass(tab === 'style')" @click="showTab('style')">Style</button>
                    </div>
                    <button type="button" class="inline-flex min-h-[48px] items-center gap-1.5 rounded-xl bg-[#2f5fd0] px-4 text-sm font-semibold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2" @click="printAgenda">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                        Download PDF
                    </button>
                </div>
            </div>

            <!-- Messages, with Undo where something was replaced or removed -->
            <div class="pointer-events-none fixed inset-x-0 z-[80] flex justify-center px-3" :style="{ bottom: fullPreview ? '8rem' : (barShown ? '5.25rem' : '1.25rem') }">
                <div role="status" aria-live="polite" aria-atomic="true">
                    <div v-if="toast" class="pointer-events-auto flex max-w-xl items-center gap-2 rounded-2xl bg-gray-900 py-1.5 pe-1.5 ps-4 text-sm text-white shadow-2xl dark:bg-white dark:text-gray-900">
                        <span class="py-1.5">{{ toast.message }}</span>
                        <button v-if="toast.action" type="button" class="min-h-[40px] shrink-0 rounded-xl px-3 font-semibold text-[#9bb8ff] hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#9bb8ff] dark:text-[#2f5fd0] dark:hover:bg-black/5" @click="runToastAction">{{ toast.action.label }}</button>
                        <button type="button" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-white/70 hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#9bb8ff] dark:text-gray-500 dark:hover:bg-black/5 dark:hover:text-gray-900" aria-label="Dismiss" @click="toast = null">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </button>
                    </div>
                </div>
            </div>

            <NowNext v-if="screenFor" :state="screenFor" @close="screenFor = null" />

            <div id="am-print-root" aria-hidden="true">
                <AgendaPreview :state="printState" :groups="printGroups" :look="printLook" :locale="locale" :logo="shared ? '' : pictures.logo" :banner="shared ? '' : pictures.banner" mode="print"
                    :zone-note="zoneNoteFor(printState)" :local-times="shared ? sharedLocal : null" />
            </div>
        </Teleport>
    </div>
</template>
