<template>
<!-- Registration URL (only visible when tickets and RSVP are disabled) -->
<!-- What a switched-off choice holds is still sent, as hidden fields (which the browser does
     not check): a saved link stays saved while tickets are sold here, since the guest page
     falls back on it when the plan cannot sell, and "Not needed" empties them all
     (chooseTickets). -->
<template v-if="ticketChoice !== 'external'">
    <input type="hidden" name="registration_url" :value="event.registration_url || ''">
    <input type="hidden" name="ticket_price" :value="event.ticket_price === null || event.ticket_price === undefined ? '' : event.ticket_price">
    <input type="hidden" name="ticket_price_max" :value="event.ticket_price_max === null || event.ticket_price_max === undefined ? '' : event.ticket_price_max">
    <input type="hidden" name="ticket_price_from" :value="event.ticket_price_from ? 1 : 0">
    <input type="hidden" name="external_sale_state" :value="event.external_sale_state || ''">
    <input type="hidden" name="coupon_code" :value="event.coupon_code || ''">
    <input type="hidden" name="coupon_discount_type" :value="event.coupon_discount_type || 'fixed'">
    <input type="hidden" name="coupon_discount" :value="event.coupon_discount === null || event.coupon_discount === undefined ? '' : event.coupon_discount">
</template>
<input type="hidden" name="rsvp_limit" v-if="ticketChoice !== 'rsvp'" :value="event.rsvp_limit >= 1 ? event.rsvp_limit : ''">
<!-- The fields of a choice that is not the one chosen are switched off, not just hidden: a
     link typed under "Tickets elsewhere" and left there when "Sell tickets" was pressed
     was still checked by the browser (an invalid one refused the save with nothing on
     screen to show why) and still stored. -->
<fieldset class="mb-6 event-fieldset" v-show="ticketChoice === 'external'" :disabled="ticketChoice !== 'external'">
    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="registration_url">{{ words.registration_url }}</label>
    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" id="registration_url" name="registration_url" type="url"
        v-model="event.registration_url">
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.registration_url_help }}</p>
</fieldset>

<!-- External Event Price (only visible when tickets and RSVP are disabled) -->
<fieldset class="mb-6 event-fieldset" v-show="ticketChoice === 'external'" :disabled="ticketChoice !== 'external'">
    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100">{{ words.price }}</label>
    <div class="mt-1 flex flex-col sm:flex-row gap-3">
        <select name="ticket_currency_code" v-model="event.ticket_currency_code" data-searchable :disabled="currencyLocked"
            class="w-full sm:w-28 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
            <template v-for="(currency, index) in currencies" :key="currency.value">
            <option v-if="index == 2" disabled>──────</option>
            <option :value="currency.value">{{ currency.value }}</option>
            </template>
        </select>
        <!-- A range is the price and an optional top ("60 - 80": presale and door, or several
             types on the other site). The browser holds the same two rules as the server
             (ElsewherePrice::check()): a top needs a price, and is not below it. -->
        <div class="flex flex-1 items-center gap-2">
            <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl flex-1 min-w-0" dir="auto" autocomplete="off" type="number" name="ticket_price" step="0.01" min="0"
                v-model="event.ticket_price" :aria-label="words.price"
                v-bind:required="event.ticket_price_max !== '' && event.ticket_price_max !== null && event.ticket_price_max !== undefined">
            <span class="text-gray-500 dark:text-gray-400" aria-hidden="true">&ndash;</span>
            <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl flex-1 min-w-0" dir="auto" autocomplete="off" id="ticket_price_max" type="number" name="ticket_price_max" step="0.01"
                v-model="event.ticket_price_max"
                v-bind:min="event.ticket_price !== '' && event.ticket_price !== null && event.ticket_price !== undefined ? event.ticket_price : 0"
                :placeholder="words.ticket_price_max_placeholder" :aria-label="words.ticket_price_max">
        </div>
    </div>
    <ul v-if="errors.ticket_price_max && errors.ticket_price_max.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.ticket_price_max" :key="i">{{ message }}</li></ul>
    <!-- "Starting price": a lowest price with no known top ("From £60"). Offered only while a price
         above zero is typed and "Up to" is empty: a top already makes it a range, which says
         "From" where room is short, so the server drops the flag beside one (ElsewherePrice::settle()).
         Hidden, it still posts what it holds, and the server decides. -->
    <input type="hidden" name="ticket_price_from" :value="event.ticket_price_from && startingPriceOffered ? 1 : 0">
    <div v-if="startingPriceOffered" class="mt-3">
        <div class="flex items-center gap-3">
            <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                <input id="ticket_price_from" type="checkbox" v-model="event.ticket_price_from" class="sr-only peer">
                <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] peer-focus-visible:ring-2 peer-focus-visible:ring-[var(--brand-blue)] transition-colors"></div>
                <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
            </label>
            <label for="ticket_price_from" class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">{{ words.ticket_price_from }}</label>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14"><bdi>{{ startingPriceHelp }}</bdi></p>
    </div>
    <!-- Locked once the event has taken money (EventFormPage::forOpen()). A disabled select
         posts nothing, so the save keeps the stored currency. -->
    <p v-if="currencyLocked && ! (errors.ticket_currency_code && errors.ticket_currency_code.length)" class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.currency_locked_after_sales }}</p>
    <ul v-if="errors.ticket_currency_code && errors.ticket_currency_code.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.ticket_currency_code" :key="i">{{ message }}</li></ul>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.external_price_help }}</p>
</fieldset>

<!-- Ticket status: what the organizer says of the other site, which the app cannot see
     (ElsewhereSaleState). Not on sale yet offers the "Tell me when tickets go on sale" card, and
     switching to On sale later emails everyone who asked; On sale and Sold out offer no card. A
     radio says what was chosen with `change`, which the form's listener hears. -->
<fieldset class="mb-6 event-fieldset" v-show="ticketChoice === 'external'" :disabled="ticketChoice !== 'external'">
    <div v-if="interest.waiting" class="mb-4 rounded-lg border border-blue-200 bg-blue-50 p-3 dark:border-blue-700 dark:bg-blue-900/20">
        <p class="text-sm font-medium text-blue-800 dark:text-blue-300">{{ interest.waiting }}</p>
    </div>
    <span class="block font-semibold text-sm text-gray-900 dark:text-gray-100" id="external_sale_state_label">{{ words.ticket_status }}</span>
    <div class="mt-1 grid grid-cols-3 sm:inline-grid gap-1 rounded-xl bg-gray-100 dark:bg-gray-800 p-1 event-seg w-full sm:w-auto" role="radiogroup" aria-labelledby="external_sale_state_label">
        <label v-for="choice in statusChoices" :key="choice.value">
            <input type="radio" class="sr-only peer" name="external_sale_state" :value="choice.value" v-model="event.external_sale_state">
            <span class="flex h-full min-h-[44px] items-center justify-center text-center rounded-lg px-3 py-1.5 text-sm font-medium transition-all duration-200 cursor-pointer text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 peer-checked:bg-white dark:peer-checked:bg-gray-900 peer-checked:text-gray-900 dark:peer-checked:text-white peer-checked:shadow-[inset_0_2px_4px_rgba(0,0,0,0.08)] peer-focus-visible:ring-2 peer-focus-visible:ring-[var(--brand-blue)]">{{ choice.label }}</span>
        </label>
    </div>
    <ul v-if="errors.external_sale_state && errors.external_sale_state.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.external_sale_state" :key="i">{{ message }}</li></ul>
    <!-- Help only while Not on sale yet, and by the creator schedule's switch: it is that switch
         the card asks (EventSelling::offersInterestCapture()). -->
    <p v-if="event.external_sale_state === 'not_started' && interest.cardOn" class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ words.ticket_status_not_yet_help }}</p>
    <p v-else-if="event.external_sale_state === 'not_started'" class="mt-2 text-sm text-gray-500 dark:text-gray-400">
        {{ words.ticket_status_card_off_help }}
        <a v-if="interest.settingsUrl" :href="interest.settingsUrl" class="font-medium text-[var(--brand-blue)] hover:underline">{{ words.announce_list_link }}</a>
    </p>
</fieldset>

<fieldset class="mb-6 event-fieldset" v-show="ticketChoice === 'external'" :disabled="ticketChoice !== 'external'">
    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="coupon_code">{{ words.coupon_code }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
    <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" autocomplete="off" id="coupon_code" name="coupon_code" type="text"
        v-model="event.coupon_code" maxlength="255">
    <ul v-if="errors.coupon_code && errors.coupon_code.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.coupon_code" :key="i">{{ message }}</li></ul>
</fieldset>

<!-- What the coupon is worth (only visible when tickets and RSVP are disabled) -->
<fieldset class="mb-6 event-fieldset" v-show="ticketChoice === 'external'" :disabled="ticketChoice !== 'external'">
    <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="coupon_discount">{{ words.discount }} <span class="font-normal text-gray-600 dark:text-gray-400">{{ words.label_optional_suffix }}</span></label>
    <div class="mt-1 flex flex-col sm:flex-row gap-3">
        <select name="coupon_discount_type" v-model="event.coupon_discount_type"
            class="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] rounded-lg shadow-sm">
            <option value="fixed">{{ event.ticket_currency_code }}</option>
            <option value="percentage">%</option>
        </select>
        <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl flex-1" dir="auto" autocomplete="off" id="coupon_discount" type="number" name="coupon_discount" step="0.01" min="0"
            v-model="event.coupon_discount">
    </div>
    <ul v-if="errors.coupon_discount && errors.coupon_discount.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.coupon_discount" :key="i">{{ message }}</li></ul>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.coupon_discount_help }}</p>
</fieldset>
</template>

<script setup>
import { computed } from 'vue';

// What a switched-off choice of the Tickets tab holds, still sent as hidden fields, and the fields
// of "Tickets elsewhere" (a link, a price range or a starting price, the ticket status, a coupon). Moved from event/edit (Tickets step 3
// of stage B). The event's fields and the choice are the form's: the tiles, the presets and the
// summaries read them, so the event is edited in place.
const props = defineProps({
    event: { type: Object, required: true },
    ticketChoice: { type: String, default: null },
    currencies: { type: Array, required: true },
    setup: { type: Object, required: true },
    // The form's MoneyUtils::format() (formatMoney()), so the help line says the price as the
    // event page will.
    formatMoney: { type: Function, required: true },
});

const words = props.setup.words;
const errors = props.setup.errors;
const currencyLocked = props.setup.currencyLocked;
const interest = props.setup.interest;

// On sale is stored as null and chosen as '', which a radio can hold.
if (props.event.external_sale_state === null || props.event.external_sale_state === undefined) {
    props.event.external_sale_state = '';
}
const statusChoices = [
    { value: '', label: words.ticket_status_on_sale },
    { value: 'not_started', label: words.ticket_status_not_yet },
    { value: 'sold_out', label: words.sold_out },
];

const filled = (value) => value !== '' && value !== null && value !== undefined;

// "Starting price" is offered while a price above zero is typed and "Up to" is empty.
const startingPriceOffered = computed(() => filled(props.event.ticket_price) && Number(props.event.ticket_price) > 0
    && ! filled(props.event.ticket_price_max));

// "Shows "From £60" where the price is listed.", in the currency chosen above.
const startingPriceHelp = computed(() => words.ticket_price_from_help.split(':price')
    .join(props.formatMoney(props.event.ticket_price, props.event.ticket_currency_code)));
</script>
