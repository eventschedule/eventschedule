{{-- A measurement that ends by itself and goes with App\Services\Analytics\OneSecondViews: says once
     that this page was on screen for one second, or touched before that. The rule, the events and the
     conditions are partials/guest-view's with 1000 in place of 5000. A script of its own, so that the
     one that counts a view is the same with it as without it. Sends the page's signed context and
     nothing about the visitor; must never throw. --}}
@php($oneSecondView = \App\Services\Analytics\OneSecondViews::running() ? request()->attributes->get(\App\Services\Analytics\GuestViewBeacon::ATTRIBUTE) : null)
@if ($oneSecondView)
@php($oneSecondPath = \App\Services\Analytics\OneSecondViews::path())
<script {!! nonce_attr() !!}>
(function () {
    try {
        var d = document, w = window, sent = false, timer = null;
        var url = @json($oneSecondPath);
        var page = @json($oneSecondView);
        var send = function () {
            if (sent || d.visibilityState !== 'visible' || d.prerendering) return;
            sent = true;
            var body = JSON.stringify({ c: page });
            try {
                if (w.navigator.sendBeacon && w.navigator.sendBeacon(url, body)) return;
            } catch (e) {}
            try {
                if (w.fetch) w.fetch(url, { method: 'POST', body: body, keepalive: true }).catch(function () {});
            } catch (e) {}
        };
        var wait = function () {
            if (timer) { clearTimeout(timer); timer = null; }
            if (!sent && d.visibilityState === 'visible' && !d.prerendering) timer = setTimeout(send, 1000);
        };

        ['pointerdown', 'keydown', 'touchstart', 'wheel'].forEach(function (name) {
            w.addEventListener(name, send, { passive: true, capture: true });
        });
        d.addEventListener('visibilitychange', wait);
        d.addEventListener('prerenderingchange', wait);
        wait();
    } catch (e) {}
})();
</script>
@endif
