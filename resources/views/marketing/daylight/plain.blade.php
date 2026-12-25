{{-- Events with no picture, as lines of words. --}}
@if ($lines->isNotEmpty())
<div class="plainlist">@foreach ($lines as $tile)<a href="{{ $tile['url'] }}" target="_blank" rel="noopener" data-poster><b><bdi>{{ $tile['name'] }}</bdi></b><span>{{ implode(', ', array_filter([$tile['when'], $tile['time'], $tile['schedule'], $tile['place']])) }}</span></a>@endforeach</div>
@endif
