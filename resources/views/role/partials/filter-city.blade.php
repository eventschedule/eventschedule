{{-- The City filter, in the filter panel directly above Venue (the laptop's dialog and the phone's
     drawer each include it, $cityId telling their ids apart). Built as the venue select is: the
     cities of the events in view A to Z, each with how many it has, shown where they are in two
     or more cities and always while one is chosen (uniqueCities, cityFilterShown in
     resources/js/pages/schedule-calendar.js). A city is a venue's own text, so every option is
     drawn by Vue from data (v-text), never compiled. --}}
<div v-if="cityFilterShown">
    <label for="filter-city-{{ $cityId }}" class="flt-label">{{ __('messages.city') }}</label>
    <select id="filter-city-{{ $cityId }}" v-model="selectedCity" class="flt-field">
        <option value="" v-text="cityOptionAll"></option>
        <option v-for="city in uniqueCities" :key="city.key" :value="city.key" v-text="cityOptionText(city)"></option>
    </select>
</div>
