@props(['status'])

{{-- What became of an order, as the kit's status mark (a dot and a word): paid is green, unpaid
     is amber (and so is an amount that does not match: the owner has to answer it), cancelled is red, and anything else (refunded, expired) is quiet. Five pages drew
     this pill five ways, each with its own icon. --}}
@php
    $tone = ['paid' => 'is-on', 'unpaid' => 'is-warn', 'cancelled' => 'is-bad', 'amount_mismatch' => 'is-warn'][$status] ?? '';
@endphp
<span {{ $attributes->merge(['class' => trim('event-status '.$tone)]) }}>{{ \Illuminate\Support\Str::ucfirst(__('messages.'.$status)) }}</span>
