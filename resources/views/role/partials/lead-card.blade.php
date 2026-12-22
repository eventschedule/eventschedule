{{-- One of the events the month leads with (role/show-guest, #gp-next-event): the first is the
     large card, picture beside its words; the next two are compact, picture above. Expects
     $leadRow (['event', 'date']) with its event's tickets loaded, $leadCompact, $leadQuery (what the
     page was narrowed by) and $role.

     Its picture has a box of its own shape from the start, so nothing moves when it arrives, and
     it is lazy: in the list view the block is display:none, and a picture that is not lazy is
     fetched all the same. --}}
@php
    $lead = \App\View\Schedules\LeadCard::facts($leadRow, $role, $leadQuery);
    $leadEvent = $lead['event'];
    $leadImage = $leadEvent->flyer_image_url ? $leadEvent->getImageUrl(960) : null;
@endphp
<a class="gk-panel gk-lead {{ $leadCompact ? 'gk-lead-compact' : '' }} {{ $leadImage ? '' : 'gk-lead-bare' }} {{ $role->isRtl() ? 'rtl' : '' }}"
   href="{{ $lead['url'] }}" data-funnel="list_tap">
    @if ($leadImage)
        <img class="gk-lead-img" src="{{ $leadImage }}" alt="" width="960" height="540" loading="lazy" decoding="async">
    @endif
    <span class="gk-lead-body">
        <span class="gk-lead-when">
            @if ($lead['word'])<b>{{ $lead['word'] }}</b>@endif
            <time datetime="{{ $lead['start']->format('Y-m-d\TH:i:sP') }}">{{ $lead['day'] }}</time>
        </span>
        <span class="gk-lead-title" dir="{{ content_dir_for_language($lead['name'], $lead['lang']) }}">{{ $lead['name'] }}</span>
        <span class="gk-lead-where">
            @if ($lead['time'])<bdi dir="ltr">{{ $lead['time'] }}</bdi>@endif
            @if ($lead['where'])<span>{{ $lead['where'] }}</span>@endif
        </span>
        @include('partials.guest-ticket-chips', ['chipEvent' => $leadEvent, 'chipDate' => $leadRow['date'], 'chipRole' => $role])
    </span>
</a>
