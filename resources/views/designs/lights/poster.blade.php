{{-- One poster of the Lights design. Expects $poster (LeadCard::facts()), $posterShape, $posterDate, $posterFirst
     and $posterInk (which of the three made posters, for an event with no flyer), and $role. The
     flyer is never cropped: its box has the flyer's own shape (LightsDesign::shape()), or the script gives it one when nobody measured it. --}}
@php
    $posterEvent = $poster['event'];
    $posterImage = $posterEvent->flyer_image_url ? $posterEvent->getImageUrl(960) : null;
    $posterDir = content_dir_for_language($poster['name'], $poster['lang']);
@endphp
<a class="gk-poster" style="--r: {{ $posterShape['ratio'] }}; --t: {{ $posterShape['tall'] }}" href="{{ $poster['url'] }}" data-funnel="list_tap" @unless ($posterShape['known']) data-lights-measure @endunless>
    <span class="gk-poster-pic">
        @if ($posterImage)
        <img src="{{ $posterImage }}" alt="" decoding="async" @if ($posterFirst) fetchpriority="high" @else loading="lazy" @endif>
        @else
        <span class="gk-poster-made is-{{ $posterInk }}" aria-hidden="true">
            <b>{{ $poster['start']->format('j') }}</b>
            <i>{{ $poster['start']->translatedFormat('M') }}</i>
            <strong dir="{{ $posterDir }}">{{ $poster['name'] }}</strong>
        </span>
        @endif
    </span>
    <span class="gk-poster-say">
        <span class="gk-poster-when"><time datetime="{{ $poster['start']->format('Y-m-d\TH:i:sP') }}">{{ $poster['word'] ?? $poster['day'] }}</time></span>
        @if ($poster['time'])<span class="gk-poster-time"><bdi dir="ltr">{{ $poster['time'] }}</bdi></span>@endif
        <span class="gk-poster-name" dir="{{ $posterDir }}">{{ $poster['name'] }}</span>
        @if ($poster['where'])<span class="gk-poster-where">{{ $poster['where'] }}</span>@endif
        @include('partials.guest-ticket-chips', ['chipEvent' => $posterEvent, 'chipDate' => $posterDate, 'chipRole' => $role])
    </span>
</a>
