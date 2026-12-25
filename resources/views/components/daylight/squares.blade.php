{{-- The squares behind a surface, a few of them lit. `lit` is their places as "x,y" pairs, counted
     from the middle of the surface; `tone` is the blue sheet on a pale ground or the white one. --}}
@props(['lit' => '', 'tone' => 'white', 'in' => false, 'pale' => false])
<div {{ $attributes->class(['sq', 'in' => $in, 'pale' => $pale]) }} aria-hidden="true">
    <img src="{{ url('images/marketing/squares-'.$tone.'.svg') }}" alt="" width="2774" height="1382" loading="lazy">
    @foreach (array_filter(explode(' ', $lit)) as $place)
        <i style="--x: {{ explode(',', $place)[0] }}; --y: {{ explode(',', $place)[1] }}"></i>
    @endforeach
</div>
