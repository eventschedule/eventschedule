<?php

use App\Http\Controllers\RoleSubscriberController;
use App\Http\Middleware\AnswerInPageLanguage;
use App\Http\Middleware\CacheableMarketingResponse;
use App\Http\Middleware\CaptureUtmParameters;
use App\Http\Middleware\DemoAutoLogin;
use App\Http\Middleware\DetectTrailingSlash;
use App\Http\Middleware\EnsureAccountNotBlocked;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureSelfhostSetup;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\HandleBotTraffic;
use App\Http\Middleware\LimitGuestPages;
use App\Http\Middleware\MarkSignedIn;
use App\Http\Middleware\NormalizeLanguageQuery;
use App\Http\Middleware\PlainProxyPrefix;
use App\Http\Middleware\RecordActiveDay;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RedirectPublicPath;
use App\Http\Middleware\RedirectToAppSubdomain;
use App\Http\Middleware\RedirectWwwHost;
use App\Http\Middleware\RefuseCutOffForm;
use App\Http\Middleware\ResolveCustomDomain;
use App\Http\Middleware\SanitizeUserAgent;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SendRotatedCsrfToken;
use App\Http\Middleware\ServeHomeSchedule;
use App\Http\Middleware\SetUserLanguage;
use App\Http\Middleware\ThrottleRequests;
use App\Http\Middleware\TrackMarketingVisit;
use App\Models\Role;
use App\Services\Schedules\ScheduleAccess;
use App\Support\CutOffForm;
use App\Support\OldClassNames;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

// First of all, while PHP's last warning is still the one about the form this request posted.
CutOffForm::read(error_get_last());

// Before any service provider is built: a package list cached before an update may still name the
// provider of a package this release no longer ships (App\Support\OldClassNames::RETIRED), and
// Laravel builds those before the app's own.
OldClassNames::register();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Where a signed-out visitor is sent. Laravel's default is route('login'), which takes the
        // host of the request, and on hosted a request can arrive on a schedule's subdomain or
        // custom domain, where /login is read as an event address and answers a 404.
        $middleware->redirectGuestsTo(fn () => app_url(route('login', [], false)));

        // Trusted proxies are configured in config/trustedproxy.php (read at runtime by
        // Laravel's TrustProxies middleware) so the setting survives `php artisan config:cache`.
        // Reading env() here would return null once the config is cached, dropping proxy
        // trust and causing infinite redirect loops behind a reverse proxy / Cloudflare.

        // cookie-consent.js writes this one from the browser, so Laravel has nothing to
        // decrypt; without the exemption $request->cookie('cookie_consent') is always null
        // and CaptureUtmParameters can never see that consent was granted. The value is a
        // public 'granted'/'denied' enum, so leaving it in the clear costs nothing.
        $middleware->encryptCookies(except: [
            'cookie_consent',
            // Written by the browser too (layouts/marketing.blade.php), for the same reason:
            // marketing HTML is edge-cached, so the server response that used to carry the
            // attribution session cannot exist. Laravel would drop an undecryptable cookie
            // silently, so the exemption is what makes it readable at sign-up. The value is
            // a JSON blob of the visitor's own landing page, referrer and ?utm_*/?ref=
            // values - all of which the visitor already controls through the URL.
            'es_attribution',
            // Written by the login and sign-up pages from Intl / navigator.language, and read by
            // SocialAuthController when it creates an account. Encrypted, they were dropped as
            // undecryptable, so every Google and Facebook sign-up was stored as America/New_York
            // (and Facebook ones as English) with nothing to show for it. Both values are the
            // visitor's own browser settings; SocialAuthController validates them before use.
            'browser_timezone',
            'browser_language',
            // Read by script on the edge-cached marketing pages to offer Dashboard to a signed-in
            // browser (MarkSignedIn). It is "1" or absent, and identifies nobody.
            MarkSignedIn::COOKIE,
        ]);

        $middleware->validateCsrfTokens(except: [
            'google-calendar/webhook',
            'microsoft-calendar/webhook',
            'stripe/webhook',
            'stripe/subscription-webhook',
            'invoiceninja/webhook/*',
            'invoiceninja/purchase-webhook/*',
            'invoiceninja/event-purchase-webhook/*',
            // One exemption covering every gateway, present and future. The return/cancel paths are
            // here too because a gateway that posts the buyer back cannot carry our CSRF token; both
            // handlers verify the sale out of the signed URL rather than trusting the request.
            // Both shapes: the sale segment is optional, for gateways whose callback is registered
            // once per merchant account rather than per payment.
            'payments/*/webhook',
            'payments/*/webhook/*',
            'payments/*/return/*',
            'payments/*/cancel/*',
            'test_database',
            'nl/u/*',
            // RFC 8058 one-click unsubscribe: a mail client's POST carries no session and no token.
            'sub/u/*',
            'int/u/*',
            'ne/u/*/*',
            // Signed by UnsubscribeLinks::signEmail(); an unsigned or mis-signed POST writes nothing.
            'user/unsubscribe',
            'unsubscribe/one-click',
            // The signup form a schedule embeds on its own website. A cross-site iframe never
            // sends the SameSite=lax session cookie, so no token could match; see the route in
            // routes/web/hosted-guest.php for why exempting it is safe. Both shapes: hosted serves it at the
            // root of the schedule's host, selfhost under /{subdomain}/.
            'audience/embed',
            '*/audience/embed',
            'webhooks/meta',
            'webhooks/meta/deauthorize',
            'webhooks/meta/data-deletion',
            'api/whatsapp/webhook',
        ]);

        // A selfhost install's chosen schedule at its root: "/" is read as "/{subdomain}" before
        // routing (App\Support\HomeSchedule). Selfhost only, so it never meets a custom domain.
        $middleware->prepend(ServeHomeSchedule::class);

        // An old "/public" link, on an install that has proved its address without it, is sent on
        // (App\Support\SiteAddress). Prepended after the line above, so it runs before it.
        $middleware->prepend(RedirectPublicPath::class);

        // Resolve custom domains before routing (must be first)
        $middleware->prepend(ResolveCustomDomain::class);

        // Sanitize user agent before session middleware processes it
        $middleware->prepend(SanitizeUserAgent::class);

        // ?lang=pt-pt or ?lang=pt_PT is read as ?lang=pt-PT by everything after it
        $middleware->prepend(NormalizeLanguageQuery::class);

        // Detect trailing slash in URL before Laravel normalizes it
        $middleware->prepend(DetectTrailingSlash::class);

        // An address on the www host goes to the page that replaced it in one 301, ahead of
        // DetectTrailingSlash, whose own hop for a trailing slash was a second one there.
        $middleware->prepend(RedirectWwwHost::class);

        // Ahead of everything that builds an address, and of Laravel's TrustProxies.
        $middleware->prepend(PlainProxyPrefix::class);

        $middleware->append(SecurityHeaders::class);

        $middleware->authenticateSessions();

        $middleware->web(prepend: [
            // Runs before route-model binding so a selfhost install with no migrated DB
            // is redirected to the setup wizard before anything touches the database.
            EnsureSelfhostSetup::class,
            // Ahead of the session, so a page that is refused costs next to nothing.
            LimitGuestPages::class,
            // Must wrap StartSession (hence prepend, not append): it swaps the session
            // driver to `array` for an anonymous marketing GET so the response can be
            // cookie-free and cacheable at the edge. See docs/CACHING.md.
            CacheableMarketingResponse::class,
        ], append: [
            CaptureUtmParameters::class,
            TrackMarketingVisit::class,
            SetUserLanguage::class,
            // Outside everything that signs a person in or out below, so it sees how the request
            // left (docs/CACHING.md: the edge hands a signed-in visitor the anonymous page).
            MarkSignedIn::class,
            // Beside it for the same reason: a page that signed somebody in without leaving needs
            // the CSRF token Laravel 12 rotates at sign-in, or its next request answers 419.
            SendRotatedCsrfToken::class,
            // After the language is known (the sentence it sends to the sign-in page is the
            // person's own), before anything asks more of an account that is shut out.
            EnsureAccountNotBlocked::class,
            // Before anything reads the form; after the language, which its answer is written in.
            RefuseCutOffForm::class,
            EnsureEmailIsVerified::class,
            HandleBotTraffic::class,
            DemoAutoLogin::class,
        ]);

        $middleware->api(prepend: [RefuseCutOffForm::class]);

        $middleware->alias([
            'guest' => RedirectIfAuthenticated::class,
            'admin' => EnsureUserIsAdmin::class,
            'verified' => EnsureEmailIsVerified::class,
            'throttle' => ThrottleRequests::class,
            'app_subdomain' => RedirectToAppSubdomain::class,
            'active_day' => RecordActiveDay::class,
            'page_language' => AnswerInPageLanguage::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        Integration::handles($exceptions);

        // The setup wizard's: a refused form is written to the session to be filled in again.
        $exceptions->dontFlash(['database_password']);

        // The embedded signup form runs inside an iframe on the schedule's own website, where the
        // platform's full-page 429 would replace the form with our error screen. Render the form
        // again with the message inline instead; still a 429, so nothing downstream mistakes it
        // for a success.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! $request->routeIs('role.audience.join_embed')) {
                return null;
            }

            $subdomain = $request->route('subdomain');
            $role = is_string($subdomain) ? Role::subdomain($subdomain)->first() : null;

            if (! $role || ! (new ScheduleAccess($role))->isVisibleToGuest(null) || is_demo_role($role)) {
                return null;
            }

            // The throttle ran before storeEmbed() could apply the form's language.
            $lang = $request->input('lang');
            if (is_string($lang) && is_valid_language_code($lang)) {
                app()->setLocale($lang);
            }

            return RoleSubscriberController::renderEmbed($role, [
                'error' => __('messages.too_many_attempts'),
                'errorField' => 'email',
                'email' => is_string($request->input('email')) ? $request->input('email') : '',
                'name' => is_string($request->input('name')) ? $request->input('name') : '',
            ], 429)->withHeaders($e->getHeaders());
        });
    })->create();
