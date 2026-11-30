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
 * 'admin' is the schedule admin page on HtmlSnapshotTest::buildAdminFixture(), which gives every
 * tab something to show (S2.4); flat path routing, written to its own directory.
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

    // HtmlSnapshotTest::buildAdminFixture(): the schedule admin page with something on every tab.
    'admin' => function (array $f): array {
        $talent = $f['talent']->subdomain;
        $venue = $f['venue']->subdomain;
        $curator = $f['curator']->subdomain;
        $type = UrlUtils::encodeId($f['appointmentType']->id);

        $pages = [];
        $tabs = ['schedule', 'availability', 'requests', 'followers', 'team', 'plan', 'videos', 'participants',
            'promoters', 'seating', 'templates', 'feeds', 'appointments', 'vendor-map'];
        foreach (['owner', 'admin', 'viewer'] as $who) {
            foreach ($tabs as $tab) {
                $pages[] = ["talent-{$tab}-as-{$who}", "/{$talent}/{$tab}", $who];
            }
        }
        foreach (['owner', 'viewer'] as $who) {
            $pages[] = ["talent-schedule-graphic-as-{$who}", "/{$talent}/schedule?graphic=1&month=7&year=2026", $who];
            $pages[] = ["talent-participants-searched-as-{$who}", "/{$talent}/participants?sort=name&q=b&hidden=1", $who];
        }
        foreach (['owner', 'viewer'] as $who) {
            $pages[] = ["talent-participants-by-contact-as-{$who}", "/{$talent}/participants?q=keeper", $who];
        }
        $pages[] = ['talent-schedule-august-as-owner', "/{$talent}/schedule?month=8&year=2027", 'owner'];
        $pages[] = ['talent-schedule-bad-month-as-owner', "/{$talent}/schedule?month=13&year=99999", 'owner'];
        $pages[] = ['talent-availability-august-as-viewer', "/{$talent}/availability?month=8&year=2027", 'viewer'];
        $pages[] = ['talent-team-sorted-as-owner', "/{$talent}/team?sort_by=email&sort_dir=desc", 'owner'];
        $pages[] = ['talent-schedule-team-sort-as-owner', "/{$talent}/schedule?sort_by=email&sort_dir=desc", 'owner'];
        $pages[] = ['talent-team-by-name-as-owner', "/{$talent}/team?sort_by=name&sort_dir=asc", 'owner'];
        $pages[] = ['talent-team-by-name-desc-as-owner', "/{$talent}/team?sort_by=name&sort_dir=desc", 'owner'];
        $pages[] = ['talent-team-bad-sort-as-owner', "/{$talent}/team?sort_by=id&sort_dir=desc", 'owner'];
        $pages[] = ['talent-followers-sorted-as-owner', "/{$talent}/followers?sort_by=name&sort_dir=asc", 'owner'];
        $pages[] = ['talent-followers-bad-sort-as-owner', "/{$talent}/followers?sort_by=password&sort_dir=up", 'owner'];
        $pages[] = ['talent-followers-page-2-as-owner', "/{$talent}/followers?page=2", 'owner'];
        $pages[] = ['talent-participants-by-last-as-owner', "/{$talent}/participants?sort=last&page=1", 'owner'];
        $pages[] = ['talent-participants-bad-sort-as-owner', "/{$talent}/participants?sort=nope&page=0", 'owner'];
        $pages[] = ['talent-appointments-editing-as-owner', "/{$talent}/appointments?edit={$type}", 'owner'];
        foreach (['pending', 'past', 'cancelled'] as $filter) {
            $pages[] = ["talent-appointments-{$filter}-as-owner", "/{$talent}/appointments?filter={$filter}", 'owner'];
        }

        foreach (['schedule', 'availability', 'requests', 'videos', 'seating', 'vendor-map', 'feeds'] as $tab) {
            $pages[] = ["venue-{$tab}-as-owner", "/{$venue}/{$tab}", 'owner'];
            $pages[] = ["curator-{$tab}-as-owner", "/{$curator}/{$tab}", 'owner'];
        }
        $pages[] = ['curator-schedule-as-viewer', "/{$curator}/schedule", 'viewer'];
        $pages[] = ['venue-schedule-graphic-as-owner', "/{$venue}/schedule?graphic=1&month=7&year=2026", 'owner'];
        $pages[] = ['curator-schedule-graphic-as-owner', "/{$curator}/schedule?graphic=1&month=7&year=2026", 'owner'];

        $pages[] = ['empty-schedule-as-owner', '/snapempty/schedule', 'owner'];
        $pages[] = ['empty-schedule-as-viewer', '/snapempty/schedule', 'viewer'];
        $pages[] = ['unclaimed-schedule-as-owner', '/snapunclaimed/schedule', 'owner'];
        $pages[] = ['talent-schedule-as-stranger', "/{$talent}/schedule", 'follower'];

        // The guest page before S2.5 moves it (docs/REFACTOR_PLAN.md): the trailing slash, the
        // ticket and RSVP embeds, ?graphic= for a visitor, an unclaimed, an empty and a second
        // talent schedule, and the event pages a team member and a follower see.
        $pages[] = ['event-gala-embed-tickets', "/{$talent}/{$f['events']['gala']->slug}?embed=true&tickets=true", 'guest'];
        $pages[] = ['event-concert-embed-rsvp', "/{$talent}/{$f['events']['concert']->slug}?embed=true&rsvp=true", 'guest'];
        $pages[] = ['guest-talent-graphic-as-guest', "/{$talent}?graphic=true", 'guest'];
        $pages[] = ['guest-unclaimed', '/snapunclaimed', 'guest'];
        $pages[] = ['guest-empty', '/snapempty', 'guest'];
        $pages[] = ['guest-band', '/snapband', 'guest'];
        $pages[] = ['event-past-as-follower', "/{$talent}/{$f['events']['past']->slug}", 'follower'];
        $pages[] = ['guest-venue-embed', "/{$venue}?embed=true", 'guest'];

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

        // S2.5's variants on the subdomain host.
        $pages[] = ['hosted-event-gala-embed-tickets', "{$talent}/{$events['gala']->slug}?embed=true&tickets=true", 'guest'];
        $pages[] = ['hosted-guest-talent-graphic', "{$talent}/?graphic=true", 'owner'];
        $pages[] = ['hosted-guest-unclaimed', "http://snapunclaimed.{$base}/", 'guest'];
        $pages[] = ['hosted-guest-talent-past', "{$talent}/?past=true", 'guest'];

        return $pages;
    },
];
