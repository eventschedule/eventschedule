{{--
    The homepage's measure (App\Services\Marketing\HeroExperiment): picks a variant, beacons a view and
    the first press of a sign-up link, and puts the pick on that link (?hero=, CaptureUtmParameters).

    With analytics consent the pick is kept in sessionStorage, so a visitor is counted once a
    session; without it nothing is stored and a page view is counted. The layout's attribution script
    reads window.esHero into es_attribution, with marketing consent.

    tag() compares whole addresses (a schedule called "loginlounge" is not /login), covers sign-in
    because a social sign-in from there creates accounts, and runs as the link is pressed because
    homepage.js rewrites those links while the visitor types. With two headlines or more,
    home-sign prints the default and a script right after it sets the pick's own (esHeroCopy).
--}}
@guest
    @if ($hero['running'])
        <script {!! nonce_attr() !!}>
            (function () {
                try {
                    var variants = @json($hero['variants']);
                    var weights = @json($hero['weights']);
                    var endpoint = @json(url('/marketing/hero'));
                    var targets = [@json(app_url('/sign_up')), @json(app_url('/login'))];
                    var param = @json(\App\Services\Marketing\HeroExperiment::LINK_PARAMETER);
                    var remember = !!(window.esConsent && window.esConsent.has('analytics'));
                    var key = null;
                    var fresh = false;
                    var clicked = false;

                    var match = document.cookie.match(/(?:^|;\s*)es_attribution=([^;]*)/);
                    if (match) {
                        try { key = JSON.parse(decodeURIComponent(match[1])).hero || null; } catch (e) {}
                    }
                    if ((!key || !variants[key]) && remember) {
                        try { key = sessionStorage.getItem('es_hero'); } catch (e) {}
                    }
                    if (!key || !variants[key]) {
                        var roll = Math.random();
                        var keys = Object.keys(weights);
                        key = keys[keys.length - 1];
                        for (var i = 0; i < keys.length; i++) {
                            roll -= weights[keys[i]];
                            if (roll < 0) {
                                key = keys[i];
                                break;
                            }
                        }
                        fresh = true;
                    }
                    if (remember) {
                        try { sessionStorage.setItem('es_hero', key); } catch (e) {}
                    }

                    window.esHero = { key: key, fresh: fresh };
                    window.esHeroCopy = variants[key];

                    var send = function (event) {
                        var body = JSON.stringify({ variant: key, event: event });
                        try {
                            if (navigator.sendBeacon && navigator.sendBeacon(endpoint, new Blob([body], { type: 'application/json' }))) {
                                return;
                            }
                        } catch (e) {}
                        try {
                            fetch(endpoint, { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: body }).catch(function () {});
                        } catch (e) {}
                    };

                    if (fresh) {
                        send('view');
                    }

                    var tag = function (e) {
                        try {
                            var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
                            if (!link) {
                                return;
                            }
                            var url = new URL(link.getAttribute('href'), location.href);
                            if (targets.indexOf(url.origin + url.pathname) !== -1 && url.searchParams.get(param) !== key) {
                                url.searchParams.set(param, key);
                                link.setAttribute('href', url.toString());
                            }
                        } catch (e) {}
                    };
                    document.addEventListener('pointerdown', tag, true);
                    document.addEventListener('click', tag, true);

                    document.addEventListener('click', function (e) {
                        var link = e.target && e.target.closest ? e.target.closest('a[href*="/sign_up"]') : null;
                        // Their own poster leads to the box for a name until there is one.
                        if (!link || clicked || link.hasAttribute('data-hm-mine')) {
                            return;
                        }
                        if (remember) {
                            try {
                                if (sessionStorage.getItem('es_hero_clicked') === key) {
                                    return;
                                }
                                sessionStorage.setItem('es_hero_clicked', key);
                            } catch (e) {}
                        }
                        clicked = true;
                        send('click');
                    }, true);
                } catch (e) {}
            })();
        </script>
    @endif
@endguest
{{-- Motion gate: hidden pre-reveal states apply only with this class, so a visitor without script or
     with motion off, and a crawler, always sees everything. --}}
<script {!! nonce_attr() !!}>
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        document.documentElement.classList.add('es-anim');
    }
    {{-- On a phone the cookie question covers the box for a name and the way to sign up, so there it is asked once the page is moved (home-styles). Nothing optional is set until it is answered. --}}
    (function (root) {
        root.classList.add('hm-first-look');
        window.addEventListener('scroll', function moved() {
            if (window.scrollY > 40 && !document.querySelector('[data-hm].is-reading') && !document.querySelector('.hm input:focus')) {
                window.removeEventListener('scroll', moved);
                root.classList.remove('hm-first-look');
            }
        }, { passive: true });
    })(document.documentElement);
</script>
