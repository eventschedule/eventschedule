<template>
    <!-- Poll message/error -->
    <div v-if="message" class="mb-4 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-700 dark:text-green-400">
        {{ message }}
    </div>
    <div v-if="error" class="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-400">
        {{ error }}
    </div>

    <!-- Existing Polls -->
    <div v-if="polls.length > 0" class="space-y-4 mb-4">
        <div v-for="(poll, pollIndex) in polls" :key="poll.hash || ('new-' + pollIndex)" class="border border-gray-200 dark:border-gray-700 rounded-lg p-4">
            <!-- Question input -->
            <div class="flex items-start justify-between gap-3 mb-3">
                <div class="flex-1">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.poll_question }}</label>
                    <input type="text" v-model="poll.question" maxlength="500" @keydown.enter.prevent class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] sm:text-sm" :placeholder="words.poll_question">
                </div>
                <span v-if="poll.hash" class="shrink-0 mt-6 inline-flex items-center px-2 py-0.5 rounded text-xs font-medium"
                      :class="poll.is_active ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-400'">
                    {{ poll.is_active ? words.poll_active : words.poll_closed_status }}
                </span>
            </div>

            <!-- Options: read-only with vote results when has votes -->
            <template v-if="poll.votes_count > 0">
                <div v-for="(option, idx) in poll.options" :key="idx" class="mb-2">
                    <div class="flex justify-between text-sm mb-1">
                        <span class="text-gray-700 dark:text-gray-300">{{ option }}</span>
                        <span class="text-gray-500 dark:text-gray-400 text-xs tabular-nums">{{ optionCount(poll, idx) }} ({{ optionPct(poll, idx) }}%)</span>
                    </div>
                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2">
                        <div class="h-2 rounded-full" :style="barStyle(poll, idx)"></div>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2 mb-3">
                    {{ poll.votes_count }} {{ words.votes }}
                </p>
                <p class="event-hint">{{ words.cannot_edit_poll_with_votes }}</p>
            </template>

            <!-- Options: editable when no votes -->
            <template v-else>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ words.poll_options }}</label>
                    <div v-for="(option, idx) in poll.options" :key="idx" class="flex items-center gap-2 mb-2">
                        <input type="text" v-model="poll.options[idx]" maxlength="200" @keydown.enter.prevent class="flex-1 rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 shadow-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] sm:text-sm" :placeholder="words.option_placeholder + ' ' + (idx + 1)">
                        <button v-if="poll.options.length > 2" type="button" @click="removeOption(poll, idx)" class="event-icon-btn is-remove flex-shrink-0" :title="words.remove" :aria-label="words.remove">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                        </button>
                    </div>
                    <div class="flex items-center justify-between mt-1">
                        <button v-if="poll.options.length < 10" type="button" @click="addOption(poll)" class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] flex items-center gap-1">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            {{ words.add_option }}
                        </button>
                        <span v-else></span>
                        <button v-if="!poll.hash" type="button" @click="removePoll(pollIndex)" class="text-sm text-red-600 dark:text-red-400 hover:text-red-800 dark:hover:text-red-300">
                            {{ words.remove }}
                        </button>
                    </div>
                </div>
            </template>

            <!-- User options toggles -->
            <div class="mb-3 space-y-2">
                <div class="flex items-center gap-3">
                    <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                        <input type="checkbox" :checked="poll.allow_user_options"
                            @change="poll.allow_user_options = $event.target.checked; if (!$event.target.checked) poll.require_option_approval = false"
                            class="sr-only peer">
                        <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                        <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                    </label>
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ words.allow_user_options }}</span>
                </div>
                <div v-if="poll.allow_user_options" class="flex items-center gap-3">
                    <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                        <input type="checkbox" :checked="poll.require_option_approval"
                            @change="poll.require_option_approval = $event.target.checked"
                            class="sr-only peer">
                        <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                        <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                    </label>
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ words.require_option_approval }}</span>
                </div>
            </div>

            <!-- Pending options -->
            <template v-if="poll.hash && poll.pending_options && poll.pending_options.length > 0">
                <div class="mb-3">
                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                        {{ words.pending_options }}
                        <span class="inline-flex items-center justify-center w-5 h-5 text-xs font-bold text-white bg-red-500 rounded-full ms-1">{{ poll.pending_options.length }}</span>
                    </p>
                    <div v-for="(pending, pendingIdx) in poll.pending_options" :key="pendingIdx" class="flex items-center justify-between gap-2 mb-2 px-3 py-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700">
                        <span class="text-sm text-gray-800 dark:text-gray-200">{{ pending.label }}</span>
                        <div class="flex items-center gap-1 shrink-0">
                            <button type="button" @click="approveOption(poll, pendingIdx)" :disabled="busy"
                                    class="text-xs px-2 py-1 rounded bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 hover:bg-green-200 dark:hover:bg-green-900/50 disabled:opacity-50">
                                {{ words.approve }}
                            </button>
                            <button type="button" @click="rejectOption(poll, pendingIdx)" :disabled="busy"
                                    class="text-xs px-2 py-1 rounded bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400 hover:bg-red-200 dark:hover:bg-red-900/50 disabled:opacity-50">
                                {{ words.reject }}
                            </button>
                        </div>
                    </div>
                </div>
            </template>

            <!-- Actions -->
            <div v-if="poll.hash" class="flex items-center gap-4">
                <button type="button" @click="togglePoll(poll)" :disabled="busy" class="event-link disabled:opacity-50">
                    {{ poll.is_active ? words.close_poll : words.reopen_poll }}
                </button>
                <button type="button" @click="deletePoll(poll, pollIndex)" :disabled="busy" class="event-link is-danger disabled:opacity-50">
                    {{ words.delete }}
                </button>
            </div>
        </div>
    </div>
    <p v-else class="text-gray-500 dark:text-gray-400 mb-4">{{ words.no_polls }}</p>

    <!-- Hidden inputs for form submission -->
    <template v-for="(poll, pIdx) in polls" :key="'poll-input-' + pIdx">
        <input type="hidden" :name="'polls[' + pIdx + '][hash]'" :value="poll.hash || ''">
        <input type="hidden" :name="'polls[' + pIdx + '][question]'" :value="poll.question">
        <input type="hidden" :name="'polls[' + pIdx + '][options]'" :value="JSON.stringify(poll.options)">
        <input type="hidden" :name="'polls[' + pIdx + '][allow_user_options]'" :value="poll.allow_user_options ? '1' : '0'">
        <input type="hidden" :name="'polls[' + pIdx + '][require_option_approval]'" :value="poll.require_option_approval ? '1' : '0'">
    </template>

    <!-- Add Poll Link -->
    <button type="button" @click="addPoll" v-if="polls.length < 5"
            class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] flex items-center gap-1">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
        </svg>
        {{ words.add_poll }}
    </button>
</template>

<script setup>
// The Polls row of the event form (event/edit, Engagement tab), drawn on the form's own Vue app
// (tools/vite-page-vue.mjs). The list is the form's: its tabs, its save bar and its check for an
// unfinished poll read it, and this edits it in place. The two messages are the form's too, because
// that check speaks through one of them. App\View\Events\PollsEditor says the words and the addresses.
import { ref } from 'vue';

const props = defineProps({
    polls: { type: Array, required: true },
    setup: { type: Object, required: true },
});

const message = defineModel('message', { type: String, default: '' });
const error = defineModel('error', { type: String, default: '' });

// A change made by a button, which fires no `input` for the form to hear. What is typed, and the
// switches, it hears by itself; closing, deleting and answering a suggestion are done at once and
// are no change to save.
const emit = defineEmits(['changed']);

const words = props.setup.words;
const busy = ref(false);

function addPoll() {
    props.polls.push({ hash: null, question: '', options: ['', ''], is_active: true, allow_user_options: false, require_option_approval: false, pending_options: [], votes_count: 0, results: [] });
    emit('changed');
}

function removePoll(index) {
    props.polls.splice(index, 1);
    emit('changed');
}

function addOption(poll) {
    poll.options.push('');
    emit('changed');
}

function removeOption(poll, index) {
    poll.options.splice(index, 1);
    emit('changed');
}

function optionCount(poll, index) {
    return poll.results[index] || 0;
}

function optionPct(poll, index) {
    const count = poll.results[index] || 0;
    return poll.votes_count > 0 ? Math.round(count / poll.votes_count * 100) : 0;
}

function barStyle(poll, index) {
    const count = poll.results[index] || 0;
    const pct = poll.votes_count > 0 ? Math.round(count / poll.votes_count * 100) : 0;
    const maxCount = poll.votes_count > 0 ? Math.max(...poll.options.map((_, i) => poll.results[i] || 0)) : 0;
    const width = Math.max(pct, poll.votes_count > 0 ? 2 : 0);
    const color = (count === maxCount && poll.votes_count > 0) ? 'var(--brand-blue)' : '#9ca3af';
    return { width: width + '%', backgroundColor: color };
}

/** One request about a saved poll. What it answers is handed to `done`, and said. */
function send(poll, url, method, body, done) {
    busy.value = true;
    message.value = '';
    error.value = '';

    const headers = {
        'X-CSRF-TOKEN': props.setup.csrf,
        'X-Requested-With': 'XMLHttpRequest',
        'Accept': 'application/json',
    };
    if (body) {
        headers['Content-Type'] = 'application/json';
    }

    fetch(url.replace('POLL_HASH', poll.hash), { method, headers, body: body ? JSON.stringify(body) : undefined })
        .then((response) => {
            if (! response.ok) {
                return response.json().then((data) => { throw data; });
            }
            return response.json();
        })
        .then((data) => {
            done(data);
            message.value = data.message;
        })
        .catch((err) => {
            error.value = err.error || err.message || words.error;
        })
        .finally(() => {
            busy.value = false;
        });
}

function togglePoll(poll) {
    send(poll, props.setup.urls.toggle, 'POST', null, (data) => {
        poll.is_active = data.is_active;
    });
}

function deletePoll(poll, index) {
    if (! confirm(words.delete_poll)) {
        return;
    }
    send(poll, props.setup.urls.remove, 'DELETE', null, () => {
        props.polls.splice(index, 1);
    });
}

function approveOption(poll, index) {
    send(poll, props.setup.urls.approve, 'POST', { option_index: index }, (data) => {
        poll.options = data.options;
        poll.pending_options = data.pending_options;
    });
}

function rejectOption(poll, index) {
    send(poll, props.setup.urls.reject, 'POST', { option_index: index }, (data) => {
        poll.pending_options = data.pending_options;
    });
}
</script>
