{{-- A poster is read: a beam goes down it and each word flies to its field. Reading a poster is free
     (docs/FEATURES.md, AI event parsing). --}}
<section class="hm-poster hm-field" id="showcase">
    <div class="hm-w">
        <div class="hm-read" data-hm-read>
            <div class="hm-flyer" role="img" aria-label="A poster: Open Mic, {{ $home['posterDay'] }}, 7:30 PM, {{ $hmUsd(10) }}">
                <img src="{{ asset('images/marketing/home/mic.webp') }}" alt="" width="600" height="800" loading="lazy" decoding="async"><span class="hm-sh"></span>
                <span class="hm-t"><span data-hm-word>Open<br>Mic</span></span>
                <span class="hm-s"><span data-hm-word>{{ $home['posterDay'] }}</span><span data-hm-word>7:30 PM</span><span data-hm-word>{{ $hmUsd(10) }} on the door</span></span>
                <i></i>
            </div>
            <div class="hm-txt">
                <h2><span>Show it the poster.</span> <span>The typing is done.</span></h2>
                <dl class="hm-got">
                    <div><dt>Event</dt><dd>Open Mic</dd></div>
                    <div><dt>Day</dt><dd>{{ $home['posterDay'] }}</dd></div>
                    <div><dt>Starts</dt><dd>7:30 PM</dd></div>
                    <div><dt>Ticket</dt><dd>{{ $hmUsd(10) }}</dd></div>
                </dl>
                <p class="hm-also">AI reads the flyer, or a screenshot of one. You check it and publish. <b>No poster? Connect {{ $hmCalendars }}</b> and the two stay in step.</p>
                <div class="hm-acts">
                    <label class="hm-btn">Try it with your flyer<input type="file" accept="image/*" class="hm-vh" data-hm-file></label>
                    <button type="button" class="hm-tl" data-hm-again>Read it again</button>
                </div>
                <strong class="hm-trouble" role="alert" data-hm-trouble hidden></strong>
            </div>
        </div>
    </div>
</section>
