{{-- The answer to a photo, a video or a comment somebody sent, where its form was: the redirect's
     fragment names it, so the browser brings it into view and gives it the keyboard, and the
     script does both again once the page is drawn. Having said it here, the layout's toast and the
     page's own scrolling (`scroll_to`) stand down.

     v-pre: the gallery prints it inside its Vue mount, and a refusal may name a schedule. --}}
@php
    $fanSaid = session('message') ?: (session('error') ?: $errors->first());
    if ($fanSaid) {
        request()->attributes->set('fanAnswerShown', true);
        request()->attributes->set('pageFlashShown', array_merge(request()->attributes->get('pageFlashShown', []), ['message', 'error']));
    }
@endphp
@if ($fanSaid)
<div id="{{ \App\Services\Events\FanContentLanding::ANSWER }}" tabindex="-1" role="{{ session('message') ? 'status' : 'alert' }}" class="gk-note gk-fan-answer {{ session('message') ? 'gk-note-ok' : 'gk-note-warn' }}">
    <svg class="gk-note-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ session('message') ? 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z' : 'M12 9v3.75m0 3.75h.008M21 12a9 9 0 11-18 0 9 9 0 0118 0z' }}" /></svg>
    <p class="gk-note-body"><span v-pre>{{ $fanSaid }}</span></p>
</div>
@endif
