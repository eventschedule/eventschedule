@php
    // The DSN is passed explicitly for the bundle served from public/vendor/sentry; the CDN loader
    // (only when SENTRY_JS_DSN names one) carries its own, so nothing is added for it.
    $sentryOptions = config('app.sentry_js_dsn') ? [] : ['dsn' => config('app.sentry_browser_dsn')];
    $sentryRedactedPath = request()->route() ? \App\Services\Realtime\RealtimeTracker::redactedPath(request()) : null;
@endphp
window.sentryOnLoad = function () {
    {{-- What a report says about WHERE it happened, without anything that opens someone's ticket or
         account. Every URL in the event - the page, the referrer, breadcrumbs, stack frames, which
         for an inline script are the page itself - loses its query string and fragment (?email=,
         ?sig=, tokens), and the current page's path has its secret route parameters replaced by
         their names, as RealtimeTracker::redactedPath() does for Google Analytics. Applied last in
         beforeSend, after every filter below has read the event as it arrived.

         A Blade comment, not a script one: this file renders inside an inline script, so a script
         comment is sent to every browser, and this one named Google Analytics on installs that do
         not load it (GoogleAnalyticsDisclosureTest asserts on the raw page). --}}
    var redactedPath = @json($sentryRedactedPath);
    var scrubUrl = function (value) {
        var match = /^([a-z][a-z0-9+.-]*:\/\/[^\/?#]*)?([^?#]*)/i.exec(value);
        if (!match) {
            return value;
        }
        var origin = match[1] || '';
        var path = match[2] || '';
        if (redactedPath && typeof location !== 'undefined' && path === location.pathname
            && (!origin || origin === location.origin)) {
            path = redactedPath;
        }

        return origin + path;
    };
    var scrubEvent = function (event) {
        try {
            if (event.request) {
                if (typeof event.request.url === 'string') {
                    event.request.url = scrubUrl(event.request.url);
                }
                delete event.request.query_string;
                var headers = event.request.headers;
                if (headers && typeof headers.Referer === 'string') {
                    headers.Referer = scrubUrl(headers.Referer);
                }
            }
            (event.breadcrumbs || []).forEach(function (crumb) {
                var data = crumb && crumb.data;
                if (!data) {
                    return;
                }
                ['url', 'from', 'to'].forEach(function (key) {
                    if (typeof data[key] === 'string') {
                        data[key] = scrubUrl(data[key]);
                    }
                });
            });
            ((event.exception && event.exception.values) || []).forEach(function (value) {
                var frames = (value && value.stacktrace && value.stacktrace.frames) || [];
                frames.forEach(function (frame) {
                    if (frame && typeof frame.filename === 'string') {
                        frame.filename = scrubUrl(frame.filename);
                    }
                    if (frame && typeof frame.abs_path === 'string') {
                        frame.abs_path = scrubUrl(frame.abs_path);
                    }
                });
            });
        } catch (e) {}

        return event;
    };

    Sentry.init(Object.assign(@json((object) $sentryOptions), {
        // No release-health sessions: each one is a request to Sentry on page load, from every
        // visitor, when nothing has gone wrong. Reports are for errors (privacy policy, clause 10).
        autoSessionTracking: false,
        // Third-party scripts we neither ship nor control. Cloudflare injects its Web Analytics
        // beacon same-origin on proxied customer domains, so its crashes arrive with a real message
        // and a full stack rather than the opaque 'Script error.' the list below already drops.
        // Meta's in-app browser injects its own telemetry under iabjs://, which throws on teardown
        // because it postMessages across an Android bridge that native has already torn down.
        // macOS Safari APP extensions arrive as bare filesystem paths rather than a URL scheme,
        // which is the .appex family below.
        //
        // denyUrls matches only the throwing frame, so our own errors are still reported when a
        // third party merely triggers them. Reach verified against @sentry/browser 8.55.2, the
        // bundle served from public/vendor/sentry (partials/sentry-sdk.blade.php):
        // InboundFilters._getEventFilterUrl
        // reads exception.values[0].stacktrace.frames, walks BACKWARDS to the innermost frame,
        // skips only '<anonymous>' and '[native code]', and reads filename and never abs_path. A
        // frameless event, or an innermost frame with no filename, yields no URL and nothing here
        // can fire - which is what EVENTSCHEDULE-JS-35 and -36 turned out to be. SentryJsFilterTest
        // restates those two functions to pin this list; the version named there, here and in the
        // bundle's file name have to match.
        denyUrls: [
            /\/beacon\.min\.js/i,        // Cloudflare Web Analytics
            /\/cdn-cgi\//i,              // Cloudflare Rocket Loader, email decode, RUM
            /cloudflareinsights\.com/i,
            /^chrome-extension:\/\//i,
            /^moz-extension:\/\//i,
            /^safari-(web-)?extension:\/\//i,
            // macOS Safari APP extensions - PayPal Honey, EVENTSCHEDULE-JS-3A. These are native
            // .appex bundles, not web extensions: WebKit reports their injected scripts by bare
            // FILESYSTEM path with no URL scheme at all, so the entry above cannot see them.
            //   /Applications/PayPal%20Honey.app/Contents/PlugIns/Extension.appex/Contents/
            //   Resources/Honey.safariextension/h0.js
            // Keyed on the two Apple bundle suffixes and never on the vendor's name: the path is
            // percent-encoded wherever the app name has a space in it. Both entries are needed -
            // a modern .appex need not carry a .safariextension/ folder (Honey keeps one out of
            // habit), and the legacy ~/Library/Safari/Extensions/ layout has no .appex above it.
            // Neither suffix can occur in a script URL of ours; both are bundle directories.
            /\.appex\//i,
            /\.safariextension\//i,
            /^chrome:\/\//i,
            /^iabjs:\/\//i,              // Meta in-app browser (Instagram, Facebook, Messenger, Threads)
        ],
        beforeSend: function (event) {
            // Our markup running at an address we never served it from. Every page of ours has an
            // http(s) address; about:blank is our HTML handed to a headless browser (Puppeteer's
            // setContent(): EVENTSCHEDULE-JS-3B, HeadlessChrome from a cloud host, "Vue is not
            // defined" at about:blank:2:23), and file: is a saved copy. What breaks there is the
            // copy's, not a bug on any page of ours. Keyed on the page address and never on the
            // browser, so the same error on a real page is still reported, headless or not; an
            // event with no request URL says nothing about where it ran and is kept.
            var pageUrl = event.request && event.request.url;
            if (typeof pageUrl === 'string' && ! /^https?:\/\//i.test(pageUrl)) {
                return null;
            }

            // Terms that name the ERROR ITSELF, matched against the exception value and type (and
            // event.message, for captureMessage events) but deliberately NOT against the rest of
            // the event. Matching the whole serialized event, as this used to, discards a genuine
            // error whenever one of these strings turns up in a breadcrumb, a console message, a
            // request URL or a frame path - and 'Load failed' or 'Network Error' is an entirely
            // plausible fragment of an owner-authored event slug.
            var ignoreMessages = [
                'Script error.',
                'Vue failed to load',
                'Non-Error promise rejection',
                '`) captured as promise rejection',
                'Share canceled',
                'Unexpected token',
                'ResizeObserver loop',
                'webkit.messageHandlers',
                'WKWebView',
                'contentWindow',
                'Java object is gone',
                'Java exception was raised',
                'Loading chunk',
                'ChunkLoadError',
                'Network Error',
                'NetworkError',
                'Failed to fetch',
                'Load failed',
                // A visitor's browser extension, injected into the page. denyUrls above matches
                // only the throwing frame, and these arrive with no JS frame at all, so none of
                // the extension-scheme regexes can fire. Page code cannot produce any of these
                // strings - browser.storage and chrome.runtime are not reachable from a document -
                // so nothing of ours is at risk of being swallowed.
                'Invalid call to browser.storage',
                'Invalid call to chrome.storage',
                'Extension context invalidated',
                'Receiving end does not exist',
                'The message port closed before a response',
                'chrome.runtime',
                'browser.runtime',
                // The host app's own injected globals, in webviews that probe for a bridge and
                // never define it. Same reasoning as the extension family above: a document
                // cannot reach any of these, so page code cannot produce the name.
                '__gCrWeb',                   // Chrome on iOS
                '_AutofillCallbackHandler',   // iOS WKWebView autofill
                'instantSearchSDKJSBridge',   // Edge on iOS
                'msDiscoverChatAvailable',    // Edge on iOS
                'zaloJSV2',                   // Zalo, an in-app browser on Android
            ];

            // Terms that name the SOURCE rather than the message, so the giveaway is a frame path
            // somewhere in the event and the match has to stay against the whole thing.
            var ignoreAnywhere = [
                'cloudflare-static',      // Cloudflare Rocket Loader
                'Turnstile',
                '"value":"undefined"',
            ];

            // Frame FUNCTION names, matched against that field and nothing else. A third party
            // that injects its script INTO our document, rather than loading it from a URL of its
            // own, leaves frames carrying OUR page URL, so denyUrls above is blind to it - which
            // is how EVENTSCHEDULE-JS-36 arrived with the iabjs:// entry already live: on iOS
            // Meta's in-app browser injects via evaluateJavaScript, and WebKit attributes every
            // frame to the document. Its message is a bare InvalidAccessError, which our own code
            // could raise, so ignoreMessages would over-filter. The function name is the only
            // giveaway left, and reading just that field keeps a breadcrumb, a console message, a
            // request URL or an owner-authored event slug from ever tripping it.
            //
            // Substrings, and deliberately the STEM where there is one: a minified injector ships
            // several near-identical entry points and renames them between releases, so whole
            // names would catch the one code path we happened to be sent and miss the rest.
            // Frames from our own bundle are exempted in the loop below, which is what makes
            // stems safe to use.
            var ignoreFrameFunctions = [
                // Meta's in-app browser (Instagram, Facebook, Messenger, Threads), which is what
                // EVENTSCHEDULE-JS-36 was. mutationObserverCallback is the OUTERMOST frame of
                // that stack, so it also catches the paths that never reach the login-field
                // logger or the bridge.
                'logLoginField',
                'ToBridge',
                'sendPostMessage',
                'mutationObserverCallback',
            ];

            var haystacks = [];
            if (typeof event.message === 'string') {
                haystacks.push(event.message);
            }
            var values = (event.exception && event.exception.values) || [];
            for (var v = 0; v < values.length; v++) {
                if (values[v] && typeof values[v].value === 'string') {
                    haystacks.push(values[v].value);
                }
                if (values[v] && typeof values[v].type === 'string') {
                    haystacks.push(values[v].type);
                }
            }
            for (var h = 0; h < haystacks.length; h++) {
                for (var i = 0; i < ignoreMessages.length; i++) {
                    if (haystacks[h].indexOf(ignoreMessages[i]) !== -1) {
                        return null;
                    }
                }
            }

            for (var w = 0; w < values.length; w++) {
                var frames = (values[w] && values[w].stacktrace && values[w].stacktrace.frames) || [];
                if (! Array.isArray(frames)) {
                    continue;
                }
                for (var f = 0; f < frames.length; f++) {
                    var frame = frames[f];
                    if (! frame || typeof frame.function !== 'string') {
                        continue;
                    }
                    // Everything we write is bundled by Vite under /build/assets/, so a frame
                    // from there is OURS whatever it happens to be called. Without this the day
                    // someone writes a sendPostMessage() of our own its crashes stop arriving,
                    // and a filter that has gone quiet looks exactly like a filter that is
                    // working. An injected script cannot forge this: it is served from the
                    // document, never from our build output.
                    var path = frame.filename || frame.abs_path || '';
                    if (typeof path === 'string' && path.indexOf('/build/assets/') !== -1) {
                        continue;
                    }
                    for (var k = 0; k < ignoreFrameFunctions.length; k++) {
                        if (frame.function.indexOf(ignoreFrameFunctions[k]) !== -1) {
                            return null;
                        }
                    }
                }
            }

            var str = JSON.stringify(event);
            for (var j = 0; j < ignoreAnywhere.length; j++) {
                if (str.indexOf(ignoreAnywhere[j]) !== -1) {
                    return null;
                }
            }

            return scrubEvent(event);
        }
    }));
};
