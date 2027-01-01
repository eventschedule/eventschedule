<?php

use App\Services\Ai\GeminiClient;
use App\Services\Ai\ImageGenerator;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'ai' => [
        'text_provider' => env('AI_TEXT_PROVIDER', 'gemini'),
        'image_provider' => env('AI_IMAGE_PROVIDER', 'openai'),
        'graphic_models' => [
            'gemini-3-flash-preview' => ['name' => 'Gemini 3 Flash', 'provider' => 'gemini', 'badge' => 'balanced'],
        ],
    ],

    // The venue map on a schedule's guest page (App\Services\Venues\VenueMap). Two addresses.
    // geocoder_url is the address search that places a venue's pin (asked from this server, a few
    // venues a minute): it alone switches the feature on, and unset there is no map at all.
    // tile_url is where a visitor's browser fetches street images once they have asked for them:
    // unset, the map is pins on a plain ground. A key the search wants in its query string may be
    // part of geocoder_url (it is carried into every request). OpenStreetMap's own, for
    // an install that wants them: https://nominatim.openstreetmap.org/search and
    // https://tile.openstreetmap.org/{z}/{x}/{y}.png (both have usage policies; see the selfhost
    // guide). Never Google's coordinates: its terms allow those only on a Google map.
    'map' => [
        'geocoder_url' => env('MAP_GEOCODER_URL') ?: null,
        'tile_url' => env('MAP_TILE_URL') ?: null,
        // The credit on the map, and where it leads. The pins' positions are the search
        // service's data, so the credit is shown with or without street images.
        'attribution' => env('MAP_ATTRIBUTION') ?: '© OpenStreetMap contributors',
        'attribution_url' => env('MAP_ATTRIBUTION_URL') ?: 'https://www.openstreetmap.org/copyright',
    ],

    // Read-only Search Console for `php artisan app:pull-search-console`, run on a developer's
    // machine (App\Services\Growth\SearchConsole). The credentials are a service account's JSON key, raw or
    // base64; the property is how Search Console names the site. ?: because .env.example ships both
    // blank, and a default argument would not fire for a blank value.
    'search_console' => [
        'credentials' => env('SEARCH_CONSOLE_CREDENTIALS'),
        'property' => env('SEARCH_CONSOLE_PROPERTY') ?: 'sc-domain:eventschedule.com',
    ],

    'google' => [
        'backend' => env('BACKEND_GOOGLE_KEY'),
        'maps' => env('MAPS_API_KEY'),
        'analytics' => env('ANALYTICS_ID'),
        'gemini_key' => env('GEMINI_API_KEY'),
        // ?: because .env.example ships these empty; a default argument would not fire and
        // the model name would be sent to the API blank. Same reason as the plan prices below.
        'gemini_translation_model' => env('GEMINI_TRANSLATION_MODEL') ?: GeminiClient::DEFAULT_MODEL,
        'gemini_content_model' => env('GEMINI_CONTENT_MODEL') ?: GeminiClient::DEFAULT_MODEL,
        // The blog's writer (App\Services\Blog\BlogWriter) alone: it follows a long brief, and a newer
        // model kept every rule where the content model needed a second attempt. Empty: the content model.
        'gemini_blog_model' => env('GEMINI_BLOG_MODEL') ?: null,
        'gemini_image_model' => env('GEMINI_IMAGE_MODEL') ?: ImageGenerator::DEFAULT_MODEL,
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'webhook_secret' => env('GOOGLE_WEBHOOK_SECRET'),

        // Google Wallet passes ("Add to Google Wallet" on a ticket). Unset = the feature is off and
        // nothing is ever sent to Google; see App\Services\Wallet\GoogleWalletService::isConfigured().
        //
        // wallet_service_account holds EITHER an absolute path to the service-account JSON key file
        // (the selfhost shape) OR the base64-encoded JSON itself, because hosted production config is
        // the DigitalOcean app spec and it has no writable file mount to point a path at.
        //
        // wallet_id_prefix namespaces the class and object IDs this install creates. Google can never
        // delete a class or an object, so two installs sharing one issuer account and one prefix would
        // collide permanently - give staging its own.
        'wallet_issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        'wallet_service_account' => env('GOOGLE_WALLET_SERVICE_ACCOUNT'),
        'wallet_id_prefix' => env('GOOGLE_WALLET_ID_PREFIX') ?: 'es',
    ],

    // Apple Wallet passes ("Add to Apple Wallet" on a ticket, a signed .pkpass file). Unset = the
    // feature is off: no button, no link in an email, and the pass address answers 404; see
    // App\Services\Wallet\AppleWalletService::isConfigured(). Nothing is ever sent to Apple: the
    // pass is a file the buyer's device opens, and it carries no web service for live updates.
    //
    // wallet_certificate holds the Pass Type ID certificate WITH its private key, as EITHER an
    // absolute path to the .p12 (or a PEM file holding both) OR that file base64-encoded, because
    // hosted production config is the DigitalOcean app spec and it has no writable file mount.
    // wallet_wwdr overrides the Apple WWDR G4 intermediate the repository ships
    // (resources/wallet/AppleWWDRCAG4.pem). Setup: docs/APPLE_WALLET_SETUP.md.
    'apple' => [
        'wallet_pass_type_id' => env('APPLE_WALLET_PASS_TYPE_ID'),
        'wallet_team_id' => env('APPLE_WALLET_TEAM_ID'),
        'wallet_certificate' => env('APPLE_WALLET_CERTIFICATE'),
        'wallet_certificate_password' => env('APPLE_WALLET_CERTIFICATE_PASSWORD'),
        'wallet_wwdr' => env('APPLE_WALLET_WWDR_CERTIFICATE'),
    ],

    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
        'redirect' => env('MICROSOFT_REDIRECT_URI'),
        'tenant' => env('MICROSOFT_TENANT', 'common'),
        'webhook_secret' => env('MICROSOFT_WEBHOOK_SECRET'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'stripe_platform' => [
        'key' => env('STRIPE_PLATFORM_KEY'),
        'secret' => env('STRIPE_PLATFORM_SECRET'),
        'webhook_secret' => env('STRIPE_PLATFORM_WEBHOOK_SECRET'),
        'price_monthly' => env('STRIPE_PRICE_MONTHLY'),
        'price_yearly' => env('STRIPE_PRICE_YEARLY'),
        // ?: not a second arg: .env.example ships these present-but-empty, and env() returns
        // '' for that, so a default argument never fires and (int) '' prices the plan at $0.
        'price_monthly_amount' => env('STRIPE_PRICE_MONTHLY_AMOUNT') ?: '5',
        'price_yearly_amount' => env('STRIPE_PRICE_YEARLY_AMOUNT') ?: '50',
        'enterprise_price_monthly' => env('STRIPE_ENTERPRISE_PRICE_MONTHLY'),
        'enterprise_price_yearly' => env('STRIPE_ENTERPRISE_PRICE_YEARLY'),
        'enterprise_price_monthly_amount' => env('STRIPE_ENTERPRISE_PRICE_MONTHLY_AMOUNT') ?: '15',
        'enterprise_price_yearly_amount' => env('STRIPE_ENTERPRISE_PRICE_YEARLY_AMOUNT') ?: '150',
    ],

    'invoiceninja' => [
        'api_key' => env('INVOICENINJA_API_KEY'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM_NUMBER'),
        // A Twilio Verify service (VA...), which texts the codes to +1 numbers (PhoneCodeService).
        'verify_sid' => env('TWILIO_VERIFY_SID'),
    ],

    'onesignal' => [
        'app_id' => env('ONESIGNAL_APP_ID'),
        'rest_api_key' => env('ONESIGNAL_REST_API_KEY'),
        // Optional: required only for legacy macOS Safari web push.
        'safari_web_id' => env('ONESIGNAL_SAFARI_WEB_ID'),
    ],

    'digitalocean' => [
        'api_token' => env('DO_API_TOKEN'),
        'app_id' => env('DO_APP_ID'),
        'app_hostname' => env('DO_APP_HOSTNAME'),
    ],

    // Facebook Login ("Continue with Facebook" on the login and sign-up pages, plus a Facebook
    // panel in Settings). Separate from 'meta' below, which is Boost's Marketing API app. Every
    // surface gates on facebook_login_enabled(), which needs BOTH values: unset = no Facebook UI
    // anywhere and the auth.facebook* routes 404. Setup: /docs/saas#facebook-login.
    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'translation_model' => env('OPENAI_TRANSLATION_MODEL') ?: 'gpt-6-luna',
        'content_model' => env('OPENAI_CONTENT_MODEL') ?: 'gpt-6.2-sol',
        'image_model' => env('OPENAI_IMAGE_MODEL') ?: 'gpt-image-2.6-flare',
    ],

    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'access_token' => env('META_ACCESS_TOKEN'),
        'ad_account_id' => env('META_AD_ACCOUNT_ID'),
        'pixel_id' => env('META_PIXEL_ID'),
        'markup_rate' => env('META_MARKUP_RATE', 0.20),
        'min_budget' => env('META_MIN_BUDGET', 10.00),
        'max_budget' => env('META_MAX_BUDGET', 1000.00),
        'boost_default_limit' => env('META_BOOST_DEFAULT_LIMIT', 10.00),
        'default_currency' => env('META_DEFAULT_CURRENCY', 'USD'),
        'api_version' => env('META_API_VERSION', 'v21.0'),
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
        'max_concurrent_boosts' => env('META_MAX_CONCURRENT_BOOSTS', 3),
        'page_id' => env('META_PAGE_ID'),
        // Boost partners. The platform's Meta Business (a partner shares its ad account and Page
        // with it), the system user whose token is META_ACCESS_TOKEN, and the Facebook Login for
        // Business configuration a partner can connect with instead (hidden until it is set).
        'business_id' => env('META_BUSINESS_ID'),
        'system_user_id' => env('META_SYSTEM_USER_ID'),
        'login_config_id' => env('META_LOGIN_CONFIG_ID'),
        'partners_enabled' => env('BOOST_PARTNERS_ENABLED', false),
    ],

];
