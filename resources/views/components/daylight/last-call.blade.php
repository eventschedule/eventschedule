{{-- The card every page ends on: the poster that takes the name typed beside it. --}}
@props(['title', 'id' => 'claim-last', 'button' => 'Start for free', 'top' => '88px'])
<section class="wrap" id="claim" style="padding-top: {{ $top }}">
    <div class="last">
        <x-daylight.squares lit="-7,1 7,3 -2,0" />
        <x-daylight.poster-mine />
        <div>
            <h2>{!! $title !!}</h2>
            <x-daylight.claim-field :id="$id" :button="$button">{{ $slot }}</x-daylight.claim-field>
        </div>
    </div>
</section>
