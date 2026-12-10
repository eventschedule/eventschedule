<script setup>
/**
 * The free event flyer and poster maker on /event-flyer-maker.
 *
 * Client-side only until the visitor presses Publish as a live event (PublishLiveEvent.vue, with
 * ../flyer-maker/publish.js), which is the one request the tool makes: it sends the flyer's
 * details and the flyer as a picture. Until then nothing typed or chosen leaves the browser, the
 * photo and the logo are read from the visitor's own disk, and the work is kept in this browser's
 * localStorage, with the last few flyers put aside kept beside it (../flyer-maker/recent.js).
 *
 * The whole flyer is always in view, as in the agenda maker. From a laptop up: a panel of two tabs,
 * "1 Details" and "2 Design", beside a sticky stage that fills the window's height, the flyer fitted
 * into it whole (../flyer-maker/FlyerStage.vue), with the sizes, Download, Share and More above it.
 * On a phone: the flyer is pinned small at the top (a strip while the keyboard is open; a tap opens
 * it full screen) and a bar at the foot switches the tabs and downloads.
 *
 * A first visit opens on "Start your flyer" (../tools/StartChooser.vue) while the stage shows an
 * example; afterwards Details opens on the visitor's own flyer, with New flyer to start again (with
 * an Undo, never a confirm()).
 *
 * The drawing is ../flyer-maker/render.js (one drawing for the stage, the thumbnails, the PNG and
 * the printed page), the state and its arithmetic ../flyer-maker/flyer.js, the type ./fonts.js
 * (this site's own copies of the faces), the pictures and the files ../flyer-maker/images.js.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef, watch } from 'vue';
import flatpickr from 'flatpickr';
import {
    IMAGE_KEY, STORAGE_KEY, caption, cleanState, coverCrop, emptyState, hasContent, isPrint, qrTarget, sampleState, sizeOf,
} from '../flyer-maker/flyer.js';
import { DESIGNS, SIZES, describeFlyer, resetMeasurements } from '../flyer-maker/render.js';
import { loadPairing, pairingFor } from '../flyer-maker/fonts.js';
import {
    LIMITS, canShareFiles, downloadPng, flyerFile, loadPicture, logoAsset, photoAsset, printFlyer, storedCopy,
} from '../flyer-maker/images.js';
import { TEMPLATES, findTemplate, templateState } from '../flyer-maker/templates.js';
import { keep, readRecent, recentLabel, without, writeRecent } from '../flyer-maker/recent.js';
import { flyerFromAgenda, readAgenda } from '../flyer-maker/from-agenda.js';
import { canPublish, publishFlyer } from '../flyer-maker/publish.js';
import { copyText } from '../agenda-maker/clipboard.js';
import { useToast } from '../tools/toast.js';
import { useToolPhone } from '../tools/phone.js';
import ActionBar from '../tools/ActionBar.vue';
import StartChooser from '../tools/StartChooser.vue';
import ToastMessage from '../tools/ToastMessage.vue';
import FlyerStage from '../flyer-maker/FlyerStage.vue';
import DesignPanel from '../flyer-maker/DesignPanel.vue';
import PhotoAdjust from '../flyer-maker/PhotoAdjust.vue';
import SizeChips from '../flyer-maker/SizeChips.vue';
import PublishLiveEvent from './PublishLiveEvent.vue';

const props = defineProps({
    fontBase: { type: String, required: true },
    languages: { type: Array, default: () => [] },
});

const pageLang = document.documentElement.lang || 'en';
const NUDGE_KEY = 'es-flyer-maker:nudged';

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
// Until a start is picked, the stage shows an example and nothing is saved.
const isExample = ref(!first.saved);
const choosing = ref(!first.saved);
const recent = ref(store() ? readRecent(store()) : []);
const agenda = ref(store() ? readAgenda(store()) : null);
const tab = ref('details');

const assets = shallowRef({ photo: null, logo: null });
const photoPreview = ref('');
const logoPreview = ref('');
// A flyer reopened from Recent had a photo, which is not kept with it.
const photoMissing = ref(false);
const adjusting = ref(false);
const busy = ref(false);
const moreOpen = ref(false);
const dateInput = ref(null);
const photoInput = ref(null);
const logoInput = ref(null);
const publisher = ref(null);
const fontsReady = ref(0);
const shareable = ref(false);
let picker = null;
let saveTimer = null;
let fontTimer = null;

const languageOptions = computed(() => {
    let names = null;
    try {
        names = new Intl.DisplayNames([pageLang], { type: 'language' });
    } catch (e) {
        names = null;
    }

    return props.languages.map((code) => ({ code, label: names ? names.of(code) : code }));
});
const current = computed(() => SIZES[state.size] || SIZES.square);
const printing = computed(() => isPrint(state.size));
const primaryLabel = computed(() => (printing.value ? 'Download PDF' : 'Download PNG'));
const qrPossible = computed(() => Boolean(qrTarget(state.link)));
const allText = computed(() => [state.title, state.tagline, state.when, state.venue, state.address, state.online, state.price, state.line, state.host, state.link].join(' '));
const moreFilled = computed(() => [state.line, state.host, state.when].filter((v) => String(v || '').trim()).length + (state.lang !== 'auto' ? 1 : 0));

/* What the stage shows: a template or a design being pointed at, or the flyer. */
const hoverTemplate = ref(null);
const hoverDesign = ref(null);
const hoverCache = {};
const previewState = computed(() => {
    if (hoverTemplate.value) {
        const key = `${hoverTemplate.value}|${state.size}|${state.lang}`;
        hoverCache[key] ||= templateState(hoverTemplate.value, state);

        return hoverCache[key] || state;
    }
    if (hoverDesign.value && hoverDesign.value !== state.design) {
        return { ...state, design: hoverDesign.value };
    }

    return state;
});
const previewAssets = computed(() => (hoverTemplate.value ? { photo: null, logo: assets.value.logo } : assets.value));
const previewBadge = computed(() => {
    if (hoverTemplate.value) {
        return `Template: ${findTemplate(hoverTemplate.value)?.name || ''}`;
    }

    return isExample.value ? 'Example' : '';
});
const description = computed(() => describeFlyer(previewState.value, pageLang));
const panning = computed(() => adjusting.value && Boolean(assets.value.photo) && !hoverTemplate.value);

/* Saving ------------------------------------------------------------ */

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

function saveImages() {
    try {
        store()?.setItem(IMAGE_KEY, JSON.stringify({ photo: photoPreview.value || '', logo: logoPreview.value || '' }));

        return true;
    } catch (e) {
        return false;
    }
}

function saveRecent(list) {
    recent.value = list;
    if (store()) {
        writeRecent(store(), list);
    }
}

/* Messages ---------------------------------------------------------- */

const { toast, say, runToastAction, dismiss: dismissToast } = useToast();

function focusById(id) {
    nextTick(() => document.getElementById(id)?.focus());
}

/* Fonts ------------------------------------------------------------- */

/** Loads the faces the chosen design needs first, then every other design's, for the thumbnails. */
async function ensureFonts() {
    const text = allText.value;
    const firstFaces = await loadPairing(props.fontBase, pairingFor(state.design, state.fonts), text);
    if (firstFaces) {
        resetMeasurements();
        fontsReady.value++;
    }
    const rest = await Promise.all(DESIGNS.map((d) => loadPairing(props.fontBase, pairingFor(d.id, state.fonts), text)));
    if (rest.some(Boolean)) {
        resetMeasurements();
        fontsReady.value++;
    }
}

watch(() => [allText.value, state.design, state.fonts], () => {
    clearTimeout(fontTimer);
    fontTimer = setTimeout(ensureFonts, 250);
});

/* Pictures ---------------------------------------------------------- */

async function choosePicture(event, kind) {
    const file = event.target.files && event.target.files[0];
    event.target.value = '';
    if (!file) {
        return;
    }
    if (!/^image\//.test(file.type || 'image/')) {
        say('That file is not a picture. Choose a JPG, PNG or WebP file.');

        return;
    }
    busy.value = true;
    try {
        const canvas = await loadPicture(file, kind === 'photo' ? LIMITS.PHOTO_MAX : LIMITS.LOGO_MAX);
        if (kind === 'photo') {
            assets.value = { ...assets.value, photo: photoAsset(canvas) };
            photoPreview.value = storedCopy(canvas, 'photo');
            photoMissing.value = false;
            state.focusX = 0.5;
            state.focusY = 0.5;
            state.zoom = 1;
        } else {
            assets.value = { ...assets.value, logo: logoAsset(canvas) };
            logoPreview.value = storedCopy(canvas, 'logo');
        }
        const kept = saveImages();
        const lost = kept ? '' : ' It is too large to keep in this browser, so it will be gone after a reload.';
        say(kind === 'photo' ? `Photo added.${lost} Press Adjust to choose what stays in view.` : `Logo added.${lost}`);
    } catch (e) {
        say('That picture could not be opened. Try a JPG or PNG file.');
    } finally {
        busy.value = false;
    }
}

function removePicture(kind) {
    if (kind === 'photo') {
        assets.value = { ...assets.value, photo: null };
        photoPreview.value = '';
        adjusting.value = false;
    } else {
        assets.value = { ...assets.value, logo: null };
        logoPreview.value = '';
    }
    saveImages();
    say(kind === 'photo' ? 'Photo removed.' : 'Logo removed.');
}

async function restoreImages() {
    let saved = null;
    try {
        saved = JSON.parse(store()?.getItem(IMAGE_KEY) || 'null');
    } catch (e) {
        saved = null;
    }
    if (!saved || isExample.value) {
        return;
    }
    const next = { ...assets.value };
    if (typeof saved.photo === 'string' && saved.photo.startsWith('data:image/')) {
        try {
            next.photo = photoAsset(await loadPicture(saved.photo, LIMITS.PHOTO_MAX));
            photoPreview.value = saved.photo;
        } catch (e) {
            next.photo = null;
        }
    }
    if (typeof saved.logo === 'string' && saved.logo.startsWith('data:image/')) {
        try {
            next.logo = logoAsset(await loadPicture(saved.logo, LIMITS.LOGO_MAX));
            logoPreview.value = saved.logo;
        } catch (e) {
            next.logo = null;
        }
    }
    assets.value = next;
}

/** Dragging the big flyer while Adjust is open moves the photo under it. */
function panPhoto({ dx, dy }) {
    const p = assets.value.photo;
    const S = current.value;
    if (!p) {
        return;
    }
    const crop = coverCrop(p.width, p.height, S.w, S.h, state.focusX, state.focusY, state.zoom);
    const fx = crop.sw / p.width;
    const fy = crop.sh / p.height;
    const move = (v, d, f) => (f >= 1 ? v : Math.round(Math.min(1 - f / 2, Math.max(f / 2, v - d * f)) * 1000) / 1000);
    // The point in view only moves the crop between half the visible share and the far edge.
    state.focusX = move(Math.min(1 - fx / 2, Math.max(fx / 2, state.focusX)), dx, fx);
    state.focusY = move(Math.min(1 - fy / 2, Math.max(fy / 2, state.focusY)), dy, fy);
}

/* Starting a flyer -------------------------------------------------- */

function syncPicker() {
    picker?.setDate(state.date || null, false);
}

function snapshot() {
    return {
        state: JSON.parse(JSON.stringify(state)),
        recent: recent.value.slice(),
        example: isExample.value,
        assets: assets.value,
        photo: photoPreview.value,
        missing: photoMissing.value,
    };
}

function restore(before) {
    Object.assign(state, cleanState(before.state));
    saveRecent(before.recent);
    isExample.value = before.example;
    choosing.value = before.example;
    assets.value = { ...assets.value, photo: before.assets.photo };
    photoPreview.value = before.photo;
    photoMissing.value = before.missing;
    saveImages();
    syncPicker();
}

/**
 * Replaces the flyer being edited. The one it replaces is put aside in Recent, and when it had
 * anything in it the visitor gets an Undo. The photo belonged to that flyer and goes with it; the
 * logo is usually the organizer's own, so it stays for the next one.
 */
function startWith(next, message, base = recent.value) {
    const before = snapshot();
    const lose = !isExample.value && hasContent(state);
    saveRecent(lose ? keep(base, state, Date.now(), { photo: Boolean(photoPreview.value) }) : base);
    Object.assign(state, cleanState(next));
    if (photoPreview.value) {
        assets.value = { ...assets.value, photo: null };
        photoPreview.value = '';
        saveImages();
    }
    photoMissing.value = false;
    adjusting.value = false;
    isExample.value = false;
    choosing.value = false;
    hoverTemplate.value = null;
    tab.value = 'details';
    syncPicker();
    if (lose) {
        say(message, () => restore(before));
    } else {
        say(message);
    }
}

function startBlank() {
    startWith(emptyState(state), 'Started a new flyer.');
    focusById('fm-title');
}

function startTemplate(id) {
    const next = templateState(id, state);
    if (!next) {
        return;
    }
    startWith(next, `Started from the ${findTemplate(id).name} template. Change anything you like.`);
    focusById('fm-title');
}

function startFromAgenda() {
    const saved = readAgenda(store());
    if (!saved) {
        agenda.value = null;

        return;
    }
    startWith(flyerFromAgenda(saved, state), 'Started from your agenda. Check the details, then make it yours.');
    focusById('fm-title');
}

function onStart(id) {
    if (id === 'agenda') {
        startFromAgenda();
    } else {
        startBlank();
    }
}

function continueRecent(id) {
    const item = recent.value.find((r) => r.id === id);
    if (!item) {
        return;
    }
    startWith(item.state, `Opened ${recentLabel(item)}.`, without(recent.value, id));
    photoMissing.value = Boolean(item.meta?.photo);
}

const starts = computed(() => [
    { id: 'blank', title: 'Blank flyer', sub: 'Start from scratch', icon: 'plus' },
    ...(agenda.value ? [{ id: 'agenda', title: 'From your agenda', sub: agenda.value.name.trim(), icon: 'agenda' }] : []),
]);
const recentItems = computed(() => recent.value.map((item) => ({ id: item.id, label: recentLabel(item), at: item.at })));

function newFlyer() {
    hoverTemplate.value = null;
    agenda.value = store() ? readAgenda(store()) : null;
    choosing.value = true;
    tab.value = 'details';
    nextTick(() => document.querySelector('#fm-details [data-start="blank"]')?.focus());
}

function backToFlyer() {
    choosing.value = false;
    hoverTemplate.value = null;
    focusById('fm-new');
}

/* The size ---------------------------------------------------------- */

function pickSize(chip) {
    state.size = sizeOf(chip, state.paper);
}

function setPaper(paper) {
    state.paper = paper;
    if (isPrint(state.size)) {
        state.size = paper;
    }
}

/* What to do with it ------------------------------------------------ */

const moreItems = computed(() => [
    printing.value
        ? { id: 'png', label: 'PNG of this page', hint: `A picture, ${current.value.w} × ${current.value.h} pixels` }
        : { id: 'print', label: 'Print or PDF', hint: 'This size, on a sheet of paper' },
    { id: 'caption', label: 'Copy caption', hint: 'Name, date, place, price and link, for a post' },
    { id: 'publish', label: 'Publish as a live event', hint: 'A free event page people can follow' },
]);

function exampleNote(what) {
    if (isExample.value) {
        say(`This is the example. Pick how to start, then ${what} your own.`);

        return true;
    }

    return false;
}

/** The nudge after a first download, once per browser. Answers whether it was shown. */
function nudge() {
    if (isExample.value || store()?.getItem(NUDGE_KEY)) {
        return false;
    }
    try {
        store()?.setItem(NUDGE_KEY, '1');
    } catch (e) {
        // Without storage the nudge may come again; that is all.
    }
    say('Done. Next: publish it as a free event page, and its link can be your QR code.', () => publisher.value?.publish(), 'Publish');

    return true;
}

async function downloadImage(size = state.size) {
    busy.value = true;
    try {
        await ensureFonts();
        const ok = await downloadPng(state, assets.value, pageLang, size);
        const S = SIZES[size];
        if (!ok) {
            say('Your browser could not make the PNG. Try Print or PDF from More instead.');
        } else if (isExample.value) {
            say('Downloaded the example. Pick how to start, then download your own.');
        } else if (!nudge()) {
            say(`Downloaded the flyer as a PNG, ${S.w} by ${S.h} pixels.`);
        }
    } finally {
        busy.value = false;
    }
}

async function printPage() {
    busy.value = true;
    say(isExample.value ? 'This is the example. Pick how to start, then print your own.' : 'In the print window, choose Save as PDF as the printer.');
    try {
        await ensureFonts();
        await printFlyer(state, assets.value, pageLang, document.getElementById('fm-print-root'));
        if (printing.value) {
            nudge();
        }
    } finally {
        busy.value = false;
    }
}

function primary() {
    if (printing.value) {
        printPage();
    } else {
        downloadImage();
    }
}

async function share() {
    if (exampleNote('share')) {
        return;
    }
    busy.value = true;
    try {
        await ensureFonts();
        const file = await flyerFile(state, assets.value, pageLang, printing.value ? 'square' : state.size);
        if (!file) {
            say('Your browser could not make the picture. Download it instead.');

            return;
        }
        await navigator.share({ files: [file], title: state.title.trim() || 'Event flyer' });
    } catch (e) {
        if (e?.name !== 'AbortError') {
            say('Your browser did not share the flyer. Download it instead.');
        }
    } finally {
        busy.value = false;
    }
}

async function copyCaption() {
    const done = await copyText(caption(state, pageLang));
    say(done ? 'Copied the caption. Paste it under your post or into a message.' : 'Your browser did not allow copying.');
}

function onMore(id) {
    fullPreview.value = false;
    if (id === 'png') {
        downloadImage();
    } else if (id === 'print') {
        printPage();
    } else if (id === 'caption') {
        copyCaption();
    } else if (id === 'publish') {
        if (!exampleNote('publish')) {
            publisher.value?.publish();
        }
    }
}

/* Publish ----------------------------------------------------------- */

function publishUrl() {
    return document.getElementById('event-flyer-maker')?.dataset.publishUrl || '/event-flyer-maker/publish';
}

function publishCheck() {
    return canPublish(state) ? '' : 'Give the event a name first, then publish.';
}

async function publish(honeypot) {
    busy.value = true;
    try {
        await ensureFonts();

        return await publishFlyer(publishUrl(), state, assets.value, pageLang, honeypot);
    } finally {
        busy.value = false;
    }
}

/* The phone --------------------------------------------------------- */

const maker = ref(null);
const bar = ref(null);
const { narrow, keyboard, fullPreview, barShown } = useToolPhone({ maker, bar, fullClass: 'fm-full-open', closeId: 'fm-full-close' });

function showTab(name) {
    tab.value = name;
    fullPreview.value = false;
}

/* The stage's height, from a laptop up ------------------------------ */

/**
 * The column beside the panel is sticky, under the header. It is as tall as the part of the window
 * it can have: from where it starts (or the header, once it sticks) to the foot of the window, so
 * the flyer fitted into it is whole at the top of the page as well as while it sticks. Near the end
 * of a long panel it shortens with the panel (down to COLUMN_MIN), so it stays stuck, and whole,
 * while the last fields are filled in. The panel's height does not depend on the column's, so this
 * cannot feed back on itself.
 */
const STICK_TOP = 80;
const COLUMN_MIN = 440;
const panel = ref(null);
const columnHeight = ref(0);
let columnFrame = 0;

function measureColumn() {
    window.cancelAnimationFrame(columnFrame);
    columnFrame = window.requestAnimationFrame(() => {
        if (narrow.value || !maker.value) {
            columnHeight.value = 0;

            return;
        }
        const top = Math.max(maker.value.getBoundingClientRect().top, STICK_TOP);
        const panelBottom = panel.value ? panel.value.getBoundingClientRect().bottom : window.innerHeight;
        const room = window.innerHeight - 16 - top;
        columnHeight.value = Math.round(Math.max(240, Math.min(room, Math.max(panelBottom - top, COLUMN_MIN))));
    });
}

watch(narrow, measureColumn);

let panelObserver = null;

onMounted(() => {
    window.addEventListener('scroll', measureColumn, { passive: true });
    window.addEventListener('resize', measureColumn);
    if (typeof ResizeObserver !== 'undefined' && panel.value) {
        // A tab, the chooser or More details changes how long the panel is.
        panelObserver = new ResizeObserver(() => measureColumn());
        panelObserver.observe(panel.value);
    }
    measureColumn();
});

onBeforeUnmount(() => {
    panelObserver?.disconnect();
    window.removeEventListener('scroll', measureColumn);
    window.removeEventListener('resize', measureColumn);
    window.cancelAnimationFrame(columnFrame);
});

/* The tabs ---------------------------------------------------------- */

// A tab opens at its top: a short Design tab must not leave the page scrolled past it.
watch(tab, () => {
    hoverDesign.value = null;
    nextTick(() => {
        const top = maker.value?.getBoundingClientRect().top;
        if (top !== undefined && top < 64) {
            window.scrollTo({ top: window.scrollY + top - 72 });
        }
    });
});

function onTabKey(event) {
    if (['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) {
        event.preventDefault();
        tab.value = tab.value === 'details' ? 'design' : 'details';
        focusById(`fm-tab-${tab.value}`);
    }
}

/* Start ------------------------------------------------------------- */

onMounted(async () => {
    shareable.value = canShareFiles();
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
                instance.altInput.id = 'fm-date';
            },
            onChange: (selected, str) => {
                state.date = str;
            },
        });
    }
    await restoreImages();
    await ensureFonts();
});

onBeforeUnmount(() => {
    picker?.destroy();
});

const field = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500 dark:[color-scheme:dark]';
const label = 'mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300';
const optional = 'font-normal text-gray-500 dark:text-gray-400';
const quietButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-3.5 py-2 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-60 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
const textButton = 'inline-flex min-h-[44px] items-center px-1.5 text-sm font-semibold text-[#2f5fd0] underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-60 dark:text-[#9bb8ff]';
const inlineLink = '-my-3 inline-flex items-center py-3 text-xs font-semibold text-[#2f5fd0] underline-offset-4 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-[#9bb8ff]';
const card = 'rounded-3xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6 lg:p-5 min-[1440px]:p-6';
const tabClass = (on) => ['flex min-h-[44px] flex-1 items-center justify-center gap-2 rounded-xl text-sm font-semibold transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA]', on ? 'bg-white text-gray-900 shadow-sm dark:bg-white/15 dark:text-white' : 'text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white'];
const stepClass = (on) => ['inline-flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold', on ? 'bg-[#2f5fd0] text-white' : 'bg-gray-300 text-gray-700 dark:bg-white/20 dark:text-gray-200'];
const thumb = 'h-11 w-11 shrink-0 rounded-lg object-cover ring-1 ring-black/10 dark:ring-white/15';
</script>

<template>
    <div>
    <div ref="maker" :class="['grid grid-cols-1 gap-4 lg:grid-cols-[400px_minmax(0,1fr)] lg:gap-6 min-[1440px]:grid-cols-[480px_minmax(0,1fr)]', barShown ? 'pb-20' : '']">
        <!-- The flyer: beside the panel from a laptop up, pinned small at the top on a phone -->
        <section id="fm-preview" aria-labelledby="fm-preview-title"
            class="min-w-0 max-lg:sticky max-lg:top-16 max-lg:z-30 max-lg:-mx-4 max-lg:border-b max-lg:border-gray-200 max-lg:bg-gray-100 max-lg:dark:border-white/10 max-lg:dark:bg-[#101016] sm:max-lg:-mx-6 lg:sticky lg:top-20 lg:col-start-2 lg:row-start-1 lg:flex lg:h-[calc(100vh-96px)] lg:flex-col"
            :style="columnHeight ? { height: `${columnHeight}px` } : null">
            <h2 id="fm-preview-title" class="sr-only">Your flyer</h2>
            <div class="max-lg:hidden">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <SizeChips :size="state.size" :paper="state.paper" name="fm-size" @pick="pickSize" />
                    <ActionBar :more="moreItems" :primary-label="primaryLabel" :share="shareable && !isExample" :busy="busy" :busy-share="busy"
                        menu-id="fm-more-menu" menu-label="More ways to use the flyer" @primary="primary" @share="share" @more="onMore" />
                </div>
                <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Saved in this browser. Nothing leaves it unless you publish.</p>
            </div>
            <div class="relative min-h-0 bg-gray-100 dark:bg-black/40 lg:mt-2 lg:flex-1 lg:rounded-2xl lg:ring-1 lg:ring-black/[0.04] lg:dark:ring-white/[0.06]"
                :style="narrow ? { height: keyboard ? '120px' : '36vh' } : null">
                <FlyerStage :state="previewState" :assets="previewAssets" :page-lang="pageLang" :tick="fontsReady" :label="description" :gap="narrow ? 10 : 16"
                    :pan="panning" @pan="panPhoto" />
                <span v-if="previewBadge" class="pointer-events-none absolute end-3 top-3 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900 shadow-sm dark:bg-amber-400/90 dark:text-amber-950">{{ previewBadge }}</span>
                <span v-if="panning" class="pointer-events-none absolute bottom-2 start-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-gray-900/80 px-3 py-1 text-xs font-semibold text-white shadow rtl:translate-x-1/2 dark:bg-white/90 dark:text-gray-900">Drag to move the photo</span>
                <button v-if="narrow && !panning" type="button" class="absolute inset-0 flex items-end justify-center pb-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4E81FA]" aria-label="See the flyer full screen" @click="fullPreview = true">
                    <span class="absolute bottom-2 end-2 inline-flex h-8 w-8 items-center justify-center rounded-full bg-gray-900/75 text-white shadow dark:bg-white/90 dark:text-gray-900" aria-hidden="true">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" /></svg>
                    </span>
                </button>
            </div>
            <PublishLiveEvent v-if="!isExample && !narrow" ref="publisher" class="mt-0.5"
                lead="Creates a free event page people can follow; we'll bring your flyer and details in."
                note="This sends your flyer, as a picture, and its details to Event Schedule, where you sign up or log in to finish (free). Nothing else you type or choose here is sent to us."
                :check="publishCheck" :publish="publish" @say="say" />
        </section>

        <!-- The panel: Details and Design -->
        <div ref="panel" class="min-w-0 lg:col-start-1 lg:row-start-1 lg:min-h-[calc(100vh-96px)]">
            <div class="max-lg:hidden lg:sticky lg:top-16 lg:z-20 lg:-mt-4 lg:bg-white lg:pb-3 lg:pt-4 lg:dark:bg-[#0a0a0f]">
                <div role="tablist" aria-label="Make your flyer" class="flex gap-1 rounded-2xl bg-gray-100 p-1 dark:bg-white/[0.06]" @keydown="onTabKey">
                    <button id="fm-tab-details" type="button" role="tab" :aria-selected="tab === 'details' ? 'true' : 'false'" aria-controls="fm-details" :tabindex="tab === 'details' ? 0 : -1" :class="tabClass(tab === 'details')" @click="tab = 'details'">
                        <span :class="stepClass(tab === 'details')" aria-hidden="true">1</span> Details
                    </button>
                    <button id="fm-tab-design" type="button" role="tab" :aria-selected="tab === 'design' ? 'true' : 'false'" aria-controls="fm-design" :tabindex="tab === 'design' ? 0 : -1" :class="tabClass(tab === 'design')" @click="tab = 'design'">
                        <span :class="stepClass(tab === 'design')" aria-hidden="true">2</span> Design
                    </button>
                </div>
            </div>

            <!-- 1 Details -->
            <section v-show="tab === 'details'" id="fm-details" role="tabpanel" aria-labelledby="fm-tab-details" :class="card">
                <StartChooser v-if="choosing" title="Start your flyer" heading-id="fm-start-title" :starts="starts" :templates="TEMPLATES" :recent="recentItems"
                    recent-title="Your recent flyers" :current="isExample ? '' : (state.title.trim() || 'your flyer')"
                    @start="onStart" @template="startTemplate" @continue="continueRecent" @hover="hoverTemplate = $event" @cancel="backToFlyer" />

                <div v-show="!choosing">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-xl font-bold text-gray-900 dark:text-white">Your flyer</h2>
                        <button id="fm-new" type="button" :class="quietButton" @click="newFlyer">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            New flyer
                        </button>
                    </div>

                    <div class="mt-4 space-y-3">
                        <div>
                            <label for="fm-title" :class="label">Event name</label>
                            <input id="fm-title" v-model="state.title" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Midnight Jazz Session" :class="field">
                        </div>
                        <div>
                            <label for="fm-tagline" :class="label">Tagline <span :class="optional">(optional)</span></label>
                            <input id="fm-tagline" v-model="state.tagline" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="One line on what it is" :class="field">
                        </div>

                        <div class="grid grid-cols-2 gap-x-2 gap-y-3 sm:grid-cols-3 lg:grid-cols-2 min-[1440px]:grid-cols-3">
                            <div class="col-span-2 sm:col-span-1 lg:col-span-2 min-[1440px]:col-span-1">
                                <label for="fm-date" :class="label">Date</label>
                                <input ref="dateInput" id="fm-date" type="text" placeholder="Pick a date" :class="field">
                            </div>
                            <div>
                                <label for="fm-start" :class="label">Starts</label>
                                <input id="fm-start" v-model="state.start" type="time" step="300" :class="field.replace('px-3', 'px-2')">
                            </div>
                            <div>
                                <label for="fm-end" :class="label">Ends <span :class="optional">(optional)</span></label>
                                <input id="fm-end" v-model="state.end" type="time" step="300" :class="field.replace('px-3', 'px-2')">
                            </div>
                        </div>

                        <div v-if="state.mode === 'online'">
                            <div class="mb-1 flex items-baseline justify-between gap-2">
                                <label for="fm-online" class="text-sm font-medium text-gray-700 dark:text-gray-300">Where to watch</label>
                                <button type="button" :class="inlineLink" data-mode="venue" @click="state.mode = 'venue'; focusById('fm-venue')">In person?</button>
                            </div>
                            <input id="fm-online" v-model="state.online" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Online, on Zoom" :class="field">
                        </div>
                        <div v-else class="grid grid-cols-1 gap-x-2 gap-y-3 sm:grid-cols-2">
                            <div>
                                <div class="mb-1 flex items-baseline justify-between gap-2">
                                    <label for="fm-venue" class="text-sm font-medium text-gray-700 dark:text-gray-300">Venue</label>
                                    <button type="button" :class="inlineLink" data-mode="online" @click="state.mode = 'online'; focusById('fm-online')">Online event?</button>
                                </div>
                                <input id="fm-venue" v-model="state.venue" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="The Blue Room" :class="field">
                            </div>
                            <div>
                                <label for="fm-address" :class="label">Address <span :class="optional">(optional)</span></label>
                                <input id="fm-address" v-model="state.address" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="214 Harbor Street" :class="field">
                            </div>
                        </div>

                        <div>
                            <label for="fm-price" :class="label">Price <span :class="optional">(optional)</span></label>
                            <div class="relative">
                                <input id="fm-price" v-model="state.price" type="text" maxlength="80" dir="auto" autocomplete="off" placeholder="$15, or Free" :class="[field, 'pe-20']">
                                <button type="button" data-free
                                    :class="['absolute end-1.5 top-1/2 inline-flex h-9 -translate-y-1/2 items-center rounded-lg border px-3 text-xs font-semibold transition-all duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA]', state.price.trim().toLowerCase() === 'free' ? 'border-[#4E81FA] bg-blue-50 text-[#1f47a8] dark:bg-blue-500/15 dark:text-white' : 'border-gray-200 bg-gray-50 text-gray-700 hover:border-[#4E81FA] hover:text-[#2f5fd0] dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-200']"
                                    :aria-pressed="state.price.trim().toLowerCase() === 'free' ? 'true' : 'false'" @click="state.price = 'Free'">Free</button>
                            </div>
                        </div>

                        <div>
                            <label for="fm-link" :class="label">Link for tickets <span :class="optional">(optional)</span></label>
                            <input id="fm-link" v-model="state.link" type="text" maxlength="300" dir="ltr" autocomplete="off" inputmode="url" placeholder="yourname.eventschedule.com" :class="field">
                            <div v-if="qrPossible" class="mt-1.5 flex min-h-[44px] items-center gap-3">
                                <button id="fm-qr" type="button" role="switch" :aria-checked="state.qr ? 'true' : 'false'"
                                    :class="['relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 dark:focus-visible:ring-offset-[#0a0a0f]', state.qr ? 'bg-[#2f5fd0]' : 'bg-gray-300 dark:bg-white/20']"
                                    @click="state.qr = !state.qr">
                                    <span :class="['pointer-events-none inline-block h-5 w-5 translate-y-0.5 rounded-full bg-white shadow transition-transform duration-200', state.qr ? 'translate-x-[1.375rem] rtl:-translate-x-[1.375rem]' : 'translate-x-0.5 rtl:-translate-x-0.5']" aria-hidden="true"></span>
                                </button>
                                <label for="fm-qr" class="cursor-pointer text-sm font-medium text-gray-800 dark:text-gray-200">Add a QR code</label>
                            </div>
                        </div>

                        <!-- Pictures -->
                        <div>
                            <p :class="label">Pictures <span :class="optional">(optional)</span></p>
                            <input ref="photoInput" id="fm-photo" type="file" accept="image/*" class="sr-only" tabindex="-1" aria-hidden="true" @change="choosePicture($event, 'photo')">
                            <input ref="logoInput" id="fm-logo" type="file" accept="image/*" class="sr-only" tabindex="-1" aria-hidden="true" @change="choosePicture($event, 'logo')">
                            <div class="space-y-2">
                                <div v-if="photoPreview" class="flex items-center gap-2 rounded-xl border border-gray-200 p-1.5 pe-1 dark:border-white/10" data-picture="photo">
                                    <img :src="photoPreview" alt="" :class="thumb">
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-gray-900 dark:text-white">Photo</span>
                                    <button type="button" :class="textButton" :aria-expanded="adjusting ? 'true' : 'false'" aria-controls="fm-adjust" @click="adjusting = !adjusting">{{ adjusting ? 'Done' : 'Adjust' }}</button>
                                    <button type="button" :class="textButton" :disabled="busy" aria-label="Change the photo" @click="photoInput.click()">Change</button>
                                    <button type="button" :class="textButton" aria-label="Remove the photo" @click="removePicture('photo')">Remove</button>
                                </div>
                                <PhotoAdjust v-if="photoPreview && adjusting" id="fm-adjust" :src="photoPreview" :state="state" />
                                <div v-if="logoPreview" class="flex items-center gap-2 rounded-xl border border-gray-200 p-1.5 pe-1 dark:border-white/10" data-picture="logo">
                                    <img :src="logoPreview" alt="" :class="[thumb, 'bg-[repeating-conic-gradient(#e5e7eb_0_25%,#fff_0_50%)] bg-[length:10px_10px] object-contain p-0.5']">
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium text-gray-900 dark:text-white">Logo</span>
                                    <button type="button" :class="textButton" :disabled="busy" aria-label="Change the logo" @click="logoInput.click()">Change</button>
                                    <button type="button" :class="textButton" aria-label="Remove the logo" @click="removePicture('logo')">Remove</button>
                                </div>
                                <div v-if="!photoPreview || !logoPreview" class="flex flex-wrap gap-2">
                                    <button v-if="!photoPreview" type="button" :class="quietButton" :disabled="busy" data-add="photo" @click="photoInput.click()">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg>
                                        {{ photoMissing ? 'Add the photo again' : 'Add photo' }}
                                    </button>
                                    <button v-if="!logoPreview" type="button" :class="quietButton" :disabled="busy" data-add="logo" @click="logoInput.click()">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6Z" /></svg>
                                        Add logo
                                    </button>
                                </div>
                                <p v-if="photoMissing && !photoPreview" class="text-xs text-gray-600 dark:text-gray-400">This flyer had a photo. Pictures are kept for the flyer you are working on only.</p>
                            </div>
                        </div>

                        <!-- More details -->
                        <div class="rounded-2xl border border-gray-200 dark:border-white/10">
                            <button id="fm-more-details" type="button" :aria-expanded="moreOpen ? 'true' : 'false'" aria-controls="fm-more-details-body"
                                class="flex min-h-[52px] w-full items-center justify-between gap-3 rounded-2xl px-4 py-2 text-start transition-colors duration-200 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#4E81FA] dark:hover:bg-white/[0.04]"
                                @click="moreOpen = !moreOpen">
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">More details</span>
                                    <span v-if="!moreOpen" class="block truncate text-xs text-gray-600 dark:text-gray-400">{{ moreFilled ? `${moreFilled} filled in` : 'A short line, the host, the date in your own words' }}</span>
                                </span>
                                <svg :class="['h-5 w-5 shrink-0 text-gray-500 transition-transform duration-200', moreOpen ? 'rotate-180' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                            </button>
                            <div v-show="moreOpen" id="fm-more-details-body" role="region" aria-labelledby="fm-more-details" class="space-y-3 px-4 pb-4 pt-1">
                                <div>
                                    <label for="fm-line" :class="label">A short line</label>
                                    <input id="fm-line" v-model="state.line" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Doors 7:30 PM. All ages." :class="field">
                                </div>
                                <div>
                                    <label for="fm-host" :class="label">Host or organizer</label>
                                    <input id="fm-host" v-model="state.host" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Harbor Arts Collective" :class="field">
                                </div>
                                <div>
                                    <label for="fm-when" :class="label">Write the date yourself</label>
                                    <input id="fm-when" v-model="state.when" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Every Friday in June, 8 PM" aria-describedby="fm-when-hint" :class="field">
                                    <p id="fm-when-hint" class="mt-1 text-xs text-gray-500 dark:text-gray-400">Replaces the date and times.</p>
                                </div>
                                <div>
                                    <label for="fm-lang" :class="label">Language of the date</label>
                                    <select id="fm-lang" v-model="state.lang" :class="field">
                                        <option value="auto">Default</option>
                                        <option v-for="l in languageOptions" :key="l.code" :value="l.code">{{ l.label }}</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <PublishLiveEvent v-if="!isExample && narrow" ref="publisher" class="mt-4 border-t border-gray-200 pt-2 dark:border-white/10"
                        lead="Creates a free event page people can follow; we'll bring your flyer and details in."
                        note="This sends your flyer, as a picture, and its details to Event Schedule, where you sign up or log in to finish (free). Nothing else you type or choose here is sent to us."
                        :check="publishCheck" :publish="publish" @say="say" />
                </div>
            </section>

            <!-- 2 Design -->
            <section v-show="tab === 'design'" id="fm-design" role="tabpanel" aria-labelledby="fm-tab-design" :class="card">
                <div class="mb-5 lg:hidden">
                    <p :class="label">Size</p>
                    <SizeChips :size="state.size" :paper="state.paper" name="fm-size-phone" @pick="pickSize" />
                </div>
                <DesignPanel :state="state" :assets="assets" :page-lang="pageLang" :tick="fontsReady" :font-base="fontBase" :active="tab === 'design'"
                    @hover-design="hoverDesign = $event" @paper="setPaper" />
            </section>
        </div>
    </div>

        <Teleport to="body">
            <!-- The phone's whole flyer, with what to do with it -->
            <div v-if="fullPreview" class="fixed inset-0 z-[70] flex flex-col bg-gray-100 dark:bg-[#0b0b10]" role="dialog" aria-modal="true" aria-labelledby="fm-full-title" :style="{ height: '100dvh' }">
                <div class="flex items-center justify-between gap-2 border-b border-gray-200 bg-white px-3 py-1.5 dark:border-white/10 dark:bg-[#121219]">
                    <h2 id="fm-full-title" class="ps-1 text-base font-bold text-gray-900 dark:text-white">Your flyer</h2>
                    <button id="fm-full-close" type="button" class="inline-flex min-h-[44px] items-center gap-1 rounded-xl px-3 text-sm font-semibold text-gray-800 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-100 dark:hover:bg-white/10" @click="fullPreview = false">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        Close
                    </button>
                </div>
                <div class="relative min-h-0 flex-1">
                    <FlyerStage :state="state" :assets="assets" :page-lang="pageLang" :tick="fontsReady" :label="description" :gap="12" />
                    <span v-if="isExample" class="pointer-events-none absolute end-3 top-3 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900 shadow-sm dark:bg-amber-400/90 dark:text-amber-950">Example</span>
                </div>
                <div class="space-y-2 border-t border-gray-200 bg-white px-3 pt-2 dark:border-white/10 dark:bg-[#121219]" :style="{ paddingBottom: 'max(0.5rem, env(safe-area-inset-bottom))' }">
                    <SizeChips :size="state.size" :paper="state.paper" name="fm-size-full" @pick="pickSize" />
                    <ActionBar up :more="moreItems" :primary-label="primaryLabel" :share="shareable && !isExample" :busy="busy" :busy-share="busy"
                        menu-id="fm-more-menu-full" menu-label="More ways to use the flyer" @primary="primary" @share="share" @more="onMore" />
                    <p class="text-xs text-gray-500 dark:text-gray-400">Saved in this browser. Nothing leaves it unless you publish.</p>
                </div>
            </div>

            <!-- The phone's bar: Details, Design and the download -->
            <div v-if="barShown && !fullPreview" ref="bar" class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 px-3 pt-2 backdrop-blur dark:border-white/10 dark:bg-[#0f0f15]/95 lg:hidden"
                :style="{ paddingBottom: 'max(0.5rem, env(safe-area-inset-bottom))' }">
                <div class="mx-auto flex max-w-xl items-center gap-2">
                    <div class="flex flex-1 gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/[0.06]" role="group" aria-label="Show">
                        <button type="button" :aria-pressed="tab === 'details' ? 'true' : 'false'" :class="tabClass(tab === 'details')" @click="showTab('details')">Details</button>
                        <button type="button" :aria-pressed="tab === 'design' ? 'true' : 'false'" :class="tabClass(tab === 'design')" @click="showTab('design')">Design</button>
                    </div>
                    <button type="button" data-bar-download :disabled="busy" class="inline-flex min-h-[48px] items-center gap-1.5 rounded-xl bg-[#2f5fd0] px-4 text-sm font-semibold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:opacity-70" @click="primary">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                        {{ primaryLabel }}
                    </button>
                </div>
            </div>

            <!-- Messages, with Undo where something was replaced -->
            <ToastMessage :toast="toast" :bottom="fullPreview ? '10.5rem' : (barShown ? '5.25rem' : '1.25rem')" @action="runToastAction" @dismiss="dismissToast" />

            <div id="fm-print-root" aria-hidden="true"></div>
        </Teleport>
    </div>
</template>
