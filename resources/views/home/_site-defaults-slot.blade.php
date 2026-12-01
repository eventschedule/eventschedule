{{-- Where the dashboard tells admins what an update changed (home/_site-defaults). When the address
     without "/public" is due a check (App\Support\SiteAddress::browserCheckDue()), the admin's
     browser asks the short address first, from this page's own origin (the page's CSP allows only
     that, and the path is what is being proved), follows no redirect, and posts what it got; the
     card comes back with the answer, so it never names an address about to change. Nothing is
     shown while it checks, and nothing at all when it fails. --}}
@if (! empty($siteDefaults['card']))
    @include('home._site-defaults', ['card' => $siteDefaults['card']])
@elseif (! empty($siteDefaults['nonce']))
    <div id="site-defaults-slot" hidden
         data-whoami="{{ $siteDefaults['whoami'] }}"
         data-nonce="{{ $siteDefaults['nonce'] }}"
         data-check="{{ $siteDefaults['check'] }}"></div>
    <script {!! nonce_attr() !!}>
    (function () {
        var slot = document.getElementById('site-defaults-slot');
        var token = document.querySelector('meta[name="csrf-token"]');
        if (! slot || ! token || ! window.fetch) {
            return;
        }
        var abort = window.AbortController ? new AbortController() : null;
        var timer = setTimeout(function () { if (abort) { abort.abort(); } }, 5000);
        function post(body) {
            clearTimeout(timer);
            fetch(slot.dataset.check, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token.content },
                body: JSON.stringify(body)
            }).then(function (r) { return r.ok ? r.json() : {}; }).then(function (j) {
                if (j.card) {
                    slot.outerHTML = j.card;
                }
            }).catch(function () {});
        }
        fetch(location.origin + slot.dataset.whoami + '?n=' + encodeURIComponent(slot.dataset.nonce), {
            credentials: 'omit',
            redirect: 'manual',
            headers: { 'Accept': 'application/json' },
            signal: abort ? abort.signal : undefined
        }).then(function (r) {
            return r.ok ? r.json() : {};
        }).then(function (j) {
            post({ sig: (j && typeof j.sig === 'string') ? j.sig : '' });
        }).catch(function (e) {
            post({ error: e && e.name === 'AbortError' ? 'timeout' : 'no_answer' });
        });
    })();
    </script>
@endif
