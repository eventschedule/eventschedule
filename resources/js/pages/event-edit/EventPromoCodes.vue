<template>
    <div class="mb-6">
        <div v-for="(promoCode, pcIndex) in promoCodes" :key="pcIndex" class="mt-4 p-4 border border-gray-300 dark:border-gray-700 rounded-lg">
            <input type="hidden" v-bind:name="`promo_codes[${pcIndex}][id]`" :value="promoCode.id">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.promo_code }}</label>
                    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" style="text-transform: uppercase;" type="text" v-bind:name="`promo_codes[${pcIndex}][code]`" v-model="promoCode.code" required="required" maxlength="50">
                </div>
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.discount_type }}</label>
                    <select v-bind:name="`promo_codes[${pcIndex}][type]`" v-model="promoCode.type" class="mt-1 block w-full text-sm border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
                        <option value="percentage">{{ words.percentage }}</option>
                        <option value="fixed">{{ words.fixed_amount }}</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-3">
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.discount_value }}</label>
                    <!-- Left to right: a number field writes its number from the left whatever the
                         page's direction, and in Hebrew the sign at its end sat on it. -->
                    <div class="relative mt-1" dir="ltr">
                        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl block w-full text-sm pe-14 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none" dir="auto" autocomplete="off" type="number" step="0.01" min="0.01" v-bind:max="promoCode.type === 'percentage' ? 100 : undefined" v-bind:name="`promo_codes[${pcIndex}][value]`" v-model="promoCode.value" required="required">
                        <span class="absolute inset-y-0 end-0 flex items-center pe-3 text-gray-400 text-sm">{{ promoCode.type === 'percentage' ? '%' : currencyCode }}</span>
                    </div>
                </div>
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.max_uses }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full text-sm" dir="auto" autocomplete="off" type="number" min="1" v-bind:name="`promo_codes[${pcIndex}][max_uses]`" v-model="promoCode.max_uses" :placeholder="words.unlimited">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-3">
                <div>
                    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.expires_at }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
                    <div class="flex items-center gap-2 mt-1">
                        <input type="text"
                            :class="'datepicker-promo-date flex-1 min-w-[110px] border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm'"
                            :data-pc-index="pcIndex"
                            :value="promoCode.expires_at_date"
                            autocomplete="off" />
                        <div class="relative w-28">
                            <input type="text"
                                class="promo-time-input w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm text-sm"
                                :data-pc-index="pcIndex"
                                v-typed-text="formatPartTime(promoCode.expires_at_time)"
                                @focus="initPromoTimePickerOnFocus($event, pcIndex)"
                                @change="onPromoTimeChange(pcIndex, $event)"
                                autocomplete="off" :placeholder="words.time" />
                            <div class="time-dropdown" :ref="(el) => keep(timeDropdowns, pcIndex, el)"></div>
                        </div>
                    </div>
                    <input type="hidden" v-bind:name="`promo_codes[${pcIndex}][expires_at]`" :value="promoCode.expires_at_date && promoCode.expires_at_time ? promoCode.expires_at_date + ' ' + promoCode.expires_at_time + ':00' : (promoCode.expires_at_date ? promoCode.expires_at_date + ' 23:59:00' : '')" />
                </div>
                <div class="flex items-end pb-1 gap-4">
                    <div class="flex items-center gap-3">
                        <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                            <input type="checkbox" :checked="promoCode.is_active"
                                @change="promoCode.is_active = $event.target.checked"
                                class="sr-only peer">
                            <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                            <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                        </label>
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ words.active }}</span>
                    </div>
                    <input type="hidden" v-bind:name="`promo_codes[${pcIndex}][is_active]`" :value="promoCode.is_active ? 1 : 0">
                    <span v-if="promoCode.times_used > 0" class="text-xs text-gray-500 dark:text-gray-400">
                        {{ words.times_used }}: {{ promoCode.times_used }}
                    </span>
                </div>
            </div>

            <div class="mt-3" v-if="tickets.length > 1 && !invoiceNinjaLink">
                <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100 text-xs">{{ words.applies_to }}</label>
                <div class="mt-1 flex items-center gap-3">
                    <label class="flex items-center gap-1 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
                        <input type="radio" :name="`promo_ticket_mode_${pcIndex}`" value="all" :checked="!promoCode.ticket_ids || promoCode.ticket_ids.length === 0" @change="promoCode.ticket_ids = []" class="text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                        {{ words.all_tickets }}
                    </label>
                    <label class="flex items-center gap-1 text-sm text-gray-700 dark:text-gray-300 cursor-pointer">
                        <input type="radio" :name="`promo_ticket_mode_${pcIndex}`" value="specific" :checked="promoCode.ticket_ids && promoCode.ticket_ids.length > 0" @change="promoCode.ticket_ids = promoCode.ticket_ids && promoCode.ticket_ids.length > 0 ? promoCode.ticket_ids : [ticketRef(tickets[0])]" class="text-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                        {{ words.specific_tickets }}
                    </label>
                </div>
                <div v-if="promoCode.ticket_ids && promoCode.ticket_ids.length > 0" class="mt-2 ms-6 space-y-1">
                    <label v-for="ticket in tickets" :key="ticket.uid" class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 cursor-pointer">
                        <input type="checkbox" :value="ticketRef(ticket)" v-model="promoCode.ticket_ids" class="h-4 w-4 text-[var(--brand-blue)] focus:ring-[var(--brand-blue)] border-gray-300 rounded">
                        <span v-text="ticket.type || words.ticket"></span>
                    </label>
                </div>
                <input type="hidden" v-bind:name="`promo_codes[${pcIndex}][ticket_ids]`" :value="JSON.stringify(promoCode.ticket_ids || [])">
            </div>

            <div class="mt-3 flex items-center gap-1.5">
                <template v-if="promoCode.code && promoLinkBaseUrl">
                    <span class="text-xs text-gray-500 dark:text-gray-400 flex-none">{{ words.promo_share_link }}</span>
                    <div class="flex items-center gap-1 min-w-0 w-fit">
                        <a :href="promoLinkBaseUrl + '?promo=' + promoCode.code.trim().toUpperCase()"
                           target="_blank"
                           class="text-xs text-gray-500 dark:text-gray-400 hover:text-[var(--brand-blue)] truncate flex-shrink"
                           :title="promoLinkBaseUrl + '?promo=' + promoCode.code.trim().toUpperCase()">{{ (promoLinkBaseUrl + '?promo=' + promoCode.code.trim().toUpperCase()).replace(/^https?:\/\//, '') }}</a>
                        <button type="button" @click="copyPromoLink(promoCode)" class="inline-flex items-center justify-center flex-shrink-0 text-gray-400 hover:text-[var(--brand-blue)] transition-colors" :title="promoCode._copied ? words.copied : words.copy_link">
                            <svg v-if="!promoCode._copied" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9.75a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" />
                            </svg>
                            <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 text-green-500">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                            </svg>
                        </button>
                    </div>
                </template>
                <button type="button" @click="removePromoCode(pcIndex)" class="ms-auto text-red-600 hover:text-red-800 dark:text-red-400 text-sm flex-shrink-0">
                    {{ words.remove }}
                </button>
            </div>
        </div>

        <button type="button" @click="addPromoCode"
            v-show="!(invoiceNinjaLink && promoCodes.length >= 1)"
            class="mt-2 text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)]">
            + {{ words.add_promo_code }}
        </button>
    </div>
</template>

<script setup>
// The promo codes of the event form's Tickets tab (event/edit), drawn on the form's own Vue app
// (tools/vite-page-vue.mjs). The codes are the form's: the Tickets row's summary, the presets, the
// unsaved-changes watch and a refused save read them, so they are handed in and edited in place.
// What only the codes use is here: each code's date and time pickers and its share link. The form
// builds the date pickers when the page has loaded and after a preset (initAllPromoDatePickers).
// App\View\Events\TicketExtrasEditor says the words and the address a code's link starts from.
import { nextTick } from 'vue';
import { formatMinutesToTime, formatPartTime, initPartTimePicker, parseTimeToMinutes } from './times.js';
import { forgetDatePicker, initRowDatePicker, rowDateField } from './dates.js';

const EventEditConfig = window.EventEditConfig;

const props = defineProps({
    promoCodes: { type: Array, required: true },
    tickets: { type: Array, required: true },
    // What a fixed discount is in: the event's ticket currency, as it is chosen on the Payment row.
    currencyCode: { type: null, default: '' },
    // An Invoice Ninja payment link takes one code, for every ticket type.
    invoiceNinjaLink: { type: Boolean, required: true },
    setup: { type: Object, required: true },
});

const words = props.setup.words;
const promoLinkBaseUrl = props.setup.linkBaseUrl;

// Each code's list of times, by the code's place: the codes' rows are drawn by their place.
const timeDropdowns = new Map();

function keep(elements, key, el) {
    if (el) {
        elements.set(key, el);
    } else {
        elements.delete(key);
    }
}

// What a code's "Specific tickets" names a type by: its id, or the key of a type not saved yet
// (posted with the type; the save gives the code the new id).
function ticketRef(ticket) {
    return ticket ? (ticket.id || ticket.key) : undefined;
}

function addPromoCode() {
    props.promoCodes.push({
        id: null,
        code: '',
        type: 'percentage',
        value: null,
        max_uses: null,
        times_used: 0,
        expires_at_date: '',
        expires_at_time: '',
        is_active: true,
        ticket_ids: [],
    });
    nextTick(() => {
        nextTick(() => {
            initPromoDatePicker(props.promoCodes.length - 1);
        });
    });
}

function removePromoCode(index) {
    // Destroy flatpickr instances before removing
    document.querySelectorAll('.datepicker-promo-date').forEach(input => {
        forgetDatePicker(input);
    });
    props.promoCodes.splice(index, 1);
    if (props.promoCodes.length > 0) {
        nextTick(() => { initAllPromoDatePickers(); });
    }
}

function copyPromoLink(promoCode) {
    if (!promoCode.code) return;
    if (!promoLinkBaseUrl) {
        alert(EventEditConfig.t.save_event_first);
        return;
    }
    const url = promoLinkBaseUrl + '?promo=' + encodeURIComponent(promoCode.code.trim().toUpperCase());
    navigator.clipboard.writeText(url);
    promoCode._copied = true;
    setTimeout(() => { promoCode._copied = false; }, 2000);
}

function initPromoDatePicker(pcIndex) {
    nextTick(() => {
        var input = rowDateField('.datepicker-promo-date', 'data-pc-index', pcIndex);
        if (!input || input._flatpickr) return;
        initRowDatePicker(input, props.promoCodes[pcIndex].expires_at_date || null, function (dateStr) {
            props.promoCodes[pcIndex].expires_at_date = dateStr;
        });
    });
}

function initAllPromoDatePickers() {
    for (var i = 0; i < props.promoCodes.length; i++) {
        initPromoDatePicker(i);
    }
}

function initPromoTimePickerOnFocus(event, pcIndex) {
    var inputEl = event.target;
    var dropdownEl = timeDropdowns.get(pcIndex);
    if (dropdownEl && !inputEl._timepickerInit) {
        initPartTimePicker(inputEl, dropdownEl);
    }
}

function onPromoTimeChange(pcIndex, event) {
    var minutes = parseTimeToMinutes(event.target.value);
    if (minutes !== null) {
        var h = Math.floor(minutes / 60);
        var m = minutes % 60;
        props.promoCodes[pcIndex].expires_at_time = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        event.target.value = formatMinutesToTime(minutes);
    } else {
        props.promoCodes[pcIndex].expires_at_time = '';
        event.target.value = '';
    }
}

defineExpose({ addPromoCode, initAllPromoDatePickers });
</script>
