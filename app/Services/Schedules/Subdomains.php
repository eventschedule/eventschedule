<?php

namespace App\Services\Schedules;

use App\Models\Role;
use App\Services\Ai\Translator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A schedule's address: the names it may not take (RESERVED_SUBDOMAINS), how a name becomes one
 * (cleanSubdomain(): the caller's English, then a translation asked as a name, then romanization,
 * then random), whether a name is already clean, the shortest free start a new schedule takes
 * (generateSubdomain()), the name a schedule takes when it gives its own up (releasedSubdomain()),
 * and the approve lists that follow a name changing hands. Moved verbatim from App\Models\Role
 * (REFACTOR_PLAN.md P-B); callers call its statics, or build it with the schedule for
 * releasedSubdomain(), and every reader of the reserved list reads it here.
 */
final class Subdomains
{
    public function __construct(private Role $role) {}

    /**
     * Names a schedule may not take, because an app route or a robots.txt rule already owns
     * the path. Extracted from cleanSubdomain() so the admin rename can REJECT one with a
     * message instead of silently substituting Str::random(8) the way cleanSubdomain() must
     * for an owner. One list, two policies.
     */
    public const RESERVED_SUBDOMAINS = [
        'eventschedule',
        'event',
        'events',
        'admin',
        'schedule',
        'availability',
        'requests',
        'profile',
        'followers',
        'following',
        'team',
        'plan',
        'home',
        'privacy',
        'terms',
        'terms-of-service',
        'cookie-policy',
        'register',
        'venues',
        'profile',
        'view',
        'edit',
        'sign_up',
        'login',
        'logout',
        'app',
        'www',
        'dev',
        'contact',
        'info',
        'blog',
        'docs',
        'api',
        'faq',
        'demo',
        'getting-started',
        'thenightowls',
        'marketing',
        'features',
        'pricing',
        'about',
        'ticketing',
        // Disallowed in robots.txt or owned by an app route, so a schedule holding one of these would
        // have its own pages de-indexed (selfhost serves tenants from the same path space).
        'appointment',
        'appointments',
        'checkout',
        'payments',
        'settings',
        'promo',
        'promotions',
        'boost',
        // Owned by the public ownership-handover route, which is registered ahead of
        // the selfhost /{subdomain} catch-all and would shadow this schedule's pages.
        'schedule-transfer',
        // Owned by the public audience confirm/unsubscribe routes (/sub/c, /sub/u), registered
        // ahead of the selfhost /{subdomain} catch-all for the same reason as the above.
        'sub',
        // Owned by the static map image route (/map-image/{id}), which selfhost registers ahead of
        // its /{subdomain}/... routes: it would take every two-segment path of a schedule by that
        // name - its sub-schedule pages, its events' short links, its sitemap.
        'map-image',
        // Owned by the YouTube thumbnail proxy (/yt-thumb/{id}), for the same reason as map-image.
        'yt-thumb',
        // Every other literal first segment of a route outside a schedule's own address, on
        // either kind of install. Selfhost serves a schedule at /{subdomain}/..., in the same path
        // space, so a schedule with one of these names lost pages to the route: /new/{type} took
        // /new/{slug}, and /feedback/{event_id}/{secret} every event of a schedule called
        // "feedback". Hosted serves schedules by host and never meets them, but this is one list:
        // a schedule moves between installs by backup, and a restore rebuilds a reserved name.
        // ReservedSubdomainRoutesTest reads the route tables and fails on a word missing here.
        'accelevents-alternative',
        'accessibility',
        'add-to-calendar-generator',
        'addevent-alternative',
        'admin-edit-event',
        'airtable-replacement',
        'allevents-alternative',
        'analytics',
        'api-settings',
        'asana-replacement',
        'auth',
        'bandsintown-alternative',
        'brown-paper-tickets-alternative',
        'browse',
        'caldav',
        'calendar-sync',
        'calendly-alternative',
        'calendly-replacement',
        'canva-alternative',
        'canva-replacement',
        'checkin',
        'clear-pending-request',
        'community-event-calendar',
        'compare',
        'confirm-password',
        'convertkit-replacement',
        'custom-fields',
        'dashboard',
        'demos',
        'dice-alternative',
        'doodle-alternative',
        'doodle-replacement',
        'email',
        'embed-calendar',
        'embed-tickets',
        'event-agenda-maker',
        'agenda-maker',
        'flyer',
        'flyer-maker',
        'describe',
        'setup',
        'event-flyer-maker',
        'event-landing-page',
        'eventbrite-alternative',
        'eventzilla-alternative',
        'examples',
        'excel-replacement',
        'facebook-events-alternative',
        'feedback',
        'for-ai-agents',
        'for-art-galleries',
        'for-bars',
        'for-breweries-and-wineries',
        'for-churches',
        'for-circus-acrobatics',
        'for-comedians',
        'for-comedy-clubs',
        'for-community-centers',
        'for-conferences-and-expos',
        'for-craft-fairs',
        'for-curators',
        'for-dance-groups',
        'for-djs',
        'for-farmers-markets',
        'for-festivals',
        'for-fitness-and-yoga',
        'for-flea-markets',
        'for-food-trucks-and-vendors',
        'for-hotels-and-resorts',
        'for-libraries',
        'for-live-concerts',
        'for-live-qa-sessions',
        'for-magicians',
        'for-meetup-groups',
        'for-museums',
        'for-music-venues',
        'for-musicians',
        'for-nightclubs',
        'for-nonprofits',
        'for-online-classes',
        'for-restaurants',
        'for-schools',
        'for-spoken-word',
        'for-sports-leagues',
        'for-talent',
        'for-theater-performers',
        'for-theaters',
        'for-venues',
        'for-virtual-conferences',
        'for-visual-artists',
        'for-watch-parties',
        'for-webinars',
        'for-workshop-instructors',
        'generate-schedule-details',
        'generate-style',
        'generate-style-image',
        'get-schedule-details-prompt',
        'get-style-prompt',
        'gift-card',
        'gift-cards',
        'google-calendar',
        'google-calendar-alternative',
        'google-forms-alternative',
        'google-forms-replacement',
        'google-sheets-alternative',
        'google-sheets-replacement',
        'hi-events-alternative',
        'humanitix-alternative',
        'installment',
        'int',
        'integrations',
        'invoiceninja',
        'linktree-alternative',
        'linktree-replacement',
        'luma-alternative',
        'mailchimp-alternative',
        'mailchimp-replacement',
        'meetup-alternative',
        'microsoft-calendar',
        'mobilizon-alternative',
        'my-carpools',
        'new',
        'newsletter-import',
        'newsletter-segments',
        'newsletter-templates',
        'newsletters',
        'notion-alternative',
        'notion-replacement',
        'online-events',
        'open-source',
        'outlook-calendar',
        'partiful-alternative',
        'pass',
        'password',
        'paypal',
        'phone',
        'posh-alternative',
        'pretix-alternative',
        'qr-code-generator-alternative',
        'qr-code-generator-replacement',
        'realtime',
        'recurring-events',
        'referral-program',
        'referrals',
        'replace',
        'reset-password',
        'rsvp',
        'saas',
        'sales',
        'scan',
        'sched-alternative',
        'search',
        'search-events',
        'search-roles',
        'search-subdomains',
        'seating-chart-maker',
        'self-host-event-schedule',
        'self-hosting-terms-of-service',
        'selfhost',
        'songkick-alternative',
        'splash-alternative',
        'squarespace-alternative',
        'squarespace-replacement',
        'stackapella',
        'store',
        'stripe',
        'sub-schedules',
        'support-chat',
        'surveymonkey-alternative',
        'surveymonkey-replacement',
        'switch-from-eventbrite',
        'team-scheduling',
        'the-events-calendar-alternative',
        'ticket',
        'ticket-fee-calculator',
        'ticket-tailor-alternative',
        'ticketleap-alternative',
        'tickets',
        'timely-alternative',
        'tito-alternative',
        'tmp',
        'tockify-alternative',
        'tools',
        'trello-alternative',
        'trello-replacement',
        'two-factor',
        'two-factor-challenge',
        'universe-alternative',
        'unsubscribe',
        'update',
        'update-password',
        'use-cases',
        'user',
        'verify-email',
        'waitlist',
        'webhooks',
        'whova-alternative',
        'why-create-account',
        'wix-replacement',
        'wordpress-event-calendar',
        'wordpress-replacement',
        'zeffy-alternative',
    ];

    public static function cleanSubdomain($name, $fallbackEnglish = null)
    {
        $subdomain = Str::slug($name);

        // Significant content lost during slugification => a non-Latin script (Hebrew/CJK/Thai...)
        // that Str::slug can't transliterate. Resolve a readable slug in order: caller-supplied
        // English -> Gemini translation (descriptive names) -> transliteration (proper names) ->
        // random (via the <= 2 guard below).
        if (self::isLossySlug($name, $subdomain)) {
            $resolved = '';

            // 1) Caller-supplied English name, no API round-trip. Mirrors
            //    SlugPatternUtils::defaultSlug() preferring an existing *_en before translating.
            if ($fallbackEnglish) {
                $enSlug = Str::slug($fallbackEnglish);
                if (strlen($enSlug) > 2 && ! self::isLossySlug($fallbackEnglish, $enSlug)) {
                    $resolved = $enSlug;
                }
            }

            // 2) Translate descriptive names ("private pool" -> private-pool). Accept only when the
            //    translation is itself Latin; a proper noun comes back unchanged/non-Latin (still
            //    lossy) and falls through to transliteration.
            if (! $resolved) {
                try {
                    $translated = Translator::translate($name, 'auto', 'en', [], ['kind' => 'name']);
                    if ($translated) {
                        $translatedSlug = Str::slug($translated);
                        if (strlen($translatedSlug) > 2 && ! self::isLossySlug($translated, $translatedSlug)) {
                            $resolved = $translatedSlug;
                        }
                    }
                } catch (\Exception $e) {
                    \Log::warning('Subdomain translation failed for: '.$name.' - '.$e->getMessage());
                }
            }

            // 3) Romanize the ORIGINAL name (רותם רם -> rwtm-rm, 東京 -> dong-jing).
            if (! $resolved) {
                try {
                    $romanized = Str::slug(self::transliterateToAscii($name));
                    if (strlen($romanized) > 2) {
                        $resolved = $romanized;
                    }
                } catch (\Exception $e) {
                    \Log::warning('Subdomain transliteration failed for: '.$name.' - '.$e->getMessage());
                }
            }

            if ($resolved) {
                $subdomain = $resolved;
            }
            // else: $subdomain stays the (empty) lossy slug -> <= 2 guard below -> random.
        }

        // Unconditional, NOT hosted-only. The list's own entries explain why: several are there
        // because "selfhost serves tenants from the same path space", and 'schedule-transfer' was
        // added for a route registered ahead of the selfhost /{subdomain} catch-all - so gating the
        // check on config('app.hosted') skipped it in the exact deployment mode it was written for.
        // On hosted a reserved name is a DNS subdomain that could not shadow an app-domain route
        // anyway; on selfhost it takes the path outright.
        //
        // RoleController::update() only calls this when new_subdomain actually differs from the
        // stored value, so a schedule already holding one of these keeps it rather than being
        // silently renamed on its next unrelated save.
        //
        // demo- is the Springfield demo's namespace. Its hourly reset deletes and recreates the
        // demo-* schedules it owns, and the admin lists, the plan jobs and federation all read
        // demo-% as "demo", so a real schedule should not be handed one. Rewritten rather than
        // refused, because refusing here means Str::random(8): "Demo Day" becomes demoday, and
        // generateSubdomain() adds a number if that is taken. The same "only a change" rule as
        // above keeps an existing demo-night where it is; RoleUpdateRequest and
        // AdminScheduleDetailsRequest reject a change to one with a message.
        if (str_starts_with($subdomain, 'demo-')) {
            $subdomain = 'demo'.substr($subdomain, 5);
        }

        if (in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) {
            $subdomain = '';
        }

        if (strlen($subdomain) <= 2) {
            return strtolower(\Str::random(8));
        }

        // Truncate to max 50 characters, ensuring we don't cut in the middle of a hyphenated word
        if (strlen($subdomain) > 50) {
            $subdomain = substr($subdomain, 0, 50);
            $subdomain = rtrim($subdomain, '-');
        }

        return $subdomain;
    }

    /**
     * Whether $subdomain is a name cleanSubdomain() would hand out as it stands, cleaning it
     * changing nothing: lower-case letters and digits joined by single hyphens, 3 to 50 of them,
     * neither reserved nor in demo-. Only lower-case ASCII can get that far, so anything else is
     * refused up front, without the translation round-trip cleanSubdomain() makes for a
     * non-Latin name.
     */
    public static function isCleanSubdomain(string $subdomain): bool
    {
        return preg_match('/^[a-z0-9-]+$/', $subdomain) === 1 && self::cleanSubdomain($subdomain) === $subdomain;
    }

    /**
     * True when Str::slug dropped more than half of the source's letters/digits - the signal that a
     * non-Latin script survived slugification only as separators (or nothing at all).
     */
    /** Shared with Group::cleanSlug(), which needs the same "did slugifying lose the name" test. */
    public static function isLossySlug($source, $slug): bool
    {
        $sourceChars = mb_strlen(preg_replace('/[^\p{L}\p{N}]/u', '', (string) $source));
        $slugChars = strlen(preg_replace('/[^a-z0-9]/', '', (string) $slug));

        return $sourceChars > 0 && $slugChars < $sourceChars / 2;
    }

    /**
     * ICU romanization of any script to lowercase ASCII (Hebrew רותם -> "rwtm", 東京 -> "dong jing").
     * Returns '' when ext-intl is unavailable or ICU fails, so callers degrade to a random subdomain
     * instead of fataling.
     */
    public static function transliterateToAscii(string $name): string
    {
        if (! class_exists(\Transliterator::class)) {
            return '';
        }

        $transliterator = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        if (! $transliterator) {
            return '';
        }

        $result = $transliterator->transliterate($name);

        return $result === false ? '' : $result;
    }

    /**
     * A free address for a new schedule called $name.
     *
     * $shortest: a schedule a person makes for themselves takes the shortest free start of its
     * name ("Live Music Shop" is "live"), which they chose and can change. One made FOR somebody
     * (a participant or a venue named on an event, an import, a guest form) takes its whole name
     * instead: "Type Of Negative" was handed "type", which its listing read as a broken link
     * (issue #139), and a placeholder took a short word ("the") nobody had chosen it for.
     */
    public static function generateSubdomain($name = '', $fallbackEnglish = null, bool $shortest = true)
    {
        if (! $name) {
            $name = strtolower(\Str::random(8));
        }

        $subdomain = self::cleanSubdomain($name, $fallbackEnglish);

        // Check variations of the subdomain
        $parts = $shortest ? explode('-', $subdomain) : [$subdomain];
        $variations = [];

        // Build variations from left to right (live, live-music, live-music-shop)
        $current = '';
        foreach ($parts as $i => $part) {
            $current = $current ? $current.'-'.$part : $part;
            $variations[] = $current;
        }

        // Check each variation in order - use the first available one
        foreach ($variations as $variation) {
            // cleanSubdomain() vetted only the WHOLE name, so a prefix could still be reserved:
            // "App Night" was handed "app", "Events at the Park" "events".
            if (in_array($variation, self::RESERVED_SUBDOMAINS, true)) {
                continue;
            }

            if (! Role::where('subdomain', $variation)->exists()) {
                $subdomain = $variation;
                break;
            }
        }

        // If no variation is available, use the original subdomain with a number suffix
        $originalSubdomain = $subdomain;
        $count = 1;

        while (Role::where('subdomain', $subdomain)->exists()) {
            $subdomain = $originalSubdomain.$count;
            $count++;
        }

        return $subdomain;
    }

    /** How much of the released name is the id suffix allowed to cost. Matches the cap in cleanSubdomain(). */
    private const SUBDOMAIN_MAX = 50;

    /**
     * The name this schedule takes when it gives its own up, so another schedule can have it.
     *
     * roles.subdomain is UNIQUE, so releasing a name is necessarily a RENAME - the row cannot keep
     * the name and let someone else have it. Computes only; the caller saves.
     *
     * The primary key is the disambiguator rather than a counter or a random string: no other row
     * can have this id, so the result is unique against the index by construction, AND it is
     * deterministic, so a double-submitted form recomputes the same value instead of chaining
     * another suffix onto it.
     *
     * Deliberately NOT routed through cleanSubdomain(), for three reasons that each look like a
     * bug fix from the outside:
     *   - it truncates to 50 AFTER we appended the id, which would silently destroy the uniqueness
     *     the id is here to provide;
     *   - it replaces anything <= 2 characters with Str::random(8), turning a recognizable name
     *     into noise;
     *   - for a name Str::slug mangles it calls Translator::translate(), so releasing a
     *     Hebrew-named schedule would fire a live AI request on an admin's click.
     */
    public function releasedSubdomain(): string
    {
        // The ORIGINAL name where we have it, so re-releasing a row whose Restore could not
        // reclaim its name yields foo-deleted-42 again rather than foo-deleted-42-deleted-42.
        $base = $this->role->subdomain_before_delete ?: $this->role->subdomain;

        $n = 1;
        do {
            $suffix = '-deleted-'.$this->role->id.($n > 1 ? '-'.$n : '');
            // Recomputed each pass: truncating once and then appending the disambiguator would
            // push the result back over the cap. Subdomains longer than 50 chars were
            // grandfathered in before the cap existed, so this genuinely has to truncate.
            $stem = rtrim(substr((string) $base, 0, self::SUBDOMAIN_MAX - strlen($suffix)), '-');
            if ($stem === '') {
                $stem = 'schedule';
            }
            $candidate = $stem.$suffix;
            $n++;
        } while (Role::where('subdomain', $candidate)->where('id', '!=', $this->role->id)->exists());

        return $candidate;
    }

    /**
     * Repoint every curator's approve-list entry for a subdomain that is changing hands.
     *
     * roles.approved_subdomains holds SUBDOMAIN STRINGS, and autoAcceptsEventFrom() reads it to
     * decide whether a submitted event goes live on the curator's public page immediately or waits
     * in Requests. So a name that is freed and then claimed by someone else carries the previous
     * holder's auto-accept trust to a stranger. Releasing passes null (the schedule is gone,
     * nothing is left to trust); renaming passes the new name (same schedule, new address).
     *
     * The column is TEXT cast to array, not a native JSON column, so whereJsonContains() is not
     * reliable on it. The LIKE only narrows the candidate set; the exact match is done in PHP.
     *
     * @return int number of schedules whose list changed
     */
    public static function rewriteApprovedSubdomainReferences(string $from, ?string $to): int
    {
        $escaped = str_replace(['%', '_'], ['\%', '\_'], $from);

        $changed = 0;

        Role::whereNotNull('approved_subdomains')
            ->where('approved_subdomains', 'like', '%"'.$escaped.'"%')
            ->get()
            ->each(function (Role $role) use ($from, $to, &$changed) {
                $list = $role->approved_subdomains;

                if (! is_array($list) || ! in_array($from, $list, true)) {
                    return;
                }

                $updated = [];
                foreach ($list as $entry) {
                    $entry = $entry === $from ? $to : $entry;
                    if ($entry !== null && ! in_array($entry, $updated, true)) {
                        $updated[] = $entry;
                    }
                }

                // Query-builder update, NOT $role->save(): this runs inside
                // ScheduleDeletionService::markDeleted()'s transaction, holding a row lock, and
                // RoleObserver::saving() geocodes through a 10-second Http::get() whenever a row's
                // stored geo_address does not match its composed address - which is any row whose
                // address has not been asked about yet, or whose last ask failed in transit - and
                // once a month for one Google could not place. Network I/O under a lock is the
                // shape that already caused a live 1213 on this table. It also avoids re-rendering
                // description_html, sanitising custom_css and recomputing the *_normalized columns
                // on somebody else's row to change one column. Same reasoning as the federation
                // fan-out in boot(): a query-builder update fires no model events.
                //
                // The array cast does not apply to a query-builder write, so encode by hand. Null
                // rather than [] when the list empties, matching RoleController::update().
                //
                // updated_at is deliberately left alone. SitemapController uses roles.updated_at
                // as the <lastmod> for that schedule's guest page, and dropping a name from an
                // approve list changes nothing it publishes - only whether a FUTURE submission
                // from a name it no longer trusts would auto-accept. That takes the BASE query
                // builder: Role::whereKey()->update() stamps updated_at on every call.
                DB::table('roles')->where('id', $role->id)->update([
                    'approved_subdomains' => $updated ? json_encode($updated) : null,
                ]);
                $changed++;
            });

        return $changed;
    }
}
