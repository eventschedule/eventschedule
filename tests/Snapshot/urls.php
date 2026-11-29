<?php

/*
 * The pages HtmlSnapshotTest captures (docs/REFACTOR_PLAN.md, S0.2), given the fixture it built.
 *
 * Each entry: [slug, url, viewer]. The viewer is a key of $f['users'] or 'guest'. The slug is the
 * file name, so keep it stable: a renamed slug reads as one page gone and another new. Add the
 * pages a step touches before the step starts, so the baseline has them.
 *
 * 'flat' is what every test loads (path routing). 'hosted' is the subdomain group, which only a
 * rebuilt app with IS_HOSTED=true and APP_TESTING=false registers; its urls are absolute.
 */

use App\Utils\UrlUtils;

return [
    'flat' => function (array $f): array {
        $talent = $f['talent']->subdomain;
        $venue = $f['venue']->subdomain;
        $curator = $f['curator']->subdomain;
        $events = $f['events'];

        $pages = [
            // Marketing and docs.
            ['marketing-home', '/', 'guest'],
            ['marketing-pricing', '/pricing', 'guest'],
            ['marketing-compare-eventbrite', '/eventbrite-alternative', 'guest'],
            ['docs-search-index', '/docs/search-index.json', 'guest'],

            // The guest portal (viewGuest and the event page).
            ['guest-talent', "/{$talent}", 'guest'],
            ['guest-talent-as-owner', "/{$talent}", 'owner'],
            ['guest-talent-as-follower', "/{$talent}", 'follower'],
            ['guest-talent-embed', "/{$talent}?embed=true", 'guest'],
            ['guest-talent-graphic', "/{$talent}?graphic=true", 'owner'],
            ['guest-talent-past', "/{$talent}?past=true", 'guest'],
            ['guest-venue', "/{$venue}", 'guest'],
            ['guest-curator', "/{$curator}", 'guest'],
            ['guest-unknown-slug', "/{$talent}/no-such-event", 'guest'],
            ['guest-calendar-json', "/{$talent}/api/calendar-events?month=7&year=2026", 'guest'],
        ];

        foreach (['concert', 'weekly', 'gala', 'secret', 'past', 'draft'] as $key) {
            $pages[] = ["event-{$key}", "/{$talent}/{$events[$key]->slug}", 'guest'];
        }
        $pages[] = ['event-weekly-occurrence', "/{$talent}/{$events['weekly']->slug}?date=2026-07-29", 'guest'];
        $pages[] = ['event-draft-as-owner', "/{$talent}/{$events['draft']->slug}", 'owner'];
        $pages[] = ['event-gala-as-owner', "/{$talent}/{$events['gala']->slug}", 'owner'];

        // The admin portal: every tab, as the owner, an admin member and a viewer.
        $tabs = ['schedule', 'availability', 'requests', 'followers', 'team', 'plan', 'videos', 'participants',
            'promoters', 'seating', 'templates', 'feeds', 'appointments', 'vendor-map'];
        foreach (['owner', 'admin', 'viewer'] as $who) {
            foreach ($tabs as $tab) {
                $pages[] = ["admin-{$tab}-as-{$who}", "/{$talent}/{$tab}", $who];
            }
            $pages[] = ["dashboard-as-{$who}", '/dashboard', $who];
        }
        $pages[] = ['dashboard-calendar-json', '/dashboard/api/calendar-events?month=7&year=2026', 'owner'];
        $pages[] = ['admin-schedule-venue-as-owner', "/{$venue}/schedule", 'owner'];
        $pages[] = ['admin-schedule-curator-as-owner', "/{$curator}/schedule", 'owner'];
        $pages[] = ['admin-requests-venue-as-owner', "/{$venue}/requests", 'owner'];

        // The forms.
        $pages[] = ['schedule-edit-as-owner', "/{$talent}/edit", 'owner'];
        $pages[] = ['event-edit-as-owner', "/{$talent}/edit-event/".UrlUtils::encodeId($events['concert']->id), 'owner'];
        $pages[] = ['event-create-as-owner', "/{$talent}/add-event", 'owner'];

        // Account-wide pages.
        $pages[] = ['sales-as-owner', '/sales', 'owner'];
        $pages[] = ['analytics-as-owner', '/analytics', 'owner'];
        $pages[] = ['settings-as-owner', '/settings', 'owner'];
        $pages[] = ['platform-admin-dashboard', '/admin/dashboard', 'platform'];

        return $pages;
    },

    'hosted' => function (array $f): array {
        $base = parse_url(config('app.url'), PHP_URL_HOST);
        $talent = "http://{$f['talent']->subdomain}.{$base}";
        $events = $f['events'];

        $pages = [
            ['hosted-guest-talent', "{$talent}/", 'guest'],
            ['hosted-guest-talent-no-slash', $talent, 'guest'],
            ['hosted-guest-talent-as-owner', "{$talent}/", 'owner'],
            ['hosted-guest-talent-embed', "{$talent}/?embed=true", 'guest'],
            ['hosted-guest-venue', "http://{$f['venue']->subdomain}.{$base}/", 'guest'],
            ['hosted-guest-curator', "http://{$f['curator']->subdomain}.{$base}/", 'guest'],
            ['hosted-guest-unknown-slug', "{$talent}/no-such-event", 'guest'],
            ['hosted-guest-calendar-json', "{$talent}/api/calendar-events?month=7&year=2026", 'guest'],
            ['hosted-docs-search-index', "http://{$base}/docs/search-index.json", 'guest'],
        ];

        foreach (['concert', 'weekly', 'gala', 'secret', 'past'] as $key) {
            $pages[] = ["hosted-event-{$key}", "{$talent}/{$events[$key]->slug}", 'guest'];
        }

        return $pages;
    },
];
