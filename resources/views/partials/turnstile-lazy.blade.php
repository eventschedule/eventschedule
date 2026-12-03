{{--
    Cloudflare Turnstile, fetched only when a visitor starts on a form that needs it (issue #144).

    The schedule signup forms sit on every schedule and event page, and <x-turnstile> loads
    Cloudflare's script as the page loads: that would be a request to Cloudflare on every page view
    for a form most visitors never touch. window.esTurnstile.render(el, options) loads the script
    the first time it is asked (or waits for one another form on the page already loaded) and draws
    one widget into el; options go to turnstile.render() (callback, expired-callback ...). reset(el)
    asks for a fresh token, remove(el) takes the widget away.

    Printed only where TurnstileUtils::isActiveForRequest(): no keys, or a custom domain (whose host
    the site key does not cover), and there is no widget, which ValidTurnstile matches by letting
    the request through.
--}}
@if (\App\Utils\TurnstileUtils::isActiveForRequest())
@once
<script {!! nonce_attr() !!}>
window.esTurnstile = window.esTurnstile || (function () {
    var siteKey = @json(\App\Utils\TurnstileUtils::getSiteKey());
    var loading = null;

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
