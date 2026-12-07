<script setup>
// The App Update pages while an update runs: which step it is on, how much has been downloaded, and
// when it ends, the page again, which says how it went (partials/app-update-outcome). The words of
// each step come from the server with the step. The update replaces the app under the page that is
// watching it, so an answer that does not come, or is an error, is waited out; one that goes on
// saying there is nothing here to watch is not: the page is loaded again, and shows what there is.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    // What AppUpdateService::progressForPage() says, or null.
    status: { type: Object, default: null },
    url: { type: String, required: true },
    words: { type: Object, required: true },
});

const EVERY = 2000;
// This many 403s or 404s in a row: the old version was put back, or the right to update was lost.
const GONE = 5;

const status = ref(props.status);
// The click's own request is out. Without a scheduler the whole update happens inside it.
const sending = ref(false);
const missed = ref(0);
let timer = null;
let gone = 0;
let forms = [];

const running = computed(() => sending.value || !! (status.value && status.value.active));
const label = computed(() => (status.value && status.value.active ? status.value.label : props.words.starting));
const detail = computed(() => {
    if (missed.value >= 5) return props.words.waiting;

    return status.value && status.value.active ? status.value.detail : '';
});
const percent = computed(() => (status.value && status.value.active ? status.value.percent : null));

function again() {
    clearTimeout(timer);
    timer = setTimeout(poll, EVERY);
}

function reload() {
    clearTimeout(timer);
    window.location.reload();
}

function poll() {
    fetch(props.url, { headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then((response) => {
            // Signed out meanwhile: the page itself says so.
            if (response.status === 401) return reload();
            gone = [403, 404].includes(response.status) ? gone + 1 : 0;
            if (gone >= GONE) return reload();
            if (! response.ok) throw new Error('not now');

            return response.json().then((answer) => {
                missed.value = 0;
                status.value = answer.status;
                if (running.value) return again();
                reload();
            });
        })
        .catch(() => {
            missed.value++;
            again();
        });
}

function send(event) {
    // Not confirmed, or sent already (the layout's submit handler).
    if (event.defaultPrevented) return;
    event.preventDefault();

    const form = event.target;
    sending.value = true;
    status.value = null;
    // What the page said before the button was pressed makes way for how it is going.
    [form, ...document.querySelectorAll('[data-app-update-offer]')].forEach((el) => { el.hidden = true; });

    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then((response) => {
            // The password is asked for first (EnsureUserIsAdmin): sent as a page, the form goes there.
            if ([403, 423].includes(response.status)) {
                clearTimeout(timer);

                return HTMLFormElement.prototype.submit.call(form);
            }

            // Whatever else came back (a proxy may have given up long before the update ends), the
            // next answer says whether it is still running.
            sending.value = false;
        })
        .catch(() => { sending.value = false; });

    again();
}

onMounted(() => {
    forms = Array.from(document.querySelectorAll('form[data-app-update]'));
    forms.forEach((form) => form.addEventListener('submit', send));
    if (running.value) again();
});

onBeforeUnmount(() => {
    clearTimeout(timer);
    forms.forEach((form) => form.removeEventListener('submit', send));
});
</script>

<template>
    <div v-if="running" class="rounded-2xl border border-gray-200 dark:border-gray-700 px-4 sm:px-5 py-4">
        <p class="text-base font-semibold text-gray-900 dark:text-gray-100" role="status" v-text="label"></p>
        <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="percent === null ? undefined : percent" :aria-label="label">
            <div class="h-2 rounded-full bg-[var(--brand-button-bg)] transition-all duration-200" :class="{ 'animate-pulse': percent === null }" :style="{ width: (percent === null ? 100 : percent) + '%' }"></div>
        </div>
        <p v-if="detail" class="mt-2 text-sm text-gray-600 dark:text-gray-400" v-text="detail"></p>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400" v-text="words.leave"></p>
    </div>
</template>
