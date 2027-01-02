<?php

use App\Http\Controllers\ComparisonController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\HomeFlyerController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\SetupProgressController;
use App\Http\Controllers\SetupRequestController;
use App\Http\Controllers\ToolHandoffController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// The marketing site on the nexus (path-based under the suite, on the base domain in
// production), and the redirects that stand in for it everywhere else.
// Required by routes/web.php in its place in the route table: see the note there.

// Marketing pages - only shown on the nexus (eventschedule.com)
if (config('app.is_nexus')) {
    // The marketing pages, registered once and read in two places below: flat under the suite,
    // and on the base domain everywhere else. They are the same routes in the same order but for
    // four lines, each an `if` on $onTheBaseDomain here. /analytics and /newsletters redirect to
    // their feature pages on the base domain only: flat, they would replace the signed-in app's own
    // GET /analytics and /newsletters (routes/web/app.php), which have the same method and URI and
    // no domain. The /wp/analytics and /wp/newsletters redirects exist on both, early in the flat
    // order and late in the domain one, which is kept because registration order is behaviour.
    //
    // A page with nothing to work out is a Route::view. A comparison's `competitor` or `tool` is the
    // key of its data (ComparisonData, ReplacementData), and `php artisan sitemap:lastmod` dates the
    // page by that block.
    $marketingPages = function () {
        $onTheBaseDomain = ! config('app.is_testing');

        Route::get('/', [MarketingController::class, 'index'])->name('marketing.index');
        Route::view('/features', 'marketing.daylight.features')->name('marketing.features');
        Route::view('/pricing', 'marketing.daylight.pricing')->name('marketing.pricing');
        Route::get('/about', [MarketingController::class, 'about'])->name('marketing.about');
        Route::get('/examples', [MarketingController::class, 'demos'])->name('marketing.demos');
        Route::get('/search', [DiscoveryController::class, 'search'])->name('marketing.search');
        Route::get('/browse', [DiscoveryController::class, 'browse'])->name('marketing.browse');
        Route::post('/browse/event/{hash}/toggle-discovery', [DiscoveryController::class, 'toggleEventDiscovery'])->name('marketing.discovery.toggle')->middleware('auth');
        Route::post('/browse/schedule/{hash}/toggle-discovery', [DiscoveryController::class, 'toggleScheduleDiscovery'])->name('marketing.discovery.schedule')->middleware('auth');
        // A platform admin's pills for the homepage rail, asked by the page after it loads (the page is
        // the edge's anonymous copy). Named outside marketing.* so it is never marked public.
        Route::get('/browse/discovery-controls', [DiscoveryController::class, 'discoveryControls'])->name('discovery.controls')->middleware('throttle:60,1');
        Route::post('/browse/federated/{hash}/block', [DiscoveryController::class, 'toggleFederatedBlock'])->name('marketing.federation.block')->middleware('auth');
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
        Route::post('/browse/federated/{hash}/click', [DiscoveryController::class, 'federatedClick'])->name('marketing.federation.click')->middleware('throttle:120,1,federation_click');
        // Page-view beacon for the onboarding funnel. Anonymous marketing HTML is edge-cached,
        // so a cached page never reaches TrackMarketingVisit; layouts/marketing.blade.php
        // sendBeacon()s the route name here instead. CSRF only is excluded - sendBeacon cannot
        // carry a token, and this moves a counter rather than changing state. See docs/CACHING.md.
        Route::post('/marketing/visit', [MarketingController::class, 'recordVisit'])
            ->name('marketing.visit')
            ->middleware('throttle:120,1,marketing_visit')
            ->withoutMiddleware(ValidateCsrfToken::class);
        // The homepage headline test's beacon (App\Services\Marketing\HeroExperiment): a `view` on a visitor's
        // first assignment, a `click` on their first sign-up link click. Same reasoning as above.
        Route::post('/marketing/hero', [MarketingController::class, 'recordHeroEvent'])
            ->name('marketing.hero_event')
            ->middleware('throttle:120,1,marketing_hero')
            ->withoutMiddleware(ValidateCsrfToken::class);
        Route::view('/faq', 'marketing.faq')->name('marketing.faq');
        Route::get('/why-create-account', [MarketingController::class, 'whyCreateAccount'])->name('marketing.why_create_account');
        Route::view('/features/ticketing', 'marketing.ticketing')->name('marketing.ticketing');
        Route::view('/features/gift-cards', 'marketing.gift-cards')->name('marketing.gift_cards');
        Route::view('/features/allocated-seating', 'marketing.allocated-seating')->name('marketing.allocated_seating');
        Route::view('/features/vendor-map', 'marketing.vendor-map')->name('marketing.vendor_map');
        Route::view('/features/participants', 'marketing.participants')->name('marketing.participants');
        Route::view('/features/passes', 'marketing.passes')->name('marketing.passes');
        Route::view('/features/check-in', 'marketing.check-in')->name('marketing.check_in');
        Route::view('/features/promo-codes', 'marketing.promo-codes')->name('marketing.promo_codes');
        Route::view('/features/waitlist', 'marketing.waitlist')->name('marketing.waitlist');
        Route::view('/features/registration', 'marketing.registration')->name('marketing.registration');
        Route::view('/features/booking-requests', 'marketing.booking-requests')->name('marketing.booking_requests');
        Route::view('/features/lineup', 'marketing.lineup')->name('marketing.lineup');
        Route::view('/features/installments', 'marketing.installments')->name('marketing.installments');
        Route::view('/features/ai', 'marketing.ai')->name('marketing.ai');
        Route::view('/features/calendar-sync', 'marketing.calendar-sync')->name('marketing.calendar_sync');
        Route::view('/google-calendar', 'marketing.google-calendar')->name('marketing.google_calendar');
        Route::get('/outlook-calendar', [MarketingController::class, 'outlookCalendar'])->name('marketing.outlook_calendar');
        Route::view('/caldav', 'marketing.caldav')->name('marketing.caldav');
        Route::view('/stripe', 'marketing.stripe')->name('marketing.stripe');
        Route::view('/paypal', 'marketing.paypal')->name('marketing.paypal');
        Route::view('/invoiceninja', 'marketing.invoiceninja')->name('marketing.invoiceninja');
        Route::view('/stackapella', 'marketing.stackapella')->name('marketing.stackapella');
        Route::view('/features/analytics', 'marketing.analytics')->name('marketing.analytics');
        Route::view('/features/integrations', 'marketing.integrations')->name('marketing.integrations');
        Route::view('/features/custom-fields', 'marketing.custom-fields')->name('marketing.custom_fields');
        Route::view('/features/custom-labels', 'marketing.custom-labels')->name('marketing.custom_labels');
        Route::view('/features/team-scheduling', 'marketing.team-scheduling')->name('marketing.team_scheduling');
        Route::view('/features/sub-schedules', 'marketing.sub-schedules')->name('marketing.sub_schedules');
        Route::view('/features/online-events', 'marketing.online-events')->name('marketing.online_events');
        Route::get('/open-source', [MarketingController::class, 'openSource'])->name('marketing.open_source');
        Route::view('/features/newsletters', 'marketing.newsletters')->name('marketing.newsletters');
        Route::view('/features/recurring-events', 'marketing.recurring-events')->name('marketing.recurring_events');
        Route::view('/features/embed-calendar', 'marketing.embed-calendar')->name('marketing.embed_calendar');
        Route::view('/features/embed-tickets', 'marketing.embed-tickets')->name('marketing.embed_tickets');
        Route::view('/features/fan-videos', 'marketing.fan-videos')->name('marketing.fan_videos');
        Route::view('/features/polls', 'marketing.polls')->name('marketing.polls');
        Route::view('/features/boost', 'marketing.boost')->name('marketing.boost');
        Route::view('/features/private-events', 'marketing.private-events')->name('marketing.private_events');
        Route::view('/features/event-graphics', 'marketing.event-graphics')->name('marketing.event_graphics');
        Route::view('/features/white-label', 'marketing.white-label')->name('marketing.white_label');
        Route::view('/features/custom-css', 'marketing.custom-css')->name('marketing.custom_css');
        Route::view('/features/custom-domain', 'marketing.custom-domain')->name('marketing.custom_domain');
        Route::view('/features/feedback', 'marketing.feedback')->name('marketing.feedback');
        Route::view('/features/availability', 'marketing.availability')->name('marketing.availability');
        Route::view('/features/appointments', 'marketing.appointments')->name('marketing.appointments');
        Route::view('/features/carpool', 'marketing.carpool')->name('marketing.carpool');
        // Redirects from old feature URLs
        if (! $onTheBaseDomain) {
            Route::get('/wp/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
            Route::get('/wp/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
        }
        Route::get('/ticketing', fn () => redirect()->route('marketing.ticketing', [], 301));
        Route::get('/ai', fn () => redirect()->route('marketing.ai', [], 301));
        Route::get('/calendar-sync', fn () => redirect()->route('marketing.calendar_sync', [], 301));
        if ($onTheBaseDomain) {
            Route::get('/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
        }
        Route::get('/integrations', fn () => redirect()->route('marketing.integrations', [], 301));
        Route::get('/custom-fields', fn () => redirect()->route('marketing.custom_fields', [], 301));
        Route::get('/team-scheduling', fn () => redirect()->route('marketing.team_scheduling', [], 301));
        Route::get('/sub-schedules', fn () => redirect()->route('marketing.sub_schedules', [], 301));
        Route::get('/online-events', fn () => redirect()->route('marketing.online_events', [], 301));
        if ($onTheBaseDomain) {
            Route::get('/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
        }
        Route::get('/recurring-events', fn () => redirect()->route('marketing.recurring_events', [], 301));
        Route::get('/embed-calendar', fn () => redirect()->route('marketing.embed_calendar', [], 301));
        Route::get('/embed-tickets', fn () => redirect()->route('marketing.embed_tickets', [], 301));
        if ($onTheBaseDomain) {
            Route::get('/wp/analytics', fn () => redirect()->route('marketing.analytics', [], 301));
            Route::get('/wp/newsletters', fn () => redirect()->route('marketing.newsletters', [], 301));
        }
        // A /for-* page that earned no search click in 26 weeks is a 301 to the closest page that
        // does and speaks to the same people, or to /use-cases (2026-12-10, the first half of the
        // SEO consolidation; MarketingConsolidationRedirectTest lists them). The page that answers
        // must never be a redirect itself, and the old address is in no sitemap or link.
        Route::get('/for-talent', [MarketingController::class, 'forTalent'])->name('marketing.for_talent');
        Route::view('/for-venues', 'marketing.for-venues')->name('marketing.for_venues');
        Route::view('/for-curators', 'marketing.for-curators')->name('marketing.for_curators');
        Route::get('/for-musicians', fn () => redirect()->route('marketing.for_live_concerts', [], 301));
        Route::view('/for-djs', 'marketing.for-djs')->name('marketing.for_djs');
        Route::view('/for-comedians', 'marketing.for-comedians')->name('marketing.for_comedians');
        Route::view('/for-circus-acrobatics', 'marketing.for-circus-acrobatics')->name('marketing.for_circus_acrobatics');
        Route::view('/for-magicians', 'marketing.for-magicians')->name('marketing.for_magicians');
        Route::view('/for-spoken-word', 'marketing.for-spoken-word')->name('marketing.for_spoken_word');
        Route::view('/for-bars', 'marketing.for-bars')->name('marketing.for_bars');
        Route::view('/for-nightclubs', 'marketing.for-nightclubs')->name('marketing.for_nightclubs');
        Route::view('/for-music-venues', 'marketing.for-music-venues')->name('marketing.for_music_venues');
        Route::view('/for-theaters', 'marketing.for-theaters')->name('marketing.for_theaters');
        Route::get('/for-dance-groups', fn () => redirect()->route('marketing.for_theaters', [], 301));
        Route::get('/for-theater-performers', fn () => redirect()->route('marketing.for_theaters', [], 301));
        Route::get('/for-food-trucks-and-vendors', fn () => redirect()->route('marketing.for_farmers_markets', [], 301));
        Route::view('/for-comedy-clubs', 'marketing.for-comedy-clubs')->name('marketing.for_comedy_clubs');
        Route::view('/for-restaurants', 'marketing.for-restaurants')->name('marketing.for_restaurants');
        Route::view('/for-breweries-and-wineries', 'marketing.for-breweries-and-wineries')->name('marketing.for_breweries_and_wineries');
        Route::view('/for-art-galleries', 'marketing.for-art-galleries')->name('marketing.for_art_galleries');
        Route::view('/for-community-centers', 'marketing.for-community-centers')->name('marketing.for_community_centers');
        Route::view('/for-fitness-and-yoga', 'marketing.for-fitness-and-yoga')->name('marketing.for_fitness_and_yoga');
        Route::get('/for-workshop-instructors', fn () => redirect()->route('marketing.use_cases', [], 301));
        Route::get('/for-visual-artists', fn () => redirect()->route('marketing.for_art_galleries', [], 301));
        Route::view('/for-farmers-markets', 'marketing.for-farmers-markets')->name('marketing.for_farmers_markets');
        Route::view('/for-craft-fairs', 'marketing.for-craft-fairs')->name('marketing.for_craft_fairs');
        Route::view('/for-flea-markets', 'marketing.for-flea-markets')->name('marketing.for_flea_markets');
        Route::view('/for-conferences-and-expos', 'marketing.for-conferences-and-expos')->name('marketing.for_conferences_and_expos');
        Route::view('/for-hotels-and-resorts', 'marketing.for-hotels-and-resorts')->name('marketing.for_hotels_and_resorts');
        Route::view('/for-libraries', 'marketing.for-libraries')->name('marketing.for_libraries');
        Route::view('/for-churches', 'marketing.for-churches')->name('marketing.for_churches');
        Route::get('/for-schools', fn () => redirect()->route('marketing.use_cases', [], 301));
        Route::view('/for-nonprofits', 'marketing.for-nonprofits')->name('marketing.for_nonprofits');
        Route::view('/for-festivals', 'marketing.for-festivals')->name('marketing.for_festivals');
        Route::get('/for-sports-leagues', fn () => redirect()->route('marketing.use_cases', [], 301));
        Route::get('/for-museums', fn () => redirect()->route('marketing.for_art_galleries', [], 301));
        Route::get('/for-meetup-groups', fn () => redirect()->route('marketing.use_cases', [], 301));
        Route::view('/community-event-calendar', 'marketing.community-event-calendar')->name('marketing.community_event_calendar');
        Route::view('/wordpress-event-calendar', 'marketing.wordpress-event-calendar')->name('marketing.wordpress_event_calendar');
        Route::view('/event-landing-page', 'marketing.event-landing-page')->name('marketing.event_landing_page');
        Route::view('/for-webinars', 'marketing.for-webinars')->name('marketing.for_webinars');
        Route::view('/for-live-concerts', 'marketing.for-live-concerts')->name('marketing.for_live_concerts');
        Route::view('/for-online-classes', 'marketing.for-online-classes')->name('marketing.for_online_classes');
        Route::view('/for-virtual-conferences', 'marketing.for-virtual-conferences')->name('marketing.for_virtual_conferences');
        Route::view('/for-live-qa-sessions', 'marketing.for-live-qa-sessions')->name('marketing.for_live_qa_sessions');
        Route::get('/for-watch-parties', fn () => redirect()->route('marketing.for_bars', [], 301));
        Route::view('/for-ai-agents', 'marketing.for-ai-agents')->name('marketing.for_ai_agents');
        Route::view('/use-cases', 'marketing.daylight.usecases')->name('marketing.use_cases');
        Route::get('/compare', [ComparisonController::class, 'index'])->name('marketing.compare');
        Route::view('/ticket-fee-calculator', 'marketing.ticket-fee-calculator')->name('marketing.ticket_fee_calculator');
        Route::view('/event-agenda-maker', 'marketing.event-agenda-maker')->name('marketing.event_agenda_maker');
        // Its "Publish as a live event" (ToolHandoffController::publishAgenda()). Posted by the cached page,
        // which has no token to send, so CSRF-exempt and in CacheableMarketingResponse::STATELESS_ROUTES;
        // named outside marketing.* so it is never marked public. Its own limit is per visitor
        // (PageView::clientIp()), which the throttle middleware's $request->ip() is not on hosted.
        Route::post('/event-agenda-maker/publish', [ToolHandoffController::class, 'publishAgenda'])
            ->name('agenda_maker.publish')
            ->withoutMiddleware(ValidateCsrfToken::class);
        // The hub of the free tools above and those to come (config/marketing_tools.php).
        Route::view('/tools', 'marketing.tools')->name('marketing.tools');
        Route::view('/add-to-calendar-generator', 'marketing.add-to-calendar-generator')->name('marketing.add_to_calendar_generator');
        Route::view('/seating-chart-maker', 'marketing.seating-chart-maker')->name('marketing.seating_chart_maker');
        Route::view('/event-flyer-maker', 'marketing.event-flyer-maker')->name('marketing.event_flyer_maker');
        // Its "Publish as a live event" (ToolHandoffController::publishFlyer()), on the same terms as
        // the agenda maker's above: the flyer's details and the flyer as a picture.
        Route::post('/event-flyer-maker/publish', [ToolHandoffController::class, 'publishFlyer'])
            ->name('flyer_maker.publish')
            ->withoutMiddleware(ValidateCsrfToken::class);
        // "Drop your flyer here" on the homepage (HomeFlyerController), on the same terms: reading one
        // keeps nothing, and keeping one is the button that makes the page real.
        Route::post('/flyer/read', [HomeFlyerController::class, 'read'])->name('home_flyer.read')->withoutMiddleware(ValidateCsrfToken::class);
        Route::post('/flyer/keep', [HomeFlyerController::class, 'keep'])->name('home_flyer.keep')->withoutMiddleware(ValidateCsrfToken::class);
        // "Describe it" on the homepage (SetupRequestController), on the same terms.
        Route::post('/describe/send', [SetupRequestController::class, 'send'])->name('setup.send')->withoutMiddleware(ValidateCsrfToken::class);
        // A comparison or replacement page with no click in 26 weeks is a 301 to its hub, /compare
        // or /replace, which still sets that competitor or tool beside the app (2026-12-10).
        Route::get('/eventbrite-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'eventbrite')->name('marketing.compare_eventbrite');
        Route::view('/switch-from-eventbrite', 'marketing.switch-from-eventbrite')->name('marketing.switch_from_eventbrite');
        Route::get('/luma-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'luma')->name('marketing.compare_luma');
        Route::get('/ticket-tailor-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'ticket-tailor')->name('marketing.compare_ticket_tailor');
        Route::get('/google-calendar-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'google-calendar')->name('marketing.compare_google_calendar');
        Route::get('/meetup-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'meetup')->name('marketing.compare_meetup');
        Route::get('/dice-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'dice')->name('marketing.compare_dice');
        Route::get('/brown-paper-tickets-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'brown-paper-tickets')->name('marketing.compare_brown_paper_tickets');
        Route::get('/splash-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'splash')->name('marketing.compare_splash');
        Route::get('/sched-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'sched')->name('marketing.compare_sched');
        Route::get('/whova-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'whova')->name('marketing.compare_whova');
        Route::get('/accelevents-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'accelevents')->name('marketing.compare_accelevents');
        Route::get('/tito-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'tito')->name('marketing.compare_tito');
        Route::get('/addevent-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'addevent')->name('marketing.compare_addevent');
        Route::get('/pretix-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'pretix')->name('marketing.compare_pretix');
        Route::get('/humanitix-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'humanitix')->name('marketing.compare_humanitix');
        Route::get('/eventzilla-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'eventzilla')->name('marketing.compare_eventzilla');
        Route::get('/timely-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/the-events-calendar-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/bandsintown-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/posh-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/partiful-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/facebook-events-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/zeffy-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/tockify-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/hi-events-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'hi-events')->name('marketing.compare_hi_events');
        Route::get('/mobilizon-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/ticketleap-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/songkick-alternative', [ComparisonController::class, 'competitor'])->defaults('competitor', 'songkick')->name('marketing.compare_songkick');
        Route::get('/allevents-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/universe-alternative', fn () => redirect()->route('marketing.compare', [], 301));
        Route::view('/replace', 'marketing.replace')->name('marketing.replace');
        Route::get('/google-forms-replacement', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/mailchimp-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'mailchimp')->name('marketing.replace_mailchimp');
        Route::get('/canva-replacement', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/linktree-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'linktree')->name('marketing.replace_linktree');
        Route::get('/google-sheets-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'google-sheets')->name('marketing.replace_google_sheets');
        Route::get('/calendly-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'calendly')->name('marketing.replace_calendly');
        Route::get('/surveymonkey-replacement', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/doodle-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'doodle')->name('marketing.replace_doodle');
        Route::get('/qr-code-generator-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'qr-code-generators')->name('marketing.replace_qr_code_generators');
        Route::get('/squarespace-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'squarespace')->name('marketing.replace_squarespace');
        Route::get('/notion-replacement', [ComparisonController::class, 'tool'])->defaults('tool', 'notion')->name('marketing.replace_notion');
        Route::get('/trello-replacement', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/convertkit-replacement', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
        Route::get('/excel-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/wix-replacement', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
        Route::get('/asana-replacement', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/airtable-replacement', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/wordpress-replacement', fn () => redirect()->route('marketing.compare', [], 301));
        Route::get('/google-forms-alternative', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/mailchimp-alternative', fn () => redirect()->route('marketing.replace_mailchimp', [], 301));
        Route::get('/canva-alternative', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/linktree-alternative', fn () => redirect()->route('marketing.replace_linktree', [], 301));
        Route::get('/google-sheets-alternative', fn () => redirect()->route('marketing.replace_google_sheets', [], 301));
        Route::get('/calendly-alternative', fn () => redirect()->route('marketing.replace_calendly', [], 301));
        Route::get('/surveymonkey-alternative', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/doodle-alternative', fn () => redirect()->route('marketing.replace_doodle', [], 301));
        Route::get('/qr-code-generator-alternative', fn () => redirect()->route('marketing.replace_qr_code_generators', [], 301));
        Route::get('/squarespace-alternative', fn () => redirect()->route('marketing.replace_squarespace', [], 301));
        Route::get('/notion-alternative', fn () => redirect()->route('marketing.replace_notion', [], 301));
        Route::get('/trello-alternative', fn () => redirect()->route('marketing.replace', [], 301));
        Route::get('/contact', [MarketingController::class, 'contact'])->name('marketing.contact');
        // The legal documents go through LegalController because an operator can replace
        // any of them from /admin/legal; it falls back to the bundled marketing page.
        Route::get('/privacy', [LegalController::class, 'show'])->defaults('type', 'privacy')->name('marketing.privacy');
        Route::view('/accessibility', 'marketing.accessibility')->name('marketing.accessibility');
        Route::get('/terms-of-service', [LegalController::class, 'show'])->defaults('type', 'terms')->name('marketing.terms');
        Route::get('/cookie-policy', [LegalController::class, 'show'])->defaults('type', 'cookies')->name('marketing.cookie_policy');
        Route::view('/self-hosting-terms-of-service', 'marketing.self-hosting-terms')->name('marketing.self_hosting_terms');
        Route::get('/selfhost', [MarketingController::class, 'selfHost'])->name('marketing.selfhost');
        Route::get('/self-host-event-schedule', fn () => redirect()->route('marketing.selfhost', [], 301));
        Route::get('/self-host-event-schedule/', fn () => redirect()->route('marketing.selfhost', [], 301));
        Route::get('/saas', [MarketingController::class, 'saas'])->name('marketing.saas');
        // No search index handed to the page: the search box fetches the cached
        // /docs/search-index.json instead of having 364 rows inlined.
        Route::view('/docs', 'marketing.daylight.docs')->name('marketing.docs');
        // Fetched lazily by the docs search on first focus. Kept under /docs/ so the
        // {subdomain} negative lookaheads already exclude it.
        Route::get('/docs/search-index.json', [DocsController::class, 'searchIndex'])->name('marketing.docs.search_index');
        // User Guide (at root level)
        Route::view('/docs/getting-started', 'marketing.docs.getting-started')->name('marketing.docs.getting_started');
        Route::get('/docs/creating-schedules', [DocsController::class, 'creatingSchedules'])->name('marketing.docs.creating_schedules');
        Route::redirect('/docs/schedule-basics', '/docs/creating-schedules', 301)->name('marketing.docs.schedule_basics');
        Route::view('/docs/schedule-styling', 'marketing.docs.schedule-styling')->name('marketing.docs.schedule_styling');
        Route::view('/docs/managing-schedules', 'marketing.docs.managing-schedules')->name('marketing.docs.managing_schedules');
        Route::view('/docs/creating-events', 'marketing.docs.creating-events')->name('marketing.docs.creating_events');
        Route::view('/docs/sharing', 'marketing.docs.sharing')->name('marketing.docs.sharing');
        Route::view('/docs/tickets', 'marketing.docs.tickets')->name('marketing.docs.tickets');
        Route::view('/docs/subscriptions', 'marketing.docs.subscriptions')->name('marketing.docs.subscriptions');
        Route::view('/docs/gift-cards', 'marketing.docs.gift-cards')->name('marketing.docs.gift_cards');
        Route::view('/docs/allocated-seating', 'marketing.docs.allocated-seating')->name('marketing.docs.allocated_seating');
        Route::view('/docs/vendor-maps', 'marketing.docs.vendor-maps')->name('marketing.docs.vendor_maps');
        Route::view('/docs/appointments', 'marketing.docs.appointments')->name('marketing.docs.appointments');
        Route::get('/docs/event-graphics', [DocsController::class, 'eventGraphics'])->name('marketing.docs.event_graphics');
        Route::view('/docs/newsletters', 'marketing.docs.newsletters')->name('marketing.docs.newsletters');
        Route::view('/docs/analytics', 'marketing.docs.analytics')->name('marketing.docs.analytics');
        Route::view('/docs/account-settings', 'marketing.docs.account-settings')->name('marketing.docs.account_settings');
        Route::redirect('/docs/availability', '/docs/managing-schedules#availability', 301)->name('marketing.docs.availability');
        Route::view('/docs/boost', 'marketing.docs.boost')->name('marketing.docs.boost');
        Route::view('/docs/ai-import', 'marketing.docs.ai-import')->name('marketing.docs.ai_import');
        Route::view('/docs/scan-agenda', 'marketing.docs.scan-agenda')->name('marketing.docs.scan_agenda');
        Route::view('/docs/referral-program', 'marketing.docs.referral-program')->name('marketing.docs.referral_program');
        Route::get('/docs/fan-content', fn () => redirect('/docs/creating-events#fan-content', 301))->name('marketing.docs.fan_content');
        Route::get('/docs/polls', fn () => redirect('/docs/creating-events#polls', 301))->name('marketing.docs.polls');
        // Selfhost section
        Route::view('/docs/selfhost', 'marketing.docs.selfhost.index')->name('marketing.docs.selfhost');
        Route::view('/docs/selfhost/installation', 'marketing.docs.selfhost.installation')->name('marketing.docs.selfhost.installation');
        Route::view('/docs/selfhost/docker', 'marketing.docs.selfhost.docker')->name('marketing.docs.selfhost.docker');
        Route::view('/docs/selfhost/synology', 'marketing.docs.selfhost.synology')->name('marketing.docs.selfhost.synology');
        Route::view('/docs/selfhost/stripe', 'marketing.docs.selfhost.stripe')->name('marketing.docs.selfhost.stripe');
        Route::view('/docs/selfhost/google-calendar', 'marketing.docs.selfhost.google-calendar')->name('marketing.docs.selfhost.google_calendar');
        Route::view('/docs/selfhost/google-wallet', 'marketing.docs.selfhost.google-wallet')->name('marketing.docs.selfhost.google_wallet');
        Route::view('/docs/selfhost/apple-wallet', 'marketing.docs.selfhost.apple-wallet')->name('marketing.docs.selfhost.apple_wallet');
        Route::view('/docs/selfhost/microsoft-calendar', 'marketing.docs.selfhost.microsoft-calendar')->name('marketing.docs.selfhost.microsoft_calendar');
        Route::view('/docs/selfhost/boost', 'marketing.docs.selfhost.boost')->name('marketing.docs.selfhost.boost');
        Route::view('/docs/selfhost/admin', 'marketing.docs.selfhost.admin')->name('marketing.docs.selfhost.admin');
        Route::view('/docs/selfhost/email', 'marketing.docs.selfhost.email')->name('marketing.docs.selfhost.email');
        Route::view('/docs/selfhost/ai', 'marketing.docs.selfhost.ai')->name('marketing.docs.selfhost.ai');
        Route::view('/docs/selfhost/accessibility', 'marketing.docs.selfhost.accessibility')->name('marketing.docs.selfhost.accessibility');
        // SaaS section
        Route::view('/docs/saas', 'marketing.docs.saas.setup')->name('marketing.docs.saas.setup');
        Route::view('/docs/saas/custom-domains', 'marketing.docs.saas.custom-domains')->name('marketing.docs.saas.custom_domains');
        Route::view('/docs/saas/twilio', 'marketing.docs.saas.twilio')->name('marketing.docs.saas.twilio');
        Route::view('/docs/saas/facebook-login', 'marketing.docs.saas.facebook-login')->name('marketing.docs.saas.facebook_login');
        // Mirrored in both docs trees, because federation is available to any install but the nexus,
        // single-tenant selfhost and selfhosted SaaS alike. The two pages share one body partial.
        Route::view('/docs/saas/federation', 'marketing.docs.saas.federation')->name('marketing.docs.saas.federation');
        Route::view('/docs/saas/monetization', 'marketing.docs.saas.monetization')->name('marketing.docs.saas.monetization');
        Route::view('/docs/selfhost/federation', 'marketing.docs.selfhost.federation')->name('marketing.docs.selfhost.federation');
        // Developer section
        Route::view('/docs/developer/api', 'marketing.docs.developer.api')->name('marketing.docs.developer.api');
        Route::view('/docs/developer/webhooks', 'marketing.docs.developer.webhooks')->name('marketing.docs.developer.webhooks');
        // Redirects from old URLs to new URLs
        Route::get('/docs/installation', fn () => redirect()->route('marketing.docs.selfhost.installation', [], 301));
        Route::get('/docs/saas/setup', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
        Route::get('/docs/selfhost/saas', fn () => redirect()->route('marketing.docs.saas.setup', [], 301));
        Route::get('/docs/stripe', fn () => redirect()->route('marketing.docs.selfhost.stripe', [], 301));
        Route::get('/docs/google-calendar', fn () => redirect()->route('marketing.docs.selfhost.google_calendar', [], 301));
        Route::get('/docs/api', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
        Route::get('/docs/developer', fn () => redirect()->route('marketing.docs.developer.api', [], 301));
    };

    if (config('app.is_testing')) {
        $marketingPages();
    } else {
        // Nexus mode: show marketing pages at root URLs on the base domain
        // (_base_domain() resolves to eventschedule.com on the real instance, and to the
        // operator's own domain on a white-label nexus install).
        Route::domain(_base_domain())->group($marketingPages);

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
            Route::get('/for-musicians', fn () => redirect('https://'._base_domain().'/for-live-concerts', 301));
            Route::get('/for-djs', fn () => redirect('https://'._base_domain().'/for-djs', 301));
            Route::get('/for-comedians', fn () => redirect('https://'._base_domain().'/for-comedians', 301));
            Route::get('/for-circus-acrobatics', fn () => redirect('https://'._base_domain().'/for-circus-acrobatics', 301));
            Route::get('/for-magicians', fn () => redirect('https://'._base_domain().'/for-magicians', 301));
            Route::get('/for-spoken-word', fn () => redirect('https://'._base_domain().'/for-spoken-word', 301));
            Route::get('/for-bars', fn () => redirect('https://'._base_domain().'/for-bars', 301));
            Route::get('/for-nightclubs', fn () => redirect('https://'._base_domain().'/for-nightclubs', 301));
            Route::get('/for-music-venues', fn () => redirect('https://'._base_domain().'/for-music-venues', 301));
            Route::get('/for-theaters', fn () => redirect('https://'._base_domain().'/for-theaters', 301));
            Route::get('/for-dance-groups', fn () => redirect('https://'._base_domain().'/for-theaters', 301));
            Route::get('/for-theater-performers', fn () => redirect('https://'._base_domain().'/for-theaters', 301));
            Route::get('/for-food-trucks-and-vendors', fn () => redirect('https://'._base_domain().'/for-farmers-markets', 301));
            Route::get('/for-comedy-clubs', fn () => redirect('https://'._base_domain().'/for-comedy-clubs', 301));
            Route::get('/for-restaurants', fn () => redirect('https://'._base_domain().'/for-restaurants', 301));
            Route::get('/for-breweries-and-wineries', fn () => redirect('https://'._base_domain().'/for-breweries-and-wineries', 301));
            Route::get('/for-art-galleries', fn () => redirect('https://'._base_domain().'/for-art-galleries', 301));
            Route::get('/for-community-centers', fn () => redirect('https://'._base_domain().'/for-community-centers', 301));
            Route::get('/for-fitness-and-yoga', fn () => redirect('https://'._base_domain().'/for-fitness-and-yoga', 301));
            Route::get('/for-workshop-instructors', fn () => redirect('https://'._base_domain().'/use-cases', 301));
            Route::get('/for-visual-artists', fn () => redirect('https://'._base_domain().'/for-art-galleries', 301));
            Route::get('/for-farmers-markets', fn () => redirect('https://'._base_domain().'/for-farmers-markets', 301));
            Route::get('/for-craft-fairs', fn () => redirect('https://'._base_domain().'/for-craft-fairs', 301));
            Route::get('/for-flea-markets', fn () => redirect('https://'._base_domain().'/for-flea-markets', 301));
            Route::get('/for-conferences-and-expos', fn () => redirect('https://'._base_domain().'/for-conferences-and-expos', 301));
            Route::get('/for-hotels-and-resorts', fn () => redirect('https://'._base_domain().'/for-hotels-and-resorts', 301));
            Route::get('/for-libraries', fn () => redirect('https://'._base_domain().'/for-libraries', 301));
            Route::get('/for-churches', fn () => redirect('https://'._base_domain().'/for-churches', 301));
            Route::get('/for-schools', fn () => redirect('https://'._base_domain().'/use-cases', 301));
            Route::get('/for-nonprofits', fn () => redirect('https://'._base_domain().'/for-nonprofits', 301));
            Route::get('/for-festivals', fn () => redirect('https://'._base_domain().'/for-festivals', 301));
            Route::get('/for-sports-leagues', fn () => redirect('https://'._base_domain().'/use-cases', 301));
            Route::get('/for-museums', fn () => redirect('https://'._base_domain().'/for-art-galleries', 301));
            Route::get('/for-meetup-groups', fn () => redirect('https://'._base_domain().'/use-cases', 301));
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
            Route::get('/for-watch-parties', fn () => redirect('https://'._base_domain().'/for-bars', 301));
            Route::get('/for-ai-agents', fn () => redirect('https://'._base_domain().'/for-ai-agents', 301));
            Route::get('/use-cases', fn () => redirect('https://'._base_domain().'/use-cases', 301));
            Route::get('/compare', fn () => redirect('https://'._base_domain().'/compare', 301));
            Route::get('/ticket-fee-calculator', fn () => redirect('https://'._base_domain().'/ticket-fee-calculator', 301));
            Route::get('/event-agenda-maker', fn () => redirect('https://'._base_domain().'/event-agenda-maker', 301));
            Route::get('/tools', fn () => redirect('https://'._base_domain().'/tools', 301));
            Route::get('/add-to-calendar-generator', fn () => redirect('https://'._base_domain().'/add-to-calendar-generator', 301));
            Route::get('/seating-chart-maker', fn () => redirect('https://'._base_domain().'/seating-chart-maker', 301));
            Route::get('/event-flyer-maker', fn () => redirect('https://'._base_domain().'/event-flyer-maker', 301));
            Route::get('/eventbrite-alternative', fn () => redirect('https://'._base_domain().'/eventbrite-alternative', 301));
            Route::get('/luma-alternative', fn () => redirect('https://'._base_domain().'/luma-alternative', 301));
            Route::get('/ticket-tailor-alternative', fn () => redirect('https://'._base_domain().'/ticket-tailor-alternative', 301));
            Route::get('/google-calendar-alternative', fn () => redirect('https://'._base_domain().'/google-calendar-alternative', 301));
            Route::get('/meetup-alternative', fn () => redirect('https://'._base_domain().'/meetup-alternative', 301));
            Route::get('/dice-alternative', fn () => redirect('https://'._base_domain().'/dice-alternative', 301));
            Route::get('/brown-paper-tickets-alternative', fn () => redirect('https://'._base_domain().'/brown-paper-tickets-alternative', 301));
            Route::get('/splash-alternative', fn () => redirect('https://'._base_domain().'/splash-alternative', 301));
            Route::get('/ticketleap-alternative', fn () => redirect('https://'._base_domain().'/compare', 301));
            Route::get('/songkick-alternative', fn () => redirect('https://'._base_domain().'/songkick-alternative', 301));
            Route::get('/allevents-alternative', fn () => redirect('https://'._base_domain().'/compare', 301));
            Route::get('/universe-alternative', fn () => redirect('https://'._base_domain().'/compare', 301));
            Route::get('/replace', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/google-forms-replacement', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/mailchimp-replacement', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/canva-replacement', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/linktree-replacement', fn () => redirect('https://'._base_domain().'/linktree-replacement', 301));
            Route::get('/google-sheets-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/calendly-replacement', fn () => redirect('https://'._base_domain().'/calendly-replacement', 301));
            Route::get('/surveymonkey-replacement', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/doodle-replacement', fn () => redirect('https://'._base_domain().'/doodle-replacement', 301));
            Route::get('/qr-code-generator-replacement', fn () => redirect('https://'._base_domain().'/qr-code-generator-replacement', 301));
            Route::get('/squarespace-replacement', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/notion-replacement', fn () => redirect('https://'._base_domain().'/notion-replacement', 301));
            Route::get('/trello-replacement', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/convertkit-replacement', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/excel-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/wix-replacement', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/asana-replacement', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/airtable-replacement', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/wordpress-replacement', fn () => redirect('https://'._base_domain().'/compare', 301));
            Route::get('/google-forms-alternative', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/mailchimp-alternative', fn () => redirect('https://'._base_domain().'/mailchimp-replacement', 301));
            Route::get('/canva-alternative', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/linktree-alternative', fn () => redirect('https://'._base_domain().'/linktree-replacement', 301));
            Route::get('/google-sheets-alternative', fn () => redirect('https://'._base_domain().'/google-sheets-replacement', 301));
            Route::get('/calendly-alternative', fn () => redirect('https://'._base_domain().'/calendly-replacement', 301));
            Route::get('/surveymonkey-alternative', fn () => redirect('https://'._base_domain().'/replace', 301));
            Route::get('/doodle-alternative', fn () => redirect('https://'._base_domain().'/doodle-replacement', 301));
            Route::get('/qr-code-generator-alternative', fn () => redirect('https://'._base_domain().'/qr-code-generator-replacement', 301));
            Route::get('/squarespace-alternative', fn () => redirect('https://'._base_domain().'/squarespace-replacement', 301));
            Route::get('/notion-alternative', fn () => redirect('https://'._base_domain().'/notion-replacement', 301));
            Route::get('/trello-alternative', fn () => redirect('https://'._base_domain().'/replace', 301));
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
            Route::get('/docs/availability', fn () => redirect('https://'._base_domain().'/docs/managing-schedules#availability', 301));
            Route::get('/docs/boost', fn () => redirect('https://'._base_domain().'/docs/boost', 301));
            Route::get('/docs/ai-import', fn () => redirect('https://'._base_domain().'/docs/ai-import', 301));
            Route::get('/docs/scan-agenda', fn () => redirect('https://'._base_domain().'/docs/scan-agenda', 301));
            Route::get('/docs/fan-content', fn () => redirect('https://'._base_domain().'/docs/creating-events#fan-content', 301));
            Route::get('/docs/polls', fn () => redirect('https://'._base_domain().'/docs/creating-events#polls', 301));
            // Selfhost section
            Route::get('/docs/selfhost', fn () => redirect('https://'._base_domain().'/docs/selfhost', 301));
            Route::get('/docs/selfhost/installation', fn () => redirect('https://'._base_domain().'/docs/selfhost/installation', 301));
            Route::get('/docs/selfhost/docker', fn () => redirect('https://'._base_domain().'/docs/selfhost/docker', 301));
            Route::get('/docs/selfhost/synology', fn () => redirect('https://'._base_domain().'/docs/selfhost/synology', 301));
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

    // Where the address a free tool's publish hands back leads, on the app
    // (ToolHandoffController::start()): the event form for a signed-in person, sign-up for anybody
    // else. Domain-less like the app's own routes, and moved to app.* by app_subdomain. It changes
    // nothing but where the browser goes next. The tools are the nexus's alone, so is this. One
    // address per tool, so a token that has expired still knows which tool to send a visitor back to.
    Route::get('/agenda-maker/start/{token}', [ToolHandoffController::class, 'start'])
        ->name('agenda_maker.start')
        ->defaults('kind', 'agenda')
        ->middleware(['app_subdomain', 'throttle:60,1,agenda_maker_start'])
        ->where('token', '[A-Za-z0-9]{40}');
    Route::get('/flyer-maker/start/{token}', [ToolHandoffController::class, 'start'])
        ->name('flyer_maker.start')
        ->defaults('kind', 'flyer')
        ->middleware(['app_subdomain', 'throttle:60,1,flyer_maker_start'])
        ->where('token', '[A-Za-z0-9]{40}');
    // The flyer a hand-off is waiting with, shown on the event form it filled (FlyerHandoff).
    Route::get('/flyer-maker/image/{token}', [ToolHandoffController::class, 'flyerImage'])
        ->name('flyer_maker.image')
        ->middleware(['app_subdomain', 'auth', 'throttle:120,1,flyer_maker_image'])
        ->where('token', '[A-Za-z0-9]{40}');

    // What became of a request sent from "Describe it" (SetupRequestController): its page, found by
    // the secret in the address, and what can be done on it. On the app's host, where the visitor is
    // signed in once their address is confirmed.
    Route::prefix('/setup/{secret}')->name('setup.')->where(['secret' => '[A-Za-z0-9]{40}'])->middleware('app_subdomain')->group(function () {
        Route::get('/', [SetupRequestController::class, 'show'])->name('show')->middleware('throttle:120,1,setup_show');
        Route::get('/picture/{picture}', [SetupRequestController::class, 'picture'])->name('picture')->where('picture', 'p[0-9]{1,2}')->middleware('throttle:240,1,setup_picture');
        Route::post('/confirm', [SetupRequestController::class, 'confirm'])->name('confirm')->middleware('throttle:60,1,setup_confirm');
        Route::post('/again', [SetupRequestController::class, 'again'])->name('again')->middleware('throttle:60,1,setup_again');
        Route::get('/now', [SetupProgressController::class, 'now'])->name('now')->middleware('throttle:240,1,setup_now');
        Route::post('/live', [SetupProgressController::class, 'live'])->name('live')->middleware('throttle:60,1,setup_live');
        Route::post('/change', [SetupProgressController::class, 'change'])->name('change')->middleware('throttle:60,1,setup_change');
        Route::post('/undo', [SetupProgressController::class, 'undo'])->name('undo')->middleware('throttle:60,1,setup_undo');
        Route::post('/tell', [SetupProgressController::class, 'tell'])->name('tell')->middleware('throttle:60,1,setup_tell');
        // Through the sign-in page and back, for an account that does not come in with a mailed code.
        Route::get('/sign-in', [SetupRequestController::class, 'signIn'])->name('sign_in')->middleware('auth');
    });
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
    Route::get('/event-agenda-maker', fn () => redirect()->route('home'));
    Route::get('/tools', fn () => redirect()->route('home'));
    Route::get('/add-to-calendar-generator', fn () => redirect()->route('home'));
    Route::get('/seating-chart-maker', fn () => redirect()->route('home'));
    Route::get('/event-flyer-maker', fn () => redirect()->route('home'));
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
    // Subdomains::cleanSubdomain() reserves them, but only when app.hosted is true, so it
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
    Route::get('/docs/selfhost/synology', fn () => redirect()->route('home'))->name('marketing.docs.selfhost.synology');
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
