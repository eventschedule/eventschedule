<template>
    <p class="event-hint mb-4">{{ words.sales_dates_on_ticket_types }}</p>

    <div v-show="event.tickets_enabled" class="mb-6">
        <div class="flex items-center gap-3">
            <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                <input id="sell_after_start_checkbox" type="checkbox"
                    v-model="event.sell_after_start"
                    class="sr-only peer">
                <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
            </label>
            <label for="sell_after_start_checkbox" class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                {{ words.sell_after_start }}
            </label>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14">{{ words.sell_after_start_help }}</p>
        <input type="hidden" name="sell_after_start" :value="event.sell_after_start ? 1 : 0">
    </div>

    <div v-show="event.tickets_enabled" class="mb-6">
        <div class="flex items-center gap-3">
            <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                <input id="show_unavailable_tickets_checkbox" type="checkbox"
                    v-model="event.show_unavailable_tickets"
                    class="sr-only peer">
                <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
            </label>
            <label for="show_unavailable_tickets_checkbox" class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                {{ words.show_unavailable_tickets }}
            </label>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14">{{ words.show_unavailable_tickets_help }}</p>
        <input type="hidden" name="show_unavailable_tickets" :value="event.show_unavailable_tickets ? 1 : 0">
    </div>

    <div v-if="hasLimitedPaidTickets" v-show="event.tickets_enabled">
        <div class="mb-6">
            <div class="flex items-center gap-3">
                <label class="relative w-11 h-6 cursor-pointer flex-shrink-0">
                    <input id="expire_unpaid_tickets_checkbox" name="expire_unpaid_tickets_checkbox" type="checkbox"
                        v-model="showExpireUnpaid"
                        class="sr-only peer"
                        @change="toggleExpireUnpaid">
                    <div class="w-11 h-6 bg-gray-300 dark:bg-gray-600 rounded-full peer-checked:bg-[var(--brand-button-bg)] transition-colors"></div>
                    <div class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200 peer-checked:ltr:translate-x-5 peer-checked:rtl:-translate-x-5"></div>
                </label>
                <label for="expire_unpaid_tickets_checkbox" class="text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                    {{ words.expire_unpaid_tickets }}
                </label>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1 ms-14">{{ words.expire_unpaid_tickets_help }}</p>
        </div>

        <div class="mb-6" v-if="showExpireUnpaid">
            <label class="block font-semibold text-sm text-gray-900 dark:text-gray-100" for="expire_unpaid_tickets">{{ words.after_number_of_hours }}</label>
            <input class="border-[rgb(var(--ap-border-strong))] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-0 rounded-xl mt-1 block w-full" dir="auto" id="expire_unpaid_tickets" name="expire_unpaid_tickets" type="number"
                v-model="event.expire_unpaid_tickets"
                autocomplete="off">
            <ul v-if="errors.expire_unpaid_tickets && errors.expire_unpaid_tickets.length" class="text-sm text-red-600 dark:text-red-400 space-y-1 mt-2"><li v-for="(message, i) in errors.expire_unpaid_tickets" :key="i">{{ message }}</li></ul>
        </div>
        <div v-else>
            <input type="hidden" name="expire_unpaid_tickets" value="0"/>
        </div>
    </div>
</template>

<script setup>
// The Tickets tab's Sales rules row: how sales run. Moved from event/edit and the form's script
// (Tickets step 2 of stage B). The event's fields and whether unpaid tickets expire are the
// form's (the row's summary and the presets read them).
const props = defineProps({
    event: { type: Object, required: true },
    hasLimitedPaidTickets: { type: Boolean, default: false },
    setup: { type: Object, required: true },
});

const showExpireUnpaid = defineModel('showExpireUnpaid', { type: Boolean });

const words = props.setup.words;
const errors = props.setup.errors;

function toggleExpireUnpaid() {
    if (! props.event.expire_unpaid_tickets) {
      props.event.expire_unpaid_tickets = 24;
    } else {
      props.event.expire_unpaid_tickets = 0;
    }
}
</script>
