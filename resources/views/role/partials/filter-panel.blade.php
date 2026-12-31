{{-- The filters of a schedule's list and month: $panel is 'd', the dialog from a tablet up (two
     columns, so a busy schedule's filters fit a laptop without scrolling), or 'm', the phone's
     sheet (one column). The title with the count of what is left and the row with Done stay in
     view; only the fields between them scroll. Its look is partials/filter-panel-styles, printed
     once by each layout, and its opening, focus and closing are in
     resources/js/pages/schedule-calendar.js (onFilterPanelToggle(), keepFocusInFilters()).

     $label() takes the braces out of an owner's own words, so they are safe in a Vue template.
     Teleported to the body, or a stage with a filter of its own would hold a fixed box. --}}
@php($open = $panel === 'd' ? 'showDesktopFiltersModal' : 'showFiltersDrawer')
<Teleport to="body">
<div v-cloak v-if="{{ $open }}" class="flt flt-{{ $panel }}">
    <div @click="{{ $open }} = false" class="flt-shade"></div>

    <div ref="{{ $panel === 'd' ? 'desktopFilterPanel' : 'mobileFilterPanel' }}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="filters-title-{{ $panel }}"
         @keydown.tab="keepFocusInFilters($event)"
         :class="{ 'is-few': filterPanelFew }"
         class="flt-panel {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
        <div class="flt-head">
            <div class="flt-head-text">
                <h3 id="filters-title-{{ $panel }}" class="flt-title">{{ $label('filters') }}</h3>
                <p class="flt-count" aria-live="polite" v-text="filteredCountLabel"></p>
            </div>
            <button type="button" @click="{{ $open }} = false" class="flt-x" aria-label="{{ __('messages.close') }}">
                <svg fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
            </button>
        </div>

        <div class="flt-body">
            {{-- Search. Matches the name, description, venue, category, talent, agenda parts and
                 public custom field values of the events the filters look at. --}}
            <div class="flt-wide">
                <div class="flt-search">
                    <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                    {{-- dir only once there is text: an empty dir="auto" box lays the placeholder out
                         left-to-right under a right-aligned icon on a Hebrew schedule. --}}
                    <input type="search" id="filter-search-{{ $panel }}" v-model="searchInput" ref="{{ $panel === 'd' ? 'desktopFilterSearch' : 'mobileFilterSearch' }}"
                           :dir="searchInput ? 'auto' : null"
                           enterkeyhint="search" autocomplete="off"
                           aria-label="{{ $label('search_events') }}"
                           placeholder="{{ $label('search_events') }}"
                           @keydown.enter.prevent="onSearchEnter($event)"
                           @keydown.escape.stop.prevent="onSearchEscape"
                           class="flt-field">
                </div>
                <p v-if="filterScopeIsMonth" class="flt-note"><span v-pre>{{ $label('search_scope_month') }}</span></p>
            </div>

            @if ($guestRows)
            @include('role/partials/filter-when', ['whenId' => $panel])
            @endif

            {{-- Sub-schedule --}}
            @if(isset($role) && $role->groups && $role->groups->count() > 1)
            <div>
                <label for="filter-group-{{ $panel }}" class="flt-label">{{ $label('schedule') }}</label>
                <select id="filter-group-{{ $panel }}" v-model="selectedGroup" class="flt-field">
                    <option value="">{{ $label('show_all') }}</option>
                    <option v-for="group in groups" :key="group.slug" :value="group.slug">
                        @{{ group.name }} (@{{ eventCountByGroup[group.slug] || 0 }})
                    </option>
                </select>
            </div>
            @endif

            {{-- Category --}}
            <div v-if="availableCategories.length > 1">
                <label for="filter-category-{{ $panel }}" class="flt-label">{{ $label('category') }}</label>
                <div class="flt-dotted" :class="{ 'has-dot': selectedCategoryColor }">
                    <span v-if="selectedCategoryColor" class="flt-dot" :style="{ backgroundColor: selectedCategoryColor }"></span>
                    <select id="filter-category-{{ $panel }}" v-model="selectedCategory" class="flt-field">
                        <option value="">{{ $label('show_all') }}</option>
                        <option v-for="category in availableCategories" :key="category.id" :value="category.id">
                            @{{ category.name }} (@{{ eventCountByCategory[category.id] || 0 }})
                        </option>
                    </select>
                </div>
            </div>

            @include('role/partials/filter-city', ['cityId' => $panel])

            {{-- Venue --}}
            <div v-if="uniqueVenues.length > 1">
                <label for="filter-venue-{{ $panel }}" class="flt-label">{{ $label('venue') }}</label>
                <select id="filter-venue-{{ $panel }}" v-model="selectedVenue" class="flt-field">
                    <option value="">{{ $label('show_all') }}</option>
                    <option v-for="venue in uniqueVenues" :key="venue.subdomain" :value="venue.subdomain">
                        @{{ venue.name }} (@{{ eventCountByVenue[venue.subdomain] || 0 }})
                    </option>
                </select>
            </div>

            {{-- Custom fields ("Show as filter"). Shown while there is a choice to make, and always
                 while one is selected, so a filter that arrived in a shared link can be seen and
                 cleared even when it matches nothing in view. --}}
            <template v-for="field in filterCustomFields" :key="field.key">
                <div v-if="(availableCustomFieldOptions[field.key] || []).length > 1 || selectedCustomFields[field.key]">
                    <label :for="'filter-cf-{{ $panel }}-' + field.key" class="flt-label">@{{ field.name }}</label>
                    <select :id="'filter-cf-{{ $panel }}-' + field.key" v-model="selectedCustomFields[field.key]" class="flt-field">
                        <option value="">{{ $label('show_all') }}</option>
                        <option v-for="opt in availableCustomFieldOptions[field.key]" :key="opt.key" :value="opt.key">
                            @{{ opt.label }} (@{{ (eventCountByCustomField[field.key] || {})[opt.key] || 0 }})
                        </option>
                    </select>
                </div>
            </template>

            {{-- Free entry and Online: the whole row is the switch, its words its name. --}}
            <button v-if="hasFreeEvents" type="button" role="switch" :aria-checked="showFreeOnly.toString()" @click="showFreeOnly = !showFreeOnly" class="flt-switch">
                <span>{{ $label('free_entry') }}</span><span class="flt-track" aria-hidden="true"></span>
            </button>
            <button v-if="hasOnlineEvents" type="button" role="switch" :aria-checked="showOnlineOnly.toString()" @click="showOnlineOnly = !showOnlineOnly" class="flt-switch">
                <span>{{ $label('online') }}</span><span class="flt-track" aria-hidden="true"></span>
            </button>
        </div>

        {{-- Copy link hands out the filtered view (category and custom fields, the params a visitor
             could not otherwise type); Done, the forward action, stays last. --}}
        <div class="flt-foot">
            <button v-if="activeFilterCount > 0" type="button" @click="clearFiltersInPanel($event)" class="flt-clear">{{ $label('clear_filters') }}</button>
            @if (! (isset($embed) && $embed))
            <button v-if="hasShareableFilter && (route === 'admin' || route === 'guest')" type="button" @click="copyFilterLink" class="flt-copy">
                <svg v-if="linkCopied" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                <svg v-else fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" />
                </svg>
                <span class="flt-copy-text" aria-live="polite"><span v-if="linkCopied">{{ __('messages.copied') }}</span><span v-else>{{ __('messages.copy_link') }}</span></span>
            </button>
            @endif
            <x-brand-button @click="{{ $open }} = false" class="flt-done">
                {{ $label('done') }}
            </x-brand-button>
        </div>
    </div>
</div>
</Teleport>
