{{-- An event's head: the date line, the name, the short description. A page design may draw its own
     instead (PageDesign::SLOTS, event-head). --}}
        <div class="gk-ev-head">
        @include('event.partials.dateline')
        {{-- Event title --}}
        <h1
          id="gp-event-title"
          @if ($embedEvent) tabindex="-1" data-embed-heading @endif
          class="gk-title {{ mb_strlen($eventName) > 64 ? 'gk-title-s' : (mb_strlen($eventName) > 36 ? 'gk-title-m' : '') }} {{ $role->isRtl() ? 'rtl text-right' : '' }}"
          dir="{{ content_dir_for_language($eventName, $displayLang) }}"
        >
          {!! str_replace(' , ', '<br>', e($eventName)) !!}
          @if ($event->isPasswordProtected())
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="inline-block w-8 h-8 text-gray-400 ms-2 align-[-0.15em]"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
          @endif
        </h1>

        {{-- Short description --}}
        @if ($eventShortDescription)
        <p id="gp-event-short-description" class="gk-subtitle {{ $role->isRtl() ? 'rtl text-right' : '' }}"
          dir="{{ content_dir_for_language($eventShortDescription, $displayLang) }}">
          {{ $eventShortDescription }}
        </p>
        @endif
        </div>
