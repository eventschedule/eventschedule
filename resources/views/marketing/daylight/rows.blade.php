@use('App\View\Marketing\PosterRows')
{{-- Posters of any shape in rows that end flush (App\View\Marketing\PosterRows). On a phone they are one grid. --}}
@if ($posters->isNotEmpty() || $free)
<div class="jrows">
@foreach (PosterRows::of($posters->values()->all(), $free) as $row)
<div class="jrow">@foreach ($row['posters'] as $tile)@include('marketing.daylight.poster', ['share' => $tile['ratio'] / $row['sum'], 'admin' => $browseAdmin, 'eager' => $eager && $loop->parent->first])@endforeach
@if ($row['free'])<a class="ev yours" href="#claim" style="flex: {{ $row['free'] }} 1 0"><span class="pic" style="aspect-ratio: {{ $row['free'] }}"><x-daylight.squares in lit="1,0 -2,1" /><strong data-claim-name="Your event here">Your event here</strong><em>This space is free.<br>Put yours up</em></span></a>@endif
@if ($row['pad'])<i class="pad" aria-hidden="true" style="flex: {{ $row['pad'] }} 1 0"></i>@endif
</div>
@endforeach
</div>
@endif
