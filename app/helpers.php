<?php

use App\Helpers\SecurityHelper;
use App\Http\Sessions\WaitingHandoff;
use App\Models\BlogPost;
use App\Models\LegalDocument;
use App\Models\Role;
use App\Models\User;
use App\Services\Demo\DemoService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Plans\PlatformCurrency;
use App\Services\Realtime\RealtimeTracker;
use App\Services\Schedules\ScheduleCategories;
use App\Services\VendorMaps\VendorMapKinds;
use App\Utils\ColorUtils;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

if (! function_exists('set_time_limit')) {
    /**
     * A shared host may turn PHP's own off (disable_functions), which leaves it undefined, and
     * calling it a fatal error that @ does not cover: the HTTP cron began with it. Where it does,
     * the limit stays what the host set, which is what PHP's own says with false.
     */
    function set_time_limit(int $seconds): bool
    {
        return false;
    }
}

if (! function_exists('webp_path')) {
    /**
     * Convert an image path to its WebP equivalent
     * e.g. 'images/headers/Arena.png' -> 'images/headers/Arena.webp'
     */
    function webp_path(string $path): string
    {
        return preg_replace('/\.(png|jpg|jpeg)$/i', '.webp', $path);
    }
}

if (! function_exists('csp_nonce')) {
    /**
     * Get the CSP nonce for the current request
     */
    function csp_nonce(): string
    {
        return SecurityHelper::cspNonce();
    }
}

if (! function_exists('nonce_attr')) {
    /**
     * Generate nonce attribute for script tags
     */
    function nonce_attr(): string
    {
        return SecurityHelper::nonceAttr();
    }
}

if (! function_exists('inject_csp_nonce')) {
    /**
     * Add the current request's CSP nonce to any <script> tag that lacks one.
     *
     * Operator-provided header/footer snippets (e.g. Google Tag Manager) contain
     * inline <script> tags with no nonce; under our nonce-based CSP those would be
     * blocked. Injecting the nonce lets them execute. This is only ever applied to
     * trusted super-admin (operator) input, never to schedule-owner content.
     */
    function inject_csp_nonce(?string $html): string
    {
        $html = trim($html ?? '');
        if ($html === '') {
            return '';
        }

        $nonce = csp_nonce();

        return preg_replace('/<script\b(?![^>]*\bnonce=)/i', '<script nonce="'.$nonce.'"', $html);
    }
}

if (! function_exists('google_analytics_enabled')) {
    /**
     * Whether this install loads Google Analytics for its visitors: ANALYTICS_ID is set.
     *
     * The one predicate behind the tag itself (partials/google-analytics), the banner it raises
     * (consent_required()) and everything that tells a visitor Google Analytics is in use: the
     * privacy policy, the banner's Analytics line, /about and /features/analytics. Remove the ID
     * and all of them stop naming it; GoogleAnalyticsDisclosureTest fails the build if a claim is
     * made without asking here.
     *
     * Env-only, like consent_required(): the answer is the same for every visitor, so it is safe
     * in edge-cached marketing HTML and on pages that must not touch the database. It cannot see
     * a Google tag an operator pastes into the header code box (/admin/settings), which runs
     * ungated and is theirs to disclose.
     */
    function google_analytics_enabled(): bool
    {
        return (bool) config('services.google.analytics');
    }
}

if (! function_exists('map_provider_name')) {
    /**
     * The name a visitor is told for a map service: "OpenStreetMap" for its own hosts, otherwise
     * the host itself, which is always true whatever an operator points the setting at.
     */
    function map_provider_name(?string $url): string
    {
        // A tile address may carry placeholders in its host ("{s}.tiles.example.com"): they are
        // not part of the service's name, and parse_url() refuses a host with braces in it.
        $host = strtolower((string) parse_url(preg_replace('~\{[a-z]+\}\.~i', '', (string) $url), PHP_URL_HOST));

        if ($host === 'openstreetmap.org' || str_ends_with($host, '.openstreetmap.org')) {
            return 'OpenStreetMap';
        }

        return $host !== '' ? $host : (string) $url;
    }
}

if (! function_exists('map_lookup')) {
    /**
     * The address search the venue map places its pins with, or null when this install has none
     * (and so has no venue map at all).
     *
     * Config-only, like google_analytics_enabled(): the privacy policy's row for it is printed
     * from this, in edge-cached HTML. Separate from map_tiles() because an operator may point the
     * two at different services, and each sees something different: this one is sent venue
     * addresses from the server, never anything about a visitor.
     *
     * @return array{url: string, name: string}|null
     */
    function map_lookup(): ?array
    {
        $url = trim((string) config('services.map.geocoder_url'));

        return $url === '' ? null : ['url' => $url, 'name' => map_provider_name($url)];
    }
}

if (! function_exists('map_tiles')) {
    /**
     * Where a visitor's browser fetches the venue map's street images, or null when this install
     * shows pins on a plain ground. The service sees the visitor's IP address, so nothing is
     * fetched from it before the visitor has allowed marketing cookies or pressed the control
     * beside the sentence that names it.
     *
     * The braces of the address's placeholders may be written percent-encoded (%7Bz%7D for {z}):
     * DigitalOcean's console reads a brace in a variable's value as its own template syntax and
     * refuses to save it, and no tile server's address holds an encoded brace of its own.
     *
     * @return array{url: string, name: string, attribution: string}|null
     */
    function map_tiles(): ?array
    {
        $url = str_ireplace(['%7B', '%7D'], ['{', '}'], trim((string) config('services.map.tile_url')));

        return $url === '' ? null : [
            'url' => $url,
            'name' => map_provider_name($url),
            'attribution' => (string) config('services.map.attribution'),
        ];
    }
}

if (! function_exists('consent_required')) {
    /**
     * Whether this install has anything a visitor must consent to.
     *
     * Drives the cookie banner, and by extension the 30-day UTM attribution cookies in
     * CaptureUtmParameters, which are written only once the banner has been accepted. An
     * install with no third party configured and no COOKIE_CONSENT_BANNER shows no banner
     * and sets no non-essential cookie at all: attribution falls back to the session, which
     * rides the strictly-necessary session cookie and needs no consent.
     *
     * Every check here is env-only on purpose. This runs on every page render, including
     * pages that must not touch the database, so do not reach for AdsService::setting()
     * or the settings table.
     */
    function consent_required(): bool
    {
        return google_analytics_enabled()
            || (bool) config('ads.enabled')
            || (bool) config('stay22.enabled')
            || (bool) config('services.meta.pixel_id')
            || (bool) config('app.cookie_consent_banner');
    }
}

if (! function_exists('consent_granted')) {
    /**
     * Has the visitor granted a cookie-consent category, 'analytics' or 'marketing'?
     *
     * Reads the `cookie_consent` cookie, which is the record of the choice (resources/js/consent-state.js
     * documents its format and the localStorage copy beside it). A version-1 'granted', from a
     * banner that only ever named analytics, counts as analytics and never as marketing. Global
     * Privacy Control refuses everything, whatever the cookie says.
     *
     * For request-scoped server decisions only: CaptureUtmParameters, and checkout recording
     * whether the Meta Conversions API may be told about a sale. NEVER call it from a view.
     * Anonymous marketing HTML is edge-cached (docs/CACHING.md), so a choice read while rendering
     * would be served to every later visitor; pages decide in the browser, through
     * window.esConsent. ConsentCategoriesTest fails the build if a view calls it.
     */
    function consent_granted(string $category, ?Request $request = null): bool
    {
        $request ??= request();

        if ($request->header('Sec-GPC') === '1') {
            return false;
        }

        $value = $request->cookie('cookie_consent');

        if (! is_string($value) || $value === '') {
            return false;
        }

        // Version 1: a bare "granted" (analytics only) or "denied", undated. "granted" stops
        // counting on the same day as LEGACY_UNTIL in consent-state.js.
        if ($value === 'granted') {
            return $category === 'analytics' && now()->lt('2027-01-04 00:00:00');
        }

        // "<categories>.<unix seconds>", or "denied.<unix seconds>". A choice lapses after twelve
        // months; the cookie's own max-age says so too, but the browser is not the only client.
        $granted = explode('.', $value);
        $madeAt = array_pop($granted);

        if (! ctype_digit($madeAt) || now()->timestamp - (int) $madeAt > 365 * 24 * 60 * 60) {
            return false;
        }

        return in_array($category, $granted, true);
    }
}

if (! function_exists('font_stylesheet_url')) {
    /**
     * The local stylesheet for a schedule font, public/vendor/fonts/<value>/font.css, written by
     * `php artisan fonts:download` (see App\Console\Commands\DownloadFonts for why fonts are never
     * loaded from Google). Null for a font with no local copy, which then falls back to the page's
     * sans-serif rather than to Google.
     */
    function font_stylesheet_url(string $font): ?string
    {
        $dir = str_replace(' ', '_', trim($font));

        if (! preg_match('/^[A-Za-z0-9_]{1,100}\z/', $dir) || ! is_file(public_path('vendor/fonts/'.$dir.'/font.css'))) {
            return null;
        }

        return asset('vendor/fonts/'.$dir.'/font.css');
    }
}

if (! function_exists('font_preload_url')) {
    /**
     * The Latin file of a schedule font (the `latin` block of its local font.css), to preload
     * beside the stylesheet: asked for only after the stylesheet has arrived and been read, the
     * schedule's display font came in late and the name at the top of the page was drawn twice,
     * first in the fallback and then, wider, in the font (frame by frame on the nexus, 2026-11).
     * Null for a font with no local copy or no Latin file.
     */
    function font_preload_url(string $font): ?string
    {
        $dir = str_replace(' ', '_', trim($font));
        $css = public_path('vendor/fonts/'.$dir.'/font.css');

        if (! preg_match('/^[A-Za-z0-9_]{1,100}\z/', $dir) || ! is_file($css)) {
            return null;
        }

        if (! preg_match('~/\* latin \*/\s*@font-face\s*\{[^}]*?url\(([A-Za-z0-9_\-]+\.woff2)\)~', (string) file_get_contents($css), $match)
            || ! is_file(public_path('vendor/fonts/'.$dir.'/'.$match[1]))) {
            return null;
        }

        return asset('vendor/fonts/'.$dir.'/'.$match[1]);
    }
}

if (! function_exists('mask_emails')) {
    /**
     * Every email address in a string reduced to its first character and its domain
     *
     * ("s***@example.com"). For log lines and error reports, where the domain is what helps and
     * the address is personal data nobody debugging needs. App\Logging\MaskPersonalData applies
     * it to every log record and SentryScrubber to every error report.
     */
    function mask_emails(string $text): string
    {
        if (! str_contains($text, '@')) {
            return $text;
        }

        return preg_replace(
            '/(?<![A-Za-z0-9._%+-])([A-Za-z0-9])[A-Za-z0-9._%+-]*@((?:[A-Za-z0-9-]+\.)+[A-Za-z]{2,})/',
            '$1***@$2',
            $text
        ) ?? $text;
    }
}

if (! function_exists('consent_state_script')) {
    /**
     * resources/js/consent-state.js, for partials/consent-state.blade.php to inline into <head>.
     * Inlined rather than built so the inline Google Analytics and realtime-beacon partials can
     * read the visitor's choice before any module loads, from the same parser cookie-consent.js
     * imports.
     *
     * Without the file's header comment. That block is for whoever edits the file: inlined, it
     * was a couple of kilobytes of render-blocking script on every page, and it lists what the
     * analytics category can cover, so every page's source named Google Analytics on installs
     * that do not load it. Cut with string functions, never preg_replace(): a PCRE failure
     * returns null, which would inline an empty script and take window.esConsent off every page
     * with nothing failing. A file that does not open with a block comment is inlined whole.
     */
    function consent_state_script(): string
    {
        static $script = null;

        if ($script !== null) {
            return $script;
        }

        $source = ltrim((string) file_get_contents(resource_path('js/consent-state.js')));
        $end = str_starts_with($source, '/*') ? strpos($source, '*/') : false;

        return $script = $end === false ? $source : ltrim(substr($source, $end + 2));
    }
}

if (! function_exists('cookie_banner_required')) {
    /**
     * Whether visitors are asked for consent at all: consent_required(), or /admin/realtime being
     * on, which identifies a visitor only after they click "Allow".
     *
     * A separate helper rather than a fifth clause in consent_required(), which must stay env-only:
     * this one reads the settings map (a cached Setting::get that fails open), so only the banner
     * and the privacy page's "change your choice" button ask it.
     *
     * Never inside an embedded calendar. It is a page on someone else's site, where our storage
     * is partitioned per embedding site and a banner in every iframe would ask the same visitor
     * again on each one; nothing consent-gated runs there instead (Google Analytics, the Meta
     * Pixel, OneSignal and AdSense all skip ?embed, realtime is always count-only), and a map,
     * video or accommodation widget loads only on a click, which is consent for that one item.
     *
     * Nor on a rendered graphic (?graphic=1): that page is turned into a shareable image by a
     * headless browser that can never answer, and a banner would be printed into the picture.
     */
    function cookie_banner_required(): bool
    {
        if (request()->embed || request()->graphic) {
            return false;
        }

        return consent_required() || RealtimeTracker::enabled();
    }
}

if (! function_exists('browser_error_reporting')) {
    /**
     * Whether pages load the browser error SDK (layouts/sentry.blade.php + partials/sentry-sdk):
     * on the hosted service or with REPORT_ERRORS, and only when there is somewhere to report to
     * (config/app.php sentry_browser_dsn, or a SENTRY_JS_DSN loader).
     */
    function browser_error_reporting(): bool
    {
        return (config('app.hosted') || config('app.report_errors'))
            && (config('app.sentry_js_dsn') || config('app.sentry_browser_dsn'));
    }
}

if (! function_exists('cookie_banner_visible')) {
    /**
     * Whether the banner is rendered on this page, and so whether a "Cookie preferences" control
     * can reopen it: cookie_banner_required(), and not an admin, whom nothing consent-gated
     * tracks (Google Analytics and the realtime beacon skip admins). Every reopen control asks
     * this one helper, so none of them is ever a button that does nothing.
     */
    function cookie_banner_visible(): bool
    {
        return cookie_banner_required() && ! auth()->user()?->isAdmin();
    }
}

if (! function_exists('get_translated_categories')) {
    /**
     * Returns an [id => translated name] map of categories.
     * With a Role, returns that schedule's effective enabled list
     * (custom categories included). Without, returns the 12 system defaults.
     */
    function get_translated_categories(?Role $role = null, ?string $locale = null): array
    {
        if ($role) {
            // With no explicit locale, surface the target-language category names while the guest is
            // viewing the translation (mirrors how name/description use showing_translation()).
            if ($locale === null && showing_translation($role)) {
                $locale = $role->translation_language_code ?: 'en';
            }
            $out = [];
            foreach ((new ScheduleCategories($role))->getEventCategories($locale) as $entry) {
                $out[$entry['id']] = $entry['name'];
            }

            return $out;
        }

        $categories = config('app.event_categories', []);
        $translatedCategories = [];

        foreach ($categories as $id => $englishName) {
            // Convert category name to translation key format
            // First replace " & " with "_&_", then replace remaining spaces with "_"
            $key = strtolower($englishName);
            $key = str_replace(' & ', '_&_', $key);
            $key = str_replace(' ', '_', $key);
            $translatedCategories[$id] = $locale ? __("messages.{$key}", [], $locale) : __("messages.{$key}");
        }

        return $translatedCategories;
    }
}

if (! function_exists('is_valid_language_code')) {
    /**
     * Check if a language code is supported by the application.
     *
     * Deliberately typed mixed, not ?string. A query param arrives as an array for
     * ?lang[]=en, and against a ?string signature that is an uncaught TypeError - a 500
     * on any page that forwards the visitor's language. Callers are spread across
     * controllers, middleware and Blade views, several of which read straight from the
     * request or the session, so the guard belongs here rather than at ~57 call sites.
     * The explicit is_string() checks already at some of those call sites are now
     * redundant but harmless, and they document the hazard where it was hit.
     */
    function is_valid_language_code(mixed $languageCode): bool
    {
        if (! is_string($languageCode) || $languageCode === '') {
            return false;
        }

        $supportedLanguages = config('app.supported_languages', ['en' => 'english']);

        return array_key_exists($languageCode, $supportedLanguages);
    }
}

if (! function_exists('normalize_language_code')) {
    /**
     * A language code as somebody may type it ('pt-pt', 'pt_PT', 'PT-pt'), spelled the way
     * config('app.supported_languages') spells it, or null when it is none of them.
     *
     * is_valid_language_code() stays exact on purpose: a code it accepts is used as it stands,
     * as a lang directory name (which is case sensitive on Linux) and as a stored column value,
     * so a loose spelling is turned into the real one here, once, at the door
     * (App\Http\Middleware\NormalizeLanguageQuery for ?lang=), never accepted downstream.
     */
    function normalize_language_code(mixed $languageCode): ?string
    {
        if (! is_string($languageCode) || $languageCode === '') {
            return null;
        }

        if (is_valid_language_code($languageCode)) {
            return $languageCode;
        }

        $wanted = strtolower(str_replace('_', '-', trim($languageCode)));

        foreach (array_keys(config('app.supported_languages', [])) as $supported) {
            if (strtolower($supported) === $wanted) {
                return $supported;
            }
        }

        return null;
    }
}

if (! function_exists('operator_lang_overrides')) {
    /**
     * What the operator changed in $locale's $group at /admin/translations (the published files
     * under config('app.lang_overrides_path')), or [] when nothing, or when this runs outside the
     * app (storage/check_translations.php requires the lang files on their own).
     *
     * For resources/lang/pt-PT, whose files start from pt's: an operator who reworded a pt string
     * that Portugal says the same way means it for pt-PT too, while pt-PT's own wording, and an
     * operator's pt-PT overrides (which the translator lays on top), still win.
     */
    function operator_lang_overrides(string $locale, string $group): array
    {
        if (! function_exists('app') || ! app()->bound('config') || ! is_string($dir = config('app.lang_overrides_path')) || $dir === '') {
            return [];
        }

        $path = rtrim($dir, '/').'/'.$locale.'/'.$group.'.php';

        if (! is_file($path)) {
            return [];
        }

        try {
            $lines = require $path;
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        return is_array($lines) ? $lines : [];
    }
}

if (! function_exists('language_badge')) {
    /**
     * The short code a language switcher prints: "PT" for both 'pt' and 'pt-PT', as a visitor
     * reads it. Only when the switcher's other language is the same language ('pt' beside
     * 'pt-PT') are both regions spelled out, "PT-BR" and "PT-PT": "PT" alone is Portugal's own
     * code, and a visitor from Portugal would press it and get Brazilian Portuguese.
     */
    function language_badge(string $code, ?string $other = null): string
    {
        $base = explode('-', $code)[0];

        if ($other !== null && $other !== $code && explode('-', $other)[0] === $base) {
            return ['pt' => 'PT-BR'][$code] ?? strtoupper($code);
        }

        return strtoupper($base);
    }
}

if (! function_exists('detect_content_language')) {
    /**
     * Best-effort detection of the dominant NON-Latin script in event content, returned as a
     * supported language code ('he', 'ar', 'ru') or null. Deliberately conservative: it only returns
     * a code when a non-Latin script is at least as prevalent as Latin letters, so it can OVERRIDE an
     * account/UI language without ever clobbering correct Latin-script content. It decides on the
     * first argument that contains letters (pass the event name first, description second), so a long
     * Latin description can't dilute a short non-Latin name. Ranges mirror AbstractEventDesign.
     */
    function detect_content_language(?string ...$parts): ?string
    {
        foreach ($parts as $text) {
            $text = is_string($text) ? trim($text) : '';
            if ($text === '') {
                continue;
            }

            $candidates = [
                'he' => preg_match_all('/[\x{0590}-\x{05FF}\x{FB1D}-\x{FB4F}]/u', $text),
                'ar' => preg_match_all('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $text),
                'ru' => preg_match_all('/[\x{0400}-\x{04FF}]/u', $text),
            ];
            $latin = preg_match_all('/[A-Za-z]/', $text);

            arsort($candidates);
            $code = array_key_first($candidates);
            $count = $candidates[$code];

            // A letter-less part (emoji / numbers only) tells us nothing - try the next one.
            if ($count === 0 && $latin === 0) {
                continue;
            }

            // Confident override only when a non-Latin script is at least as prevalent as Latin.
            return ($count > 0 && $count >= $latin && is_valid_language_code($code)) ? $code : null;
        }

        return null;
    }
}

if (! function_exists('showing_translation')) {
    /**
     * Whether the current request is displaying a schedule's TRANSLATED content (stored in the
     * `_en` columns) rather than the authored language. The guest controllers set the `translate`
     * session flag when a visitor switches to the schedule's target language - that flag is the
     * authoritative signal for the guest flow. As a fallback for the same request, a passed model
     * that exposes its own target (a Role, via `translation_language_code`) also matches an
     * explicit `?lang=<target>`. Models without that column (Event/EventPart/Group) resolve to
     * the default `'en'` here and rely on the session flag, which is always set for real renders.
     */
    function showing_translation($role = null): bool
    {
        if (session()->has('translate')) {
            return true;
        }

        return $role && request()->lang == ($role->translation_language_code ?: 'en');
    }
}

if (! function_exists('is_mobile')) {
    /**
     * Check if the current user is on a mobile device
     */
    function is_mobile(): bool
    {
        return preg_match('/(android|bb\d+|meego).+mobile|avantgo|bada\/|blackberry|blazer|compal|elaine|fennec|hiptop|iemobile|ip(hone|od)|iris|kindle|lge |maemo|midp|mmp|mobile.+firefox|netfront|opera m(ob|in)i|palm( os)?|phone|p(ixi|re)\/|plucker|pocket|psp|series(4|6)0|symbian|treo|up\.(browser|link)|vodafone|wap|windows ce|xda|xiino/i', request()->header('User-Agent'));
    }
}

if (! function_exists('requested_event_layout')) {
    /**
     * The event layout asked for by ?layout= on the current request, or null when the
     * parameter is absent or unrecognised (unrecognised falls through to the schedule's
     * own setting rather than erroring). "grid" and "month" are undocumented aliases for
     * "calendar" so a guessed value still works; the docs only name calendar and list,
     * because ?layout=grid means something different on the event-graphic routes.
     */
    function requested_event_layout(): ?string
    {
        $requested = request()->query('layout');

        if (! is_string($requested)) {
            return null;
        }

        return match (strtolower(trim($requested))) {
            'calendar', 'grid', 'month' => 'calendar',
            'list' => 'list',
            default => null,
        };
    }
}

if (! function_exists('requested_list_animation')) {
    /**
     * The list animation asked for by ?list_animation= on the current request, or null when
     * the parameter is absent or unrecognised. Lets an owner preview a design before saving.
     */
    function requested_list_animation(): ?string
    {
        $requested = request()->query('list_animation');

        if (! is_string($requested)) {
            return null;
        }

        $requested = strtolower(trim($requested));

        return in_array($requested, Role::LIST_ANIMATIONS, true) ? $requested : null;
    }
}

if (! function_exists('is_rtl')) {
    /**
     * Check if the current user is on a rtl language
     */
    function is_rtl(): bool
    {
        $locale = app()->getLocale();

        return in_array($locale, ['ar', 'he']);
    }
}

if (! function_exists('ltr_runs')) {
    /**
     * A plain sentence with its addresses, paths, file names and settings (127.0.0.1:8000/login,
     * /public, .env, GEMINI_API_KEY=) each in an element of its own, left to right. In a
     * right-to-left page such a run is otherwise drawn inside out: "login/127.0.0.1:8000", "env.".
     * The sentence is escaped here, so Blade prints what comes back as it is.
     */
    function ltr_runs(string $text): HtmlString
    {
        if (! is_rtl()) {
            return new HtmlString(e($text));
        }

        $host = '(?:https?://)?[A-Za-z0-9][\w-]*(?:\.[\w-]+)*';
        $path = '(?:/[\w.%~-]*[\w%~])+';

        return new HtmlString((string) preg_replace_callback(
            "#(?<![\w/.:@])(?:{$host}(?::\d+)?{$path}|{$host}:\d+|{$path}|\.env\b|[A-Z][A-Z0-9_]{3,}=)#",
            fn (array $run) => '<bdi dir="ltr">'.$run[0].'</bdi>',
            e($text)
        ));
    }
}

if (! function_exists('rtl_class')) {
    /**
     * Return RTL or LTR class based on role's RTL setting
     * In admin context, uses the authenticated user's language instead
     *
     * @param  object|null  $role  The role object (or null)
     * @param  string  $rtlClass  The class to return for RTL
     * @param  string  $ltrClass  The class to return for LTR (default empty)
     * @param  bool  $useAdminContext  When true, use authenticated user's language instead of role's
     */
    function rtl_class(?object $role, string $rtlClass, string $ltrClass = '', bool $useAdminContext = false): string
    {
        // In admin context, use ONLY the authenticated user's language preference
        if ($useAdminContext && auth()->check()) {
            return viewer_is_rtl() ? $rtlClass : $ltrClass;
        }

        if ($role && method_exists($role, 'isRtl') && $role->isRtl()) {
            return $rtlClass;
        }

        return $ltrClass;
    }
}

if (! function_exists('viewer_is_rtl')) {
    /**
     * Whether the person signed in reads the app right to left. The demo account is shared, so its
     * language is the visit's (DemoAutoLogin, SetUserLanguage) and not the account's.
     */
    function viewer_is_rtl(): bool
    {
        if (! $user = auth()->user()) {
            return false;
        }

        $language = DemoService::isDemoUser($user) && session()->has('demo_language')
            ? session('demo_language')
            : $user->language_code;

        return in_array($language, ['ar', 'he']);
    }
}

if (! function_exists('dir_script_pattern')) {
    /**
     * PCRE character-class body for one side of the bidi split ('rtl' or 'ltr').
     *
     * Kept in one place so the counter (detect_content_dir) and the presence test
     * (has_rtl_text) can never drift apart.
     */
    function dir_script_pattern(string $side): string
    {
        return $side === 'rtl'
            ? '\p{Hebrew}\p{Arabic}\p{Syriac}\p{Thaana}'
            : '\p{Latin}\p{Greek}\p{Cyrillic}';
    }
}

if (! function_exists('strip_dir_noise')) {
    /**
     * Drop the parts of a string that say nothing about its direction: HTML tags and URLs.
     *
     * Accepts either markdown or rendered HTML. Without this, a `<strong>` tag name and an
     * href's Latin characters drag the count toward 'ltr'.
     *
     * The `?? $text` is load-bearing: a /u pattern returns NULL on malformed UTF-8, and one bad
     * byte from an iCal or scraper import reaches this on every event name and description. The
     * original string is handed back instead, so the callers' own /u matches fail the same way
     * and they degrade to "no opinion" rather than throwing a TypeError out of a guest page.
     */
    function strip_dir_noise(?string $text): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('~\b(?:https?://|www\.)\S+~iu', '', $text) ?? $text;
    }
}

if (! function_exists('detect_content_dir')) {
    /**
     * Base direction ('rtl'|'ltr') of a piece of text, or null when it has nothing to go on.
     *
     * Whichever script has more strong directional characters wins, with the first strong
     * character breaking an exact tie. That beats first-strong (`dir="auto"`) detection for
     * real content: "DJ Mike presents: <hebrew>" is Hebrew text that first-strong would call
     * LTR. Same policy as detectDir() in resources/js/editor-helpers.js, tie-break included -
     * though not the same alphabet: the JS side counts Latin only (no Greek or Cyrillic), spans
     * whole Unicode blocks rather than script properties, and does not strip tags or URLs.
     *
     * This answers "which script is this text mostly written in", which is not always the
     * same question as "which way should this element read". Callers that already know the
     * authoring language - content_dir() and content_dir_for_language() - only consult it
     * where that language leaves genuine doubt; see resolve_content_dir().
     */
    function detect_content_dir(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $text = strip_dir_noise($text);

        $rtl = preg_match_all('/['.dir_script_pattern('rtl').']/u', $text);
        $ltr = preg_match_all('/['.dir_script_pattern('ltr').']/u', $text);

        if (! $rtl && ! $ltr) {
            return null;
        }

        // Exact tie: the first strong character decides, matching detectDir(). The `> 0` and the
        // `?? ''` are belt and braces - the early return above already guarantees a strong
        // character exists, but that guarantee lives in a different if.
        if ($rtl === $ltr && $rtl > 0) {
            preg_match('/['.dir_script_pattern('rtl').dir_script_pattern('ltr').']/u', $text, $first);

            return preg_match('/['.dir_script_pattern('rtl').']/u', $first[0] ?? '') ? 'rtl' : 'ltr';
        }

        return $rtl > $ltr ? 'rtl' : 'ltr';
    }
}

if (! function_exists('has_rtl_text')) {
    /**
     * True when $text contains at least one strong right-to-left letter.
     *
     * Deliberately presence, not majority. An RTL language routinely embeds Latin script -
     * band names, venue names, hashtags - while LTR text essentially never embeds Hebrew or
     * Arabic. So inside a known-RTL context "there is Hebrew here" settles the question,
     * while counting the two scripts symmetrically does not: a Hebrew band title spends more
     * letters on the Latin name than on the Hebrew words around it, so detect_content_dir()
     * called it LTR and the browser pushed its punctuation to the wrong end of the line.
     *
     * \p{L} is what makes "letter" true rather than aspirational. Those script blocks also hold
     * characters that are not strong R - Arabic-Indic digits (bidi class AN), Hebrew niqqud and
     * Arabic harakat (NSM), and punctuation like the Arabic comma and percent sign. Matching any
     * of them would let a single stray mark inside an otherwise-Latin string flip a whole title.
     * detect_content_dir() does not draw that distinction; that is a pre-existing quirk of the
     * counter, left alone deliberately so its pinned tests keep their meaning.
     */
    function has_rtl_text(?string $text): bool
    {
        if ($text === null || trim($text) === '') {
            return false;
        }

        return (bool) preg_match('/(?=['.dir_script_pattern('rtl').'])\p{L}/u', strip_dir_noise($text));
    }
}

if (! function_exists('resolve_content_dir')) {
    /**
     * The shared policy behind content_dir() and content_dir_for_language().
     *
     * The known authoring language leads and the text only overrides it where the text is
     * trustworthy, which is asymmetric on purpose:
     *
     *  - Known-RTL: the presence of any RTL letter settles it, because Latin inside RTL text
     *    is ordinary and proves nothing. Text with Latin but no RTL letters reads LTR; text with
     *    NO strong characters at all ("2026", "12:00 - 18:00", an emoji) has nothing to say and
     *    falls through to the language, which is what an empty string does too. Answering 'ltr'
     *    for those was a regression - a blank field stayed RTL while a field holding "2026"
     *    flipped.
     *  - Known-LTR: an aggregated event may genuinely be in the other language (a Hebrew
     *    event surfaced on an English curator's page), so the majority rule still overrides.
     *
     * Do not "simplify" this into a symmetric rule. Consulting the character counts ahead of
     * the known language is exactly what made Hebrew titles containing a Latin band name
     * render backwards.
     */
    function resolve_content_dir(?string $text, string $fallback): string
    {
        if (trim((string) $text) === '') {
            return $fallback;
        }

        if ($fallback === 'rtl') {
            return has_rtl_text($text) ? 'rtl' : (detect_content_dir($text) ?: $fallback);
        }

        return detect_content_dir($text) ?: $fallback;
    }
}

if (! function_exists('content_dir')) {
    /**
     * Base direction ('rtl'|'ltr') for schedule content.
     *
     * The language fallback is the schedule's own: for authored content its authoring
     * language (viewer-independent, via isContentRtl) so mixed Latin/Hebrew text keeps the
     * schedule's intended base direction, matching the WhatsApp export; for the translated
     * (`_en`) value its TARGET language, so an RTL translation renders correctly. Defaults
     * to 'en' (=> 'ltr'), reproducing the original behavior.
     *
     * When $content is given, resolve_content_dir() decides how much say it gets.
     *
     * @param  object|null  $role  The schedule whose language governs the content
     * @param  bool  $showingTranslation  True when the translated (`_en`) value is shown
     * @param  string|null  $content  The text being rendered, when it is available
     */
    function content_dir(?object $role, bool $showingTranslation = false, ?string $content = null): string
    {
        if ($showingTranslation) {
            $target = ($role && ! empty($role->translation_language_code)) ? $role->translation_language_code : 'en';
            $fallback = in_array($target, ['ar', 'he']) ? 'rtl' : 'ltr';
        } else {
            $fallback = ($role && method_exists($role, 'isContentRtl') && $role->isContentRtl()) ? 'rtl' : 'ltr';
        }

        return resolve_content_dir($content, $fallback);
    }
}

if (! function_exists('content_dir_for_language')) {
    /**
     * Base direction for a string whose language is already known.
     *
     * The content_dir() variant above infers the language from the schedule plus a
     * "showing translation" boolean, which is wrong for an aggregated event whose language
     * pair differs from the viewing schedule's - that is how Hebrew event names ended up
     * tagged 'ltr' on a curator's English view. Once the resolver has picked a string it
     * also knows which language it picked, so pass both and let resolve_content_dir() weigh
     * them.
     *
     * $lang MUST be the language the text was authored in or selected for - never the viewer's
     * UI locale. The known-RTL branch trusts it enough that a single RTL letter settles the
     * direction, so passing app()->getLocale() here makes a Hebrew reader's English document
     * render RTL. A caller that only knows the viewer should use detect_content_dir() directly.
     */
    function content_dir_for_language(?string $text, ?string $lang): string
    {
        return resolve_content_dir($text, in_array($lang, ['ar', 'he'], true) ? 'rtl' : 'ltr');
    }
}

if (! function_exists('platform_currency')) {
    /**
     * The currency code this installation quotes its own prices in.
     */
    function platform_currency(): string
    {
        return PlatformCurrency::code();
    }
}

if (! function_exists('plan_price')) {
    /**
     * One of OUR prices, rendered in the installation's currency: "$9", "R9", "9 CHF".
     *
     * Use this for every plan amount, platform fee and free-tier zero the app quotes for
     * itself, so an operator sets the currency once instead of editing Blade files. Do NOT
     * use it for money that belongs to a row - a ticket sale renders the currency it was
     * taken in, via MoneyUtils::format($amount, $event->ticket_currency_code).
     */
    function plan_price($amount): string
    {
        return PlatformCurrency::format($amount);
    }
}

if (! function_exists('marketing_url')) {
    /**
     * Generate a URL for marketing pages
     * Returns configured marketing URL for white-labeled instances
     * Returns eventschedule.com for nexus, local URLs for testing
     */
    function marketing_url(string $path = '/'): string
    {
        if (config('app.is_testing')) {
            return url($path);
        }

        $baseUrl = config('app.marketing_url', 'https://eventschedule.com');

        return $baseUrl.($path === '/' ? '' : $path);
    }
}

if (! function_exists('policy_url')) {
    /**
     * The URL of a legal document (privacy | terms | cookies).
     *
     * An operator can replace any of them from /admin/legal, either by pointing
     * at a policy hosted elsewhere or by writing one in the app (issue #116).
     * Resolution order: external URL -> in-app document -> the built-in page.
     *
     * $fallbackPath is the marketing path to use when nothing is overridden.
     * It is explicit because the call sites are not consistent about the terms
     * document: most link /terms-of-service, while the selfhost branches of the
     * consent checkboxes link /self-hosting-terms-of-service. Passing it keeps
     * each site's existing behaviour exactly.
     */
    function policy_url(string $type, ?string $fallbackPath = null): string
    {
        // Resolved against one index read rather than by calling this helper
        // again for the cookie fallback below, which doubled the cost of the
        // cookie banner on every install that has not written one.
        $index = LegalDocument::index();

        $resolve = function (string $for) use ($index): ?string {
            $document = $index[$for] ?? null;

            if ($document && $document['url']) {
                return $document['url'];
            }

            if (! $document || ! $document['has_content']) {
                return null;
            }

            // NOT url(): that builds against the host the request arrived on, and the
            // legal routes are not registered on every host an install serves.
            //
            //  - On a nexus they carry a domain (Route::domain(_base_domain())), so a
            //    guest on tenant.example.com would be handed a URL that its own /{slug}
            //    catch-all answers instead, and one on app.example.com a hard 404.
            //    route() reads the domain off the route, so it lands on the marketing
            //    host - and unlike marketing_url() it cannot be pointed at an operator's
            //    external site, which would send consent links away from the document
            //    they just wrote.
            //  - Everywhere else the route is domain-less, and the tenant subdomain group
            //    is registered earlier (routes/web/hosted-guest.php), so on a tenant host
            //    /{slug} still wins. app_url() is on one of the two hosts that group
            //    excludes ('(?!(?:www|app)\.).+'). On a plain selfhost it collapses to url($path),
            //    which is why path-based installs keep working exactly as before.
            //
            // A literal PATH, never a route() result - app_url() prepends the root, and an
            // absolute path doubles a selfhost's front-controller base path.
            return config('app.is_nexus')
                ? route(LegalDocument::ROUTES[$for])
                : app_url(LegalDocument::PATHS[$for]);
        };

        if ($resolved = $resolve($type)) {
            return $resolved;
        }

        // Nothing written for the cookie policy: the cookie disclosure is part
        // of the privacy policy, which is where the banner has always pointed.
        if ($fallbackPath === null && $type === LegalDocument::COOKIES) {
            return $resolve(LegalDocument::PRIVACY)
                ?? marketing_url(LegalDocument::PATHS[LegalDocument::PRIVACY]);
        }

        return marketing_url($fallbackPath ?? LegalDocument::PATHS[$type]);
    }
}

if (! function_exists('marketing_domain')) {
    /**
     * Get the marketing domain for display (without protocol)
     */
    function marketing_domain(): string
    {
        $url = config('app.marketing_url', 'https://eventschedule.com');

        return preg_replace('#^https?://(www\.)?#', '', $url);
    }
}

if (! function_exists('_base_domain')) {
    /**
     * Extract the base domain from APP_URL by stripping known subdomain prefixes.
     * e.g. "https://app.eventschedule.com" -> "eventschedule.com"
     * e.g. "https://eventschedule.com" -> "eventschedule.com"
     */
    function _base_domain(): string
    {
        $host = parse_url(config('app.url'), PHP_URL_HOST) ?? 'localhost';

        // Strip known subdomain prefixes
        return preg_replace('/^(app|www|blog|demo)\./', '', $host);
    }
}

if (! function_exists('blog_url')) {
    /**
     * Generate a URL for blog pages
     * Returns /blog path for testing and selfhosted instances
     * Returns blog.{domain} for hosted production
     */
    function blog_url(string $path = ''): string
    {
        if (config('app.is_testing') || ! config('app.hosted')) {
            return url('/blog'.$path);
        }

        return 'https://blog.'._base_domain().$path;
    }
}

if (! function_exists('demo_url')) {
    /**
     * Generate the URL for the demo schedule
     * Returns local URL for testing, subdomain URL for hosted production
     */
    function demo_url(): string
    {
        if (config('app.is_testing')) {
            return url('/demo');
        }

        return 'https://demo.'._base_domain();
    }
}

if (! function_exists('app_url')) {
    /**
     * Generate a URL for app pages (login, sign up, etc.)
     * Returns app.{domain} for hosted production
     * Returns local URL for testing and selfhosted instances
     */
    function app_url(string $path = '/'): string
    {
        if (config('app.is_testing') || config('app.env') === 'local' || ! config('app.hosted')) {
            return url($path);
        }

        return 'https://app.'._base_domain().$path;
    }
}

if (! function_exists('route_path')) {
    /**
     * A route's address for a page to use from whatever host it is on: the path alone, so a request
     * made by script stays on a schedule's custom domain or subdomain (an absolute address there is
     * another site's). Never route(..., false) for that: it leaves out the folder of an install in a
     * folder of its site (example.com/events), and the page asks example.com.
     */
    function route_path(string $name, mixed $parameters = []): string
    {
        $path = preg_replace('#^[a-z]+://[^/?\#]+#i', '', route($name, $parameters));

        return str_starts_with($path, '/') ? $path : '/'.$path;
    }
}

if (! function_exists('sitemap_url')) {
    /**
     * The sitemap that applies to the host the current request arrived on.
     *
     * A custom domain that is its schedule's main address gets its own. The global sitemap may not
     * carry a third-party host's URLs - Google reports every one as "URL not allowed" and discards
     * it - so pointing such a domain at the global sitemap advertises one containing none of that
     * host's pages. Every other host
     * keeps the global sitemap, which on tenant subdomains is also the cross-submission grant that
     * keeps their URLs legal inside it.
     *
     * Not custom_domain_url(): that rewrites the subdomain and app. hosts only, so the apex URL
     * this builds would pass through it unchanged.
     */
    function sitemap_url(): string
    {
        // A custom domain whose schedule made its subdomain the main address has no sitemap of its
        // own (SitemapController::schedule() answers for the canonical host only): its pages are
        // in the global sitemap, at subdomain URLs, so it points there like the subdomain does.
        $customDomainHost = request()->attributes->get('custom_domain_subdomain_is_main')
            ? null
            : request()->attributes->get('custom_domain_host');
        $base = $customDomainHost ? 'https://'.$customDomainHost : config('app.url');

        // Relative form, so the path stays tied to the route definition. It ignores the route's
        // domain constraint, which is what makes it usable from a custom-domain request.
        return $base.route('sitemap', [], false);
    }
}

if (! function_exists('canonical_url')) {
    /**
     * Build an absolute URL whose base path comes from APP_URL rather than from the
     * incoming request.
     *
     * `route()` and `url()` resolve against $request->root(), which includes the base path
     * the front controller happens to be served under. An install whose document root is the
     * project folder answers on both `/` and `/public/`, so the same route can produce two
     * different absolute URLs. That is harmless for a redirect but not for a value we bake
     * into a QR code, which must be stable for the life of the ticket.
     *
     * The scheme and host still come from Laravel's own resolver so custom-domain branding
     * survives. Do NOT read them off the request: AppServiceProvider forces the https scheme
     * outside local, and a proxy that terminates TLS leaves the request looking like plain
     * http, which would bake http:// into a printed ticket. Under a queue worker there is no
     * real request; SetRequestForConsole synthesizes one from APP_URL.
     *
     * Pass the relative form, e.g. canonical_url(route('ticket.view', [...], false)).
     */
    function canonical_url(string $path): string
    {
        $root = URL::formatRoot(URL::formatScheme());
        $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', $root);

        // A schemeless APP_URL ("host/public") makes parse_url() report the whole string as the
        // path; concatenating that would corrupt the host. Only an absolute path is a base path.
        $base = parse_url(config('app.url'), PHP_URL_PATH) ?: '';
        $base = str_starts_with($base, '/') ? rtrim($base, '/') : '';

        return $origin.$base.'/'.ltrim($path, '/');
    }
}

if (! function_exists('redirect_with_pending_action')) {
    /**
     * Store pending action data in session and redirect.
     * On custom domains, also bridges the data via cache so it survives the
     * cross-domain redirect to app.eventschedule.com for sign-up/login.
     */
    function redirect_with_pending_action(string $url, array $sessionData): RedirectResponse
    {
        foreach ($sessionData as $key => $value) {
            session([$key => $value]);
        }

        if (request()->attributes->get('custom_domain_host')) {
            $token = Str::random(40);
            Cache::put('pending_action:'.$token, $sessionData, now()->addHour());
            $url .= (str_contains($url, '?') ? '&' : '?').'pa='.$token;
        }

        return redirect($url);
    }
}

if (! function_exists('restore_pending_action')) {
    /**
     * Restore pending action data from cache into the current session.
     * Called on sign-up/login pages to recover data that was stored on a custom domain.
     */
    function restore_pending_action(): void
    {
        $token = request()->query('pa');
        if (! $token || ! is_string($token)) {
            return;
        }

        $data = Cache::pull('pending_action:'.$token);
        if (! is_array($data)) {
            return;
        }

        foreach ($data as $key => $value) {
            session([$key => $value]);
        }
    }
}

if (! function_exists('signup_intent_from_session')) {
    /**
     * Classify why the visitor is creating an account, based on the pending-action
     * session markers captured before they were sent to sign up.
     */
    function signup_intent_from_session(): string
    {
        if (session()->has('pending_follow')) {
            return 'follow';
        }

        if (session()->has('pending_request')) {
            return 'request';
        }

        if (session()->has('pending_fan_content')) {
            return 'fan';
        }

        // Someone accepting a schedule handover is signing up to run somebody else's
        // schedule, exactly like an invited team member - so reuse 'team' rather than
        // minting an intent the funnel reporting has never seen.
        if (session()->has('pending_transfer')) {
            return 'team';
        }

        // Both claim doors report the same intent. The SMS one is a phone number carried through
        // sign-up; this one is somebody who pressed Claim on a page the app made for them.
        if (session()->has('pending_claim') || session()->has('sms_token')) {
            return 'claim';
        }

        return 'organizer';
    }
}

if (! function_exists('arrival_intent_from_session')) {
    /**
     * Why an organizer came to sign up, from the link they pressed (users.arrival_intent).
     * RegisteredUserController::create() keeps it in the session, through Google too: `sell` from
     * a ticketing page, `pro` / `enterprise` from a plan's button on /pricing, `guest_page` from
     * the "Create your own" card on a schedule's public page. Re-checked here because a session
     * value is only as good as the last thing that wrote it.
     */
    function arrival_intent_from_session(): ?string
    {
        $intent = session('signup_arrival_intent');

        return in_array($intent, User::ARRIVAL_INTENTS, true) ? $intent : null;
    }
}

if (! function_exists('pending_schedule_from_session')) {
    /**
     * The schedule type and name a visitor picked before signing up, as users columns.
     *
     * RegisteredUserController::create() keeps both in the session (signup_role_type from a
     * for-* page's ?type=, signup_schedule_name from the homepage claim box), which /login clears.
     * Writing them to the account at sign-up is what lets an onboarding email, or a visit from
     * another browser, send the person back to the form they left. Re-validated here because a
     * session value is only as good as the last thing that wrote it.
     */
    function pending_schedule_from_session(): array
    {
        $type = session('signup_role_type');
        $name = session('signup_schedule_name');

        return [
            'pending_schedule_type' => in_array($type, ['talent', 'venue', 'curator'], true) ? $type : null,
            'pending_schedule_name' => is_string($name) && preg_match('/^[a-z0-9](?:[a-z0-9-]{0,28}[a-z0-9])?$/', $name) ? $name : null,
        ];
    }
}

if (! function_exists('post_signup_redirect_url')) {
    /**
     * Destination right after account creation. Attendee flows (follow/request/
     * fan content) and users who already hold schedules (sms claims, upgraded
     * stubs with memberships) keep the normal home flow; organizer signups go
     * to the schedule-type chooser, or straight to the create form when they
     * picked a type on the marketing site. When passed to redirect()->intended()
     * this still runs (and consumes the type) even if a stored URL wins - that
     * is intentional session cleanup.
     */
    function post_signup_redirect_url(User $user): string
    {
        // roles() (any pivot level) is intentionally broader than the member()
        // check used by home()/gettingStarted(): claimRolesByPhone() preserves
        // the stub's original level, so a claim can land the user as a follower
        // rather than an owner. Either way they already have a schedule tie and
        // should go home, not to the "create your first schedule" chooser.
        if (session()->has('pending_follow')
            || session()->has('pending_request')
            || session()->has('pending_fan_content')
            // Not yet a member of anything - the schedule only becomes theirs once they
            // accept - so this marker is what keeps them out of the "create your first
            // schedule" chooser. home() consumes it and returns them to the offer.
            || session()->has('pending_transfer')
            // Same reasoning as pending_transfer: someone who pressed "Claim this page" and then
            // registered with an address that did NOT match has no schedule tie at all, so without
            // this they fall through to the chooser below and HomeController::home() - which is
            // what reads the marker - never runs.
            || session()->has('pending_claim')
            // A vendor who chose "Continue with Google" on a vendor map's link: the stall they
            // asked for is held in the session and asked for in HomeController::home(), which
            // the chooser below would skip (VendorSpotController::completePending()).
            || session()->has('pending_vendor_claim')
            || $user->roles()->exists()) {
            return route('home', absolute: false);
        }

        $type = session()->pull('signup_role_type');

        // An agenda or a flyer from a free tool becomes an event, which needs a schedule: an event
        // schedule unless they picked a type, without the chooser in between.
        if (! $type && WaitingHandoff::exists()) {
            $type = 'talent';
        }

        $vendorMap = session()->pull('signup_vendor_map');

        if ($type && in_array($type, ['talent', 'venue', 'curator'], true)) {
            return route('new', ['type' => $type] + (in_array($vendorMap, VendorMapKinds::KINDS, true) && $type !== 'talent' ? ['vendor_map' => $vendorMap] : []), false);
        }

        return route('getting-started', absolute: false);
    }
}

if (! function_exists('payment_gateways')) {
    /**
     * The payment gateway registry, for blades that need to ask what a gateway can do rather than
     * naming it. See App\Services\Payments\PaymentGatewayManager.
     */
    function payment_gateways(): PaymentGatewayManager
    {
        return app(PaymentGatewayManager::class);
    }
}

if (! function_exists('is_demo_mode')) {
    /**
     * Check if the current session is in demo mode
     * Demo mode restricts certain settings and features
     */
    function is_demo_mode(): bool
    {
        // Demo mode is only available in hosted or testing mode
        if (! config('app.hosted') && ! config('app.is_testing')) {
            return false;
        }

        // Must be authenticated
        if (! auth()->check()) {
            return false;
        }

        // Check if the user is the demo user
        return auth()->user()->email === DemoService::DEMO_EMAIL;
    }
}

if (! function_exists('can_self_update')) {
    /**
     * Whether the self-updater UI/route is available to the given user.
     *
     * Disabled on nexus (eventschedule.com deploys via git/CI) and in testing.
     * On a multi-tenant self-hosted SaaS (hosted) it is operator-only (admin),
     * so a tenant can't trigger a global update. On a plain selfhost it is the
     * install's admins too, because with ALLOW_REGISTRATION on "any signed-in
     * account" is anyone who signs up, and the update replaces the app's files
     * and runs migrate --force. An install with no admin at all (its first
     * account predates the automatic admin flag, issue #106) keeps the old rule,
     * any signed-in account, or nobody could update it from the app.
     */
    function can_self_update(?User $user = null): bool
    {
        if (config('app.is_nexus') || config('app.is_testing')) {
            return false;
        }

        if (! config('app.hosted') && ! User::where('is_admin', true)->exists()) {
            return true; // plain selfhost with no admin - any authenticated user
        }

        return (bool) ($user ?? auth()->user())?->isAdmin(); // admin only
    }
}

if (! function_exists('is_demo_role')) {
    /**
     * Check if a given role is the demo role
     * Used to block certain operations (like sending emails) for the demo account
     */
    function is_demo_role(?Role $role): bool
    {
        if (! $role) {
            return false;
        }

        // Demo role check is only relevant in hosted or testing mode
        if (! config('app.hosted') && ! config('app.is_testing')) {
            return false;
        }

        // Deliberately reads the relation rather than caching a resolved demo user id. Eloquent
        // already memoizes $role->user per model instance, so the hot path (one schedule per guest
        // page) costs one query either way, and every id-caching variant tried here went stale the
        // moment a demo user was created after the first lookup.
        return $role->subdomain === DemoService::DEMO_ROLE_SUBDOMAIN
            || ($role->user && $role->user->email === DemoService::DEMO_EMAIL);
    }
}

if (! function_exists('accent_contrast_color')) {
    /**
     * Get contrasting text color (black or white) for an accent color background
     */
    function accent_contrast_color(?string $accentColor): string
    {
        $color = $accentColor ?? '#4E81FA';

        return ColorUtils::getContrastColor($color);
    }
}

if (! function_exists('css_url')) {
    /**
     * A URL to print inside CSS url("...") or url('...'), in a <style> block or a style=""
     * attribute, where Blade's escaping is not enough.
     *
     * Inside <style> no entity is decoded, but a raw line break ends a CSS string and whatever
     * follows parses as rules. Inside style="" the browser decodes &#039; before CSS reads it, so
     * an escaped quote still closes the string. So this percent-encodes everything that can end the
     * string, the url() or the style around it: a backslash, both quotes, both parentheses, < and >,
     * whitespace and control characters. Anything else, % included, is left alone, so an app URL or
     * an already-encoded one reads exactly as before.
     */
    function css_url(?string $url): string
    {
        return preg_replace_callback(
            '/[\\\\"\'()<>\s\x00-\x1F\x7F]/',
            fn (array $match) => rawurlencode($match[0]),
            (string) $url
        ) ?? '';
    }
}

if (! function_exists('get_use_24_hour_time')) {
    /**
     * The clock a page is written in for whoever is looking at it: uses_24_hour_time() for the
     * signed-in person.
     */
    function get_use_24_hour_time(?object $role): bool
    {
        return uses_24_hour_time(auth()->user(), $role);
    }
}

if (! function_exists('uses_24_hour_time')) {
    /**
     * The one rule for 24 or 12 hours: what the person chose, or else what the schedule says, or
     * else what its time zone (the person's where there is no one schedule) is used to. Never a
     * plain "12 hours because nobody said": a month of several schedules did that, and read
     * "8 PM" above a list that read "20:00".
     */
    function uses_24_hour_time(?User $user, ?object $role): bool
    {
        return (bool) ($user?->use_24_hour_time
            ?? $role?->use_24_hour_time
            ?? detect_24_hour_time($role?->timezone ?: $user?->timezone, $role?->language_code ?: $user?->language_code));
    }
}

if (! function_exists('detect_24_hour_time')) {
    /**
     * Auto-detect 24-hour time preference based on timezone.
     * Europe/Asia/Africa timezones return true.
     * America timezones return false.
     * Unknown returns null.
     */
    function detect_24_hour_time(?string $timezone, ?string $locale): ?bool
    {
        if ($timezone) {
            $prefix = explode('/', $timezone)[0] ?? '';
            if (in_array($prefix, ['Europe', 'Asia', 'Africa'])) {
                return true;
            }
            if ($prefix === 'America') {
                return false;
            }
        }

        return null;
    }
}

if (! function_exists('custom_domain_url')) {
    /**
     * Rewrite a URL to use the custom domain if the current request is via one.
     * Used for URLs passed to external services (e.g. Stripe) that bypass the middleware.
     */
    function custom_domain_url(string $url): string
    {
        $customDomainHost = request()->attributes->get('custom_domain_host');
        if (! $customDomainHost) {
            return $url;
        }
        $subdomain = request()->attributes->get('custom_domain_subdomain');
        $baseDomain = _base_domain();
        $url = str_replace("https://{$subdomain}.{$baseDomain}", "https://{$customDomainHost}", $url);
        $url = str_replace("https://app.{$baseDomain}", "https://{$customDomainHost}", $url);

        return $url;
    }
}

if (! function_exists('get_sub_audience_blog')) {
    /**
     * Get a blog post for a sub-audience by slug
     * Returns null if no matching blog post exists
     *
     * @param  string  $slug  The blog post slug (e.g., 'for-solo-artists')
     */
    function get_sub_audience_blog(string $slug): ?BlogPost
    {
        // Cache for 5 minutes to avoid repeated queries
        return Cache::remember(
            'sub_audience_blog_'.$slug,
            300,
            function () use ($slug) {
                // A post kept out of the index is not linked from a marketing page.
                return BlogPost::listed()
                    ->where('slug', $slug)
                    ->first();
            }
        );
    }
}

if (! function_exists('get_sub_audience_info')) {
    /**
     * Get sub-audience info for a blog post by slug
     * Returns info about the parent audience and sub-audience if the slug matches
     *
     * @param  string  $slug  The blog post slug (e.g., 'for-solo-artists')
     * @return object|null Returns object with parent_page, parent_title, sub_audience_name, icon_color, or null if not found
     */
    function get_sub_audience_info(string $slug): ?object
    {
        $subAudiences = config('sub_audiences', []);

        foreach ($subAudiences as $audienceKey => $audience) {
            foreach ($audience['sub_audiences'] as $subKey => $subAudience) {
                if ($subAudience['slug'] === $slug) {
                    return (object) [
                        'parent_page' => $audience['page'],
                        'parent_title' => $audience['title'],
                        'sub_audience_name' => $subAudience['name'],
                        'icon_color' => $subAudience['icon_color'],
                    ];
                }
            }
        }

        return null;
    }
}

if (! function_exists('public_registration_enabled')) {
    /**
     * Whether anyone may create an account on this install.
     *
     * Hosted (and self-hosted SaaS) installs are always open. A plain selfhost is
     * single-user by default - the first account is the instance admin - and only
     * accepts further sign-ups when the operator sets ALLOW_REGISTRATION=true.
     * Every account-creation path (sign-up form, API register, the guest-submit
     * account step, Google OAuth) gates on this.
     */
    function public_registration_enabled(): bool
    {
        return (bool) config('app.hosted') || (bool) config('app.allow_registration');
    }
}

if (! function_exists('facebook_login_enabled')) {
    /**
     * Whether "Continue with Facebook" is offered on this install.
     *
     * The single switch for every Facebook Login surface: the login and sign-up buttons, the
     * Settings panel and its sidebar link, the set-password re-auth button, and the auth.facebook*
     * routes themselves (which 404 when this is false). Both values are required - an ID without
     * its secret would render a button whose callback can only fail.
     */
    function facebook_login_enabled(): bool
    {
        return filled(config('services.facebook.client_id'))
            && filled(config('services.facebook.client_secret'));
    }
}

if (! function_exists('outlook_sync_enabled')) {
    /**
     * Whether this install can sync with Outlook / Microsoft 365 (an Azure app's client id and
     * secret are set).
     *
     * Env-only, so it is safe in edge-cached marketing HTML. Every claim of Outlook SYNC asks it:
     * the marketing pages, the user guide and the Settings and schedule form panels. The "Add to
     * Outlook" links beside an event are not the integration (a link to Outlook's own compose page,
     * or the .ics) and never ask it.
     */
    function outlook_sync_enabled(): bool
    {
        return filled(config('services.microsoft.client_id'))
            && filled(config('services.microsoft.client_secret'));
    }
}

if (! function_exists('outlook_sync_offered')) {
    /**
     * Whether the admin portal shows the Outlook panels: when the install can sync, and on a
     * selfhost install, where the panel says how to set it up. On hosted with no Azure app the
     * panels are hidden: a "not configured on this server" notice is nothing a customer can act on.
     */
    function outlook_sync_offered(): bool
    {
        return outlook_sync_enabled() || ! config('app.hosted');
    }
}

if (! function_exists('selfhost_needs_setup')) {
    /**
     * Whether a selfhosted install still needs the first-run setup wizard.
     *
     * Returns true when selfhost is not yet configured: APP_URL is blank, or APP_URL is
     * set but the database has no `users` table (migrations never ran / were wiped). The
     * setup wizard is the sign-up page, which keys off this so a failed or partial setup
     * stays recoverable instead of locking the user out. Always false in hosted/testing
     * mode. Result is memoized per worker process so the schema check runs at most once.
     */
    function selfhost_needs_setup(): bool
    {
        if (config('app.hosted') || config('app.is_testing')) {
            return false;
        }

        if (empty(config('app.url'))) {
            return true; // fresh install, no DB query needed
        }

        // APP_URL is set, which only happens after a successful migrate, so only treat
        // this as "needs setup" when we can CONFIRM the schema is gone.
        static $needsSetup = null;
        if ($needsSetup === null) {
            try {
                $needsSetup = ! Schema::hasTable('users');
            } catch (Throwable $e) {
                // Connection error with APP_URL set means a transient DB outage on an
                // already-configured install, not a fresh install. Return false so a DB
                // blip does not redirect all traffic to (and expose) the setup wizard;
                // the normal error surfaces instead. Blanking APP_URL still recovers the
                // wizard for a genuine reconfigure.
                $needsSetup = false;
            }
        }

        return $needsSetup;
    }
}
