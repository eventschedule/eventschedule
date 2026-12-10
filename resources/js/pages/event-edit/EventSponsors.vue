<template>
    <div>
        <input type="hidden" name="sponsor_mode" :value="mode">
        <div class="event-tiles mb-6" role="group" :aria-label="words.sponsors">
            <button type="button" class="event-tile" :class="{ 'is-on': mode === 'default' }" :aria-pressed="mode === 'default' ? 'true' : 'false'" @click="choose('default')">
                <span class="event-tile-title">{{ words.same_as_schedule }}</span>
                <!-- Whose and which: the names of the schedule's sponsors, or that it has none. -->
                <span class="event-tile-help">{{ setup.sameAsSchedule }}</span>
            </button>
            <button type="button" class="event-tile" :class="{ 'is-on': mode === 'none' }" :aria-pressed="mode === 'none' ? 'true' : 'false'" @click="choose('none')">
                <span class="event-tile-title">{{ words.no_sponsors }}</span>
                <span class="event-tile-help">{{ words.sponsors_none_help }}</span>
            </button>
            <button type="button" class="event-tile" :class="{ 'is-on': mode === 'custom' }" :aria-pressed="mode === 'custom' ? 'true' : 'false'" @click="choose('custom')">
                <span class="event-tile-title">{{ words.sponsors_own }}</span>
                <span class="event-tile-help">{{ words.sponsors_own_help }}</span>
            </button>
        </div>

        <!-- v-show, never v-if: the logo inputs are added into their container by script. -->
        <div v-show="mode === 'custom'">
            <input type="hidden" name="existing_event_sponsors" :value="JSON.stringify(sponsors.filter(s => !s.newFile))">
            <!-- The ones posted as uploads, without their files: for the page a refused save
                 comes back to, which cannot be sent the files again. A stored sponsor being
                 given a new logo is in this list and not the one above, and used to vanish
                 from the page, so that the next save deleted it. The server ignores it. -->
            <input type="hidden" name="pending_event_sponsors" :value="JSON.stringify(sponsors.filter(s => s.newFile).map(s => ({ logo: s.logo || '', name: s.name || '', url: s.url || '', tier: s.tier || '' })))">
            <div id="new-event-sponsor-inputs-container" ref="uploads"></div>

            <!-- Sponsor list -->
            <p class="event-hint">{{ words.sponsors_own_hint }}</p>
            <div id="event-sponsors-list" ref="list" class="event-list mb-4">
                <div v-for="(sponsor, index) in sponsors" :key="index"
                    class="sponsor-item event-list-row is-centered"
                    :class="{'ring-2 ring-[var(--brand-blue)]': editing === index}">
                    <div class="drag-handle cursor-grab text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 flex-shrink-0">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M7 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 8a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM13 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                        </svg>
                    </div>
                    <div class="flex-shrink-0 bg-white dark:bg-gray-700 rounded border border-gray-200 dark:border-gray-600 flex items-center justify-center overflow-hidden" style="width: 72px; height: 48px;">
                        <img v-if="sponsor.logo_url" :src="sponsor.logo_url" :alt="sponsor.name || ''" class="max-w-full max-h-full object-contain" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{{ sponsor.name || '' }}</div>
                        <span v-if="sponsor.tier === 'gold'" class="inline-block text-xs px-1.5 py-0.5 rounded bg-yellow-100 dark:bg-yellow-900/30 text-yellow-800 dark:text-yellow-300">{{ words.gold }}</span>
                        <span v-if="sponsor.tier === 'silver'" class="inline-block text-xs px-1.5 py-0.5 rounded bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-gray-300">{{ words.silver }}</span>
                        <span v-if="sponsor.tier === 'bronze'" class="inline-block text-xs px-1.5 py-0.5 rounded bg-orange-100 dark:bg-orange-900/30 text-orange-800 dark:text-orange-300">{{ words.bronze }}</span>
                        <div v-if="sponsor.url" class="text-xs text-gray-500 dark:text-gray-400 truncate">{{ sponsor.url }}</div>
                    </div>
                    <button type="button" @click="edit(index)" class="event-icon-btn" :title="words.edit" :aria-label="words.edit">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                    </button>
                    <button type="button" @click="remove(index)" class="event-icon-btn" :title="words.remove" :aria-label="words.remove">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Limit message -->
            <div v-if="sponsors.length >= setup.max" class="mb-4">
                <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                    <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <span>{{ words.max_sponsors_reached }}</span>
                    </p>
                </div>
            </div>

            <!-- Unsaved-uploads advisory: PHP caps files per request -->
            <div v-if="sponsors.filter(s => s.newFile).length >= MAX_PENDING_UPLOADS" class="mb-4">
                <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3">
                    <p class="text-sm text-amber-800 dark:text-amber-200 flex items-start gap-2">
                        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <span>{{ words.save_sponsors_before_adding_more }}</span>
                    </p>
                </div>
            </div>

            <!-- Add/Edit sponsor form -->
            <div v-if="sponsors.length > 0 && sponsors.length < setup.max && ! open && editing < 0">
                <button type="button" class="event-link" @click="open = true">+ {{ words.add_sponsor }}</button>
            </div>
            <div v-if="(sponsors.length < setup.max && (open || sponsors.length === 0)) || editing >= 0">
                <div class="event-add-box">
                    <div v-if="problem" role="alert" class="mb-3 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400">{{ problem }}</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="event_sponsor_name_input">{{ words.sponsor_name }}</label>
                            <input type="text" id="event_sponsor_name_input" maxlength="100" v-model="draft.name"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm" />
                        </div>
                        <div>
                            <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="event_sponsor_url_input">{{ words.sponsor_url }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                            <input type="url" id="event_sponsor_url_input" maxlength="500" v-model="draft.url"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm" />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                        <div>
                            <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.sponsor_tier }}</label>
                            <select id="event_sponsor_tier_input" v-model="draft.tier"
                                class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm">
                                <option value="">-</option>
                                <option value="gold">{{ words.gold }}</option>
                                <option value="silver">{{ words.silver }}</option>
                                <option value="bronze">{{ words.bronze }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-medium text-sm text-gray-700 dark:text-gray-300">{{ words.logo }}</label>
                            <input type="file" ref="logoInput" accept="image/*" @change="previewLogo"
                                class="mt-1 block w-full text-sm text-gray-500 dark:text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-[var(--brand-button-bg)] file:text-white hover:file:bg-[var(--brand-button-bg-hover)]" />
                            <img v-if="preview" :src="preview" alt="Logo Preview" style="max-height:120px;" class="mt-2 rounded-lg border border-gray-200 dark:border-gray-600" />
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button v-if="editing >= 0" type="button" @click="cancelEdit" class="event-link event-link-quiet">
                            {{ words.cancel }}
                        </button>
                        <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200" @click="addOrSave">
                            <svg v-if="editing < 0" class="w-4 h-4 me-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <svg v-else class="w-4 h-4 me-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                            <span>{{ editing >= 0 ? words.done : words.add_sponsor }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
// The Sponsors row of the event form (event/edit, Page content tab), drawn on the form's own Vue app
// (tools/vite-page-vue.mjs). Four things are the form's and are only edited here, because its tabs,
// its save bar and its Save read them: the choice of whose sponsors (`mode`), the list, what is typed
// into the add form and not added yet (`draft`), and whether that form is open. Save adds what is
// waiting in it through addOrSave(). App\View\Events\SponsorsEditor says the words.
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

// PHP's max_file_uploads defaults to 20, and every unsaved sponsor adds one file input to the same
// POST. Warn well before that so uploads can't be silently dropped.
const MAX_PENDING_UPLOADS = 15;

const props = defineProps({
    sponsors: { type: Array, required: true },
    draft: { type: Object, required: true },
    setup: { type: Object, required: true },
});

const mode = defineModel('mode', { type: String });
const open = defineModel('open', { type: Boolean });

// A change made by a button, which fires no `input` for the form to hear. The form watches the list
// itself.
const emit = defineEmits(['changed']);

const words = props.setup.words;

const editing = ref(-1);
const preview = ref(null);
const problem = ref(props.setup.problem);

const list = ref(null);
const uploads = ref(null);
const logoInput = ref(null);

function choose(value) {
    mode.value = value;
    emit('changed');
}

function previewLogo(e) {
    const file = e.target.files[0];
    if (! file) {
        preview.value = null;
        props.draft.file = null;
        return;
    }
    props.draft.file = file;
    const reader = new FileReader();
    reader.onload = (ev) => { preview.value = ev.target.result; };
    reader.readAsDataURL(file);
}

/** Adds what is in the form, or keeps the edit. Answers whether it could: a new one needs a logo. */
function addOrSave() {
    const name = (props.draft.name || '').trim();
    const url = (props.draft.url || '').trim();
    const tier = props.draft.tier || '';

    if (editing.value >= 0) {
        const sponsor = props.sponsors[editing.value];
        sponsor.name = name;
        sponsor.url = url || null;
        sponsor.tier = tier;
        if (props.draft.file) {
            sponsor.logo_url = preview.value;
            sponsor.newFile = props.draft.file;
        }
        cancelEdit();
    } else {
        // Adding new. A logo is what a sponsor is shown by: say so, where this used to do nothing.
        if (! props.draft.file) {
            problem.value = words.sponsor_needs_logo;
            return false;
        }
        if (props.sponsors.length >= props.setup.max) {
            return false;
        }
        props.sponsors.push({
            name: name,
            logo: '',
            logo_url: preview.value,
            url: url || null,
            tier: tier,
            newFile: props.draft.file,
        });
        resetForm();
        open.value = false;
    }
    syncUploads();
    emit('changed');

    return true;
}

function edit(index) {
    editing.value = index;
    const sponsor = props.sponsors[index];
    props.draft.name = sponsor.name || '';
    props.draft.url = sponsor.url || '';
    props.draft.tier = sponsor.tier || '';
    preview.value = null;
    props.draft.file = null;
    if (logoInput.value) {
        logoInput.value.value = '';
    }
}

function remove(index) {
    if (editing.value === index) {
        cancelEdit();
    } else if (editing.value > index) {
        editing.value--;
    }
    props.sponsors.splice(index, 1);
    syncUploads();
}

function cancelEdit() {
    editing.value = -1;
    resetForm();
}

function resetForm() {
    problem.value = '';
    Object.assign(props.draft, { name: '', url: '', tier: '', file: null });
    preview.value = null;
    if (logoInput.value) {
        logoInput.value.value = '';
    }
}

/** The fields an unsaved logo is posted in. A file input cannot be drawn with its file, so these are made by hand. */
function syncUploads() {
    if (! uploads.value) {
        return;
    }
    uploads.value.innerHTML = '';
    let at = 0;
    props.sponsors.forEach((sponsor, place) => {
        if (! sponsor.newFile) {
            return;
        }
        const files = new DataTransfer();
        files.items.add(sponsor.newFile);
        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.name = 'event_sponsor_logos[' + at + ']';
        fileInput.style.display = 'none';
        fileInput.files = files.files;
        uploads.value.appendChild(fileInput);

        // Where it stands among the others, which the server puts it back to (SponsorUtils::placeUploads()).
        [['names', sponsor.name], ['urls', sponsor.url], ['tiers', sponsor.tier], ['positions', String(place)]].forEach(([what, value]) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'event_sponsor_' + what + '[' + at + ']';
            input.value = value || '';
            uploads.value.appendChild(input);
        });
        at++;
    });
}

let sortable = null;

function initSortable() {
    if (! list.value || typeof Sortable === 'undefined') {
        return;
    }
    if (sortable) {
        sortable.destroy();
    }
    let rowAfter = null;
    sortable = Sortable.create(list.value, {
        handle: '.drag-handle',
        animation: 150,
        ghostClass: 'opacity-50',
        onStart: (evt) => {
            rowAfter = evt.item.nextSibling;
        },
        onEnd: (evt) => {
            // The row goes back where Vue drew it, and Vue draws the new order from the list. Left
            // where it was dropped, it was moved a second time: the screen showed an order that
            // was neither the old one nor the one a save kept.
            evt.from.insertBefore(evt.item, rowAfter);
            // The one open in the form below is the same one wherever it goes.
            const edited = editing.value >= 0 ? props.sponsors[editing.value] : null;
            const item = props.sponsors.splice(evt.oldIndex, 1)[0];
            props.sponsors.splice(evt.newIndex, 0, item);
            editing.value = edited ? props.sponsors.indexOf(edited) : -1;
            syncUploads();
        },
    });
}

watch(mode, (value) => {
    if (value === 'custom') {
        nextTick(initSortable);
    } else {
        cancelEdit();
    }
});

onMounted(() => nextTick(initSortable));

onBeforeUnmount(() => {
    if (sortable) {
        sortable.destroy();
    }
});

defineExpose({ addOrSave });
</script>
