{{-- The one filter most visitors want, one press away: the schedule's sub-schedules where it has
     them, its categories otherwise. Everything else stays behind Filters, but for the dates and
     the city, which come first as pills that open the filter panel on their own section
     (openFilterSection()): "Any time" and "All cities", or what is chosen, in the on state.
     The names are the owner's text, drawn by Vue from data (v-text), never compiled.

     Included twice by role/partials/calendar: in the header beside the month's name (from a
     tablet up, in the month only) and above the list (a phone, and the list on any screen). Only
     one of the two is ever shown (partials/guest-kit-styles: gk-pills-head, gk-pills-desk-off).
     The dates are the list's (datePillShown), so only the second ever has that pill.

     An embed (?filters=true) has the chips alone: the pills open the filter panel, which is
     fixed to the window, and in a frame fitted to its calendar that is somewhere off screen. --}}
@php $pillsMenus = $guestEmbed ? '' : ' || menuPillsShown'; @endphp
@if ($pillsInHeader)
<div v-if="(quickChips.length > 1{{ $pillsMenus }}) && currentView === 'calendar'" v-cloak class="gk-pills gk-pills-head" role="group" aria-label="{{ $label('filters') }}">
@else
<div v-if="quickChips.length > 1{{ $pillsMenus }}" v-cloak class="gk-pills {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}" :class="{ 'gk-pills-desk-off': currentView === 'calendar' }" role="group" aria-label="{{ $label('filters') }}">
@endif
    @if (! $guestEmbed)
    <button v-if="datePillShown" type="button" class="gk-pill gk-pill-menu" :class="{ 'gk-pill-on': dateFilterOn }" aria-haspopup="dialog"
            :aria-label="(dateLabels.dates_pill || '') + ': ' + datePillText" @click="openFilterSection('when')">
        <svg class="gk-pill-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" /></svg>
        <span v-text="datePillText"></span>
        <svg class="gk-pill-chev" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
    </button>
    <button v-if="cityFilterShown" type="button" class="gk-pill gk-pill-menu" :class="{ 'gk-pill-on': !!selectedCity }" aria-haspopup="dialog"
            :aria-label="(filterChipLabels.city || '') + ': ' + cityPillText" @click="openFilterSection('city')">
        <svg class="gk-pill-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" /></svg>
        <span v-text="cityPillText"></span>
        <svg class="gk-pill-chev" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
    </button>
    @endif
    <template v-if="quickChips.length > 1">
        @if (! $guestEmbed)
        <span v-if="datePillShown || cityFilterShown" class="gk-pill-sep" aria-hidden="true"></span>
        @endif
        <button type="button" class="gk-pill" :class="{ 'gk-pill-on': !quickChipValue }" :aria-pressed="!quickChipValue ? 'true' : 'false'" @click="pickQuickChip('', $event)">{{ $label('show_all') }}</button>
        <button v-for="chip in quickChips" :key="chip.value" type="button" class="gk-pill" :class="{ 'gk-pill-on': quickChipValue === chip.value }"
                :aria-pressed="quickChipValue === chip.value ? 'true' : 'false'" @click="pickQuickChip(chip.value, $event)">
            <i v-if="chip.color" class="gk-row-dot" :style="{ backgroundColor: chip.color }"></i><span v-text="chip.name"></span>
        </button>
    </template>
</div>
