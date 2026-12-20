{{-- The way back to the curator's list this page was opened from (GuestHeader::cameFrom(), from
     ?from=), in the language the visitor was reading. Both header styles draw it above the name.
     v-pre: a schedule's name is its owner's text, and a header may stand inside a Vue mount. --}}
@php
    $cameFrom = $event ? null : \App\Services\GuestPages\GuestHeader::cameFrom($role, request()->query('from'));
    $cameFromHref = $cameFrom ? $cameFrom->getGuestUrl() : null;
    $cameFromLang = request()->query('lang');
    if ($cameFromHref && is_string($cameFromLang) && array_key_exists($cameFromLang, config('app.supported_languages'))) {
        // Only where the curator offers that language as a translation (ScheduleUrls).
        $cameFromHref .= (new \App\Services\Schedules\ScheduleUrls($cameFrom))->langQuerySuffix($cameFromLang);
    }
@endphp
@if ($cameFrom)
<a href="{{ $cameFromHref }}" class="gk-came-from{{ isset($cameFromClass) ? ' '.$cameFromClass : '' }}" v-pre>
  <svg class="gk-came-from-arrow" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M17 10a.75.75 0 0 1-.75.75H5.612l4.158 3.96a.75.75 0 1 1-1.04 1.08l-5.5-5.25a.75.75 0 0 1 0-1.08l5.5-5.25a.75.75 0 1 1 1.04 1.08L5.612 9.25H16.25A.75.75 0 0 1 17 10Z" clip-rule="evenodd"/></svg>
  @if ($cameFrom->profile_image_url)<img src="{{ $cameFrom->getProfileImageUrl() }}" alt="" width="28" height="28" loading="lazy" decoding="async">@endif
  {{-- "Back to <name>" in the visitor's language (a curator, 2026-12: the logo and name alone did
       not read as a way back). The sentence is escaped, then the name goes in as its own <bdi>,
       wherever the language puts it (Turkish puts it first). --}}
  @php($cameFromToken = '__came_from_name__')
  <span class="gk-came-from-text">{!! str_replace(e($cameFromToken), '<bdi>'.e($cameFrom->translatedName()).'</bdi>', e(__('messages.back_to_name', ['name' => $cameFromToken]))) !!}</span>
</a>
@endif
