{{-- What it costs, then six questions. Plans as in docs/FEATURES.md; our prices through plan_price()
     (App\View\Marketing\HomePage), which also writes the answers the FAQ markup repeats. --}}
<section class="hm-cost hm-night" id="pricing">
    <div class="hm-w">
        <h2 class="hm-vh">What it costs</h2>
        <div class="hm-sum">
            <div class="hm-free">
                <b class="hm-lum">{{ plan_price(0) }}</b>
                <h3>for the calendar, for good.</h3>
                <p>As many events as you like, free sign-ups, QR tickets and the door scanner, calendar sync, your followers and their email, an embed for your own site, and one kind of booking.</p>
                <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep><span data-hm-verb>Start free</span> {!! $hmArrow !!}</a>
            </div>
            <div class="hm-more">
                <div>
                    <b class="hm-lum">{{ $home['pro'] }}</b>
                    <div>
                        <h3>a month, once your tickets have a price.</h3>
                        <p>The Pro plan. No platform fee on any of them. Promo codes, paid bookings and the Eventbrite import come with it.</p>
                    </div>
                </div>
                <div>
                    <b class="hm-lum">{{ $home['enterprise'] }}</b>
                    <div>
                        <h3>a month, for the big room.</h3>
                        <p>The Enterprise plan. Reserved seating, your own domain, a login for each of your team, and AI flyers.</p>
                    </div>
                </div>
                <p><a class="hm-tl" href="{{ marketing_url('/pricing') }}">See everything in each plan</a></p>
            </div>
        </div>
        <div class="hm-faq" id="questions">
            @foreach (array_chunk($home['faqs'], 3) as $hmColumn)
                <div>
                    @foreach ($hmColumn as $hmFaq)
                        <details @if ($loop->parent->first && $loop->first) open @endif>
                            <summary>{{ $hmFaq['q'] }}</summary>
                            <p>{{ $hmFaq['a'] }}</p>
                        </details>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</section>
