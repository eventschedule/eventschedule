{{--
    The homepage's measure (App\Services\Marketing\HeroExperiment): picks a variant, beacons a view and
    the first press of a sign-up link, and puts the pick on that link (?hero=, CaptureUtmParameters).

    With analytics consent the pick is kept in sessionStorage, so a visitor is counted once a
    session; without it nothing is stored and a page view is counted. The layout's attribution script
    reads window.esHero into es_attribution, with marketing consent.

    tag() compares whole addresses (a schedule called "loginlounge" is not /login), covers sign-in
    because a social sign-in from there creates accounts, and runs as the link is pressed because
    a script may rewrite those links while the visitor types. The boxes for a link are GET forms, so
    the pick goes with them as a hidden field and sending one counts as the press. So does sending the
    "Describe it" box (`es:described`, pages/daylight/describe.js), once the server has taken it. With two headlines
    or more, the page prints the default and a script right after it sets the pick's own (esHeroCopy).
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

                    var pressed = function () {
                        if (clicked) {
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
                    };
@if ($describe ?? null)
                    document.addEventListener('es:described', pressed);
@endif
                    document.addEventListener('click', function (e) {
                        if (e.target && e.target.closest && e.target.closest('a[href*="/sign_up"]')) {
                            pressed();
                        }
                    }, true);
                    document.addEventListener('submit', function (e) {
                        if (!e.target.hasAttribute || !e.target.hasAttribute('data-claim-form')) {
                            return;
                        }
                        if (!e.target.elements[param]) {
                            var field = document.createElement('input');
                            field.type = 'hidden';
                            field.name = param;
                            field.value = key;
                            e.target.append(field);
                        }
                        pressed();
                    }, true);
                } catch (e) {}
            })();
        </script>
    @endif
@endguest
