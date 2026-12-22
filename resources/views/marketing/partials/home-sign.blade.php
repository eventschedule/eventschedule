{{-- The first screen: a name lit up as a sign, and the box that changes it. The sign itself is hidden
     from a screen reader, which gets the headline, the label and the address instead. The headline
     is HeroExperiment's. --}}
<section class="hm-hero hm-night" id="top" data-hm-lit>
    <canvas class="hm-gl" aria-hidden="true"></canvas>
    <div class="hm-box" aria-hidden="true"><div class="hm-sign"><span>Your</span><span>Name</span></div></div>
    <div class="hm-foh">
        <div class="hm-lead">
            <h1>
                <span data-hero="l1">{{ $hero['default']['line1'] }}</span>
                <span data-hero="l2">{{ $hero['default']['line2'] }}</span>
            </h1>
            <p data-hero="sub">{{ $hero['default']['subtitle'] }}</p>
            @guest
                @if ($hero['running'] && count($hero['variants']) > 1)
                    {{-- The pick of home-hero-picker, over the default printed above, before it is painted. --}}
                    <script {!! nonce_attr() !!}>
                        (function (copy) {
                            if (copy) {
                                document.querySelector('[data-hero="l1"]').textContent = copy.line1;
                                document.querySelector('[data-hero="l2"]').textContent = copy.line2;
                                document.querySelector('[data-hero="sub"]').textContent = copy.subtitle;
                            }
                        })(window.esHeroCopy);
                    </script>
                @endif
            @endguest
        </div>
        {{-- The flyer is the quickest way in: homepage/flyer.js takes it from here. With no script
             there is nothing to read it with, so the box is not shown (home-styles). --}}
        <label class="hm-drop" data-hm-drop>
            <input type="file" accept="image/*" class="hm-vh" data-hm-file>
            <span class="hm-drop-art" aria-hidden="true"><i></i><i></i><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v13M6 11.5l6 6 6-6"/></svg></i></span>
            <span class="hm-drop-say">
                <b><span class="hm-by-mouse">Drop your flyer here</span><span class="hm-by-hand">Add your flyer</span></b>
                <span>See your page in seconds: your event, your colors, your flyer.</span>
                <em>Choose a picture</em>
                <strong role="alert" data-hm-trouble hidden></strong>
            </span>
        </label>
        <div class="hm-claim" data-hm-claim>
            <label for="hm-name">No flyer? Start with your name.</label>
            <div class="hm-nb">
                <input id="hm-name" type="text" data-hm-name maxlength="60" autocomplete="off" autocapitalize="words" spellcheck="false" enterkeyhint="go" placeholder="Your studio, club or band">
                <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep><span data-hm-verb>Start free</span> {!! $hmArrow !!}</a>
            </div>
            <a class="hm-tl hm-see" href="#how-it-works" data-hm-see hidden>See your page</a>
            <div class="hm-under">
                <bdi dir="ltr"><b data-hm-slug>your-name</b>{{ $home['suffix'] }}</bdi>
                @include('marketing.partials.home-lamps')
            </div>
        </div>
    </div>
</section>
