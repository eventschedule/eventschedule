@props(['phone'])
{{-- A buyer's number, linked where a phone can dial it. A number PhoneReader could not read is kept
     as it was typed, so it can be two numbers or a word: shown, and no link. v-pre because it is
     somebody's text and some of these lists sit inside a Vue mount. --}}
@php
    $dial = \App\Services\Messaging\PhoneReader::dialable($phone);
@endphp
@if ($dial)<a href="tel:{{ $dial }}" {{ $attributes }} dir="ltr" v-pre>{{ $phone }}</a>@else<span dir="auto" v-pre>{{ $phone }}</span>@endif
