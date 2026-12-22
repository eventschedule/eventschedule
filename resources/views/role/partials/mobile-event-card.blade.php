{{-- Shared mobile event card content - used in both calendar and list views.

     The title and the image are real links to the event (getEventUrl()), so a crawler without
     JavaScript and a visitor who middle-clicks both reach it; onEventLinkClick() keeps the direct
     registration behaviour and leaves modified clicks to the browser. The whole-card click the
     including templates put on the wrapper still works for the rest of the card - it ignores
     clicks inside a link. The image's link is a duplicate of the title's, so it is kept out of
     the tab order and the accessibility tree.

     data-reveal-body / -title / -media are the hooks resources/css/list-reveal.css animates when
     the schedule has an event animation; they do nothing otherwise. Each direct child of the
     body is a row the animation cascades in, so keep one detail per child. --}}
<div data-reveal-body class="flex-1 py-3 px-4 flex flex-col min-w-0">
    <div data-reveal-title class="flex items-start gap-1.5">
        <span v-if="getEventDotColor(event)" class="inline-block w-2.5 h-2.5 rounded-full flex-shrink-0 mt-1" :style="{ backgroundColor: getEventDotColor(event) }"></span>
        <h3 class="font-semibold text-gray-900 dark:text-gray-100 text-base leading-snug line-clamp-2" :dir="event.dir || 'auto'">
            <svg v-if="event.is_password_protected" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="inline-block w-4 h-4 text-gray-400 me-2 align-[-0.2em]"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
            <a :href="getEventUrl(event)" :target="eventLinkTarget()" @click="onEventLinkClick(event, $event)" v-text="event.name"></a>
            <span v-if="event.is_internal" class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200 ms-1.5">{{ __('messages.internal') }}</span><span v-else-if="event.is_draft" class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200 ms-1.5">{{ __('messages.draft') }}</span>
        </h3>
    </div>
    <p v-if="event.short_description && !event.is_password_protected" class="text-sm text-gray-500 dark:text-gray-400 mt-1 line-clamp-2" :dir="event.description_dir || event.dir || 'auto'" v-text="event.short_description"></p>
    <a v-if="event.venue_name && event.venue_guest_url && !event.is_password_protected" :href="withLang(event.venue_guest_url)" class="w-fit mt-1.5 flex items-center text-sm text-gray-500 dark:text-gray-400 hover:opacity-80 transition-opacity">
        <svg class="h-4 w-4 text-gray-400 flex-shrink-0 me-2" viewBox="0 0 24 24" fill="currentColor">
            <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C7.58172 2 4 6.00258 4 10.5C4 14.9622 6.55332 19.8124 10.5371 21.6744C11.4657 22.1085 12.5343 22.1085 13.4629 21.6744C17.4467 19.8124 20 14.9622 20 10.5C20 6.00258 16.4183 2 12 2ZM12 12C13.1046 12 14 11.1046 14 10C14 8.89543 13.1046 8 12 8C10.8954 8 10 8.89543 10 10C10 11.1046 10.8954 12 12 12Z" />
        </svg>
        <span class="line-clamp-2 hover:underline" v-text="event.venue_name" :dir="event.venue_dir || 'auto'"></span>
    </a>
    <div v-else-if="event.venue_name && !event.is_password_protected" class="mt-1.5 flex items-center text-sm text-gray-500 dark:text-gray-400">
        <svg class="h-4 w-4 text-gray-400 flex-shrink-0 me-2" viewBox="0 0 24 24" fill="currentColor">
            <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C7.58172 2 4 6.00258 4 10.5C4 14.9622 6.55332 19.8124 10.5371 21.6744C11.4657 22.1085 12.5343 22.1085 13.4629 21.6744C17.4467 19.8124 20 14.9622 20 10.5C20 6.00258 16.4183 2 12 2ZM12 12C13.1046 12 14 11.1046 14 10C14 8.89543 13.1046 8 12 8C10.8954 8 10 8.89543 10 10C10 11.1046 10.8954 12 12 12Z" />
        </svg>
        <span class="line-clamp-2" v-text="event.venue_name" :dir="event.venue_dir || 'auto'"></span>
    </div>
    <div class="mt-1 flex items-center text-sm text-gray-500 dark:text-gray-400">
        <template v-if="event.is_multi_day">
            <svg class="h-4 w-4 text-gray-400 flex-shrink-0 me-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
            </svg>
            <span>
                <span v-text="getEventTime(event)"></span>
                <span v-if="event.duration" class="ms-1" v-text="'(' + formatDuration(event.duration) + ')'"></span>
            </span>
        </template>
        <template v-else>
            <svg class="h-4 w-4 text-gray-400 flex-shrink-0 me-2" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm.75-13a.75.75 0 00-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 000-1.5h-3.25V5z" clip-rule="evenodd" />
            </svg>
            <span v-text="getEventTime(event)"></span>
        </template>
    </div>
    <div v-if="event._multiDayNum > 1" class="mt-0.5 ms-6 text-xs text-gray-400 dark:text-gray-500">
        <span v-text="'↳ ' + event._multiDayNum + ' / ' + event._multiDayTotal"></span>
    </div>
    <div v-if="event.registration_url && event.ticket_price != null && !event.is_password_protected" class="mt-1 flex items-start text-sm text-gray-500 dark:text-gray-400">
        <svg class="h-4 w-4 text-gray-400 flex-shrink-0 me-2 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M5.5 3A2.5 2.5 0 003 5.5v2.879a2.5 2.5 0 00.732 1.767l7.5 7.5a2.5 2.5 0 003.536 0l2.878-2.878a2.5 2.5 0 000-3.536l-7.5-7.5A2.5 2.5 0 008.38 3H5.5zM6 7a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
        </svg>
        <span v-if="event.sold_out_elsewhere">{{ __('messages.sold_out') }}</span>
        <span v-else-if="event.ticket_price == 0 && !event.ticket_price_label">{{ $label('free_entry') }}</span>
        <span v-else>
            <span v-text="event.ticket_price_label || formatPrice(event.ticket_price, event.ticket_currency_code)"></span><span v-if="event.coupon_code"> &bull; {{ __('messages.coupon_code') }}: <bdi v-text="event.coupon_code"></bdi></span><span v-if="event.coupon_discount_label"> &bull; <bdi v-text="event.coupon_discount_label"></bdi></span>
        </span>
    </div>
    <div v-if="event.can_edit" class="mt-auto pt-3">
        <a :href="editUrl(event)"
           class="text-sm {{ ($route ?? '') == 'admin' ? 'font-medium text-[var(--brand-blue)] hover:underline' : 'text-gray-500 dark:text-gray-400 hover:underline hover:text-gray-700 dark:hover:text-gray-200' }}"
           @click.stop>
            {{ __('messages.edit_event') }}
        </a>
    </div>
    @if (($route ?? '') == 'admin')
    {{-- A curator's own calendar: an event it only lists comes off here (App\View\Events\RemoveFromSchedule). --}}
    <form v-if="event.remove_url" method="POST" :action="event.remove_url" class="gk-peek-remove" data-confirm="{{ __('messages.uncurate_confirm') }}" @click.stop>
        @csrf
        @method('DELETE')
        <button type="submit">{{ __('messages.uncurate') }}</button>
    </form>
    @endif
</div>
<div v-if="(event.image_url || event.flyer_url) && !event.is_password_protected" data-reveal-media class="flex-shrink-0 w-40 max-w-[50%] self-stretch">
    {{-- A 160px column: the 480 derivative, or the 960 on a dense screen, never the original. --}}
    <a :href="getEventUrl(event)" :target="eventLinkTarget()" @click="onEventLinkClick(event, $event)" tabindex="-1" aria-hidden="true" class="block w-full h-full">
        <img :src="event.image_thumb_url || event.image_url || event.flyer_url" :srcset="event.image_srcset || null" sizes="160px" loading="lazy" :class="event._isPast ? 'grayscale' : ''" class="w-full h-full object-cover" :alt="event.name">
    </a>
</div>
