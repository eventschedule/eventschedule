<template>
    <label for="seating_plan_id" class="sr-only">{{ words.seating_plan }}</label>
    <select id="seating_plan_id" name="seating_plan_id" v-model="event.seating_plan_id"
        class="block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)] shadow-sm">
        <option value="">{{ words.seating_no_plan }}</option>
        <option v-for="option in seatingPlanOptions" :key="option.id" :value="String(option.id)">{{ option.name }}</option>
    </select>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ words.seating_plan_help }}</p>

    <!-- The room, once one is chosen. Decorative - the seat count
         beside it says the same thing in words. -->
    <div v-if="selectedSeatingPlan && selectedSeatingPlan.thumb" class="mt-3 flex items-center gap-4">
        <svg :viewBox="selectedSeatingPlan.thumb.viewBox" class="h-20 w-40 shrink-0"
             aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid meet">
            <circle v-for="(dot, i) in selectedSeatingPlan.thumb.dots" :key="i"
                :cx="dot.x" :cy="dot.y" r="6" :fill="dot.c" opacity="0.75" />
        </svg>
        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ selectedSeatingPlan.seats }} {{ words.seating_seats }}
        </p>
    </div>

    <!-- A section whose band no ticket prices is unsellable, and the
         only place that ever surfaced was a box-office refusal at
         the counter. Say it while the prices are being set. -->
    <div v-if="unmappedSeatingBands.length"
         class="mt-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-lg p-3 flex items-start gap-2">
        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0" fill="none" viewBox="0 0 24 24"
             stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round"
                  d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
        </svg>
        <p class="text-sm text-amber-800 dark:text-amber-200">
            {{ unmappedBandWarning }}
        </p>
    </div>
    <template v-if="setup.links">
        <div v-if="event.seating_plan_id" class="mt-3 flex flex-wrap gap-3">
            <a :href="setup.links.boxOffice" class="ap-btn ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none">
                {{ words.seating_box_office }}
            </a>
            <a :href="setup.links.design" class="ap-btn ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-xl font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none">
                {{ words.seating_modify_this_date }}
            </a>
        </div>
    </template>
</template>

<script setup>
// The Tickets tab's Seating row: which of the venue's seating plans the event sells from, the room
// it draws and the bands no ticket type prices yet, with the box office once the event is saved on a
// plan. Moved from event/edit and the form's script (Tickets step 4 of stage B). The plan is the
// event's field, edited in place, and the plans, the chosen one and its unpriced bands are the
// form's: the row's summary, the ticket types' band selects and the presets read them. Which plans
// the venue has is the server's (App\View\Events\TicketSeatingEditor).
import { computed } from 'vue';

const props = defineProps({
    event: { type: Object, required: true },
    seatingPlanOptions: { type: Array, required: true },
    selectedSeatingPlan: { type: Object, default: null },
    unmappedSeatingBands: { type: Array, required: true },
    setup: { type: Object, required: true },
});

const words = props.setup.words;

const unmappedBandWarning = computed(() => {
        const plan = props.selectedSeatingPlan;
        const bands = props.unmappedSeatingBands;
        const seats = bands.reduce((n, b) => n + ((plan && plan.bandCounts && plan.bandCounts[b]) || 0), 0);

        return words.seating_bands_unmapped
          .replace(':bands', bands.join(', '))
          .replace(':count', String(seats));
});
</script>
