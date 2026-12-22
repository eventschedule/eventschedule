{{-- A name as a lit sign: what resources/js/pages/guest-lights.js sets and lights. Expects $signName;
     $signId, $signDir and $signClass where the page has them. Its styles are sign-styles. --}}
@php
    // " , " is a line break in a name the page sets itself; the sign breaks its own lines.
    $signName = str_replace(' , ', ' ', $signName);
    $sign = \App\Services\GuestPages\LightsDesign::sign($signName);
@endphp
<div class="gk-mast {{ $signClass ?? '' }}" data-lights="{{ json_encode(\App\Services\GuestPages\LightsDesign::lights($pageDesign->role)) }}" data-name="{{ $signName }}">
  <canvas class="gk-mast-gl" aria-hidden="true"></canvas>
  <div class="gk-mast-box"><h1 class="gk-sign" @isset($signId) id="{{ $signId }}" @endisset @isset($signDir) dir="{{ $signDir }}" @endisset aria-label="{{ $signName }}" style="--n: {{ $sign['longest'] }}">@foreach ($sign['lines'] as $signLine)<span>{{ $signLine }}</span> @endforeach</h1></div>
</div>
