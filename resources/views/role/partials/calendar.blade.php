@php
    $headerTemplates = $headerTemplates ?? collect();
    // This page draws a calendar: the layout prints the month's stylesheet in its head
    // (partials/month-kit-styles), where an owner's custom CSS still comes after it. Said on the
    // request, which the layout reads when its own turn comes: a page's body is rendered first.
    request()->attributes->set('month_kit', true);
    // Its script is a Vite module (resources/js/pages/schedule-calendar.js), which the layout
    // prints in its head ahead of resources/js/app.js, read off the request in the same way.
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/schedule-calendar.js']));
@endphp
<style>
    [v-cloak] { display: none !important; }
    .hover-accent:not(:disabled):hover {
        background-color: var(--es-accent) !important;
        color: var(--es-contrast) !important;
    }
    /* GP Month Navigation */
    .gp-month-nav { background-color: #f3f4f6; }
    .gp-month-separator { background-color: rgba(0,0,0,0.08); }
    .gp-month-btn:hover { background-color: rgba(0,0,0,0.04); }
    .dark .gp-month-nav { background: linear-gradient(135deg, rgb(var(--ap-border)), rgb(var(--ap-surface))); border: 1px solid rgba(255,255,255,0.06); }
    .dark .gp-month-nav .gp-month-btn { color: rgb(var(--ap-ink-3)); }
    .dark .gp-month-nav .gp-month-btn:hover { background-color: rgba(255,255,255,0.1); color: rgb(var(--ap-ink-2)); }
    .dark .gp-month-separator { background-color: rgba(255,255,255,0.08); }
    .es-date-month { color: var(--es-date-month); }
    .dark .es-date-month { color: var(--es-date-month-dark); }
</style>
<div class="flex h-full flex-col" id="calendar-app" data-vue-root>
@php
    $role = $role ?? null;
    // A custom label is the schedule owner's own text, and this whole partial is one Vue mount:
    // Vue compiles a mustache it finds in a text node or an option's label, and would run one for
    // every visitor of the public page. Some fifty places below print a label, so the pair of
    // braces is broken once, here, where no new place can forget it.
    $label = fn($key) => $role ? str_replace('{'.'{', '{ {', $role->customLabel($key)) : __('messages.' . $key);
    $isAdminRoute = $route == 'admin';
    // The pages that are the signed-in person's own, where direction and language are theirs
    // and not a schedule's: the admin's, and the dashboard (which has no schedule at all).
    $ownPage = $isAdminRoute || $route === 'home';
    $alwaysShowFilters = in_array($route ?? '', ['guest', 'admin']);
    $stickyBleedClass = ($route === 'guest' && !(isset($embed) && $embed)) ? '-mx-5 px-5' : '-mx-4 px-4';
    // Whether this is a guest PAGE (or embed): its list is in the page once, the cards from a
    // tablet up and the rows on a phone (the name is from when it was rows at every width), and
    // it has the chips above the list, the ticket line on a card and the month on a phone.
    // Not ?graphic=1: that renders a picture to share, and keeps both lists as they always were.
    $guestRows = ($route ?? '') === 'guest' && ! request()->graphic;
    // How large each event's picture is in the guest list (Style > Events, GuestPageSetting).
    $listImageClass = $guestRows && isset($role) && $role->exists
        ? (['medium' => 'gk-img-m', 'large' => 'gk-img-l'][$role->guestPageSetting->list_image_size ?? 'small'] ?? '')
        : '';
    $guestEmbed = (bool) (isset($embed) && $embed);
    // The path this schedule's own page lives at, with no trailing slash: '' when the schedule
    // owns the whole host (hosted subdomains, custom domains) and '/{subdomain}' under selfhost's
    // path-based routing. Built here rather than inline in the Vue data because Blade's @json
    // splits its expression on commas. Sub-schedule URLs are derived from it so they do not
    // hardcode one deployment's shape - '/{subdomain}/{group}' 404s on hosted.
    $guestBasePath = $role && $role->subdomain
        ? rtrim(parse_url(route('role.view_guest', ['subdomain' => $role->subdomain]), PHP_URL_PATH) ?? '', '/')
        : '';
    // Where the schedule's own page is, which is not always $guestBasePath: a selfhost install's
    // home schedule (App\Support\HomeSchedule) is shown at the site's root, while its sub-schedules
    // stay under its path. So a sub-schedule is $guestBasePath/{group} and "no sub-schedule" is this.
    $guestOwnPath = $role && \App\Support\HomeSchedule::is($role)
        ? rtrim(parse_url(url('/'), PHP_URL_PATH) ?? '', '/')
        : $guestBasePath;
    $firstDay = $role?->first_day_of_week ?? 0;
    // The owner's event animation (resources/css/list-reveal.css), or ?list_animation= when an
    // owner is previewing an unsaved choice. Only on the schedule's own guest page: never in the
    // admin views or the home dashboard.
    $listAnimation = ($route === 'guest' && $role) ? (new \App\View\Schedules\ScheduleLook($role))->activeListAnimation() : 'none';
    $lastDay = ($firstDay + 6) % 7;
    $startOfMonth = Carbon\Carbon::create($year, $month, 1)->startOfMonth()->startOfWeek($firstDay);
    $endOfMonth = Carbon\Carbon::create($year, $month, 1)->endOfMonth()->endOfWeek($lastDay);
    $currentDate = $startOfMonth->copy();
    $unavailable = [];
    
    // The zone this whole calendar reasons in. Events are placed by their own schedule's
    // calendar date, so anything that decides which day a date belongs to - the "today"
    // highlight, and the past-event filters in the Vue app below - has to agree with it, or an
    // event is highlighted on one day and filtered out as though it were on another.
    //
    // The dashboard (home.blade.php includes this with route => 'home') passes no $role: it
    // aggregates many schedules, so there is no schedule clock and the viewer's own day is the
    // right answer there.
    $calendarTimezone = ($role ?? null)?->timezone ?: (auth()->user()?->timezone ?: config('app.timezone'));
    $today = Carbon\Carbon::now($calendarTimezone)->startOfDay();

    $subdomain = $subdomain ?? null;

    if (request()->graphic) {
        // Keep event processing for graphic mode (calendar-graphic.blade.php uses $events directly)
        $eventGroupIds = [];
        $eventCategoryIds = [];

        // Eager-load creator role so direction and category resolution avoid N+1 queries.
        if (method_exists($events, 'loadMissing')) {
            $events->loadMissing('creatorRole');
        }
        if (isset($pastEvents) && method_exists($pastEvents, 'loadMissing')) {
            $pastEvents->loadMissing('creatorRole');
        }

        $eventsMap = [];
        foreach ($events as $event) {
            $checkDate = $startOfMonth->copy();
            if (isset($event->group_id)) {
                $eventGroupIds[] = $event->group_id;
            }
            if (isset($event->category_id)) {
                $eventCategoryIds[] = $event->category_id;
            }
            while ($checkDate->lte($endOfMonth)) {
                if ($event->matchesDate($checkDate)) {
                    $dateStr = $checkDate->format('Y-m-d');
                    if (!isset($eventsMap[$dateStr])) {
                        $eventsMap[$dateStr] = [];
                    }
                    $eventsMap[$dateStr][] = $event;
                }
                $checkDate->addDay();
            }
        }

        $uniqueCategoryIds = array_unique($eventCategoryIds);
        $hasOnlineEvents = collect($events)->contains(fn($event) => !empty($event->event_url));

        // The language the names are shown in. On a guest page, the one the visitor is reading
        // (displayLanguageCode(), which follows ?lang= and the session's translate flag). In the
        // admin portal and on the dashboard, always the schedule's own: the translate flag is the
        // session's, not the schedule's, so a member who once read another schedule in English saw
        // their own Hebrew schedule's events under the English the AI import had stored (2026-11-18).
        $displayLang = isset($role)
            ? ($route === 'guest' ? $role->displayLanguageCode() : ($role->language_code ?: 'en'))
            : 'en';

        $eventToVueArray = function($event) use ($role, $subdomain, $route, $displayLang) {
            $groupId = isset($role) ? $event->getGroupIdForSubdomain($role->subdomain) : null;
            $eventName = $event->nameInLanguage($displayLang, $role ?? null);
            $shortDescription = $event->shortDescriptionInLanguage($displayLang, $role ?? null);
            $venueName = $event->getVenueDisplayName(true, $displayLang);
            // See calendarEventToVueArray(): direction defers to whoever owns each string, so an
            // aggregated event is not measured against the viewing schedule's language.
            $dirLang = $event->creatorRole?->language_code ?: $displayLang;
            return [
                'id' => \App\Utils\UrlUtils::encodeId($event->id),
                'group_id' => $groupId ? \App\Utils\UrlUtils::encodeId($groupId) : null,
                'category_id' => $event->category_id,
                'category_color' => (new \App\View\Events\EventCategory($event))->resolveCategoryColor(),
                'name' => $eventName,
                'dir' => content_dir_for_language($eventName, $dirLang),
                'short_description' => $shortDescription,
                'description_dir' => content_dir_for_language($shortDescription, $dirLang),
                'venue_name' => $venueName,
                'venue_dir' => content_dir_for_language($venueName, $event->venue?->language_code ?: $dirLang),
                'venue_subdomain' => $event->venue?->subdomain ?: null,
                ...\App\Queries\Events\GuestCalendarEvents::venueCityFields($event, $displayLang),
                'is_free' => (new \App\Services\Ticketing\EventSelling($event))->isFree(),
                'starts_at' => $event->starts_at,
                'days_of_week' => $event->days_of_week,
                'local_starts_at' => $event->localStartsAt(),
                'local_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
                'utc_date' => $event->starts_at ? $event->getStartDateTime(null, false)->format('Y-m-d') : null,
                'guest_url' => $event->getGuestUrl(isset($subdomain) ? $subdomain : '', ''),
                // The same image fields the month payload carries (EventImages::cardImageFields()).
                ...(new \App\View\Events\EventImages($event))->cardImageFields(),
                'can_edit' => auth()->user() && auth()->user()->canEditEvent($event),
                'edit_url' => auth()->user() && auth()->user()->canEditEvent($event)
                    ? (isset($role) ? app_url(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => App\Utils\UrlUtils::encodeId($event->id)], false)) : app_url(route('event.edit_admin', ['hash' => App\Utils\UrlUtils::encodeId($event->id)], false)))
                    : null,
                'recurring_end_type' => $event->recurring_end_type ?? 'never',
                'recurring_end_value' => $event->recurring_end_value,
                'recurring_frequency' => $event->recurring_frequency,
                'recurring_interval' => $event->recurring_interval,
                'recurring_include_dates' => $event->recurring_include_dates ?? [],
                'recurring_exclude_dates' => $event->recurring_exclude_dates ?? [],
                'start_date' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
                'is_online' => !empty($event->event_url),
                'registration_url' => $event->registrationHref(),
                ...(new \App\View\Events\EventPrices($event))->elsewhereCardFields(), // ticket_price, and a range's words
                'ticket_currency_code' => $event->ticket_currency_code,
                'coupon_code' => $event->coupon_code,
                'coupon_discount_label' => (new \App\View\Events\EventPrices($event))->couponDiscountLabel(),
                'duration' => $event->duration,
                'is_multi_day' => $event->duration >= 24,
                'local_end_date' => $event->duration >= 24
                    ? $event->getEndDateTime(null, true)->format('Y-m-d')
                    : null,
                'parts' => $event->parts->map(fn($part) => [
                    'id' => \App\Utils\UrlUtils::encodeId($part->id),
                    'name' => $part->nameInLanguage($displayLang, $event->getTranslationLanguageCode()),
                    'start_time' => $part->start_time,
                    'end_time' => $part->end_time,
                ])->values()->toArray(),
                'video_count' => $event->approved_videos_count ?? 0,
                'comment_count' => $event->approved_comments_count ?? 0,
                'venue_guest_url' => ($event->venue && isset($role) && $event->venue->subdomain === $role->subdomain) ? null : ($event->venue?->getGuestUrl() ?: null),
                'talent' => $event->roles->filter(fn($r) => $r->type === 'talent' && ($route !== 'guest' || $r->isClaimed()))->map(fn($r) => [
                    'name' => $r->name,
                    'dir' => content_dir_for_language($r->name, $r->language_code ?: $dirLang),
                    'profile_image' => $r->getProfileImageUrl(\App\Services\Media\ImageUtils::VARIANT_WIDTH) ?: null,
                    'header_image' => $r->headerImageUrl(960),
                    'guest_url' => (isset($role) && $r->subdomain === $role->subdomain) ? null : ($r->getGuestUrl() ?: null),
                ])->values()->toArray(),
                'videos' => $event->relationLoaded('approvedVideos') ? $event->approvedVideos->take(3)->map(fn($v) => [
                    'youtube_url' => $v->youtube_url,
                    'thumbnail_url' => \App\Services\Links\YouTubeLinks::getYouTubeThumbnail($v->youtube_url),
                    'embed_url' => \App\Services\Links\YouTubeLinks::getYouTubeEmbed($v->youtube_url) ?: null,
                ])->values()->toArray() : [],
                'recent_comments' => $event->relationLoaded('approvedComments') ? $event->approvedComments->take(2)->map(fn($c) => [
                    'author' => $c->submitterName(),
                    'text' => Str::limit($c->comment, 80),
                ])->values()->toArray() : [],
                'photos' => $event->relationLoaded('approvedPhotos') ? $event->approvedPhotos->take(4)->map(fn($p) => [
                    'url' => $p->photo_url,
                ])->values()->toArray() : [],
                'photo_count' => $event->approved_photos_count ?? 0,
                'occurrenceDate' => $event->starts_at ? $event->getStartDateTime(null, true)->format('Y-m-d') : null,
                'uniqueKey' => \App\Utils\UrlUtils::encodeId($event->id),
                'submit_video_url' => isset($role) ? route('event.submit_video', ['subdomain' => $role->subdomain, 'event_hash' => \App\Utils\UrlUtils::encodeId($event->id)]) : null,
                'submit_comment_url' => isset($role) ? route('event.submit_comment', ['subdomain' => $role->subdomain, 'event_hash' => \App\Utils\UrlUtils::encodeId($event->id)]) : null,
                'submit_photo_url' => isset($role) ? route('event.submit_photo', ['subdomain' => $role->subdomain, 'event_hash' => \App\Utils\UrlUtils::encodeId($event->id)]) : null,
                'polls' => (isset($role) && $role->isPro() && $event->relationLoaded('polls')) ? $event->polls->map(fn($poll) => [
                    'id' => \App\Utils\UrlUtils::encodeId($poll->id),
                    'question' => $poll->question,
                    'options' => $poll->options,
                    'total_votes' => $poll->votes_count ?? $poll->votes()->count(),
                    'results' => $poll->getResults(),
                    'user_vote' => auth()->check() ? $poll->getUserVote(auth()->id()) : null,
                    'is_active' => $poll->is_active,
                ])->values()->toArray() : [],
                'poll_count' => (isset($role) && $role->isPro()) ? ($event->polls_count ?? 0) : 0,
                'vote_poll_url' => (isset($role) && $role->isPro()) ? route('event.vote_poll', ['subdomain' => $role->subdomain, 'event_hash' => \App\Utils\UrlUtils::encodeId($event->id), 'poll_hash' => 'POLL_HASH']) : null,
                // Read only against the schedule being viewed - see publicCustomFieldValuesFor().
                'custom_field_values' => \App\Services\CustomFields\CustomFieldDisplay::publicCustomFieldValuesFor($event, $role ?? null),
                'fan_comments_enabled' => $event->isFanCommentsEnabled(),
                'fan_photos_enabled' => $event->isFanPhotosEnabled(),
                'fan_videos_enabled' => $event->isFanVideosEnabled(),
                // Always false here: the ?graphic=1 queries leave password-protected events out.
                // Kept so this payload has the key the Ajax builders' payloads carry.
                'is_password_protected' => $event->isPasswordProtected(),
            ];
        };

        $eventsForVue = [];
        foreach ($events as $event) {
            $eventsForVue[] = $eventToVueArray($event);
        }

        $pastEventsForVue = [];
        foreach (($pastEvents ?? collect()) as $event) {
            $pastEventsForVue[] = $eventToVueArray($event);
        }

        $eventsMapForVue = [];
        foreach ($eventsMap as $date => $eventsForDate) {
            $eventsMapForVue[$date] = array_map(function($event) {
                return \App\Utils\UrlUtils::encodeId($event->id);
            }, $eventsForDate);
        }
    } else {
        // Ajax mode - event data will be loaded via fetch
        $eventsForVue = [];
        $eventsMapForVue = [];
        $pastEventsForVue = [];
        $uniqueCategoryIds = [];
        $hasOnlineEvents = false;
    }

    // Prepare groups data for Vue
    $groupsForVue = [];
    if (isset($role) && $role->groups) {
        foreach ($role->groups as $group) {
            $groupsForVue[] = [
                'id' => \App\Utils\UrlUtils::encodeId($group->id),
                'slug' => $group->slug,
                'name' => $group->translatedName(),
                'color' => $group->color,
            ];
        }
    }

    // What the page will open on, and what it will hold, as far as the server can tell before the
    // events arrive (they come in a second request). Read by the loading state, which is also
    // what shows before the page's script has started: every block that only has meaning once
    // the events are in carries v-cloak, and the placeholder for the view that will open does
    // not, so the first paint is the list's or the month's own shape and never all of them at
    // once (a laptop drew the phone's month, "No events" and "Next month" until the script ran).
    $initialView = $eventLayout ?? 'calendar';
    $cloakUnless = fn (string $view) => $initialView === $view ? '' : 'v-cloak';
    // The events request the page makes as soon as its script has started (fetchCalendarEvents():
    // the list's upcoming set, or the opening month), asked for from the head instead, with the
    // stylesheets: it waited for the scripts to download and Vue to start, and started 1.8s into
    // a throttled load whose HTML was done at 1.55s. The URL has to be the very one the script
    // builds, or the browser fetches it twice; layouts/app-guest prints it (a page's body is
    // rendered before its layout's head, as month_kit relies on).
    if (($route ?? '') === 'guest' && ! request()->graphic && ($tab ?? '') !== 'availability' && isset($subdomain)) {
        $eventsUrl = route('role.calendar_events', ['subdomain' => $subdomain]);
        $eventsUrl .= (str_contains($eventsUrl, '?') ? '&' : '?')
            .($initialView === 'list' ? 'list=1' : 'month='.$month.'&year='.$year)
            .'&lang='.rawurlencode(isset($role) ? $role->displayLanguageCode() : 'en');
        request()->attributes->set('calendar_events_preload', $eventsUrl);
    }

    // The chips' row (role/partials/quick-pills) needs the events to know its categories, so it
    // arrived with them and pushed the list down. Its room is kept while they load when the
    // schedule has sub-schedules or events in more than one category (past ones included: a
    // row that then turns out empty moves up once, which is rarer than one that appears).
    // A list that opens on events on more than one day has its Dates pill there too
    // (role/partials/quick-pills), told by the upcoming rows the page already has.
    $expectChips = $guestRows && ! $guestEmbed && isset($role) && $role->exists && (
        count($groupsForVue) > 1
        || ($initialView === 'list' && isset($upcoming) && count($upcoming) > 1)
        || $role->events()->whereNotNull('events.category_id')->distinct()->limit(2)->pluck('events.category_id')->count() > 1
    );

    // Custom fields for the Vue filters and search. Pro only: custom fields are a Pro feature,
    // and the payload's custom_field_values are empty for a schedule that is not
    // (CustomFieldDisplay::publicCustomFieldValuesFor()), so a filter here would only ever offer nothing.
    //
    // $filterCustomFields are the "Show as filter" fields (ScheduleCustomFields::isEventCustomFieldFilter()).
    // `index` is the stable {custom_N} number and names the ?custom_N= URL param; a field saved
    // before indices existed has none and simply gets no URL param - never its position, which
    // shifts when fields are reordered and would silently repoint a printed link.
    //
    // $searchableCustomFields are every public text or option field, filter or not: the search
    // box matches their values (and translated option labels). Switch and date values ("1",
    // "2026-09-29") are left out, or searching "1" would match every switched-on event.
    //
    // $initialCustomFilters seeds the selection from ?custom_N=, so a shared "Room A" link opens
    // already filtered. Built here, not in the Vue data, because Blade's @json splits on commas.
    $filterCustomFields = [];
    $searchableCustomFields = [];
    $initialCustomFilters = [];
    $initialCustomFilterLabels = [];
    // The PHP twin of the Vue normKey(): collapse whitespace, trim, lowercase. Collapse FIRST:
    // trim() only strips ASCII whitespace, so a non-breaking space at the edge (options pasted
    // from a document) would survive it and never match the JS key, which trims Unicode spaces.
    // A malformed UTF-8 value makes preg_replace() return null, hence the fallback.
    $normCustomFilter = fn ($value) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''));
    $urlCustomFilters = \App\Services\CustomFields\CustomFieldUtils::filterParams(request()->query());
    if (isset($role) && $role->event_custom_fields && $role->isPro()) {
        $showFieldTranslation = ($isAdminRoute && auth()->check()) ? (app()->getLocale() === 'en') : showing_translation($role ?? null);
        foreach ((new \App\Services\Schedules\ScheduleCustomFields($role))->getEventCustomFields() as $key => $field) {
            $type = $field['type'] ?? 'string';
            if (!empty($field['private']) || !in_array($type, ['string', 'multiline_string', 'dropdown', 'multiselect'], true)) {
                continue;
            }

            $originalOptions = \App\Services\Schedules\ScheduleCustomFields::customFieldOptions($field);
            $optionsMap = new \stdClass();
            if ($showFieldTranslation && !empty($field['options_en'])) {
                $translatedOptions = array_values(array_filter(array_map('trim', explode(',', $field['options_en']))));
                if (count($originalOptions) === count($translatedOptions)) {
                    $optionsMap = (object) array_combine($originalOptions, $translatedOptions);
                }
            }

            $searchableCustomFields[(string) $key] = ['optionsMap' => $optionsMap];

            if (! \App\Services\Schedules\ScheduleCustomFields::isEventCustomFieldFilter($field)) {
                continue;
            }

            $index = isset($field['index']) && (int) $field['index'] >= 1 && (int) $field['index'] <= 10 ? (int) $field['index'] : null;
            $filterCustomFields[] = [
                'key' => (string) $key,
                'name' => ($showFieldTranslation && !empty($field['name_en'])) ? $field['name_en'] : ($field['name'] ?? ''),
                'type' => $type,
                'index' => $index,
                'options' => $type === 'string' ? [] : $originalOptions,
                'optionsMap' => $optionsMap,
            ];

            // filterParams(): strings only, invalid UTF-8 scrubbed (it would make @json print
            // nothing and take the whole script down), capped at the text field's own max.
            $initial = $index ? ($urlCustomFilters['custom_' . $index] ?? '') : '';
            if ($initial !== '') {
                if ($type !== 'string') {
                    // An option list only accepts one of its own options. Compared without case,
                    // then replaced with the stored spelling, so ?custom_1=room+a still selects
                    // "Room A" while a stale or hand-edited value selects nothing.
                    $match = collect($originalOptions)->first(fn ($option) => $normCustomFilter($option) === $normCustomFilter($initial));
                    $initial = $match ?? '';
                }
            }
            // The label keeps the spelling; the selection is the same normalization as the Vue
            // normKey() (collapse whitespace, trim, lowercase), so no watcher fires on load and
            // rewrites the address the visitor arrived at.
            $initialCustomFilterLabels[(string) $key] = $initial;
            $initialCustomFilters[(string) $key] = $normCustomFilter($initial);
        }
    }
    $initialCustomFilters = (object) $initialCustomFilters;

    // ?city=, the City filter of a shared link ("what's on in Manchester"), the guest page's and
    // an embed's alike: its key, as the payload keys an event (GuestCalendarEvents::cityKey()),
    // and the spelling it came in, which labels it until an event in that city is loaded.
    $cityParam = is_string(request()->query('city')) ? mb_scrub(mb_substr(request()->query('city'), 0, 255), 'UTF-8') : '';
    $initialCity = \App\Queries\Events\GuestCalendarEvents::cityKey($cityParam);
    $initialCityLabel = $initialCity === '' ? '' : trim(preg_replace('/\s+/u', ' ', $cityParam) ?? '');

    // ?when= (a button of the When filter, worked out again from today by the page) or
    // ?start=&end= (days picked), the list's dates in a shared link. Only a real day passes.
    // Never ?from=, which is the curator a visitor came from (came-from header); a ?from= that
    // is a day is an address written before the dates had names of their own, read as one.
    $dayParam = function (string $name) {
        $value = request()->query($name);

        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : '';
    };
    $datesByOldNames = request()->query('start') === null && $dayParam('from') !== '';
    $initialDates = [
        'when' => in_array(request()->query('when'), ['today', 'tomorrow', 'weekend', 'week', 'month'], true) ? request()->query('when') : '',
        'from' => $dayParam($datesByOldNames ? 'from' : 'start'),
        'to' => $dayParam($datesByOldNames ? 'to' : 'end'),
    ];
    $initialCustomFilterLabels = (object) $initialCustomFilterLabels;
    $searchableCustomFields = (object) $searchableCustomFields;

    // The base of the link "Copy link" builds: the page the visitor is on for the guest view
    // (built in JS from location.origin + guestBasePath, so a custom domain stays the domain),
    // and the schedule's own guest page for the admin view, where the address bar is the AP's.
    // getCanonicalUrl(): the custom domain when the page is served on it, else the subdomain.
    $filterShareBaseUrl = ($isAdminRoute && $role && $role->subdomain)
        ? rtrim($role->getCanonicalUrl() ?: route('role.view_guest', ['subdomain' => $role->subdomain]), '/')
        : '';
    $filterShareGroupBaseUrl = ($isAdminRoute && $role && $role->subdomain && \App\Support\HomeSchedule::is($role))
        ? rtrim(route('role.view_guest', ['subdomain' => $role->subdomain]), '/')
        : $filterShareBaseUrl;

    // Labels for the active-filter chips, resolved through customLabel() like the panel's own.
    $filterChipLabels = [
        'schedule' => $label('schedule'),
        'category' => $label('category'),
        'venue' => $label('venue'),
        // The City filter's words are the app's own: the owner's custom labels do not name it.
        'city' => __('messages.city'),
        'all_cities' => __('messages.all_cities'),
        'free_entry' => $label('free_entry'),
        'online' => $label('online'),
        'remove' => __('messages.remove'),
    ];

    $accentColor = $accentColor ?? (isset($role) && $role->accent_color ? $role->accent_color : '#4E81FA');
    $contrastColor = accent_contrast_color($accentColor);

    if ($isAdminRoute) {
        $accentColor = '#4E81FA';
        $contrastColor = '#ffffff';
    }

    $dateMonthColorLight = \App\Utils\ColorUtils::readableAccentColor($accentColor, '#ffffff', '#111827');
    $dateMonthColorDark = \App\Utils\ColorUtils::readableAccentColor($accentColor, '#1e1e1e', '#ffffff');
@endphp

{{-- Panel wrapper --}}
<div style="--es-accent: {{ $accentColor }}; --es-contrast: {{ $contrastColor }}; --es-date-month: {{ $dateMonthColorLight }}; --es-date-month-dark: {{ $dateMonthColorDark }}">

@if (! request()->graphic)
<header class="{{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}"
    @if ($route == 'guest')
        :class="currentView === 'list' ? 'pt-0 pb-0' : 'pt-2 pb-4'"
    @else
        :class="currentView === 'list' ? (hasDesktopFilters ? 'pt-2 pb-4' : 'pt-0 pb-0') : 'pt-2 pb-4'"
    @endif
>
    {{-- Main container: Stacks content on mobile, aligns in a row on desktop. --}}
    <div class="flex flex-col md:flex-row md:flex-wrap {{ $guestRows && ! $guestEmbed ? 'md:items-start' : 'md:items-center' }} md:justify-between gap-4">

        {{-- Month and Year Title: Always visible and positioned first (hidden in list view).

             h2 by default, because on most including pages something else is the page's subject -
             the dashboard's title, the schedule name on show-admin, the guest banner/compact
             headers - and an h1 here was a second one announcing a month. But show-guest-embed
             has no header partial at all, so there the calendar IS the document and it passes
             h1. Do not assume every caller supplies its own h1; two of them did not, which is
             what a previous version of this comment got wrong.

             The #month-year-title id is unchanged; it is a documented custom-CSS hook
             (marketing/custom-css.blade.php) and show-guest.blade.php targets it by id. --}}
        @php $calendarHeadingTag = ($calendarHeadingTag ?? 'h2') === 'h1' ? 'h1' : 'h2'; @endphp
        <{{ $calendarHeadingTag }} id="month-year-title" v-show="currentView === 'calendar'" class="{{ $route === 'guest' ? 'text-2xl font-semibold' : 'text-[1.375rem] font-bold tracking-[-0.02em]' }} leading-6 flex-shrink-0 {{ $guestRows && ! $guestEmbed ? 'gk-month-name' : '' }} {{ ($tab ?? '') == 'availability' ? '' : 'hidden md:block' }} text-gray-900 dark:text-gray-100" {!! ($eventLayout ?? 'calendar') === 'list' ? 'style="display:none"' : '' !!}>
            @if ($route === 'guest' && !request()->graphic)
            <time :datetime="monthYearDatetime" v-text="monthYearLabel"></time>
            @else
            <time datetime="{{ sprintf('%04d-%02d', $year, $month) }}">{{ Carbon\Carbon::create($year, $month, 1)->locale($isAdminRoute && auth()->check() ? app()->getLocale() : (session()->has('translate') ? (isset($role) && $role->translation_language_code ? $role->translation_language_code : 'en') : (isset($role) && $role->language_code ? $role->language_code : 'en')))->translatedFormat('F Y') }}</time>
            @endif
        </{{ $calendarHeadingTag }}>

        @if ($guestRows && ! $guestEmbed)
        {{-- The quick filters beside the month's name, from a tablet up and in the month only.
             Above the active-filter row below the header, so what can be picked comes before
             what is picked. --}}
        @include('role.partials.quick-pills', ['pillsInHeader' => true])
        @endif

        {{-- All Controls Wrapper: Groups all interactive elements. Stacks on mobile, row on desktop. --}}
        <div class="flex {{ ($tab ?? '') == 'availability' ? 'flex-row flex-wrap items-center' : 'flex-col' }} md:flex-row md:flex-nowrap md:items-center md:ms-auto gap-3">

            {{-- Month Navigation Controls --}}
            <div id="month-nav-controls" v-show="currentView === 'calendar'" class="flex items-center {{ $route === 'guest' ? 'shadow-sm gk-phone-off gp-month-nav rounded-xl' : 'gap-0.5 p-0.5 rounded-[0.625rem] border border-[rgb(var(--ap-border-strong))] bg-[rgb(var(--ap-surface))]'.(($tab ?? '') == 'availability' ? '' : ' md:order-last') }} {{ ($tab ?? '') == 'availability' ? '' : 'hidden md:flex' }}" {!! ($eventLayout ?? 'calendar') === 'list' ? 'style="display:none"' : '' !!}>
                @if ($route === 'guest' && !request()->graphic)
                <button @click="navigateMonth(-1)" class="flex h-11 w-14 items-center justify-center rounded-s-xl border-transparent pe-1 text-gray-400 hover:text-gray-500 focus:relative md:w-11 md:pe-0 transition-all duration-200 gp-month-btn">
                    <span class="sr-only">{{ __('messages.previous_month') }}</span>
                    <svg class="h-6 w-6 {{ is_rtl() ? 'rotate-180' : '' }}" viewBox="0 0 24 24" fill="currentColor">
                        <path fill-rule="evenodd" d="M15.41,16.58L10.83,12L15.41,7.41L14,6L8,12L14,18L15.41,16.58Z" clip-rule="evenodd" />
                    </svg>
                </button>
                <div class="gp-month-separator w-px h-5 flex-shrink-0"></div>
                <button @click="navigateMonth(0)" class="flex h-11 items-center justify-center px-4 text-base font-semibold text-gray-900 dark:text-gray-100 focus:relative transition-all duration-200 gp-month-btn">
                    <span class="h-6 flex items-center">{{ __('messages.this_month') }}</span>
                </button>
                <div class="gp-month-separator w-px h-5 flex-shrink-0"></div>
                <button @click="navigateMonth(1)" class="flex h-11 w-14 items-center justify-center rounded-e-xl border-transparent ps-1 text-gray-400 hover:text-gray-500 focus:relative md:w-11 md:ps-0 transition-all duration-200 gp-month-btn">
                    <span class="sr-only">{{ __('messages.next_month') }}</span>
                    <svg class="h-6 w-6 {{ is_rtl() ? 'rotate-180' : '' }}" viewBox="0 0 24 24" fill="currentColor">
                        <path fill-rule="evenodd" d="M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z" clip-rule="evenodd" />
                    </svg>
                </button>
                @else
                <a href="{{ $route == 'home' ? route('home', ['year' => Carbon\Carbon::create($year, $month, 1)->subMonth()->year, 'month' => Carbon\Carbon::create($year, $month, 1)->subMonth()->month]) : route('role.view_' . $route, $route == 'guest' ? ['subdomain' => $role->subdomain, 'year' => Carbon\Carbon::create($year, $month, 1)->subMonth()->year, 'month' => Carbon\Carbon::create($year, $month, 1)->subMonth()->month, 'embed' => isset($embed) && $embed] : ['subdomain' => $role->subdomain, 'tab' => $tab, 'year' => Carbon\Carbon::create($year, $month, 1)->subMonth()->year, 'month' => Carbon\Carbon::create($year, $month, 1)->subMonth()->month]) }}" class="flex h-10 w-10 items-center justify-center rounded-lg text-[15px] text-gray-900 dark:text-gray-100 hover:bg-[rgb(var(--ap-surface-hover))] focus:relative focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] transition-all duration-200" rel="nofollow">
                    <span class="sr-only">{{ __('messages.previous_month') }}</span>
                    <span aria-hidden="true">{{ is_rtl() ? '→' : '←' }}</span>
                </a>
                <a href="{{ $route == 'home' ? route('home') : route('role.view_' . $route, $route == 'guest' ? ['subdomain' => $role->subdomain, 'year' => now()->year, 'month' => now()->month, 'embed' => isset($embed) && $embed] : ['subdomain' => $role->subdomain, 'tab' => $tab, 'year' => now()->year, 'month' => now()->month]) }}" class="flex h-10 items-center justify-center rounded-lg px-2.5 text-sm font-semibold whitespace-nowrap text-gray-900 dark:text-gray-100 hover:bg-[rgb(var(--ap-surface-hover))] focus:relative focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] transition-all duration-200">
                    <span class="h-6 flex items-center">{{ __('messages.this_month') }}</span>
                </a>
                <a href="{{ $route == 'home' ? route('home', ['year' => Carbon\Carbon::create($year, $month, 1)->addMonth()->year, 'month' => Carbon\Carbon::create($year, $month, 1)->addMonth()->month]) : route('role.view_' . $route, $route == 'guest' ? ['subdomain' => $role->subdomain, 'year' => Carbon\Carbon::create($year, $month, 1)->addMonth()->year, 'month' => Carbon\Carbon::create($year, $month, 1)->addMonth()->month, 'embed' => isset($embed) && $embed] : ['subdomain' => $role->subdomain, 'tab' => $tab, 'year' => Carbon\Carbon::create($year, $month, 1)->addMonth()->year, 'month' => Carbon\Carbon::create($year, $month, 1)->addMonth()->month]) }}" class="flex h-10 w-10 items-center justify-center rounded-lg text-[15px] text-gray-900 dark:text-gray-100 hover:bg-[rgb(var(--ap-surface-hover))] focus:relative focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] transition-all duration-200" rel="nofollow">
                    <span class="sr-only">{{ __('messages.next_month') }}</span>
                    <span aria-hidden="true">{{ is_rtl() ? '←' : '→' }}</span>
                </a>
                @endif
            </div>

            {{-- Save Button. A viewer saves their own days as well. --}}
            @if ($route == 'admin' && $role->email_verified_at)
                @if ($tab == 'availability')
                    <x-brand-button id="saveButton" :disabled="true" class="flex-grow md:flex-grow-0">
                        <svg class="-ms-0.5 me-1.5 h-6 w-6" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M6.5 20Q4.22 20 2.61 18.43 1 16.85 1 14.58 1 12.63 2.17 11.1 3.35 9.57 5.25 9.15 5.88 6.85 7.75 5.43 9.63 4 12 4 14.93 4 16.96 6.04 19 8.07 19 11 20.73 11.2 21.86 12.5 23 13.78 23 15.5 23 17.38 21.69 18.69 20.38 20 18.5 20H13Q12.18 20 11.59 19.41 11 18.83 11 18V12.85L9.4 14.4L8 13L12 9L16 13L14.6 14.4L13 12.85V18H18.5Q19.55 18 20.27 17.27 21 16.55 21 15.5 21 14.45 20.27 13.73 19.55 13 18.5 13H17V11Q17 8.93 15.54 7.46 14.08 6 12 6 9.93 6 8.46 7.46 7 8.93 7 11H6.5Q5.05 11 4.03 12.03 3 13.05 3 14.5 3 15.95 4.03 17 5.05 18 6.5 18H9V20M12 13Z" />
                        </svg>
                        {{ __('messages.save') }}
                    </x-brand-button>
                @endif
            @endif

            {{-- Mobile: Filters + Add Event buttons side-by-side (not shown on guest route - hero version used instead) --}}
            @if ($route != 'guest' && ($tab ?? '') != 'availability')
            <div class="md:hidden flex flex-row gap-2 w-full mb-3 calendar-phone-actions">
                {{-- Mobile Filters Button (always shown when filters exist) --}}
                <template v-if="{!! $alwaysShowFilters ? 'true' : 'dynamicFilterCount > 0' !!}">
                    <button @click="showFiltersDrawer = true"
                            :style="activeFilterCount > 0 ? 'background-color: var(--brand-button-bg); color: #fff; border-color: var(--brand-button-bg);' : ''"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5
                                   border border-gray-300 dark:border-gray-600 rounded-md transition-all duration-200
                                   bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100
                                   text-base font-semibold {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M14,12V19.88C14.04,20.18 13.94,20.5 13.71,20.71C13.32,21.1 12.69,21.1 12.3,20.71L10.29,18.7C10.06,18.47 9.96,18.16 10,17.87V12H9.97L4.21,4.62C3.87,4.19 3.95,3.56 4.38,3.22C4.57,3.08 4.78,3 5,3H19C19.22,3 19.43,3.08 19.62,3.22C20.05,3.56 20.13,4.19 19.79,4.62L14.03,12H14Z"/>
                        </svg>
                        {{ $label('filters') }}
                        <span v-if="activeFilterCount > 0"
                              class="ms-1 px-1.5 py-0.5 text-xs bg-white rounded-full"
                              style="color: var(--brand-button-bg);">
                            @{{ activeFilterCount }}
                        </span>
                    </button>
                </template>
                @php
                    $headerTemplates = ($route == 'admin' && $tab == 'schedule' && $role->email_verified_at && $role->isPro() && ! (auth()->check() && auth()->user()->isViewer($role->subdomain)))
                        ? $role->eventTemplates
                        : collect();
                @endphp
                {{-- Mobile Add Event Button --}}
                @if ($route == 'admin' && $role->email_verified_at && $tab == 'schedule' && !(auth()->check() && auth()->user()->isViewer($role->subdomain)))
                    <x-brand-link href="{{ route('event.create', ['subdomain' => $role->subdomain]) }}" class="flex-1">
                        <svg class="-ms-0.5 me-1.5 h-6 w-6" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M10.75 4.75a.75.75 0 00-1.5 0v4.5h-4.5a.75.75 0 000 1.5h4.5v4.5a.75.75 0 001.5 0v-4.5h4.5a.75.75 0 000-1.5h-4.5v-4.5z" />
                        </svg>
                        {{ __('messages.add_event') }}
                    </x-brand-link>
                    @if ($headerTemplates->isNotEmpty())
                    <button type="button" class="js-template-picker-open md:hidden inline-flex items-center justify-center gap-1.5 px-4 py-2.5 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-base font-semibold hover:bg-gray-50 dark:hover:bg-gray-700 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" /></svg>
                        {{ __('messages.use_a_template') }}
                    </button>
                    @endif
                @endif
            </div>
            @endif

            {{-- Desktop: Filter as a word, then Month or List (the 2026-11 redesign) - AP only --}}
            @if ($route == 'admin' && ($tab ?? '') != 'availability')
            <template v-if="{!! $alwaysShowFilters ? 'true' : 'dynamicFilterCount > 0' !!}">
                <button @click="showDesktopFiltersModal = true"
                        :class="currentView === 'list' ? 'md:!inline-flex' : ''"
                        :style="activeFilterCount > 0 ? 'background-color: var(--brand-button-bg); color: #fff; border-color: var(--brand-button-bg);' : ''"
                        class="hidden md:inline-flex items-center justify-center gap-2 px-1.5 min-h-[2.75rem]
                               rounded-[0.625rem] transition-all duration-200
                               text-gray-900 dark:text-gray-100
                               text-sm font-semibold hover:bg-[rgb(var(--ap-surface-hover))]
                               relative">
                    {{ __('messages.filter') }}
                    {{-- Active filter count badge --}}
                    <span v-if="activeFilterCount > 0"
                          class="ms-1 px-1.5 py-0.5 text-xs bg-white rounded-full"
                          style="color: var(--brand-button-bg);">
                        @{{ activeFilterCount }}
                    </span>
                </button>
            </template>
            @endif

            @if ($route == 'admin' && ($tab ?? '') == 'schedule')
            <div class="hidden md:inline-flex items-center gap-0.5 rounded-[0.625rem] bg-[rgb(var(--ap-surface-active))] p-[3px]" role="group">
                <button type="button" @click="toggleView('calendar')" :aria-pressed="currentView === 'calendar' ? 'true' : 'false'"
                        :class="currentView === 'calendar' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                        class="rounded-lg px-3 min-h-[2.375rem] text-[13px] font-semibold transition-all duration-200">{{ __('messages.view_month') }}</button>
                <button type="button" @click="toggleView('list')" :aria-pressed="currentView === 'list' ? 'true' : 'false'"
                        :class="currentView === 'list' ? 'bg-white dark:bg-gray-800 text-gray-900 dark:text-white shadow-sm' : 'text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200'"
                        class="rounded-lg px-3 min-h-[2.375rem] text-[13px] font-semibold transition-all duration-200">{{ __('messages.list') }}</button>
            </div>
            @endif

            {{-- Desktop Add Event: in the Schedule tab's page header now (role/show-admin, the
                 2026-11 design), with "Use a template" beside it. A phone keeps its own above. --}}
        </div>
    </div>

    @if ($headerTemplates->isNotEmpty())
    {{-- Template picker modal (v-pre: this partial renders inside the calendar Vue app, so guard the user-controlled names from the template compiler) --}}
    <div id="template-picker-modal" v-pre class="fixed inset-0 z-50 hidden" role="dialog" aria-modal="true" aria-labelledby="template-picker-title">
        <div class="js-template-picker-close fixed inset-0 bg-gray-500/75 dark:bg-gray-900/75 transition-opacity"></div>
        <div class="fixed inset-0 z-10 overflow-y-auto">
            <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-xl bg-white dark:bg-gray-800 px-4 pb-4 pt-5 text-start shadow-xl dark:shadow-gray-900/50 transition-all sm:my-8 sm:w-full sm:max-w-md sm:p-6">
                    <div class="absolute end-0 top-0 pe-4 pt-4">
                        <button type="button" class="js-template-picker-close rounded-lg text-gray-400 hover:text-gray-500 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
                            <span class="sr-only">{{ __('messages.cancel') }}</span>
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                        </button>
                    </div>
                    <h3 class="text-base font-semibold leading-6 text-gray-900 dark:text-gray-100 mb-4" id="template-picker-title">{{ __('messages.use_a_template') }}</h3>
                    <div class="max-h-80 overflow-y-auto -mx-2">
                        @foreach ($headerTemplates as $template)
                            <a href="{{ route('event_template.apply', ['subdomain' => $role->subdomain, 'hash' => $template->encodeId()]) }}"
                               class="flex items-center gap-3 px-3 py-3 rounded-lg text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors">
                                <svg class="h-5 w-5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" /></svg>
                                <span class="break-words">{{ $template->name }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif
</header>
@endif

@if ($guestRows && ! $guestEmbed)
{{-- The quick filters for a phone and for the list, above the active-filter row: what can be
     picked comes before what is picked. The month on a wider screen has its own copy in the
     header, beside the month's name (gk-pills-desk-off hides this one there). --}}
@include('role.partials.quick-pills', ['pillsInHeader' => false])
@if ($expectChips)
{{-- The chips' room while the events load: they are built from the events, and arrived with
     them pushing the list down. It steps aside the moment the real row can be drawn (the
     schedule's sub-schedules are known at once, and the events can arrive before the list has
     finished loading), or the page drew both rows for a moment. Hidden on a laptop where the
     month opens, as the row it stands for is (gk-pills-desk-off). --}}
<div v-if="isLoadingEvents && quickChips.length <= 1 && !menuPillsShown" class="gk-pills gk-pills-wait {{ $initialView === 'calendar' ? 'gk-pills-desk-off' : '' }}" aria-hidden="true">
    @for ($p = 0; $p < 4; $p++)<span class="gk-pill"></span>@endfor
</div>
@endif
@endif

@if (! request()->graphic && ! (isset($embed) && $embed))
{{-- Active filters: what is narrowing the view, each with its own remove button. Without it a
     visitor who opens a shared "Room A" link (or scans one on a door) sees a partial schedule
     with nothing but a badge on the Filters button to explain it. --}}
{{-- narrowingFilterCount, not activeFilterCount: a sub-schedule page's own sub-schedule is the
     page, not a filter, so a bare /schedule/kids shows no row. Owner-customizable labels sit in
     v-pre spans: this is inside the Vue mount, and a label is owner-authored text. --}}
<div v-cloak v-if="narrowingFilterCount > 0" id="active-filter-chips" class="mb-4 rounded-xl bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm px-3 py-2 flex flex-wrap items-center gap-2 {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
    <span v-for="chip in activeFilterChips" :key="chip.id"
          class="inline-flex items-center gap-1 rounded-full border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-800 ps-3 pe-1 text-sm text-gray-800 dark:text-gray-200 max-w-full">
        <span class="truncate" dir="auto" v-text="chip.text"></span>
        <button type="button" @click="removeFilterChip(chip)"
                :aria-label="filterChipLabels.remove + ': ' + chip.text"
                class="flex-shrink-0 inline-flex items-center justify-center h-11 w-11 md:h-7 md:w-7 -my-2 md:my-0 rounded-full text-gray-500 hover:text-gray-700 hover:bg-gray-200 dark:text-gray-400 dark:hover:text-gray-200 dark:hover:bg-gray-700 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
        </button>
    </span>
    <span class="text-sm text-gray-500 dark:text-gray-400 ms-1"
          :aria-live="(showFiltersDrawer || showDesktopFiltersModal) ? 'off' : 'polite'"
          v-text="filteredCountLabel"></span>
    <button type="button" @click="clearFilters(); focusFiltersOpener()"
            class="ms-auto inline-flex items-center min-h-11 md:min-h-0 text-sm font-medium text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] px-2 py-1 rounded focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
        <span v-pre>{{ $label('clear_filters') }}</span>
    </button>
</div>
@endif

    {{-- A load that failed. It used to end in "No scheduled events", which is a statement about
         the schedule and was only ever true of the connection. Above both views, and above the
         rows the cache may still have drawn. --}}
    <div v-cloak v-if="loadFailed" data-load-failed role="alert"
         class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-amber-200 dark:border-amber-700 bg-amber-50 dark:bg-amber-900/20 p-3 {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
        <svg class="w-5 h-5 flex-shrink-0 text-amber-600 dark:text-amber-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
        </svg>
        <span class="flex-1 text-sm font-medium text-amber-900 dark:text-amber-100">{{ __('messages.error_loading') }}</span>
        <button type="button" @click="retryLoad" :disabled="isLoadingEvents"
                class="inline-flex items-center justify-center rounded-lg border border-amber-300 dark:border-amber-600 bg-white dark:bg-gray-900 px-4 py-2 text-sm font-semibold text-gray-900 dark:text-gray-100 transition-all duration-200 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]">
            {{ __('messages.try_again') }}
        </button>
    </div>


    <div v-show="currentView === 'calendar'" {{ $cloakUnless('calendar') }} class="{{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">

        @if (request()->graphic)
            @include('role.partials.calendar-graphic')
        @else
        <div v-if="isLoadingEvents">
            {{-- The month while it loads: its own frame, its weekday row and as many weeks as the
                 month that is coming has, so the page keeps its shape when the month arrives. --}}
            <div class="gk-cal gk-cal-wait {{ ($tab ?? '') == 'availability' ? 'gk-cal-pick' : 'hidden md:block' }} animate-pulse" aria-hidden="true">
                <div class="gk-cal-head">
                    @for ($i = 0; $i < 7; $i++)
                    <div class="gk-cal-wd"><i class="gk-cal-wait-bar gk-cal-wait-wd"></i></div>
                    @endfor
                </div>
                <div class="gk-cal-weeks">
                    {{-- Before the script starts, a v-for is one row of one day: the server draws
                         the opening month's weeks instead, and the script swaps them for its own. --}}
                    @for ($w = 0; $w < intdiv((int) $startOfMonth->diffInDays($endOfMonth) + 1, 7); $w++)
                    <div v-if="false" class="gk-cal-week">
                        @for ($dd = 0; $dd < 7; $dd++)
                        <div class="gk-cal-day">
                            <i class="gk-cal-wait-bar gk-cal-wait-num"></i>
                            @if (($tab ?? '') != 'availability')
                            <i class="gk-cal-wait-bar gk-cal-wait-line"></i>
                            <i class="gk-cal-wait-bar gk-cal-wait-line gk-cal-wait-short"></i>
                            @endif
                        </div>
                        @endfor
                    </div>
                    @endfor
                    <div v-for="w in Math.ceil(calendarDays.length / 7)" v-cloak :key="w" class="gk-cal-week">
                        <div v-for="d in 7" :key="d" class="gk-cal-day">
                            <i class="gk-cal-wait-bar gk-cal-wait-num"></i>
                            @if (($tab ?? '') != 'availability')
                            <i class="gk-cal-wait-bar gk-cal-wait-line"></i>
                            <i class="gk-cal-wait-bar gk-cal-wait-line gk-cal-wait-short"></i>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @if (($tab ?? '') != 'availability')
        {{-- The month grid has nothing for the active filters. Offers the two ways out that keep
             them: the list (every upcoming event, not just this month) and the next month. --}}
        <div v-cloak v-if="!isLoadingEvents && !loadFailed && narrowingFilterCount > 0 && monthMatchCount === 0"
             class="{{ ($guestRows && ! $guestEmbed) ? 'flex' : 'hidden md:flex' }} mb-4 flex-wrap items-center justify-between gap-3 rounded-xl bg-white/95 dark:bg-gray-900/95 border border-gray-200 dark:border-gray-700 px-4 py-3">
            <span v-pre class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label('no_events_found') }}</span>
            @if ($route === 'guest' && ! (isset($embed) && $embed))
            <div class="flex items-center gap-2">
                <button type="button" @click="toggleView('list')"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
                    {{ __('messages.list') }}
                </button>
                <button type="button" @click="navigateMonth(1)"
                        class="px-3 py-1.5 text-sm font-medium rounded-lg border border-gray-300 dark:border-gray-600 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
                    {{ __('messages.next_month') }}
                </button>
                <button type="button" @click="clearFilters"
                        class="px-3 py-1.5 text-sm font-medium text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] rounded-lg focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
                    <span v-pre>{{ $label('clear_filters') }}</span>
                </button>
            </div>
            @elseif (! (isset($embed) && $embed))
            <button type="button" @click="clearFilters"
                    class="px-3 py-1.5 text-sm font-medium text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] rounded-lg focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)]">
                <span v-pre>{{ $label('clear_filters') }}</span>
            </button>
            @endif
        </div>
        @endif
        @if (($tab ?? '') !== 'availability')
        {{-- The month, on every page that shows one (a guest's page, the embed, the admin's
             Schedule tab, the dashboard): role/partials/month, with its card and its day's
             panel (month-peek) and the script that writes each day (month-script). --}}
        @include('role.partials.month')
        @else
        {{-- The Availability tab: the same month with nothing on it but its days, where a day is
             the thing that is pressed. The server draws it (the days and what is marked are known
             when the page is made) on the month kit's own classes (partials/month-kit-styles,
             .gk-cal-pick). A day keeps the names its script (role/show-admin) and the browser
             tests know it by: .day-element, data-date, and the .day-x that marks it. It is shown
             on a phone too, so the root carries no hidden class. --}}
        @php
            $pickDayKeys = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
            $pickDayKeys = array_merge(array_slice($pickDayKeys, $firstDay), array_slice($pickDayKeys, 0, $firstDay));
            $pickToday = $today->format('Y-m-d');
            $pickTodayCol = ($today->year == $year && $today->month == $month) ? ($today->dayOfWeek - $firstDay + 7) % 7 : -1;
            // A day can be pressed where the script that marks it is on the page, and only there
            // (role/show-admin gives it to every member on this tab, a viewer included, who marks
            // their own days: keep the two conditions one).
            $pickMarks = $route == 'admin' && $role->email_verified_at;
            $pickMarked = is_array($datesUnavailable) ? $datesUnavailable : [];
            $pickCol = 0;
        @endphp
        <div v-show="!isLoadingEvents" class="gk-cal gk-cal-pick" data-availability-grid role="group"
             aria-label="{{ \Carbon\Carbon::create($year, $month, 1)->locale(app()->getLocale())->translatedFormat('F Y') }}">
            <div class="gk-cal-head" aria-hidden="true">
                @foreach ($pickDayKeys as $i => $pickKey)
                <div class="gk-cal-wd {{ $i === $pickTodayCol ? 'gk-cal-wd-now' : '' }}">{{ __('messages.' . $pickKey) }}</div>
                @endforeach
            </div>
            <div class="gk-cal-weeks">
                @while ($currentDate->lte($endOfMonth))
                @php
                    $pickDate = $currentDate->format('Y-m-d');
                    $pickIsMarked = in_array($pickDate, $pickMarked);
                    $pickClass = 'gk-cal-day'
                        . ($currentDate->month == $month ? '' : ' gk-cal-day-out')
                        . ($pickDate < $pickToday ? ' gk-cal-day-past' : '')
                        . ($pickDate === $pickToday ? ' gk-cal-day-today' : '')
                        . ($pickMarks ? ' day-element' : '');
                @endphp
                @if ($pickCol % 7 === 0)
                <div class="gk-cal-week">
                @endif
                    <div class="{{ $pickClass }}" data-date="{{ $pickDate }}"
                         @if ($pickMarks) role="button" tabindex="0" aria-pressed="{{ $pickIsMarked ? 'true' : 'false' }}" @endif
                         aria-label="{{ $currentDate->copy()->locale(app()->getLocale())->translatedFormat('l, F j') }}"
                         @if ($pickDate === $pickToday) aria-current="date" @endif>
                        <div class="gk-cal-dayhead">
                            <span class="gk-cal-num"><time datetime="{{ $pickDate }}">{{ $currentDate->day }}</time></span>
                            @if ($pickDate === $pickToday)
                            <span class="gk-cal-word">{{ __('messages.today') }}</span>
                            @endif
                        </div>
                        @if ($pickMarks && $pickIsMarked)
                        <div class="day-x" data-label="{{ __('messages.unavailable') }}"></div>
                        @endif
                    </div>
                @if ($pickCol % 7 === 6)
                </div>
                @endif
                @php $currentDate->addDay(); $pickCol++; @endphp
                @endwhile
            </div>
        </div>
        @endif
        @endif


        @if (($tab ?? '') != 'availability')
        {{-- Mobile calendar skeleton --}}
        <div v-show="currentView === 'calendar' && isLoadingEvents" class="md:hidden">
            <div class="space-y-3 px-1 py-4 animate-pulse">
                @for ($i = 0; $i < 5; $i++)
                <div class="flex items-center bg-white dark:bg-gray-900 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-3">
                    <div class="flex-1 space-y-2">
                        <div class="h-4 w-3/4 bg-gray-200 dark:bg-gray-700 rounded"></div>
                        <div class="h-3 w-1/2 bg-gray-200 dark:bg-gray-700 rounded"></div>
                        <div class="h-3 w-1/3 bg-gray-200 dark:bg-gray-700 rounded"></div>
                    </div>
                    <div class="w-24 h-16 bg-gray-200 dark:bg-gray-700 rounded ml-3"></div>
                </div>
                @endfor
            </div>
        </div>
        @if ($guestRows)
        {{-- The month on a phone. A laptop's grid does not fit one, and what stood here was the
             month's events as a plain list of cards, with nothing to jump to a date by. A small
             month with a count under each day; picking a day folds it to one line and brings
             that day's rows up. The rows are the list's own (role/partials/guest-row).

             It reads the month the way the laptop's grid does (getEventsForDate(), from the
             server's map of the month), so it has the days that are over, the months before
             this one, and a series as far ahead as the grid shows it; and the filters count
             the same month it draws (filterScopeIsMonth).

             An embed in a narrow frame is not a phone: it keeps what it always had there, every
             upcoming event day by day with no month to page through, now as rows.

             v-if, so a laptop and the list view do not carry these rows as well. --}}
        <div v-if="isNarrow && currentView === 'calendar' && !isLoadingEvents" v-cloak class="gk-list" data-phone-month>
            @if (! $guestEmbed)
            <div class="gk-panel gk-month bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm">
                <button v-if="phoneDay" type="button" class="gk-month-fold" ref="phoneFold" @click="unfoldPhoneMonth" aria-expanded="false">
                    <span v-text="formatDateHeader(phoneDay)"></span><span>{{ __('messages.calendar') }}</span>
                </button>
                <template v-else>
                    {{-- Which month this is, and the way to the one before and after: the page's
                         own month buttons say "This month" and are put away on a phone. --}}
                    <div class="gk-month-title">
                        <button type="button" class="gk-month-nav" @click="navigateMonth(-1)" aria-label="{{ __('messages.previous_month') }}">
                            <svg class="{{ is_rtl() ? 'rotate-180' : '' }}" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M15.41,16.58L10.83,12L15.41,7.41L14,6L8,12L14,18L15.41,16.58Z" /></svg>
                        </button>
                        <span v-text="phoneMonthTitle" aria-live="polite"></span>
                        <button type="button" class="gk-month-nav" @click="navigateMonth(1)" aria-label="{{ __('messages.next_month') }}">
                            <svg class="{{ is_rtl() ? 'rotate-180' : '' }}" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z" /></svg>
                        </button>
                    </div>
                    <div class="gk-month-head" aria-hidden="true"><span v-for="(name, index) in phoneWeekdays" :key="'wd-' + index" v-text="name"></span></div>
                    <div class="gk-month-grid">
                        <template v-for="cell in phoneMonthCells" :key="cell.key">
                            <span v-if="!cell.date"></span>
                            <button v-else type="button" class="gk-month-day" :disabled="cell.count === 0" :data-day="cell.date"
                                    :class="{ 'gk-month-has': cell.count > 0, 'gk-month-today': cell.today, 'gk-month-past': cell.past }"
                                    :aria-current="cell.today ? 'date' : null"
                                    :aria-label="formatDateHeader(cell.date) + (cell.count ? ' (' + cell.count + ')' : '')"
                                    @click="pickPhoneDay(cell.date)">
                                <b v-text="cell.day"></b><i v-if="cell.count" v-text="cell.count"></i>
                            </button>
                        </template>
                    </div>
                </template>
            </div>
            <button v-if="phoneHasEarlierDays && !phoneShowPast" type="button" class="gk-month-earlier" @click="phoneShowPast = true">{{ $label('show_past_events') }}</button>
            @endif
            <div v-if="phoneGroups.length" class="gk-days{{ $listImageClass ? ' '.$listImageClass : '' }}" :data-list-anim="activeListAnimation !== 'none' ? activeListAnimation : null" :data-list-rtl="isRtl ? '' : null" style="--es-accent: {{ $accentColor }}">
                <section v-for="group in phoneGroups" :key="'pm-' + group.date" :id="'gk-day-' + group.date" class="gk-day" :class="{ 'gk-day-past': group.past }">
                    <div class="gk-panel gk-dayhead">
                        <span v-if="dayWord(group.date)" class="gk-dayhead-word" v-text="dayWord(group.date)"></span>
                        <h2 class="gk-dayhead-title" v-text="formatDateHeader(group.date)" {{ rtl_class($role ?? null, 'dir=rtl', '', $ownPage) }}></h2>
                    </div>
                    <ul class="gk-rows">
                        <template v-for="event in group.events" :key="'pm-' + event.uniqueKey">
                            @include('role/partials/guest-row')
                        </template>
                    </ul>
                </section>
            </div>
            {{-- Nothing on in THIS month is not an empty schedule: say which, and offer the next.
                 (With a filter on, the notice above the month says so and offers the ways out.) --}}
            <div v-else-if="!isLoadingEvents && !loadFailed && (!phoneMonth || narrowingFilterCount === 0)" class="gk-panel gk-pad gk-month-none bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm">
                @if ($guestEmbed)
                <span v-pre>{{ $label('no_scheduled_events') }}</span>
                @else
                <span>{{ __('messages.no_events') }}</span>
                <button type="button" class="gk-pill" @click="navigateMonth(1)">{{ __('messages.next_month') }}</button>
                @endif
            </div>
            @if ($guestEmbed)
            {{-- The embed's agenda is a cut of every upcoming day, so it has a way on. --}}
            @include('role/partials/list-more')
            @endif
        </div>
        @else
        <div v-show="currentView === 'calendar' && !isLoadingEvents" v-cloak class="md:hidden">
            <div v-if="mobileEventsList.length">
                <button id="showPastEventsBtn" class="text-[var(--brand-blue)] font-medium hidden mb-4 w-full text-center">
                    {{ $label('show_past_events') }}
                </button>
                <div id="mobileEventsList" :data-list-anim="activeListAnimation !== 'none' ? activeListAnimation : null" :data-list-rtl="isRtl ? '' : null" style="--es-accent: {{ $accentColor }}" class="space-y-6">
                    <template v-for="(group, groupIndex) in eventsGroupedByDate" :key="'date-' + group.date">
                        {{-- Date Header. No backdrop-blur here, on the cards below or on the list
                             view's: a blur on every date and every event (95% opaque, so it was all
                             but invisible) made a phone scroll a long schedule slowly in Firefox. --}}
                        <div class="sticky top-0 z-10 {{ $stickyBleedClass }} bg-white/95 dark:bg-gray-900/95"
                            :class="isPastEvent(group.date) ? 'past-event hidden' : ''">
                            <div class="pb-5 pt-3 px-4 flex items-center gap-4">
                                <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                                <div class="font-semibold text-gray-900 dark:text-gray-100 text-center" v-text="formatDateHeader(group.date)" {{ rtl_class($role ?? null, 'dir=rtl', '', $ownPage) }}></div>
                                <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                            </div>
                        </div>
                        {{-- Events for this date --}}
                        <div class="space-y-6" :class="isPastEvent(group.date) ? 'past-event hidden' : ''">
                            <template v-for="event in group.events" :key="'mobile-' + event.uniqueKey">
                                <div v-if="isEventVisible(event)"
                                     v-list-reveal:a="event.uniqueKey"
                                     @click="navigateToEvent(event, $event)"
                                     class="block cursor-pointer">
                                    <div class="event-item bg-white/95 dark:bg-gray-900/95 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden transition-all duration-200 hover:shadow-lg hover:bg-gray-50/95 dark:hover:bg-gray-800/95"
                                        :class="isEventPast(event) ? 'past-event hidden' : ''">
                                        <div class="flex" :class="isRtl ? 'flex-row-reverse' : ''">
                                            @include('role/partials/mobile-event-card')
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
                @include('role/partials/list-more')
            </div>
            <div v-else-if="!isLoadingEvents && !loadFailed && narrowingFilterCount > 0" class="pb-4 text-center">
                <div class="bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 py-12 px-8">
                    <div v-pre class="text-xl text-gray-500 dark:text-gray-400">
                        {{ $label('no_events_found') }}
                    </div>
                    @if (! (isset($embed) && $embed))
                    <button type="button" @click="clearFilters"
                            class="mt-4 inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        <span v-pre>{{ $label('clear_filters') }}</span>
                    </button>
                    @endif
                </div>
            </div>
            <div v-else-if="!isLoadingEvents && !loadFailed && {{ $tab != 'availability' ? 'true' : 'false' }}" class="pb-4 text-center">
                <div class="bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 py-12 px-8">
                    <div class="text-xl text-gray-500 dark:text-gray-400">
                        {{ $label('no_scheduled_events') }}
                    </div>
                </div>
            </div>
        </div>
        @endif
        @endif
    </div>

{{-- The list from a tablet up: a card for each event, under a date set between two lines.

     A guest page used to carry BOTH lists whatever the width, this one and the phone's further
     down, one of them hidden by CSS: every event was in the page twice, and a busy schedule's
     page was 62,000 elements. There it is now v-if on the width ($guestRows): the cards from a
     tablet up, the rows on a phone, never both. (For a short while in October 2026 the rows
     were the list at every width. They read as a table on a wide screen and lost what the cards
     have: the big title, the date tile, the performers and the fan buttons. The cards came
     back; what the rows had learnt to say, the price and whether any are left, came with them
     as role/partials/card-ticket-badge.) The admin and the dashboard keep both lists and the
     CSS switch, as before. --}}
{{-- List View Skeleton (Desktop) --}}
        <div v-if="currentView === 'list' && isLoadingEvents && {{ $guestRows ? 'false' : 'true' }}" {{ $guestRows ? 'v-cloak' : '' }} class="hidden md:block space-y-4 animate-pulse">
            {{-- Date Header Skeleton (matches the real header's centered translucent pill) --}}
            <div class="flex items-center gap-4">
                <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                <div class="rounded-xl bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm px-5 py-2.5">
                    <div class="h-6 w-48 bg-gray-200 dark:bg-gray-700 rounded"></div>
                </div>
                <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
            </div>
            @for ($i = 0; $i < 4; $i++)
            <div class="rounded-2xl shadow-sm overflow-hidden bg-white/95 dark:bg-gray-900/95">
                <div class="flex flex-col md:flex-row">
                    {{-- Details Column --}}
                    <div class="md:flex-1 md:min-w-0 px-5 py-6 md:px-8 lg:px-16 md:py-8 flex flex-col gap-5">
                        {{-- Title --}}
                        <div class="h-8 w-3/4 bg-gray-200 dark:bg-gray-700 rounded"></div>
                        {{-- Short description --}}
                        <div class="h-4 w-1/2 bg-gray-200 dark:bg-gray-700 rounded"></div>
                        {{-- Date Badge --}}
                        <div class="flex items-center gap-4">
                            <div class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900"></div>
                            <div class="flex flex-col gap-2">
                                <div class="h-5 w-24 bg-gray-200 dark:bg-gray-700 rounded"></div>
                                <div class="h-4 w-16 bg-gray-200 dark:bg-gray-700 rounded"></div>
                            </div>
                        </div>
                        {{-- Venue Badge --}}
                        <div class="flex items-center gap-4">
                            <div class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900"></div>
                            <div class="h-5 w-32 bg-gray-200 dark:bg-gray-700 rounded"></div>
                        </div>
                        {{-- Talent Avatars --}}
                        <div class="flex items-center gap-2">
                            <div class="flex items-center -space-x-2">
                                <div class="w-8 h-8 rounded-full bg-gray-200 dark:bg-gray-700 border-2 border-white dark:border-gray-700"></div>
                                <div class="w-8 h-8 rounded-full bg-gray-200 dark:bg-gray-700 border-2 border-white dark:border-gray-700"></div>
                            </div>
                            <div class="h-4 w-24 bg-gray-200 dark:bg-gray-700 rounded"></div>
                        </div>
                    </div>
                    {{-- Image Column --}}
                    <div class="flex-shrink-0 w-80 lg:w-96 h-64 md:h-auto bg-gray-200 dark:bg-gray-700"></div>
                </div>
            </div>
            @endfor
        </div>

{{-- List View (Desktop). The admin's and the dashboard's: a guest page has one list at every
     width, the rows below (role/partials/guest-row), which the stage lays out as the wide list
     from a tablet up (partials/guest-stage-styles). --}}
        @unless ($guestRows)
        <div {!! $guestRows ? 'v-if="currentView === \'list\' && !isLoadingEvents && !isNarrow"' : 'v-show="currentView === \'list\' && !isLoadingEvents"' !!} v-cloak :data-list-anim="activeListAnimation !== 'none' ? activeListAnimation : null" :data-list-rtl="isRtl ? '' : null" style="--es-accent: {{ $accentColor }}" class="hidden md:block {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
            {{-- Upcoming Events --}}
            <div v-if="allListGroups.length" class="space-y-8">
                <template v-for="(group, groupIndex) in allListGroups" :key="'list-d-' + group.date">
                    {{-- The end of the upcoming rows, which is above the past ones. --}}
                    <template v-if="groupIndex === firstPastGroupIndex">
                        @include('role/partials/list-more')
                    </template>
                    {{-- Past Events Divider (once, before the first all-past group). On a guest
                         page it is the kit's marker (.gk-past), which reads on whatever the owner
                         put behind the list; the admin's list is on the portal's own surface and
                         keeps its hairlines. --}}
                    @if ($guestRows)
                    <div v-if="group.events.every(e => e._isPast) && (groupIndex === 0 || !allListGroups[groupIndex - 1].events.every(e => e._isPast))"
                         class="gk-past" role="heading" aria-level="2">
                        <span class="gk-past-label"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5v4h4"/><path d="M12 7.5V12l3 2"/></svg><span>{{ $label('past_events') }}</span></span>
                    </div>
                    @else
                    <div v-if="group.events.every(e => e._isPast) && (groupIndex === 0 || !allListGroups[groupIndex - 1].events.every(e => e._isPast))"
                         class="py-4 flex items-center gap-4">
                        <div class="flex-1 h-px bg-gray-300 dark:bg-gray-600"></div>
                        <span class="text-sm font-semibold text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 rounded-full px-4 py-1 bg-white dark:bg-gray-900">
                            {{ $label('past_events') }}
                        </span>
                        <div class="flex-1 h-px bg-gray-300 dark:bg-gray-600"></div>
                    </div>
                    @endif
                    {{-- One date: header + its cards --}}
                    <div class="space-y-4">
                        {{-- Date Header: translucent card-style backing keeps the date + hairlines
                             readable on ANY guest background (solid/gradient/image) in light + dark.
                             Guard the dateless group so it never shows "Invalid Date". --}}
                        <div v-if="group.date && group.date !== 'no-date'"
                             class="flex items-center gap-4"
                             role="heading" aria-level="2">
                            <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                            <div class="rounded-xl bg-white/95 dark:bg-gray-900/95 px-5 py-2.5 text-center" {{ rtl_class($role ?? null, 'dir=rtl', '', $ownPage) }}>
                                @if ($guestRows)
                                <span v-if="dayWord(group.date)" class="me-2 text-sm font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400" v-text="dayWord(group.date)"></span>
                                @endif
                                <span class="font-semibold text-xl text-gray-900 dark:text-gray-100" v-text="formatDateHeader(group.date)"></span>
                                <span class="ms-2 text-sm font-normal text-gray-500 dark:text-gray-400">
                                    &middot; <span v-text="group.events.length"></span>&nbsp;<span v-if="group.events.length === 1">{{ __('messages.event') }}</span><span v-else>{{ __('messages.events') }}</span>
                                </span>
                            </div>
                            <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                        </div>
                        {{-- Cards for this date --}}
                        <template v-for="event in group.events" :key="'list-d-' + event.uniqueKey">
                    <div v-list-reveal:d="event.uniqueKey" @click="navigateToEvent(event, $event)" class="block cursor-pointer">
                        <div class="rounded-2xl shadow-sm overflow-hidden transition-all duration-200 hover:shadow-lg hover:-translate-y-0.5 bg-white/95 dark:bg-gray-900/95">
                            {{-- Side-by-side layout when flyer image exists --}}
                            <template v-if="event.flyer_url">
                                <div class="flex flex-col md:flex-row" :class="isRtl ? 'md:flex-row-reverse' : ''">
                                    {{-- Details Column --}}
                                    <div data-reveal-body class="md:flex-1 md:min-w-0 px-5 py-6 md:px-8 lg:px-16 md:py-8 flex flex-col gap-5">
                                        {{-- Event Title --}}
                                        <div data-reveal-title class="flex items-start gap-2">
                                            <span v-if="getEventDotColor(event)" class="inline-block w-3 h-3 rounded-full flex-shrink-0 mt-2" :style="{ backgroundColor: getEventDotColor(event) }"></span>
                                            <h2 class="font-bold text-2xl md:text-3xl leading-snug line-clamp-2 text-gray-900 dark:text-gray-100" :class="{ 'gk-w-title': event.wording }" :dir="event.wording ? event.wording.dir : (event.dir || 'auto')">
                                                <template v-if="event.wording"><template v-for="(part, pi) in event.wording.name" :key="pi">
                                                    @include('role/partials/wording-part')
                                                </template></template>
                                                <a v-else :href="getEventUrl(event)" :target="eventLinkTarget()" @click="onEventLinkClick(event, $event)" v-html="commaBreak(event.name)"></a>
                                                <svg v-if="event.is_password_protected" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="inline-block w-6 h-6 text-gray-400 ms-2 align-middle"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
                                                <span v-if="event.is_internal" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200 ms-2 align-middle">{{ __('messages.internal') }}</span><span v-else-if="event.is_draft" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200 ms-2 align-middle">{{ __('messages.draft') }}</span>
                                            </h2>
                                        </div>
                                        {{-- The wording's lines under the name, together; not one that only says where, which the
                                             venue tile below says. --}}
                                        <div v-if="event.wording && event.wording.body.some(l => !l.loc)" class="flex flex-col gap-1 mt-2">
                                            <p v-for="(line, li) in event.wording.body.filter(l => !l.loc)" :key="'w' + li" class="text-gray-600 dark:text-gray-400 gk-w-line" :dir="event.wording.dir"><template v-for="(part, pi) in line.p" :key="pi">
                                                @include('role/partials/wording-part')
                                            </template></p>
                                        </div>
                                        <p v-if="!event.wording && event.short_description && !event.is_password_protected" class="text-gray-600 dark:text-gray-400 mt-2" :dir="event.description_dir || event.dir || 'auto'" v-text="event.short_description"></p>

                                        {{-- Date Badge --}}
                                        <div v-if="event.occurrenceDate" class="flex items-center gap-4">
                                            <div data-reveal-date class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex flex-col items-center justify-center shadow-sm">
                                                <span class="text-[11px] font-bold uppercase tracking-wider leading-none pt-1 es-date-month" v-text="getMonthAbbr(event._originalOccurrenceDate || event.occurrenceDate)"></span>
                                                <span class="text-2xl font-bold text-gray-900 dark:text-white leading-none" v-text="getDayNum(event._originalOccurrenceDate || event.occurrenceDate)"></span>
                                            </div>
                                            <div class="flex flex-col">
                                                <span v-if="event.is_multi_day && event.local_end_date" class="text-lg font-semibold text-gray-900 dark:text-white" v-text="getEventTime(event)"></span>
                                                <span v-else class="text-lg font-semibold text-gray-900 dark:text-white" v-text="formatDayName(event.occurrenceDate)"></span>
                                                <span v-if="!(event.is_multi_day && event.local_end_date)" class="text-sm text-gray-500 dark:text-gray-400">
                                                    <span v-text="getEventTime(event)"></span>
                                                    <span v-if="event.duration" class="ms-1" v-text="'(' + formatDuration(event.duration) + ')'"></span>
                                                </span>
                                                <span v-else-if="event.duration" class="text-sm text-gray-500 dark:text-gray-400" v-text="formatDuration(event.duration)"></span>
                                            </div>
                                        </div>

                                        {{-- Venue Badge --}}
                                        <a v-if="event.venue_name && event.venue_guest_url && !event.is_password_protected" :href="withLang(event.venue_guest_url)" class="w-fit flex items-center gap-4 min-w-0 hover:opacity-80 transition-opacity">
                                            <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                                <img v-if="event.venue_profile_image" :src="event.venue_profile_image" class="w-11 h-11 rounded-lg object-cover" :alt="event.venue_name">
                                                <svg v-else width="24" height="24" viewBox="0 0 24 24" fill="{{ $accentColor }}" aria-hidden="true">
                                                    <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C7.58172 2 4 6.00258 4 10.5C4 14.9622 6.55332 19.8124 10.5371 21.6744C11.4657 22.1085 12.5343 22.1085 13.4629 21.6744C17.4467 19.8124 20 14.9622 20 10.5C20 6.00258 16.4183 2 12 2ZM12 12C13.1046 12 14 11.1046 14 10C14 8.89543 13.1046 8 12 8C10.8954 8 10 8.89543 10 10C10 11.1046 10.8954 12 12 12Z" />
                                                </svg>
                                            </div>
                                            <span class="text-lg font-semibold text-gray-900 dark:text-white line-clamp-2 hover:underline" v-html="commaBreak(event.venue_name)" :dir="event.venue_dir || 'auto'"></span>
                                            <svg class="w-5 h-5 flex-shrink-0 fill-gray-900 dark:fill-gray-100 opacity-70" :class="isRtl ? 'scale-x-[-1]' : ''" viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z"/>
                                            </svg>
                                        </a>
                                        <div v-else-if="event.venue_name && !event.is_password_protected" class="flex items-center gap-4 min-w-0">
                                            <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                                <img v-if="event.venue_profile_image" :src="event.venue_profile_image" class="w-11 h-11 rounded-lg object-cover" :alt="event.venue_name">
                                                <svg v-else width="24" height="24" viewBox="0 0 24 24" fill="{{ $accentColor }}" aria-hidden="true">
                                                    <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C7.58172 2 4 6.00258 4 10.5C4 14.9622 6.55332 19.8124 10.5371 21.6744C11.4657 22.1085 12.5343 22.1085 13.4629 21.6744C17.4467 19.8124 20 14.9622 20 10.5C20 6.00258 16.4183 2 12 2ZM12 12C13.1046 12 14 11.1046 14 10C14 8.89543 13.1046 8 12 8C10.8954 8 10 8.89543 10 10C10 11.1046 10.8954 12 12 12Z" />
                                                </svg>
                                            </div>
                                            <span class="text-lg font-semibold text-gray-900 dark:text-white line-clamp-2" v-html="commaBreak(event.venue_name)" :dir="event.venue_dir || 'auto'"></span>
                                        </div>

                                        {{-- RSVP Free Badge --}}
                                        <div v-if="event.rsvp_enabled && !event.is_password_protected" class="flex items-center gap-4">
                                            <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                                <svg width="24" height="24" viewBox="0 0 20 20" fill="{{ $accentColor }}" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M5.5 3A2.5 2.5 0 003 5.5v2.879a2.5 2.5 0 00.732 1.767l7.5 7.5a2.5 2.5 0 003.536 0l2.878-2.878a2.5 2.5 0 000-3.536l-7.5-7.5A2.5 2.5 0 008.38 3H5.5zM6 7a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                                </svg>
                                            </div>
                                            <div class="flex flex-col">
                                                <span class="text-lg font-semibold text-gray-900 dark:text-white">{{ $label('free_entry') }}</span>
                                            </div>
                                        </div>

                                        @includeWhen($guestRows, 'role/partials/card-ticket-badge')

                                        {{-- Ticket Price Badge: the price an owner typed for an event sold somewhere
                                             else. An event that used to be sold elsewhere and is sold here now keeps
                                             that price saved, so on a guest page it stands aside for our own line
                                             above, as it does on a phone's row: one card, one price. --}}
                                        <div v-if="!event.rsvp_enabled && event.registration_url && event.ticket_price != null && !event.is_password_protected{!! $guestRows ? ' && !cardHasTickets(event)' : '' !!}" class="flex items-center gap-4">
                                            <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                                <svg width="24" height="24" viewBox="0 0 20 20" fill="{{ $accentColor }}" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M5.5 3A2.5 2.5 0 003 5.5v2.879a2.5 2.5 0 00.732 1.767l7.5 7.5a2.5 2.5 0 003.536 0l2.878-2.878a2.5 2.5 0 000-3.536l-7.5-7.5A2.5 2.5 0 008.38 3H5.5zM6 7a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                                </svg>
                                            </div>
                                            <div class="flex flex-col">
                                                <span class="text-lg font-semibold text-gray-900 dark:text-white">
                                                    <span v-if="event.sold_out_elsewhere">{{ __('messages.sold_out') }}</span>
                                                    <span v-else-if="event.ticket_price == 0 && !event.ticket_price_label">{{ $label('free_entry') }}</span>
                                                    <span v-else v-text="event.ticket_price_label || formatPrice(event.ticket_price, event.ticket_currency_code)"></span>
                                                </span>
                                                <span v-if="event.coupon_code || event.coupon_discount_label" class="text-sm text-gray-500 dark:text-gray-400"><span v-if="event.coupon_code">{{ __('messages.coupon_code') }}: <bdi v-text="event.coupon_code"></bdi></span><span v-if="event.coupon_code && event.coupon_discount_label"> &bull; </span><bdi v-if="event.coupon_discount_label" v-text="event.coupon_discount_label"></bdi></span>
                                            </div>
                                        </div>

                                        {{-- Talent Avatars + Names --}}
                                        <div v-if="event.talent && event.talent.length > 0 && !event.is_password_protected" class="flex items-center gap-2 my-2">
                                            <div data-reveal-pop class="flex items-center -space-x-2" :class="isRtl ? 'space-x-reverse' : ''">
                                                <template v-for="(t, tIndex) in event.talent.slice(0, 5)" :key="'ta-' + tIndex">
                                                    <img v-if="t.profile_image" :src="t.profile_image" class="w-8 h-8 rounded-full object-cover border-2 border-white dark:border-gray-700" :alt="t.name" :title="t.name">
                                                    <div v-else class="w-8 h-8 rounded-full border-2 border-white dark:border-gray-700 bg-gray-200 dark:bg-gray-600 flex items-center justify-center" :title="t.name">
                                                        <span class="text-[11px] font-medium text-gray-500 dark:text-gray-400" v-text="t.name.charAt(0).toUpperCase()"></span>
                                                    </div>
                                                </template>
                                            </div>
                                            <template v-for="(t, tIndex) in event.talent" :key="'tn-' + tIndex">
                                                <span v-if="tIndex > 0" class="text-base text-gray-600 dark:text-gray-300">, </span>
                                                <a v-if="t.guest_url" :href="t.guest_url" class="text-base text-gray-600 dark:text-gray-300 hover:opacity-80 hover:underline transition-opacity truncate" v-html="commaBreak(t.name)" :dir="t.dir || 'auto'"></a>
                                                <span v-else class="text-base text-gray-600 dark:text-gray-300 truncate" v-html="commaBreak(t.name)" :dir="t.dir || 'auto'"></span>
                                            </template>
                                            <svg v-if="event.talent.some(t => t.guest_url)" class="w-5 h-5 flex-shrink-0 fill-gray-900 dark:fill-gray-100 opacity-70" :class="isRtl ? 'scale-x-[-1]' : ''" viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z"/>
                                            </svg>
                                        </div>

                                        {{-- Video Thumbnails --}}
                                        <div v-if="event.videos && event.videos.length > 0 && !event.is_password_protected && event.fan_videos_enabled" class="mt-3 space-y-2">
                                            {{-- Playing video iframe (full width, above thumbnails) --}}
                                            <div v-if="event.videos.some((v, i) => playingVideo === event.uniqueKey + '-' + i)"
                                                 class="w-full aspect-video rounded-lg overflow-hidden shadow-sm" @click.stop>
                                                <template v-for="(vid, vidIdx) in event.videos" :key="'playing-' + vidIdx">
                                                    <iframe v-if="playingVideo === event.uniqueKey + '-' + vidIdx && vid.embed_url"
                                                            :src="vid.embed_url + '?autoplay=1'"
                                                            class="w-full h-full" frameborder="0"
                                                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                                            allowfullscreen></iframe>
                                                </template>
                                            </div>
                                            {{-- Thumbnail row --}}
                                            <div class="flex gap-2 overflow-x-auto">
                                                <div v-for="(vid, vidIdx) in event.videos" :key="'vid-' + vidIdx"
                                                     @click.stop="playVideo(event.uniqueKey + '-' + vidIdx)"
                                                     class="relative flex-shrink-0 w-28 h-20 rounded-lg overflow-hidden shadow-sm group/vid cursor-pointer"
                                                     :class="playingVideo === event.uniqueKey + '-' + vidIdx ? 'ring-2 ring-blue-500' : ''">
                                                    <img :src="vid.thumbnail_url" class="w-full h-full object-cover" alt="">
                                                    <div class="absolute inset-0 flex items-center justify-center"
                                                         :class="playingVideo === event.uniqueKey + '-' + vidIdx ? 'bg-black/50' : 'bg-black/30'">
                                                        <svg v-if="playingVideo !== event.uniqueKey + '-' + vidIdx"
                                                             class="w-8 h-8 text-white opacity-80 group-hover/vid:opacity-100"
                                                             viewBox="0 0 24 24" fill="currentColor">
                                                            <path d="M8 5v14l11-7z"/>
                                                        </svg>
                                                        <svg v-else class="w-6 h-6 text-white"
                                                             viewBox="0 0 24 24" fill="currentColor">
                                                            <path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/>
                                                        </svg>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Photo Thumbnails --}}
                                        <div v-if="event.photos && event.photos.length > 0 && !event.is_password_protected && event.fan_photos_enabled" class="mt-3">
                                            <div class="flex gap-2 overflow-x-auto">
                                                <div v-for="(photo, photoIdx) in event.photos" :key="'photo-' + photoIdx"
                                                     class="relative flex-shrink-0 w-28 h-20 rounded-lg overflow-hidden shadow-sm">
                                                    <img :src="photo.url" class="w-full h-full object-cover" alt="" loading="lazy">
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Recent Comments --}}
                                        <div v-if="event.recent_comments && event.recent_comments.length > 0 && !event.is_password_protected && event.fan_comments_enabled" class="space-y-1.5" :dir="isRtl ? 'rtl' : 'ltr'">
                                            <div v-for="(comment, cIdx) in event.recent_comments" :key="'c-' + cIdx"
                                                 class="flex items-start gap-2 text-sm text-gray-500 dark:text-gray-400">
                                                <svg class="h-4 w-4 flex-shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd" d="M3.43 2.524A41.29 41.29 0 0110 2c2.236 0 4.43.18 6.57.524 1.437.231 2.43 1.49 2.43 2.902v5.148c0 1.413-.993 2.67-2.43 2.902a41.202 41.202 0 01-5.183.501.78.78 0 00-.528.224l-3.579 3.58A.75.75 0 016 17.25v-3.443a41.033 41.033 0 01-2.57-.33C2.993 13.244 2 11.986 2 10.574V5.426c0-1.413.993-2.67 2.43-2.902z" clip-rule="evenodd" />
                                                </svg>
                                                <span>"<span v-text="comment.text"></span>" - <span class="font-medium" v-text="comment.author"></span></span>
                                            </div>
                                        </div>

                                        {{-- Polls --}}
                                        <div v-if="event.polls && event.polls.length > 0 && !event.is_password_protected" class="space-y-3" @click.stop>
                                            <div v-for="poll in event.polls" :key="poll.id"
                                                 class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                                                <h4 class="font-semibold text-sm text-gray-900 dark:text-gray-100 mb-3"
                                                    v-text="poll.question"></h4>
                                                <div v-if="poll.user_vote === null && poll.is_active">
                                                    <button v-for="(option, idx) in poll.options" :key="idx"
                                                            @click.stop="votePoll(event, poll, idx, $event)"
                                                            :disabled="votingPoll[poll.id] != null"
                                                            class="w-full text-start px-3 py-2.5 mb-1.5 text-sm rounded-lg border transition-all duration-200"
                                                            :class="votingPoll[poll.id] != null && votingPoll[poll.id] !== idx ? 'opacity-40 border-gray-300 dark:border-gray-600' : 'border-gray-300 dark:border-gray-600 hover:border-gray-500'"
                                                            :style="votingPoll[poll.id] === idx ? { borderColor: accentColor, backgroundColor: accentColor + '15' } : {}"
                                                            >
                                                        <span v-text="option" class="dark:text-gray-200" :class="votingPoll[poll.id] === idx ? 'font-medium' : ''"></span>
                                                    </button>
                                                    @guest
                                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                        <a href="{{ app_url('/login') }}" class="underline">{{ __('messages.sign_in_to_vote') }}</a>
                                                    </p>
                                                    @endguest
                                                </div>
                                                <div v-else>
                                                    <div v-for="(option, idx) in poll.options" :key="idx" class="mb-2.5">
                                                        <div class="flex justify-between text-sm mb-1">
                                                            <span class="flex items-center gap-1 text-gray-800 dark:text-gray-200" :class="{ 'font-semibold': getVoteCount(poll, idx) === getMaxVoteCount(poll) && poll.total_votes > 0 }">
                                                                <span v-text="option"></span>
                                                                <svg v-if="idx === poll.user_vote" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 shrink-0" :style="{ color: accentColor }">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                                                </svg>
                                                            </span>
                                                            <span class="text-gray-500 dark:text-gray-400 text-xs tabular-nums">
                                                                <span v-text="getVoteCount(poll, idx)"></span> (<span v-text="getVotePercent(poll, idx)"></span>%)
                                                            </span>
                                                        </div>
                                                        <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2.5">
                                                            <div class="h-2.5 rounded-full"
                                                                 :style="{
                                                                     width: (pollAnimating[poll.id] ? 0 : Math.max(getVotePercent(poll, idx), poll.total_votes > 0 ? 2 : 0)) + '%',
                                                                     backgroundColor: idx === poll.user_vote ? accentColor : (getVoteCount(poll, idx) === getMaxVoteCount(poll) && poll.total_votes > 0 ? accentColor + '80' : '#9ca3af'),
                                                                     boxShadow: idx === poll.user_vote ? '0 0 8px ' + accentColor + '40' : 'none',
                                                                     transition: 'width 700ms ease-out',
                                                                     transitionDelay: (idx * 120) + 'ms'
                                                                 }"></div>
                                                        </div>
                                                    </div>
                                                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-3">
                                                        <span v-text="poll.total_votes"></span> {{ __('messages.votes') }}
                                                        <span v-if="!poll.is_active" class="ms-1">&middot; {{ __('messages.poll_closed_status') }}</span>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Mini Timeline for Parts --}}
                                        <div v-if="event.parts && event.parts.length > 0 && !event.is_password_protected" :dir="isRtl ? 'rtl' : 'ltr'">
                                            <div class="relative ps-2">
                                                <div class="absolute top-1 bottom-1 w-0.5 start-0" :style="'background-color: {{ $accentColor }}30'"></div>
                                                <div class="space-y-2">
                                                    <div v-for="(part, partIndex) in event.parts.slice(0, 4)" :key="'p-' + partIndex" class="relative flex items-start gap-2">
                                                        <div class="absolute top-1.5 w-1.5 h-1.5 rounded-full flex-shrink-0 -start-[3px]" :style="'background-color: {{ $accentColor }}'"></div>
                                                        <div class="ps-3">
                                                            <span class="text-sm text-gray-700 dark:text-gray-300" v-html="commaBreak(part.name)"></span>
                                                            <span v-if="part.start_time" class="text-xs ms-1 text-gray-500 dark:text-gray-400" v-text="part.start_time"></span>
                                                        </div>
                                                    </div>
                                                    <div v-if="event.parts.length > 4" class="text-xs text-gray-500 dark:text-gray-400 ps-3">
                                                        +<span v-text="event.parts.length - 4"></span> {{ __('messages.more') }}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Action buttons row --}}
                                        <div class="flex flex-wrap items-center gap-2">
                                                <button v-if="event.fan_photos_enabled" @click.stop="togglePhotoForm(event, $event)"
                                                        class="hover-accent inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 text-sm font-medium text-gray-900 dark:text-white rounded-md transition-all duration-200 hover:scale-105 hover:shadow-md border"
                                                        style="border-color: {{ $accentColor }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
                                                    {{ $label('add_photo') }}
                                                </button>
                                                <button v-if="event.fan_videos_enabled" @click.stop="toggleVideoForm(event, $event)"
                                                        class="hover-accent inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 text-sm font-medium text-gray-900 dark:text-white rounded-md transition-all duration-200 hover:scale-105 hover:shadow-md border"
                                                        style="border-color: {{ $accentColor }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
                                                    {{ $label('add_video') }}
                                                </button>
                                                <button v-if="event.fan_comments_enabled" @click.stop="toggleCommentForm(event, $event)"
                                                        class="hover-accent inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 text-sm font-medium text-gray-900 dark:text-white rounded-md transition-all duration-200 hover:scale-105 hover:shadow-md border"
                                                        style="border-color: {{ $accentColor }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z" /></svg>
                                                    {{ $label('add_comment') }}
                                                </button>
                                        </div>

                                        {{-- Video form --}}
                                        <form v-if="openVideoForm[event.uniqueKey]" @click.stop
                                              method="POST" :action="event.submit_video_url">
                                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                            <input v-if="event.days_of_week" type="hidden" name="event_date" :value="event.occurrenceDate">
                                            <div class="flex flex-col gap-2">
                                                <select v-if="event.parts.length > 0" name="event_part_id"
                                                        class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
                                                    <option value="">{{ __('messages.general') }}</option>
                                                    <option v-for="part in event.parts" :key="part.id" :value="part.id" v-text="part.name"></option>
                                                </select>
                                                <input type="text" name="youtube_url" placeholder="{{ __('messages.paste_youtube_url') }}"
                                                       class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2" required>
                                                <button type="submit" class="self-start px-4 py-2 border border-transparent text-sm rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md"
                                                        style="background-color: {{ $accentColor }}; color: {{ $contrastColor }}">{{ __('messages.submit') }}</button>
                                            </div>
                                        </form>

                                        {{-- Photo form --}}
                                        <form v-if="openPhotoForm[event.uniqueKey]" @click.stop
                                              method="POST" :action="event.submit_photo_url" enctype="multipart/form-data"
                                              :data-key="event.uniqueKey">
                                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                            <input v-if="event.days_of_week" type="hidden" name="event_date" :value="event.occurrenceDate">
                                            <div class="flex flex-col gap-2">
                                                <select v-if="event.parts.length > 0" name="event_part_id"
                                                        class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
                                                    <option value="">{{ __('messages.general') }}</option>
                                                    <option v-for="part in event.parts" :key="part.id" :value="part.id" v-text="part.name"></option>
                                                </select>
                                                <div @click="$event.currentTarget.querySelector('input[type=file]').click()"
                                                     @dragover.prevent="$event.currentTarget.style.borderColor = '{{ $accentColor }}'"
                                                     @dragenter.prevent="$event.currentTarget.style.borderColor = '{{ $accentColor }}'"
                                                     @dragleave.prevent="$event.currentTarget.style.borderColor = ''"
                                                     @drop.prevent="const zone = $event.currentTarget; zone.style.borderColor = ''; const f = $event.dataTransfer.files[0]; if (f && f.type.startsWith('image/')) { const inp = zone.querySelector('input[type=file]'); inp.files = $event.dataTransfer.files; const r = new FileReader(); r.onload = ev => { zone.querySelector('.photo-dropzone-preview img').src = ev.target.result; zone.querySelector('.photo-dropzone-placeholder').classList.add('hidden'); zone.querySelector('.photo-dropzone-preview').classList.remove('hidden'); zone.closest('form').querySelector('.photo-submit-btn').classList.remove('hidden'); const camBtn = zone.closest('form').querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.add('hidden'); }; r.readAsDataURL(f); }"
                                                     class="rounded-lg border-2 border-dashed border-gray-300 dark:border-gray-600 hover:border-gray-400 dark:hover:border-gray-500 cursor-pointer transition-colors">
                                                    <div class="photo-dropzone-placeholder flex flex-col items-center justify-center py-6 text-gray-500 dark:text-gray-400">
                                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8 mb-1" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
                                                        <span class="text-sm hidden sm:inline">{{ __('messages.drag_photo_or_click') }}</span>
                                                        <span class="text-sm sm:hidden">{{ __('messages.choose_from_library') }}</span>
                                                    </div>
                                                    <div class="photo-dropzone-preview hidden relative p-2">
                                                        <img src="" class="rounded-lg max-h-48 mx-auto object-cover">
                                                        <button type="button" @click.stop="const zone = $event.target.closest('.rounded-lg.border-dashed'); zone.querySelector('.photo-dropzone-placeholder').classList.remove('hidden'); zone.querySelector('.photo-dropzone-preview').classList.add('hidden'); zone.querySelector('input[type=file]').value = ''; zone.closest('form').querySelector('.photo-submit-btn').classList.add('hidden'); const camBtn = zone.closest('form').querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.remove('hidden'); const camInp = zone.closest('form').querySelector('.camera-input'); if (camInp) camInp.value = '';" class="absolute top-3 {{ $role?->isRtl() ? 'left-3' : 'right-3' }} bg-black/60 hover:bg-black/80 text-white rounded-full w-6 h-6 flex items-center justify-center text-sm leading-none">&times;</button>
                                                    </div>
                                                    <input type="file" name="photo" accept="image/*" class="hidden"
                                                           @change="if ($event.target.files[0]) { const zone = $event.target.closest('.rounded-lg.border-dashed'); const r = new FileReader(); r.onload = e => { zone.querySelector('.photo-dropzone-preview img').src = e.target.result; zone.querySelector('.photo-dropzone-placeholder').classList.add('hidden'); zone.querySelector('.photo-dropzone-preview').classList.remove('hidden'); zone.closest('form').querySelector('.photo-submit-btn').classList.remove('hidden'); const camBtn = zone.closest('form').querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.add('hidden'); }; r.readAsDataURL($event.target.files[0]); }">
                                                </div>
                                                <button type="button" @click="$event.currentTarget.closest('form').querySelector('.camera-input').click()"
                                                        class="photo-camera-btn sm:hidden w-full inline-flex items-center justify-center gap-2 px-4 py-3 text-sm font-medium rounded-lg border-2 transition-colors"
                                                        style="border-color: {{ $accentColor }}; color: {{ $accentColor }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
                                                    {{ __('messages.take_photo') }}
                                                </button>
                                                <input type="file" accept="image/*" capture="environment" class="camera-input hidden"
                                                       @change="if ($event.target.files[0]) { const form = $event.target.closest('form'); const zone = form.querySelector('.rounded-lg.border-dashed'); const inp = form.querySelector('input[name=photo]'); inp.files = $event.target.files; const r = new FileReader(); r.onload = e => { zone.querySelector('.photo-dropzone-preview img').src = e.target.result; zone.querySelector('.photo-dropzone-placeholder').classList.add('hidden'); zone.querySelector('.photo-dropzone-preview').classList.remove('hidden'); form.querySelector('.photo-submit-btn').classList.remove('hidden'); const camBtn = form.querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.add('hidden'); }; r.readAsDataURL($event.target.files[0]); }">
                                                <button type="submit" class="photo-submit-btn hidden self-start px-4 py-2 border border-transparent text-sm rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md"
                                                        style="background-color: {{ $accentColor }}; color: {{ $contrastColor }}">{{ __('messages.upload_photo') }}</button>
                                            </div>
                                        </form>

                                        {{-- Comment form --}}
                                        <form v-if="openCommentForm[event.uniqueKey]" @click.stop
                                              method="POST" :action="event.submit_comment_url">
                                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                            <input v-if="event.days_of_week" type="hidden" name="event_date" :value="event.occurrenceDate">
                                            <div class="flex flex-col gap-2">
                                                <select v-if="event.parts.length > 0" name="event_part_id"
                                                        class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
                                                    <option value="">{{ __('messages.general') }}</option>
                                                    <option v-for="part in event.parts" :key="part.id" :value="part.id" v-text="part.name"></option>
                                                </select>
                                                <textarea name="comment" placeholder="{{ __('messages.write_a_comment') }}" maxlength="1000"
                                                          class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2" rows="2" required></textarea>
                                                <button type="submit" class="self-start px-4 py-2 border border-transparent text-sm rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md"
                                                        style="background-color: {{ $accentColor }}; color: {{ $contrastColor }}">{{ __('messages.submit') }}</button>
                                            </div>
                                        </form>

                                        <a v-if="event.can_edit" :href="editUrl(event)"
                                           class="text-sm {{ $route == 'admin' ? 'font-medium text-[var(--brand-blue)] hover:underline' : 'text-gray-500 dark:text-gray-400 hover:underline hover:text-gray-700 dark:hover:text-gray-200' }}"
                                           @click.stop>
                                            {{ __('messages.edit_event') }}
                                        </a>
                                    </div>
                                    {{-- Flyer Image Column: about 320px wide, so the 480 or 960 derivative, with
                                         the original's size to hold the column's shape while it loads. A duplicate of
                                         the title's link, so out of the tab order and the accessibility tree. --}}
                                    <div v-if="!event.is_password_protected" data-reveal-media class="md:w-[35%] md:flex-shrink-0">
                                        <a :href="getEventUrl(event)" :target="eventLinkTarget()" @click="onEventLinkClick(event, $event)" tabindex="-1" aria-hidden="true" class="block">
                                            <img :src="event.flyer_thumb_url || event.flyer_url" :srcset="event.flyer_srcset || null" sizes="320px" loading="lazy" :width="event.flyer_width || null" :height="event.flyer_height || null" :class="event._isPast ? 'grayscale' : ''" class="w-full" :alt="event.name">
                                        </a>
                                    </div>
                                </div>
                            </template>

                            {{-- Stacked layout when no flyer image --}}
                            <template v-else>
                                {{-- Hero Banner (only when no flyer): the venue's or an act's header at 960
                                     (EventImages::cardImageFields()). The gradient lets clicks through to the link. --}}
                                <div v-if="getHeaderImage(event) && !event.is_password_protected" data-reveal-media class="h-40 relative overflow-hidden">
                                    <a :href="getEventUrl(event)" :target="eventLinkTarget()" @click="onEventLinkClick(event, $event)" tabindex="-1" aria-hidden="true" class="block w-full h-full">
                                        <img :src="getHeaderImage(event)" loading="lazy" :class="event._isPast ? 'grayscale' : ''" class="w-full h-full object-cover" :alt="event.name" v-on:error="$event?.target?.closest('.h-40') && ($event.target.closest('.h-40').style.display='none')">
                                    </a>
                                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent pointer-events-none"></div>
                                </div>

                                {{-- Content --}}
                                <div data-reveal-body class="px-5 py-6 md:px-8 lg:px-16 md:py-8 flex flex-col gap-5">
                                    {{-- Event Title --}}
                                    <div data-reveal-title class="flex items-start gap-2">
                                        <span v-if="getEventDotColor(event)" class="inline-block w-3 h-3 rounded-full flex-shrink-0 mt-2" :style="{ backgroundColor: getEventDotColor(event) }"></span>
                                        <h2 class="font-bold text-2xl md:text-3xl leading-snug line-clamp-2 text-gray-900 dark:text-gray-100" :class="{ 'gk-w-title': event.wording }" :dir="event.wording ? event.wording.dir : (event.dir || 'auto')">
                                            <template v-if="event.wording"><template v-for="(part, pi) in event.wording.name" :key="pi">
                                                @include('role/partials/wording-part')
                                            </template></template>
                                            <a v-else :href="getEventUrl(event)" :target="eventLinkTarget()" @click="onEventLinkClick(event, $event)" v-html="commaBreak(event.name)"></a>
                                            <svg v-if="event.is_password_protected" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="inline-block w-6 h-6 text-gray-400 ms-2 align-middle"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
                                            <span v-if="event.is_internal" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200 ms-2 align-middle">{{ __('messages.internal') }}</span><span v-else-if="event.is_draft" class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200 ms-2 align-middle">{{ __('messages.draft') }}</span>
                                        </h2>
                                    </div>
                                    {{-- The wording's lines under the name, together; not one that only says where, which the
                                         venue tile below says. --}}
                                    <div v-if="event.wording && event.wording.body.some(l => !l.loc)" class="flex flex-col gap-1 mt-2">
                                        <p v-for="(line, li) in event.wording.body.filter(l => !l.loc)" :key="'w' + li" class="text-gray-600 dark:text-gray-400 gk-w-line" :dir="event.wording.dir"><template v-for="(part, pi) in line.p" :key="pi">
                                            @include('role/partials/wording-part')
                                        </template></p>
                                    </div>
                                    <p v-if="!event.wording && event.short_description && !event.is_password_protected" class="text-gray-600 dark:text-gray-400 mt-2" :dir="event.description_dir || event.dir || 'auto'" v-text="event.short_description"></p>

                                    {{-- Date Badge --}}
                                    <div v-if="event.occurrenceDate" class="flex items-center gap-4">
                                        <div data-reveal-date class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex flex-col items-center justify-center shadow-sm">
                                            <span class="text-[11px] font-bold uppercase tracking-wider leading-none pt-1 es-date-month" v-text="getMonthAbbr(event._originalOccurrenceDate || event.occurrenceDate)"></span>
                                            <span class="text-2xl font-bold text-gray-900 dark:text-white leading-none" v-text="getDayNum(event._originalOccurrenceDate || event.occurrenceDate)"></span>
                                        </div>
                                        <div class="flex flex-col">
                                            <span v-if="event.is_multi_day && event.local_end_date" class="text-lg font-semibold text-gray-900 dark:text-white" v-text="getEventTime(event)"></span>
                                            <span v-else class="text-lg font-semibold text-gray-900 dark:text-white" v-text="formatDayName(event.occurrenceDate)"></span>
                                            <span v-if="!(event.is_multi_day && event.local_end_date)" class="text-sm text-gray-500 dark:text-gray-400">
                                                <span v-text="getEventTime(event)"></span>
                                                <span v-if="event.duration" class="ms-1" v-text="'(' + formatDuration(event.duration) + ')'"></span>
                                            </span>
                                            <span v-else-if="event.duration" class="text-sm text-gray-500 dark:text-gray-400" v-text="formatDuration(event.duration)"></span>
                                        </div>
                                    </div>

                                    {{-- Venue Badge --}}
                                    <a v-if="event.venue_name && event.venue_guest_url && !event.is_password_protected" :href="withLang(event.venue_guest_url)" class="w-fit flex items-center gap-4 hover:opacity-80 transition-opacity">
                                        <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                            <img v-if="event.venue_profile_image" :src="event.venue_profile_image" class="w-11 h-11 rounded-lg object-cover" :alt="event.venue_name">
                                            <svg v-else width="24" height="24" viewBox="0 0 24 24" fill="{{ $accentColor }}" aria-hidden="true">
                                                <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C7.58172 2 4 6.00258 4 10.5C4 14.9622 6.55332 19.8124 10.5371 21.6744C11.4657 22.1085 12.5343 22.1085 13.4629 21.6744C17.4467 19.8124 20 14.9622 20 10.5C20 6.00258 16.4183 2 12 2ZM12 12C13.1046 12 14 11.1046 14 10C14 8.89543 13.1046 8 12 8C10.8954 8 10 8.89543 10 10C10 11.1046 10.8954 12 12 12Z" />
                                            </svg>
                                        </div>
                                        <span class="text-lg font-semibold text-gray-900 dark:text-white truncate hover:underline" v-html="commaBreak(event.venue_name)" :dir="event.venue_dir || 'auto'"></span>
                                        <svg class="w-5 h-5 flex-shrink-0 fill-gray-900 dark:fill-gray-100 opacity-70" :class="isRtl ? 'scale-x-[-1]' : ''" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z"/>
                                        </svg>
                                    </a>
                                    <div v-else-if="event.venue_name && !event.is_password_protected" class="flex items-center gap-4">
                                        <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                            <img v-if="event.venue_profile_image" :src="event.venue_profile_image" class="w-11 h-11 rounded-lg object-cover" :alt="event.venue_name">
                                            <svg v-else width="24" height="24" viewBox="0 0 24 24" fill="{{ $accentColor }}" aria-hidden="true">
                                                <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C7.58172 2 4 6.00258 4 10.5C4 14.9622 6.55332 19.8124 10.5371 21.6744C11.4657 22.1085 12.5343 22.1085 13.4629 21.6744C17.4467 19.8124 20 14.9622 20 10.5C20 6.00258 16.4183 2 12 2ZM12 12C13.1046 12 14 11.1046 14 10C14 8.89543 13.1046 8 12 8C10.8954 8 10 8.89543 10 10C10 11.1046 10.8954 12 12 12Z" />
                                            </svg>
                                        </div>
                                        <span class="text-lg font-semibold text-gray-900 dark:text-white truncate" v-html="commaBreak(event.venue_name)" :dir="event.venue_dir || 'auto'"></span>
                                    </div>

                                    {{-- RSVP Free Badge --}}
                                    <div v-if="event.rsvp_enabled && !event.is_password_protected" class="flex items-center gap-4">
                                        <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                            <svg width="24" height="24" viewBox="0 0 20 20" fill="{{ $accentColor }}" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M5.5 3A2.5 2.5 0 003 5.5v2.879a2.5 2.5 0 00.732 1.767l7.5 7.5a2.5 2.5 0 003.536 0l2.878-2.878a2.5 2.5 0 000-3.536l-7.5-7.5A2.5 2.5 0 008.38 3H5.5zM6 7a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                            </svg>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-lg font-semibold text-gray-900 dark:text-white">{{ $label('free_entry') }}</span>
                                        </div>
                                    </div>

                                    @includeWhen($guestRows, 'role/partials/card-ticket-badge')

                                    {{-- Ticket Price Badge --}}
                                    <div v-if="!event.rsvp_enabled && event.registration_url && event.ticket_price != null && !event.is_password_protected{!! $guestRows ? ' && !cardHasTickets(event)' : '' !!}" class="flex items-center gap-4">
                                        <div data-reveal-tile class="flex-shrink-0 w-16 h-16 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 flex items-center justify-center shadow-sm">
                                            <svg width="24" height="24" viewBox="0 0 20 20" fill="{{ $accentColor }}" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M5.5 3A2.5 2.5 0 003 5.5v2.879a2.5 2.5 0 00.732 1.767l7.5 7.5a2.5 2.5 0 003.536 0l2.878-2.878a2.5 2.5 0 000-3.536l-7.5-7.5A2.5 2.5 0 008.38 3H5.5zM6 7a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                            </svg>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-lg font-semibold text-gray-900 dark:text-white">
                                                <span v-if="event.sold_out_elsewhere">{{ __('messages.sold_out') }}</span>
                                                    <span v-else-if="event.ticket_price == 0 && !event.ticket_price_label">{{ $label('free_entry') }}</span>
                                                <span v-else v-text="event.ticket_price_label || formatPrice(event.ticket_price, event.ticket_currency_code)"></span>
                                            </span>
                                            <span v-if="event.coupon_code || event.coupon_discount_label" class="text-sm text-gray-500 dark:text-gray-400"><span v-if="event.coupon_code">{{ __('messages.coupon_code') }}: <bdi v-text="event.coupon_code"></bdi></span><span v-if="event.coupon_code && event.coupon_discount_label"> &bull; </span><bdi v-if="event.coupon_discount_label" v-text="event.coupon_discount_label"></bdi></span>
                                        </div>
                                    </div>

                                    {{-- Talent Avatars + Names --}}
                                    <div v-if="event.talent && event.talent.length > 0 && !event.is_password_protected" class="flex items-center gap-2 my-2">
                                        <div data-reveal-pop class="flex items-center -space-x-2" :class="isRtl ? 'space-x-reverse' : ''">
                                            <template v-for="(t, tIndex) in event.talent.slice(0, 5)" :key="'ta-' + tIndex">
                                                <img v-if="t.profile_image" :src="t.profile_image" class="w-8 h-8 rounded-full object-cover border-2 border-white dark:border-gray-700" :alt="t.name" :title="t.name">
                                                <div v-else class="w-8 h-8 rounded-full border-2 border-white dark:border-gray-700 bg-gray-200 dark:bg-gray-600 flex items-center justify-center" :title="t.name">
                                                    <span class="text-[11px] font-medium text-gray-500 dark:text-gray-400" v-text="t.name.charAt(0).toUpperCase()"></span>
                                                </div>
                                            </template>
                                        </div>
                                        <template v-for="(t, tIndex) in event.talent" :key="'tn2-' + tIndex">
                                            <span v-if="tIndex > 0" class="text-base text-gray-600 dark:text-gray-300">, </span>
                                            <a v-if="t.guest_url" :href="t.guest_url" class="text-base text-gray-600 dark:text-gray-300 hover:opacity-80 hover:underline transition-opacity truncate" v-html="commaBreak(t.name)" :dir="t.dir || 'auto'"></a>
                                            <span v-else class="text-base text-gray-600 dark:text-gray-300 truncate" v-html="commaBreak(t.name)" :dir="t.dir || 'auto'"></span>
                                        </template>
                                        <svg v-if="event.talent.some(t => t.guest_url)" class="w-5 h-5 flex-shrink-0 fill-gray-900 dark:fill-gray-100 opacity-70" :class="isRtl ? 'scale-x-[-1]' : ''" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z"/>
                                        </svg>
                                    </div>

                                    {{-- Video Thumbnails --}}
                                    <div v-if="event.videos && event.videos.length > 0 && !event.is_password_protected && event.fan_videos_enabled" class="mt-3 space-y-2">
                                        {{-- Playing video iframe (full width, above thumbnails) --}}
                                        <div v-if="event.videos.some((v, i) => playingVideo === event.uniqueKey + '-' + i)"
                                             class="w-full aspect-video rounded-lg overflow-hidden shadow-sm" @click.stop>
                                            <template v-for="(vid, vidIdx) in event.videos" :key="'playing-' + vidIdx">
                                                <iframe v-if="playingVideo === event.uniqueKey + '-' + vidIdx && vid.embed_url"
                                                        :src="vid.embed_url + '?autoplay=1'"
                                                        class="w-full h-full" frameborder="0"
                                                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                                        allowfullscreen></iframe>
                                            </template>
                                        </div>
                                        {{-- Thumbnail row --}}
                                        <div class="flex gap-2 overflow-x-auto">
                                            <div v-for="(vid, vidIdx) in event.videos" :key="'vid-' + vidIdx"
                                                 @click.stop="playVideo(event.uniqueKey + '-' + vidIdx)"
                                                 class="relative flex-shrink-0 w-28 h-20 rounded-lg overflow-hidden shadow-sm group/vid cursor-pointer"
                                                 :class="playingVideo === event.uniqueKey + '-' + vidIdx ? 'ring-2 ring-blue-500' : ''">
                                                <img :src="vid.thumbnail_url" class="w-full h-full object-cover" alt="">
                                                <div class="absolute inset-0 flex items-center justify-center"
                                                     :class="playingVideo === event.uniqueKey + '-' + vidIdx ? 'bg-black/50' : 'bg-black/30'">
                                                    <svg v-if="playingVideo !== event.uniqueKey + '-' + vidIdx"
                                                         class="w-8 h-8 text-white opacity-80 group-hover/vid:opacity-100"
                                                         viewBox="0 0 24 24" fill="currentColor">
                                                        <path d="M8 5v14l11-7z"/>
                                                    </svg>
                                                    <svg v-else class="w-6 h-6 text-white"
                                                         viewBox="0 0 24 24" fill="currentColor">
                                                        <path d="M6 19h4V5H6v14zm8-14v14h4V5h-4z"/>
                                                    </svg>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Photo Thumbnails --}}
                                    <div v-if="event.photos && event.photos.length > 0 && !event.is_password_protected && event.fan_photos_enabled" class="mt-3">
                                        <div class="flex gap-2 overflow-x-auto">
                                            <div v-for="(photo, photoIdx) in event.photos" :key="'photo2-' + photoIdx"
                                                 class="relative flex-shrink-0 w-28 h-20 rounded-lg overflow-hidden shadow-sm">
                                                <img :src="photo.url" class="w-full h-full object-cover" alt="" loading="lazy">
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Recent Comments --}}
                                    <div v-if="event.recent_comments && event.recent_comments.length > 0 && !event.is_password_protected && event.fan_comments_enabled" class="space-y-1.5" :dir="isRtl ? 'rtl' : 'ltr'">
                                        <div v-for="(comment, cIdx) in event.recent_comments" :key="'c-' + cIdx"
                                             class="flex items-start gap-2 text-sm text-gray-500 dark:text-gray-400">
                                            <svg class="h-4 w-4 flex-shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                                                <path fill-rule="evenodd" d="M3.43 2.524A41.29 41.29 0 0110 2c2.236 0 4.43.18 6.57.524 1.437.231 2.43 1.49 2.43 2.902v5.148c0 1.413-.993 2.67-2.43 2.902a41.202 41.202 0 01-5.183.501.78.78 0 00-.528.224l-3.579 3.58A.75.75 0 016 17.25v-3.443a41.033 41.033 0 01-2.57-.33C2.993 13.244 2 11.986 2 10.574V5.426c0-1.413.993-2.67 2.43-2.902z" clip-rule="evenodd" />
                                            </svg>
                                            <span>"<span v-text="comment.text"></span>" - <span class="font-medium" v-text="comment.author"></span></span>
                                        </div>
                                    </div>

                                    {{-- Polls --}}
                                    <div v-if="event.polls && event.polls.length > 0 && !event.is_password_protected" class="space-y-3" @click.stop>
                                        <div v-for="poll in event.polls" :key="poll.id"
                                             class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                                            <h4 class="font-semibold text-sm text-gray-900 dark:text-gray-100 mb-3"
                                                v-text="poll.question"></h4>
                                            <div v-if="poll.user_vote === null && poll.is_active">
                                                <button v-for="(option, idx) in poll.options" :key="idx"
                                                        @click.stop="votePoll(event, poll, idx, $event)"
                                                        :disabled="votingPoll[poll.id] != null"
                                                        class="w-full text-start px-3 py-2.5 mb-1.5 text-sm rounded-lg border transition-all duration-200"
                                                        :class="votingPoll[poll.id] != null && votingPoll[poll.id] !== idx ? 'opacity-40 border-gray-300 dark:border-gray-600' : 'border-gray-300 dark:border-gray-600 hover:border-gray-500'"
                                                        :style="votingPoll[poll.id] === idx ? { borderColor: accentColor, backgroundColor: accentColor + '15' } : {}"
                                                        >
                                                    <span v-text="option" class="dark:text-gray-200" :class="votingPoll[poll.id] === idx ? 'font-medium' : ''"></span>
                                                </button>
                                                @guest
                                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                    <a href="{{ app_url('/login') }}" class="underline">{{ __('messages.sign_in_to_vote') }}</a>
                                                </p>
                                                @endguest
                                            </div>
                                            <div v-else>
                                                <div v-for="(option, idx) in poll.options" :key="idx" class="mb-2.5">
                                                    <div class="flex justify-between text-sm mb-1">
                                                        <span class="flex items-center gap-1 text-gray-800 dark:text-gray-200" :class="{ 'font-semibold': getVoteCount(poll, idx) === getMaxVoteCount(poll) && poll.total_votes > 0 }">
                                                            <span v-text="option"></span>
                                                            <svg v-if="idx === poll.user_vote" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5 shrink-0" :style="{ color: accentColor }">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                                            </svg>
                                                        </span>
                                                        <span class="text-gray-500 dark:text-gray-400 text-xs tabular-nums">
                                                            <span v-text="getVoteCount(poll, idx)"></span> (<span v-text="getVotePercent(poll, idx)"></span>%)
                                                        </span>
                                                    </div>
                                                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-2.5">
                                                        <div class="h-2.5 rounded-full"
                                                             :style="{
                                                                 width: (pollAnimating[poll.id] ? 0 : Math.max(getVotePercent(poll, idx), poll.total_votes > 0 ? 2 : 0)) + '%',
                                                                 backgroundColor: idx === poll.user_vote ? accentColor : (getVoteCount(poll, idx) === getMaxVoteCount(poll) && poll.total_votes > 0 ? accentColor + '80' : '#9ca3af'),
                                                                 boxShadow: idx === poll.user_vote ? '0 0 8px ' + accentColor + '40' : 'none',
                                                                 transition: 'width 700ms ease-out',
                                                                 transitionDelay: (idx * 120) + 'ms'
                                                             }"></div>
                                                    </div>
                                                </div>
                                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-3">
                                                    <span v-text="poll.total_votes"></span> {{ __('messages.votes') }}
                                                    <span v-if="!poll.is_active" class="ms-1">&middot; {{ __('messages.poll_closed_status') }}</span>
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Mini Timeline for Parts --}}
                                    <div v-if="event.parts && event.parts.length > 0 && !event.is_password_protected" :dir="isRtl ? 'rtl' : 'ltr'">
                                        <div class="relative ps-2">
                                            <div class="absolute top-1 bottom-1 w-0.5 start-0" :style="'background-color: {{ $accentColor }}30'"></div>
                                            <div class="space-y-2">
                                                <div v-for="(part, partIndex) in event.parts.slice(0, 4)" :key="'p-' + partIndex" class="relative flex items-start gap-2">
                                                    <div class="absolute top-1.5 w-1.5 h-1.5 rounded-full flex-shrink-0 -start-[3px]" :style="'background-color: {{ $accentColor }}'"></div>
                                                    <div class="ps-3">
                                                        <span class="text-sm text-gray-700 dark:text-gray-300" v-html="commaBreak(part.name)"></span>
                                                        <span v-if="part.start_time" class="text-xs ms-1 text-gray-500 dark:text-gray-400" v-text="part.start_time"></span>
                                                    </div>
                                                </div>
                                                <div v-if="event.parts.length > 4" class="text-xs text-gray-500 dark:text-gray-400 ps-3">
                                                    +<span v-text="event.parts.length - 4"></span> {{ __('messages.more') }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Action buttons row --}}
                                    <div class="flex flex-wrap items-center gap-2">
                                            <button v-if="event.fan_photos_enabled" @click.stop="togglePhotoForm(event, $event)"
                                                    class="hover-accent inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 text-sm font-medium text-gray-900 dark:text-white rounded-md transition-all duration-200 hover:scale-105 border"
                                                    style="border-color: {{ $accentColor }}">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
                                                {{ $label('add_photo') }}
                                            </button>
                                            <button v-if="event.fan_videos_enabled" @click.stop="toggleVideoForm(event, $event)"
                                                    class="hover-accent inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 text-sm font-medium text-gray-900 dark:text-white rounded-md transition-all duration-200 hover:scale-105 border"
                                                    style="border-color: {{ $accentColor }}">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m15.75 10.5 4.72-4.72a.75.75 0 0 1 1.28.53v11.38a.75.75 0 0 1-1.28.53l-4.72-4.72M4.5 18.75h9a2.25 2.25 0 0 0 2.25-2.25v-9a2.25 2.25 0 0 0-2.25-2.25h-9A2.25 2.25 0 0 0 2.25 7.5v9a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
                                                {{ $label('add_video') }}
                                            </button>
                                            <button v-if="event.fan_comments_enabled" @click.stop="toggleCommentForm(event, $event)"
                                                    class="hover-accent inline-flex items-center gap-1.5 whitespace-nowrap px-3 py-1.5 text-sm font-medium text-gray-900 dark:text-white rounded-md transition-all duration-200 hover:scale-105 border"
                                                    style="border-color: {{ $accentColor }}">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z" /></svg>
                                                {{ $label('add_comment') }}
                                            </button>
                                    </div>

                                    {{-- Video form --}}
                                    <form v-if="openVideoForm[event.uniqueKey]" @click.stop
                                          method="POST" :action="event.submit_video_url">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        <input v-if="event.days_of_week" type="hidden" name="event_date" :value="event.occurrenceDate">
                                        <div class="flex flex-col gap-2">
                                            <select v-if="event.parts.length > 0" name="event_part_id"
                                                    class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
                                                <option value="">{{ __('messages.general') }}</option>
                                                <option v-for="part in event.parts" :key="part.id" :value="part.id" v-text="part.name"></option>
                                            </select>
                                            <input type="text" name="youtube_url" placeholder="{{ __('messages.paste_youtube_url') }}"
                                                   class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2" required>
                                            <button type="submit" class="self-start px-4 py-2 border border-transparent text-sm rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md"
                                                    style="background-color: {{ $accentColor }}; color: {{ $contrastColor }}">{{ __('messages.submit') }}</button>
                                        </div>
                                    </form>

                                    {{-- Photo form --}}
                                    <form v-if="openPhotoForm[event.uniqueKey]" @click.stop
                                          method="POST" :action="event.submit_photo_url" enctype="multipart/form-data"
                                          :data-key="event.uniqueKey">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        <input v-if="event.days_of_week" type="hidden" name="event_date" :value="event.occurrenceDate">
                                        <div class="flex flex-col gap-2">
                                            <select v-if="event.parts.length > 0" name="event_part_id"
                                                    class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
                                                <option value="">{{ __('messages.general') }}</option>
                                                <option v-for="part in event.parts" :key="part.id" :value="part.id" v-text="part.name"></option>
                                            </select>
                                            <div @click="$event.currentTarget.querySelector('input[type=file]').click()"
                                                 @dragover.prevent="$event.currentTarget.style.borderColor = '{{ $accentColor }}'"
                                                 @dragenter.prevent="$event.currentTarget.style.borderColor = '{{ $accentColor }}'"
                                                 @dragleave.prevent="$event.currentTarget.style.borderColor = ''"
                                                 @drop.prevent="const zone = $event.currentTarget; zone.style.borderColor = ''; const f = $event.dataTransfer.files[0]; if (f && f.type.startsWith('image/')) { const inp = zone.querySelector('input[type=file]'); inp.files = $event.dataTransfer.files; const r = new FileReader(); r.onload = ev => { zone.querySelector('.photo-dropzone-preview img').src = ev.target.result; zone.querySelector('.photo-dropzone-placeholder').classList.add('hidden'); zone.querySelector('.photo-dropzone-preview').classList.remove('hidden'); zone.closest('form').querySelector('.photo-submit-btn').classList.remove('hidden'); const camBtn = zone.closest('form').querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.add('hidden'); }; r.readAsDataURL(f); }"
                                                 class="rounded-lg border-2 border-dashed border-gray-300 dark:border-gray-600 hover:border-gray-400 dark:hover:border-gray-500 cursor-pointer transition-colors">
                                                <div class="photo-dropzone-placeholder flex flex-col items-center justify-center py-6 text-gray-500 dark:text-gray-400">
                                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8 mb-1" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
                                                    <span class="text-sm hidden sm:inline">{{ __('messages.drag_photo_or_click') }}</span>
                                                    <span class="text-sm sm:hidden">{{ __('messages.choose_from_library') }}</span>
                                                </div>
                                                <div class="photo-dropzone-preview hidden relative p-2">
                                                    <img src="" class="rounded-lg max-h-48 mx-auto object-cover">
                                                    <button type="button" @click.stop="const zone = $event.target.closest('.rounded-lg.border-dashed'); zone.querySelector('.photo-dropzone-placeholder').classList.remove('hidden'); zone.querySelector('.photo-dropzone-preview').classList.add('hidden'); zone.querySelector('input[type=file]').value = ''; zone.closest('form').querySelector('.photo-submit-btn').classList.add('hidden'); const camBtn = zone.closest('form').querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.remove('hidden'); const camInp = zone.closest('form').querySelector('.camera-input'); if (camInp) camInp.value = '';" class="absolute top-3 {{ $role?->isRtl() ? 'left-3' : 'right-3' }} bg-black/60 hover:bg-black/80 text-white rounded-full w-6 h-6 flex items-center justify-center text-sm leading-none">&times;</button>
                                                </div>
                                                <input type="file" name="photo" accept="image/*" class="hidden"
                                                       @change="if ($event.target.files[0]) { const zone = $event.target.closest('.rounded-lg.border-dashed'); const r = new FileReader(); r.onload = e => { zone.querySelector('.photo-dropzone-preview img').src = e.target.result; zone.querySelector('.photo-dropzone-placeholder').classList.add('hidden'); zone.querySelector('.photo-dropzone-preview').classList.remove('hidden'); zone.closest('form').querySelector('.photo-submit-btn').classList.remove('hidden'); const camBtn = zone.closest('form').querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.add('hidden'); }; r.readAsDataURL($event.target.files[0]); }">
                                            </div>
                                            <button type="button" @click="$event.currentTarget.closest('form').querySelector('.camera-input').click()"
                                                    class="photo-camera-btn sm:hidden w-full inline-flex items-center justify-center gap-2 px-4 py-3 text-sm font-medium rounded-lg border-2 transition-colors"
                                                    style="border-color: {{ $accentColor }}; color: {{ $accentColor }}">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" /></svg>
                                                {{ __('messages.take_photo') }}
                                            </button>
                                            <input type="file" accept="image/*" capture="environment" class="camera-input hidden"
                                                   @change="if ($event.target.files[0]) { const form = $event.target.closest('form'); const zone = form.querySelector('.rounded-lg.border-dashed'); const inp = form.querySelector('input[name=photo]'); inp.files = $event.target.files; const r = new FileReader(); r.onload = e => { zone.querySelector('.photo-dropzone-preview img').src = e.target.result; zone.querySelector('.photo-dropzone-placeholder').classList.add('hidden'); zone.querySelector('.photo-dropzone-preview').classList.remove('hidden'); form.querySelector('.photo-submit-btn').classList.remove('hidden'); const camBtn = form.querySelector('.photo-camera-btn'); if (camBtn) camBtn.classList.add('hidden'); }; r.readAsDataURL($event.target.files[0]); }">
                                            <button type="submit" class="photo-submit-btn hidden self-start px-4 py-2 border border-transparent text-sm rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md"
                                                    style="background-color: {{ $accentColor }}; color: {{ $contrastColor }}">{{ __('messages.upload_photo') }}</button>
                                        </div>
                                    </form>

                                    {{-- Comment form --}}
                                    <form v-if="openCommentForm[event.uniqueKey]" @click.stop
                                          method="POST" :action="event.submit_comment_url">
                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                        <input v-if="event.days_of_week" type="hidden" name="event_date" :value="event.occurrenceDate">
                                        <div class="flex flex-col gap-2">
                                            <select v-if="event.parts.length > 0" name="event_part_id"
                                                    class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2">
                                                <option value="">{{ __('messages.general') }}</option>
                                                <option v-for="part in event.parts" :key="part.id" :value="part.id" v-text="part.name"></option>
                                            </select>
                                            <textarea name="comment" placeholder="{{ __('messages.write_a_comment') }}" maxlength="1000"
                                                      class="w-full text-sm rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 px-3 py-2" rows="2" required></textarea>
                                            <button type="submit" class="self-start px-4 py-2 border border-transparent text-sm rounded-lg transition-all duration-200 hover:scale-105 hover:shadow-md"
                                                    style="background-color: {{ $accentColor }}; color: {{ $contrastColor }}">{{ __('messages.submit') }}</button>
                                        </div>
                                    </form>

                                    <a v-if="event.can_edit" :href="editUrl(event)"
                                       class="text-sm {{ $route == 'admin' ? 'font-medium text-[var(--brand-blue)] hover:underline' : 'text-gray-500 dark:text-gray-400 hover:underline hover:text-gray-700 dark:hover:text-gray-200' }}"
                                       @click.stop>
                                        {{ __('messages.edit_event') }}
                                    </a>
                                </div>
                            </template>
                        </div>
                    </div>
                        </template>
                    </div>
                </template>
            </div>

            {{-- No past rows drawn: the end of the upcoming rows is the end of the list. --}}
            <template v-if="firstPastGroupIndex === -1">
                @include('role/partials/list-more')
            </template>

            {{-- Load More Button --}}
            <div v-if="!hidePastEvents && hasMorePastEvents && activeFilterCount === 0" class="mt-6 text-center">
                <button @click.stop="loadMorePastEvents()"
                        :disabled="loadingPastEvents"
                        class="inline-flex items-center px-6 py-2.5 text-sm font-semibold rounded-xl border-2 shadow-sm transition-all duration-200 hover:scale-105 hover:shadow-lg"
                        style="border-color: {{ $accentColor }}; background-color: {{ $accentColor }}; color: {{ $contrastColor }}">
                    <svg v-if="loadingPastEvents" class="animate-spin -ms-1 me-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    {{ $label('load_more') }}
                </button>
                <div v-if="pastLoadFailed" role="alert" class="mt-3">
                    <span class="inline-block rounded-lg bg-white/95 dark:bg-gray-900/95 px-4 py-2 text-sm text-gray-600 dark:text-gray-300">{{ __('messages.error_loading') }}</span>
                </div>
            </div>


            {{-- Empty State. With a filter active, flatPastEvents is always empty, so the raw
                 pastEvents test below would leave a filter that matches nothing on a blank page. --}}
            <div v-if="!isLoadingEvents && !loadFailed && narrowingFilterCount > 0 && allListGroups.length === 0" class="pb-4 text-center">
                <div class="bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 py-12 px-8">
                    <div v-pre class="text-xl text-gray-500 dark:text-gray-400">
                        {{ $label('no_events_found') }}
                    </div>
                    @if (! (isset($embed) && $embed))
                    <button type="button" @click="clearFilters"
                            class="mt-4 inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        <span v-pre>{{ $label('clear_filters') }}</span>
                    </button>
                    @endif
                </div>
            </div>
            <div v-else-if="!isLoadingEvents && !loadFailed && flatUpcomingEvents.length === 0 && pastEvents.length === 0" class="pb-4 text-center">
                <div class="bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 py-12 px-8">
                    <div class="text-xl text-gray-500 dark:text-gray-400">
                        {{ $label('no_scheduled_events') }}
                    </div>
                </div>
            </div>
        </div>
        @endunless

        {{-- List View Skeleton (Mobile) --}}
        @if ($guestRows)
        {{-- The guest list while it loads, in the list's own shape (role/partials/guest-list-wait). --}}
        <div v-if="currentView === 'list' && isLoadingEvents" {{ $cloakUnless('list') }} class="gk-list">
            @include('role/partials/guest-list-wait')
        </div>
        @else
        <div v-if="currentView === 'list' && isLoadingEvents" class="md:hidden animate-pulse">
            {{-- Date Header Skeleton --}}
            <div class="sticky top-0 z-10 {{ $stickyBleedClass }} bg-white dark:bg-gray-800">
                <div class="px-4 pb-5 pt-3 flex items-center gap-4">
                    <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                    <div class="h-5 w-32 bg-gray-200 dark:bg-gray-700 rounded"></div>
                    <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                </div>
            </div>
            {{-- Card Skeletons --}}
            <div class="space-y-3">
                @for ($i = 0; $i < 5; $i++)
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
                    <div class="flex">
                        <div class="flex-1 py-3 px-4 flex flex-col min-w-0 gap-2">
                            {{-- Title --}}
                            <div class="h-5 w-3/4 bg-gray-200 dark:bg-gray-700 rounded"></div>
                            {{-- Short description --}}
                            <div class="h-4 w-1/2 bg-gray-200 dark:bg-gray-700 rounded"></div>
                            {{-- Venue --}}
                            <div class="flex items-center gap-2">
                                <div class="h-4 w-4 bg-gray-200 dark:bg-gray-700 rounded"></div>
                                <div class="h-4 w-24 bg-gray-200 dark:bg-gray-700 rounded"></div>
                            </div>
                            {{-- Time --}}
                            <div class="flex items-center gap-2">
                                <div class="h-4 w-4 bg-gray-200 dark:bg-gray-700 rounded"></div>
                                <div class="h-4 w-16 bg-gray-200 dark:bg-gray-700 rounded"></div>
                            </div>
                        </div>
                        {{-- Image Thumbnail --}}
                        <div class="flex-shrink-0 w-24 h-28 bg-gray-200 dark:bg-gray-700"></div>
                    </div>
                </div>
                @endfor
            </div>
        </div>
        @endif

        {{-- List View (Mobile) --}}
        {{-- v-if on a guest page, and only on a phone: a list that is not the one on screen is
             not in the page at all (the cards above are the list from a tablet up). --}}
        <div {!! $guestRows ? 'v-if="currentView === \'list\' && !isLoadingEvents"' : 'v-show="currentView === \'list\' && !isLoadingEvents"' !!} v-cloak :data-list-anim="activeListAnimation !== 'none' ? activeListAnimation : null" :data-list-rtl="isRtl ? '' : null" style="--es-accent: {{ $accentColor }}" class="{{ $guestRows ? 'gk-list' : 'md:hidden' }} {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
            @if ($guestRows)
            {{-- The guest list on a phone: each day under its date, a card for each event
                 (partials/guest-kit-styles: .gk-day, .gk-row).

                 A row says when, what and where, and nothing that needs a second request or a
                 second look: performers, the agenda, polls and the fan buttons are on the
                 cards a wider screen gets, and on the event's own page. data-reveal-* are the
                 hooks the schedule's list animation uses (resources/css/list-reveal.css). --}}
            {{-- One or two coming events: large cards, each saying its own day (there are no
                 day headings to stand under), one across or two side by side. Three or more are
                 the list (his call, 2026-11-22). --}}
            <ul v-if="fewCount" class="gk-few" :class="'gk-few-' + fewCount" :style="{ '--gk-box': fewBox }">
                <template v-for="group in allListGroups" :key="'few-' + group.date">
                    <template v-for="event in group.events.filter(e => !(e._multiDayNum > 1))" :key="'few-' + event.uniqueKey">
                        @include('role/partials/guest-row', ['rowFeature' => true])
                    </template>
                </template>
            </ul>
            <div v-else-if="allListGroups.length > 0" class="gk-days{{ $listImageClass ? ' '.$listImageClass : '' }}">
                <template v-for="(group, groupIndex) in allListGroups" :key="'list-m-' + group.date">
                    {{-- The end of the upcoming rows, which is above the past ones. --}}
                    <template v-if="groupIndex === firstPastGroupIndex">
                        @include('role/partials/list-more')
                    </template>
                    {{-- Past Events Divider: open, it folds them again (pastFolded()), unless nothing
                         is coming, when they are all the list has. --}}
                    <div v-if="group.events.every(e => e._isPast) && (groupIndex === 0 || !allListGroups[groupIndex - 1].events.every(e => e._isPast))" class="gk-past" role="heading" aria-level="2">
                        <button v-if="pastFoldable" type="button" class="gk-past-label gk-past-toggle" aria-expanded="true" @click="togglePast()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5v4h4"/><path d="M12 7.5V12l3 2"/></svg><span>{{ $label('past_events') }}</span><svg class="gk-past-chev" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M14.77 12.79a.75.75 0 0 1-1.06-.02L10 8.83l-3.71 3.94a.75.75 0 1 1-1.08-1.04l4.25-4.5a.75.75 0 0 1 1.08 0l4.25 4.5a.75.75 0 0 1-.02 1.06Z" clip-rule="evenodd"/></svg></button>
                        <span v-else class="gk-past-label"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5v4h4"/><path d="M12 7.5V12l3 2"/></svg><span>{{ $label('past_events') }}</span></span>
                    </div>
                    <section v-if="group.events.some(e => isEventVisible(e))" class="gk-day" :class="{ 'gk-day-past': group.events.every(e => e._isPast) }">
                        {{-- The dateless group has no heading, so it never says "Invalid Date". --}}
                        <div v-if="group.date && group.date !== 'no-date'" class="gk-panel gk-dayhead">
                            {{-- "Today" and "Tomorrow" by the schedule's clock, not the visitor's:
                                 a day is a day because of where it happens. --}}
                            <span v-if="dayWord(group.date)" class="gk-dayhead-word" v-text="dayWord(group.date)"></span>
                            {{-- A heading, as the day is over the cards a wider screen gets. --}}
                            <h2 class="gk-dayhead-title" v-text="formatDateHeader(group.date)" {{ rtl_class($role ?? null, 'dir=rtl', '', $ownPage) }}></h2>
                            {{-- The same day as the list's date column draws it from a tablet up
                                 (partials/guest-stage-styles): the heading above is what is read. --}}
                            <span class="gk-dayhead-big" aria-hidden="true"><span class="gk-dh-week" v-text="formatDayName(group.date)"></span><span class="gk-dh-num" v-text="getDayNum(group.date)"></span><span class="gk-dh-month" v-text="getMonthLong(group.date)"></span></span>
                            {{-- How many that day, as the wide list's date line said. --}}
                            <span class="gk-dh-count" v-text="dayEventCount(group.events.filter(e => isEventVisible(e)).length)"></span>
                        </div>
                        <ul class="gk-rows">
                            <template v-for="event in group.events" :key="'list-mob-' + event.uniqueKey">
                                @include('role/partials/guest-row')
                            </template>
                        </ul>
                    </section>
                </template>
            </div>
            {{-- Where the past rows grow by themselves (growPastRows()), as the end of the list
                 comes near: the upcoming rows' own sentinel is in list-more, above the past ones. --}}
            <span v-if="hasMorePastRows && !fewCount" data-list-sentinel="past" aria-hidden="true"></span>
            @else
            {{-- All events grouped by date --}}
            <div v-if="allListGroups.length > 0" class="space-y-6">
                <template v-for="(group, groupIndex) in allListGroups" :key="'list-m-' + group.date">
                    {{-- The end of the upcoming rows, which is above the past ones. --}}
                    <template v-if="groupIndex === firstPastGroupIndex">
                        @include('role/partials/list-more')
                    </template>
                    {{-- Past Events Divider --}}
                    <div v-if="group.events.every(e => e._isPast) && (groupIndex === 0 || !allListGroups[groupIndex - 1].events.every(e => e._isPast))"
                         class="py-1 flex items-center gap-4">
                        <div class="flex-1 h-px bg-gray-300 dark:bg-gray-600"></div>
                        <span class="text-sm font-semibold text-gray-900 dark:text-gray-100 border border-gray-300 dark:border-gray-600 rounded-full px-4 py-1 bg-white dark:bg-gray-900">
                            {{ $label('past_events') }}
                        </span>
                        <div class="flex-1 h-px bg-gray-300 dark:bg-gray-600"></div>
                    </div>
                    {{-- Date Header (guard the dateless group so it never shows "Invalid Date") --}}
                    <div v-if="group.date && group.date !== 'no-date'" class="sticky top-0 z-10 {{ $stickyBleedClass }} bg-white dark:bg-gray-800">
                        <div class="pb-5 pt-3 px-4 flex items-center gap-4">
                            <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                            <div class="font-semibold text-gray-900 dark:text-gray-100 text-center" v-text="formatDateHeader(group.date)" {{ rtl_class($role ?? null, 'dir=rtl', '', $ownPage) }}></div>
                            <div class="flex-1 h-px bg-gray-200 dark:bg-gray-600"></div>
                        </div>
                    </div>
                    {{-- Compact cards --}}
                    <div class="space-y-3">
                        <template v-for="event in group.events" :key="'list-mob-' + event.uniqueKey">
                            <div v-if="isEventVisible(event)" v-list-reveal:m="event.uniqueKey" @click="navigateToEvent(event, $event)" class="block cursor-pointer">
                                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden transition-all duration-200 hover:shadow-lg hover:bg-gray-50 dark:hover:bg-gray-700">
                                    <div class="flex">
                                        @include('role/partials/mobile-event-card')
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
            @endif

            {{-- No past rows drawn: the end of the upcoming rows is the end of the list. --}}
            <template v-if="firstPastGroupIndex === -1">
                @include('role/partials/list-more')
            </template>
            @if ($guestRows)
            {{-- The past rows, folded (pastFolded()): their divider, as a button that opens them in place. --}}
            <div v-if="hasFoldedPast" class="gk-past gk-past-folded" role="heading" aria-level="2">
                <button type="button" class="gk-past-label gk-past-toggle" aria-expanded="false" @click="togglePast()"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5v4h4"/><path d="M12 7.5V12l3 2"/></svg><span>{{ $label('past_events') }}</span><svg class="gk-past-chev" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg></button>
            </div>
            @endif

            {{-- Load More Button --}}
            <div v-if="!hidePastEvents && !pastFolded && hasMorePastEvents && activeFilterCount === 0" class="mt-6 text-center">
                <button @click.stop="loadMorePastEvents()"
                        :disabled="loadingPastEvents"
                        class="inline-flex items-center px-6 py-2.5 text-sm font-semibold rounded-xl border-2 shadow-sm {{ $guestRows ? 'gk-fill-btn' : 'transition-all duration-200 hover:scale-105 hover:shadow-lg' }}"
                        style="border-color: {{ $accentColor }}; background-color: {{ $accentColor }}; color: {{ $contrastColor }}">
                    <svg v-if="loadingPastEvents" class="animate-spin -ms-1 me-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    {{ $label('load_more') }}
                </button>
                <div v-if="pastLoadFailed" role="alert" class="mt-3">
                    <span class="inline-block rounded-lg bg-white/95 dark:bg-gray-900/95 px-4 py-2 text-sm text-gray-600 dark:text-gray-300">{{ __('messages.error_loading') }}</span>
                </div>
            </div>

            {{-- Empty State (see the desktop list's note on filters) --}}
            <div v-if="!isLoadingEvents && !loadFailed && narrowingFilterCount > 0 && allListGroups.length === 0 && {{ ($tab ?? '') != 'availability' ? 'true' : 'false' }}" class="pb-4 text-center">
                <div class="bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 py-12 px-8">
                    <div v-pre class="text-xl text-gray-500 dark:text-gray-400">
                        {{ $label('no_events_found') }}
                    </div>
                    @if (! (isset($embed) && $embed))
                    <button type="button" @click="clearFilters"
                            class="mt-4 inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                        <span v-pre>{{ $label('clear_filters') }}</span>
                    </button>
                    @endif
                </div>
            </div>
            <div v-else-if="!isLoadingEvents && !loadFailed && flatUpcomingEvents.length === 0 && pastEvents.length === 0 && {{ ($tab ?? '') != 'availability' ? 'true' : 'false' }}" class="pb-4 text-center">
                <div class="bg-white/95 dark:bg-gray-900/95 backdrop-blur-sm rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 py-12 px-8">
                    <div class="text-xl text-gray-500 dark:text-gray-400">
                        {{ $label('no_scheduled_events') }}
                    </div>
                </div>
            </div>
        </div>
    </div>

{{-- Mobile Filters Bottom Sheet Drawer - Teleported to body to escape stacking context --}}
<Teleport to="body">
<div v-cloak v-if="showFiltersDrawer" class="md:hidden fixed inset-0 z-50">
    {{-- Backdrop --}}
    <div @click="showFiltersDrawer = false"
         class="fixed inset-0 bg-gray-500/75 dark:bg-gray-900/75 transition-opacity"></div>

    {{-- Bottom sheet panel --}}
    <div ref="mobileFilterPanel" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="filters-drawer-title"
         class="fixed inset-x-0 bottom-0 bg-white dark:bg-gray-800 rounded-t-2xl shadow-xl max-h-[80vh] overflow-y-auto focus:outline-none {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
        {{-- Header --}}
        <div class="px-6 pt-5 pb-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700">
            <div>
                <h3 id="filters-drawer-title" class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $label('filters') }}</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1" aria-live="polite" v-text="filteredCountLabel"></p>
            </div>
            <button v-if="activeFilterCount > 0"
                    type="button"
                    @click="clearFilters"
                    class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] font-medium">
                {{ $label('clear_filters') }}
            </button>
        </div>

        {{-- Search. Matches the name, description, venue, category, talent, agenda parts and
             public custom field values of the events the filters look at. --}}
        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-gray-400 dark:text-gray-500">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </span>
                {{-- dir only once there is text: an empty dir="auto" box lays the placeholder out
                     left-to-right under a right-aligned icon on a Hebrew schedule. --}}
                <input type="search" id="filter-search-m" v-model="searchInput" ref="mobileFilterSearch"
                       :dir="searchInput ? 'auto' : null"
                       enterkeyhint="search" autocomplete="off"
                       aria-label="{{ $label('search_events') }}"
                       placeholder="{{ $label('search_events') }}"
                       @keydown.enter.prevent="onSearchEnter($event)"
                       @keydown.escape.stop.prevent="onSearchEscape"
                       style="font-family: sans-serif"
                       class="w-full py-2.5 ps-9 pe-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 text-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
            </div>
            <p v-if="filterScopeIsMonth" class="mt-2 text-xs text-gray-500 dark:text-gray-400"><span v-pre>{{ $label('search_scope_month') }}</span></p>
        </div>
        @if ($guestRows)
        @include('role/partials/filter-when', ['whenId' => 'm'])
        @endif

        {{-- Schedule Filter --}}
        @if(isset($role) && $role->groups && $role->groups->count() > 1)
        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
            <label for="filter-group-m" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ $label('schedule') }}</label>
            <select id="filter-group-m" v-model="selectedGroup" style="font-family: sans-serif"
                    class="w-full py-2.5 px-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm
                           bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
                <option value="">{{ $label('show_all') }}</option>
                <option v-for="group in groups" :key="group.slug" :value="group.slug">
                    @{{ group.name }} (@{{ eventCountByGroup[group.slug] || 0 }})
                </option>
            </select>
        </div>
        @endif

        {{-- Category Filter --}}
        <div v-if="availableCategories.length > 1" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
            <label for="filter-category-m" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ $label('category') }}</label>
            <div class="relative">
                <span v-if="selectedCategoryColor"
                      class="absolute start-3 top-1/2 -translate-y-1/2 inline-block w-2.5 h-2.5 rounded-full pointer-events-none z-10"
                      :style="{ backgroundColor: selectedCategoryColor }"></span>
                <select id="filter-category-m" v-model="selectedCategory" style="font-family: sans-serif"
                        :class="['w-full py-2.5 pe-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm', selectedCategoryColor ? 'ps-8' : 'ps-3']">
                    <option value="">{{ $label('show_all') }}</option>
                    <option v-for="category in availableCategories" :key="category.id" :value="category.id">
                        @{{ category.name }} (@{{ eventCountByCategory[category.id] || 0 }})
                    </option>
                </select>
            </div>
        </div>

        @include('role/partials/filter-city', ['cityId' => 'm'])

        {{-- Venue Filter --}}
        <div v-if="uniqueVenues.length > 1" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
            <label for="filter-venue-m" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ $label('venue') }}</label>
            <select id="filter-venue-m" v-model="selectedVenue" style="font-family: sans-serif"
                    class="w-full py-2.5 px-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm
                           bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                <option value="">{{ $label('show_all') }}</option>
                <option v-for="venue in uniqueVenues" :key="venue.subdomain" :value="venue.subdomain">
                    @{{ venue.name }} (@{{ eventCountByVenue[venue.subdomain] || 0 }})
                </option>
            </select>
        </div>

        {{-- Custom Field Filters ("Show as filter" fields). Shown while there is a choice to make, and
             always while one is selected, so a filter that arrived in a shared link can be seen and
             cleared even when it matches nothing in view. --}}
        <template v-for="field in filterCustomFields" :key="field.key">
            <div v-if="(availableCustomFieldOptions[field.key] || []).length > 1 || selectedCustomFields[field.key]"
                 class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <label :for="'filter-cf-m-' + field.key" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                    @{{ field.name }}
                </label>
                <select :id="'filter-cf-m-' + field.key" v-model="selectedCustomFields[field.key]" style="font-family: sans-serif"
                        class="w-full py-2.5 px-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm
                               bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                    <option value="">{{ $label('show_all') }}</option>
                    <option v-for="opt in availableCustomFieldOptions[field.key]" :key="opt.key" :value="opt.key">
                        @{{ opt.label }} (@{{ (eventCountByCustomField[field.key] || {})[opt.key] || 0 }})
                    </option>
                </select>
            </div>
        </template>

        {{-- Price Filter --}}
        <div v-if="hasFreeEvents" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
            <div @click="showFreeOnly = !showFreeOnly" class="flex items-center justify-between cursor-pointer">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label('free_entry') }}</span>
                <button role="switch" :aria-checked="showFreeOnly.toString()"
                        class="relative w-11 h-6 rounded-full transition-colors cursor-pointer flex-shrink-0"
                        :class="showFreeOnly ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-300 dark:bg-gray-600'">
                    <span class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200"
                          :class="showFreeOnly ? 'ltr:translate-x-5 rtl:-translate-x-5' : 'translate-x-0'"></span>
                </button>
            </div>
        </div>

        {{-- Online Filter --}}
        <div v-if="hasOnlineEvents" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
            <div @click="showOnlineOnly = !showOnlineOnly" class="flex items-center justify-between cursor-pointer">
                <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label('online') }}</span>
                <button role="switch" :aria-checked="showOnlineOnly.toString()"
                        class="relative w-11 h-6 rounded-full transition-colors cursor-pointer flex-shrink-0"
                        :class="showOnlineOnly ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-300 dark:bg-gray-600'">
                    <span class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200"
                          :class="showOnlineOnly ? 'ltr:translate-x-5 rtl:-translate-x-5' : 'translate-x-0'"></span>
                </button>
            </div>
        </div>

        {{-- Footer. Copy link hands out the filtered view (category and custom fields, the params a
             visitor could not otherwise type); Done, the forward action, stays last. --}}
        <div class="px-6 py-4 flex gap-3">
            @if (! (isset($embed) && $embed))
            <button v-if="hasShareableFilter && (route === 'admin' || route === 'guest')"
                    type="button" @click="copyFilterLink"
                    class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" />
                </svg>
                <span aria-live="polite"><span v-if="linkCopied">{{ __('messages.copied') }}</span><span v-else>{{ __('messages.copy_link') }}</span></span>
            </button>
            @endif
            <x-brand-button @click="showFiltersDrawer = false" class="flex-1">
                {{ $label('done') }}
            </x-brand-button>
        </div>

    </div>
</div>
</Teleport>

{{-- Desktop Filters Modal - Teleported to body to escape stacking context --}}
<Teleport to="body">
<div v-cloak v-if="showDesktopFiltersModal" class="hidden md:block fixed inset-0 z-[100]">
    {{-- Backdrop --}}
    <div @click="showDesktopFiltersModal = false"
         class="fixed inset-0 bg-gray-500/75 dark:bg-gray-900/75 transition-opacity z-[100]"></div>

    {{-- Modal panel --}}
    <div class="fixed inset-0 flex items-center justify-center p-4 z-[101] pointer-events-none">
        <div ref="desktopFilterPanel" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="filters-modal-title"
             class="bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-md max-h-[80vh] overflow-y-auto pointer-events-auto focus:outline-none {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
            {{-- Header --}}
            <div class="px-6 py-4 flex items-center justify-between border-b border-gray-200 dark:border-gray-700 sticky top-0 bg-white dark:bg-gray-800 z-10">
                <div>
                    <h3 id="filters-modal-title" class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ $label('filters') }}</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1" aria-live="polite" v-text="filteredCountLabel"></p>
                </div>
                <button v-if="activeFilterCount > 0"
                        type="button"
                        @click="clearFilters"
                        class="text-sm text-[var(--brand-blue)] hover:text-[var(--brand-blue-dark)] font-medium">
                    {{ $label('clear_filters') }}
                </button>
            </div>

            {{-- Search. Matches the name, description, venue, category, talent, agenda parts and
                 public custom field values of the events the filters look at. --}}
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-gray-400 dark:text-gray-500">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                    </span>
                    {{-- dir only once there is text: an empty dir="auto" box lays the placeholder out
                         left-to-right under a right-aligned icon on a Hebrew schedule. --}}
                    <input type="search" id="filter-search-d" v-model="searchInput" ref="desktopFilterSearch"
                           :dir="searchInput ? 'auto' : null"
                           enterkeyhint="search" autocomplete="off"
                           aria-label="{{ $label('search_events') }}"
                           placeholder="{{ $label('search_events') }}"
                           @keydown.enter.prevent="onSearchEnter($event)"
                           @keydown.escape.stop.prevent="onSearchEscape"
                           style="font-family: sans-serif"
                           class="w-full py-2.5 ps-9 pe-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 placeholder-gray-400 dark:placeholder-gray-500 text-sm focus:border-[var(--brand-blue)] focus:ring-[var(--brand-blue)]">
                </div>
                <p v-if="filterScopeIsMonth" class="mt-2 text-xs text-gray-500 dark:text-gray-400"><span v-pre>{{ $label('search_scope_month') }}</span></p>
            </div>
            @if ($guestRows)
            @include('role/partials/filter-when', ['whenId' => 'd'])
            @endif

            {{-- Schedule Filter --}}
            @if(isset($role) && $role->groups && $role->groups->count() > 1)
            <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <label for="filter-group-d" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ $label('schedule') }}</label>
                <select id="filter-group-d" v-model="selectedGroup" style="font-family: sans-serif"
                        class="w-full py-2.5 px-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm
                               bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm {{ rtl_class($role ?? null, 'rtl', '', $ownPage) }}">
                    <option value="">{{ $label('show_all') }}</option>
                    <option v-for="group in groups" :key="group.slug" :value="group.slug">
                        @{{ group.name }} (@{{ eventCountByGroup[group.slug] || 0 }})
                    </option>
                </select>
            </div>
            @endif

            {{-- Category Filter --}}
            <div v-if="availableCategories.length > 1" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <label for="filter-category-d" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ $label('category') }}</label>
                <div class="relative">
                    <span v-if="selectedCategoryColor"
                          class="absolute start-3 top-1/2 -translate-y-1/2 inline-block w-2.5 h-2.5 rounded-full pointer-events-none z-10"
                          :style="{ backgroundColor: selectedCategoryColor }"></span>
                    <select id="filter-category-d" v-model="selectedCategory" style="font-family: sans-serif"
                            :class="['w-full py-2.5 pe-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm', selectedCategoryColor ? 'ps-8' : 'ps-3']">
                        <option value="">{{ $label('show_all') }}</option>
                        <option v-for="category in availableCategories" :key="category.id" :value="category.id">
                            @{{ category.name }} (@{{ eventCountByCategory[category.id] || 0 }})
                        </option>
                    </select>
                </div>
            </div>

            @include('role/partials/filter-city', ['cityId' => 'd'])

            {{-- Venue Filter --}}
            <div v-if="uniqueVenues.length > 1" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <label for="filter-venue-d" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ $label('venue') }}</label>
                <select id="filter-venue-d" v-model="selectedVenue" style="font-family: sans-serif"
                        class="w-full py-2.5 px-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm
                               bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                    <option value="">{{ $label('show_all') }}</option>
                    <option v-for="venue in uniqueVenues" :key="venue.subdomain" :value="venue.subdomain">
                        @{{ venue.name }} (@{{ eventCountByVenue[venue.subdomain] || 0 }})
                    </option>
                </select>
            </div>

            {{-- Custom Field Filters ("Show as filter" fields). Shown while there is a choice to make, and
                 always while one is selected, so a filter that arrived in a shared link can be seen and
                 cleared even when it matches nothing in view. --}}
            <template v-for="field in filterCustomFields" :key="field.key">
                <div v-if="(availableCustomFieldOptions[field.key] || []).length > 1 || selectedCustomFields[field.key]"
                     class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                    <label :for="'filter-cf-d-' + field.key" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                        @{{ field.name }}
                    </label>
                    <select :id="'filter-cf-d-' + field.key" v-model="selectedCustomFields[field.key]" style="font-family: sans-serif"
                            class="w-full py-2.5 px-3 border-gray-300 dark:border-gray-600 rounded-md shadow-sm
                                   bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <option value="">{{ $label('show_all') }}</option>
                        <option v-for="opt in availableCustomFieldOptions[field.key]" :key="opt.key" :value="opt.key">
                            @{{ opt.label }} (@{{ (eventCountByCustomField[field.key] || {})[opt.key] || 0 }})
                        </option>
                    </select>
                </div>
            </template>

            {{-- Price Filter --}}
            <div v-if="hasFreeEvents" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <div @click="showFreeOnly = !showFreeOnly" class="flex items-center justify-between cursor-pointer">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label('free_entry') }}</span>
                    <button role="switch" :aria-checked="showFreeOnly.toString()"
                            class="relative w-11 h-6 rounded-full transition-colors cursor-pointer flex-shrink-0"
                            :class="showFreeOnly ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-300 dark:bg-gray-600'">
                        <span class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200"
                              :class="showFreeOnly ? 'ltr:translate-x-5 rtl:-translate-x-5' : 'translate-x-0'"></span>
                    </button>
                </div>
            </div>

            {{-- Online Filter --}}
            <div v-if="hasOnlineEvents" class="px-6 py-4 border-b border-gray-100 dark:border-gray-700">
                <div @click="showOnlineOnly = !showOnlineOnly" class="flex items-center justify-between cursor-pointer">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label('online') }}</span>
                    <button role="switch" :aria-checked="showOnlineOnly.toString()"
                            class="relative w-11 h-6 rounded-full transition-colors cursor-pointer flex-shrink-0"
                            :class="showOnlineOnly ? 'bg-[var(--brand-button-bg)]' : 'bg-gray-300 dark:bg-gray-600'">
                        <span class="absolute top-0.5 ltr:left-0.5 rtl:right-0.5 w-5 h-5 bg-white rounded-full shadow-md transition-transform duration-200"
                              :class="showOnlineOnly ? 'ltr:translate-x-5 rtl:-translate-x-5' : 'translate-x-0'"></span>
                    </button>
                </div>
            </div>

            {{-- Footer. Copy link hands out the filtered view (category and custom fields, the params a
                 visitor could not otherwise type); Done, the forward action, stays last. --}}
            <div class="px-6 py-4 flex gap-3">
                @if (! (isset($embed) && $embed))
                <button v-if="hasShareableFilter && (route === 'admin' || route === 'guest')"
                        type="button" @click="copyFilterLink"
                        class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" />
                    </svg>
                    <span aria-live="polite"><span v-if="linkCopied">{{ __('messages.copied') }}</span><span v-else>{{ __('messages.copy_link') }}</span></span>
                </button>
                @endif
                <x-brand-button @click="showDesktopFiltersModal = false" class="flex-1">
                    {{ $label('done') }}
                </x-brand-button>
            </div>

        </div>
    </div>
</div>
</Teleport>

@if (! request()->graphic && ($tab ?? '') !== 'availability')
@include('role.partials.month-peek')
@endif

{{-- A schedule page passes $hasActivePolls: its $events are only the next 50 public ones, while the
     list's cards take votes on whatever the calendar fetches. Other callers (?graphic=1, the
     admin, the dashboard) pass none and keep asking their own $events. --}}
@if (isset($role) && $role->isPro() && ($hasActivePolls ?? $events->contains(fn($e) => ($e->polls_count ?? 0) > 0)))
<script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!}></script>
<script src="{{ asset('js/poll-confetti.js') }}" {!! nonce_attr() !!}></script>
@endif
<script src="{{ asset('js/vue.global.prod.js') }}" {!! nonce_attr() !!}></script>
@include('role.partials.month-script')
{{-- What the server writes into the calendar's script, which is a Vite module
     (resources/js/pages/schedule-calendar.js, named on the request at the top of this partial).
     Each include of this partial prints its own, so the partial keeps owning its data. --}}
<script {!! nonce_attr() !!}>
@php
    $weekendDaysForVue = match (isset($role) ? $role->language_code : '') { 'he' => [4, 5, 6], 'ar' => [5, 6], default => [5, 6, 0] };
@endphp
window.ScheduleCalendarConfig = {
    templatePicker: @json(! request()->graphic && $headerTemplates->isNotEmpty()),
    selectedGroup: '{{ isset($selectedGroup) ? $selectedGroup->slug : "" }}',
    selectedCategory: @json(is_scalar($category ?? null) ? (string) $category : ''),
    allEvents: @json($eventsForVue),
    eventsMap: @json($eventsMapForVue),
    groups: @json($groupsForVue),
    categories: @json(get_translated_categories($role ?? null)),
    startOfMonth: '{{ $startOfMonth->format('Y-m-d') }}',
    endOfMonth: '{{ $endOfMonth->format('Y-m-d') }}',
    use24Hour: {{ get_use_24_hour_time($role ?? null) ? 'true' : 'false' }},
    hidePastEvents: {{ (isset($hide_past_events) && $hide_past_events) ? 'true' : 'false' }},
    listRowLimit: {{ $guestRows ? 30 : 200 }},
    listAutoUntil: {{ $guestRows ? 200 : 0 }},
    pastRowLimit: {{ $guestRows ? 20 : 'Infinity' }},
    subdomain: '{{ isset($subdomain) ? $subdomain : '' }}',
    guestBasePath: @json($guestBasePath),
    guestOwnPath: @json($guestOwnPath),
    filterShareGroupBaseUrl: @json($filterShareGroupBaseUrl),
    route: '{{ $route }}',
    tab: '{{ $tab ?? '' }}',
    embed: {{ isset($embed) && $embed ? 'true' : 'false' }},
    embedOnsite: {{ isset($embed) && $embed && request()->query('events') === \App\Support\EmbedEventView::ONSITE ? 'true' : 'false' }},
    embedDark: @json(in_array(request()->query('dark'), ['true', 'false'], true) ? request()->query('dark') : null),
    layoutFromUrl: @json(requested_event_layout()),
    directRegistration: {{ isset($role) && $role->direct_registration ? 'true' : 'false' }},
    isRtl: {{ $ownPage ? (auth()->check() && auth()->user()->isRtl() ? 'true' : 'false') : (isset($role) && $role->isRtl() ? 'true' : 'false') }},
    languageCode: '{{ $ownPage && auth()->check() ? app()->getLocale() : (isset($role) ? $role->displayLanguageCode() : 'en') }}',
    // A curator's guest list sends a visitor to a venue's or a performer's page with ?from=, so
    // that page offers the way back (App\Services\GuestPages\GuestHeader::cameFrom()).
    backFrom: @json($guestRows && ! $guestEmbed && isset($role) && $role->isCurator() ? (string) $role->subdomain : ''),
    carryLang: @json(! $ownPage && isset($role) && (new \App\Services\Schedules\ScheduleUrls($role))->langQuerySuffix($role->displayLanguageCode()) !== '' ? $role->displayLanguageCode() : ''),
    userTimezone: '{{ $calendarTimezone }}',
    dayEventCounts: @json(collect(range(1, 60))->mapWithKeys(fn ($n) => [$n => trans_choice('messages.day_event_count', $n, ['count' => $n])])),
    phoneMonth: @json($guestRows && ! $guestEmbed),
    currentView: '{{ $eventLayout ?? "calendar" }}',
    pastEvents: @json($pastEventsForVue ?? []),
    hasMorePastEvents: {{ isset($hasMorePastEvents) && $hasMorePastEvents ? 'true' : 'false' }},
    isAuthenticated: {{ auth()->check() ? 'true' : 'false' }},
    fanContentGuestRedirect: {{ (! auth()->check() && isset($role) && $role && ! $role->fan_content_require_account) ? 'true' : 'false' }},
    accentColor: '{{ $accentColor ?? "#4E81FA" }}',
    listAnimation: @json($listAnimation),
    isLoadingEvents: {{ request()->graphic ? 'false' : 'true' }},
    uniqueCategoryIds: @json($uniqueCategoryIds ?? []),
    filterCustomFields: @json($filterCustomFields),
    searchableCustomFields: @json($searchableCustomFields),
    selectedCustomFields: @json($initialCustomFilters),
    selectedCity: @json($initialCity),
    initialCityLabel: @json($initialCityLabel),
    initialCustomFilterLabels: @json($initialCustomFilterLabels),
    filterShareBaseUrl: @json($filterShareBaseUrl),
    filterParamMaxLength: {{ \App\Services\CustomFields\CustomFieldUtils::FILTER_PARAM_MAX_LENGTH }},
    filterChipLabels: @json($filterChipLabels),
    // The When filter's weekend, by the schedule's own language (setDatePreset()).
    weekendDays: @json($weekendDaysForVue),
    dateLabels: @json(['any_time' => __('messages.any_time'), 'today' => __('messages.today'), 'tomorrow' => __('messages.tomorrow'), 'this_weekend' => __('messages.this_weekend'), 'next_7_days' => __('messages.next_7_days'), 'this_month' => __('messages.this_month'), 'choose_dates' => __('messages.choose_dates'), 'all_of_month' => __('messages.all_of_month'), 'dates_pill' => __('messages.dates_pill')]),
    // ?when= or ?start=&end= (applyDates()).
    initialDates: @json($initialDates),
    eventsLabel: @json($label('events')),
    pageMonth: {{ $month }},
    pageYear: {{ $year }},
    firstDayOfWeek: {{ $firstDay }},
    todayDate: '{{ $today->format('Y-m-d') }}',
    t: {
        close: @json(__('messages.close')),
        event_details: @json(__('messages.event_details')),
        duration_hour_short: @json(__('messages.duration_hour_short')),
        duration_day_short: @json(__('messages.duration_day_short')),
        duration_minute_short: @json(__('messages.duration_minute_short')),
        today: @json(__('messages.today')),
        tomorrow: @json(__('messages.tomorrow')),
    },
    popstate: @json($route === 'guest' && !request()->graphic),
    get notGuestList() { return {{ $guestRows && ! $guestEmbed ? 'false' : 'true' }}; },
    get loginUrl() { return '{{ app_url("/login") }}'; },
    get anErrorOccurred() { return '{{ __("messages.an_error_occurred") }}'; },
    get appLocale() { return '{{ app()->getLocale() }}'; },
    get pastEventsUrl() { return '{{ isset($subdomain) ? route("role.list_past_events", ["subdomain" => $subdomain]) : "" }}'; },
    get homeEventsUrl() { return '{{ route("home.calendar_events") }}'; },
    get adminEventsUrl() { return '{{ isset($subdomain) ? route("role.admin_calendar_events", ["subdomain" => $subdomain]) : "" }}'; },
    get guestEventsUrl() { return '{{ isset($subdomain) ? route("role.calendar_events", ["subdomain" => $subdomain]) : "" }}'; },
@if ($route === 'guest' && !request()->graphic)
    get nowMonth() { return {{ now()->month }}; },
    get nowYear() { return {{ now()->year }}; },
@endif
};
</script>

</div>

{{-- After #calendar-app, not inside it. The calendar's app mounts once the page is parsed
     (resources/js/pages/schedule-calendar.js, F3), so a list inside the element would be part
     of the template Vue compiles and draws, and its event names would be on the page as text
     next to the filtered list (CustomFieldFilterTest saw them). When the script was inline it
     mounted before the parser reached this block, which was never compiled.

     v-pre stays all the same, the guard if this ever moves back inside: a browser
     with scripting on parses <noscript> as raw text and serializes it back verbatim into
     innerHTML - which is exactly what Vue's runtime compiler is handed. Vue does not treat
     <noscript> as raw text, so every mustache in here is compiled as a template expression, and
     Blade's {{ }} escaping does not help: it escapes HTML entities and leaves "{" and "}" alone.
     Event names, venue names and descriptions are all written by somebody else - on a curator
     they come from the source schedules, and venues are invented by calendar sync - so without
     this an event named "{{ constructor... }}" runs as JavaScript on the schedule's public page.
     CSP unsafe-eval is on by design (Vue template compilation), so it does not block this.

     The list is UpcomingEvents::upcomingForGuest(): the schedule's next 50 public events, each dated by
     the occurrence it next happens on - the same list its title and description read. It used to
     be the whole month's grid plus every recurring series ever created, with a heavy eager load
     per row, on every schedule page for a list only a crawler reads. --}}
<noscript v-pre>
    @if (! empty($upcoming) && $upcoming->isNotEmpty())
    @php $noscriptLang = isset($role) ? $role->displayLanguageCode() : 'en'; @endphp
    <ul>
        @foreach ($upcoming as $noscriptItem)
        @php
            $noscriptEvent = $noscriptItem['event'];
            $noscriptName = $noscriptEvent->nameInLanguage($noscriptLang, $role ?? null);
            $noscriptShort = $noscriptEvent->shortDescriptionInLanguage($noscriptLang, $role ?? null);
            $noscriptDirLang = $noscriptEvent->creatorRole?->language_code ?: $noscriptLang;
            $noscriptVenue = $noscriptEvent->getVenueDisplayName(true, $noscriptLang);
        @endphp
        {{-- Undated: a series is one page (its canonical), and getGuestUrl() would link it at its
             first date, which may no longer be an occurrence and then only redirects here. --}}
        <li style="margin-bottom: 1rem;">
            <a href="{{ (new \App\Services\Events\EventUrls($noscriptEvent))->getUndatedGuestUrl($role?->subdomain ?? $noscriptEvent->roles->first()?->subdomain) }}{{ isset($role) ? (new \App\Services\Schedules\ScheduleUrls($role))->langQuerySuffix($noscriptLang) : '' }}">
                <strong dir="{{ content_dir_for_language($noscriptName, $noscriptDirLang) }}">{{ $noscriptName }}</strong>
            </a>
            <br>
            {{ $noscriptEvent->localStartsAt(true, $noscriptItem['date']) }}
            @if ($noscriptVenue)
                - <span dir="{{ content_dir_for_language($noscriptVenue, $noscriptEvent->venue?->language_code ?: $noscriptDirLang) }}">{{ $noscriptVenue }}</span>
            @endif
            @if ($noscriptShort)
                <br>
                <span dir="{{ content_dir_for_language($noscriptShort, $noscriptDirLang) }}">{{ Str::limit($noscriptShort, 100) }}</span>
            @endif
        </li>
        @endforeach
    </ul>
    @endif
</noscript>
