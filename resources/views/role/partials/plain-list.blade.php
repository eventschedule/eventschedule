{{-- After #calendar-app, not inside it. The calendar's app mounts once the page is parsed
     (resources/js/pages/schedule-calendar.js, F3), so a list inside the element would be part
     of the template Vue compiles and draws, and its event names would be on the page as text
     next to the filtered list (CustomFieldFilterTest saw them). When the script was inline it
     mounted before the parser reached this block, which was never compiled.

     v-pre stays all the same, the guard if this ever moves back inside: a browser
     with scripting on parses <noscript> as raw text and serializes it back verbatim into
     innerHTML - which is exactly what Vue's runtime compiler is handed. Vue does not treat
     <noscript> as raw text, so every mustache in here is compiled as a template expression, and
     Blade's {{ }} escaping does not help: it escapes HTML entities and leaves "{" and "}" alone.
     Event names, venue names and descriptions are all written by somebody else - on a curator
     they come from the source schedules, and venues are invented by calendar sync - so without
     this an event named "{{ constructor... }}" runs as JavaScript on the schedule's public page.
     CSP unsafe-eval is on by design (Vue template compilation), so it does not block this.

     The list is UpcomingEvents::upcomingForGuest(): the schedule's next 50 public events, each dated by
     the occurrence it next happens on - the same list its title and description read. It used to
     be the whole month's grid plus every recurring series ever created, with a heavy eager load
     per row, on every schedule page for a list only a crawler reads. A schedule with more than
     fifty ahead has the later ones after them, up to 300 (laterForGuest()). --}}
<noscript v-pre>
    @if (! empty($upcoming) && $upcoming->isNotEmpty())
    @php $noscriptLang = isset($role) ? $role->displayLanguageCode() : 'en'; @endphp
    <ul>
        @foreach ($upcoming as $noscriptItem)
        @php
            $noscriptEvent = $noscriptItem['event'];
            $noscriptName = $noscriptEvent->nameInLanguage($noscriptLang, $role ?? null);
            $noscriptShort = $noscriptEvent->shortDescriptionInLanguage($noscriptLang, $role ?? null);
            $noscriptDirLang = $noscriptEvent->creatorRole?->language_code ?: $noscriptLang;
            $noscriptVenue = $noscriptEvent->getVenueDisplayName(true, $noscriptLang);
        @endphp
        {{-- Undated: a series is one page (its canonical), and getGuestUrl() would link it at its
             first date, which may no longer be an occurrence and then only redirects here. --}}
        <li style="margin-bottom: 1rem;">
            <a href="{{ (new \App\Services\Events\EventUrls($noscriptEvent))->getUndatedGuestUrl($role?->subdomain ?? $noscriptEvent->roles->first()?->subdomain) }}{{ isset($role) ? (new \App\Services\Schedules\ScheduleUrls($role))->langQuerySuffix($noscriptLang) : '' }}">
                <strong dir="{{ content_dir_for_language($noscriptName, $noscriptDirLang) }}">{{ $noscriptName }}</strong>
            </a>
            <br>
            {{ $noscriptEvent->localStartsAt(true, $noscriptItem['date']) }}
            @if ($noscriptVenue)
                - <span dir="{{ content_dir_for_language($noscriptVenue, $noscriptEvent->venue?->language_code ?: $noscriptDirLang) }}">{{ $noscriptVenue }}</span>
            @endif
            @if ($noscriptShort)
                <br>
                <span dir="{{ content_dir_for_language($noscriptShort, $noscriptDirLang) }}">{{ Str::limit($noscriptShort, 100) }}</span>
            @endif
        </li>
        @endforeach
        {{-- Every later one in a line of its own: none of them is anywhere else on the page. Not in an
             embed or the page ?graphic=1 draws a picture of, which nobody looks an event up in. --}}
        @if (isset($role) && ! ($embed ?? false) && ! request()->graphic)
        @foreach (app(\App\Queries\Events\UpcomingEvents::class)->laterForGuest($role, $selectedGroup ?? null, $upcoming) as $noscriptItem)
        @php
            $noscriptEvent = $noscriptItem['event'];
            $noscriptName = $noscriptEvent->nameInLanguage($noscriptLang, $role);
            $noscriptDirLang = $noscriptEvent->creatorRole?->language_code ?: $noscriptLang;
            $noscriptVenue = $noscriptEvent->getVenueDisplayName(true, $noscriptLang);
        @endphp
        <li><a href="{{ (new \App\Services\Events\EventUrls($noscriptEvent))->getUndatedGuestUrl($role->subdomain) }}{{ (new \App\Services\Schedules\ScheduleUrls($role))->langQuerySuffix($noscriptLang) }}" dir="{{ content_dir_for_language($noscriptName, $noscriptDirLang) }}">{{ $noscriptName }}</a> {{ $noscriptEvent->localStartsAt(true, $noscriptItem['date']) }}@if ($noscriptVenue) - <span dir="{{ content_dir_for_language($noscriptVenue, $noscriptEvent->venue?->language_code ?: $noscriptDirLang) }}">{{ $noscriptVenue }}</span>@endif</li>
        @endforeach
        @endif
    </ul>
    @endif
</noscript>
