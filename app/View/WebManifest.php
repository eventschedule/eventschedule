<?php

namespace App\View;

use App\Models\Role;
use App\View\Schedules\ScheduleLook;
use Illuminate\Support\Str;

/**
 * The web app manifest: a schedule's own on its guest pages, the platform's on its own
 * (SiteFileController::manifest() says why there are two).
 */
final class WebManifest
{
    /**
     * The manifest for one schedule's guest portal, or null where the schedule has no guest page.
     *
     * start_url and scope are relative so the same document works on all three URL shapes
     * without knowing which it is on: resolved against the manifest's own URL they give "/" on a
     * subdomain and on a custom domain, and "/{subdomain}/" on a path-routed selfhost install.
     * An absolute URL would have to be rewritten per host, and ResolveCustomDomain only rewrites
     * text/html and application/json bodies - not application/manifest+json.
     */
    public static function forSchedule(string $subdomain): ?array
    {
        // Filtered like its siblings in this route group: SitemapController uses
        // claimed()->where('is_deleted', false) and RoleGuestController::viewGuest redirects an
        // unclaimed schedule away. Unfiltered, a placeholder a curator created - which has no
        // guest page at all - still answered 200 with its name and logo URL, cached publicly
        // for an hour and enumerable by subdomain.
        $role = Role::subdomain($subdomain)
            ->claimed()
            ->where('is_deleted', false)
            ->first();

        if (! $role) {
            return null;
        }

        $name = $role->translatedName() ?: $subdomain;

        $themeColor = (new ScheduleLook($role))->manifestThemeColor();

        $manifest = [
            'name' => $name,
            'short_name' => Str::limit($name, 12, ''),
            'start_url' => './',
            'scope' => './',
            // Advertised but deliberately NOT installable. Chrome only offers an install, and
            // only mints a WebAPK, when the effective display mode is fullscreen, standalone,
            // minimal-ui or window-controls-overlay - and it resolves that from the first
            // supported entry in display_override BEFORE it looks at display. 'browser' there
            // fails the check, so no home-screen app is created, which is what actually matters:
            // a WebAPK claims every link on the host and shows its launch splash before the page.
            // Chrome's plain "Add to Home screen" shortcut still works and opens in a tab.
            //
            // display stays 'standalone' because Safari ignores display_override and reads this:
            // iOS only exposes the Push API inside a Home Screen web app, and the ticket
            // confirmation page offers exactly that opt-in (partials/push-optin). Setting
            // display itself to 'browser' would silently kill push for iPhone ticket buyers,
            // and iOS was never the problem - it does no link capturing, which is why the splash
            // only ever showed on Android.
            //
            // Nothing may add another entry to display_override: a 'minimal-ui' in front of this
            // would re-open the hole with display untouched. GuestManifestTest pins both halves.
            'display' => 'standalone',
            'display_override' => ['browser'],
            // The ground a launch splash paints its icon on. That reaches stale Android WebAPKs
            // from before v1.0.124, and new iOS installs, which the display above deliberately
            // still allows. White is what made it read as a blank page that had failed to load,
            // which is how the owner who reported this described it.
            //
            // Unconditional, because the icon standing on it can no longer be ours: every
            // schedule now advertises either its own logo or the neutral mark below. This was
            // briefly gated on the schedule having a logo, since painting OUR mark onto THEIR
            // accent is a stranger artifact than our mark on white - but that gate only ever
            // described the bug rather than fixing it, and it made the change a no-op on exactly
            // the logo-less schedules that were still showing our mark. Removing the possibility
            // is what retires the gate. accent_color is NOT NULL with a '#007bff' default, so it
            // is a colour they chose only when they chose one.
            'background_color' => $themeColor ?: '#ffffff',
            'lang' => $role->language_code,
            'dir' => $role->isRtl() ? 'rtl' : 'ltr',
        ];

        // Omitted rather than defaulted: falling back to our brand blue would tint the mobile
        // address bar on a page that is meant to carry no branding of ours. The matching
        // <meta name="theme-color"> in partials/web-app-manifest.blade.php reads the same
        // accessor, so the tag and this document cannot disagree - they used to.
        if ($themeColor) {
            $manifest['theme_color'] = $themeColor;
        }

        // The schedule's own logo, or a neutral mark - never /images/logo.png, which is the whole
        // bug. ALWAYS present, and that is the fix rather than a detail: an Android WebAPK
        // re-brands itself by re-reading this document on its next update check, so omitting the
        // key is not "no icon". It leaves an install minted while the static manifest was live
        // holding OUR mark with nothing to replace it with, which is how a schedule owner's
        // audience kept seeing our logo full screen for months after that file was deleted. You
        // cannot uninstall an app from someone's home screen remotely, and an Android launch
        // splash always paints something, so the only lever that removes our logo is handing it a
        // different one. A logo-less schedule therefore advertises schedule-icon.png - a plain
        // calendar glyph carrying no wordmark and none of the brand blue.
        //
        // An upload is stored as-is (RoleController::update does no resizing), so its real
        // dimensions are unknown and "any" is the only honest value; schedule-icon.png is ours to
        // generate, so its size is declared exactly. Root-relative for the same reason start_url
        // and scope are relative - resolved against this document's own URL it is same-origin on
        // a subdomain, a custom domain and a path-routed selfhost alike, where asset() would emit
        // the app host and point a tenant's icon off-origin.
        //
        // Do not rely on either entry to prevent an install: Chromium treats "any" as satisfying
        // every size requirement, so the earlier hope here that a browser would "decline to treat
        // the page as installable" was never true. display_override above is what does that, and
        // nothing in this block affects it - GuestManifestTest pins that they stay independent.
        $manifest['icons'] = [
            $role->profile_image_url
                ? [
                    'src' => $role->profile_image_url,
                    'sizes' => 'any',
                    'purpose' => 'any',
                ]
                : [
                    'src' => '/images/schedule-icon.png',
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
        ];

        return $manifest;
    }

    /**
     * The manifest for the platform's own surfaces - the admin portal, and the apex.
     *
     * This is where the Event Schedule identity belongs. On a selfhost or a self-hosted SaaS the
     * install is the operator's, so it carries their name and logo from config, the same way the
     * rest of the app does.
     */
    public static function forPlatform(): array
    {
        $isNexus = config('app.is_nexus');

        return [
            'name' => $isNexus ? 'Event Schedule' : config('app.name'),
            'short_name' => Str::limit($isNexus ? 'Schedule' : config('app.name'), 12, ''),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#4E81FA',
            'icons' => $isNexus
                ? [
                    ['src' => '/images/apple-touch-icon.png', 'sizes' => '180x180', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/images/logo.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/images/logo.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ]
                : [
                    ['src' => config('app.logo_light'), 'sizes' => 'any', 'purpose' => 'any'],
                ],
        ];
    }
}
