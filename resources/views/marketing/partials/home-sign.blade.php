{{-- The first screen: the headline, and one first step, the box for a name. What is typed lights up on
     the page right under it (home-page), which is the only place on the homepage with the light. A
     flyer is the quieter second way in, beneath. The headline is HeroExperiment's; the line above it is the page's search
     keyword (config/marketing_keywords.php), whatever the headline says. --}}
<section class="hm-hero hm-night" id="top">
    <div class="hm-foh">
        <div class="hm-lead">
            <h1>
                <x-marketing.hero-eyebrow class="hm-free">Free event calendar. No credit card.</x-marketing.hero-eyebrow>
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
        <div class="hm-claim" data-hm-claim>
            <label for="hm-name">Put your name up</label>
            <div class="hm-nb">
                <input id="hm-name" type="text" data-hm-name maxlength="60" autocomplete="off" autocapitalize="words" spellcheck="false" enterkeyhint="go" placeholder="Your studio, club or band">
                <a class="hm-btn" href="{{ $home['signUp'] }}" data-hm-keep>Start free</a>
            </div>
            <div class="hm-under">
                <bdi dir="ltr"><b data-hm-slug>your-name</b>{{ $home['suffix'] }}</bdi>
                @include('marketing.partials.home-lamps')
            </div>
            {{-- homepage/flyer.js takes it from here, and from anywhere on the page it is dropped.
                 With no script there is nothing to read it with, so it is not shown (home-styles). --}}
            <label class="hm-drop" data-hm-drop>
                <input type="file" accept="image/*" class="hm-vh" data-hm-file>
                <span class="hm-drop-art" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M6 11l6-6 6 6"/></svg></span>
                <span class="hm-drop-say">
                    <b>Got a flyer? Start with that.</b>
                    <span>Your event, your colors, in seconds.</span>
                    <strong role="alert" data-hm-trouble hidden></strong>
                </span>
                <span class="hm-drop-pick">Choose a picture</span>
            </label>
        </div>
    </div>
</section>
