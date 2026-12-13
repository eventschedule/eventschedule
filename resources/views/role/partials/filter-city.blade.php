{{-- The City filter, in the filter panel directly above Venue (the laptop's dialog and the phone's
     drawer each include it, $cityId telling their ids apart). Built as the venue select is: the
     cities of the events in view A to Z, each with how many it has, shown where they are in two
     or more cities and always while one is chosen (uniqueCities, cityFilterShown in
     resources/js/pages/schedule-calendar.js). A city is a venue's own text, so every option is
     drawn by Vue from data (v-text), never compiled. --}}
<div v-if="cityFilterShown" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
    <label for="filter-city-{{ $cityId }}" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('messages.city') }}</label>
    <select id="filter-city-{{ $cityId }}" v-model="selectedCity" style="font-family: sans-serif"
            class="w-full py-2.5 px-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm
                   bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
        <option value="" v-text="cityOptionAll"></option>
        <option v-for="city in uniqueCities" :key="city.key" :value="city.key" v-text="cityOptionText(city)"></option>
    </select>
</div>
