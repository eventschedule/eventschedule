<?php

use App\Services\ErrorReporting\ErrorReportConsent;
use App\Support\Nexus;

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => 'Event Schedule',

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),
    'cron_secret' => env('APP_CRON_SECRET', ''),

    /*
     * Bearer token for GET /api/internal/growth, the pseudonymous growth payload that
     * `php artisan app:pull-growth` downloads to a dev machine for analysis. Hosted only. Unset, or
     * shorter than GrowthDataController::MIN_TOKEN_LENGTH, and the endpoint answers 404: a weak
     * value disables it rather than guarding it weakly. The same variable in a developer's local
     * .env is what the pull command sends, so one value lives in both places.
     *
     * Trimmed, because a trailing space pasted into the DigitalOcean console would otherwise make
     * every pull read as a token mismatch.
     */
    'growth_data_token' => trim((string) env('GROWTH_DATA_TOKEN', '')),

    // Where app:pull-growth fetches from. `?:` so a present-but-blank variable still gets the default.
    'growth_data_url' => env('GROWTH_DATA_URL') ?: 'https://eventschedule.com',

    /*
     * How stale the scheduler heartbeat may get before /admin raises "scheduler stalled".
     * Both rails write scheduler.last_run_at every tick, so this is many missed ticks rather than
     * one slow one - long enough that a deploy or a long-running command does not cry wolf, short
     * enough that a dead worker is noticed within about the quarter hour.
     *
     * 20 rather than 15 to clear translate_data_lock, which is held for 900 SECONDS - exactly 15
     * minutes. A /translate_data request killed by PHP-FPM or a proxy timeout never runs its
     * finally, so the lock survives its full TTL and every tick in that window takes the "Already
     * running" branch, which deliberately stamps no heartbeat. At 15 the aggregate key ages to
     * exactly the threshold and one killed request raises a false alert. The lock cannot be
     * shortened instead: it has to outlive the whole daily chain, and two requests running that
     * concurrently is far worse than a late warning.
     *
     * `?:` not env()'s second argument: that default only applies to a MISSING key, so an
     * uncommented-but-blank SCHEDULER_STALE_MINUTES= would yield (int) '' === 0 and mark every
     * heartbeat stale forever. Zero is not a valid threshold, so mapping it here is intended.
     *
     * The floor is 16 because translate_data_lock is held for 900 seconds - exactly 15 minutes -
     * and a request killed by a timeout leaves it held for that whole window with no heartbeat
     * stamped behind it. ANY value at or below 15 reintroduces the false alarm this default exists
     * to avoid, so an operator cannot configure their way back into it. It also catches what `?:`
     * cannot: Env::get turns the literal `true` into boolean true, which `?:` keeps and (int) makes
     * 1. This is the ONE place the floor lives; SchedulerHealth::staleMinutes() just reads it.
     */
    'scheduler_stale_minutes' => max(16, (int) (env('SCHEDULER_STALE_MINUTES') ?: 20)),

    /*
     * Which cron rail this process is. schedule:run cannot tell whether it was started by a
     * crontab or by schedule:work on a worker, so the deployment has to say: set SCHEDULER_RAIL=worker
     * on the DigitalOcean worker component. AppController::translateData() hardcodes 'http' for the
     * endpoint rail. Only used for display and per-rail staleness on /admin/queue.
     *
     * `?:` so a blank SCHEDULER_RAIL= does not become the cache key "scheduler.last_run_at." and a
     * nameless row on the Scheduler card.
     */
    'scheduler_rail' => env('SCHEDULER_RAIL') ?: 'cron',

    /*
     * Which rail MUST be alive for scheduled work to count as happening. Empty means "any rail",
     * which is right for a selfhost running one crontab.
     *
     * Set it to 'worker' once a dedicated scheduler container exists. Without it, the HTTP cron
     * keeping the aggregate heartbeat fresh masks a dead worker completely: no banner, no alert.
     * Naming the expectation is what separates "this rail died" from "we switched this rail off on
     * purpose" - the latter happens at the end of every cutover, and inferring it from whether a
     * key looks stale would raise a false alarm for the full week its TTL lasts.
     */
    'scheduler_expected_rail' => env('SCHEDULER_EXPECTED_RAIL'),
    // Browser error reporting. The SDK is served from public/vendor/sentry and told this DSN
    // (partials/sentry-sdk.blade.php). SENTRY_JS_DSN, a Sentry CDN loader URL, is the old way and
    // still overrides it when set.
    //
    // Event Schedule's own project is the default only on eventschedule.com and on an install that
    // opted in with REPORT_ERRORS. Any other install, a selfhosted SaaS running IS_HOSTED among
    // them, reports nowhere unless it names its own SENTRY_BROWSER_DSN: its visitors' errors are
    // not ours to receive (self-hosting terms, "what crosses the line").
    'sentry_browser_dsn' => env('SENTRY_BROWSER_DSN') ?: ((Nexus::claimed(env('IS_NEXUS', false), env('APP_URL')) || ErrorReportConsent::given(env('REPORT_ERRORS')))
        ? 'https://4e1b2792b5e03ba740d7231f4573057c@o4509513336291328.ingest.us.sentry.io/4509513340289024'
        : null),
    'sentry_js_dsn' => env('SENTRY_JS_DSN'),

    'hosted' => (bool) env('IS_HOSTED', false),
    // Selfhost only: lift the single-user restriction so visitors can create accounts.
    // Hosted installs always allow registration. See public_registration_enabled().
    'allow_registration' => (bool) env('ALLOW_REGISTRATION', false),
    'report_errors' => ErrorReportConsent::given(env('REPORT_ERRORS')),
    'report_errors_said' => ErrorReportConsent::isSaid(env('REPORT_ERRORS')),
    'is_testing' => (bool) env('APP_TESTING', false),

    // Force the cookie consent banner on even when nothing else needs it. The banner
    // normally appears only when a consent-gated feature is configured (Google Analytics,
    // ADS_ENABLED, STAY22_ENABLED) - see consent_required(). Turn this on if you want the
    // 30-day UTM attribution cookies, which are written only after a visitor accepts.
    // Leaving it off means a bare install shows no banner and sets no attribution cookies.
    'cookie_consent_banner' => (bool) env('COOKIE_CONSENT_BANNER', false),

    // URLs per child sitemap file. The sitemaps.org limit is 50,000; the default leaves plenty of
    // headroom, including for a schedules page where each schedule also emits its sub-schedules.
    // Tests lower this to exercise pagination without seeding thousands of rows.
    'sitemap_urls_per_file' => (int) env('SITEMAP_URLS_PER_FILE', 10000),

    // The currency this install quotes ITS OWN prices in - plan amounts on the marketing
    // site and the upgrade prompts, and the fallback default for a new event. A super-admin
    // can override it at /admin/settings; this only supplies the starting value.
    //
    // ?: not a second arg: .env.example ships keys present-but-empty and env() returns ''
    // for that, so a default argument would never fire and the symbol would come out blank.
    'platform_currency' => env('PLATFORM_CURRENCY') ?: 'USD',

    // IS_NEXUS counts only on eventschedule.com itself (or a development host): a selfhosted SaaS
    // that sets it does not get the marketing site. See App\Support\Nexus.
    'is_nexus' => Nexus::claimed(env('IS_NEXUS', false), env('APP_URL')),
    // Schedule, event and blog pages one address may open in a minute (App\Http\Middleware\LimitGuestPages).
    // 0 is no limit. It counts only behind DigitalOcean App Platform, which says who the visitor is.
    'guest_pages_per_minute' => (int) env('GUEST_PAGES_PER_MINUTE', Nexus::claimed(env('IS_NEXUS', false), env('APP_URL')) ? 120 : 0),
    // The git commit this deploy was built from. The hosted app spec sets APP_COMMIT to
    // ${_self.COMMIT_HASH}; unset elsewhere. Read only through ReleaseHistory::commit(), which
    // accepts a hex hash and nothing else, so the growth payload can date a deploy to its commit.
    'commit' => env('APP_COMMIT'),
    // The upstream nexus app: receives shared translation suggestions AND federated
    // events. Separate from marketing_url, which operators may point at their own site -
    // anything that must reach the real upstream belongs here, not there.
    'nexus_url' => env('NEXUS_URL', 'https://eventschedule.com'),
    // Where published translation-override files live. Env-overridable so tests
    // never write into storage/app/lang of the working checkout. A relative env
    // value resolves under the app base path; an absolute value is used as-is
    // (e.g. a shared volume on a multi-server deploy).
    'lang_overrides_path' => env('LANG_OVERRIDES_PATH')
        ? (str_starts_with(env('LANG_OVERRIDES_PATH'), DIRECTORY_SEPARATOR) ? env('LANG_OVERRIDES_PATH') : base_path(env('LANG_OVERRIDES_PATH')))
        : storage_path('app/lang'),
    'logo_dark' => env('APP_LOGO_DARK', '/images/dark_logo.png'),
    'logo_light' => env('APP_LOGO_LIGHT', '/images/light_logo.png'),
    'marketing_url' => env('APP_MARKETING_URL', 'https://eventschedule.com'),
    'support_email' => env('SUPPORT_EMAIL', 'contact@eventschedule.com'),

    // Support chat for selfhost admins (App\Services\Support\SelfhostSupport). Off by default:
    // while off the install side is dormant (no route answers, nothing in the sidebar, and no
    // request to the nexus ever), because the published selfhosting terms list every way an
    // install talks to eventschedule.com and this one is not on that list yet.
    'selfhost_support_chat' => (bool) env('SELFHOST_SUPPORT_CHAT', false),
    // The nexus's half: whether eventschedule.com takes those questions
    // (Api\SelfhostSupportController::accepting()). Only read on the nexus, and closed unless
    // SELFHOST_SUPPORT_ACCEPTING=true is set there: it opens when it is launched on purpose.
    'selfhost_support_accepting' => (bool) env('SELFHOST_SUPPORT_ACCEPTING', false),
    'trial_days' => (int) env('TRIAL_DAYS', 7),
    'search_exclude_country' => env('SEARCH_EXCLUDE_COUNTRY', ''),

    // Custom links shown in the admin sidebar (up to 3). A link only appears when
    // both its title and URL are set. Works in both selfhosted and hosted (SaaS) modes.
    'custom_links' => array_values(array_filter([
        ['title' => env('CUSTOM_LINK_1_TITLE', ''), 'url' => env('CUSTOM_LINK_1_URL', '')],
        ['title' => env('CUSTOM_LINK_2_TITLE', ''), 'url' => env('CUSTOM_LINK_2_URL', '')],
        ['title' => env('CUSTOM_LINK_3_TITLE', ''), 'url' => env('CUSTOM_LINK_3_URL', '')],
    ], fn ($link) => ! empty($link['title']) && ! empty($link['url']))),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', ''),

    // APP_URL as .env names it. app.url can be set at run time to the same address without a
    // trailing "/public" (App\Support\SiteAddress); this one never changes.
    'configured_url' => env('APP_URL', ''),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => env('APP_TIMEZONE', 'UTC'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    'event_categories' => [
        1 => 'Art & Culture',
        2 => 'Business Networking',
        3 => 'Community',
        4 => 'Concerts',
        5 => 'Education',
        6 => 'Food & Drink',
        7 => 'Health & Fitness',
        8 => 'Parties & Festivals',
        9 => 'Personal Growth',
        10 => 'Sports',
        11 => 'Spirituality',
        12 => 'Tech',
    ],

    /*
    |--------------------------------------------------------------------------
    | Supported Languages
    |--------------------------------------------------------------------------
    |
    | This array contains all the language codes that are supported by the
    | application. These should correspond to the directories in resources/lang.
    |
    */

    'supported_languages' => [
        'ar' => 'arabic',
        'de' => 'german',
        'en' => 'english',
        'es' => 'spanish',
        'et' => 'estonian',
        'fr' => 'french',
        'he' => 'hebrew',
        'it' => 'italian',
        'nl' => 'dutch',
        'pt' => 'portuguese',
        'pt-PT' => 'portuguese_portugal',
        'ro' => 'romanian',
        'ru' => 'russian',
        'tr' => 'turkish',
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Portal Palettes
    |--------------------------------------------------------------------------
    |
    | The six --ap-* palettes, ported from the Flutter client's InTheme design
    | system: [name, brightness, page ground, card surface]. The last two are the
    | two-tone swatch shown in the picker, not the palette itself.
    |
    | This is the source for the NAMES: both pickers that offer them (the sidebar
    | footer's theme popover and the Appearance tab in profile settings) and the
    | allow-list the pre-paint script validates a stored choice against
    | (partials/theme-script.blade.php) all read it, so none of them can drift.
    |
    | What is NOT derived from here, and must be added by hand for a new palette:
    | the data-theme block in resources/css/app.css that defines its tokens, the
    | fallback copy in resources/css/marketing-app.css, and the variant_<name>
    | key in every language file under resources/lang.
    |
    */

    'ap_palettes' => [
        ['sand', 'light', '#F6F4EF', '#FFFFFF'],
        ['mist', 'light', '#ECEEF2', '#FFFFFF'],
        ['paper', 'light', '#FFFFFF', '#FAFAF9'],
        ['espresso', 'dark', '#15140F', '#1F1E18'],
        ['midnight', 'dark', '#0F1115', '#181B21'],
        ['carbon', 'dark', '#000000', '#0E0E0E'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Theme mode glyphs
    |--------------------------------------------------------------------------
    |
    | Sun / moon / monitor, as bare SVG path data on a 24x24 viewBox. Two views
    | draw these and they must not drift: components/theme-picker.blade.php puts
    | one above each mode's label, and layouts/sidebar-footer.blade.php ships all
    | three inside its popover trigger with two hidden, so the trigger's glyph can
    | track the active mode without building SVG in JS.
    |
    | The keys are the mode values themselves - they are what lands in the
    | `theme` localStorage key and what setTheme() is called with.
    |
    */

    'ap_theme_mode_icons' => [
        'light' => 'M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z',
        'dark' => 'M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z',
        'system' => 'M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
    ],

    /*
    |--------------------------------------------------------------------------
    | Maximum Sponsors
    |--------------------------------------------------------------------------
    |
    | The number of sponsor/partner logos that can be added to a schedule or to
    | an individual event. Referenced by the server-side caps, the admin editors
    | and the "maximum reached" message, so it only needs changing here.
    |
    */

    'max_sponsors' => 50,

    /*
    |--------------------------------------------------------------------------
    | Maximum Gallery Photos
    |--------------------------------------------------------------------------
    |
    | How many photos an organizer's gallery can hold, per event and on the
    | schedule itself (a Pro feature). Enforced when the gallery is saved
    | (GalleryUtils::sync()) and shown by the admin editor's counter.
    |
    */

    'max_gallery_images' => (int) env('MAX_GALLERY_IMAGES', 50),

    /*
    |--------------------------------------------------------------------------
    | Maximum Tickets Per Order
    |--------------------------------------------------------------------------
    |
    | How long the guest quantity dropdown gets when a ticket has no "Max Per
    | Order" of its own. A convenience bound on the picker, not a purchase
    | limit: checkout only enforces the ticket's own max_per_order and its
    | remaining stock. Read by Ticket::toData() and by the guest ticket form.
    |
    | ?: rather than a second argument, and clamped: env() returns '' for a key
    | that is present but empty, so a default argument never fires and (int) ''
    | would be 0 - which reads through to "Sold Out" on every ticket of every
    | event. The upper bound keeps a fat-fingered value from rendering tens of
    | thousands of <option> nodes per row.
    |
    */

    'max_tickets_per_order' => min(100, max(1, (int) (env('MAX_TICKETS_PER_ORDER') ?: 20))),

];
