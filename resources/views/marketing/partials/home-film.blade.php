{{-- The film: the silent half-minute cut plays while it is on screen, and pressing it opens the
     three-minute tour. Both are homepage/film.js. The file is asked for only once the visitor has
     come near it, never with motion off or on Save-Data (the still stands), and nothing comes from
     YouTube before the press. Source of the cut: resources/promo/showreel; bump $hmReelV when it is
     rendered again, because the files keep their names. --}}
@php
    $hmReel = asset('videos/event-schedule-showreel');
    $hmReelV = '?v=2026-10-08';
@endphp
<section class="hm-film hm-night" id="film">
    <div class="hm-w">
        <div class="hm-film-hd">
            <h2>See it run.</h2>
            <p>From a poster on the wall to a full room, in half a minute.</p>
        </div>
        <div class="hm-reel" data-hm-reel>
            <img src="{{ $hmReel }}-poster.jpg{{ $hmReelV }}" srcset="{{ $hmReel }}-poster-960.webp{{ $hmReelV }} 960w, {{ $hmReel }}-poster-1440.webp{{ $hmReelV }} 1440w, {{ $hmReel }}-poster-1920.webp{{ $hmReelV }} 1920w" sizes="(min-width: 1440px) 1216px, 85vw" alt="" width="1920" height="1080" loading="lazy" decoding="async">
            <video muted loop playsinline preload="none" width="1920" height="1080" tabindex="-1" aria-hidden="true" data-wide="{{ $hmReel }}.mp4{{ $hmReelV }}" data-small="{{ $hmReel }}-mobile.mp4{{ $hmReelV }}"></video>
            <a href="https://www.youtube.com/watch?v={{ \App\View\Marketing\HomePage::FILM }}" target="_blank" rel="noopener" data-hm-film>
                <span><svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg> Watch the 3-minute tour</span>
            </a>
            <button type="button" data-hm-hold data-hold="Pause the film" data-go="Play the film" aria-label="Pause the film" hidden>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor"><path class="is-hold" d="M6 5h4v14H6zM14 5h4v14h-4z"/><path class="is-go" d="M8 5v14l11-7z"/></svg>
            </button>
        </div>
    </div>
    <dialog class="hm-cinema" data-hm-cinema aria-label="Event Schedule in three minutes">
        <div data-hm-screen></div>
        <form method="dialog"><button type="submit" class="hm-tl">Close</button></form>
    </dialog>
</section>
