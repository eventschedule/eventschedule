{{--
    Cloudflare Turnstile, fetched only when a visitor starts on a form that needs it (issue #144).

    The schedule signup forms sit on every schedule and event page, and <x-turnstile> loads
    Cloudflare's script as the page loads: that would be a request to Cloudflare on every page view
    for a form most visitors never touch. window.esTurnstile.render(el, options) loads the script
    the first time it is asked (or waits for one another form on the page already loaded) and draws
    one widget into el; options go to turnstile.render() (callback, expired-callback ...). reset(el)
    asks for a fresh token, remove(el) takes the widget away.

    Printed only where TurnstileUtils::guardsSignups(). On a custom domain, whose host the site key
    does not cover, the same three calls draw our own page with the widget in it (turnstile-frame)
    and keep the token it hands up in the hidden field Turnstile itself would have added.
--}}
@if (\App\Utils\TurnstileUtils::guardsSignups())
@once
<script {!! nonce_attr() !!}>
window.esTurnstile = window.esTurnstile || (function () {
    var siteKey = @json(\App\Utils\TurnstileUtils::getSiteKey());
    var frameUrl = @json(\App\Utils\TurnstileUtils::frameUrl());
    var loading = null;

    function framed() {
        var origin = new URL(frameUrl).origin;
        // By element: its frame, its field, what the form wants to hear.
        var drawn = new Map();

        window.addEventListener('message', function (e) {
            if (e.origin !== origin || !e.data || !e.data.esChallenge) return;
            drawn.forEach(function (box) {
                if (box.frame.contentWindow !== e.source) return;
                if (e.data.esChallenge === 'ready') { clearTimeout(box.timer); box.ready(); }
                if (e.data.esChallenge === 'token') {
                    box.field.value = String(e.data.token || '');
                    if (box.options.callback) { box.options.callback(box.field.value); }
                }
                if (e.data.esChallenge === 'expired') {
                    box.field.value = '';
                    if (box.options['expired-callback']) { box.options['expired-callback'](); }
                }
                if (e.data.esChallenge === 'error' && box.options['error-callback']) { box.options['error-callback'](); }
            });
        });

        function remove(el) {
            // A dialog closed before the frame answered has not failed.
            if (drawn.has(el)) { clearTimeout(drawn.get(el).timer); }
            drawn.delete(el);
            if (el) { el.textContent = ''; }
        }

        return {
            render: function (el, options) {
                if (drawn.has(el)) { return drawn.get(el).promise; }
                var box = { options: options || {}, frame: document.createElement('iframe'), field: document.createElement('input') };
                box.promise = new Promise(function (resolve, reject) {
                    box.ready = resolve;
                    box.timer = setTimeout(function () { reject(new Error('turnstile')); }, 15000);
                });
                box.promise.catch(function () { if (drawn.get(el) === box) { remove(el); } });
                box.field.type = 'hidden';
                box.field.name = 'cf-turnstile-response';
                box.frame.title = 'Cloudflare Turnstile';
                box.frame.style.cssText = 'display:block;width:100%;height:65px;border:0;background:transparent';
                drawn.set(el, box);
                el.appendChild(box.field);
                el.appendChild(box.frame);
                box.frame.src = frameUrl;
                return box.promise;
            },
            reset: function (el) {
                var box = drawn.get(el);
                if (!box) return;
                box.field.value = '';
                box.frame.contentWindow.postMessage({ esChallenge: 'reset' }, origin);
            },
            remove: remove,
        };
    }

    if (frameUrl) {
        return framed();
    }

    function load() {
        if (window.turnstile && window.turnstile.render) {
            return Promise.resolve(window.turnstile);
        }
        if (loading) {
            return loading;
        }
        loading = new Promise(function (resolve, reject) {
            // Another form on the page (the turnstile component) may have asked for the script already:
            // a second copy would draw every widget twice.
            if (document.querySelector('script[src*="challenges.cloudflare.com/turnstile/"]')) {
                var tries = 0;
                var wait = setInterval(function () {
                    if (window.turnstile && window.turnstile.render) {
                        clearInterval(wait);
                        resolve(window.turnstile);
                    } else if (++tries > 200) {
                        clearInterval(wait);
                        loading = null;
                        reject(new Error('turnstile'));
                    }
                }, 50);
                return;
            }
            window.esTurnstileLoaded = function () { resolve(window.turnstile); };
            var script = document.createElement('script');
            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=esTurnstileLoaded';
            script.async = true;
            script.onerror = function () { loading = null; reject(new Error('turnstile')); };
            document.head.appendChild(script);
        });
        return loading;
    }

    return {
        render: function (el, options) {
            return load().then(function (turnstile) {
                if (el.dataset.esTurnstileId) {
                    return el.dataset.esTurnstileId;
                }
                var id = turnstile.render(el, Object.assign({ sitekey: siteKey, size: 'flexible' }, options || {}));
                el.dataset.esTurnstileId = id;
                return id;
            });
        },
        // A token is good for one answer: after a refused submit, ask for a fresh one.
        reset: function (el) {
            var id = el && el.dataset.esTurnstileId;
            try { if (window.turnstile && id) { window.turnstile.reset(id); } } catch (e) {}
        },
        // Before el leaves the page (a dialog closing), or Turnstile keeps a widget it cannot draw.
        remove: function (el) {
            var id = el && el.dataset.esTurnstileId;
            try { if (window.turnstile && id) { window.turnstile.remove(id); } } catch (e) {}
            if (el) { delete el.dataset.esTurnstileId; }
        },
    };
})();
</script>
@endonce
@endif
