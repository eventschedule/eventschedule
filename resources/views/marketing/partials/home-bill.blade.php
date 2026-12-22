{{-- One of the three example flyers, with the visitor's name set on it. Expects $hmN and $hmEvent. --}}
<span class="hm-bill hm-b{{ $hmN }}">
    @if ($hmN === 1)
        <img data-hm-img src="{{ $hmEvent['img'] }}" alt="" width="600" height="800" loading="lazy" decoding="async"><span class="hm-sh"></span>
        <span class="hm-dt" data-hm-date>{{ $hmEvent['date'] }}</span><span class="hm-dt" data-hm-hour>{{ $hmEvent['time'] }}</span>
    @elseif ($hmN === 2)
        <span class="hm-ph"><img data-hm-img src="{{ $hmEvent['img'] }}" alt="" width="600" height="800" loading="lazy" decoding="async"></span>
        <span class="hm-dt"><span data-hm-date>{{ $hmEvent['date'] }}</span>, <span data-hm-hour>{{ $hmEvent['time'] }}</span></span>
    @else
        <span class="hm-ph"><img data-hm-img src="{{ $hmEvent['img'] }}" alt="" width="600" height="800" loading="lazy" decoding="async"></span><span class="hm-sh"></span>
        <span class="hm-num" data-hm-num>{{ $hmEvent['num'] }}</span>
        <span class="hm-dt"><span data-hm-dow>{{ $hmEvent['dow'] }}</span><br><span data-hm-mon>{{ $hmEvent['mon'] }}</span></span>
        <span class="hm-hr" data-hm-hour>{{ $hmEvent['time'] }}</span>
    @endif
    <span class="hm-hold"><span class="hm-nm" data-hm-nm><b>Your name</b></span></span>
    <span class="hm-ev" data-hm-title>{{ $hmEvent['name'] }}</span>
</span>
