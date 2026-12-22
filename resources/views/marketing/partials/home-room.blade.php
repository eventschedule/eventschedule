{{-- A photograph of a full room, perforated into tickets by the script. The share of them that
     Eventbrite's fees come to is torn out of it, and beside the sum stands what each platform costs.
     The two sliders work all of it out again (homepage.js, drawFees()), with the formula the fee
     calculators use (partials/ticket-fee-math). The figures printed here are TicketFees'. --}}
@php
    $hmSeats = \App\View\Marketing\HomePage::SEATS;
    $hmPrice = \App\View\Marketing\HomePage::PRICE;
    $hmBill = $home['bill'];
@endphp
<section class="hm-room" id="fees" data-fee-tickets="{{ $hmSeats }}" data-fee-price="{{ $hmPrice }}">
    <div class="hm-sheet" data-hm-sheet>
        <img src="{{ asset('images/marketing/home/room.webp') }}" alt="A full room, facing the stage" width="1920" height="640" loading="lazy" decoding="async">
        <canvas data-hm-tix aria-hidden="true"></canvas>
    </div>
    <div class="hm-w">
        <div class="hm-two">
            <div>
                <h2><span><span data-hm-sold>{{ $hmSeats }}</span> tickets sold.</span> <span>Eventbrite keeps <span data-hm-kept-by>{{ $hmBill['kept'] }}</span>.</span></h2>
                <p class="hm-sum-up">About <span data-hm-theirs>{{ $hmBill['theirs'] }}</span> of your <span data-hm-gross>{{ $hmBill['gross'] }}</span> goes in fees. Here it&rsquo;s <span data-hm-ours>{{ $hmBill['ours'] }}</span>, card fees and our plan. <b data-hm-more>You keep {{ $hmBill['more'] }} more.</b></p>
                <label for="hm-qty">Tickets <output for="hm-qty" data-hm-sold>{{ $hmSeats }}</output></label>
                <input id="hm-qty" type="range" min="10" max="500" step="10" value="{{ $hmSeats }}" autocomplete="off" data-hm-qty>
                <label for="hm-price">Ticket price <output for="hm-price" data-hm-each>{{ $hmUsd($hmPrice) }}</output></label>
                <input id="hm-price" type="range" min="10" max="100" step="5" value="{{ $hmPrice }}" autocomplete="off" data-hm-price>
                {{-- Said once a slider rests, not at every step of it. --}}
                <p class="hm-vh" role="status" data-hm-tally></p>
            </div>
            <div>
                <table>
                    <thead><tr><th scope="col">What each one costs you</th><th scope="col">Fees</th></tr></thead>
                    <tbody>
                        @foreach ($home['fees'] as $hmKey => $hmFee)
                            <tr @class(['is-ours' => $loop->last]) data-hm-fee="{{ $hmKey }}">
                                <th scope="row">{{ $hmFee['name'] }}<i aria-hidden="true" style="--w: {{ $hmFee['bar'] }}%"></i></th>
                                <td data-fee-total="{{ $hmKey }}">{{ $hmFee['cost'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="hm-fine">Estimates from published US rates, one ticket an order, fees paid by the organizer. Luma on its cheaper plan, billed yearly. <a href="{{ marketing_url('/compare') }}">Compare them all</a></p>
            </div>
        </div>
        <div class="hm-true">
            <p><b>Every seat is a ticket.</b> They buy it on your page, and the QR code goes to their inbox.</p>
            <p><b>Paid straight to you.</b> Into your own Stripe or PayPal account, as each one sells. Our platform fee is {{ plan_price(0) }}.</p>
            <p><b>Scanned at the door,</b> from any phone&rsquo;s browser.</p>
            <p><b>Easy to switch.</b> Pro, the {{ $home['pro'] }} plan, imports your Eventbrite events for you.</p>
        </div>
    </div>
    @include('marketing.partials.ticket-fee-math')
</section>
