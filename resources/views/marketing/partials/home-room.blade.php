{{-- A photograph of a full room, perforated into 150 tickets by the script. As many as a platform's
     fees come to tear out of it, once when it is first seen and again for each platform pressed. The
     figures are TicketFees' (App\View\Marketing\HomePage::fees()). It scrolls like the rest of the
     page: nothing is pinned, and nothing waits for the scroll. --}}
@php
    $hmSeats = \App\View\Marketing\HomePage::SEATS;
    $hmPrice = \App\View\Marketing\HomePage::PRICE;
    $hmBill = $home['fees']['eventbrite'];
@endphp
<section class="hm-room hm-night" id="fees" data-fee-tickets="{{ $hmSeats }}" data-fee-price="{{ $hmPrice }}">
    <div class="hm-stage" data-hm-stage data-hm-lit>
        <div class="hm-pin" data-hm-pin>
            <canvas class="hm-gl" aria-hidden="true"></canvas>
            <div class="hm-box" aria-hidden="true"><div class="hm-sign"><span>Your name</span></div></div>
            <div class="hm-sheet" data-hm-sheet><img src="{{ asset('images/marketing/home/room.webp') }}" alt="A full room, facing the stage" width="1920" height="640" loading="lazy" decoding="async"></div>
            <canvas class="hm-tix" data-hm-tix aria-hidden="true"></canvas>
            <div class="hm-tale">
                <div>
                    <h2 data-hm-fee-title>{{ $hmBill['title'] }}</h2>
                    <p data-hm-fee-text>{{ $hmBill['text'] }}</p>
                    <div class="hm-who" role="group" aria-label="Compare the fees on {{ $hmSeats }} tickets at {{ $hmUsd($hmPrice) }}">
                        @foreach ($home['fees'] as $hmKey => $hmFee)
                            <button type="button" data-hm-fee="{{ $hmKey }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $hmFee['name'] }} <span class="hm-vh" data-fee-total="{{ $hmKey }}">{{ $hmFee['cost'] }}</span></button>
                        @endforeach
                    </div>
                </div>
                <div class="hm-take">
                    <div class="hm-heap" data-hm-heap aria-hidden="true"></div>
                    <p><b data-hm-big>{{ $hmBill['cost'] }}</b><span data-hm-unit>the price of {{ $hmBill['seats'] }} tickets</span><span class="hm-ours" data-hm-ours>{{ $hmBill['ours'] }}</span></p>
                </div>
            </div>
        </div>
    </div>
    <div class="hm-true hm-sold">
        <p><b>Every light is a ticket.</b> They buy it on your page, and the QR code goes to their inbox.</p>
        <p><b>Paid straight to you.</b> Into your own Stripe or PayPal account, as each one sells. Our platform fee is {{ plan_price(0) }}.</p>
        <p><b>Scanned at the door,</b> from any phone&rsquo;s browser.</p>
    </div>
    <p class="hm-fine">Estimates from published US rates, one ticket an order, fees paid by the organizer. Luma on its cheaper plan. <a href="{{ marketing_url('/compare') }}">Compare them all</a></p>
    <div class="hm-switch">
        <h2>How hard is it to switch?</h2>
        <p><b>Pro, the {{ $home['pro'] }} plan, imports your Eventbrite events for you.</b> Dates you keep in {{ $hmCalendars }} come in by themselves, on every plan.</p>
    </div>
</section>
