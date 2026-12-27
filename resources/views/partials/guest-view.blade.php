{{-- Counts this page view once a browser has the page open: in view for five seconds, or touched
     (App\Services\Analytics\GuestViewBeacon). Included by layouts/app, and printed only where
     RoleGuestController said the visit counts. The rule and the events are the ones
     partials/realtime-beacon counts by, so the two agree on what a page view is; that one can be
     switched off, which is why this is a script of its own.

     Nothing about the visitor is sent: the page's own signed context, where the visit came from
     and the campaign fields of the address. Inline and vanilla for the reasons
     partials/realtime-beacon gives, and it must never throw. --}}
@php($guestView = request()->attributes->get(\App\Services\Analytics\GuestViewBeacon::ATTRIBUTE))
@if ($guestView)
@php($guestViewPath = \App\Services\Analytics\GuestViewBeacon::path())
@php($guestViewQuery = \App\Services\Analytics\GuestViewBeacon::QUERY)
<script {!! nonce_attr() !!}>
(function () {
    try {
        var d = document, w = window, sent = false, timer = null;
        var url = @json($guestViewPath);
        var context = @json($guestView);
        var names = @json($guestViewQuery);
        var query = {};
        try {
            var params = new URLSearchParams(w.location.search);
            names.forEach(function (name) {
                var value = params.get(name);
                if (value) query[name] = Array.from(value).slice(0, 255).join('');
            });
        } catch (e) {}

        var count = function () {
            if (sent || d.visibilityState !== 'visible' || d.prerendering) return;
            sent = true;
            var body = JSON.stringify({ c: context, r: (d.referrer || '').slice(0, 2000), q: query });
            try {
                if (w.navigator.sendBeacon && w.navigator.sendBeacon(url, body)) return;
            } catch (e) {}
            try {
                if (w.fetch) w.fetch(url, { method: 'POST', body: body, keepalive: true }).catch(function () {});
            } catch (e) {}
        };
        var wait = function () {
            if (timer) { clearTimeout(timer); timer = null; }
            if (!sent && d.visibilityState === 'visible' && !d.prerendering) timer = setTimeout(count, 5000);
        };

        ['pointerdown', 'keydown', 'touchstart', 'wheel'].forEach(function (name) {
            w.addEventListener(name, count, { passive: true, capture: true });
        });
        d.addEventListener('visibilitychange', wait);
        d.addEventListener('prerenderingchange', wait);
        wait();
    } catch (e) {}
})();
</script>
@endif
