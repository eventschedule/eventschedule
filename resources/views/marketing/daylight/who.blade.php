{{-- A group's uses in one sentence, each linked to the page written for it (once, where several share one). --}}
<p class="who">@foreach ($uses as $name => $use)@if (count(array_unique(array_column($uses, 'url'))) > 1)<a href="{{ $use['url'] }}">{{ $name }}</a>@else{{ $name }}@endif{{ $loop->last ? '.' : ', ' }}@endforeach</p>
