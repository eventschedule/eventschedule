{{-- The list's date filter, in the filter panel (the laptop's dialog and the phone's drawer each
     include it, $whenId telling their ids apart). A row of buttons for the usual asks and a
     calendar for any other, drawn in the panel itself (mountDatePickers() in
     resources/js/pages/schedule-calendar.js): one day pressed is that day, a second ends the
     range, and "All of <month>" under it takes the whole month the calendar shows. Only on a
     guest page's list (dateFilterOffered); the month is laid out by date. The words are the
     app's own, so the buttons are drawn by Vue from data (v-text). The group's id is what the
     Dates pill above the list opens the panel on (focusFilterSection()). --}}
<div v-if="dateFilterOffered" class="flt-wide">
    <p id="filter-when-{{ $whenId }}" class="flt-label">{{ __('messages.filter_when') }}</p>
    <div id="filter-when-group-{{ $whenId }}" class="flex flex-wrap gap-2" role="group" aria-labelledby="filter-when-{{ $whenId }}">
        <button v-for="preset in datePresets" :key="'when-{{ $whenId }}-' + preset.id" type="button"
                @click="setDatePreset(preset.id)"
                :aria-pressed="(datePreset === preset.id) ? 'true' : 'false'"
                :class="datePreset === preset.id
                    ? 'bg-gray-900 text-white border-gray-900 dark:bg-gray-100 dark:text-gray-900 dark:border-gray-100'
                    : 'bg-white text-gray-700 border-gray-300 hover:border-gray-500 dark:bg-gray-700 dark:text-gray-200 dark:border-gray-600 dark:hover:border-gray-400'"
                class="inline-flex items-center min-h-[2.75rem] px-3.5 rounded-full border text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]"
                v-text="preset.label"></button>
    </div>
</div>
{{-- A field of its own beside the others in the dialog's second column, under the buttons in the
     phone's sheet, so opening it does not push the other filters out of view. --}}
<div v-if="dateFilterOffered" v-show="datePreset === 'pick'" class="flt-cal">
    <div class="gk-when-pick" dir="ltr">
        {{-- Out of sight, not out of reach: Flatpickr hears the keys on its input, and the arrows
             move from it into the days. --}}
        <input type="text" data-date-pick class="sr-only" aria-label="{{ __('messages.choose_dates') }}">
    </div>
    <div class="mt-1 flex justify-center">
        <button type="button" @click="pickWholeMonth"
                class="inline-flex items-center min-h-[2.75rem] px-3 rounded-md text-sm font-semibold text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] underline underline-offset-4 decoration-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]"
                v-text="allOfMonthLabel"></button>
    </div>
</div>
