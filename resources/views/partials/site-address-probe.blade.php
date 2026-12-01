{{-- What the admin's browser asks the address without "/public" (App\Support\SiteAddress): the
     signature only this install can make, a static file exactly as it is on disk, and the home page's
     status. Asked from the page's own origin (its CSP allows only that, and the path is what is being
     proved), with no cookies and no redirect followed. Resolves to the body the check POST expects;
     a timeout or a failed fetch resolves to an error the server records, never a rejection. --}}
<script {!! nonce_attr() !!}>
window.esSiteAddressProbe = window.esSiteAddressProbe || function (whoami, nonce) {
    var base = location.origin + whoami.slice(0, -'{{ \App\Support\SiteAddress::WHOAMI_PATH }}'.length);
    var abort = window.AbortController ? new AbortController() : null;
    var timer = setTimeout(function () { if (abort) { abort.abort(); } }, 8000);
    var opts = { credentials: 'omit', redirect: 'manual', cache: 'no-store', signal: abort ? abort.signal : undefined };
    var body = {};
    return fetch(base + '{{ \App\Support\SiteAddress::WHOAMI_PATH }}?n=' + encodeURIComponent(nonce), Object.assign({ headers: { 'Accept': 'application/json' } }, opts))
        .then(function (r) { return r.ok ? r.json() : {}; })
        .then(function (j) {
            body.sig = (j && typeof j.sig === 'string') ? j.sig : '';
            return fetch(base + '{{ \App\Support\SiteAddress::STATIC_PATH }}', opts);
        })
        .then(function (r) { return r.ok ? r.text() : ''; })
        .then(function (text) {
            body.file = text;
            return fetch(base + '/', opts);
        })
        .then(function (r) {
            body.home = r.type === 'opaqueredirect' ? 302 : r.status;
            clearTimeout(timer);
            return body;
        })
        .catch(function (e) {
            clearTimeout(timer);
            body.error = e && e.name === 'AbortError' ? 'timeout' : 'no_answer';
            return body;
        });
};
</script>
