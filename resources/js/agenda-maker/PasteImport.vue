<script setup>
/**
 * "Paste a schedule": text on one side, the items parse.js finds in it on the other, as it is
 * typed. Nothing is sent anywhere; the text is read in this browser. The visitor then adds the
 * items in place of the agenda's, or after them, and the editor offers an Undo.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { formatTime } from './agenda.js';
import { shortLength } from './entry.js';
import { parseAgenda } from './parse.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    // Whether the agenda being edited has items, so "Add to the end" means something.
    canAppend: { type: Boolean, default: false },
    clock: { type: String, default: '12' },
});

const emit = defineEmits(['close', 'import']);

const dialog = ref(null);
const area = ref(null);
const text = ref('');
const how = ref('replace');
const result = ref(null);
let timer = null;

function show() {
    if (dialog.value && !dialog.value.open) {
        dialog.value.showModal();
    }
    area.value?.focus();
}

watch(() => props.open, (open) => {
    if (open) {
        text.value = '';
        result.value = null;
        how.value = props.canAppend ? 'append' : 'replace';
        nextTick(show);
    } else if (dialog.value?.open) {
        dialog.value.close();
    }
});

watch(text, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        result.value = value.trim() ? parseAgenda(value) : null;
    }, 150);
});

const items = computed(() => result.value?.items || []);
const dayCount = computed(() => new Set(items.value.map((i) => i.day)).size);
const skipped = computed(() => (result.value?.warnings || []).filter((w) => w.code === 'too-many-rows' || w.code === 'skipped').length);
const shownClock = computed(() => result.value?.clock || props.clock);

const report = computed(() => {
    if (!result.value) {
        return '';
    }
    const n = items.value.length;
    if (!n) {
        return 'No items found yet. Each item needs a line of its own, ideally starting with its time.';
    }
    let line = `Found ${n} ${n === 1 ? 'item' : 'items'}`;
    if (dayCount.value > 1) {
        line += ` over ${dayCount.value} days`;
    }
    line += '.';
    if (skipped.value) {
        line += ` ${skipped.value} ${skipped.value === 1 ? 'line was' : 'lines were'} left out.`;
    }

    return line;
});

const notes = computed(() => (result.value?.warnings || [])
    .filter((w) => ['past-midnight', 'assumed-pm', 'too-many-days', 'too-many-rows', 'truncated'].includes(w.code))
    .slice(0, 3));

function time(item) {
    if (!/^\d{2}:\d{2}$/.test(item.start || '')) {
        return '';
    }
    const [h, m] = item.start.split(':').map(Number);

    return formatTime(h * 60 + m, shownClock.value);
}

function add() {
    if (!items.value.length) {
        return;
    }
    emit('import', { result: result.value, how: props.canAppend ? how.value : 'replace' });
}

function close() {
    emit('close');
}

const example = 'Saturday, May 9\n9:30 Coffee and sign-in\n10:00 Welcome - Dana Lee\n10:15 Treasurer\'s report (30 min)\n11:00 to 12:00 Workshops, Room B\nLunch';
</script>

<template>
    <dialog ref="dialog" aria-labelledby="am-paste-title" class="am-dialog w-[min(64rem,calc(100vw-1.5rem))] max-w-none rounded-3xl border border-gray-200 bg-white p-0 text-gray-900 shadow-2xl backdrop:bg-black/50 dark:border-white/10 dark:bg-[#14141b] dark:text-white"
        @close="close" @cancel.prevent="close">
        <div class="flex max-h-[calc(100dvh-3rem)] flex-col">
            <div class="flex items-start justify-between gap-4 border-b border-gray-200 px-5 py-4 dark:border-white/10 sm:px-6">
                <div>
                    <h2 id="am-paste-title" class="text-xl font-bold">Paste a schedule</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">From an email, a document, a spreadsheet or a chat. It is read in your browser and never sent anywhere.</p>
                </div>
                <button type="button" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white" aria-label="Close" @click="close">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <div class="grid min-h-0 flex-1 grid-cols-1 gap-4 overflow-y-auto p-5 sm:p-6 md:grid-cols-2 md:overflow-hidden">
                <div class="flex min-h-0 flex-col">
                    <label for="am-paste-text" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Your schedule</label>
                    <textarea id="am-paste-text" ref="area" v-model="text" dir="auto" rows="12" maxlength="100000" :placeholder="example"
                        class="block min-h-[14rem] w-full flex-1 resize-none rounded-xl border border-gray-300 bg-white px-3 py-2 font-mono text-sm leading-relaxed text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500"></textarea>
                </div>
                <div class="flex min-h-0 flex-col">
                    <p class="mb-1 text-sm font-medium text-gray-700 dark:text-gray-300" id="am-paste-found">What we found</p>
                    <div class="min-h-[14rem] flex-1 overflow-y-auto rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-black/20" aria-labelledby="am-paste-found">
                        <p v-if="!result" class="p-2 text-sm text-gray-500 dark:text-gray-400">Paste on the left and the items appear here, one per line with its time.</p>
                        <p v-else-if="result.name || result.date" class="px-2 pb-2 text-sm text-gray-700 dark:text-gray-300">
                            <span v-if="result.name">Name: <bdi class="font-semibold">{{ result.name }}</bdi></span>
                            <span v-if="result.date" class="ms-2">Date: {{ result.date }}</span>
                        </p>
                        <ol v-if="result" class="space-y-1">
                            <template v-for="(item, i) in items" :key="item.id">
                                <li v-if="dayCount > 1 && (i === 0 || items[i - 1].day !== item.day)" class="px-2 pt-2 text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-400" aria-hidden="true">Day {{ item.day }}</li>
                                <li class="grid grid-cols-[5rem_minmax(0,1fr)] gap-2 rounded-lg bg-white px-2 py-1.5 text-sm shadow-sm dark:bg-white/[0.05]">
                                    <span class="text-gray-700 dark:text-gray-300" dir="ltr">{{ time(item) || '-' }}<span v-if="item.duration" class="block text-xs text-gray-500 dark:text-gray-400">{{ shortLength(item.duration) }}</span></span>
                                    <span class="min-w-0">
                                        <span class="block font-medium"><bdi>{{ item.title || 'Untitled' }}</bdi></span>
                                        <span v-if="item.who || item.where" class="block truncate text-xs text-gray-600 dark:text-gray-400"><bdi>{{ [item.who, item.where].filter(Boolean).join(', ') }}</bdi></span>
                                    </span>
                                </li>
                            </template>
                        </ol>
                    </div>
                    <p role="status" aria-live="polite" class="mt-2 min-h-[1.25rem] text-sm font-medium text-gray-800 dark:text-gray-200">{{ report }}</p>
                    <ul v-if="notes.length" class="mt-1 space-y-0.5 text-xs text-gray-600 dark:text-gray-400">
                        <li v-for="(n, i) in notes" :key="i"><span v-if="n.line">Line {{ n.line }}: </span>{{ n.message }}</li>
                    </ul>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-5 py-4 dark:border-white/10 sm:px-6">
                <fieldset v-if="canAppend" class="flex flex-wrap gap-x-5 gap-y-1">
                    <legend class="sr-only">Where the items go</legend>
                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm">
                        <input v-model="how" type="radio" name="am-paste-how" value="append" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Add to the end
                    </label>
                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-sm">
                        <input v-model="how" type="radio" name="am-paste-how" value="replace" class="h-4 w-4 border-gray-300 text-[#4E81FA] focus:ring-[#4E81FA]"> Replace my items
                    </label>
                </fieldset>
                <span v-else></span>
                <div class="flex gap-3">
                    <button type="button" class="inline-flex min-h-[48px] items-center rounded-xl border border-gray-300 px-5 text-sm font-semibold text-gray-800 transition-all duration-200 hover:border-[#4E81FA] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:border-white/15 dark:text-gray-100" @click="close">Cancel</button>
                    <button type="button" :disabled="!items.length"
                        class="inline-flex min-h-[48px] items-center rounded-xl bg-[#2f5fd0] px-5 text-sm font-semibold text-white shadow-sm transition-all duration-200 hover:bg-[#2552bd] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus-visible:ring-offset-[#14141b]"
                        @click="add">{{ items.length ? `Add ${items.length} ${items.length === 1 ? 'item' : 'items'}` : 'Add items' }}</button>
                </div>
            </div>
        </div>
    </dialog>
</template>
