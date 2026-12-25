{{-- One ticket drawn to scale: what you keep, the hatched part card processing takes and, on another
     platform ($side "their"), the piece it tears off. $card and $take are shares of the price. --}}
@php
    // A barcode for the look of it: where each bar stands and how wide it is.
    $bars = [[0, 2.5], [5.5, 2.5], [10, 1.5], [13, 1.5], [16.5, 4], [22.5, 4], [28, 2.5], [33.5, 4], [40.5, 1.5], [45, 2.5], [49, 2.5], [54.5, 2.5], [58.5, 1.5], [61.5, 1.5], [64.5, 1.5], [69, 4]];
    $rival = isset($take);
@endphp
<div @class(['lamp', 'ours' => ! $rival])><div class="tix">
    <div class="tix-keep">
        <div class="tix-code" aria-hidden="true"><svg width="74" height="76" viewBox="0 0 74 76" fill="#0b1020">@foreach ($bars as [$x, $width])<rect x="{{ $x }}" y="0" width="{{ $width }}" height="76"></rect>@endforeach</svg><span>No. <span data-t="no">{{ str_pad((string) $no, 4, '0', STR_PAD_LEFT) }}</span></span></div>
        <div class="price-of" style="padding-left: 34px"><small>Admit one</small><strong class="num" style="font-size: clamp(26px, 2.9vw, 42px); margin-top: 6px" data-t="face">{{ $face }}</strong></div>
        <div style="margin-left: auto; padding-right: 34px; text-align: right"><small>You keep</small><strong class="num" @unless ($rival) style="color: #0a7550" @endunless data-t="{{ $side }}Keep">{{ $keep }}</strong></div>
    </div>
    <div @class(['tix-card', 'end' => ! $rival]) data-share="{{ $side }}Card" style="flex: 0 0 {{ round($card, 2) }}%"></div>
    @if ($rival)
        <div class="tix-fee num" data-share="theirTake" style="flex: 0 0 {{ round($take, 2) }}%"><span data-t="theirTake" data-fee @if ($take <= 7) hidden @endif>{{ $fee }}</span></div>
    @endif
</div></div>
