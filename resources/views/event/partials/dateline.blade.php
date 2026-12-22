{{-- When the event is, in one line over its name: the page's head and a page
     design's own (PageDesign::SLOTS, event-head) both print it. --}}
@php
  $headDt = $event->getStartDateTime($date, true, $event->scheduleTimezone());
  $headHasTime = strlen((string) $event->starts_at) > 10;
  $headYear = $headDt->year !== \Carbon\Carbon::now($event->scheduleTimezone())->year;
@endphp
        <p class="gk-dateline" data-event-dateline>
          <span>{{ $headDt->translatedFormat('l') }}</span><span class="gk-dateline-dot" aria-hidden="true">·</span><span>{{ \App\Utils\DateUtils::short($headDt, $headYear ? 'yMMMd' : 'MMMd', $headYear ? 'M j, Y' : 'M j') }}</span>@if ($headHasTime)<span class="gk-dateline-dot" aria-hidden="true">·</span><bdi dir="ltr">{{ $headDt->format(get_use_24_hour_time($role) ? 'H:i' : 'g:i A') }}</bdi>@endif
        </p>
