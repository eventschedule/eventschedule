{{-- /browse for a platform admin: what is hidden from discovery, and the way back. Both parts are
     always drawn, so an Unhide that empties one still lands on it and on its note. --}}
<section id="hidden-events" class="wrap" style="padding-top: 104px">
    <div class="group-top"><h2>Hidden events</h2><p class="lead">Only admins see this. These events are hidden from the homepage, Browse, and search. An event from a hidden schedule is listed under Hidden schedules instead.</p></div>
    @if (($notice['at'] ?? null) === 'hidden-events')
        @include('marketing.partials.browse-discovery-notice', ['anchor' => 'hidden-events'])
    @endif
    @if ($hiddenEvents->isEmpty())
        <p style="margin-top: 24px">No events are hidden.</p>
    @else
        <div class="covers">@foreach ($hidden['tiles'] as $tile)@include('marketing.daylight.poster', ['admin' => true])@endforeach</div>
    @endif
</section>

<section id="hidden-schedules" class="wrap" style="padding-top: 104px">
    <div class="group-top"><h2>Hidden schedules</h2><p class="lead">Only admins see this. Every event from these schedules is hidden from the homepage, Browse, and search, and search does not suggest the schedules. Their own pages are not affected.</p></div>
    @if (($notice['at'] ?? null) === 'hidden-schedules')
        @include('marketing.partials.browse-discovery-notice', ['anchor' => 'hidden-schedules'])
    @endif
    @if ($hiddenSchedules->isEmpty())
        <p style="margin-top: 24px">No schedules are hidden.</p>
    @else
        <div class="plainlist">
            @foreach ($hiddenSchedules as $row)
                @php($url = $row->role->is_deleted ? null : $row->role->getGuestUrl())
                <form method="POST" action="{{ route('marketing.discovery.schedule', \App\Utils\UrlUtils::encodeId($row->role->id)) }}">
                    @csrf
                    <input type="hidden" name="hide" value="0">
                    <input type="hidden" name="anchor" value="hidden-schedules">
                    @if ($url)<a href="{{ $url }}" target="_blank" rel="noopener"><bdi>{{ $row->role->name }}</bdi></a>@else<b><bdi>{{ $row->role->name }}</bdi></b>@endif
                    <span>{{ $row->role->city ? $row->role->city.', ' : '' }}hidden {{ $row->created_at?->format('M j, Y') }}</span>
                    <button class="linkish" type="submit" aria-label="Restore {{ $row->role->name }} to discovery">Unhide</button>
                </form>
            @endforeach
        </div>
    @endif
</section>
