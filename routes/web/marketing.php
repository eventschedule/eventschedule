<?php

use App\Http\Controllers\LegalController;
use App\Http\Controllers\MarketingController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// The marketing site on the nexus (path-based under the suite, on the base domain in
// production), and the redirects that stand in for it everywhere else.
// Required by routes/web.php in its place in the route table: see the note there.

// Marketing pages - only shown on the nexus (eventschedule.com)
if (config('app.is_nexus')) {
    if (config('app.is_testing')) {
        Route::get('/', [MarketingController::class, 'index'])->name('marketing.index');
        Route::get('/features', [MarketingController::class, 'features'])->name('marketing.features');
        Route::get('/pricing', [MarketingController::class, 'pricing'])->name('marketing.pricing');
        Route::get('/about', [MarketingController::class, 'about'])->name('marketing.about');
        Route::get('/examples', [MarketingController::class, 'demos'])->name('marketing.demos');
        Route::get('/search', [MarketingController::class, 'search'])->name('marketing.search');
        Route::get('/browse', [MarketingController::class, 'browse'])->name('marketing.browse');
        Route::post('/browse/event/{hash}/toggle-discovery', [MarketingController::class, 'toggleEventDiscovery'])->name('marketing.discovery.toggle')->middleware('auth');
        Route::post('/browse/schedule/{hash}/toggle-discovery', [MarketingController::class, 'toggleScheduleDiscovery'])->name('marketing.discovery.schedule')->middleware('auth');
        // A platform admin's pills for the homepage rail, asked by the page after it loads (the page is
        // the edge's anonymous copy). Named outside marketing.* so it is never marked public.
        Route::get('/browse/discovery-controls', [MarketingController::class, 'discoveryControls'])->name('discovery.controls')->middleware('throttle:60,1');
        Route::post('/browse/federated/{hash}/block', [MarketingController::class, 'toggleFederatedBlock'])->name('marketing.federation.block')->middleware('auth');
        // Beacon target for outbound clicks on a federated listing. The card link
        // itself stays a direct followable link to the origin, so this cannot be a
        // tracking redirect without destroying the backlink federation exists to give.
        //
        // NOT in CacheableMarketingResponse::STATELESS_ROUTES, and that is only safe while the
        // federated card renders on /browse alone. This is a POST inside the web group on the
        // marketing domain, so it starts a real session and sets laravel_session - the cookie
        // the Cloudflare rule bypasses on, which takes that visitor off the edge for the rest
        // of their session. marketing.browse is in EXCLUDED_ROUTES, so its visitors were never
        // being served from the edge anyway and nothing is lost today. The day a federated card
        // appears on any cacheable page - the homepage, a for-* page - this route has to join
        // STATELESS_ROUTES in the SAME commit, or that page's visitors are dropped off the edge
        // by their first click. It is the same failure the beacon below was moved there to fix.
        Route::post('/browse/federated/{hash}/click', [MarketingController::class, 'federatedClick'])->name('marketing.federation.click')->middleware('throttle:120,1,federation_click');
        // Page-view beacon for the onboarding funnel. Anonymous marketing HTML is edge-cached,
        // so a cached page never reaches TrackMarketingVisit; layouts/marketing.blade.php
        // sendBeacon()s the route name here instead. CSRF only is excluded - sendBeacon cannot
        // carry a token, and this moves a counter rather than changing state. See docs/CACHING.md.
        Route::post('/marketing/visit', [MarketingController::class, 'recordVisit'])
            ->name('marketing.visit')
            ->middleware('throttle:120,1,marketing_visit')
            ->withoutMiddleware(ValidateCsrfToken::class);
        // The homepage headline test's beacon (App\Utils\HeroExperiment): a `view` on a visitor's
        // first assignment, a `click` on their first sign-up link click. Same reasoning as above.
        Route::post('/marketing/hero', [MarketingController::class, 'recordHeroEvent'])
            ->name('marketing.hero_event')
            ->middleware('throttle:120,1,marketing_hero')
            ->withoutMiddleware(ValidateCsrfToken::class);
        Route::get('/faq', [MarketingController::class, 'faq'])->name('marketing.faq');
        Route::get('/why-create-account', [MarketingController::class, 'whyCreateAccount'])->name('marketing.why_create_account');
        Route::get('/features/ticketing', [MarketingController::class, 'ticketing'])->name('marketing.ticketing');
        Route::get('/features/gift-cards', [MarketingController::class, 'giftCards'])->name('marketing.gift_cards');
        Route::get('/features/allocated-seating', [MarketingController::class, 'allocatedSeating'])->name('marketing.allocated_seating');
        Route::get('/features/vendor-map', [MarketingController::class, 'vendorMap'])->name('marketing.vendor_map');
        Route::get('/features/participants', [MarketingController::class, 'participants'])->name('marketing.participants');
        Route::get('/features/passes', [MarketingController::class, 'passes'])->name('marketing.passes');
        Route::get('/features/check-in', [MarketingController::class, 'checkIn'])->name('marketing.check_in');
        Route::get('/features/promo-codes', [MarketingController::class, 'promoCodes'])->name('marketing.promo_codes');
        Route::get('/features/waitlist', [MarketingController::class, 'waitlist'])->name('marketing.waitlist');
        Route::get('/features/registration', [MarketingController::class, 'registration'])->name('marketing.registration');
        Route::get('/features/booking-requests', [MarketingController::class, 'bookingRequests'])->name('marketing.booking_requests');
        Route::get('/features/lineup', [MarketingController::class, 'lineup'])->name('marketing.lineup');
        Route::get('/features/installments', [MarketingController::class, 'installments'])->name('marketing.installments');
        Route::get('/features/ai', [MarketingController::class, 'ai'])->name('marketing.ai');
        Route::get('/features/calendar-sync', [MarketingController::class, 'calendarSync'])->name('marketing.calendar_sync');
        Route::get('/google-calendar', [MarketingController::class, 'googleCalendar'])->name('marketing.google_calendar');
        Route::get('/outlook-calendar', [MarketingController::class, 'outlookCalendar'])->name('marketing.outlook_calendar');
        Route::get('/caldav', [MarketingController::class, 'caldav'])->name('marketing.caldav');
        Route::get('/stripe', [MarketingController::class, 'stripe'])->name('marketing.stripe');
        Route::get('/paypal', [MarketingController::class, 'paypal'])->name('marketing.paypal');
        Route::get('/invoiceninja', [MarketingController::class, 'invoiceninja'])->name('marketing.invoiceninja');
        Route::get('/stackapella', [MarketingController::class, 'stackapella'])->name('marketing.stackapella');
        Route::get('/features/analytics', [MarketingController::class, 'analytics'])->name('marketing.analytics');
        Route::get('/features/integrations', [MarketingController::class, 'integrations'])->name('marketing.integrations');
        Route::get('/features/custom-fields', [MarketingController::class, 'customFields'])->name('marketing.custom_fields');
        Route::get('/features/custom-labels', [MarketingController::class, 'customLabels'])->name('marketing.custom_labels');
        Route::get('/features/team-scheduling', [MarketingController::class, 'teamScheduling'])->name('marketing.team_scheduling');
        Route::get('/features/sub-schedules', [MarketingController::class, 'subSchedules'])->name('marketing.sub_schedules');
        Route::get('/features/online-events', [MarketingController::class, 'onlineEvents'])->name('marketing.online_events');
        Route::get('/open-source', [MarketingController::class, 'openSource'])->name('marketing.open_source');
        Route::get('/features/newsletters', [MarketingController::class, 'newsletters'])->name('marketing.newsletters');
        Route::get('/features/recurring-events', [MarketingController::class, 'recurringEvents'])->name('marketing.recurring_events');
        Route::get('/features/embed-calendar', [MarketingController::class, 'embedCalendar'])->name('marketing.embed_calendar');
        Route::get('/features/embed-tickets', [MarketingController::class, 'embedTickets'])->name('marketing.embed_tickets');
        Route::get('/features/fan-videos', [MarketingController::class, 'fanVideos'])->name('marketing.fan_videos');
        Route::get('/features/polls', [MarketingController::class, 'polls'])->name('marketing.polls');
        Route::get('/features/boost', [MarketingController::class, 'boost'])->name('marketing.boost');
        Route::get('/features/private-events', [MarketingController::class, 'privateEvents'])->name('marketing.private_events');
        Route::get('/features/event-graphics', [MarketingController::class, 'eventGraphics'])->name('marketing.event_graphics');
        Route::get('/features/white-label', [MarketingController::class, 'whiteLabel'])->name('marketing.white_label');
        Route::get('/features/custom-css', [MarketingController::class, 'customCss'])->name('marketing.custom_css');
        Route::get('/features/custom-domain', [MarketingController::class, 'customDomain'])->name('marketing.custom_domain');
        Route::get('/features/feedback', [MarketingController::class, 'feedback'])->name('marketing.feedback');
        Route::get('/features/availability', [MarketingController::class, 'availability'])->name('marketing.availability');
        Route::get('/features/appointments', [MarketingController::class, 'appointments'])->name('marketing.appointments');
        Route::get('/features/carpool', [MarketingController::class, 'carpool'])->name('marketing.carpool');
        // Redirects from old feature URLs
        Route::get('/wp/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
        Route::get('/wp/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
        Route::get('/ticketing', fn () => redirect()->route('marketing.ticketing', [], 301));
        Route::get('/ai', fn () => redirect()->route('marketing.ai', [], 301));
        Route::get('/calendar-sync', fn () => redirect()->route('marketing.calendar_sync', [], 301));
        Route::get('/integrations', fn () => redirect()->route('marketing.integrations', [], 301));
        Route::get('/custom-fields', fn () => redirect()->route('marketing.custom_fields', [], 301));
        Route::get('/team-scheduling', fn () => redirect()->route('marketing.team_scheduling', [], 301));
        Route::get('/sub-schedules', fn () => redirect()->route('marketing.sub_schedules', [], 301));
        Route::get('/online-events', fn () => redirect()->route('marketing.online_events', [], 301));
        Route::get('/recurring-events', fn () => redirect()->route('marketing.recurring_events', [], 301));
        Route::get('/embed-calendar', fn () => redirect()->route('marketing.embed_calendar', [], 301));
        Route::get('/embed-tickets', fn () => redirect()->route('marketing.embed_tickets', [], 301));
        Route::get('/for-talent', [MarketingController::class, 'forTalent'])->name('marketing.for_talent');
        Route::get('/for-venues', [MarketingController::class, 'forVenues'])->name('marketing.for_venues');
        Route::get('/for-curators', [MarketingController::class, 'forCurators'])->name('marketing.for_curators');
        Route::get('/for-musicians', [MarketingController::class, 'forMusicians'])->name('marketing.for_musicians');
        Route::get('/for-djs', [MarketingController::class, 'forDJs'])->name('marketing.for_djs');
        Route::get('/for-comedians', [MarketingController::class, 'forComedians'])->name('marketing.for_comedians');
        Route::get('/for-circus-acrobatics', [MarketingController::class, 'forCircusAcrobatics'])->name('marketing.for_circus_acrobatics');
        Route::get('/for-magicians', [MarketingController::class, 'forMagicians'])->name('marketing.for_magicians');
        Route::get('/for-spoken-word', [MarketingController::class, 'forSpokenWord'])->name('marketing.for_spoken_word');
        Route::get('/for-bars', [MarketingController::class, 'forBars'])->name('marketing.for_bars');
        Route::get('/for-nightclubs', [MarketingController::class, 'forNightclubs'])->name('marketing.for_nightclubs');
        Route::get('/for-music-venues', [MarketingController::class, 'forMusicVenues'])->name('marketing.for_music_venues');
        Route::get('/for-theaters', [MarketingController::class, 'forTheaters'])->name('marketing.for_theaters');
        Route::get('/for-dance-groups', [MarketingController::class, 'forDanceGroups'])->name('marketing.for_dance_groups');
        Route::get('/for-theater-performers', [MarketingController::class, 'forTheaterPerformers'])->name('marketing.for_theater_performers');
        Route::get('/for-food-trucks-and-vendors', [MarketingController::class, 'forFoodTrucksAndVendors'])->name('marketing.for_food_trucks_and_vendors');
        Route::get('/for-comedy-clubs', [MarketingController::class, 'forComedyClubs'])->name('marketing.for_comedy_clubs');
        Route::get('/for-restaurants', [MarketingController::class, 'forRestaurants'])->name('marketing.for_restaurants');
        Route::get('/for-breweries-and-wineries', [MarketingController::class, 'forBreweriesAndWineries'])->name('marketing.for_breweries_and_wineries');
        Route::get('/for-art-galleries', [MarketingController::class, 'forArtGalleries'])->name('marketing.for_art_galleries');
        Route::get('/for-community-centers', [MarketingController::class, 'forCommunityCenters'])->name('marketing.for_community_centers');
        Route::get('/for-fitness-and-yoga', [MarketingController::class, 'forFitnessAndYoga'])->name('marketing.for_fitness_and_yoga');
        Route::get('/for-workshop-instructors', [MarketingController::class, 'forWorkshopInstructors'])->name('marketing.for_workshop_instructors');
        Route::get('/for-visual-artists', [MarketingController::class, 'forVisualArtists'])->name('marketing.for_visual_artists');
        Route::get('/for-farmers-markets', [MarketingController::class, 'forFarmersMarkets'])->name('marketing.for_farmers_markets');
        Route::get('/for-craft-fairs', [MarketingController::class, 'forCraftFairs'])->name('marketing.for_craft_fairs');
        Route::get('/for-flea-markets', [MarketingController::class, 'forFleaMarkets'])->name('marketing.for_flea_markets');
        Route::get('/for-conferences-and-expos', [MarketingController::class, 'forConferencesAndExpos'])->name('marketing.for_conferences_and_expos');
        Route::get('/for-hotels-and-resorts', [MarketingController::class, 'forHotelsAndResorts'])->name('marketing.for_hotels_and_resorts');
        Route::get('/for-libraries', [MarketingController::class, 'forLibraries'])->name('marketing.for_libraries');
        Route::get('/for-churches', [MarketingController::class, 'forChurches'])->name('marketing.for_churches');
        Route::get('/for-schools', [MarketingController::class, 'forSchools'])->name('marketing.for_schools');
        Route::get('/for-nonprofits', [MarketingController::class, 'forNonprofits'])->name('marketing.for_nonprofits');
        Route::get('/for-festivals', [MarketingController::class, 'forFestivals'])->name('marketing.for_festivals');
        Route::get('/for-sports-leagues', [MarketingController::class, 'forSportsLeagues'])->name('marketing.for_sports_leagues');
        Route::get('/for-museums', [MarketingController::class, 'forMuseums'])->name('marketing.for_museums');
        Route::get('/for-meetup-groups', [MarketingController::class, 'forMeetupGroups'])->name('marketing.for_meetup_groups');
        Route::get('/community-event-calendar', [MarketingController::class, 'communityEventCalendar'])->name('marketing.community_event_calendar');
        Route::get('/wordpress-event-calendar', [MarketingController::class, 'wordpressEventCalendar'])->name('marketing.wordpress_event_calendar');
        Route::get('/event-landing-page', [MarketingController::class, 'eventLandingPage'])->name('marketing.event_landing_page');
        Route::get('/for-webinars', [MarketingController::class, 'forWebinars'])->name('marketing.for_webinars');
        Route::get('/for-live-concerts', [MarketingController::class, 'forLiveConcerts'])->name('marketing.for_live_concerts');
        Route::get('/for-online-classes', [MarketingController::class, 'forOnlineClasses'])->name('marketing.for_online_classes');
        Route::get('/for-virtual-conferences', [MarketingController::class, 'forVirtualConferences'])->name('marketing.for_virtual_conferences');
        Route::get('/for-live-qa-sessions', [MarketingController::class, 'forLiveQaSessions'])->name('marketing.for_live_qa_sessions');
        Route::get('/for-watch-parties', [MarketingController::class, 'forWatchParties'])->name('marketing.for_watch_parties');
        Route::get('/for-ai-agents', [MarketingController::class, 'forAiAgents'])->name('marketing.for_ai_agents');
        Route::get('/use-cases', [MarketingController::class, 'useCases'])->name('marketing.use_cases');
        Route::get('/compare', [MarketingController::class, 'compare'])->name('marketing.compare');
        Route::get('/ticket-fee-calculator', [MarketingController::class, 'ticketFeeCalculator'])->name('marketing.ticket_fee_calculator');
        Route::get('/eventbrite-alternative', [MarketingController::class, 'compareEventbrite'])->name('marketing.compare_eventbrite');
        Route::get('/switch-from-eventbrite', [MarketingController::class, 'switchFromEventbrite'])->name('marketing.switch_from_eventbrite');
        Route::get('/luma-alternative', [MarketingController::class, 'compareLuma'])->name('marketing.compare_luma');
        Route::get('/ticket-tailor-alternative', [MarketingController::class, 'compareTicketTailor'])->name('marketing.compare_ticket_tailor');
        Route::get('/google-calendar-alternative', [MarketingController::class, 'compareGoogleCalendar'])->name('marketing.compare_google_calendar');
        Route::get('/meetup-alternative', [MarketingController::class, 'compareMeetup'])->name('marketing.compare_meetup');
        Route::get('/dice-alternative', [MarketingController::class, 'compareDice'])->name('marketing.compare_dice');
        Route::get('/brown-paper-tickets-alternative', [MarketingController::class, 'compareBrownPaperTickets'])->name('marketing.compare_brown_paper_tickets');
        Route::get('/splash-alternative', [MarketingController::class, 'compareSplash'])->name('marketing.compare_splash');
        Route::get('/sched-alternative', [MarketingController::class, 'compareSched'])->name('marketing.compare_sched');
        Route::get('/whova-alternative', [MarketingController::class, 'compareWhova'])->name('marketing.compare_whova');
        Route::get('/accelevents-alternative', [MarketingController::class, 'compareAccelevents'])->name('marketing.compare_accelevents');
        Route::get('/tito-alternative', [MarketingController::class, 'compareTito'])->name('marketing.compare_tito');
        Route::get('/addevent-alternative', [MarketingController::class, 'compareAddEvent'])->name('marketing.compare_addevent');
        Route::get('/pretix-alternative', [MarketingController::class, 'comparePretix'])->name('marketing.compare_pretix');
        Route::get('/humanitix-alternative', [MarketingController::class, 'compareHumanitix'])->name('marketing.compare_humanitix');
        Route::get('/eventzilla-alternative', [MarketingController::class, 'compareEventzilla'])->name('marketing.compare_eventzilla');
        Route::get('/timely-alternative', [MarketingController::class, 'compareTimely'])->name('marketing.compare_timely');
        Route::get('/the-events-calendar-alternative', [MarketingController::class, 'compareTheEventsCalendar'])->name('marketing.compare_the_events_calendar');
        Route::get('/bandsintown-alternative', [MarketingController::class, 'compareBandsintown'])->name('marketing.compare_bandsintown');
        Route::get('/posh-alternative', [MarketingController::class, 'comparePosh'])->name('marketing.compare_posh');
        Route::get('/partiful-alternative', [MarketingController::class, 'comparePartiful'])->name('marketing.compare_partiful');
        Route::get('/facebook-events-alternative', [MarketingController::class, 'compareFacebookEvents'])->name('marketing.compare_facebook_events');
        Route::get('/zeffy-alternative', [MarketingController::class, 'compareZeffy'])->name('marketing.compare_zeffy');
        Route::get('/tockify-alternative', [MarketingController::class, 'compareTockify'])->name('marketing.compare_tockify');
        Route::get('/hi-events-alternative', [MarketingController::class, 'compareHiEvents'])->name('marketing.compare_hi_events');
        Route::get('/mobilizon-alternative', [MarketingController::class, 'compareMobilizon'])->name('marketing.compare_mobilizon');
        Route::get('/ticketleap-alternative', [MarketingController::class, 'compareTicketLeap'])->name('marketing.compare_ticketleap');
        Route::get('/songkick-alternative', [MarketingController::class, 'compareSongkick'])->name('marketing.compare_songkick');
        Route::get('/allevents-alternative', [MarketingController::class, 'compareAllEvents'])->name('marketing.compare_allevents');
        Route::get('/universe-alternative', [MarketingController::class, 'compareUniverse'])->name('marketing.compare_universe');
        Route::get('/replace', [MarketingController::class, 'replace'])->name('marketing.replace');
        Route::get('/google-forms-replacement', [MarketingController::class, 'replaceGoogleForms'])->name('marketing.replace_google_forms');
        Route::get('/mailchimp-replacement', [MarketingController::class, 'replaceMailchimp'])->name('marketing.replace_mailchimp');
        Route::get('/canva-replacement', [MarketingController::class, 'replaceCanva'])->name('marketing.replace_canva');
        Route::get('/linktree-replacement', [MarketingController::class, 'replaceLinktree'])->name('marketing.replace_linktree');
        Route::get('/google-sheets-replacement', [MarketingController::class, 'replaceGoogleSheets'])->name('marketing.replace_google_sheets');
        Route::get('/calendly-replacement', [MarketingController::class, 'replaceCalendly'])->name('marketing.replace_calendly');
        Route::get('/surveymonkey-replacement', [MarketingController::class, 'replaceSurveymonkey'])->name('marketing.replace_surveymonkey');
        Route::get('/doodle-replacement', [MarketingController::class, 'replaceDoodle'])->name('marketing.replace_doodle');
        Route::get('/qr-code-generator-replacement', [MarketingController::class, 'replaceQrCodeGenerators'])->name('marketing.replace_qr_code_generators');
        Route::get('/squarespace-replacement', [MarketingController::class, 'replaceSquarespace'])->name('marketing.replace_squarespace');
        Route::get('/notion-replacement', [MarketingController::class, 'replaceNotion'])->name('marketing.replace_notion');
        Route::get('/trello-replacement', [MarketingController::class, 'replaceTrello'])->name('marketing.replace_trello');
        Route::get('/convertkit-replacement', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
        Route::get('/excel-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/wix-replacement', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
        Route::get('/asana-replacement', fn () => redirect()->route('marketing.replace_trello', [], 301));
        Route::get('/airtable-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/wordpress-replacement', fn () => redirect()->route('marketing.compare_the_events_calendar', [], 301));
        Route::get('/google-forms-alternative', fn () => redirect()->route('marketing.replace_google_forms', [], 301));
        Route::get('/mailchimp-alternative', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
        Route::get('/canva-alternative', fn () => redirect()->route('marketing.replace_canva', [], 301));
        Route::get('/linktree-alternative', fn () => redirect()->route('marketing.replace_linktree', [], 301));
        Route::get('/google-sheets-alternative', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/calendly-alternative', fn () => redirect()->route('marketing.replace_calendly', [], 301));
        Route::get('/surveymonkey-alternative', fn () => redirect()->route('marketing.replace_surveymonkey', [], 301));
        Route::get('/doodle-alternative', fn () => redirect()->route('marketing.replace_doodle', [], 301));
        Route::get('/qr-code-generator-alternative', fn () => redirect()->route('marketing.replace_qr_code_generators', [], 301));
        Route::get('/squarespace-alternative', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
        Route::get('/notion-alternative', fn () => redirect()->route('marketing.replace_notion', [], 301));
        Route::get('/trello-alternative', fn () => redirect()->route('marketing.replace_trello', [], 301));
        Route::get('/contact', [MarketingController::class, 'contact'])->name('marketing.contact');
        // The legal documents go through LegalController because an operator can replace
        // any of them from /admin/legal; it falls back to the bundled marketing page.
        Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('marketing.privacy');
        Route::get('/accessibility', [MarketingController::class, 'accessibility'])->name('marketing.accessibility');
        Route::get('/terms-of-service', [LegalController::class, 'show'])->defaults('type', 'terms')->name('marketing.terms');
        Route::get('/cookie-policy', [LegalController::class, 'show'])->defaults('type', 'cookies')->name('marketing.cookie_policy');
        Route::get('/self-hosting-terms-of-service', [MarketingController::class, 'selfHostingTerms'])->name('marketing.self_hosting_terms');
        Route::get('/selfhost', [MarketingController::class, 'selfHost'])->name('marketing.selfhost');
        Route::get('/self-host-event-schedule', fn () => redirect()->route('marketing.selfhost', [], 301));
        Route::get('/self-host-event-schedule/', fn () => redirect()->route('marketing.selfhost', [], 301));
        Route::get('/saas', [MarketingController::class, 'saas'])->name('marketing.saas');
        Route::get('/docs', [MarketingController::class, 'docsIndex'])->name('marketing.docs');
        // Fetched lazily by the docs search on first focus. Kept under /docs/ so the
        // {subdomain} negative lookaheads already exclude it.
        Route::get('/docs/search-index.json', [MarketingController::class, 'docsSearchIndex'])->name('marketing.docs.search_index');
        // User Guide (at root level)
        Route::get('/docs/getting-started', [MarketingController::class, 'docsGettingStarted'])->name('marketing.docs.getting_started');
        Route::get('/docs/creating-schedules', [MarketingController::class, 'docsCreatingSchedules'])->name('marketing.docs.creating_schedules');
        Route::redirect('/docs/schedule-basics', '/docs/creating-schedules', 301)->name('marketing.docs.schedule_basics');
        Route::get('/docs/schedule-styling', [MarketingController::class, 'docsScheduleStyling'])->name('marketing.docs.schedule_styling');
        Route::get('/docs/managing-schedules', [MarketingController::class, 'docsManagingSchedules'])->name('marketing.docs.managing_schedules');
        Route::get('/docs/creating-events', [MarketingController::class, 'docsCreatingEvents'])->name('marketing.docs.creating_events');
        Route::get('/docs/sharing', [MarketingController::class, 'docsSharing'])->name('marketing.docs.sharing');
        Route::get('/docs/tickets', [MarketingController::class, 'docsTickets'])->name('marketing.docs.tickets');
        Route::get('/docs/subscriptions', [MarketingController::class, 'docsSubscriptions'])->name('marketing.docs.subscriptions');
        Route::get('/docs/gift-cards', [MarketingController::class, 'docsGiftCards'])->name('marketing.docs.gift_cards');
        Route::get('/docs/allocated-seating', [MarketingController::class, 'docsAllocatedSeating'])->name('marketing.docs.allocated_seating');
        Route::get('/docs/vendor-maps', [MarketingController::class, 'docsVendorMaps'])->name('marketing.docs.vendor_maps');
        Route::get('/docs/appointments', [MarketingController::class, 'docsAppointments'])->name('marketing.docs.appointments');
        Route::get('/docs/event-graphics', [MarketingController::class, 'docsEventGraphics'])->name('marketing.docs.event_graphics');
        Route::get('/docs/newsletters', [MarketingController::class, 'docsNewsletters'])->name('marketing.docs.newsletters');
        Route::get('/docs/analytics', [MarketingController::class, 'docsAnalytics'])->name('marketing.docs.analytics');
        Route::get('/docs/account-settings', [MarketingController::class, 'docsAccountSettings'])->name('marketing.docs.account_settings');
        Route::redirect('/docs/availability', '/docs/managing-schedules#availability', 301)->name('marketing.docs.availability');
        Route::get('/docs/boost', [MarketingController::class, 'docsBoost'])->name('marketing.docs.boost');
        Route::get('/docs/ai-import', [MarketingController::class, 'docsAiImport'])->name('marketing.docs.ai_import');
        Route::get('/docs/scan-agenda', [MarketingController::class, 'docsScanAgenda'])->name('marketing.docs.scan_agenda');
        Route::get('/docs/referral-program', [MarketingController::class, 'docsReferralProgram'])->name('marketing.docs.referral_program');
        Route::get('/docs/fan-content', fn () => redirect('/docs/creating-events#fan-content', 301))->name('marketing.docs.fan_content');
        Route::get('/docs/polls', fn () => redirect('/docs/creating-events#polls', 301))->name('marketing.docs.polls');
        // Selfhost section
        Route::get('/docs/selfhost', [MarketingController::class, 'docsSelfhostIndex'])->name('marketing.docs.selfhost');
        Route::get('/docs/selfhost/installation', [MarketingController::class, 'docsSelfhostInstallation'])->name('marketing.docs.selfhost.installation');
        Route::get('/docs/selfhost/docker', [MarketingController::class, 'docsSelfhostDocker'])->name('marketing.docs.selfhost.docker');
        Route::get('/docs/selfhost/stripe', [MarketingController::class, 'docsSelfhostStripe'])->name('marketing.docs.selfhost.stripe');
        Route::get('/docs/selfhost/google-calendar', [MarketingController::class, 'docsSelfhostGoogleCalendar'])->name('marketing.docs.selfhost.google_calendar');
        Route::get('/docs/selfhost/google-wallet', [MarketingController::class, 'docsSelfhostGoogleWallet'])->name('marketing.docs.selfhost.google_wallet');
        Route::get('/docs/selfhost/apple-wallet', [MarketingController::class, 'docsSelfhostAppleWallet'])->name('marketing.docs.selfhost.apple_wallet');
        Route::get('/docs/selfhost/microsoft-calendar', [MarketingController::class, 'docsSelfhostMicrosoftCalendar'])->name('marketing.docs.selfhost.microsoft_calendar');
        Route::get('/docs/selfhost/boost', [MarketingController::class, 'docsSelfhostBoost'])->name('marketing.docs.selfhost.boost');
        Route::get('/docs/selfhost/admin', [MarketingController::class, 'docsSelfhostAdmin'])->name('marketing.docs.selfhost.admin');
        Route::get('/docs/selfhost/email', [MarketingController::class, 'docsSelfhostEmail'])->name('marketing.docs.selfhost.email');
        Route::get('/docs/selfhost/ai', [MarketingController::class, 'docsSelfhostAi'])->name('marketing.docs.selfhost.ai');
        Route::get('/docs/selfhost/accessibility', [MarketingController::class, 'docsSelfhostAccessibility'])->name('marketing.docs.selfhost.accessibility');
        // SaaS section
        Route::get('/docs/saas', [MarketingController::class, 'docsSaasSetup'])->name('marketing.docs.saas.setup');
        Route::get('/docs/saas/custom-domains', [MarketingController::class, 'docsSaasCustomDomains'])->name('marketing.docs.saas.custom_domains');
        Route::get('/docs/saas/twilio', [MarketingController::class, 'docsSaasTwilio'])->name('marketing.docs.saas.twilio');
        Route::get('/docs/saas/facebook-login', [MarketingController::class, 'docsSaasFacebookLogin'])->name('marketing.docs.saas.facebook_login');
        Route::get('/docs/saas/federation', [MarketingController::class, 'docsSaasFederation'])->name('marketing.docs.saas.federation');
        Route::get('/docs/saas/monetization', [MarketingController::class, 'docsSaasMonetization'])->name('marketing.docs.saas.monetization');
        Route::get('/docs/selfhost/federation', [MarketingController::class, 'docsSelfhostFederation'])->name('marketing.docs.selfhost.federation');
        // Developer section
        Route::get('/docs/developer/api', [MarketingController::class, 'docsDeveloperApi'])->name('marketing.docs.developer.api');
        Route::get('/docs/developer/webhooks', [MarketingController::class, 'docsDeveloperWebhooks'])->name('marketing.docs.developer.webhooks');
        // Redirects from old URLs to new URLs
        Route::get('/docs/installation', fn () => redirect()->route('marketing.docs.selfhost.installation', [], 301));
        Route::get('/docs/saas/setup', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
        Route::get('/docs/selfhost/saas', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
        Route::get('/docs/stripe', fn () => redirect()->route('marketing.docs.selfhost.stripe', [], 301));
        Route::get('/docs/google-calendar', fn () => redirect()->route('marketing.docs.selfhost.google_calendar', [], 301));
        Route::get('/docs/api', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
        Route::get('/docs/developer', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
    } else {
        // Nexus mode: show marketing pages at root URLs on the base domain
        // (_base_domain() resolves to eventschedule.com on the real instance, and to the
        // operator's own domain on a white-label nexus install).
        Route::domain(_base_domain())->group(function () {
            Route::get('/', [MarketingController::class, 'index'])->name('marketing.index');
            Route::get('/features', [MarketingController::class, 'features'])->name('marketing.features');
            Route::get('/pricing', [MarketingController::class, 'pricing'])->name('marketing.pricing');
            Route::get('/about', [MarketingController::class, 'about'])->name('marketing.about');
            Route::get('/examples', [MarketingController::class, 'demos'])->name('marketing.demos');
            Route::get('/search', [MarketingController::class, 'search'])->name('marketing.search');
            Route::get('/browse', [MarketingController::class, 'browse'])->name('marketing.browse');
            Route::post('/browse/event/{hash}/toggle-discovery', [MarketingController::class, 'toggleEventDiscovery'])->name('marketing.discovery.toggle')->middleware('auth');
            Route::post('/browse/schedule/{hash}/toggle-discovery', [MarketingController::class, 'toggleScheduleDiscovery'])->name('marketing.discovery.schedule')->middleware('auth');
            // A platform admin's pills for the homepage rail, asked by the page after it loads (the page is
            // the edge's anonymous copy). Named outside marketing.* so it is never marked public.
            Route::get('/browse/discovery-controls', [MarketingController::class, 'discoveryControls'])->name('discovery.controls')->middleware('throttle:60,1');
            Route::post('/browse/federated/{hash}/block', [MarketingController::class, 'toggleFederatedBlock'])->name('marketing.federation.block')->middleware('auth');
            // Beacon target for outbound clicks on a federated listing. The card link
            // itself stays a direct followable link to the origin, so this cannot be a
            // tracking redirect without destroying the backlink federation exists to give.
            //
            // NOT in CacheableMarketingResponse::STATELESS_ROUTES, and that is only safe while the
            // federated card renders on /browse alone. This is a POST inside the web group on the
            // marketing domain, so it starts a real session and sets laravel_session - the cookie
            // the Cloudflare rule bypasses on, which takes that visitor off the edge for the rest
            // of their session. marketing.browse is in EXCLUDED_ROUTES, so its visitors were never
            // being served from the edge anyway and nothing is lost today. The day a federated card
            // appears on any cacheable page - the homepage, a for-* page - this route has to join
            // STATELESS_ROUTES in the SAME commit, or that page's visitors are dropped off the edge
            // by their first click. It is the same failure the beacon below was moved there to fix.
            Route::post('/browse/federated/{hash}/click', [MarketingController::class, 'federatedClick'])->name('marketing.federation.click')->middleware('throttle:120,1,federation_click');
            // Page-view beacon for the onboarding funnel. Anonymous marketing HTML is edge-cached,
            // so a cached page never reaches TrackMarketingVisit; layouts/marketing.blade.php
            // sendBeacon()s the route name here instead. CSRF only is excluded - sendBeacon cannot
            // carry a token, and this moves a counter rather than changing state. See docs/CACHING.md.
            Route::post('/marketing/visit', [MarketingController::class, 'recordVisit'])
                ->name('marketing.visit')
                ->middleware('throttle:120,1,marketing_visit')
                ->withoutMiddleware(ValidateCsrfToken::class);
            // The homepage headline test's beacon (App\Utils\HeroExperiment): a `view` on a visitor's
            // first assignment, a `click` on their first sign-up link click. Same reasoning as above.
            Route::post('/marketing/hero', [MarketingController::class, 'recordHeroEvent'])
                ->name('marketing.hero_event')
                ->middleware('throttle:120,1,marketing_hero')
                ->withoutMiddleware(ValidateCsrfToken::class);
            Route::get('/faq', [MarketingController::class, 'faq'])->name('marketing.faq');
            Route::get('/why-create-account', [MarketingController::class, 'whyCreateAccount'])->name('marketing.why_create_account');
            Route::get('/features/ticketing', [MarketingController::class, 'ticketing'])->name('marketing.ticketing');
            Route::get('/features/gift-cards', [MarketingController::class, 'giftCards'])->name('marketing.gift_cards');
            Route::get('/features/allocated-seating', [MarketingController::class, 'allocatedSeating'])->name('marketing.allocated_seating');
            Route::get('/features/vendor-map', [MarketingController::class, 'vendorMap'])->name('marketing.vendor_map');
            Route::get('/features/participants', [MarketingController::class, 'participants'])->name('marketing.participants');
            Route::get('/features/passes', [MarketingController::class, 'passes'])->name('marketing.passes');
            Route::get('/features/check-in', [MarketingController::class, 'checkIn'])->name('marketing.check_in');
            Route::get('/features/promo-codes', [MarketingController::class, 'promoCodes'])->name('marketing.promo_codes');
            Route::get('/features/waitlist', [MarketingController::class, 'waitlist'])->name('marketing.waitlist');
            Route::get('/features/registration', [MarketingController::class, 'registration'])->name('marketing.registration');
            Route::get('/features/booking-requests', [MarketingController::class, 'bookingRequests'])->name('marketing.booking_requests');
            Route::get('/features/lineup', [MarketingController::class, 'lineup'])->name('marketing.lineup');
            Route::get('/features/installments', [MarketingController::class, 'installments'])->name('marketing.installments');
            Route::get('/features/ai', [MarketingController::class, 'ai'])->name('marketing.ai');
            Route::get('/features/calendar-sync', [MarketingController::class, 'calendarSync'])->name('marketing.calendar_sync');
            Route::get('/google-calendar', [MarketingController::class, 'googleCalendar'])->name('marketing.google_calendar');
            Route::get('/outlook-calendar', [MarketingController::class, 'outlookCalendar'])->name('marketing.outlook_calendar');
            Route::get('/caldav', [MarketingController::class, 'caldav'])->name('marketing.caldav');
            Route::get('/stripe', [MarketingController::class, 'stripe'])->name('marketing.stripe');
            Route::get('/paypal', [MarketingController::class, 'paypal'])->name('marketing.paypal');
            Route::get('/invoiceninja', [MarketingController::class, 'invoiceninja'])->name('marketing.invoiceninja');
            Route::get('/stackapella', [MarketingController::class, 'stackapella'])->name('marketing.stackapella');
            Route::get('/features/analytics', [MarketingController::class, 'analytics'])->name('marketing.analytics');
            Route::get('/features/integrations', [MarketingController::class, 'integrations'])->name('marketing.integrations');
            Route::get('/features/custom-fields', [MarketingController::class, 'customFields'])->name('marketing.custom_fields');
            Route::get('/features/custom-labels', [MarketingController::class, 'customLabels'])->name('marketing.custom_labels');
            Route::get('/features/team-scheduling', [MarketingController::class, 'teamScheduling'])->name('marketing.team_scheduling');
            Route::get('/features/sub-schedules', [MarketingController::class, 'subSchedules'])->name('marketing.sub_schedules');
            Route::get('/features/online-events', [MarketingController::class, 'onlineEvents'])->name('marketing.online_events');
            Route::get('/open-source', [MarketingController::class, 'openSource'])->name('marketing.open_source');
            Route::get('/features/newsletters', [MarketingController::class, 'newsletters'])->name('marketing.newsletters');
            Route::get('/features/recurring-events', [MarketingController::class, 'recurringEvents'])->name('marketing.recurring_events');
            Route::get('/features/embed-calendar', [MarketingController::class, 'embedCalendar'])->name('marketing.embed_calendar');
            Route::get('/features/embed-tickets', [MarketingController::class, 'embedTickets'])->name('marketing.embed_tickets');
            Route::get('/features/fan-videos', [MarketingController::class, 'fanVideos'])->name('marketing.fan_videos');
            Route::get('/features/polls', [MarketingController::class, 'polls'])->name('marketing.polls');
            Route::get('/features/boost', [MarketingController::class, 'boost'])->name('marketing.boost');
            Route::get('/features/private-events', [MarketingController::class, 'privateEvents'])->name('marketing.private_events');
            Route::get('/features/event-graphics', [MarketingController::class, 'eventGraphics'])->name('marketing.event_graphics');
            Route::get('/features/white-label', [MarketingController::class, 'whiteLabel'])->name('marketing.white_label');
            Route::get('/features/custom-css', [MarketingController::class, 'customCss'])->name('marketing.custom_css');
            Route::get('/features/custom-domain', [MarketingController::class, 'customDomain'])->name('marketing.custom_domain');
            Route::get('/features/feedback', [MarketingController::class, 'feedback'])->name('marketing.feedback');
            Route::get('/features/availability', [MarketingController::class, 'availability'])->name('marketing.availability');
            Route::get('/features/appointments', [MarketingController::class, 'appointments'])->name('marketing.appointments');
            Route::get('/features/carpool', [MarketingController::class, 'carpool'])->name('marketing.carpool');
            // Redirects from old feature URLs
            Route::get('/ticketing', fn () => redirect()->route('marketing.ticketing', [], 301));
            Route::get('/ai', fn () => redirect()->route('marketing.ai', [], 301));
            Route::get('/calendar-sync', fn () => redirect()->route('marketing.calendar_sync', [], 301));
            Route::get('/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
            Route::get('/integrations', fn () => redirect()->route('marketing.integrations', [], 301));
            Route::get('/custom-fields', fn () => redirect()->route('marketing.custom_fields', [], 301));
            Route::get('/team-scheduling', fn () => redirect()->route('marketing.team_scheduling', [], 301));
            Route::get('/sub-schedules', fn () => redirect()->route('marketing.sub_schedules', [], 301));
            Route::get('/online-events', fn () => redirect()->route('marketing.online_events', [], 301));
            Route::get('/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
            Route::get('/recurring-events', fn () => redirect()->route('marketing.recurring_events', [], 301));
            Route::get('/embed-calendar', fn () => redirect()->route('marketing.embed_calendar', [], 301));
            Route::get('/embed-tickets', fn () => redirect()->route('marketing.embed_tickets', [], 301));
            Route::get('/wp/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
            Route::get('/wp/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
            Route::get('/for-talent', [MarketingController::class, 'forTalent'])->name('marketing.for_talent');
            Route::get('/for-venues', [MarketingController::class, 'forVenues'])->name('marketing.for_venues');
            Route::get('/for-curators', [MarketingController::class, 'forCurators'])->name('marketing.for_curators');
            Route::get('/for-musicians', [MarketingController::class, 'forMusicians'])->name('marketing.for_musicians');
            Route::get('/for-djs', [MarketingController::class, 'forDJs'])->name('marketing.for_djs');
            Route::get('/for-comedians', [MarketingController::class, 'forComedians'])->name('marketing.for_comedians');
            Route::get('/for-circus-acrobatics', [MarketingController::class, 'forCircusAcrobatics'])->name('marketing.for_circus_acrobatics');
            Route::get('/for-magicians', [MarketingController::class, 'forMagicians'])->name('marketing.for_magicians');
            Route::get('/for-spoken-word', [MarketingController::class, 'forSpokenWord'])->name('marketing.for_spoken_word');
            Route::get('/for-bars', [MarketingController::class, 'forBars'])->name('marketing.for_bars');
            Route::get('/for-nightclubs', [MarketingController::class, 'forNightclubs'])->name('marketing.for_nightclubs');
            Route::get('/for-music-venues', [MarketingController::class, 'forMusicVenues'])->name('marketing.for_music_venues');
            Route::get('/for-theaters', [MarketingController::class, 'forTheaters'])->name('marketing.for_theaters');
            Route::get('/for-dance-groups', [MarketingController::class, 'forDanceGroups'])->name('marketing.for_dance_groups');
            Route::get('/for-theater-performers', [MarketingController::class, 'forTheaterPerformers'])->name('marketing.for_theater_performers');
            Route::get('/for-food-trucks-and-vendors', [MarketingController::class, 'forFoodTrucksAndVendors'])->name('marketing.for_food_trucks_and_vendors');
            Route::get('/for-comedy-clubs', [MarketingController::class, 'forComedyClubs'])->name('marketing.for_comedy_clubs');
            Route::get('/for-restaurants', [MarketingController::class, 'forRestaurants'])->name('marketing.for_restaurants');
            Route::get('/for-breweries-and-wineries', [MarketingController::class, 'forBreweriesAndWineries'])->name('marketing.for_breweries_and_wineries');
            Route::get('/for-art-galleries', [MarketingController::class, 'forArtGalleries'])->name('marketing.for_art_galleries');
            Route::get('/for-community-centers', [MarketingController::class, 'forCommunityCenters'])->name('marketing.for_community_centers');
            Route::get('/for-fitness-and-yoga', [MarketingController::class, 'forFitnessAndYoga'])->name('marketing.for_fitness_and_yoga');
            Route::get('/for-workshop-instructors', [MarketingController::class, 'forWorkshopInstructors'])->name('marketing.for_workshop_instructors');
            Route::get('/for-visual-artists', [MarketingController::class, 'forVisualArtists'])->name('marketing.for_visual_artists');
            Route::get('/for-farmers-markets', [MarketingController::class, 'forFarmersMarkets'])->name('marketing.for_farmers_markets');
            Route::get('/for-craft-fairs', [MarketingController::class, 'forCraftFairs'])->name('marketing.for_craft_fairs');
            Route::get('/for-flea-markets', [MarketingController::class, 'forFleaMarkets'])->name('marketing.for_flea_markets');
            Route::get('/for-conferences-and-expos', [MarketingController::class, 'forConferencesAndExpos'])->name('marketing.for_conferences_and_expos');
            Route::get('/for-hotels-and-resorts', [MarketingController::class, 'forHotelsAndResorts'])->name('marketing.for_hotels_and_resorts');
            Route::get('/for-libraries', [MarketingController::class, 'forLibraries'])->name('marketing.for_libraries');
            Route::get('/for-churches', [MarketingController::class, 'forChurches'])->name('marketing.for_churches');
            Route::get('/for-schools', [MarketingController::class, 'forSchools'])->name('marketing.for_schools');
            Route::get('/for-nonprofits', [MarketingController::class, 'forNonprofits'])->name('marketing.for_nonprofits');
            Route::get('/for-festivals', [MarketingController::class, 'forFestivals'])->name('marketing.for_festivals');
            Route::get('/for-sports-leagues', [MarketingController::class, 'forSportsLeagues'])->name('marketing.for_sports_leagues');
            Route::get('/for-museums', [MarketingController::class, 'forMuseums'])->name('marketing.for_museums');
            Route::get('/for-meetup-groups', [MarketingController::class, 'forMeetupGroups'])->name('marketing.for_meetup_groups');
            Route::get('/community-event-calendar', [MarketingController::class, 'communityEventCalendar'])->name('marketing.community_event_calendar');
            Route::get('/wordpress-event-calendar', [MarketingController::class, 'wordpressEventCalendar'])->name('marketing.wordpress_event_calendar');
            Route::get('/event-landing-page', [MarketingController::class, 'eventLandingPage'])->name('marketing.event_landing_page');
            Route::get('/for-webinars', [MarketingController::class, 'forWebinars'])->name('marketing.for_webinars');
            Route::get('/for-live-concerts', [MarketingController::class, 'forLiveConcerts'])->name('marketing.for_live_concerts');
            Route::get('/for-online-classes', [MarketingController::class, 'forOnlineClasses'])->name('marketing.for_online_classes');
            Route::get('/for-virtual-conferences', [MarketingController::class, 'forVirtualConferences'])->name('marketing.for_virtual_conferences');
            Route::get('/for-live-qa-sessions', [MarketingController::class, 'forLiveQaSessions'])->name('marketing.for_live_qa_sessions');
            Route::get('/for-watch-parties', [MarketingController::class, 'forWatchParties'])->name('marketing.for_watch_parties');
            Route::get('/for-ai-agents', [MarketingController::class, 'forAiAgents'])->name('marketing.for_ai_agents');
            Route::get('/use-cases', [MarketingController::class, 'useCases'])->name('marketing.use_cases');
            Route::get('/compare', [MarketingController::class, 'compare'])->name('marketing.compare');
            Route::get('/ticket-fee-calculator', [MarketingController::class, 'ticketFeeCalculator'])->name('marketing.ticket_fee_calculator');
            Route::get('/eventbrite-alternative', [MarketingController::class, 'compareEventbrite'])->name('marketing.compare_eventbrite');
            Route::get('/switch-from-eventbrite', [MarketingController::class, 'switchFromEventbrite'])->name('marketing.switch_from_eventbrite');
            Route::get('/luma-alternative', [MarketingController::class, 'compareLuma'])->name('marketing.compare_luma');
            Route::get('/ticket-tailor-alternative', [MarketingController::class, 'compareTicketTailor'])->name('marketing.compare_ticket_tailor');
            Route::get('/google-calendar-alternative', [MarketingController::class, 'compareGoogleCalendar'])->name('marketing.compare_google_calendar');
            Route::get('/meetup-alternative', [MarketingController::class, 'compareMeetup'])->name('marketing.compare_meetup');
            Route::get('/dice-alternative', [MarketingController::class, 'compareDice'])->name('marketing.compare_dice');
            Route::get('/brown-paper-tickets-alternative', [MarketingController::class, 'compareBrownPaperTickets'])->name('marketing.compare_brown_paper_tickets');
            Route::get('/splash-alternative', [MarketingController::class, 'compareSplash'])->name('marketing.compare_splash');
            Route::get('/sched-alternative', [MarketingController::class, 'compareSched'])->name('marketing.compare_sched');
            Route::get('/whova-alternative', [MarketingController::class, 'compareWhova'])->name('marketing.compare_whova');
            Route::get('/accelevents-alternative', [MarketingController::class, 'compareAccelevents'])->name('marketing.compare_accelevents');
            Route::get('/tito-alternative', [MarketingController::class, 'compareTito'])->name('marketing.compare_tito');
            Route::get('/addevent-alternative', [MarketingController::class, 'compareAddEvent'])->name('marketing.compare_addevent');
            Route::get('/pretix-alternative', [MarketingController::class, 'comparePretix'])->name('marketing.compare_pretix');
            Route::get('/humanitix-alternative', [MarketingController::class, 'compareHumanitix'])->name('marketing.compare_humanitix');
            Route::get('/eventzilla-alternative', [MarketingController::class, 'compareEventzilla'])->name('marketing.compare_eventzilla');
            Route::get('/timely-alternative', [MarketingController::class, 'compareTimely'])->name('marketing.compare_timely');
            Route::get('/the-events-calendar-alternative', [MarketingController::class, 'compareTheEventsCalendar'])->name('marketing.compare_the_events_calendar');
            Route::get('/bandsintown-alternative', [MarketingController::class, 'compareBandsintown'])->name('marketing.compare_bandsintown');
            Route::get('/posh-alternative', [MarketingController::class, 'comparePosh'])->name('marketing.compare_posh');
            Route::get('/partiful-alternative', [MarketingController::class, 'comparePartiful'])->name('marketing.compare_partiful');
            Route::get('/facebook-events-alternative', [MarketingController::class, 'compareFacebookEvents'])->name('marketing.compare_facebook_events');
            Route::get('/zeffy-alternative', [MarketingController::class, 'compareZeffy'])->name('marketing.compare_zeffy');
            Route::get('/tockify-alternative', [MarketingController::class, 'compareTockify'])->name('marketing.compare_tockify');
            Route::get('/hi-events-alternative', [MarketingController::class, 'compareHiEvents'])->name('marketing.compare_hi_events');
            Route::get('/mobilizon-alternative', [MarketingController::class, 'compareMobilizon'])->name('marketing.compare_mobilizon');
            Route::get('/ticketleap-alternative', [MarketingController::class, 'compareTicketLeap'])->name('marketing.compare_ticketleap');
            Route::get('/songkick-alternative', [MarketingController::class, 'compareSongkick'])->name('marketing.compare_songkick');
            Route::get('/allevents-alternative', [MarketingController::class, 'compareAllEvents'])->name('marketing.compare_allevents');
            Route::get('/universe-alternative', [MarketingController::class, 'compareUniverse'])->name('marketing.compare_universe');
            Route::get('/replace', [MarketingController::class, 'replace'])->name('marketing.replace');
            Route::get('/google-forms-replacement', [MarketingController::class, 'replaceGoogleForms'])->name('marketing.replace_google_forms');
            Route::get('/mailchimp-replacement', [MarketingController::class, 'replaceMailchimp'])->name('marketing.replace_mailchimp');
            Route::get('/canva-replacement', [MarketingController::class, 'replaceCanva'])->name('marketing.replace_canva');
            Route::get('/linktree-replacement', [MarketingController::class, 'replaceLinktree'])->name('marketing.replace_linktree');
            Route::get('/google-sheets-replacement', [MarketingController::class, 'replaceGoogleSheets'])->name('marketing.replace_google_sheets');
            Route::get('/calendly-replacement', [MarketingController::class, 'replaceCalendly'])->name('marketing.replace_calendly');
            Route::get('/surveymonkey-replacement', [MarketingController::class, 'replaceSurveymonkey'])->name('marketing.replace_surveymonkey');
            Route::get('/doodle-replacement', [MarketingController::class, 'replaceDoodle'])->name('marketing.replace_doodle');
            Route::get('/qr-code-generator-replacement', [MarketingController::class, 'replaceQrCodeGenerators'])->name('marketing.replace_qr_code_generators');
            Route::get('/squarespace-replacement', [MarketingController::class, 'replaceSquarespace'])->name('marketing.replace_squarespace');
            Route::get('/notion-replacement', [MarketingController::class, 'replaceNotion'])->name('marketing.replace_notion');
            Route::get('/trello-replacement', [MarketingController::class, 'replaceTrello'])->name('marketing.replace_trello');
            Route::get('/convertkit-replacement', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
            Route::get('/excel-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
            Route::get('/wix-replacement', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
            Route::get('/asana-replacement', fn () => redirect()->route('marketing.replace_trello', [], 301));
            Route::get('/airtable-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
            Route::get('/wordpress-replacement', fn () => redirect()->route('marketing.compare_the_events_calendar', [], 301));
            Route::get('/google-forms-alternative', fn () => redirect()->route('marketing.replace_google_forms', [], 301));
            Route::get('/mailchimp-alternative', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
            Route::get('/canva-alternative', fn () => redirect()->route('marketing.replace_canva', [], 301));
            Route::get('/linktree-alternative', fn () => redirect()->route('marketing.replace_linktree', [], 301));
            Route::get('/google-sheets-alternative', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
            Route::get('/calendly-alternative', fn () => redirect()->route('marketing.replace_calendly', [], 301));
            Route::get('/surveymonkey-alternative', fn () => redirect()->route('marketing.replace_surveymonkey', [], 301));
            Route::get('/doodle-alternative', fn () => redirect()->route('marketing.replace_doodle', [], 301));
            Route::get('/qr-code-generator-alternative', fn () => redirect()->route('marketing.replace_qr_code_generators', [], 301));
            Route::get('/squarespace-alternative', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
            Route::get('/notion-alternative', fn () => redirect()->route('marketing.replace_notion', [], 301));
            Route::get('/trello-alternative', fn () => redirect()->route('marketing.replace_trello', [], 301));
            Route::get('/contact', [MarketingController::class, 'contact'])->name('marketing.contact');
            // The legal documents go through LegalController because an operator can replace
            // any of them from /admin/legal; it falls back to the bundled marketing page.
            Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('marketing.privacy');
            Route::get('/accessibility', [MarketingController::class, 'accessibility'])->name('marketing.accessibility');
            Route::get('/terms-of-service', [LegalController::class, 'show'])->defaults('type', 'terms')->name('marketing.terms');
            Route::get('/cookie-policy', [LegalController::class, 'show'])->defaults('type', 'cookies')->name('marketing.cookie_policy');
            Route::get('/self-hosting-terms-of-service', [MarketingController::class, 'selfHostingTerms'])->name('marketing.self_hosting_terms');
            Route::get('/selfhost', [MarketingController::class, 'selfHost'])->name('marketing.selfhost');
            Route::get('/self-host-event-schedule', fn () => redirect()->route('marketing.selfhost', [], 301));
            Route::get('/self-host-event-schedule/', fn () => redirect()->route('marketing.selfhost', [], 301));
            Route::get('/saas', [MarketingController::class, 'saas'])->name('marketing.saas');
            Route::get('/docs', [MarketingController::class, 'docsIndex'])->name('marketing.docs');
            // Fetched lazily by the docs search on first focus. Kept under /docs/ so the
            // {subdomain} negative lookaheads already exclude it.
            Route::get('/docs/search-index.json', [MarketingController::class, 'docsSearchIndex'])->name('marketing.docs.search_index');
            // User Guide (at root level)
            Route::get('/docs/getting-started', [MarketingController::class, 'docsGettingStarted'])->name('marketing.docs.getting_started');
            Route::get('/docs/creating-schedules', [MarketingController::class, 'docsCreatingSchedules'])->name('marketing.docs.creating_schedules');
            Route::redirect('/docs/schedule-basics', '/docs/creating-schedules', 301)->name('marketing.docs.schedule_basics');
            Route::get('/docs/schedule-styling', [MarketingController::class, 'docsScheduleStyling'])->name('marketing.docs.schedule_styling');
            Route::get('/docs/managing-schedules', [MarketingController::class, 'docsManagingSchedules'])->name('marketing.docs.managing_schedules');
            Route::get('/docs/creating-events', [MarketingController::class, 'docsCreatingEvents'])->name('marketing.docs.creating_events');
            Route::get('/docs/sharing', [MarketingController::class, 'docsSharing'])->name('marketing.docs.sharing');
            Route::get('/docs/tickets', [MarketingController::class, 'docsTickets'])->name('marketing.docs.tickets');
            Route::get('/docs/subscriptions', [MarketingController::class, 'docsSubscriptions'])->name('marketing.docs.subscriptions');
            Route::get('/docs/gift-cards', [MarketingController::class, 'docsGiftCards'])->name('marketing.docs.gift_cards');
            Route::get('/docs/allocated-seating', [MarketingController::class, 'docsAllocatedSeating'])->name('marketing.docs.allocated_seating');
            Route::get('/docs/vendor-maps', [MarketingController::class, 'docsVendorMaps'])->name('marketing.docs.vendor_maps');
            Route::get('/docs/appointments', [MarketingController::class, 'docsAppointments'])->name('marketing.docs.appointments');
            Route::get('/docs/event-graphics', [MarketingController::class, 'docsEventGraphics'])->name('marketing.docs.event_graphics');
            Route::get('/docs/newsletters', [MarketingController::class, 'docsNewsletters'])->name('marketing.docs.newsletters');
            Route::get('/docs/analytics', [MarketingController::class, 'docsAnalytics'])->name('marketing.docs.analytics');
            Route::get('/docs/account-settings', [MarketingController::class, 'docsAccountSettings'])->name('marketing.docs.account_settings');
            Route::redirect('/docs/availability', '/docs/managing-schedules#availability', 301)->name('marketing.docs.availability');
            Route::get('/docs/boost', [MarketingController::class, 'docsBoost'])->name('marketing.docs.boost');
            Route::get('/docs/ai-import', [MarketingController::class, 'docsAiImport'])->name('marketing.docs.ai_import');
            Route::get('/docs/scan-agenda', [MarketingController::class, 'docsScanAgenda'])->name('marketing.docs.scan_agenda');
            Route::get('/docs/referral-program', [MarketingController::class, 'docsReferralProgram'])->name('marketing.docs.referral_program');
            Route::get('/docs/fan-content', fn () => redirect('/docs/creating-events#fan-content', 301))->name('marketing.docs.fan_content');
            Route::get('/docs/polls', fn () => redirect('/docs/creating-events#polls', 301))->name('marketing.docs.polls');
            // Selfhost section
            Route::get('/docs/selfhost', [MarketingController::class, 'docsSelfhostIndex'])->name('marketing.docs.selfhost');
            Route::get('/docs/selfhost/installation', [MarketingController::class, 'docsSelfhostInstallation'])->name('marketing.docs.selfhost.installation');
            Route::get('/docs/selfhost/docker', [MarketingController::class, 'docsSelfhostDocker'])->name('marketing.docs.selfhost.docker');
            Route::get('/docs/selfhost/stripe', [MarketingController::class, 'docsSelfhostStripe'])->name('marketing.docs.selfhost.stripe');
            Route::get('/docs/selfhost/google-calendar', [MarketingController::class, 'docsSelfhostGoogleCalendar'])->name('marketing.docs.selfhost.google_calendar');
            Route::get('/docs/selfhost/google-wallet', [MarketingController::class, 'docsSelfhostGoogleWallet'])->name('marketing.docs.selfhost.google_wallet');
            Route::get('/docs/selfhost/apple-wallet', [MarketingController::class, 'docsSelfhostAppleWallet'])->name('marketing.docs.selfhost.apple_wallet');
            Route::get('/docs/selfhost/microsoft-calendar', [MarketingController::class, 'docsSelfhostMicrosoftCalendar'])->name('marketing.docs.selfhost.microsoft_calendar');
            Route::get('/docs/selfhost/boost', [MarketingController::class, 'docsSelfhostBoost'])->name('marketing.docs.selfhost.boost');
            Route::get('/docs/selfhost/admin', [MarketingController::class, 'docsSelfhostAdmin'])->name('marketing.docs.selfhost.admin');
            Route::get('/docs/selfhost/email', [MarketingController::class, 'docsSelfhostEmail'])->name('marketing.docs.selfhost.email');
            Route::get('/docs/selfhost/ai', [MarketingController::class, 'docsSelfhostAi'])->name('marketing.docs.selfhost.ai');
            Route::get('/docs/selfhost/accessibility', [MarketingController::class, 'docsSelfhostAccessibility'])->name('marketing.docs.selfhost.accessibility');
            // SaaS section
            Route::get('/docs/saas', [MarketingController::class, 'docsSaasSetup'])->name('marketing.docs.saas.setup');
            Route::get('/docs/saas/custom-domains', [MarketingController::class, 'docsSaasCustomDomains'])->name('marketing.docs.saas.custom_domains');
            Route::get('/docs/saas/twilio', [MarketingController::class, 'docsSaasTwilio'])->name('marketing.docs.saas.twilio');
            Route::get('/docs/saas/facebook-login', [MarketingController::class, 'docsSaasFacebookLogin'])->name('marketing.docs.saas.facebook_login');
            Route::get('/docs/saas/federation', [MarketingController::class, 'docsSaasFederation'])->name('marketing.docs.saas.federation');
            Route::get('/docs/saas/monetization', [MarketingController::class, 'docsSaasMonetization'])->name('marketing.docs.saas.monetization');
            Route::get('/docs/selfhost/federation', [MarketingController::class, 'docsSelfhostFederation'])->name('marketing.docs.selfhost.federation');
            // Developer section
            Route::get('/docs/developer/api', [MarketingController::class, 'docsDeveloperApi'])->name('marketing.docs.developer.api');
            Route::get('/docs/developer/webhooks', [MarketingController::class, 'docsDeveloperWebhooks'])->name('marketing.docs.developer.webhooks');
            // Redirects from old URLs to new URLs
            Route::get('/docs/installation', fn () => redirect()->route('marketing.docs.selfhost.installation', [], 301));
            Route::get('/docs/saas/setup', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
            Route::get('/docs/selfhost/saas', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
            Route::get('/docs/stripe', fn () => redirect()->route('marketing.docs.selfhost.stripe', [], 301));
            Route::get('/docs/google-calendar', fn () => redirect()->route('marketing.docs.selfhost.google_calendar', [], 301));
            Route::get('/docs/api', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
            Route::get('/docs/developer', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
        });

        // Redirect www marketing pages to the non-www base domain
        Route::domain('www.'._base_domain())->group(function () {
            Route::get('/', fn () => redirect('https://'._base_domain().'/', 301));
            Route::get('/features', fn () => redirect('https://'._base_domain().'/features', 301));
            Route::get('/pricing', fn () => redirect('https://'._base_domain().'/pricing', 301));
            Route::get('/about', fn () => redirect('https://'._base_domain().'/about', 301));
            Route::get('/demos', fn () => redirect('https://'._base_domain().'/examples', 301));
            Route::get('/examples', fn () => redirect('https://'._base_domain().'/examples', 301));
            Route::get('/search', fn () => redirect('https://'._base_domain().'/search', 301));
            Route::get('/browse', fn () => redirect('https://'._base_domain().'/browse', 301));
            Route::get('/faq', fn () => redirect('https://'._base_domain().'/faq', 301));
            Route::get('/ticketing', fn () => redirect('https://'._base_domain().'/features/ticketing', 301));
            Route::get('/ai', fn () => redirect('https://'._base_domain().'/features/ai', 301));
            Route::get('/calendar-sync', fn () => redirect('https://'._base_domain().'/features/calendar-sync', 301));
            Route::get('/google-calendar', fn () => redirect('https://'._base_domain().'/google-calendar', 301));
            Route::get('/outlook-calendar', fn () => redirect('https://'._base_domain().'/outlook-calendar', 301));
            Route::get('/caldav', fn () => redirect('https://'._base_domain().'/caldav', 301));
            Route::get('/stripe', fn () => redirect('https://'._base_domain().'/stripe', 301));
            Route::get('/invoiceninja', fn () => redirect('https://'._base_domain().'/invoiceninja', 301));
            Route::get('/stackapella', fn () => redirect('https://'._base_domain().'/stackapella', 301));
            Route::get('/analytics', fn () => redirect('https://'._base_domain().'/features/analytics', 301));
            Route::get('/integrations', fn () => redirect('https://'._base_domain().'/features/integrations', 301));
            Route::get('/custom-fields', fn () => redirect('https://'._base_domain().'/features/custom-fields', 301));
            Route::get('/team-scheduling', fn () => redirect('https://'._base_domain().'/features/team-scheduling', 301));
            Route::get('/sub-schedules', fn () => redirect('https://'._base_domain().'/features/sub-schedules', 301));
            Route::get('/online-events', fn () => redirect('https://'._base_domain().'/features/online-events', 301));
            Route::get('/open-source', fn () => redirect('https://'._base_domain().'/open-source', 301));
            Route::get('/newsletters', fn () => redirect('https://'._base_domain().'/features/newsletters', 301));
            Route::get('/recurring-events', fn () => redirect('https://'._base_domain().'/features/recurring-events', 301));
            Route::get('/embed-calendar', fn () => redirect('https://'._base_domain().'/features/embed-calendar', 301));
            Route::get('/embed-tickets', fn () => redirect('https://'._base_domain().'/features/embed-tickets', 301));
            Route::get('/features/ticketing', fn () => redirect('https://'._base_domain().'/features/ticketing', 301));
            Route::get('/features/ai', fn () => redirect('https://'._base_domain().'/features/ai', 301));
            Route::get('/features/calendar-sync', fn () => redirect('https://'._base_domain().'/features/calendar-sync', 301));
            Route::get('/features/analytics', fn () => redirect('https://'._base_domain().'/features/analytics', 301));
            Route::get('/features/integrations', fn () => redirect('https://'._base_domain().'/features/integrations', 301));
            Route::get('/features/custom-fields', fn () => redirect('https://'._base_domain().'/features/custom-fields', 301));
            Route::get('/features/custom-labels', fn () => redirect('https://'._base_domain().'/features/custom-labels', 301));
            Route::get('/features/team-scheduling', fn () => redirect('https://'._base_domain().'/features/team-scheduling', 301));
            Route::get('/features/sub-schedules', fn () => redirect('https://'._base_domain().'/features/sub-schedules', 301));
            Route::get('/features/online-events', fn () => redirect('https://'._base_domain().'/features/online-events', 301));
            Route::get('/features/newsletters', fn () => redirect('https://'._base_domain().'/features/newsletters', 301));
            Route::get('/features/recurring-events', fn () => redirect('https://'._base_domain().'/features/recurring-events', 301));
            Route::get('/features/embed-calendar', fn () => redirect('https://'._base_domain().'/features/embed-calendar', 301));
            Route::get('/features/embed-tickets', fn () => redirect('https://'._base_domain().'/features/embed-tickets', 301));
            Route::get('/features/fan-videos', fn () => redirect('https://'._base_domain().'/features/fan-videos', 301));
            Route::get('/features/polls', fn () => redirect('https://'._base_domain().'/features/polls', 301));
            Route::get('/features/boost', fn () => redirect('https://'._base_domain().'/features/boost', 301));
            Route::get('/features/private-events', fn () => redirect('https://'._base_domain().'/features/private-events', 301));
            Route::get('/features/event-graphics', fn () => redirect('https://'._base_domain().'/features/event-graphics', 301));
            Route::get('/features/white-label', fn () => redirect('https://'._base_domain().'/features/white-label', 301));
            Route::get('/features/custom-css', fn () => redirect('https://'._base_domain().'/features/custom-css', 301));
            Route::get('/features/custom-domain', fn () => redirect('https://'._base_domain().'/features/custom-domain', 301));
            Route::get('/for-talent', fn () => redirect('https://'._base_domain().'/for-talent', 301));
            Route::get('/for-venues', fn () => redirect('https://'._base_domain().'/for-venues', 301));
            Route::get('/for-curators', fn () => redirect('https://'._base_domain().'/for-curators', 301));
            Route::get('/for-musicians', fn () => redirect('https://'._base_domain().'/for-musicians', 301));
            Route::get('/for-djs', fn () => redirect('https://'._base_domain().'/for-djs', 301));
            Route::get('/for-comedians', fn () => redirect('https://'._base_domain().'/for-comedians', 301));
            Route::get('/for-circus-acrobatics', fn () => redirect('https://'._base_domain().'/for-circus-acrobatics', 301));
            Route::get('/for-magicians', fn () => redirect('https://'._base_domain().'/for-magicians', 301));
            Route::get('/for-spoken-word', fn () => redirect('https://'._base_domain().'/for-spoken-word', 301));
            Route::get('/for-bars', fn () => redirect('https://'._base_domain().'/for-bars', 301));
            Route::get('/for-nightclubs', fn () => redirect('https://'._base_domain().'/for-nightclubs', 301));
            Route::get('/for-music-venues', fn () => redirect('https://'._base_domain().'/for-music-venues', 301));
            Route::get('/for-theaters', fn () => redirect('https://'._base_domain().'/for-theaters', 301));
            Route::get('/for-dance-groups', fn () => redirect('https://'._base_domain().'/for-dance-groups', 301));
            Route::get('/for-theater-performers', fn () => redirect('https://'._base_domain().'/for-theater-performers', 301));
            Route::get('/for-food-trucks-and-vendors', fn () => redirect('https://'._base_domain().'/for-food-trucks-and-vendors', 301));
            Route::get('/for-comedy-clubs', fn () => redirect('https://'._base_domain().'/for-comedy-clubs', 301));
            Route::get('/for-restaurants', fn () => redirect('https://'._base_domain().'/for-restaurants', 301));
            Route::get('/for-breweries-and-wineries', fn () => redirect('https://'._base_domain().'/for-breweries-and-wineries', 301));
            Route::get('/for-art-galleries', fn () => redirect('https://'._base_domain().'/for-art-galleries', 301));
            Route::get('/for-community-centers', fn () => redirect('https://'._base_domain().'/for-community-centers', 301));
            Route::get('/for-fitness-and-yoga', fn () => redirect('https://'._base_domain().'/for-fitness-and-yoga', 301));
            Route::get('/for-workshop-instructors', fn () => redirect('https://'._base_domain().'/for-workshop-instructors', 301));
            Route::get('/for-visual-artists', fn () => redirect('https://'._base_domain().'/for-visual-artists', 301));
            Route::get('/for-farmers-markets', fn () => redirect('https://'._base_domain().'/for-farmers-markets', 301));
            Route::get('/for-craft-fairs', fn () => redirect('https://'._base_domain().'/for-craft-fairs', 301));
            Route::get('/for-flea-markets', fn () => redirect('https://'._base_domain().'/for-flea-markets', 301));
            Route::get('/for-conferences-and-expos', fn () => redirect('https://'._base_domain().'/for-conferences-and-expos', 301));
            Route::get('/for-hotels-and-resorts', fn () => redirect('https://'._base_domain().'/for-hotels-and-resorts', 301));
            Route::get('/for-libraries', fn () => redirect('https://'._base_domain().'/for-libraries', 301));
            Route::get('/for-churches', fn () => redirect('https://'._base_domain().'/for-churches', 301));
            Route::get('/for-schools', fn () => redirect('https://'._base_domain().'/for-schools', 301));
            Route::get('/for-nonprofits', fn () => redirect('https://'._base_domain().'/for-nonprofits', 301));
            Route::get('/for-festivals', fn () => redirect('https://'._base_domain().'/for-festivals', 301));
            Route::get('/for-sports-leagues', fn () => redirect('https://'._base_domain().'/for-sports-leagues', 301));
            Route::get('/for-museums', fn () => redirect('https://'._base_domain().'/for-museums', 301));
            Route::get('/for-meetup-groups', fn () => redirect('https://'._base_domain().'/for-meetup-groups', 301));
            Route::get('/features/registration', fn () => redirect('https://'._base_domain().'/features/registration', 301));
            Route::get('/features/booking-requests', fn () => redirect('https://'._base_domain().'/features/booking-requests', 301));
            Route::get('/features/lineup', fn () => redirect('https://'._base_domain().'/features/lineup', 301));
            Route::get('/community-event-calendar', fn () => redirect('https://'._base_domain().'/community-event-calendar', 301));
            Route::get('/wordpress-event-calendar', fn () => redirect('https://'._base_domain().'/wordpress-event-calendar', 301));
            Route::get('/event-landing-page', fn () => redirect('https://'._base_domain().'/event-landing-page', 301));
            Route::get('/for-webinars', fn () => redirect('https://'._base_domain().'/for-webinars', 301));
            Route::get('/for-live-concerts', fn () => redirect('https://'._base_domain().'/for-live-concerts', 301));
            Route::get('/for-online-classes', fn () => redirect('https://'._base_domain().'/for-online-classes', 301));
            Route::get('/for-virtual-conferences', fn () => redirect('https://'._base_domain().'/for-virtual-conferences', 301));
            Route::get('/for-live-qa-sessions', fn () => redirect('https://'._base_domain().'/for-live-qa-sessions', 301));
            Route::get('/for-watch-parties', fn () => redirect('https://'._base_domain().'/for-watch-parties', 301));
            Route::get('/for-ai-agents', fn () => redirect('https://'._base_domain().'/for-ai-agents', 301));
            Route::get('/use-cases', fn () => redirect('https://'._base_domain().'/use-cases', 301));
            Route::get('/compare', fn () => redirect('https://'._base_domain().'/compare', 301));
            Route::get('/ticket-fee-calculator', fn () => redirect('https://'._base_domain().'/ticket-fee-calculator', 301));
            Route::get('/eventbrite-alternative', fn () => redirect('https://'._base_domain().'/eventbrite-alternative', 301));
            Route::get('/luma-alternative', fn () => redirect('https://'._base_domain().'/luma-alternative', 301));
            Route::get('/ticket-tailor-alternative', fn () => redirect('https://'._base_domain().'/ticket-tailor-alternative', 301));
            Route::get('/google-calendar-alternative', fn () => redirect('https://'._base_domain().'/google-calendar-alternative', 301));
            Route::get('/meetup-alternative', fn () => redirect('https://'._base_domain().'/meetup-alternative', 301));
            Route::get('/dice-alternative', fn () => redirect('https://'._base_domain().'/dice-alternative', 301));
            Route::get('/brown-paper-tickets-alternative', fn () => redirect('https://'._base_domain().'/brown-paper-tickets-alternative', 301));
            Route::get('/splash-alternative', fn () => redirect('https://'._base_domain().'/splash-alternative', 301));
            Route::get('/ticketleap-alternative', fn () => redirect('https://'._base_domain().'/ticketleap-alternative', 301));
            Route::get('/songkick-alternative', fn () => redirect('https://'._base_domain().'/songkick-alternative', 301));
            Route::get('/allevents-alternative', fn () => redirect('https://'._base_domain().'/allevents-alternative', 301));
            Route::get('/universe-alternative', fn () => redirect('https://'._base_domain().'/universe-alternative', 301));
            Route::get('/replace', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/google-forms-replacement', fn () => redirect('https://'._base_domain().'/google-forms-replacement', 301));
            Route::get('/mailchimp-replacement', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/canva-replacement', fn () => redirect('https://'._base_domain().'/canva-replacement', 301));
            Route::get('/linktree-replacement', fn () => redirect('https://'._base_domain().'/linktree-replacement', 301));
            Route::get('/google-sheets-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/calendly-replacement', fn () => redirect('https://'._base_domain().'/calendly-replacement', 301));
            Route::get('/surveymonkey-replacement', fn () => redirect('https://'._base_domain().'/surveymonkey-replacement', 301));
            Route::get('/doodle-replacement', fn () => redirect('https://'._base_domain().'/doodle-replacement', 301));
            Route::get('/qr-code-generator-replacement', fn () => redirect('https://'._base_domain().'/qr-code-generator-replacement', 301));
            Route::get('/squarespace-replacement', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/notion-replacement', fn () => redirect('https://'._base_domain().'/notion-replacement', 301));
            Route::get('/trello-replacement', fn () => redirect('https://'._base_domain().'/trello-replacement', 301));
            Route::get('/convertkit-replacement', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/excel-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/wix-replacement', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/asana-replacement', fn () => redirect('https://'._base_domain().'/trello-replacement', 301));
            Route::get('/airtable-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/wordpress-replacement', fn () => redirect('https://'._base_domain().'/the-events-calendar-alternative', 301));
            Route::get('/google-forms-alternative', fn () => redirect('https://'._base_domain().'/google-forms-replacement', 301));
            Route::get('/mailchimp-alternative', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/canva-alternative', fn () => redirect('https://'._base_domain().'/canva-replacement', 301));
            Route::get('/linktree-alternative', fn () => redirect('https://'._base_domain().'/linktree-replacement', 301));
            Route::get('/google-sheets-alternative', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/calendly-alternative', fn () => redirect('https://'._base_domain().'/calendly-replacement', 301));
            Route::get('/surveymonkey-alternative', fn () => redirect('https://'._base_domain().'/surveymonkey-replacement', 301));
            Route::get('/doodle-alternative', fn () => redirect('https://'._base_domain().'/doodle-replacement', 301));
            Route::get('/qr-code-generator-alternative', fn () => redirect('https://'._base_domain().'/qr-code-generator-replacement', 301));
            Route::get('/squarespace-alternative', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/notion-alternative', fn () => redirect('https://'._base_domain().'/notion-replacement', 301));
            Route::get('/trello-alternative', fn () => redirect('https://'._base_domain().'/trello-replacement', 301));
            Route::get('/why-create-account', fn () => redirect('https://'._base_domain().'/why-create-account', 301));
            Route::get('/contact', fn () => redirect('https://'._base_domain().'/contact', 301));
            Route::get('/privacy', fn () => redirect('https://'._base_domain().'/privacy', 301));
            Route::get('/accessibility', fn () => redirect('https://'._base_domain().'/accessibility', 301));
            Route::get('/terms-of-service', fn () => redirect('https://'._base_domain().'/terms-of-service', 301));
            Route::get('/cookie-policy', fn () => redirect('https://'._base_domain().'/cookie-policy', 301));
            Route::get('/self-hosting-terms-of-service', fn () => redirect('https://'._base_domain().'/self-hosting-terms-of-service', 301));
            Route::get('/selfhost', fn () => redirect('https://'._base_domain().'/selfhost', 301));
            Route::get('/self-host-event-schedule', fn () => redirect('https://'._base_domain().'/selfhost', 301));
            Route::get('/self-host-event-schedule/', fn () => redirect('https://'._base_domain().'/selfhost', 301));
            Route::get('/saas', fn () => redirect('https://'._base_domain().'/saas', 301));
            Route::get('/docs', fn () => redirect('https://'._base_domain().'/docs', 301));
            // User Guide
            Route::get('/docs/getting-started', fn () => redirect('https://'._base_domain().'/docs/getting-started', 301));
            Route::get('/docs/creating-schedules', fn () => redirect('https://'._base_domain().'/docs/creating-schedules', 301));
            Route::get('/docs/schedule-basics', fn () => redirect('https://'._base_domain().'/docs/creating-schedules', 301));
            Route::get('/docs/schedule-styling', fn () => redirect('https://'._base_domain().'/docs/schedule-styling', 301));
            Route::get('/docs/creating-events', fn () => redirect('https://'._base_domain().'/docs/creating-events', 301));
            Route::get('/docs/sharing', fn () => redirect('https://'._base_domain().'/docs/sharing', 301));
            Route::get('/docs/tickets', fn () => redirect('https://'._base_domain().'/docs/tickets', 301));
            Route::get('/docs/subscriptions', fn () => redirect('https://'._base_domain().'/docs/subscriptions', 301));
            Route::get('/docs/gift-cards', fn () => redirect('https://'._base_domain().'/docs/gift-cards', 301));
            Route::get('/docs/appointments', fn () => redirect('https://'._base_domain().'/docs/appointments', 301));
            Route::get('/docs/event-graphics', fn () => redirect('https://'._base_domain().'/docs/event-graphics', 301));
            Route::get('/docs/newsletters', fn () => redirect('https://'._base_domain().'/docs/newsletters', 301));
            Route::get('/docs/analytics', fn () => redirect('https://'._base_domain().'/docs/analytics', 301));
            Route::get('/docs/account-settings', fn () => redirect('https://'._base_domain().'/docs/account-settings', 301));
            Route::get('/docs/availability', fn () => redirect('https://'._base_domain().'/docs/availability', 301));
            Route::get('/docs/boost', fn () => redirect('https://'._base_domain().'/docs/boost', 301));
            Route::get('/docs/ai-import', fn () => redirect('https://'._base_domain().'/docs/ai-import', 301));
            Route::get('/docs/scan-agenda', fn () => redirect('https://'._base_domain().'/docs/scan-agenda', 301));
            Route::get('/docs/fan-content', fn () => redirect('https://'._base_domain().'/docs/creating-events#fan-content', 301));
            Route::get('/docs/polls', fn () => redirect('https://'._base_domain().'/docs/creating-events#polls', 301));
            // Selfhost section
            Route::get('/docs/selfhost', fn () => redirect('https://'._base_domain().'/docs/selfhost', 301));
            Route::get('/docs/selfhost/installation', fn () => redirect('https://'._base_domain().'/docs/selfhost/installation', 301));
            Route::get('/docs/selfhost/docker', fn () => redirect('https://'._base_domain().'/docs/selfhost/docker', 301));
            Route::get('/docs/selfhost/saas', fn () => redirect('https://'._base_domain().'/docs/saas', 301));
            Route::get('/docs/selfhost/stripe', fn () => redirect('https://'._base_domain().'/docs/selfhost/stripe', 301));
            Route::get('/docs/selfhost/google-calendar', fn () => redirect('https://'._base_domain().'/docs/selfhost/google-calendar', 301));
            Route::get('/docs/selfhost/google-wallet', fn () => redirect('https://'._base_domain().'/docs/selfhost/google-wallet', 301));
            Route::get('/docs/selfhost/apple-wallet', fn () => redirect('https://'._base_domain().'/docs/selfhost/apple-wallet', 301));
            Route::get('/docs/selfhost/microsoft-calendar', fn () => redirect('https://'._base_domain().'/docs/selfhost/microsoft-calendar', 301));
            Route::get('/docs/selfhost/boost', fn () => redirect('https://'._base_domain().'/docs/selfhost/boost', 301));
            Route::get('/docs/selfhost/admin', fn () => redirect('https://'._base_domain().'/docs/selfhost/admin', 301));
            Route::get('/docs/selfhost/email', fn () => redirect('https://'._base_domain().'/docs/selfhost/email', 301));
            Route::get('/docs/selfhost/ai', fn () => redirect('https://'._base_domain().'/docs/selfhost/ai', 301));
            Route::get('/docs/selfhost/accessibility', fn () => redirect('https://'._base_domain().'/docs/selfhost/accessibility', 301));
            // SaaS section
            Route::get('/docs/saas', fn () => redirect('https://'._base_domain().'/docs/saas', 301));
            Route::get('/docs/saas/custom-domains', fn () => redirect('https://'._base_domain().'/docs/saas/custom-domains', 301));
            Route::get('/docs/saas/twilio', fn () => redirect('https://'._base_domain().'/docs/saas/twilio', 301));
            Route::get('/docs/saas/facebook-login', fn () => redirect('https://'._base_domain().'/docs/saas/facebook-login', 301));
            Route::get('/docs/saas/federation', fn () => redirect('https://'._base_domain().'/docs/saas/federation', 301));
            Route::get('/docs/saas/monetization', fn () => redirect('https://'._base_domain().'/docs/saas/monetization', 301));
            Route::get('/docs/selfhost/federation', fn () => redirect('https://'._base_domain().'/docs/selfhost/federation', 301));
            // Developer section
            Route::get('/docs/developer/api', fn () => redirect('https://'._base_domain().'/docs/developer/api', 301));
            Route::get('/docs/developer/webhooks', fn () => redirect('https://'._base_domain().'/docs/developer/webhooks', 301));
            Route::get('/docs/developer', fn () => redirect('https://'._base_domain().'/docs/developer/api', 301));
            // Old URL redirects
            Route::get('/docs/stripe', fn () => redirect('https://'._base_domain().'/docs/selfhost/stripe', 301));
            Route::get('/docs/google-calendar', fn () => redirect('https://'._base_domain().'/docs/selfhost/google-calendar', 301));
            Route::get('/docs/installation', fn () => redirect('https://'._base_domain().'/docs/selfhost/installation', 301));
            Route::get('/docs/api', fn () => redirect('https://'._base_domain().'/docs/developer/api', 301));
        });
    }
} else {
    // Non-nexus: redirect marketing URLs to home (/events) or login
    Route::get('/', fn () => redirect()->route('login'));
    Route::get('/features', fn () => redirect()->route('home'));
    Route::get('/pricing', fn () => redirect()->route('home'));
    Route::get('/about', fn () => redirect()->route('home'));
    Route::get('/demos', fn () => redirect()->route('home'));
    Route::get('/examples', fn () => redirect()->route('home'));
    Route::get('/search', fn () => redirect()->route('home'));
    Route::get('/browse', fn () => redirect()->route('home'));
    Route::get('/faq', fn () => redirect()->route('home'));
    Route::get('/referral-program', fn () => redirect('/docs/referral-program', 301));
    Route::get('/features/ticketing', fn () => redirect()->route('home'));
    Route::get('/features/ai', fn () => redirect()->route('home'));
    Route::get('/features/calendar-sync', fn () => redirect()->route('home'));
    Route::get('/google-calendar', fn () => redirect()->route('home'));
    Route::get('/outlook-calendar', fn () => redirect()->route('home'));
    Route::get('/caldav', fn () => redirect()->route('home'));
    Route::get('/stripe', fn () => redirect()->route('home'));
    Route::get('/invoiceninja', fn () => redirect()->route('home'));
    Route::get('/stackapella', fn () => redirect()->route('home'));
    Route::get('/features/integrations', fn () => redirect()->route('home'));
    Route::get('/features/custom-fields', fn () => redirect()->route('home'));
    Route::get('/features/custom-labels', fn () => redirect()->route('home'));
    Route::get('/features/team-scheduling', fn () => redirect()->route('home'));
    Route::get('/features/sub-schedules', fn () => redirect()->route('home'));
    Route::get('/features/online-events', fn () => redirect()->route('home'));
    Route::get('/features/newsletters', fn () => redirect()->route('home'));
    Route::get('/features/recurring-events', fn () => redirect()->route('home'));
    Route::get('/features/embed-calendar', fn () => redirect()->route('home'));
    Route::get('/features/embed-tickets', fn () => redirect()->route('home'));
    Route::get('/features/fan-videos', fn () => redirect()->route('home'));
    Route::get('/features/polls', fn () => redirect()->route('home'))->name('marketing.polls');
    Route::get('/features/boost', fn () => redirect()->route('home'));
    Route::get('/features/private-events', fn () => redirect()->route('home'))->name('marketing.private_events');
    Route::get('/features/event-graphics', fn () => redirect()->route('home'));
    Route::get('/features/white-label', fn () => redirect()->route('home'));
    Route::get('/features/custom-css', fn () => redirect()->route('home'));
    Route::get('/features/custom-domain', fn () => redirect()->route('home'));
    Route::get('/features/analytics', fn () => redirect()->route('home'));
    // Old URLs still redirect to home
    Route::get('/ticketing', fn () => redirect()->route('home'));
    Route::get('/ai', fn () => redirect()->route('home'));
    Route::get('/calendar-sync', fn () => redirect()->route('home'));
    Route::get('/integrations', fn () => redirect()->route('home'));
    Route::get('/custom-fields', fn () => redirect()->route('home'));
    Route::get('/team-scheduling', fn () => redirect()->route('home'));
    Route::get('/sub-schedules', fn () => redirect()->route('home'));
    Route::get('/online-events', fn () => redirect()->route('home'));
    Route::get('/recurring-events', fn () => redirect()->route('home'));
    Route::get('/embed-calendar', fn () => redirect()->route('home'));
    Route::get('/embed-tickets', fn () => redirect()->route('home'));
    Route::get('/for-talent', fn () => redirect()->route('home'));
    Route::get('/for-venues', fn () => redirect()->route('home'));
    Route::get('/for-curators', fn () => redirect()->route('home'));
    Route::get('/for-musicians', fn () => redirect()->route('home'));
    Route::get('/for-djs', fn () => redirect()->route('home'));
    Route::get('/for-comedians', fn () => redirect()->route('home'));
    Route::get('/for-circus-acrobatics', fn () => redirect()->route('home'));
    Route::get('/for-magicians', fn () => redirect()->route('home'));
    Route::get('/for-spoken-word', fn () => redirect()->route('home'));
    Route::get('/for-bars', fn () => redirect()->route('home'));
    Route::get('/for-nightclubs', fn () => redirect()->route('home'));
    Route::get('/for-music-venues', fn () => redirect()->route('home'));
    Route::get('/for-theaters', fn () => redirect()->route('home'));
    Route::get('/for-dance-groups', fn () => redirect()->route('home'));
    Route::get('/for-theater-performers', fn () => redirect()->route('home'));
    Route::get('/for-food-trucks-and-vendors', fn () => redirect()->route('home'));
    Route::get('/for-comedy-clubs', fn () => redirect()->route('home'));
    Route::get('/for-restaurants', fn () => redirect()->route('home'));
    Route::get('/for-breweries-and-wineries', fn () => redirect()->route('home'));
    Route::get('/for-art-galleries', fn () => redirect()->route('home'));
    Route::get('/for-community-centers', fn () => redirect()->route('home'));
    Route::get('/for-fitness-and-yoga', fn () => redirect()->route('home'));
    Route::get('/for-workshop-instructors', fn () => redirect()->route('home'));
    Route::get('/for-visual-artists', fn () => redirect()->route('home'));
    Route::get('/for-farmers-markets', fn () => redirect()->route('home'));
    Route::get('/for-craft-fairs', fn () => redirect()->route('home'));
    Route::get('/for-flea-markets', fn () => redirect()->route('home'));
    Route::get('/for-conferences-and-expos', fn () => redirect()->route('home'));
    Route::get('/for-hotels-and-resorts', fn () => redirect()->route('home'));
    Route::get('/for-libraries', fn () => redirect()->route('home'));
    Route::get('/for-churches', fn () => redirect()->route('home'));
    Route::get('/for-schools', fn () => redirect()->route('home'));
    Route::get('/for-nonprofits', fn () => redirect()->route('home'));
    Route::get('/for-festivals', fn () => redirect()->route('home'));
    Route::get('/for-sports-leagues', fn () => redirect()->route('home'));
    Route::get('/for-museums', fn () => redirect()->route('home'));
    Route::get('/for-meetup-groups', fn () => redirect()->route('home'));
    Route::get('/features/registration', fn () => redirect()->route('home'));
    Route::get('/features/booking-requests', fn () => redirect()->route('home'));
    Route::get('/features/lineup', fn () => redirect()->route('home'));
    Route::get('/community-event-calendar', fn () => redirect()->route('home'));
    Route::get('/wordpress-event-calendar', fn () => redirect()->route('home'));
    Route::get('/event-landing-page', fn () => redirect()->route('home'));
    Route::get('/for-webinars', fn () => redirect()->route('home'));
    Route::get('/for-live-concerts', fn () => redirect()->route('home'));
    Route::get('/for-online-classes', fn () => redirect()->route('home'));
    Route::get('/for-virtual-conferences', fn () => redirect()->route('home'));
    Route::get('/for-live-qa-sessions', fn () => redirect()->route('home'));
    Route::get('/for-watch-parties', fn () => redirect()->route('home'));
    Route::get('/for-ai-agents', fn () => redirect()->route('home'));
    Route::get('/use-cases', fn () => redirect()->route('home'));
    Route::get('/compare', fn () => redirect()->route('home'));
    Route::get('/ticket-fee-calculator', fn () => redirect()->route('home'));
    Route::get('/ticketleap-alternative', fn () => redirect()->route('home'));
    Route::get('/songkick-alternative', fn () => redirect()->route('home'));
    Route::get('/allevents-alternative', fn () => redirect()->route('home'));
    Route::get('/universe-alternative', fn () => redirect()->route('home'));
    Route::get('/contact', fn () => redirect()->route('home'));
    // The legal documents are the exception to the redirect-to-home rule above: an
    // operator can author their own from /admin/legal, and this is where they are
    // served. With none written, LegalController sends the visitor to the marketing
    // site, which is where every consent link on this install already points.
    //
    // These three paths did NOT exist on non-nexus before, so like the reserved
    // segments noted around line 305 they now win over the selfhost /{subdomain}
    // catch-alls below: a pre-existing selfhost schedule literally named 'privacy',
    // 'terms-of-service' or 'cookie-policy' loses its public URL on upgrade.
    // Role::cleanSubdomain() reserves them, but only when app.hosted is true, so it
    // does not defend this case - acceptable, and worth knowing.
    Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('marketing.privacy');
    Route::get('/terms-of-service', [LegalController::class, 'show'])->defaults('type', 'terms')->name('marketing.terms');
    Route::get('/cookie-policy', [LegalController::class, 'show'])->defaults('type', 'cookies')->name('marketing.cookie_policy');
    Route::get('/selfhost', fn () => redirect()->route('home'));
    Route::get('/saas', fn () => redirect()->route('home'));
    Route::get('/docs', fn () => redirect()->route('home'))->name('marketing.docs');
    // User Guide
    Route::get('/docs/getting-started', fn () => redirect()->route('home'))->name('marketing.docs.getting_started');
    Route::get('/docs/creating-schedules', fn () => redirect()->route('home'))->name('marketing.docs.creating_schedules');
    Route::get('/docs/schedule-basics', fn () => redirect()->route('home'))->name('marketing.docs.schedule_basics');
    Route::get('/docs/schedule-styling', fn () => redirect()->route('home'))->name('marketing.docs.schedule_styling');
    Route::get('/docs/managing-schedules', fn () => redirect()->route('home'))->name('marketing.docs.managing_schedules');
    Route::get('/docs/creating-events', fn () => redirect()->route('home'))->name('marketing.docs.creating_events');
    Route::get('/docs/sharing', fn () => redirect()->route('home'))->name('marketing.docs.sharing');
    Route::get('/docs/tickets', fn () => redirect()->route('home'))->name('marketing.docs.tickets');
    Route::get('/docs/subscriptions', fn () => redirect()->route('home'))->name('marketing.docs.subscriptions');
    Route::get('/docs/gift-cards', fn () => redirect()->route('home'))->name('marketing.docs.gift_cards');
    Route::get('/docs/appointments', fn () => redirect()->route('home'))->name('marketing.docs.appointments');
    Route::get('/docs/event-graphics', fn () => redirect()->route('home'))->name('marketing.docs.event_graphics');
    Route::get('/docs/newsletters', fn () => redirect()->route('home'))->name('marketing.docs.newsletters');
    Route::get('/docs/analytics', fn () => redirect()->route('home'))->name('marketing.docs.analytics');
    Route::get('/docs/account-settings', fn () => redirect()->route('home'))->name('marketing.docs.account_settings');
    Route::get('/docs/availability', fn () => redirect()->route('home'))->name('marketing.docs.availability');
    Route::get('/docs/boost', fn () => redirect()->route('home'))->name('marketing.docs.boost');
    Route::get('/docs/scan-agenda', fn () => redirect()->route('home'))->name('marketing.docs.scan_agenda');
    Route::get('/docs/fan-content', fn () => redirect()->route('home'))->name('marketing.docs.fan_content');
    Route::get('/docs/polls', fn () => redirect()->route('home'))->name('marketing.docs.polls');
    // Selfhost section
    Route::get('/docs/selfhost', fn () => redirect()->route('home'))->name('marketing.docs.selfhost');
    Route::get('/docs/selfhost/installation', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.installation');
    Route::get('/docs/selfhost/docker', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.docker');
    Route::get('/docs/selfhost/saas', fn () => redirect()->route('home'));
    Route::get('/docs/selfhost/stripe', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.stripe');
    Route::get('/docs/selfhost/google-calendar', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.google_calendar');
    Route::get('/docs/selfhost/google-wallet', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.google_wallet');
    Route::get('/docs/selfhost/apple-wallet', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.apple_wallet');
    Route::get('/docs/selfhost/microsoft-calendar', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.microsoft_calendar');
    Route::get('/docs/selfhost/boost', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.boost');
    Route::get('/docs/selfhost/admin', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.admin');
    Route::get('/docs/selfhost/email', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.email');
    Route::get('/docs/selfhost/ai', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.ai');
    Route::get('/docs/selfhost/accessibility', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.accessibility');
    // SaaS section
    Route::get('/docs/saas', fn () => redirect()->route('home'))->name('marketing.docs.saas.setup');
    Route::get('/docs/saas/custom-domains', fn () => redirect()->route('home'))->name('marketing.docs.saas.custom_domains');
    Route::get('/docs/saas/twilio', fn () => redirect()->route('home'))->name('marketing.docs.saas.twilio');
    Route::get('/docs/saas/facebook-login', fn () => redirect()->route('home'))->name('marketing.docs.saas.facebook_login');
    Route::get('/docs/saas/federation', fn () => redirect()->route('home'))->name('marketing.docs.saas.federation');
    Route::get('/docs/saas/monetization', fn () => redirect()->route('home'))->name('marketing.docs.saas.monetization');
    Route::get('/docs/selfhost/federation', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.federation');
    // Developer section
    Route::get('/docs/developer', fn () => redirect()->route('home'));
    Route::get('/docs/developer/api', fn () => redirect()->route('home'))->name('marketing.docs.developer.api');
    Route::get('/docs/developer/webhooks', fn () => redirect()->route('home'))->name('marketing.docs.developer.webhooks');
    // Old URLs (still redirect to home)
    Route::get('/docs/stripe', fn () => redirect()->route('home'));
    Route::get('/docs/google-calendar', fn () => redirect()->route('home'));
    Route::get('/docs/installation', fn () => redirect()->route('home'));
    Route::get('/docs/api', fn () => redirect()->route('home'));
}
