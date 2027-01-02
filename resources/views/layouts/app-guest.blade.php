{{-- A page with no Markdown editor on it is served the bundle without the editors (resources/js/
     guest.js). A page that starts editors says so on the request (`page_editors`), which works
     because a page's body is rendered before its layout: the submit and booking forms' scripts and
     the import page's set it where they are printed. It was read off the page's text (the class
     html-editor and the names initTinyMDE and initHtmlEditors) until 2026-12, and a script moved
     into a Vite module takes those names off the page with it: the import page would have been
     served guest.js, where window.initTinyMDE does not exist, with nothing said. --}}
@php
    $needsEditors = (bool) request()->attributes->get('page_editors');
@endphp
<x-app-layout :light-scripts="! $needsEditors" :title="$guestTitle()" :icon="$role->isPro() && $role->profile_image_url ? $role->profile_image_url : null" :touch-icon="$role->profile_image_url ?: '/images/schedule-icon.png'" realtime-surface="gp" :realtime-role="$role" :realtime-event="$event" :force-mode="request()->embed ? null : \App\Services\GuestPages\GuestTheme::pageMode($role, $otherRole ?? null, $event ?? null)" :mode-chosen="! request()->embed && \App\Services\GuestPages\GuestTheme::pagePalette($role, $otherRole ?? null, $event ?? null) !== null" :carry-hosts="request()->embed ? [] : \App\Services\GuestPages\GuestTheme::carryHosts($role, $otherRole ?? null, $event ?? null)">

    <noscript>
      <div class="bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-200 p-4 text-center text-base">
        JavaScript is required to use Event Schedule. Please enable JavaScript in your browser.
      </div>
    </noscript>

    @php
        $subdomain = $role->subdomain;
        if ($event && !isset($otherRole)) {
            $otherRole = $event->getOtherRole($subdomain);
        }
        // Event text resolved by language rather than by a "showing translation" boolean, which
        // inverts for an aggregated event whose language pair differs from this schedule's.
        // $role's OWN translated*() calls below need no such treatment - $guestLang came from it.
        $guestLang = $role->displayLanguageCode();
        $guestEventName = ($event && $event->exists) ? $event->nameInLanguage($guestLang, $role) : null;
        // user_id as well as the contact columns, because only one half was being asked.
        // AdminScheduleController::verifyScheduleEmail() stamps email_verified_at on whatever row it is
        // handed - including a placeholder, reachable in one click from the ?owner=unclaimed list -
        // and RoleVerificationController::verify() does the same for anyone holding the link. Either one used
        // to flip a page about a third party who never signed up to "index, follow".
        //
        // Deliberately NOT hasRealOwner(), which is the predicate showAds() uses. That one is also
        // false for a real customer whose owner pivot has drifted (the state
        // CheckData::checkRoleOwnership() repairs), and de-indexing a paying customer's live page
        // over a missing pivot row is a worse failure than the one being fixed. The residue is a
        // ConvertsLocationToVenue venue whose address an admin verified by hand, which is an admin
        // deliberately adopting it. Costs no query, unlike hasRealOwner().
        //
        // Still needed on its own: it also withholds the schedule's sameAs links below.
        $isUnverifiedRole = $role && $role->exists && ! (new \App\Services\Schedules\ScheduleAccess($role))->hasVerifiedContact();

        // Language variants. The PRIMARY language lives on the clean URL - that is the URL the
        // sitemap submits and the one people link to - so only the alternate language carries
        // ?lang=. Appending it unconditionally made every submitted URL a non-canonical
        // "alternate": Google was told to index a URL that then pointed it at a second one, which
        // is what the property's ~99k "Alternate page with proper canonical tag" rows were, and it
        // doubled the crawlable URL space for nothing.
        //
        // ?lang[]=x hands is_valid_language_code() an array against its ?string signature. The
        // old call site only ran inside the alternate-language branch; this one runs on every
        // guest render, so it takes the same is_string() guard RoleGuestController::viewGuest() uses.
        $guestPrimaryLang = $role->language_code;
        $guestTargetLang = $role->translation_language_code ?: 'en';
        $guestHasAltLang = $guestPrimaryLang != $guestTargetLang;
        $guestRequestedLang = is_string(request()->lang) ? request()->lang : null;
        $guestShownLang = is_valid_language_code($guestRequestedLang)
            ? $guestRequestedLang
            : (session()->has('translate') ? $guestTargetLang : $guestPrimaryLang);
        // ScheduleUrls::langQuerySuffix() is also what every JSON-LD url below carries, so the structured
        // data names exactly the URL the canonical tag does.
        $guestLangSuffix = (new \App\Services\Schedules\ScheduleUrls($role))->langQuerySuffix($guestShownLang);

        // The event's canonical: its undated URL on its home schedule (EventUrls::canonicalTarget()).
        // For a recurring event that is the SERIES URL, the same on the undated page and on every
        // dated occurrence. The canonical tag, the hreflang alternates, the JSON-LD url and
        // offers, the breadcrumb and the password page's og:url all name it. $date stays what the
        // page SHOWS - the occurrence in the URL, or the next one on the undated page - for the
        // dates in the JSON-LD; only the URL loses it.
        $eventCanonicalUrl = ($event && $event->exists) ? $event->getCanonicalUrl() : null;

        // og:url alone keeps the occurrence a dated page is about, on the same home host: it is
        // the share target, and Google ignores it for canonicalization. See
        // AppGuestLayout::$occurrenceDate, which is null on the undated page.
        $eventShareUrl = ($occurrenceDate && $event && $event->exists)
            ? ((new \App\Services\Events\EventUrls($event))->canonicalTarget($occurrenceDate)[0] ?? $eventCanonicalUrl)
            : $eventCanonicalUrl;

        // The photo gallery's own canonical, shared by the canonical tag, og:url and the hreflang
        // alternates, which used to point the gallery's language variants at the EVENT page.
        // Unlike the event page, a dated gallery is its own: it shows that night's photos
        // (EventUrls::getCanonicalPhotoGalleryUrl()). The undated one is the series gallery.
        $galleryCanonicalUrl = ($galleryMode && $event && $event->exists)
            ? (new \App\Services\Events\EventUrls($event))->getCanonicalPhotoGalleryUrl($occurrenceDate)
            : null;

        // The page's description, built ONCE for the description, og: and twitter: tags, which
        // used to be three calls that could drift apart. It is plain decoded text, so the {{ }}
        // below escapes it exactly once. On an event page the date comes from $occurrenceDate,
        // not $date: the undated series page backfills $date with the next occurrence, and a
        // series page is about every occurrence (GuestSeo::eventDescription()). The password gate
        // and the gallery keep their own tags below, and a draft's page carries the schedule's,
        // matching the branches of the meta slot.
        // Whose background the page wears: on an event page, the venue's or performer's when it
        // has one and somebody runs it (the same rule GuestTheme::lookRole() reads), else this
        // schedule's. Drawn on a layer of its own (partials/guest-background), unless the owner's
        // custom CSS styles the page background itself, which keeps the rule on body it was
        // written against (ScheduleLook::customCssStylesPageBackground()); Aurora draws its layer either
        // way. A solid colour is a colour on body, with no layer.
        $bg = ($event && $otherRole && $otherRole->isClaimed() && (new \App\View\Schedules\ScheduleLook($otherRole))->hasConfiguredBackground()) ? $otherRole : $role;
        // Another schedule's Aurora would be drawn over this one's own CSS background: its
        // owner's page wears its own background instead, as it did before Aurora.
        if ($bg !== $role && $bg->background === 'aurora' && (new \App\View\Schedules\ScheduleLook($role))->customCssStylesPageBackground()) {
            $bg = $role;
        }
        $bgLegacy = ! $paintBackground || (in_array($bg->background, ['gradient', 'image'], true) && (new \App\View\Schedules\ScheduleLook($role))->customCssStylesPageBackground());
        $bgAurora = ($paintBackground && $bg->background === 'aurora') ? \App\Services\GuestPages\Aurora::for($bg) : null;
        $bgLayer = $bgAurora !== null || (! $bgLegacy && in_array($bg->background, ['gradient', 'image'], true));
        // The 2026-11 redesign: a guest page is drawn on the stage's own dark ground, edge to
        // edge, with the schedule's colour as a glow (partials/guest-stage-styles), never on the
        // owner's background. An embed sits on the owner's own site and keeps its transparent
        // ground.
        $stageGround = ! request()->embed;
        // A schedule that chose Aurora keeps it as the light across the top of its page, fading
        // into the dark below (the owner's pick of two, 2026-11-19); every other background is
        // the plain ground with the static glow in the schedule's colour. An owner who wants a
        // calm page picks a solid background.
        $auroraGlow = $stageGround && $bg->background === 'aurora' && $bgAurora !== null;
        // Any other background the owner chose is drawn the same way (the owner's call, 2026-11-19):
        // a photo or a gradient on the background layer, held to the top of the page and faded
        // into the dark; a solid colour as a light of that colour across the top. The accent's
        // own glow is the fallback for a schedule that chose no background.
        // An owner whose custom CSS styles the page's background ($bgLegacy) keeps the page they
        // wrote it for: their background on body, the sheet clear over it, and no glow.
        $bgGlow = $stageGround && ! $bgLegacy && ! $auroraGlow && (new \App\View\Schedules\ScheduleLook($bg))->hasConfiguredBackground() && in_array($bg->background, ['image', 'gradient', 'solid'], true);
        $bgGlowColor = $bgGlow && $bg->background === 'solid' ? \App\Utils\ColorUtils::normalizeHex($bg->background_color) : null;
        if ($bgGlow && $bg->background === 'solid' && ! $bgGlowColor) {
            $bgGlow = false;
        }
        // The glow is the background at every width, the schedule page's phone included (it used
        // to paint its own banner behind the header instead, and so asked for no picture here).
        if ($bgGlow) {
            $showMobileBackground = true;
        }
        // A photo as the glow is the page's LCP element on a phone, so it is preloaded there, by
        // the URL partials/guest-background-css paints at that width (the schedule page used to
        // pass it for its own banner; without it a phone waited some 2.5s longer for it).
        // The schedule page only (an event page's own flyer is its LCP, and already asked for
        // first), and only under a header with no picture of its own, which is then the LCP
        // (role/show-guest's $hasHeaderImage, logo walls aside).
        $headerPictured = ! in_array($role->header_image, \App\Models\Role::HEADER_IMAGE_KEYWORDS, true) && ($role->header_image || $role->header_image_url);
        if ($bgGlow && ! $bgGlowColor && $bg->background === 'image' && ! request()->graphic && ! ($event && $event->exists) && ! $headerPictured) {
            $mobileBannerImage ??= (new \App\View\Schedules\ScheduleImages($bg))->backgroundImageUrl(960, pageWidth: true);
        }
        if ($stageGround && ! $auroraGlow && ! ($bgGlow && ! $bgGlowColor)) {
            $bgLayer = false;
            $bgAurora = null;
        }

        $guestMetaDescription = match (true) {
            ($passwordGate ?? false) || $galleryMode => '',
            $event && $event->exists && ! $event->is_draft => \App\Services\GuestPages\GuestSeo::eventDescription($event, $occurrenceDate, $guestLang, $role),
            $role->exists => \App\Services\GuestPages\GuestSeo::scheduleDescription($role, $upcoming),
            default => '',
        };
    @endphp

    <x-slot name="meta">
        {{-- The mobile LCP image, asked for before anything else in the head. On a phone the
             schedule page's largest paint is the background banner role/show-guest paints behind
             its header (the lab measured 11.2 s, on a 1.1MB original), and a CSS background is
             found only once the stylesheet and the markup that uses it have both arrived. Only the
             schedule page passes it (AppGuestLayout::$mobileBannerImage), and media= keeps a
             desktop from fetching a phone's image it will never paint. --}}
        @if ($mobileBannerImage)
        <link rel="preload" as="image" href="{{ $mobileBannerImage }}" media="(max-width: 767px)" fetchpriority="high">
        @endif
        @php
            // With one or two coming events the list draws them as large cards (role/partials/
            // calendar, .gk-few), and the first card's flyer is the page's LCP: asked for here, by
            // the srcset and sizes the card uses, so it does not wait for the list's script and
            // its fetch. $upcoming is looked up for the schedule page only.
            $fewLead = null;
            if ($upcoming && ! $headerPictured && ! request()->embed && ! request()->graphic && $upcoming->count() >= 1 && $upcoming->count() <= 2) {
                $fewLead = $upcoming->first()['event'] ?? null;
                if ($fewLead && ! $fewLead->getImageUrl()) {
                    $fewLead = null;
                }
            }
        @endphp
        @if ($fewLead)
        <link rel="preload" as="image" href="{{ $fewLead->getImageUrl() }}" @if ((new \App\View\Events\EventImages($fewLead))->imageSrcset()) imagesrcset="{{ (new \App\View\Events\EventImages($fewLead))->imageSrcset() }}" imagesizes="(min-width: 48rem) 28rem, 100vw" @endif fetchpriority="high">
        @endif

        {{-- The schedule half is ScheduleAccess::isIndexableHost(), the same rule both sitemaps apply, so
             neither submits a URL this tag then refuses. It covers an unverified schedule (above)
             and demo content: the /examples showcase and Springfield schedules exist to be LOOKED
             AT, not to rank. Googlebot was spending a quarter of its crawl on them -
             countyfairgrounds, weekendyogaretreat, battleofthebands, karateclub and painting alone
             took ~165k of 637k requests in 89 days, several out-crawling the tenant that earns 44%
             of the property's clicks - and thousands of thin fabricated event pages are a
             site-wide quality signal. They stay fully viewable; only the indexing goes. The
             schedule's own pages also answer noindex while it has no accepted event and no
             description (ScheduleAccess::hasNothingToIndex()); an event's page keeps its own rule. --}}
        @if ($noIndex || request()->embed || request('graphic') || (isset($event) && $event->exists && ($event->is_private || $event->is_draft)) || ($role->exists && ! (new \App\Services\Schedules\ScheduleAccess($role))->isIndexableHost()) || (! (isset($event) && $event->exists) && (new \App\Services\Schedules\ScheduleAccess($role))->hasNothingToIndex()))
            <meta name="robots" content="noindex, nofollow">
        @else
            {{-- max-image-preview:large and the uncapped snippet and video previews, as on the
                 marketing pages: without them Google shows a tenant's event at thumbnail size. --}}
            <meta name="robots" content="{{ \App\Services\Marketing\SeoUtils::ROBOTS_INDEX }}">
        @endif

        @if ($guestHasAltLang)
            @php
                $hreflangBase = $pageMeta['canonical'] ?? $galleryCanonicalUrl ?? $eventCanonicalUrl ?? $role->getCanonicalUrl();
            @endphp
            <link rel="alternate" hreflang="{{ $guestTargetLang }}" href="{{ $hreflangBase }}?lang={{ $guestTargetLang }}">
            <link rel="alternate" hreflang="{{ $guestPrimaryLang }}" href="{{ $hreflangBase }}">
            <link rel="alternate" hreflang="x-default" href="{{ $hreflangBase }}">
        @endif

        @php
            $localeMap = ['en' => 'en_US', 'es' => 'es_ES', 'de' => 'de_DE', 'fr' => 'fr_FR', 'it' => 'it_IT', 'pt' => 'pt_BR', 'pt-PT' => 'pt_PT', 'he' => 'he_IL', 'nl' => 'nl_NL', 'ar' => 'ar_SA', 'et' => 'et_EE', 'ru' => 'ru_RU', 'ro' => 'ro_RO', 'tr' => 'tr_TR'];
            $ogLocale = $localeMap[$role->language_code] ?? 'en_US';
        @endphp
        <meta property="og:locale" content="{{ $ogLocale }}">

        @if ($pageMeta)
            {{-- A page that stands on its own (AppGuestLayout::$pageMeta: the vendor map). --}}
            <link rel="canonical" href="{{ $pageMeta['canonical'] }}">
            <meta name="description" content="{{ $pageMeta['description'] }}">
            <meta property="og:type" content="website">
            <meta property="og:title" content="{{ $pageMeta['title'] }}">
            <meta property="og:description" content="{{ $pageMeta['description'] }}">
            @if (! empty($pageMeta['image']))
            <meta property="og:image" content="{{ $pageMeta['image'] }}">
            @if (! empty($pageMeta['image_width']) && ! empty($pageMeta['image_height']))
            <meta property="og:image:width" content="{{ $pageMeta['image_width'] }}">
            <meta property="og:image:height" content="{{ $pageMeta['image_height'] }}">
            @endif
            <meta property="og:image:alt" content="{{ $pageMeta['title'] }}">
            <meta name="twitter:image" content="{{ $pageMeta['image'] }}">
            @endif
            <meta property="og:url" content="{{ $pageMeta['canonical'] }}">
            <meta property="og:site_name" content="{{ $role->translatedName() ?: config('app.name') }}">
            <meta name="twitter:title" content="{{ $pageMeta['title'] }}">
            <meta name="twitter:description" content="{{ $pageMeta['description'] }}">
            <meta name="twitter:card" content="{{ ! empty($pageMeta['image']) ? 'summary_large_image' : 'summary' }}">
        @elseif ($event && $event->exists && ($passwordGate ?? false))
            @php
                // The schedule's own logo, never the event's flyer: this page is password gated,
                // so its imagery is precisely what the owner chose not to make public. And never
                // /images/social/home.jpg, which put an Event Schedule advert in the WhatsApp
                // preview of somebody else's private event.
                $gateOgImage = $role->profile_image_url ?: null;
            @endphp
            <meta name="description" content="{{ __('messages.event_password_required') }}">
            <meta property="og:type" content="event">
            <meta property="og:title" content="{{ __('messages.event_password_required') }}">
            <meta property="og:description" content="{{ __('messages.event_password_required') }}">
            @if ($gateOgImage)
            <meta property="og:image" content="{{ $gateOgImage }}">
            @endif
            <meta property="og:url" content="{{ $eventCanonicalUrl }}">
            <meta property="og:site_name" content="{{ $role->translatedName() ?: config('app.name') }}">
            <meta name="twitter:title" content="{{ __('messages.event_password_required') }}">
            <meta name="twitter:description" content="{{ __('messages.event_password_required') }}">
            @if ($gateOgImage)
            <meta name="twitter:image" content="{{ $gateOgImage }}">
            @endif
            <meta name="twitter:card" content="{{ $gateOgImage ? 'summary_large_image' : 'summary' }}">
        @elseif ($event && $event->exists && !$event->is_draft)
            @if ($galleryMode)
                @php
                    // A dated gallery names its night (GuestSeo::galleryDate()), or every one of a
                    // series' galleries had this same title and description.
                    $galleryDate = \App\Services\GuestPages\GuestSeo::galleryDate($event, $occurrenceDate);
                    $galleryTitle = $guestEventName . ' - ' . __('messages.photo_gallery') . ($galleryDate ? ' - ' . $galleryDate : '');
                    // The first photo the gallery SHOWS (AppGuestLayout::$galleryImage), never the
                    // event's first photo of any night: that previewed another night's photo.
                    // Never /images/social/home.jpg: an event with no photo, no flyer and no
                    // schedule or venue logo advertises no image, and the scraper falls back to
                    // the page's own contents rather than to an advert of ours.
                    $galleryOgImage = $galleryImage ?: $event->getImageUrl();
                    // $occurrenceDate, not $date: the undated gallery fills $date in with the next
                    // occurrence, and the series gallery names no date (GuestSeo::eventWhen()).
                    $galleryDescription = (new \App\Services\Events\EventUrls($event))->getMetaDescription($occurrenceDate, $guestLang, $role);
                @endphp
                <link rel="canonical" href="{{ $galleryCanonicalUrl }}{{ $guestLangSuffix }}">
                <meta name="description" content="{{ $galleryTitle }}">
                <meta property="og:type" content="website">
                <meta property="og:title" content="{{ $galleryTitle }}">
                <meta property="og:description" content="{{ $galleryDescription }}">
                @if ($galleryOgImage)
                <meta property="og:image" content="{{ $galleryOgImage }}">
                <meta property="og:image:alt" content="{{ $galleryTitle }}">
                @endif
                <meta property="og:url" content="{{ $galleryCanonicalUrl }}">
                <meta property="og:site_name" content="{{ $role->translatedName() ?: config('app.name') }}">
                <meta name="twitter:title" content="{{ $galleryTitle }}">
                <meta name="twitter:description" content="{{ $galleryDescription }}">
                @if ($galleryOgImage)
                <meta name="twitter:image" content="{{ $galleryOgImage }}">
                <meta name="twitter:image:alt" content="{{ $galleryTitle }}">
                @endif
                <meta name="twitter:card" content="{{ $galleryOgImage ? 'summary_large_image' : 'summary' }}">
            @else
            <link rel="canonical" href="{{ $eventCanonicalUrl }}{{ $guestLangSuffix }}">
            <meta name="description" content="{{ $guestMetaDescription }}">
            <meta property="og:type" content="event">
            <meta property="og:title" content="{{ $guestEventName }}">
            <meta property="og:description" content="{{ $guestMetaDescription }}">
            {{-- EventImages::shareImage() is the picture this page shows: the flyer, else the first
                 performer with a photo, the venue's or this schedule's own, as the page's hero
                 picks them (EventImages::pagePhotoRoles()). Uploads only, so null here means the page
                 shows no such picture. Advertising none lets the scraper fall back to their own
                 page, which beats handing it an advert of ours. --}}
            @php $eventOgImage = (new \App\View\Events\EventImages($event))->shareImage($role); @endphp
            @if ($eventOgImage)
            <meta property="og:image" content="{{ $eventOgImage['url'] }}">
            @if (isset($eventOgImage['width'], $eventOgImage['height']))
            <meta property="og:image:width" content="{{ $eventOgImage['width'] }}">
            <meta property="og:image:height" content="{{ $eventOgImage['height'] }}">
            @endif
            <meta property="og:image:alt" content="{{ $guestEventName }}">
            @endif
            <meta property="og:url" content="{{ $eventShareUrl }}">
            <meta property="og:site_name" content="{{ $role->translatedName() ?: config('app.name') }}">
            <meta name="twitter:title" content="{{ $guestEventName }}">
            <meta name="twitter:description" content="{{ $guestMetaDescription }}">
            @if ($eventOgImage)
            <meta name="twitter:image" content="{{ $eventOgImage['url'] }}">
            <meta name="twitter:image:alt" content="{{ $guestEventName }}">
            @endif
            <meta name="twitter:card" content="{{ $eventOgImage ? 'summary_large_image' : 'summary' }}">
            @endif
        @elseif ($role->exists)
            <link rel="canonical" href="{{ $role->getCanonicalUrl() }}{{ $guestLangSuffix }}">
            <meta name="description" content="{{ $guestMetaDescription }}">
            <meta property="og:description" content="{{ $guestMetaDescription }}">
            <meta name="twitter:description" content="{{ $guestMetaDescription }}">
            @if ($name = $role->translatedName())
            <meta property="og:title" content="{{ $name }}">
            <meta name="twitter:title" content="{{ $name }}">
            @endif
            {{-- No @else: a schedule with no picture used to advertise US in its own link preview.
                 Advertising nothing is the right fallback. It does not guarantee a picture-less
                 card - Facebook's crawler will pick one out of the page body - but whatever it
                 finds there is the owner's, which an advert of ours never is. ScheduleImages::shareImage()
                 is the header (in the banner style, the one that draws it), logo or background
                 the owner UPLOADED, never built-in art. --}}
            @php $scheduleOgImage = (new \App\View\Schedules\ScheduleImages($role))->shareImage(); @endphp
            @if ($scheduleOgImage)
            <meta property="og:image" content="{{ $scheduleOgImage['url'] }}">
            @if (isset($scheduleOgImage['width'], $scheduleOgImage['height']))
            <meta property="og:image:width" content="{{ $scheduleOgImage['width'] }}">
            <meta property="og:image:height" content="{{ $scheduleOgImage['height'] }}">
            @endif
            <meta property="og:image:alt" content="{{ $name ?? $role->translatedName() }}">
            <meta name="twitter:image" content="{{ $scheduleOgImage['url'] }}">
            <meta name="twitter:image:alt" content="{{ $name ?? $role->translatedName() }}">
            @endif
            <meta property="og:type" content="website">
            <meta property="og:url" content="{{ $role->getCanonicalUrl() }}">
            <meta property="og:site_name" content="{{ $role->translatedName() ?: config('app.name') }}">
            <meta name="twitter:card" content="{{ $scheduleOgImage ? 'summary_large_image' : 'summary' }}">
        @endif
    </x-slot>

    <x-slot name="head">

        {{-- An event inside an embedded calendar: every link leaves the frame, because our own
             pages, the maps, a video and an organizer's own site all refuse to be framed, and the
             frame has no session to buy with. Back and the other dates of a series say _self. --}}
        @if ($embedEvent)
        <base target="_blank">
        @endif

        {{-- The schedule's logo is the favicon on its guest pages (Pro/Enterprise): the :icon on
             x-app-layout above, which prints it instead of ours rather than after it. 
             Its home-screen icon (:touch-icon) is not plan-gated: the guide promises it on every
             plan, and iOS reads only apple-touch-icon, so without it a free schedule saved to an
             iPhone got a letter. No image: the manifest's calendar glyph, never our logo. --}}

        {{-- This schedule's own manifest, never the platform one. Not plan-gated, unlike the
             favicon above: that gate chooses between a tenant's logo and a neutral default,
             whereas the alternative here is showing OUR logo full screen to their audience. --}}
        @include('partials.web-app-manifest', ['manifestRole' => $role])

        {{-- array_filter: the Role accessor reads an invalid font as null, as it does a missing one.
             Served from this install (font_stylesheet_url()), never from Google Fonts, which would
             hand every visitor's IP address to Google without asking. --}}
        {{-- The guest pages' own type (the 2026-11 redesign): Rubik, served from this install. --}}
        @if ($stageGround && ($rubikStylesheet = font_stylesheet_url('Rubik')))
        {{-- Its Latin file (one variable font for every weight, and the digits of every script)
             asked for with the stylesheet rather than after it, so the swap comes sooner. --}}
        @if (is_file(public_path('vendor/fonts/Rubik/iJWKBXyIfDnIV7nBrXyw023e.woff2')))
        <link rel="preload" as="font" type="font/woff2" href="{{ asset('vendor/fonts/Rubik/iJWKBXyIfDnIV7nBrXyw023e.woff2') }}" crossorigin>
        @endif
        <link href="{{ $rubikStylesheet }}" rel="stylesheet">
        @endif
        @foreach(array_filter($fonts) as $font)
            @if ($fontStylesheet = font_stylesheet_url($font))
            {{-- Its Latin file asked for at once, as Rubik's is above (font_preload_url()). --}}
            @if ($fontFile = font_preload_url($font))
            <link rel="preload" as="font" type="font/woff2" href="{{ $fontFile }}" crossorigin>
            @endif
            <link href="{{ $fontStylesheet }}" rel="stylesheet">
            @endif
        @endforeach

        {{-- The schedule's colours and the guest kit, BEFORE the block below: it ends with the
             owner's custom CSS, which must be able to overrule both. --}}
        @include('partials.guest-theme')
        @include('partials.guest-kit-styles')
        @include('partials.guest-stage-styles')
        @if ($bgAurora)
        @include('partials.aurora-styles')
        @endif
        {{-- The month's kit, on a page that draws a calendar (role/partials/calendar says so). --}}
        {{-- The schedule's events, asked for beside the stylesheets rather than once the page's
             script has started (role/partials/calendar sets the URL, the very one it fetches). --}}
        @if ($eventsPreload = request()->attributes->get('calendar_events_preload'))
        <link rel="preload" as="fetch" href="{{ $eventsPreload }}" crossorigin>
        @endif
        @if (request()->attributes->get('month_kit'))
        @include('partials.month-kit-styles')
        @include('partials.filter-panel-styles')
        @endif

        <style {!! nonce_attr() !!}>
        @if (request()->embed)
        html {
            height: 100%;
        }
        @endif

        main {
            height: 100%;
        }

        .gp-banner a {
            text-decoration: underline;
            font-weight: 600;
        }

        body {
            @media (prefers-color-scheme: dark) {
                color: #33383C !important;
            }
            @media (prefers-color-scheme: light) {
                color: #33383C !important;
            }
            font-family: {!! $stageGround ? "'Rubik', " : '' !!}-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif !important;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            @if ($stageGround && ! $bgLegacy)
                background: var(--gk-stage) !important;
            @elseif ($bg->background == 'solid')
                background-color: {{ $bg->background_color }} !important;
            @elseif ($bgLegacy)
                @include('partials.guest-background-legacy')
            @endif
        }

        @if ($bgLayer)
        @include('partials.guest-background-css')
        @endif
        @if ($stageGround && $bgLegacy)
        .gk-stage { background: transparent; }
        .gk-stage::before { display: none; }
        @endif
        @if ($bgGlow && ! $bgGlowColor)
        {{-- A photo or a gradient as the glow: the layer held to the top and faded into the dark,
             and dimmed a little, so a bright photo still reads under the name. --}}
        .gk-stage { background: transparent; }
        .gk-stage::before { display: none; }
        .gp-bg { position: absolute; inset: 0 0 auto 0; height: 52rem; -webkit-mask-image: linear-gradient(to bottom, rgb(0 0 0 / .9) 0%, rgb(0 0 0 / .6) 40%, rgb(0 0 0 / .2) 75%, transparent 100%); mask-image: linear-gradient(to bottom, rgb(0 0 0 / .9) 0%, rgb(0 0 0 / .6) 40%, rgb(0 0 0 / .2) 75%, transparent 100%); }
        .gp-bg::after { content: ""; position: absolute; inset: 0; background: linear-gradient(to bottom, rgb(255 255 255 / .66), rgb(255 255 255 / .86) 16rem); }
        {{-- Dark: a deep scrim of the page's own ground, so a light photo never turns into a grey
             wash under white words. --}}
        {{-- The rgb() first for a browser without color-mix(), which would otherwise drop the rule
             and keep the light wash over a dark page. --}}
        :where(.dark) .gp-bg::after { background: linear-gradient(to bottom, rgb(13 26 34 / .55), rgb(13 26 34 / .86) 18rem); background: linear-gradient(to bottom, color-mix(in srgb, var(--gk-stage) 55%, transparent), color-mix(in srgb, var(--gk-stage) 86%, transparent) 18rem); }
        @media (max-width: 767.98px) { .gp-bg { display: block; } }
        {{-- The page under the glow is the ink, never the background's own base colour (a
             gradient sets one on body), which flooded the page below the glow. --}}
        body { background: var(--gk-stage) !important; }
        @elseif ($bgGlowColor)
        {{-- A solid colour as a light of that colour across the top. --}}
        .gk-stage::before, [dir="rtl"] .gk-stage::before { background: radial-gradient(100rem 46rem at 50% -8rem, {{ $bgGlowColor }}40, transparent 74%); }
        :where(.dark) .gk-stage::before, :where(.dark) [dir="rtl"] .gk-stage::before { background: radial-gradient(100rem 46rem at 50% -8rem, {{ $bgGlowColor }}a6, transparent 74%); }
        @endif
        @if ($auroraGlow)
        {{-- Aurora as the glow: its layer held to the top of the page and faded out, the sheet
             clear over it, the static glow not drawn. --}}
        .gk-stage { background: transparent; }
        {{-- Under the glow the page is its own ground, not Aurora's warm one (the cards are the
             page's colour and looked foreign on it). --}}
        body { background: var(--gk-stage) !important; }
        .gk-stage::before { display: none; }
        .gp-bg { position: absolute; inset: 0 0 auto 0; height: 52rem; -webkit-mask-image: linear-gradient(to bottom, #000 0%, rgb(0 0 0 / .65) 40%, rgb(0 0 0 / .25) 75%, transparent 100%); mask-image: linear-gradient(to bottom, #000 0%, rgb(0 0 0 / .65) 40%, rgb(0 0 0 / .25) 75%, transparent 100%); }
        @endif

        @if ($role->custom_css && $role->isPro())
        {!! strip_tags($role->custom_css) !!}
        @endif

        /* GP Language Switcher */
        .gp-lang-switcher { background-color: #f3f4f6; }
        .gp-lang-active { background-color: #fff; color: #111827; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
        .gp-lang-inactive { color: #4b5563; }
        .gp-lang-inactive:hover { color: #374151; }
        .dark .gp-lang-switcher { background: linear-gradient(135deg, rgb(var(--ap-border)), rgb(var(--ap-surface))); border: 1px solid rgba(255,255,255,0.06); }
        .dark .gp-lang-active { background-color: rgb(var(--ap-rail-deep)); color: rgb(var(--ap-ink-2)); box-shadow: inset 0 2px 4px rgba(0,0,0,0.5); }
        .dark .gp-lang-inactive { color: rgb(var(--ap-ink-3)); }
        .dark .gp-lang-inactive:hover { color: rgb(var(--ap-ink-2)); background-color: rgba(255,255,255,0.1); }

        </style>

        @if ($galleryMode)
            {{-- No Event node and no schedule node. The gallery is ABOUT the event, not the event:
                 printing the same Event here made two URLs compete for one rich result, one of
                 them a page whose content is fan photos. The breadcrumb below still ties it to
                 the event page. --}}
        @elseif ($event && $event->exists && $event->starts_at && !$event->is_draft && !($passwordGate ?? false))
            {{-- EventSchema::schemaNode() is where the rules live. It is dated by $date, the occurrence
                 this page shows (the next one on the undated page), while its url and offers name
                 the page's canonical - the SERIES on a recurring event - with this page's ?lang=,
                 exactly as the canonical tag above. The private join link (event_url) is never in it. --}}
            <script type="application/ld+json" {!! nonce_attr() !!}>
            {!! \App\Services\Marketing\SeoUtils::jsonLd((new \App\View\Events\EventSchema($event))->schemaNode($date ?? null, $role, $guestLang)) !!}
            </script>
        @elseif ($role->exists)
            {{-- ScheduleSchema::schemaNode(): an EventVenue, Person or Organization with the page's upcoming
                 events, and no sameAs for an unverified schedule. $upcoming is only looked up by
                 the schedule page itself; everywhere else the node lists no events. --}}
            <script type="application/ld+json" {!! nonce_attr() !!}>
            {!! \App\Services\Marketing\SeoUtils::jsonLd((new \App\View\Schedules\ScheduleSchema($role))->schemaNode($guestLang, $isUnverifiedRole, $upcoming ?? collect())) !!}
            </script>

            {{-- The site's name is the schedule's, where the schedule is the site: its home, at the
                 root of its own host (ScheduleSchema::websiteSchemaNode()). --}}
            @if ($scheduleHome && ($websiteJsonLd = (new \App\View\Schedules\ScheduleSchema($role))->websiteSchemaNode($guestLang)))
            <script type="application/ld+json" {!! nonce_attr() !!}>
            {!! \App\Services\Marketing\SeoUtils::jsonLd($websiteJsonLd) !!}
            </script>
            @endif
        @endif

        @php
            // A schedule serving on its own active custom domain IS the site, so the breadcrumb
            // roots at the schedule rather than at marketing_url(). Google discards a breadcrumb
            // whose first item sits on a different domain, which is what the marketing root was on
            // every custom domain. Same predicate the canonical uses, so the two always agree.
            $breadcrumbRootsAtSchedule = (new \App\Services\Schedules\ScheduleUrls($role))->mainAddressIsCustomDomain();
            // Crumbs in order; positions are numbered from the list, so dropping the marketing
            // root on a custom domain cannot leave a gap or a duplicate.
            $breadcrumbCrumbs = [];
            if (! $breadcrumbRootsAtSchedule) {
                $breadcrumbCrumbs[] = [__('messages.home'), marketing_url()];
            }
            $breadcrumbCrumbs[] = [$role->translatedName(), $role->getCanonicalUrl()];

            $breadcrumbForEvent = $event && $event->exists && $event->starts_at && ! $event->is_draft && ! ($passwordGate ?? false);
            if ($breadcrumbForEvent) {
                $breadcrumbCrumbs[] = [$guestEventName, $eventCanonicalUrl];
            }

            // A schedule page on its own domain would be a one-item trail, which says nothing.
            $breadcrumbJsonLd = null;
            if ($breadcrumbForEvent || ($role->exists && ! $breadcrumbRootsAtSchedule)) {
                $breadcrumbJsonLd = [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => array_map(fn ($crumb, $index) => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $crumb[0],
                        'item' => $crumb[1],
                    ], $breadcrumbCrumbs, array_keys($breadcrumbCrumbs)),
                ];
            }
        @endphp

        @if ($breadcrumbJsonLd)
            <script type="application/ld+json" {!! nonce_attr() !!}>
            {!! \App\Services\Marketing\SeoUtils::jsonLd($breadcrumbJsonLd) !!}
            </script>
        @endif

        {{-- Not on the gallery, which shows photos: a VideoObject belongs on the page that plays it. --}}
        @if ($event && $event->exists && !($passwordGate ?? false) && ! $galleryMode)
            @php
                $allVideos = $event->approvedVideos;
                $videoSchemaItems = [];
                // The Event node's own plain-text description (block-aware, entity-decoded), else the
                // event's name: a VideoObject needs one, and strip_tags() glued words across lines.
                $videoDescription = $allVideos->isNotEmpty()
                    ? ((new \App\View\Events\EventSchema($event))->getSchemaDescription($guestLang, $role) ?? \App\Services\Marketing\SeoUtils::cleanText($guestEventName))
                    : null;
                foreach ($allVideos as $video) {
                    $videoId = \App\Services\Links\YouTubeLinks::extractYouTubeVideoId($video->youtube_url);
                    if ($videoId) {
                        $videoSchemaItems[] = [
                            '@type' => 'VideoObject',
                            'name' => $guestEventName . ($video->eventPart ? ' - ' . $video->eventPart->nameInLanguage($guestLang, $event->getTranslationLanguageCode()) : ''),
                            'description' => $videoDescription,
                            'thumbnailUrl' => 'https://img.youtube.com/vi/' . $videoId . '/hqdefault.jpg',
                            'uploadDate' => $video->created_at->toIso8601String(),
                            'contentUrl' => $video->youtube_url,
                            'embedUrl' => 'https://www.youtube-nocookie.com/embed/' . $videoId,
                        ];
                    }
                }
            @endphp
            @foreach ($videoSchemaItems as $videoSchema)
            <script type="application/ld+json" {!! nonce_attr() !!}>
            {!! \App\Services\Marketing\SeoUtils::jsonLd($videoSchema + ['@context' => 'https://schema.org']) !!}
            </script>
            @endforeach
        @endif

        {{-- Meta Pixel for boosted events. Measures the Boost campaign the schedule paid for, so
             it is the MARKETING consent category: nothing is requested from Facebook until the
             visitor grants it (window.esConsent, partials/consent-state.blade.php), here or later
             on this page. consent_required() turns the banner on whenever META_PIXEL_ID is set.
             No <noscript> image: it would fire without anyone being asked. Never in an embed,
             which is a page on someone else's site. --}}
        @if ($event && $event->exists && $event->activeBoostCampaign && ! request()->embed)
        @php $metaPixelId = config('services.meta.pixel_id'); @endphp
        @if ($metaPixelId)
        <script {!! nonce_attr() !!}>
            (function () {
                // Read while this runs: the page body carries no per-request value.
                var nonce = (document.currentScript && document.currentScript.nonce) || '';
                var loaded = false;
                var load = function () {
                    var granted = !!(window.esConsent && window.esConsent.has('marketing'));
                    // Withdrawn on this page after the pixel loaded: cookie-consent.js deletes its
                    // cookies, and this stops it sending (its automatic events included) or
                    // writing them again. Granted again, it resumes.
                    if (loaded) {
                        fbq('consent', granted ? 'grant' : 'revoke');
                        return;
                    }
                    if (!granted) {
                        return;
                    }
                    loaded = true;
                    !function(f,b,e,v,n,t,s)
                    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
                    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
                    n.queue=[];t=b.createElement(e);t.async=!0;t.nonce=nonce;
                    t.src=v;s=b.getElementsByTagName(e)[0];
                    s.parentNode.insertBefore(t,s)}(window, document,'script',
                    'https://connect.facebook.net/en_US/fbevents.js');
                    fbq('init', @json($metaPixelId));
                    fbq('track', 'PageView');
                    fbq('track', 'ViewContent', {
                        content_ids: [@json((string) $event->id)],
                        content_name: @json($guestEventName),
                        content_type: 'product',
                        content_category: @json((new \App\View\Events\EventSchema($event))->getSchemaAttendanceMode() === 'https://schema.org/OnlineEventAttendanceMode' ? 'online_event' : 'event')
                    });
                };
                try { load(); } catch (e) {}
                document.addEventListener('es:consent-change', function () {
                    try { load(); } catch (e) {}
                });
            })();
        </script>
        @endif
        @endif

        @include('partials.site-head-code')

        {{ isset($head) ? $head : '' }}
    </x-slot>

    <x-slot name="footCode">@include('partials.site-foot-code')</x-slot>

    @php
        $isRtl = $role->isRtl();
        $isRoleRtl = in_array($role->language_code, ['ar', 'he']);
    @endphp

    @if ($bgLayer)
        @include('partials.guest-background')
    @endif

    <div id="main-content" tabindex="-1" class="flex-grow relative">
        {{-- The schedule's own people see a thin bar over their public page that says so, with
             the way back to managing it (the 2026-11 redesign), in place of the header's Manage
             button. Never in an embed, and never to a visitor. --}}
        @if (($bannerBar || ($event && request()->routeIs('event.view_guest', 'event.view_guest_full', 'event.view_guest_with_id'))) && ! request()->embed && auth()->check() && auth()->user()->isMember($role->subdomain))
            <div class="gk-ownerbar" translate="no">
                <div class="gk-ownerbar-inner">
                    <span class="gk-ownerbar-text">{{ $event ? __('messages.owner_bar_event') : __('messages.owner_bar_schedule') }}</span>
                    <span class="gk-ownerbar-links">
                        @if ($event && auth()->user()->canEditEvent($event))
                            <a href="{{ app_url(route('event.edit', ['subdomain' => $role->subdomain, 'hash' => \App\Utils\UrlUtils::encodeId($event->id)], false)) }}">{{ __('messages.edit_event') }}</a>
                        @endif
                        <a href="{{ app_url(route('role.view_admin', ['subdomain' => $role->subdomain, 'tab' => 'schedule'], false)) }}">{{ __('messages.manage') }} <span aria-hidden="true">{!! is_rtl() ? '&larr;' : '&rarr;' !!}</span></a>
                    </span>
                </div>
            </div>
        @endif

        @if ($exampleBar)
            @include('partials.example-schedule-bar')
        @endif

        {{-- The owner's announcement bar, full-bleed against the top edge so it reads as a
             page-level notice. Sitting above the language switcher also means the switcher's
             own pt-4 supplies the gap beneath the bar. Opt-in per view: see
             AppGuestLayout::$bannerBar. --}}
        @if ($bannerBar)
            @include('role.partials.guest-banner')
        @endif

        @php
            $switcherLanguages = config('app.supported_languages');
            $switcherTarget = $role->translation_language_code ?: 'en';
            $switcherTargetName = isset($switcherLanguages[$switcherTarget]) ? __('messages.' . $switcherLanguages[$switcherTarget]) : strtoupper($switcherTarget);
            $switcherAuthoredName = isset($switcherLanguages[$role->language_code]) ? __('messages.' . $switcherLanguages[$role->language_code]) : strtoupper($role->language_code);
        @endphp
        @if (! request()->embed && $role->offersTranslation() && ! $hasInlineLangToggle)
            {{-- On the stage the switch keeps to the page's own column (.gk-langbar), so it lines up
                 with the header panel's edge rather than standing out at the window's. --}}
            <div id="gp-language-switcher" class="{{ $stageGround ? 'gk-langbar' : 'container mx-auto flex justify-end '.($isRtl ? 'pl-5' : 'pr-5').' pt-4' }}" @if ($stageGround) style="--gk-col: {{ $upcoming !== null ? '60rem' : '70rem' }}" @endif>
                <div class="gp-lang-switcher flex items-center rounded-full p-1 text-sm shadow-md z-50 {{ $isRtl ? 'flex-row-reverse' : '' }}" translate="no">
                    @if(session()->has('translate') || request()->lang == $switcherTarget)
                        <span class="gp-lang-active px-3 py-1.5 rounded-full font-medium" title="{{ $switcherTargetName }}" aria-label="{{ $switcherTargetName }}">{{ language_badge($switcherTarget, $role->language_code) }}</span>
                        {{-- fullUrlWithQuery, not url(), so switching language keeps the rest of
                             the query string (?layout=, ?category=, ?month= ...) intact. --}}
                        <a href="{{ str_replace('http://', 'https://', request()->fullUrlWithQuery(['lang' => $role->language_code])) }}"
                           data-lang-switch="{{ $role->language_code }}"
                           class="gp-lang-inactive px-3 py-1.5 rounded-full font-medium transition-all duration-200"
                           title="{{ $switcherAuthoredName }}" aria-label="{{ $switcherAuthoredName }}">
                            {{ language_badge($role->language_code, $switcherTarget) }}
                        </a>
                    @else
                        <a href="{{ str_replace('http://', 'https://', request()->fullUrlWithQuery(['lang' => $switcherTarget])) }}"
                           data-lang-switch="{{ $switcherTarget }}"
                           class="gp-lang-inactive px-3 py-1.5 rounded-full font-medium transition-all duration-200"
                           title="{{ $switcherTargetName }}" aria-label="{{ $switcherTargetName }}">
                            {{ language_badge($switcherTarget, $role->language_code) }}
                        </a>
                        <span class="gp-lang-active px-3 py-1.5 rounded-full font-medium" title="{{ $switcherAuthoredName }}" aria-label="{{ $switcherAuthoredName }}">{{ language_badge($role->language_code, $switcherTarget) }}</span>
                    @endif
                </div>
            </div>
        @endif

        {{-- The language links above (and the compact header's inline toggle) are rendered with
             the query string the page was REQUESTED with. The schedule page rewrites its own
             address afterwards - a filter picked from the Filters panel, a sub-schedule, a month -
             so a link built at render time would switch language and silently drop all of that.
             Rebuild each link from the live address just before it is followed, touching only
             ?lang=. On every pointer, focus and click so middle-click and copy-link agree too. --}}
        @if (! request()->embed && $role->offersTranslation())
        <script {!! nonce_attr() !!}>
            (function () {
                function refreshLangLink(e) {
                    var link = e.target && e.target.closest ? e.target.closest('a[data-lang-switch]') : null;
                    if (!link) return;
                    try {
                        var url = new URL(window.location.href);
                        url.searchParams.set('lang', link.getAttribute('data-lang-switch'));
                        link.href = url.toString();
                    } catch (err) {
                        // Leave the server-rendered href in place.
                    }
                }
                ['pointerdown', 'focusin', 'click', 'contextmenu'].forEach(function (type) {
                    document.addEventListener(type, refreshLangLink, true);
                });
            })();
        </script>
        @endif

        {{ $slot }}
    </div>

    @if ($cart)
        @include('partials.guest-cart', ['role' => $role])
    @endif

    {{-- Monetization slot. Deliberately outside #main-content (and so outside the
         #calendar-app Vue mount), directly above the privacy pill and the credit chip. Opt-in per view: see AppGuestLayout::$adSlot. --}}
    @if ($adSlot)
        @include('partials.promo-slot')
    @endif

    @php
        // Which of the chip's jobs applies here, or null for none - see
        // SchedulePlan::creditChipReason(). Off the nexus it is unconditional, whatever the tenant's
        // plan; on the nexus it is the free tier's credit and an admin-granted plan's. hosted
        // and is_nexus are independent env vars, so the reasons are ordered there rather than
        // unpicked here.
        $creditReason = (new \App\Services\Schedules\SchedulePlan($role))->creditChipReason();

        // Tagged per reason so the /admin traffic sources report can tell an operator's own
        // platform apart from a selfhost install apart from our own free tier apart from a
        // granted plan. The marketing layout builds its canonical from request()->path(), so the
        // query string self-canonicalizes away. The chip always points at eventschedule.com
        // rather than marketing_url(): it is the license attribution, and that is not the
        // operator's to rebrand.
        // (SchedulePlan::creditChipUrl(), which the pages a schedule's mail links to print too.)
        $creditUrl = (new \App\Services\Schedules\SchedulePlan($role))->creditChipUrl() ?? 'https://eventschedule.com';
    @endphp

    {{-- The privacy policy that covers this page, and the way back into the cookie banner (GDPR
         Art. 7(3): withdrawing consent must be as easy as giving it). A pill rather than bare
         text, like the credit chip below, so it stays legible on any schedule background.

         It is the last thing on the page wherever no credit chip follows it (a paid schedule on
         eventschedule.com), and it used to sit against the bottom edge of the window there: the
         chip's own padding was the only room under it. --}}
    @if (! request()->embed && ! request()->graphic)
    {{-- The foot of the page (the 2026-11 designs): one row under a hairline, in the page's own
         column. At its start the privacy policy that covers this page and the way back into the
         cookie banner (GDPR Art. 7(3): withdrawing consent must be as easy as giving it); at its
         end, where it is owed, the credit: the ES mark and "Made with Event Schedule". A phone
         centres the two on lines of their own. It is the last thing on the page, so it keeps room
         under it (and es-credit-chip's lift clear of the phone's bar). --}}
    <nav aria-label="{{ __('messages.page_footer') }}" data-privacy-pill class="es-credit-chip es-foot-nav pt-8 pb-8 {{ $creditReason && $role->show_accessibility_widget ? 'es-a11y-credit-clear' : '' }}" style="--gk-col: {{ $upcoming !== null ? '60rem' : '70rem' }}">
        <div class="es-foot">
            <p class="es-foot-links">
                <a href="{{ policy_url('privacy') }}" class="es-foot-link">{{ __('messages.privacy_policy') }}</a>
                @if (cookie_banner_visible())
                    <button type="button" data-cookie-consent-reopen class="es-foot-link">{{ __('messages.cookie_consent_manage') }}</button>
                @endif
                {{-- A selfhost install's home schedule took over the site's address, which used to be
                     the sign-in page (App\Support\HomeSchedule): the team's way in, quietly. --}}
                @if (request()->attributes->get('home_schedule') && ! auth()->check())
                    <a href="{{ route('login') }}" class="es-foot-link">{{ __('messages.log_in') }}</a>
                @endif
            </p>
            @if ($creditReason)
                {{-- Per the AAL license, please do not remove the link to Event Schedule --}}
                <x-guest.credit :url="$creditUrl" />
            @endif
        </div>
    </nav>
    @endif

    {{-- es-credit-chip on its own: an event shown inside an embedded calendar carries the credit as
         the event's own page does (the copied code's credit line is under the calendar, not under
         an overlay), in the same foot, and has no privacy link of its own. --}}
    @if (request()->embed && $embedEvent && $creditReason)
    <div class="es-credit-chip es-foot-nav is-sheet pb-4">
        <div class="es-foot es-foot-end">
            {{-- Per the AAL license, please do not remove the link to Event Schedule --}}
            <x-guest.credit :url="$creditUrl" />
        </div>
    </div>
    @endif

    @if ($role->show_accessibility_widget)
        @include('partials.accessibility-widget')
    @endif

    {{-- An embedded calendar, and an event shown inside one, talk to embed.js on the organizer's
         page when it is there (partials/embed-frame says how). --}}
    @if (request()->embed && ! request('graphic') && request()->get('form') !== 'subscribe')
        @include('partials.embed-frame')
    @endif

</x-app-layout>