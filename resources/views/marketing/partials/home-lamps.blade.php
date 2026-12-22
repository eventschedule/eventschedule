{{-- The colours of the light, one swatch each. A flyer's own is added by homepage/flyer.js. --}}
<div class="hm-lamps" role="group" aria-label="The color of the light">
    @foreach ($home['looks'] as $hmKey => $hmLook)
        <button type="button" class="hm-lamp" data-hm-look="{{ $hmKey }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-label="{{ $hmLook['label'] }}" title="{{ $hmLook['label'] }}" style="--a: {{ $hmLook['lights'][0] }}; --b: {{ $hmLook['lights'][1] }};"><i></i></button>
    @endforeach
</div>
