{{-- An event's head: when, the name as a lit sign across both columns, the short description. The
     ids are the page's published ones (an owner's CSS and the guide name them). --}}
<div class="gk-ev-lit">
  @include('event.partials.dateline')
  @include('designs.lights.sign', ['signName' => $eventName, 'signId' => 'gp-event-title', 'signDir' => content_dir_for_language($eventName, $displayLang)])
  @if ($eventShortDescription)
  <p id="gp-event-short-description" class="gk-subtitle" dir="{{ content_dir_for_language($eventShortDescription, $displayLang) }}">{{ $eventShortDescription }}</p>
  @endif
</div>
