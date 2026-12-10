<script setup>
/**
 * The agenda maker's items, one compact row each: start, length and what happens, with the
 * speaker, the place, the track and a note behind the row's chevron. Enter in a name goes on to
 * the next item (adding one at the end of a day); the handle drags a row within its day, or moves
 * it with the arrow keys; the row's menu duplicates it, moves it to another day or deletes it,
 * with an Undo in place of a confirm().
 *
 * The rows are the editor's state (agenda.js); `groups` is the same state resolved, for the
 * times an item follows on with, each day's span and the items that overlap.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import EntryField from './EntryField.vue';
import { MAX_ROWS, blankRow, formatTime, newId } from './agenda.js';
import { daySpan, overlaps } from './entry.js';
import { trackNames } from './tracks.js';

const props = defineProps({
    state: { type: Object, required: true },
    groups: { type: Array, required: true },
});

const emit = defineEmits(['say', 'undo', 'focus-row']);

const expanded = reactive({});
const invalid = reactive({});
const openMenu = ref(null);
const dragging = ref(null);
const list = ref(null);

const trackList = computed(() => trackNames(props.state.rows));
const showTrack = computed(() => props.state.layout === 'grid' || props.state.rows.some((r) => (r.track || '').trim()));
const noteLabel = computed(() => (props.state.layout === 'runofshow' ? 'Cue or note' : 'Note'));

const resolvedById = computed(() => {
    const map = {};
    props.groups.forEach((g) => g.rows.forEach((r) => { map[r.id] = r; }));

    return map;
});
const overlapById = computed(() => Object.assign({}, ...props.groups.map((g) => overlaps(g))));
const spans = computed(() => props.groups.map((g) => daySpan(g, props.state.clock)));

const editorGroups = computed(() => Array.from({ length: props.state.days }, (_, i) => ({
    day: i + 1,
    rows: props.state.rows.filter((r) => r.day === i + 1),
})));

function focusById(id) {
    nextTick(() => document.getElementById(id)?.focus());
}

function snapshot() {
    return JSON.parse(JSON.stringify(props.state.rows));
}

function restoreRows(rows) {
    props.state.rows.splice(0, props.state.rows.length, ...rows);
}

function label(row) {
    return row.title.trim() ? `"${row.title.trim()}"` : 'this item';
}

function position(row) {
    const sameDay = props.state.rows.filter((r) => r.day === row.day);

    return sameDay.indexOf(row) + 1;
}

/** Puts a row after `after` (or at the end of its day), keeping each day's items together. */
function insertRow(row, after = null) {
    if (props.state.rows.length >= MAX_ROWS) {
        emit('say', `An agenda can hold up to ${MAX_ROWS} items.`);

        return false;
    }
    let at;
    if (after) {
        at = props.state.rows.indexOf(after) + 1;
    } else {
        at = props.state.rows.length;
        for (let i = props.state.rows.length - 1; i >= 0; i--) {
            if (props.state.rows[i].day <= row.day) {
                at = i + 1;
                break;
            }
            at = i;
        }
    }
    props.state.rows.splice(at, 0, row);

    return true;
}

function addRow(day) {
    const row = blankRow(day);
    if (insertRow(row)) {
        focusById(`am-title-${row.id}`);
    }
}

function addBreak(day) {
    const row = { ...blankRow(day), title: 'Break', duration: '15' };
    if (insertRow(row)) {
        emit('say', 'Added a 15-minute break at the end of the day.');
        focusById(`am-length-${row.id}`);
    }
}

function nextAfterEnter(row) {
    const sameDay = props.state.rows.filter((r) => r.day === row.day);
    const next = sameDay[sameDay.indexOf(row) + 1];
    if (next) {
        focusById(`am-title-${next.id}`);

        return;
    }
    const added = blankRow(row.day);
    if (insertRow(added, row)) {
        focusById(`am-title-${added.id}`);
    }
}

function onTitleEnter(event, row) {
    if (event.isComposing) {
        return;
    }
    event.preventDefault();
    nextAfterEnter(row);
}

function duplicate(row) {
    openMenu.value = null;
    const copy = { ...JSON.parse(JSON.stringify(row)), id: newId() };
    if (insertRow(copy, row)) {
        emit('say', `Duplicated ${label(row)}.`);
        focusById(`am-title-${copy.id}`);
    }
}

function moveToDay(row, day) {
    openMenu.value = null;
    const before = snapshot();
    props.state.rows.splice(props.state.rows.indexOf(row), 1);
    row.day = day;
    insertRow(row);
    emit('undo', { message: `Moved ${label(row)} to day ${day}.`, undo: () => restoreRows(before) });
    focusById(`am-handle-${row.id}`);
}

function remove(row) {
    openMenu.value = null;
    const before = snapshot();
    const sameDay = props.state.rows.filter((r) => r.day === row.day);
    const index = sameDay.indexOf(row);
    props.state.rows.splice(props.state.rows.indexOf(row), 1);
    if (!props.state.rows.length) {
        props.state.rows.push(blankRow(1));
    }
    emit('undo', { message: `Deleted ${label(row)}.`, undo: () => restoreRows(before) });
    const next = sameDay[index + 1] || sameDay[index - 1];
    if (next && props.state.rows.includes(next)) {
        focusById(`am-title-${next.id}`);
    } else {
        focusById(`am-add-${Math.min(row.day, props.state.days)}`);
    }
}

/** Moves a row to `to` (0-based) among the rows of its own day. */
function moveWithinDay(row, to) {
    const sameDay = props.state.rows.filter((r) => r.day === row.day);
    const from = sameDay.indexOf(row);
    const target = Math.max(0, Math.min(sameDay.length - 1, to));
    if (from === target) {
        return false;
    }
    const other = sameDay[target];
    props.state.rows.splice(props.state.rows.indexOf(row), 1);
    const at = props.state.rows.indexOf(other) + (target > from ? 1 : 0);
    props.state.rows.splice(at, 0, row);

    return true;
}

function onHandleKey(event, row) {
    const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
    if (!step) {
        return;
    }
    event.preventDefault();
    if (moveWithinDay(row, position(row) - 1 + step)) {
        const count = props.state.rows.filter((r) => r.day === row.day).length;
        emit('say', `Moved ${label(row)} to position ${position(row)} of ${count}.`);
        focusById(`am-handle-${row.id}`);
    }
}

/* Dragging by the handle, with a mouse, a pen or a finger. */
let drag = null;

function onHandleDown(event, row) {
    if (event.button !== undefined && event.button !== 0) {
        return;
    }
    event.preventDefault();
    event.currentTarget.setPointerCapture?.(event.pointerId);
    drag = { row, y: event.clientY, moved: false };
    dragging.value = row.id;
}

function onHandleMove(event) {
    if (!drag) {
        return;
    }
    if (!drag.moved && Math.abs(event.clientY - drag.y) < 4) {
        return;
    }
    drag.moved = true;
    const items = [...(list.value?.querySelectorAll(`[data-day="${drag.row.day}"] > li[data-row]`) || [])];
    let to = items.length - 1;
    for (let i = 0; i < items.length; i++) {
        const box = items[i].getBoundingClientRect();
        if (event.clientY < box.top + box.height / 2) {
            to = i;
            break;
        }
    }
    const from = items.findIndex((el) => el.dataset.row === drag.row.id);
    if (to > from && to !== items.length - 1) {
        to -= 1;
    }
    if (event.clientY > items[items.length - 1]?.getBoundingClientRect().bottom) {
        to = items.length - 1;
    }
    moveWithinDay(drag.row, to);
}

let dragged = false;

function onHandleClick(row) {
    if (dragged) {
        dragged = false;

        return;
    }
    toggleMenu(row);
}

function onHandleUp() {
    dragged = Boolean(drag?.moved);
    if (drag?.moved) {
        const count = props.state.rows.filter((r) => r.day === drag.row.day).length;
        emit('say', `Moved ${label(drag.row)} to position ${position(drag.row)} of ${count}.`);
    }
    drag = null;
    dragging.value = null;
}

function toggleMenu(row) {
    openMenu.value = openMenu.value === row.id ? null : row.id;
    if (openMenu.value) {
        nextTick(() => document.querySelector(`#am-menu-list-${row.id} [role="menuitem"]`)?.focus());
    }
}

function onMenuKey(event, row) {
    const items = [...document.querySelectorAll(`#am-menu-list-${row.id} [role="menuitem"]`)];
    const i = items.indexOf(document.activeElement);
    if (event.key === 'Escape') {
        event.preventDefault();
        openMenu.value = null;
        focusById(`am-handle-${row.id}`);
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        items[(i + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]?.focus();
    } else if (event.key === 'Tab') {
        openMenu.value = null;
    }
}

function onDocumentPointer(event) {
    if (openMenu.value && !event.target.closest?.('[data-row-menu]')) {
        openMenu.value = null;
    }
}

onMounted(() => document.addEventListener('pointerdown', onDocumentPointer));
onBeforeUnmount(() => document.removeEventListener('pointerdown', onDocumentPointer));

function autoStart(row) {
    const r = resolvedById.value[row.id];

    return r && r.startAuto ? formatTime(r.startMin, props.state.clock) : '';
}

function startAbove(row) {
    const sameDay = props.groups[row.day - 1]?.rows || [];
    const i = sameDay.findIndex((r) => r.id === row.id);
    for (let j = i - 1; j >= 0; j--) {
        if (sameDay[j].startMin !== null) {
            return sameDay[j].startMin;
        }
    }

    return null;
}

function startPlaceholder(row, index) {
    if (index === 0 && row.day === 1) {
        return props.state.clock === '24' ? '09:00' : '9:00 AM';
    }

    return autoStart(row) || (index === 0 ? (props.state.clock === '24' ? '09:00' : '9:00 AM') : '');
}

function titlePlaceholder(row, index) {
    if (index === 0) {
        return row.day === 1 ? 'Doors open' : 'What happens';
    }

    return row.start ? 'What happens' : 'Starts when the item above ends';
}

function hasDetails(row) {
    return Boolean(row.who.trim() || row.where.trim() || row.note.trim() || (row.track || '').trim());
}

function detailNames(row) {
    return [row.who.trim() && 'speaker', row.where.trim() && 'place', (row.track || '').trim() && 'track', row.note.trim() && 'note'].filter(Boolean).join(', ');
}

function overlapText(row) {
    const above = overlapById.value[row.id];
    if (!above) {
        return '';
    }

    return `Starts before "${above.title.trim() || 'the item above'}" ends at ${formatTime(above.endMin, props.state.clock)}.`;
}

function setInvalid(row, field, value) {
    invalid[`${row.id}:${field}`] = value;
}

function invalidText(row) {
    const start = invalid[`${row.id}:start`];
    const length = invalid[`${row.id}:length`];
    if (start) {
        return `"${start}" is not a time we can read. Try 9:30, 930, 2pm or 14:30.`;
    }
    if (length) {
        return `"${length}" is not a length we can read. Try 45, 1h30 or 1:30.`;
    }

    return '';
}

const field = 'block w-full min-w-0 rounded-lg border border-gray-300 bg-white px-2 py-2 text-base lg:text-[15px] text-gray-900 shadow-sm placeholder:text-gray-400 focus:border-[#4E81FA] focus:outline-none focus:ring-2 focus:ring-[#4E81FA]/40 aria-[invalid=true]:border-red-500 aria-[invalid=true]:ring-2 aria-[invalid=true]:ring-red-500/30 dark:border-white/15 dark:bg-white/[0.06] dark:text-white dark:placeholder:text-gray-500 dark:[color-scheme:dark]';
const smallLabel = 'mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400';
const iconButton = 'relative inline-flex h-11 w-10 items-center justify-center rounded-lg text-gray-500 transition-all duration-200 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-white';
const menuItem = 'flex min-h-[44px] w-full items-center gap-2 rounded-lg px-3 text-start text-sm text-gray-800 hover:bg-gray-100 focus:bg-gray-100 focus:outline-none dark:text-gray-100 dark:hover:bg-white/10 dark:focus:bg-white/10';
const addButton = 'inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl border border-dashed border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 transition-all duration-200 hover:border-[#4E81FA] hover:text-[#2f5fd0] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:border-white/20 dark:text-gray-200 dark:hover:text-white';
</script>

<template>
    <div ref="list">
        <datalist id="am-tracks"><option v-for="t in trackList" :key="t" :value="t"></option></datalist>

        <div v-for="(group, gi) in editorGroups" :key="'d' + group.day" :class="gi ? 'mt-6' : 'mt-3'">
            <div v-if="state.days > 1" class="mb-2 flex flex-wrap items-baseline justify-between gap-x-3">
                <h3 class="text-sm font-bold uppercase tracking-wide text-gray-700 dark:text-gray-300">Day {{ group.day }}</h3>
            </div>
            <div class="mb-1 hidden grid-cols-[1.75rem_5.75rem_4.5rem_minmax(0,1fr)_2.5rem] lg:grid-cols-[1.75rem_5.25rem_4.25rem_minmax(0,1fr)_2.5rem] gap-x-1.5 px-2 text-xs font-medium text-gray-500 dark:text-gray-400 sm:grid" aria-hidden="true">
                <span></span><span>Start</span><span>Length</span><span>What happens</span><span></span>
            </div>
            <ol :data-day="group.day" class="space-y-1.5">
                <li v-for="(row, index) in group.rows" :key="row.id" :data-row="row.id" @focusin="emit('focus-row', row.id)"
                    :class="['rounded-xl border p-1 transition-shadow duration-200', dragging === row.id ? 'border-[#4E81FA] bg-white shadow-lg dark:bg-[#1b1b24]' : 'border-transparent bg-gray-50 dark:bg-white/[0.03]', expanded[row.id] ? 'border-gray-200 dark:border-white/10' : '']">
                    <div class="grid grid-cols-[1.75rem_5.75rem_4.5rem_minmax(0,1fr)_2.5rem] lg:grid-cols-[1.75rem_5.25rem_4.25rem_minmax(0,1fr)_2.5rem] items-center gap-x-1.5 gap-y-1.5">
                        <!-- The handle: drag to reorder, arrow keys to move, press for the row's menu. -->
                        <div class="relative row-span-2 self-start sm:row-span-1 sm:self-center" data-row-menu>
                            <button :id="`am-handle-${row.id}`" type="button" data-handle aria-haspopup="menu" :aria-expanded="openMenu === row.id ? 'true' : 'false'"
                                class="flex h-11 w-7 cursor-grab touch-none items-center justify-center rounded-md text-gray-400 hover:bg-gray-200/70 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] active:cursor-grabbing dark:text-gray-500 dark:hover:bg-white/10 dark:hover:text-gray-200"
                                :aria-label="`Item ${index + 1} of ${group.rows.length}, ${label(row)}: press for Duplicate, Move or Delete, or use the up and down arrow keys to reorder`"
                                @pointerdown="onHandleDown($event, row)" @pointermove="onHandleMove" @pointerup="onHandleUp" @pointercancel="onHandleUp"
                                @click="onHandleClick(row)" @keydown="onHandleKey($event, row)">
                                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><circle cx="7" cy="5" r="1.4" /><circle cx="13" cy="5" r="1.4" /><circle cx="7" cy="10" r="1.4" /><circle cx="13" cy="10" r="1.4" /><circle cx="7" cy="15" r="1.4" /><circle cx="13" cy="15" r="1.4" /></svg>
                            </button>
                            <div v-if="openMenu === row.id" :id="`am-menu-list-${row.id}`" role="menu" :aria-labelledby="`am-handle-${row.id}`"
                                class="absolute start-0 top-12 z-30 w-52 rounded-xl border border-gray-200 bg-white p-1 shadow-xl dark:border-white/10 dark:bg-[#1b1b24]"
                                @keydown="onMenuKey($event, row)">
                                <button type="button" role="menuitem" :class="menuItem" @click="duplicate(row)">Duplicate</button>
                                <template v-if="state.days > 1">
                                    <button v-for="d in state.days" v-show="d !== row.day" :key="d" type="button" role="menuitem" :class="menuItem" @click="moveToDay(row, d)">Move to day {{ d }}</button>
                                </template>
                                <button type="button" role="menuitem" :class="[menuItem, 'text-red-700 dark:text-red-400']" @click="remove(row)">Delete</button>
                            </div>
                        </div>
                        <div class="col-start-2 row-start-2 sm:col-start-auto sm:row-start-auto">
                            <EntryField :id="`am-start-${row.id}`" v-model="row.start" kind="time" :clock="state.clock" :after="startAbove(row)"
                                :label="`Start of ${label(row)}`" :placeholder="startPlaceholder(row, index)" :class="field"
                                @invalid="setInvalid(row, 'start', $event)" @enter="focusById(`am-length-${row.id}`)" />
                        </div>
                        <div class="col-start-3 row-start-2 sm:col-start-auto sm:row-start-auto">
                            <EntryField :id="`am-length-${row.id}`" v-model="row.duration" kind="length" :clock="state.clock"
                                :label="`Length of ${label(row)}`" placeholder="min" :class="field"
                                @invalid="setInvalid(row, 'length', $event)" @enter="focusById(`am-title-${row.id}`)" />
                        </div>
                        <div class="col-span-3 col-start-2 row-start-1 sm:col-span-1 sm:col-start-auto sm:row-start-auto">
                            <input :id="`am-title-${row.id}`" v-model="row.title" type="text" maxlength="200" dir="auto" autocomplete="off"
                                :placeholder="titlePlaceholder(row, index)" :aria-label="`What happens, item ${index + 1}`" enterkeyhint="next" :class="field"
                                @keydown.enter="onTitleEnter($event, row)">
                        </div>
                        <button type="button" :class="[iconButton, 'col-start-5 row-start-1 sm:col-start-auto sm:row-start-auto']"
                            :aria-expanded="expanded[row.id] ? 'true' : 'false'" :aria-controls="`am-more-${row.id}`"
                            :aria-label="hasDetails(row) ? `Details of ${label(row)}: ${detailNames(row)}` : `Add a speaker, place or note to ${label(row)}`"
                            @click="expanded[row.id] = !expanded[row.id]">
                            <svg :class="['h-5 w-5 transition-transform duration-200', expanded[row.id] ? 'rotate-180' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                            <span v-if="hasDetails(row) && !expanded[row.id]" class="absolute end-1.5 top-2 h-2 w-2 rounded-full bg-[#4E81FA]" aria-hidden="true"></span>
                        </button>
                    </div>

                    <p v-if="overlapText(row) || invalidText(row)" class="flex items-start gap-1.5 px-2 pb-1 pt-1.5 text-sm text-amber-800 dark:text-amber-300 sm:ps-9">
                        <svg class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                        <span>{{ invalidText(row) || overlapText(row) }}</span>
                    </p>

                    <div v-show="expanded[row.id]" :id="`am-more-${row.id}`" class="grid grid-cols-1 gap-3 px-1 pb-2 pt-3 sm:grid-cols-2 sm:ps-9">
                        <div>
                            <label :for="`am-who-${row.id}`" :class="smallLabel">Speaker or host</label>
                            <input :id="`am-who-${row.id}`" v-model="row.who" type="text" maxlength="200" dir="auto" autocomplete="off" :class="field">
                        </div>
                        <div>
                            <label :for="`am-where-${row.id}`" :class="smallLabel">Location</label>
                            <input :id="`am-where-${row.id}`" v-model="row.where" type="text" maxlength="200" dir="auto" autocomplete="off" :class="field">
                        </div>
                        <div v-if="showTrack" class="sm:col-span-2">
                            <label :for="`am-track-${row.id}`" :class="smallLabel">Track or room</label>
                            <input :id="`am-track-${row.id}`" v-model="row.track" type="text" maxlength="100" dir="auto" autocomplete="off" placeholder="Main stage" list="am-tracks" :class="field">
                        </div>
                        <div class="sm:col-span-2">
                            <label :for="`am-note-${row.id}`" :class="smallLabel">{{ noteLabel }}</label>
                            <textarea :id="`am-note-${row.id}`" v-model="row.note" rows="2" maxlength="1000" dir="auto" :class="field"></textarea>
                        </div>
                    </div>
                </li>
            </ol>

            <p v-if="spans[group.day - 1]" class="mt-2 px-1 text-sm text-gray-600 dark:text-gray-400">
                <span class="font-medium text-gray-800 dark:text-gray-200">{{ state.days > 1 ? `Day ${group.day}:` : 'Total:' }}</span> {{ spans[group.day - 1] }}
            </p>

            <div class="mt-3 flex flex-wrap gap-2">
                <button :id="`am-add-${group.day}`" type="button" :class="addButton" @click="addRow(group.day)">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                    {{ state.days > 1 ? `Add an item to day ${group.day}` : 'Add an item' }}
                </button>
                <button type="button" :class="addButton" @click="addBreak(group.day)">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                    Add a break
                </button>
            </div>
        </div>
    </div>
</template>
