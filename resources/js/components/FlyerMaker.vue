<script setup>
/**
 * The free event flyer and poster maker on /event-flyer-maker.
 *
 * Client-side only until the visitor presses Publish as a live event (PublishLiveEvent.vue, with
 * ../flyer-maker/publish.js), which is the one request the tool makes: it sends the flyer's
 * details and the flyer as a picture. Until then nothing typed or chosen leaves the browser, the
 * photo and the logo are read from the visitor's own disk, and the work is kept in this browser's
 * localStorage. The
 * drawing is resources/js/flyer-maker/render.js (one drawing for the preview, the thumbnails, the
 * PNG and the printed page), the state and its arithmetic ./flyer.js, the type ./fonts.js (this
 * site's own copies of the faces), the pictures and the files ./images.js.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef, watch } from 'vue';
import flatpickr from 'flatpickr';
import {
    IMAGE_KEY, STORAGE_KEY, SWATCHES, cleanState, emptyState, qrTarget, sampleState,
} from '../flyer-maker/flyer.js';
import { DESIGNS, SIZES, describeFlyer, renderFlyer, resetMeasurements } from '../flyer-maker/render.js';
import { DESIGN_PAIRING, PAIRINGS, loadPairing, pairingFor } from '../flyer-maker/fonts.js';
import {
    LIMITS, downloadPng, loadPicture, logoAsset, photoAsset, printFlyer, storedCopy,
} from '../flyer-maker/images.js';
import { canPublish, publishFlyer } from '../flyer-maker/publish.js';
import PublishLiveEvent from './PublishLiveEvent.vue';

const props = defineProps({
    fontBase: { type: String, required: true },
    languages: { type: Array, default: () => [] },
});

const pageLang = document.documentElement.lang || 'en';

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
const assets = shallowRef({ photo: null, logo: null });
const photoPreview = ref('');
const logoPreview = ref('');
const status = ref('');
const busy = ref(false);
const previewCanvas = ref(null);
const previewBox = ref(null);
const dateInput = ref(null);
const photoInput = ref(null);
const logoInput = ref(null);
const thumbs = {};
const fontsReady = ref(0);
const previewSize = ref({ w: 400, h: 400 });
let picker = null;
let saveTimer = null;
let statusTimer = null;
let fontTimer = null;
let thumbTimer = null;
let frame = 0;
let resizeObserver = null;

const sizeList = Object.entries(SIZES).map(([id, s]) => ({ id, ...s }));
const pairingList = Object.entries(PAIRINGS).map(([id, p]) => ({ id, label: p.label }));
const designLabel = (id) => DESIGNS.find((d) => d.id === id)?.label || '';
const autoFontsLabel = computed(() => `Automatic (${PAIRINGS[DESIGN_PAIRING[state.design]].label.split(':')[0]}, this design's own)`);
const languageOptions = computed(() => {
    let names = null;
    try {
        names = new Intl.DisplayNames([pageLang], { type: 'language' });
    } catch (e) {
        names = null;
    }

    return props.languages.map((code) => ({ code, label: names ? names.of(code) : code }));
});
const current = computed(() => SIZES[state.size]);
const description = computed(() => describeFlyer(state, pageLang));
const qrWanted = computed(() => Boolean(state.link.trim()));
const qrPossible = computed(() => Boolean(qrTarget(state.link)));
const allText = computed(() => [state.title, state.tagline, state.when, state.venue, state.address, state.online, state.price, state.line, state.host, state.link].join(' '));

/* Saving ------------------------------------------------------------ */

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

function saveImages() {
    try {
        localStorage.setItem(IMAGE_KEY, JSON.stringify({ photo: photoPreview.value || '', logo: logoPreview.value || '' }));

        return true;
    } catch (e) {
        return false;
    }
}

/* Messages ---------------------------------------------------------- */

function say(message) {
    status.value = '';
    clearTimeout(statusTimer);
    // A fresh write each time, so a screen reader announces the same message twice in a row.
    nextTick(() => {
        status.value = message;
        statusTimer = setTimeout(() => { status.value = ''; }, 7000);
    });
}

/* Drawing ----------------------------------------------------------- */

function fitPreview() {
    const box = previewBox.value;
    if (!box) {
        return;
    }
    const maxW = box.clientWidth;
    // Small enough that the sticky card (sizes, picture, buttons) fits the window beside the form.
    const maxH = Math.max(260, Math.min(window.innerHeight - 400, 620));
    const ratio = current.value.w / current.value.h;
    let w = maxW;
    let h = w / ratio;
    if (h > maxH) {
        h = maxH;
        w = h * ratio;
    }
    const next = { w: Math.round(w), h: Math.round(h) };
    // Only a real change: a new object every frame would wake the watcher that called this.
    if (next.w !== previewSize.value.w || next.h !== previewSize.value.h) {
        previewSize.value = next;
    }
}

function drawPreview() {
    const canvas = previewCanvas.value;
    if (!canvas) {
        return;
    }
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const { w, h } = previewSize.value;
    canvas.width = Math.round(w * dpr);
    canvas.height = Math.round(h * dpr);
    renderFlyer(canvas.getContext('2d'), {
        state, size: state.size, design: state.design, scale: canvas.width / current.value.w, assets: assets.value, pageLang,
    });
}

function drawThumbs() {
    DESIGNS.forEach((d) => {
        const canvas = thumbs[d.id];
        if (!canvas) {
            return;
        }
        const ratio = current.value.w / current.value.h;
        const w = 220;
        canvas.width = w;
        canvas.height = Math.round(w / ratio);
        renderFlyer(canvas.getContext('2d'), {
            state, size: state.size, design: d.id, scale: w / current.value.w, assets: assets.value, pageLang,
        });
    });
}

function schedule() {
    window.cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        fitPreview();
        drawPreview();
    });
    clearTimeout(thumbTimer);
    thumbTimer = setTimeout(drawThumbs, 220);
}

function setThumb(id, el) {
    if (el) {
        thumbs[id] = el;
    }
}

/** Loads the faces the chosen design needs first, then every other design's, for the thumbnails. */
async function ensureFonts() {
    const text = allText.value;
    const first = await loadPairing(props.fontBase, pairingFor(state.design, state.fonts), text);
    if (first) {
        resetMeasurements();
        fontsReady.value++;
    }
    const rest = await Promise.all(DESIGNS.map((d) => loadPairing(props.fontBase, pairingFor(d.id, state.fonts), text)));
    if (rest.some(Boolean)) {
        resetMeasurements();
        fontsReady.value++;
    }
}

watch([state, assets, fontsReady], schedule, { deep: true });
watch(previewSize, () => nextTick(drawPreview));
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
            state.focusX = 0.5;
            state.focusY = 0.5;
            state.zoom = 1;
        } else {
            assets.value = { ...assets.value, logo: logoAsset(canvas) };
            logoPreview.value = storedCopy(canvas, 'logo');
        }
        const kept = saveImages();
        say(kind === 'photo'
            ? `Photo added.${kept ? '' : ' It is too large to keep in this browser, so it will be gone after a reload.'} Click the photo below to choose what stays in view.`
            : `Logo added.${kept ? '' : ' It is too large to keep in this browser, so it will be gone after a reload.'}`);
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
    } else {
        assets.value = { ...assets.value, logo: null };
        logoPreview.value = '';
    }
    saveImages();
    say(kind === 'photo' ? 'Photo removed.' : 'Logo removed.');
}

function setFocus(event) {
    const rect = event.currentTarget.getBoundingClientRect();
    state.focusX = Math.round(Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width)) * 100) / 100;
    state.focusY = Math.round(Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height)) * 100) / 100;
}

async function restoreImages() {
    let saved = null;
    try {
        saved = JSON.parse(localStorage.getItem(IMAGE_KEY) || 'null');
    } catch (e) {
        saved = null;
    }
    if (!saved) {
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

/* Actions ----------------------------------------------------------- */

function markFree() {
    state.price = 'Free';
}

function clearAll() {
    if (!window.confirm('Clear this flyer and start a new one? This cannot be undone.')) {
        return;
    }
    Object.assign(state, emptyState(state));
    picker?.clear();
    removePictureSilently();
    say('Cleared. Start with the event name.');
    nextTick(() => document.getElementById('fm-title')?.focus());
}

function removePictureSilently() {
    assets.value = { photo: null, logo: null };
    photoPreview.value = '';
    logoPreview.value = '';
    saveImages();
}

function loadExample() {
    Object.assign(state, { ...sampleState(), design: state.design, size: state.size, accent: state.accent, fonts: state.fonts });
    picker?.setDate(state.date, false);
    say('The example flyer is back.');
}

async function download() {
    busy.value = true;
    try {
        await ensureFonts();
        const ok = await downloadPng(state, assets.value, pageLang);
        say(ok
            ? `Downloaded the ${designLabel(state.design)} flyer as a PNG, ${current.value.w} by ${current.value.h} pixels.`
            : 'Your browser could not make the PNG. Try Print or save as PDF instead.');
    } finally {
        busy.value = false;
    }
}

async function print() {
    busy.value = true;
    try {
        await ensureFonts();
        await printFlyer(state, assets.value, pageLang, document.getElementById('fm-print-root'));
    } finally {
        busy.value = false;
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

/* Start ------------------------------------------------------------- */

onMounted(async () => {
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
                instance.altInput.setAttribute('aria-describedby', 'fm-date-hint');
            },
            onChange: (selected, str) => {
                state.date = str;
            },
        });
    }
    if (typeof ResizeObserver !== 'undefined' && previewBox.value) {
        resizeObserver = new ResizeObserver(() => schedule());
        resizeObserver.observe(previewBox.value);
    }
    schedule();
    await restoreImages();
    await ensureFonts();
    schedule();
});

onBeforeUnmount(() => {
    picker?.destroy();
    resizeObserver?.disconnect();
    window.cancelAnimationFrame(frame);
});

const field = 'block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500 dark:[color-scheme:dark]';
const label = 'mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300';
const hint = 'mt-1 text-xs text-gray-500 dark:text-gray-400';
const optional = 'font-normal text-gray-500 dark:text-gray-400';
const card = 'rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-white/[0.04] sm:p-6';
const toolButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] disabled:cursor-wait disabled:opacity-60 dark:border-white/15 dark:bg-white/[0.06] dark:text-gray-100 dark:hover:text-white';
const primaryButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-[#2f5fd0] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition-all duration-200 hover:bg-[#244bb0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-60 dark:focus-visible:ring-offset-[#0a0a0f]';
const pillBase = 'inline-flex min-h-[44px] cursor-pointer items-center rounded-full border px-3.5 text-sm font-semibold transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA]';
const pillOn = 'border-[#4E81FA] bg-blue-50 text-[#1f47a8] dark:border-[#4E81FA] dark:bg-blue-500/15 dark:text-white';
const pillOff = 'border-gray-200 text-gray-700 hover:border-gray-300 dark:border-white/10 dark:text-gray-300 dark:hover:border-white/25';
</script>

<template>
    <div>
        <!-- The look: design, color, fonts -->
        <section aria-labelledby="fm-look-title" :class="card">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="fm-look-title" class="text-xl font-bold text-gray-900 dark:text-white">Pick a design</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">Each one updates as you type. Switch any time.</p>
            </div>
            <fieldset class="mt-4">
                <legend class="sr-only">Design</legend>
                <!-- One scrolling row on a phone, a grid from a tablet up. -->
                <div class="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-2 sm:mx-0 sm:grid sm:grid-cols-4 sm:overflow-visible sm:px-0 sm:pb-0 xl:grid-cols-8">
                    <label v-for="d in DESIGNS" :key="d.id"
                        :class="['group flex w-36 shrink-0 cursor-pointer snap-start flex-col rounded-2xl sm:w-auto border-2 p-1.5 transition-all duration-200 focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#0a0a0f]', state.design === d.id ? 'border-[#4E81FA] bg-blue-50 dark:bg-blue-500/10' : 'border-transparent hover:border-gray-300 dark:hover:border-white/20']">
                        <input v-model="state.design" type="radio" name="fm-design" :value="d.id" class="sr-only">
                        <span class="flex items-center justify-center overflow-hidden rounded-xl bg-gray-100 dark:bg-white/[0.06]" :style="{ aspectRatio: `${current.w} / ${current.h}`, maxHeight: '15rem' }">
                            <canvas :ref="(el) => setThumb(d.id, el)" class="block h-full max-h-[15rem] w-auto max-w-full" aria-hidden="true"></canvas>
                        </span>
                        <span class="px-1 pb-1 pt-2 text-sm font-semibold text-gray-900 dark:text-white">{{ d.label }}</span>
                        <span class="px-1 pb-1 text-xs leading-snug text-gray-600 dark:text-gray-400">{{ d.hint }}</span>
                    </label>
                </div>
            </fieldset>
            <div class="mt-5 grid grid-cols-1 gap-4 border-t border-gray-200 pt-5 dark:border-white/10 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)] lg:items-end">
                <fieldset>
                    <legend :class="label">Color</legend>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <label v-for="sw in SWATCHES" :key="sw.value" class="relative inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full focus-within:ring-2 focus-within:ring-[#4E81FA] focus-within:ring-offset-2 dark:focus-within:ring-offset-[#16161d]" :title="sw.label">
                            <input v-model="state.accent" type="radio" name="fm-accent" :value="sw.value" class="sr-only">
                            <span class="sr-only">{{ sw.label }}</span>
                            <span :class="['block h-8 w-8 rounded-full ring-1 ring-black/15 dark:ring-white/20', state.accent === sw.value ? 'outline outline-[3px] outline-offset-2 outline-[#2f5fd0] dark:outline-white' : '']" :style="{ backgroundColor: sw.value }" aria-hidden="true"></span>
                        </label>
                        <label for="fm-accent-custom" class="ms-1 inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300">
                            <input id="fm-accent-custom" v-model="state.accent" type="color" class="h-9 w-11 cursor-pointer rounded border border-gray-300 bg-white p-0.5 dark:border-white/15 dark:bg-white/[0.06]">
                            Any color
                        </label>
                    </div>
                </fieldset>
                <div>
                    <label for="fm-fonts" :class="label">Fonts</label>
                    <select id="fm-fonts" v-model="state.fonts" :class="field">
                        <option value="auto">{{ autoFontsLabel }}</option>
                        <option v-for="p in pairingList" :key="p.id" :value="p.id">{{ p.label }}</option>
                    </select>
                </div>
            </div>
        </section>

        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:items-start">
            <!-- The editor -->
            <section aria-labelledby="fm-edit-title" :class="card">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="fm-edit-title" class="text-xl font-bold text-gray-900 dark:text-white">Your event</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Saved in this browser only
                        <a href="#fm-preview" class="ms-2 font-semibold text-[#2f5fd0] underline-offset-4 hover:underline dark:text-[#7aa2ff] lg:hidden">See the preview</a>
                    </p>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="fm-title" :class="label">Event name</label>
                        <input id="fm-title" v-model="state.title" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Midnight Jazz Session" :class="field">
                    </div>
                    <div>
                        <label for="fm-tagline" :class="label">Tagline <span :class="optional">(optional)</span></label>
                        <input id="fm-tagline" v-model="state.tagline" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="One line on what it is" :class="field">
                    </div>
                </div>

                <h3 class="mt-6 text-base font-bold text-gray-900 dark:text-white">When</h3>
                <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)]">
                    <div class="col-span-2 sm:col-span-1">
                        <label for="fm-date" :class="label">Date</label>
                        <input ref="dateInput" id="fm-date" type="text" placeholder="Pick a date" :class="field">
                        <p id="fm-date-hint" :class="hint">Written out in full on the flyer.</p>
                    </div>
                    <div>
                        <label for="fm-start" :class="label">Starts</label>
                        <input id="fm-start" v-model="state.start" type="time" step="300" :class="field">
                    </div>
                    <div>
                        <label for="fm-end" :class="label">Ends <span :class="optional">(optional)</span></label>
                        <input id="fm-end" v-model="state.end" type="time" step="300" :class="field">
                    </div>
                </div>
                <div class="mt-3">
                    <label for="fm-when" :class="label">Or write the date yourself <span :class="optional">(optional)</span></label>
                    <input id="fm-when" v-model="state.when" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Every Friday in June, 8 PM" aria-describedby="fm-when-hint" :class="field">
                    <p id="fm-when-hint" :class="hint">For a series or a festival. When filled in, it replaces the date and times above.</p>
                </div>
                <div class="mt-3 sm:w-1/2">
                    <label for="fm-lang" :class="label">Language of the date</label>
                    <select id="fm-lang" v-model="state.lang" :class="field">
                        <option value="auto">Automatic</option>
                        <option v-for="l in languageOptions" :key="l.code" :value="l.code">{{ l.label }}</option>
                    </select>
                </div>

                <h3 class="mt-6 text-base font-bold text-gray-900 dark:text-white">Where</h3>
                <fieldset class="mt-2">
                    <legend class="sr-only">In person or online</legend>
                    <div class="flex flex-wrap gap-2">
                        <label :class="[pillBase, state.mode === 'venue' ? pillOn : pillOff]">
                            <input v-model="state.mode" type="radio" name="fm-mode" value="venue" class="sr-only">In person
                        </label>
                        <label :class="[pillBase, state.mode === 'online' ? pillOn : pillOff]">
                            <input v-model="state.mode" type="radio" name="fm-mode" value="online" class="sr-only">Online
                        </label>
                    </div>
                </fieldset>
                <div v-show="state.mode === 'venue'" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="fm-venue" :class="label">Venue</label>
                        <input id="fm-venue" v-model="state.venue" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="The Blue Room" :class="field">
                    </div>
                    <div>
                        <label for="fm-address" :class="label">Address <span :class="optional">(optional)</span></label>
                        <input id="fm-address" v-model="state.address" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="214 Harbor Street" :class="field">
                    </div>
                </div>
                <div v-show="state.mode === 'online'" class="mt-3">
                    <label for="fm-online" :class="label">Where to watch</label>
                    <input id="fm-online" v-model="state.online" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Online, on Zoom" :class="field">
                </div>

                <h3 class="mt-6 text-base font-bold text-gray-900 dark:text-white">Details</h3>
                <div class="mt-3 space-y-4">
                    <div>
                        <label for="fm-price" :class="label">Price <span :class="optional">(optional)</span></label>
                        <div class="flex gap-2">
                            <input id="fm-price" v-model="state.price" type="text" maxlength="80" dir="auto" autocomplete="off" placeholder="$15, or Free" :class="field">
                            <button type="button" :class="[toolButton, 'shrink-0']" @click="markFree">Free</button>
                        </div>
                    </div>
                    <div>
                        <label for="fm-line" :class="label">A short line <span :class="optional">(optional)</span></label>
                        <input id="fm-line" v-model="state.line" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Doors 7:30 PM. All ages." :class="field">
                    </div>
                    <div>
                        <label for="fm-host" :class="label">Host or organizer <span :class="optional">(optional)</span></label>
                        <input id="fm-host" v-model="state.host" type="text" maxlength="160" dir="auto" autocomplete="off" placeholder="Harbor Arts Collective" :class="field">
                    </div>
                    <div>
                        <label for="fm-link" :class="label">Link for tickets or details <span :class="optional">(optional)</span></label>
                        <input id="fm-link" v-model="state.link" type="text" maxlength="300" dir="ltr" autocomplete="off" inputmode="url" placeholder="yourname.eventschedule.com" aria-describedby="fm-link-hint" :class="field">
                        <p id="fm-link-hint" :class="hint">Printed on the flyer. A web address can also be a QR code that phones open.</p>
                        <label v-if="qrWanted" class="mt-2 inline-flex min-h-[44px] cursor-pointer items-center gap-3 text-sm text-gray-800 dark:text-gray-200">
                            <input v-model="state.qr" type="checkbox" :disabled="!qrPossible" class="h-5 w-5 rounded border-gray-300 text-[#2f5fd0] focus:ring-[#4E81FA] disabled:opacity-50">
                            <span>{{ qrPossible ? 'Add a QR code for this link' : 'A QR code needs a web address, like example.com/tickets' }}</span>
                        </label>
                    </div>
                </div>

                <h3 class="mt-6 text-base font-bold text-gray-900 dark:text-white">Pictures</h3>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">They stay on your computer: nothing is uploaded unless you publish the flyer as a live event.</p>
                <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <p :class="label" id="fm-photo-label">Photo <span :class="optional">(optional)</span></p>
                        <input ref="photoInput" id="fm-photo" type="file" accept="image/*" class="sr-only" aria-labelledby="fm-photo-label" @change="choosePicture($event, 'photo')">
                        <div class="flex flex-wrap gap-2">
                            <button type="button" :class="toolButton" :disabled="busy" @click="photoInput.click()">{{ photoPreview ? 'Change photo' : 'Choose a photo' }}</button>
                            <button v-if="photoPreview" type="button" :class="toolButton" @click="removePicture('photo')">Remove</button>
                        </div>
                    </div>
                    <div>
                        <p :class="label" id="fm-logo-label">Logo <span :class="optional">(optional)</span></p>
                        <input ref="logoInput" id="fm-logo" type="file" accept="image/*" class="sr-only" aria-labelledby="fm-logo-label" @change="choosePicture($event, 'logo')">
                        <div class="flex flex-wrap items-center gap-2">
                            <img v-if="logoPreview" :src="logoPreview" alt="Your logo" class="h-11 w-auto max-w-[6rem] rounded-lg border border-gray-200 bg-[repeating-conic-gradient(#e5e7eb_0_25%,#fff_0_50%)] bg-[length:12px_12px] object-contain p-1 dark:border-white/10">
                            <button type="button" :class="toolButton" :disabled="busy" @click="logoInput.click()">{{ logoPreview ? 'Change' : 'Choose a logo' }}</button>
                            <button v-if="logoPreview" type="button" :class="toolButton" @click="removePicture('logo')">Remove</button>
                        </div>
                    </div>
                </div>
                <div v-if="photoPreview" class="mt-4 rounded-2xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                    <p id="fm-focus-label" class="text-sm font-semibold text-gray-900 dark:text-white">What stays in view</p>
                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Click the part of the photo that matters, like a face. Each design crops around it.</p>
                    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] sm:items-start">
                        <button type="button" class="relative block w-full cursor-crosshair overflow-hidden rounded-xl focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA]" aria-describedby="fm-focus-label" @click="setFocus">
                            <img :src="photoPreview" alt="Your photo" class="block w-full">
                            <span class="pointer-events-none absolute h-8 w-8 -translate-x-1/2 -translate-y-1/2 rounded-full border-[3px] border-white shadow-[0_0_0_2px_rgba(0,0,0,0.55)]" :style="{ left: `${state.focusX * 100}%`, top: `${state.focusY * 100}%` }" aria-hidden="true"></span>
                        </button>
                        <div class="space-y-3">
                            <div>
                                <label for="fm-focus-x" :class="label">Left to right</label>
                                <input id="fm-focus-x" v-model.number="state.focusX" type="range" min="0" max="1" step="0.01" class="w-full accent-[#2f5fd0]">
                            </div>
                            <div>
                                <label for="fm-focus-y" :class="label">Top to bottom</label>
                                <input id="fm-focus-y" v-model.number="state.focusY" type="range" min="0" max="1" step="0.01" class="w-full accent-[#2f5fd0]">
                            </div>
                            <div>
                                <label for="fm-zoom" :class="label">Zoom</label>
                                <input id="fm-zoom" v-model.number="state.zoom" type="range" min="1" max="3" step="0.05" class="w-full accent-[#2f5fd0]">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-6 flex flex-wrap gap-x-5 gap-y-2 border-t border-gray-200 pt-4 text-sm dark:border-white/10">
                    <button type="button" class="min-h-[44px] font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white" @click="clearAll">Clear and start over</button>
                    <button type="button" class="min-h-[44px] font-semibold text-gray-600 underline-offset-4 hover:text-gray-900 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-300 dark:hover:text-white" @click="loadExample">Show the example</button>
                </div>
            </section>

            <!-- The preview and what to do with it -->
            <section id="fm-preview" aria-labelledby="fm-preview-title" :class="[card, 'scroll-mt-24 lg:sticky lg:top-24']">
                <h2 id="fm-preview-title" class="text-xl font-bold text-gray-900 dark:text-white">Preview</h2>
                <fieldset class="mt-3">
                    <legend class="sr-only">Size</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="s in sizeList" :key="s.id" :class="[pillBase, state.size === s.id ? pillOn : pillOff]" :title="s.detail">
                            <input v-model="state.size" type="radio" name="fm-size" :value="s.id" class="sr-only">{{ s.label }}
                        </label>
                    </div>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ current.detail }}</p>
                </fieldset>

                <div ref="previewBox" class="mt-3 flex w-full justify-center">
                    <canvas ref="previewCanvas" role="img" :aria-label="description" class="block rounded-lg shadow-lg ring-1 ring-black/5 dark:ring-white/10" :style="{ width: `${previewSize.w}px`, height: `${previewSize.h}px` }"></canvas>
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" :class="primaryButton" :disabled="busy" @click="download">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                        Download PNG
                    </button>
                    <button type="button" :class="toolButton" :disabled="busy" @click="print">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" /></svg>
                        Print or save as PDF
                    </button>
                </div>
                <p role="status" aria-live="polite" class="mt-2 min-h-[1.25rem] text-sm font-medium text-emerald-700 dark:text-emerald-400">{{ status }}</p>

                <PublishLiveEvent class="mt-3" title-id="fm-publish-title"
                    lead="Creates a free event page people can follow; we'll bring your flyer and details in."
                    note="This button sends your flyer, as a picture, and its details to Event Schedule, where you sign up or log in to finish (free). Nothing else you type or choose here is sent to us: it stays in this browser, so you can close the tab and come back to it."
                    :check="publishCheck" :publish="publish" />
            </section>
        </div>

        <Teleport to="body">
            <div id="fm-print-root" aria-hidden="true"></div>
        </Teleport>
    </div>
</template>
