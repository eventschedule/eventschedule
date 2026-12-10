<template>
    <div class="max-w-xl">
        <!-- Drawn only by this component, so a page whose script never started posts no list, and
             the save leaves the questions as they are. -->
        <input type="hidden" name="faqs_submitted" value="1">
        <p v-if="! faq.hasSaved" class="event-hint" v-text="faq.labels.help"></p>

        <div class="faq-list" v-if="faq.items.length || faq.removed">
            <template v-for="(it, i) in faq.items" :key="it.key">
                <div v-if="faq.removed && faq.removed.at === i" class="faq-removed" role="status">
                    <span v-text="faq.labels.removed"></span>
                    <button type="button" class="event-link faq-undo" @click="faqUndo" v-text="faq.labels.undo"></button>
                </div>
                <div class="faq-item" :class="{ 'is-open': it.open, 'is-added': it.added, 'has-error': it.err }"
                    :data-faq-index="i" @dragover="faqDragOver($event)" @drop="faqDrop($event, i)">
                    <input type="hidden" :name="'faqs[' + i + '][id]'" :value="it.id || ''">
                    <input v-if="it.also && faqAlsoShown(it)" type="hidden" :name="'faqs[' + i + '][also]'" value="1">
                    <div class="faq-head" :class="{ 'is-open': it.open }">
                        <span class="event-drag faq-drag" draggable="true" :title="faq.labels.drag" aria-hidden="true"
                            @dragstart="faqDragStart($event, i)" @dragend="faqDragFrom = null">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><circle cx="5.5" cy="3.5" r="1.5"/><circle cx="10.5" cy="3.5" r="1.5"/><circle cx="5.5" cy="8" r="1.5"/><circle cx="10.5" cy="8" r="1.5"/><circle cx="5.5" cy="12.5" r="1.5"/><circle cx="10.5" cy="12.5" r="1.5"/></svg>
                        </span>
                        <button type="button" v-show="! it.open" class="faq-sum" :aria-expanded="'false'" :aria-controls="'faq-item-' + it.key" @click="faqToggle(it)">
                            <span class="faq-q" v-if="it.q.trim()" v-text="it.q"></span>
                            <span class="faq-q" v-else><span class="faq-untitled" v-text="faq.labels.new_question"></span></span>
                            <span class="faq-prev" v-if="it.a.trim()" v-text="faqPlain(it.a)"></span>
                            <span class="faq-prev is-warn" v-else-if="it.q.trim()" v-text="faq.labels.no_answer_hidden"></span>
                        </button>
                        <input v-show="it.open" type="text" maxlength="255" :name="'faqs[' + i + '][question]'" v-model="it.q"
                            :id="'faq_q_' + it.key" :placeholder="faq.labels.question" :aria-label="faq.labels.question"
                            :required="!! it.a.trim()" @invalid="faqInvalid(it)" @input="faqTyped(it)"
                            :aria-invalid="it.err ? 'true' : null" :aria-describedby="it.err ? 'faq_e_' + it.key : null"
                            class="faq-input faq-qin block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                            :class="{ 'faq-err': it.err }">
                        <div class="faq-acts">
                            <button type="button" class="event-icon-btn faq-ibtn" :title="faq.labels.move_up" :aria-label="faq.labels.move_up + ': ' + it.q" :disabled="i === 0" @click="faqMove(i, -1)">
                                <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19.5v-15m0 0-6 6m6-6 6 6" /></svg>
                            </button>
                            <button type="button" class="event-icon-btn faq-ibtn" :title="faq.labels.move_down" :aria-label="faq.labels.move_down + ': ' + it.q" :disabled="i === faq.items.length - 1" @click="faqMove(i, 1)">
                                <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m0 0 6-6m-6 6-6-6" /></svg>
                            </button>
                            <button type="button" class="event-icon-btn faq-ibtn is-remove" :title="faq.labels.remove" :aria-label="faq.labels.remove + ': ' + it.q" @click="faqRemove(i)">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                            <button type="button" class="event-icon-btn faq-ibtn faq-fold" :aria-expanded="it.open ? 'true' : 'false'" :aria-controls="'faq-item-' + it.key"
                                :title="it.open ? faq.labels.close : faq.labels.open" :aria-label="(it.open ? faq.labels.close : faq.labels.open) + ': ' + it.q" @click="faqToggle(it)">
                                <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                            </button>
                        </div>
                    </div>
                    <div class="faq-fields" :id="'faq-item-' + it.key" v-show="it.open">
                        <p v-if="it.err" class="faq-error" :id="'faq_e_' + it.key" role="alert" v-text="it.err"></p>
                        <textarea rows="3" :maxlength="faq.answerMax" :name="'faqs[' + i + '][answer]'" v-model="it.a"
                            :id="'faq_a_' + it.key" :placeholder="faq.labels.answer" :aria-label="faq.labels.answer + (it.q ? ': ' + it.q : '')"
                            @input="faqTyped(it)" @change="faqAnswerChanged(it)"
                            class="faq-input faq-answer block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"></textarea>
                        <p class="faq-count" :class="{ 'is-full': it.a.length >= faq.answerMax }" v-if="it.a.length > faq.answerMax * 0.9" v-text="it.a.length + ' / ' + faq.answerMax"></p>
                        <div class="faq-also-wrap" v-if="faqAlsoShown(it)">
                            <div class="flex items-start gap-3 faq-also">
                                <button type="button" role="switch" :aria-checked="it.also ? 'true' : 'false'" :aria-labelledby="'faq_also_' + it.key" @click="faqAlsoToggle(it)"
                                    class="relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800"
                                    :class="it.also ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-200 dark:bg-gray-700'">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform mt-0.5" :class="it.also ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0.5 rtl:-translate-x-0.5'"></span>
                                </button>
                                <span class="text-sm font-medium text-gray-900 dark:text-gray-100" :id="'faq_also_' + it.key" v-text="faqAlsoLabel(it)"></span>
                            </div>
                        </div>
                        <div class="faq-tools" v-if="it.id && it.anchor && faq.pageUrl">
                            <button type="button" class="event-link faq-copylink" @click="faqCopyLink(it)">
                                <span class="faq-w-copy" v-if="faq.copied === it.key">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg><span v-text="faq.labels.copied"></span>
                                </span>
                                <span class="faq-w-copy" v-else-if="faqTouch">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg><span v-text="faq.labels.share"></span>
                                </span>
                                <span class="faq-w-copy" v-else>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244"/></svg><span v-text="faq.labels.copy_link"></span>
                                </span>
                            </button>
                            <span class="faq-said" aria-live="polite" v-text="faq.copied === it.key ? faq.labels.copied : ''"></span>
                        </div>
                    </div>
                </div>
            </template>
            <div v-if="faq.removed && faq.removed.at >= faq.items.length" class="faq-removed" role="status">
                <span v-text="faq.labels.removed"></span>
                <button type="button" class="event-link faq-undo" @click="faqUndo" v-text="faq.labels.undo"></button>
            </div>
        </div>

        <ul class="faq-starters" v-if="faqStarters.length" :aria-label="faq.labels.common">
            <li v-for="s in faqStarters" :key="s.key">
                <span v-if="faq.used[s.key]" class="faq-starter is-used" aria-disabled="true">
                    <span class="faq-starter-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg></span><span v-text="s.q"></span>
                </span>
                <button v-else type="button" class="faq-starter" @click="faqStarter(s)" :disabled="faq.items.length >= faq.max">
                    <span class="faq-starter-mark" aria-hidden="true">+</span><span v-text="s.q"></span>
                </button>
            </li>
        </ul>

        <p class="faq-mdhint" v-if="faq.items.length" v-text="faq.labels.markdown"></p>

        <!-- One tick list for "Copy questions" and "Suggest questions". Nothing here has a name: none
             of it is posted, and the form's unsaved-changes listener leaves it alone (data-no-dirty). -->
        <div class="event-add-box faq-pick is-busy" v-if="faq.pick && faq.pick.busy" aria-busy="true">
            <div class="faq-pick-head is-ai"><p class="faq-pick-title"><span class="faq-spin" aria-hidden="true"></span><span v-text="faq.labels.writing"></span></p></div>
            <ul class="faq-ticks faq-skel" aria-hidden="true"><li><span></span><span></span></li><li><span></span><span></span></li><li><span></span><span></span></li></ul>
        </div>
        <div class="event-add-box faq-pick" v-else-if="faq.pick" role="group" :aria-label="faq.labels.to_add">
            <div class="faq-pick-head" v-if="faq.pick.kind === 'copy'">
                <label class="faq-label" for="faq_src" v-text="faq.labels.copy_from_label"></label>
                <input v-if="faq.sources.length > 8" type="search" data-no-dirty class="faq-filter faq-select block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                    v-model="faq.pick.filter" :placeholder="faq.labels.find_event" :aria-label="faq.labels.find_event">
                <select id="faq_src" data-no-dirty class="faq-select block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                    :value="faq.pick.src" @change="faqPickSource($event.target.value)">
                    <option v-for="src in faqSourcesShown" :key="src.hash" :value="src.hash" v-text="src.name + (src.date ? ' · ' + src.date : '')"></option>
                </select>
            </div>
            <div class="faq-pick-head is-ai" v-else>
                <p class="faq-pick-title">
                    <svg class="faq-spark" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.455 2.456L21.75 6l-1.036.259a3.375 3.375 0 00-2.455 2.456z"/></svg>
                    <span v-text="faq.labels.suggested_title"></span>
                </p>
                <p class="faq-pick-note" v-text="faq.labels.suggested_note"></p>
            </div>
            <ul class="faq-ticks">
                <li v-for="(r, k) in faq.pick.rows" :key="k" :class="{ 'is-here': r.here }">
                    <label class="faq-tick">
                        <input type="checkbox" data-no-dirty v-model="r.ticked" class="faq-check rounded border-gray-300 dark:border-gray-600 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                        <span class="faq-tick-text">
                            <span class="faq-q" v-text="r.q"></span>
                            <span class="faq-prev" v-if="r.a" v-text="faqPlain(r.a)"></span>
                            <span class="faq-note" v-if="r.here" v-text="faq.labels.already_here"></span>
                            <span class="faq-note is-warn" v-else-if="! r.a" v-text="faq.labels.no_answer"></span>
                        </span>
                    </label>
                </li>
            </ul>
            <div class="faq-pick-foot">
                <p class="faq-over" v-if="faqPickOver" v-text="faq.labels.over"></p>
                <span v-else></span>
                <div class="faq-pick-btns">
                    <button type="button" class="event-link event-link-quiet" @click="faqPickClose" v-text="faq.labels.cancel"></button>
                    <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200"
                        :disabled="faqPickOver || ! faqPickCount" @click="faqPickAdd" v-text="faqPickLabel"></button>
                </div>
            </div>
        </div>

        <div class="faq-actions">
            <button type="button" class="event-link faq-add" :disabled="faq.items.length >= faq.max" @click="faqAdd" v-text="faq.labels.add"></button>
            <button type="button" class="event-link faq-copy-open" v-if="faq.source"
                :aria-expanded="faq.pick && faq.pick.kind === 'copy' ? 'true' : 'false'" :disabled="!! faq.pick && faq.pick.kind !== 'copy'"
                @click="faqOpenPick('copy')" v-text="faqCopyWord"></button>
            <!-- Suggest questions, which the page draws: only where it applies, and behind the plan's lock. -->
            <slot name="suggest" :openPick="faqOpenPick"></slot>
        </div>
        <div role="alert" v-if="faq.failed" class="faq-fail mt-3 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400" v-text="faq.labels.failed"></div>
        <p class="faq-mdhint" v-if="faq.items.length >= faq.max" v-text="faq.labels.limit"></p>
        <slot name="payoff"></slot>
        <span class="faq-said" role="status" v-text="faq.live"></span>
    </div>
</template>

<script setup>
// The FAQ row of the event form (event/partials/faq-editor, a row of the About card), drawn on the
// form's own Vue app (tools/vite-page-vue.mjs). The list is the form's (`faq`, from
// resources/js/pages/event-faq-editor.js): the row's line, the save bar and the unsaved-changes
// watch read it, and this edits it in place. Whether the row is open is the form's too, because a
// refused save opens it (revealField()). The words are the island's (App\View\Events\FaqEditor).
import { computed, nextTick, onMounted, ref } from 'vue';
import { faqItem } from '../event-faq-editor.js';

const props = defineProps({
    faq: { type: Object, required: true },
    // What the form says now, which the starters and the suggestions read.
    inPerson: { type: Boolean, default: false },
    venue: { type: [Object, String], default: null },
    venueName: { type: String, default: '' },
    online: { type: Boolean, default: false },
    ticketMode: { type: String, default: '' },
    eventName: { type: String, default: '' },
});

const faqOpen = defineModel('open', { type: Boolean });

// A change made by a button, which fires no `input` for the form to hear.
const emit = defineEmits(['changed']);

const faq = props.faq;
const faqDragFrom = ref(null);
const faqTouch = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(pointer: coarse)').matches : false;

function postJson(url, body) {
    const config = window.EventEditConfig || {};
    return fetch(url, {
        method: body ? 'POST' : 'GET',
        headers: Object.assign({ 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.csrfToken || '' } : {}),
        body: body ? JSON.stringify(body) : undefined,
    }).then((r) => r.json().catch(() => ({})).then((data) => {
        if (! r.ok || data.error) {
            throw new Error(data.error || 'failed');
        }
        return data;
    }));
}

// Up to three starters in the schedule's language, fitted to what the form says now (parking
// and access need a place, giving a ticket away needs tickets). Gone once the event has saved
// questions; one already used stays, with a check.
const faqStarters = computed(() => {
    if (faq.hasSaved) {
        return [];
    }
    const used = faq.used;
    if (! Object.keys(used).length && faq.items.length >= 3) {
        return [];
    }
    const hasPlace = !! (props.inPerson && (props.venue || (props.venueName || '').trim()));
    const sells = props.ticketMode === 'tickets';
    return faq.starters.filter((s) => used[s.key]
        || (s.needs === 'venue' ? hasPlace : (s.needs === 'tickets' ? sells : true))).slice(0, 3);
});

const faqCopyWord = computed(() => {
    const L = faq.labels;
    const src = faq.source;
    return src && src.recent && ! faq.items.length
        ? L.copy_from.replace(':name', () => src.name)
        : L.copy_from_another;
});

const faqSourcesShown = computed(() => {
    const pick = faq.pick;
    const filter = pick && pick.filter ? pick.filter.trim().toLowerCase() : '';
    const list = faq.sources.filter((src) => ! filter || src.name.toLowerCase().indexOf(filter) !== -1);
    // The one being shown stays in the list while a filter hides the rest.
    if (pick && pick.src && ! list.some((src) => src.hash === pick.src)) {
        const current = faq.sources.find((src) => src.hash === pick.src);
        if (current) { list.unshift(current); }
    }
    return list;
});

const faqPickCount = computed(() => (faq.pick && faq.pick.rows ? faq.pick.rows.filter((r) => r.ticked).length : 0));

const faqPickOver = computed(() => faq.items.length + faqPickCount.value > faq.max);

const faqPickLabel = computed(() => {
    const L = faq.labels;
    const n = faqPickCount.value;
    return (L.add_counts || [])[n] || String(n);
});

function faqPlain(text) {
    return String(text || '').replace(/\[([^\]]*)\]\([^)]*\)/g, '$1').replace(/[*_`#>]+/g, '').replace(/\s+/g, ' ').trim();
}

function faqFocus(id, scroll) {
    nextTick(() => {
        const el = document.getElementById(id);
        if (! el) { return; }
        el.focus({ preventScroll: true });
        if (scroll !== false) {
            const r = el.getBoundingClientRect();
            if (r.top < 80 || r.bottom > window.innerHeight - 140) {
                window.scrollTo(0, r.top + window.scrollY - 200);
            }
        }
    });
}

function faqChanged() {
    emit('changed');
}

function faqToggle(it) {
    it.open = ! it.open;
    it.added = false;
    faqFocus(it.open ? 'faq_q_' + it.key : null, false);
}

function faqTyped(it) {
    if (it.err && it.q.trim()) {
        it.err = '';
    }
}

/** A new row, as the list holds it, so that what is done to it later is drawn. */
function faqNew(q, a, extra) {
    faq.items.push(faqItem({ q: q, a: a }, extra));
    faq.removed = null;
    faqChanged();
    return faq.items[faq.items.length - 1];
}

function faqAdd() {
    if (faq.items.length >= faq.max) { return; }
    const it = faqNew('', '', { open: true });
    faqFocus('faq_q_' + it.key);
}

function faqStarter(s) {
    if (faq.items.length >= faq.max) { return; }
    faq.used[s.key] = true;
    const it = faqNew(s.q, '', { open: true });
    faqFlash([it]);
    faqFocus('faq_a_' + it.key);
}

function faqFlash(items) {
    items.forEach((it) => { it.added = true; });
    setTimeout(() => items.forEach((it) => { it.added = false; }), 2400);
}

function faqMove(i, step) {
    const j = i + step;
    if (j < 0 || j >= faq.items.length) { return; }
    const list = faq.items;
    list.splice(j, 0, list.splice(i, 1)[0]);
    faq.removed = null;
    faqChanged();
    // The button pressed moved with its row; keep the caret on it.
    nextTick(() => {
        const row = document.querySelector('.faq-item[data-faq-index="' + j + '"]');
        const btns = row ? row.querySelectorAll('.faq-acts .faq-ibtn') : [];
        const btn = btns[step < 0 ? 0 : 1];
        if (btn && ! btn.disabled) { btn.focus(); } else if (row) { const fold = row.querySelector('.faq-fold'); if (fold) { fold.focus(); } }
    });
}

function faqRemove(i) {
    const gone = faq.items.splice(i, 1)[0];
    if (faq.removed && faq.removed.item.id) {
        faq.lostSaved = true;
    }
    faq.removed = { item: gone, at: i };
    faqChanged();
    nextTick(() => {
        const undo = document.querySelector('#event-faq-body .faq-undo');
        if (undo) { undo.focus(); }
    });
}

function faqUndo() {
    const r = faq.removed;
    if (! r) { return; }
    faq.items.splice(Math.min(r.at, faq.items.length), 0, r.item);
    faq.removed = null;
    nextTick(() => {
        const row = document.querySelector('.faq-item[data-faq-index="' + r.at + '"] .faq-fold');
        if (row) { row.focus(); }
    });
}

// The browser refused Save over a question left empty under an answer.
function faqInvalid(it) {
    it.open = true;
    it.err = faq.labels.question_needed;
    faqOpen.value = true;
}

function faqAnswerChanged(it) {
    if (it.id && it.savedA && it.a !== it.savedA && faq.alsoOn[it.id]) {
        it.alsoShown = true;
    }
}

function faqAlsoShown(it) {
    // Only while the question reads as it does on the other events: they are found by it.
    return !! (it.id && faq.alsoOn[it.id] && (it.alsoShown || it.also) && it.a.trim() && it.a !== it.savedA && it.q === it.savedQ);
}

function faqAlsoLabel(it) {
    return faq.labels.also.replace(':names', () => faq.alsoOn[it.id] || '');
}

function faqAlsoToggle(it) {
    it.also = ! it.also;
    faqChanged();
}

function faqCopyLink(it) {
    const url = faq.pageUrl + '#faq-' + it.anchor;
    if (faqTouch && navigator.share) {
        navigator.share({ title: it.q, url: url }).catch(() => {});
        return;
    }
    const done = () => {
        faq.copied = it.key;
        setTimeout(() => { if (faq.copied === it.key) { faq.copied = null; } }, 2000);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(done, () => window.prompt('', url));
    } else {
        window.prompt('', url);
    }
}

function faqRowsFor(list) {
    const here = faq.items.map((it) => it.q.trim().toLowerCase());
    return list.map((r) => {
        const isHere = here.indexOf(String(r.question || '').trim().toLowerCase()) !== -1;
        return { q: r.question || '', a: r.answer || '', here: isHere, ticked: ! isHere };
    });
}

function faqOpenPick(kind) {
    if (faq.pick) {
        if (faq.pick.kind === kind) { faqPickClose(); }
        return;
    }
    faq.failed = false;
    if (kind === 'copy') {
        const src = faq.source ? faq.source.hash : '';
        faq.pick = { kind: 'copy', src: src, rows: [], filter: '', busy: false };
        if (! faq.sources.length) {
            // The named event stands in the picker while the list loads.
            if (faq.source) { faq.sources = [{ hash: src, name: faq.source.name, date: '' }]; }
            postJson(faq.urls.sources + (window.EventEditConfig && window.EventEditConfig.encodedEventId ? '?except=' + encodeURIComponent(window.EventEditConfig.encodedEventId) : ''))
                .then((data) => {
                    faq.sources = data.events || [];
                    if (faq.pick && ! faq.pick.src && faq.sources.length) { faq.pick.src = faq.sources[0].hash; }
                })
                .catch(() => {});
        }
        if (src) { faqPickSource(src); }
        faqFocus('faq_src', false);
        return;
    }
    faq.pick = { kind: 'ai', busy: true, rows: [] };
    const field = (id) => { const el = document.getElementById(id); return el ? (el._easyMDE ? el._easyMDE.value() : el.value) : ''; };
    const venue = props.inPerson && props.venue
        ? [props.venue.name, props.venue.address1, props.venue.city].filter(Boolean).join(', ')
        : (props.inPerson ? (props.venueName || '') : '');
    postJson(faq.urls.suggest, {
        name: field('event_name') || props.eventName || '',
        short_description: field('short_description'),
        description: field('description'),
        venue: venue,
        online: !! props.online,
        tickets: props.ticketMode === 'tickets',
        existing: faq.items.map((it) => it.q).filter((q) => q.trim()),
    }).then((data) => {
        if (! faq.pick || faq.pick.kind !== 'ai') { return; }
        faq.pick = { kind: 'ai', busy: false, rows: faqRowsFor(data.faqs || []) };
        faq.live = faq.labels.ready;
        setTimeout(() => { faq.live = ''; }, 1500);
        nextTick(() => { const box = document.querySelector('#event-faq-body .faq-check'); if (box) { box.focus(); } });
    }).catch(() => {
        faq.pick = null;
        faq.failed = true;
    });
}

function faqPickSource(hash) {
    if (! faq.pick) { return; }
    faq.pick.src = hash;
    faq.pick.rows = [];
    postJson(faq.urls.faqs.replace('__HASH__', encodeURIComponent(hash)))
        .then((data) => {
            if (faq.pick && faq.pick.src === hash) {
                faq.pick.rows = faqRowsFor(data.faqs || []);
            }
        })
        .catch(() => {});
}

function faqPickClose() {
    const kind = faq.pick ? faq.pick.kind : '';
    faq.pick = null;
    nextTick(() => {
        const word = document.querySelector('#event-faq-body ' + (kind === 'ai' ? '.faq-suggest' : '.faq-copy-open'));
        if (word) { word.focus(); }
    });
}

function faqPickAdd() {
    if (! faq.pick || faqPickOver.value) { return; }
    const added = faq.pick.rows.filter((r) => r.ticked).map((r) => faqNew(r.q, r.a));
    faq.pick = null;
    faqFlash(added);
}

// Reordering by the handle, where a pointer can (the handle is hidden on touch).
function faqDragStart(e, i) {
    faqDragFrom.value = i;
    if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', '');
    }
}

function faqDragOver(e) {
    if (faqDragFrom.value !== null) { e.preventDefault(); }
}

function faqDrop(e, to) {
    if (faqDragFrom.value === null) { return; }
    e.preventDefault();
    const from = faqDragFrom.value;
    faqDragFrom.value = null;
    if (from !== to) {
        faq.items.splice(to, 0, faq.items.splice(from, 1)[0]);
        faqChanged();
    }
}

onMounted(() => {
    // A refused save: the question it points at comes into view once the page is laid out. The
    // page's load-time scroll guard (event/edit) brings eventLoadFocus into view after every load
    // listener, so this only names it.
    const refused = faq.items.find((it) => it.err);
    if (refused) {
        window.addEventListener('load', () => { window.eventLoadFocus = 'faq_q_' + refused.key; });
    }
});
</script>
