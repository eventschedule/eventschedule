{{-- What stops the setup wizard at the address it was opened at, said before the form is filled in,
     with the line of .env that settles it. The server guesses from the request; the script knows,
     because the browser can see its own address and whether the page's cookie was kept.

     A proxy is never trusted on its word: whether it is the owner's own only the owner knows. --}}
@php
    $setupIsSecure = request()->isSecure();
    $setupBehindProxy = ! $setupIsSecure && \App\Support\SiteScheme::visitedOverHttps(request());
    $setupCookieRefused = ! $setupIsSecure && ! $setupBehindProxy && config('session.secure') && ! \App\Support\SiteScheme::isTrustedOverHttp(request()->getHost());
    $setupNotices = [
        ['setup-proxy-notice', $setupBehindProxy, __('messages.setup_proxy_not_trusted'), 'TRUSTED_PROXIES=*', 'reverse-proxy'],
        ['setup-cookie-notice', $setupCookieRefused, __('messages.setup_cookie_needs_https'), 'SESSION_SECURE_COOKIE=false', 'troubleshooting-page-expired'],
    ];
@endphp
@foreach ($setupNotices as [$noticeId, $noticeShown, $noticeText, $noticeLine, $noticeAnchor])
{{-- The panel is inside: a display class on the element that is hidden would show it again. --}}
<div id="{{ $noticeId }}" @unless ($noticeShown) hidden @endunless>
    <div class="mb-4 flex gap-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 p-3">
        <svg class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0" width="20" height="20" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
        </svg>
        <div class="min-w-0 text-sm text-amber-800 dark:text-amber-200">
            <p>{{ ltr_runs($noticeText) }}</p>
            <p class="my-2"><code class="font-mono font-semibold break-all" dir="ltr">{{ $noticeLine }}</code></p>
            {{-- Not x-link: behind such a proxy the page has no styles, and its icon fills the window. --}}
            <a href="https://eventschedule.com/docs/selfhost/installation#{{ $noticeAnchor }}" target="_blank" rel="noopener noreferrer" class="font-medium underline">{{ __('messages.learn_more') }}</a>
        </div>
    </div>
</div>
@endforeach
@php($setupNeedsHttps = (bool) config('session.secure'))
<script {!! nonce_attr() !!}>
    (function () {
        var https = window.location.protocol === 'https:';
        document.getElementById('setup-proxy-notice').hidden = ! https || @json($setupIsSecure);
        document.getElementById('setup-cookie-notice').hidden = https || ! @json($setupNeedsHttps) || document.cookie.indexOf('XSRF-TOKEN=') !== -1;
    })();
</script>
