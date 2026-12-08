{{--
    The challenge on its own page, for a schedule's custom domain (partials/turnstile-lazy).

    The Turnstile key answers for our own host only, so a page on pardes.example cannot draw the
    widget itself: it shows this page in a frame, and this page hands the token up. A token is worth
    one sign-up and nothing else, so it may go to whichever page is the parent.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Turnstile</title>
    <style {!! nonce_attr() !!}>html, body { margin: 0; background: transparent; }</style>
</head>
<body>
    <div id="challenge"></div>
    <script {!! nonce_attr() !!}>
    (function () {
        var id = null;
        function tell(what, token) {
            window.parent.postMessage({ esChallenge: what, token: token || '' }, '*');
        }
        window.esChallengeLoaded = function () {
            id = window.turnstile.render('#challenge', {
                sitekey: @json($siteKey),
                size: 'flexible',
                callback: function (token) { tell('token', token); },
                'expired-callback': function () { tell('expired'); },
                'error-callback': function () { tell('error'); return true; },
            });
            tell('ready');
        };
        window.addEventListener('message', function (e) {
            if (e.source === window.parent && e.data && e.data.esChallenge === 'reset' && id !== null) {
                window.turnstile.reset(id);
            }
        });
    })();
    </script>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=esChallengeLoaded" async defer {!! nonce_attr() !!}></script>
</body>
</html>
