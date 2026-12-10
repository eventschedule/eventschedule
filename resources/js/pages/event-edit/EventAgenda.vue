<template>
    <p v-if="parts.length && ! showTimes" class="event-hint">{{ words.agenda_show_times_help }}</p>
    <p v-if="!parts.length" class="event-empty">{{ words.agenda_empty_help }}</p>

    <div v-if="parts.length" class="event-agenda-head" :class="{ 'no-times': ! showTimes }" aria-hidden="true">
        <i></i>
        <span v-if="showTimes"><span>{{ words.start_time }}</span><span>{{ words.end_time }}</span></span>
        <span>{{ words.part_name }}</span>
    </div>
    <div v-if="parts.length" class="event-agenda" @dragover.prevent="onContainerPartDragOver($event)" @drop="onPartDrop()">
        <div v-for="(part, index) in parts" :key="part.uid" class="event-agenda-row"
             @dragover="onPartDragOver(index, $event)" @drop="onPartDrop()"
             :class="{ 'opacity-50': partDragIndex === index }"
             :style="{ paddingTop: partDropTargetIndex === index && partDragIndex !== null && partDragIndex !== index ? '2.5rem' : '', transition: 'padding 150ms ease' }">
            <div class="event-agenda-line" :class="{ 'has-times': showTimes }">
                <!-- Only the handle starts a drag, so text in the fields can still be selected. -->
                <span class="event-drag" draggable="true" @dragstart="onPartDragStart(index)" @dragend="onPartDragEnd" :title="words.drag_to_reorder">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <circle cx="5.5" cy="3.5" r="1.5"/><circle cx="10.5" cy="3.5" r="1.5"/><circle cx="5.5" cy="8" r="1.5"/><circle cx="10.5" cy="8" r="1.5"/><circle cx="5.5" cy="12.5" r="1.5"/><circle cx="10.5" cy="12.5" r="1.5"/>
                    </svg>
                </span>
                <input type="text" v-model="part.name" :name="'event_parts[' + index + '][name]'" required @keydown.enter.prevent :placeholder="words.part_name" :aria-label="words.part_name"
                    class="event-agenda-name block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" />
                <div class="event-agenda-actions">
                    <button type="button" class="event-icon-btn" @click="movePartUp(index)" :disabled="index === 0" :title="words.up" :aria-label="words.up">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                    </button>
                    <button type="button" class="event-icon-btn" @click="movePartDown(index)" :disabled="index === parts.length - 1" :title="words.down" :aria-label="words.down">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                    </button>
                    <button type="button" class="event-icon-btn is-remove" @click="removePart(index)" :title="words.remove" :aria-label="words.remove">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="event-agenda-times" v-if="showTimes">
                    <div class="relative">
                        <input type="text" v-typed-text="formatPartTime(part.start_time)" :placeholder="words.start_time" :aria-label="words.start_time"
                               @focus="initPartTimePickerOnFocus($event, part.uid, 'start')" @change="onPartTimeChange(index, 'start_time', $event)" @keydown.enter.prevent
                               class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" />
                        <div class="time-dropdown" :ref="(el) => keep(dropdowns, 'start' + part.uid, el)"></div>
                    </div>
                    <div class="relative">
                        <input type="text" v-typed-text="formatPartTime(part.end_time)" :placeholder="words.end_time" :aria-label="words.end_time"
                               @focus="initPartTimePickerOnFocus($event, part.uid, 'end')" @change="onPartTimeChange(index, 'end_time', $event)" @keydown.enter.prevent
                               class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" />
                        <div class="time-dropdown" :ref="(el) => keep(dropdowns, 'end' + part.uid, el)"></div>
                    </div>
                </div>
            </div>
            <!-- Always posted. With "Show times" off the agenda has no times, and that is SAID: sent
                 as empty values, and announced by the save bar. It used to happen by the fields
                 simply not being on the page, which the server read as "delete them". -->
            <input type="hidden" :name="'event_parts[' + index + '][start_time]'" :value="showTimes ? part.start_time : ''" />
            <input type="hidden" :name="'event_parts[' + index + '][end_time]'" :value="showTimes ? part.end_time : ''" />
            <input type="hidden" :name="'event_parts[' + index + '][id]'" :value="part.id || ''" />
            <div class="event-agenda-sub">
                <button type="button" class="event-link" v-if="! partDescOpen[part.uid]" @click="openPartDescription(part)">+ {{ words.add_description }}</button>
                <div v-show="partDescOpen[part.uid]">
                    <!-- The text is the textarea's content, not a :value, or the editor's field would be rewritten under the editor. -->
                    <textarea :ref="(el) => keep(descriptionFields, part.uid, el)" :name="'event_parts[' + index + '][description]'" rows="3"
                              :data-content-dir="setup.contentDir" :aria-label="words.description"
                              class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">{{ part.description }}</textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-3">
        <button type="button" @click="addPart" class="event-link">+ {{ words.add_part }}</button>
    </div>
    <input type="hidden" name="agenda_show_times" :value="showTimes ? '1' : '0'" />

    <!-- The page draws the Import row only where it is offered, and it is the page's, because Help
         and the guide find it there (EventFormHelpTest). Locked, it has no body. -->
    <div v-if="$slots['import-row']" class="event-subrows">
        <slot name="import-row" :open="agendaImportOpen || showPartsPreview" :toggle="toggleImport"></slot>
        <div v-if="setup.importOpens" v-show="agendaImportOpen || showPartsPreview" class="event-subrow-body">
            <div v-if="partsImportError" role="alert" class="mb-3 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400">{{ partsImportError }}</div>
            <textarea v-model="partsText" rows="4" class="block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm" :placeholder="words.paste_setlist_or_agenda" :aria-label="words.paste_setlist_or_agenda"></textarea>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200" @click="parsePartsFromText" :disabled="parsingParts || !partsText">
                    {{ words.read_this_text }}
                </button>
                <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200" @click="partsImageInput.click()" :disabled="parsingParts">
                    <span v-if="parsingParts">{{ words.parsing_image }}</span>
                    <span v-else>{{ words.or_choose_a_photo }}</span>
                </button>
                <input type="file" ref="partsImageInput" @change="parsePartsFromImage($event)" accept="image/*" class="hidden" />
            </div>
            <p class="event-hint">{{ words.agenda_import_adds }}</p>
            <div v-if="showPartsPreview" class="mt-3 border border-blue-200 dark:border-blue-800 rounded-lg p-4 bg-blue-50 dark:bg-blue-900/20">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-3">{{ words.preview_parts }}</h3>
                <div class="space-y-2 mb-4">
                    <div v-for="(part, index) in parsedPartsPreview" :key="index" class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <span class="font-medium text-gray-500">{{ index + 1 }}.</span>
                        <span>{{ part.name }}</span>
                        <span v-if="part.start_time" class="text-gray-400">({{ formatPartTime(part.start_time) }}<span v-if="part.end_time"> - {{ formatPartTime(part.end_time) }}</span>)</span>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <button type="button" class="event-link event-link-quiet" @click="showPartsPreview = false; parsedPartsPreview = []">{{ words.discard }}</button>
                    <button type="button" class="ap-btn-sm ap-secondary-btn inline-flex items-center justify-center px-4 py-2 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-sm text-gray-900 dark:text-gray-200 focus:outline-none disabled:opacity-25 transition-all duration-200" @click="acceptParsedParts">
                        {{ words.accept_parts }}
                    </button>
                </div>
            </div>
            <div class="event-links" v-if="! agendaPromptOpen && ! partsAiPrompt">
                <button type="button" class="event-link" @click="agendaPromptOpen = true">+ {{ words.instructions_for_the_ai }}</button>
            </div>
            <div class="mt-3" v-show="agendaPromptOpen || partsAiPrompt">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">
                    {{ words.ai_agenda_prompt }}
                </label>
                <textarea v-model="partsAiPrompt" rows="2" maxlength="500" class="mt-1 block w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm"
                    :placeholder="words.ai_agenda_prompt_placeholder"></textarea>
                <div class="mt-2">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <button type="button" role="switch" :aria-checked="savePartsAiPromptDefault ? 'true' : 'false'" @click="savePartsAiPromptDefault = ! savePartsAiPromptDefault; emit('changed')"
                            :class="['relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800', savePartsAiPromptDefault ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-200 dark:bg-gray-700']">
                            <span :class="['inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform mt-0.5', savePartsAiPromptDefault ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0.5 rtl:-translate-x-0.5']"></span>
                        </button>
                        <span><span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ words.use_instructions_for_every_event }}</span></span>
                    </label>
                </div>
            </div>
            <!-- Posted only where Import is drawn; the picture's two fields below always are. -->
            <input type="hidden" name="agenda_ai_prompt" :value="partsAiPrompt" />
            <input type="hidden" name="save_ai_prompt_default" :value="savePartsAiPromptDefault ? '1' : '0'" />
            <div class="mt-3">
                <label class="flex items-start gap-3 cursor-pointer">
                    <button type="button" role="switch" :aria-checked="saveAgendaImage ? 'true' : 'false'" @click="saveAgendaImage = ! saveAgendaImage; emit('changed')"
                        :class="['relative inline-flex h-6 w-11 flex-shrink-0 rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800', saveAgendaImage ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-200 dark:bg-gray-700']">
                        <span :class="['inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform mt-0.5', saveAgendaImage ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0.5 rtl:-translate-x-0.5']"></span>
                    </button>
                    <span><span class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ words.keep_the_photo }}</span><span class="block text-xs text-gray-500 dark:text-gray-400">{{ words.keep_the_photo_help }}</span></span>
                </label>
            </div>
            <div v-if="agendaImageFullUrl" class="mt-3">
                <div class="relative inline-block">
                    <img :src="agendaImageFullUrl" style="max-height:120px" class="rounded-lg border border-gray-200 dark:border-gray-600" />
                    <button type="button" @click="deleteAgendaImage" :title="words.remove" :aria-label="words.remove"
                        style="width: 20px; height: 20px; min-width: 20px; min-height: 20px;"
                        class="absolute -top-2 -right-2 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <input type="hidden" name="save_agenda_image" :value="saveAgendaImage ? '1' : '0'" />
    <input type="hidden" name="agenda_image_url" :value="agendaImageUrl" />
</template>

<script setup>
// The Agenda tab of the event form (event/edit), drawn on the form's own Vue app
// (tools/vite-page-vue.mjs). Two things are the form's and are only read here, because its tabs,
// its save bar and its Save read them: the parts, which this edits in place, and whether their
// times show, which the switch beside the tab's title sets. Everything else (each description's
// editor, the drag, the AI import) is the tab's own. App\View\Events\AgendaEditor says the words,
// the addresses and where the import starts.
import { nextTick, onMounted, reactive, ref } from 'vue';
import { formatMinutesToTime, formatPartTime, initPartTimePicker, parseTimeToMinutes } from './times.js';

const props = defineProps({
    parts: { type: Array, required: true },
    showTimes: { type: Boolean, required: true },
    setup: { type: Object, required: true },
});

// A switch pressed, which fires no `input` for the form to hear. The form watches the parts itself.
const emit = defineEmits(['changed']);

const words = props.setup.words;

let partUidCounter = props.setup.uidStart;
const partDescOpen = reactive({});
const partDragIndex = ref(null);
const partDropTargetIndex = ref(null);

const parsingParts = ref(false);
const parsedPartsPreview = ref([]);
const showPartsPreview = ref(false);
const partsText = ref('');
const partsImportError = ref('');
const partsAiPrompt = ref(props.setup.aiPrompt);
const savePartsAiPromptDefault = ref(false);
const saveAgendaImage = ref(props.setup.saveImage);
const agendaImageUrl = ref(props.setup.imageUrl);
const agendaImageFullUrl = ref(props.setup.imageFullUrl);
const agendaImportOpen = ref(false);
const agendaPromptOpen = ref(false);

const partsImageInput = ref(null);

// Elements a part's row owns, by the part's key: its description field and its two time lists.
// Each description's editor (EasyMDE) is kept beside them, and is no state of the page's.
const descriptionFields = new Map();
const dropdowns = new Map();
const partEditors = {};

function keep(elements, key, el) {
    if (el) {
        elements.set(key, el);
    } else {
        elements.delete(key);
    }
}

function toggleImport() {
    agendaImportOpen.value = ! agendaImportOpen.value;
}

function addPart() {
    const newPart = { uid: partUidCounter++, id: '', name: '', description: '', start_time: '', end_time: '' };
    props.parts.push(newPart);
    // The part as the list holds it, so what its editor writes is heard: the page redrew this tab
    // on every key while it was part of the form's own template, and a component is redrawn only
    // by what it reads.
    initPartEditor(props.parts[props.parts.length - 1]);
}

function removePart(index) {
    const part = props.parts[index];
    destroyPartEditor(part);
    props.parts.splice(index, 1);
}

function onPartTimeChange(index, field, event) {
    var minutes = parseTimeToMinutes(event.target.value);
    if (minutes !== null) {
        var h = Math.floor(minutes / 60);
        var m = minutes % 60;
        props.parts[index][field] = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        event.target.value = formatMinutesToTime(minutes);
    } else {
        props.parts[index][field] = '';
        event.target.value = '';
    }
}

function initPartTimePickerOnFocus(event, uid, type) {
    var inputEl = event.target;
    var dropdownEl = dropdowns.get(type + uid);
    if (dropdownEl && !inputEl._timepickerInit) {
        initPartTimePicker(inputEl, dropdownEl);
    }
}

function movePartUp(index) {
    if (index > 0) {
        const temp = props.parts[index];
        props.parts.splice(index, 1);
        props.parts.splice(index - 1, 0, temp);
    }
}

function movePartDown(index) {
    if (index < props.parts.length - 1) {
        const temp = props.parts[index];
        props.parts.splice(index, 1);
        props.parts.splice(index + 1, 0, temp);
    }
}

function onPartDragStart(index) {
    partDragIndex.value = index;
}

function onPartDragOver(index, event) {
    event.preventDefault();
    if (partDragIndex.value === null) return;
    const rect = event.currentTarget.getBoundingClientRect();
    const midpoint = rect.top + rect.height / 2;
    const target = event.clientY < midpoint ? index : index + 1;
    if (target === partDragIndex.value || target === partDragIndex.value + 1) {
        partDropTargetIndex.value = null;
    } else {
        partDropTargetIndex.value = target;
    }
}

function onPartDrop() {
    if (partDragIndex.value === null || partDropTargetIndex.value === null) {
        partDragIndex.value = null;
        partDropTargetIndex.value = null;
        return;
    }
    const item = props.parts.splice(partDragIndex.value, 1)[0];
    const insertAt = partDropTargetIndex.value > partDragIndex.value ? partDropTargetIndex.value - 1 : partDropTargetIndex.value;
    props.parts.splice(insertAt, 0, item);
    partDragIndex.value = null;
    partDropTargetIndex.value = null;
}

function onPartDragEnd() {
    partDragIndex.value = null;
    partDropTargetIndex.value = null;
}

function onContainerPartDragOver(event) {
    if (partDragIndex.value === null || props.parts.length === 0) return;
    const container = event.currentTarget;
    const firstChild = container.children[0];
    if (firstChild) {
        const rect = firstChild.getBoundingClientRect();
        if (event.clientY < rect.top + rect.height / 2) {
            if (0 !== partDragIndex.value && 0 !== partDragIndex.value + 1) {
                partDropTargetIndex.value = 0;
            } else {
                partDropTargetIndex.value = null;
            }
        }
    }
}

function openPartDescription(part) {
    partDescOpen[part.uid] = true;
    nextTick(() => {
        var editor = partEditors[part.uid];
        var field = descriptionFields.get(part.uid);
        if (editor && editor.codemirror) {
            editor.codemirror.focus();
        } else if (field) {
            field.focus();
        }
    });
}

/** The part's description gets its editor, which writes what is typed to the part. */
function initPartEditor(part) {
    nextTick(() => {
        const textarea = descriptionFields.get(part.uid);
        if (textarea && !partEditors[part.uid] && window.initTinyMDE) {
            partEditors[part.uid] = window.initTinyMDE(textarea, () => {
                part.description = partEditors[part.uid].value();
            });
        }
    });
}

function destroyPartEditor(part) {
    if (partEditors[part.uid]) {
        partEditors[part.uid]._stopEditorObserver?.();
        partEditors[part.uid].toTextArea();
        delete partEditors[part.uid];
    }
}

function initAllPartEditors() {
    // A description that has text shows; an empty one waits behind its link.
    props.parts.forEach(part => {
        if (part.description) {
            partDescOpen[part.uid] = true;
        }
    });
    // The form's script runs BEFORE the deferred app.js module that defines window.initTinyMDE.
    // So every saved part's description used to be skipped and left as a one-row textarea, while
    // a part added later got the editor: "the agenda is compressed into tiny windows" once it had
    // been saved (support, 2026-11). Wait for the module when it has not run yet.
    if (window.initTinyMDE) {
        props.parts.forEach(part => initPartEditor(part));
    } else if (document.readyState !== 'complete') {
        // (Was `=== 'loading'` while this ran inline. A module runs once the page is parsed,
        // at 'interactive', still ahead of app.js and of DOMContentLoaded.)
        document.addEventListener('DOMContentLoaded', () => {
            props.parts.forEach(part => initPartEditor(part));
        }, { once: true });
    }
}

/** What the import's server said, when it said something: every refusal used to read "Request failed". */
function sendForParts(formData) {
    if (props.setup.eventId) {
        formData.append('event_id', props.setup.eventId);
    }
    formData.append('_token', props.setup.csrf);
    return fetch(props.setup.parseUrl, {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => {
        if (r.status === 429) throw new Error(words.ai_rate_limit);
        if (!r.ok) {
            return r.json().catch(() => ({})).then(body => {
                throw new Error(body.error || body.message || words.something_went_wrong);
            });
        }
        return r.json();
    });
}

function showParsedParts(data) {
    if (data.error) {
        partsImportError.value = data.error;
        return false;
    }
    const parts = data.parts || [];
    if (parts.length > 0) {
        parsedPartsPreview.value = parts;
        showPartsPreview.value = true;
    } else {
        partsImportError.value = words.import_found_nothing;
    }
    return true;
}

function parsePartsFromImage(event) {
    const file = event.target.files[0];
    if (!file) return;
    parsingParts.value = true;
    partsImportError.value = '';
    const formData = new FormData();
    formData.append('parts_image', file);
    formData.append('ai_prompt', partsAiPrompt.value);
    formData.append('save_ai_prompt_default', savePartsAiPromptDefault.value ? '1' : '0');
    formData.append('save_agenda_image', saveAgendaImage.value ? '1' : '0');
    sendForParts(formData)
    .then(data => {
        parsingParts.value = false;
        event.target.value = '';
        if (showParsedParts(data) && data.agenda_image_url) {
            agendaImageUrl.value = data.agenda_image_url;
            agendaImageFullUrl.value = data.agenda_image_full_url;
        }
    })
    .catch(err => {
        parsingParts.value = false;
        event.target.value = '';
        partsImportError.value = err.message || words.something_went_wrong;
    });
}

function parsePartsFromText() {
    if (!partsText.value) return;
    parsingParts.value = true;
    partsImportError.value = '';
    const formData = new FormData();
    formData.append('parts_text', partsText.value);
    formData.append('ai_prompt', partsAiPrompt.value);
    formData.append('save_ai_prompt_default', savePartsAiPromptDefault.value ? '1' : '0');
    sendForParts(formData)
    .then(data => {
        parsingParts.value = false;
        showParsedParts(data);
    })
    .catch(err => {
        parsingParts.value = false;
        partsImportError.value = err.message || words.something_went_wrong;
    });
}

function acceptParsedParts() {
    parsedPartsPreview.value.forEach(part => {
        const added = {
            uid: partUidCounter++,
            id: '',
            name: part.name || '',
            description: part.description || '',
            start_time: part.start_time || '',
            end_time: part.end_time || '',
        };
        props.parts.push(added);
        // As a part added by hand is: its description gets its editor, and shows when it has text.
        if (added.description) {
            partDescOpen[added.uid] = true;
        }
        initPartEditor(props.parts[props.parts.length - 1]);
    });
    parsedPartsPreview.value = [];
    showPartsPreview.value = false;
    partsText.value = '';
    partsImportError.value = '';
}

function deleteAgendaImage() {
    if (!confirm(words.are_you_sure)) return;
    if (props.setup.deleteImageUrl) {
        fetch(props.setup.deleteImageUrl, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': props.setup.csrf,
                'Accept': 'application/json'
            }
        }).then(response => {
            if (response.ok) {
                agendaImageUrl.value = '';
                agendaImageFullUrl.value = '';
            } else {
                alert(words.failed_to_delete_image);
            }
        });
    } else {
        agendaImageUrl.value = '';
        agendaImageFullUrl.value = '';
    }
}

onMounted(() => {
    nextTick(() => initAllPartEditors());
});
</script>
