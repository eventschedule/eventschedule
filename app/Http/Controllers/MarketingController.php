<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TrackMarketingVisit;
use App\Models\Event;
use App\Models\PageView;
use App\Services\Docs\DocsUtils;
use App\Services\Marketing\ComparisonData;
use App\Services\Marketing\DiscoveryWalls;
use App\Services\Marketing\DocSearchIndex;
use App\Services\Marketing\ExampleSchedules;
use App\Services\Marketing\GitHubUtils;
use App\Services\Marketing\HeroExperiment;
use App\Services\Marketing\HomeQuotes;
use App\Services\Marketing\PlanFigures;
use App\Services\Marketing\ReplacementData;
use App\Services\Marketing\TicketFees;
use App\Services\Schedules\ScheduleCustomFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class MarketingController extends Controller
{
    use PlanFigures;

    /**
     * Home page
     */
    public function index()
    {
        return view('marketing.index', [
            'personas' => $this->getPersonas(),
            'steps' => $this->getSteps(),
            'discoverEvents' => DiscoveryWalls::home(),
            'hero' => HeroExperiment::forPage(),
            // The operator's quotes, nexus only: the homepage elsewhere is a selfhost's own.
            'homeQuotes' => config('app.is_nexus') ? HomeQuotes::forPage() : [],
        ]);
    }

    /**
     * Features page
     */
    public function features()
    {
        return view('marketing.features');
    }

    /**
     * Pricing page
     */
    public function pricing()
    {
        return view('marketing.pricing');
    }

    /**
     * Referral Program docs page
     */
    public function docsReferralProgram()
    {
        return view('marketing.docs.referral-program');
    }

    public function about()
    {
        return view('marketing.about', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * FAQ page
     */
    public function faq()
    {
        return view('marketing.faq');
    }

    /**
     * Why Create Account page
     */
    public function whyCreateAccount(Request $request)
    {
        if ($request->has('lang') && is_valid_language_code($request->lang)) {
            app()->setLocale($request->lang);
        }

        return view('marketing.why-create-account');
    }

    /**
     * Ticketing page
     */
    public function ticketing()
    {
        return view('marketing.ticketing', [
            'ticketFeatures' => $this->getTicketFeatures(),
        ]);
    }

    /**
     * AI features page
     */
    public function ai()
    {
        return view('marketing.ai');
    }

    /**
     * Calendar Sync page
     */
    public function calendarSync()
    {
        return view('marketing.calendar-sync');
    }

    /**
     * Google Calendar page
     */
    public function googleCalendar()
    {
        return view('marketing.google-calendar');
    }

    /**
     * Outlook / Microsoft Calendar page
     */
    public function outlookCalendar()
    {
        // The page is the integration's own pitch: with no Azure app on this install there is
        // nothing to sell, so it sends the visitor to the calendar sync page (a 302, not a 301:
        // the page comes back the day the keys are set). The sitemap leaves it out the same way.
        if (! outlook_sync_enabled()) {
            return redirect(url('/features/calendar-sync'));
        }

        return view('marketing.outlook-calendar');
    }

    /**
     * Gift Cards page
     */
    public function giftCards()
    {
        return view('marketing.gift-cards');
    }

    /**
     * Allocated Seating page
     */
    public function allocatedSeating()
    {
        return view('marketing.allocated-seating');
    }

    /**
     * Vendor Map page (markets, fairs, expos)
     */
    public function vendorMap()
    {
        return view('marketing.vendor-map');
    }

    /**
     * Participants: a schedule's booking details for the people on its events
     */
    public function participants()
    {
        return view('marketing.participants');
    }

    /**
     * Passes & Subscriptions page
     */
    public function passes()
    {
        return view('marketing.passes');
    }

    /**
     * Check-in Dashboard page
     */
    public function checkIn()
    {
        return view('marketing.check-in');
    }

    /**
     * PayPal page
     */
    public function paypal()
    {
        return view('marketing.paypal');
    }

    /**
     * Promo Codes & Add-ons page
     */
    public function promoCodes()
    {
        return view('marketing.promo-codes');
    }

    /**
     * Ticket Waitlist page
     */
    public function waitlist()
    {
        return view('marketing.waitlist');
    }

    /**
     * Free Event Registration and RSVP page
     */
    public function registration()
    {
        return view('marketing.registration');
    }

    /**
     * Booking Request Form page
     */
    public function bookingRequests()
    {
        return view('marketing.booking-requests');
    }

    /**
     * Event Lineup page: the lineup, pages for the acts listed, the logo wall and sponsors
     */
    public function lineup()
    {
        return view('marketing.lineup');
    }

    /**
     * Community Event Calendar page
     */
    public function communityEventCalendar()
    {
        return view('marketing.community-event-calendar');
    }

    /**
     * Event Landing Page page
     */
    public function eventLandingPage()
    {
        return view('marketing.event-landing-page');
    }

    /**
     * WordPress Event Calendar page
     */
    public function wordpressEventCalendar()
    {
        return view('marketing.wordpress-event-calendar');
    }

    /**
     * Installment Payments page
     */
    public function installments()
    {
        return view('marketing.installments');
    }

    /**
     * Move from Eventbrite page
     */
    public function switchFromEventbrite()
    {
        return view('marketing.switch-from-eventbrite');
    }

    /**
     * CalDAV page
     */
    public function caldav()
    {
        return view('marketing.caldav');
    }

    /**
     * Stripe page
     */
    public function stripe()
    {
        return view('marketing.stripe');
    }

    /**
     * Invoice Ninja page
     */
    public function invoiceninja()
    {
        return view('marketing.invoiceninja');
    }

    /**
     * Stackapella page: Event Schedule beside Stackapella, for voice teachers and choirs
     */
    public function stackapella()
    {
        return view('marketing.stackapella');
    }

    /**
     * Analytics page
     */
    public function analytics()
    {
        return view('marketing.analytics');
    }

    /**
     * Newsletters page
     */
    public function newsletters()
    {
        return view('marketing.newsletters');
    }

    /**
     * Recurring Events page
     */
    public function recurringEvents()
    {
        return view('marketing.recurring-events');
    }

    /**
     * Fan Videos page
     */
    public function fanVideos()
    {
        return view('marketing.fan-videos');
    }

    public function polls()
    {
        return view('marketing.polls');
    }

    /**
     * Boost page
     */
    public function boost()
    {
        return view('marketing.boost');
    }

    /**
     * Private Events page
     */
    public function privateEvents()
    {
        return view('marketing.private-events');
    }

    /**
     * Event Graphics page
     */
    public function eventGraphics()
    {
        return view('marketing.event-graphics');
    }

    /**
     * Embed Calendar page
     */
    public function embedCalendar()
    {
        return view('marketing.embed-calendar');
    }

    /**
     * Embed Tickets page
     */
    public function embedTickets()
    {
        return view('marketing.embed-tickets');
    }

    /**
     * White Label page
     */
    public function whiteLabel()
    {
        return view('marketing.white-label');
    }

    /**
     * Custom CSS page
     */
    public function customCss()
    {
        return view('marketing.custom-css');
    }

    /**
     * Custom Domain page
     */
    public function customDomain()
    {
        return view('marketing.custom-domain');
    }

    /**
     * Feedback page
     */
    public function feedback()
    {
        return view('marketing.feedback');
    }

    /**
     * Availability page
     */
    public function availability()
    {
        return view('marketing.availability');
    }

    /**
     * Appointment booking page
     */
    public function appointments()
    {
        return view('marketing.appointments');
    }

    /**
     * Carpool page
     */
    public function carpool()
    {
        return view('marketing.carpool');
    }

    /**
     * Custom Fields page
     */
    public function customFields()
    {
        return view('marketing.custom-fields');
    }

    /**
     * Custom Labels page
     */
    public function customLabels()
    {
        return view('marketing.custom-labels');
    }

    /**
     * Team Scheduling page
     */
    public function teamScheduling()
    {
        return view('marketing.team-scheduling');
    }

    /**
     * Sub-schedules page
     */
    public function subSchedules()
    {
        return view('marketing.sub-schedules');
    }

    /**
     * Online Events page
     */
    public function onlineEvents()
    {
        return view('marketing.online-events');
    }

    /**
     * Open Source & API page
     */
    public function openSource()
    {
        return view('marketing.open-source', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * For Talent page
     */
    public function forTalent()
    {
        return view('marketing.for-talent', [
            'talentEvents' => DiscoveryWalls::talent(),
        ]);
    }

    /**
     * For Venues page
     */
    public function forVenues()
    {
        return view('marketing.for-venues');
    }

    /**
     * For Curators page
     */
    public function forCurators()
    {
        return view('marketing.for-curators');
    }

    /**
     * For Musicians page
     */
    public function forMusicians()
    {
        return view('marketing.for-musicians');
    }

    /**
     * For DJs page
     */
    public function forDJs()
    {
        return view('marketing.for-djs');
    }

    /**
     * For Comedians page
     */
    public function forComedians()
    {
        return view('marketing.for-comedians');
    }

    /**
     * For Circus & Acrobatics page
     */
    public function forCircusAcrobatics()
    {
        return view('marketing.for-circus-acrobatics');
    }

    /**
     * For Magicians page
     */
    public function forMagicians()
    {
        return view('marketing.for-magicians');
    }

    /**
     * For Spoken Word & Poetry page
     */
    public function forSpokenWord()
    {
        return view('marketing.for-spoken-word');
    }

    /**
     * For Bars & Pubs page
     */
    public function forBars()
    {
        return view('marketing.for-bars');
    }

    /**
     * For Nightclubs page
     */
    public function forNightclubs()
    {
        return view('marketing.for-nightclubs');
    }

    /**
     * For Music Venues page
     */
    public function forMusicVenues()
    {
        return view('marketing.for-music-venues');
    }

    /**
     * For Theaters page
     */
    public function forTheaters()
    {
        return view('marketing.for-theaters');
    }

    /**
     * For Dance Groups page
     */
    public function forDanceGroups()
    {
        return view('marketing.for-dance-groups');
    }

    /**
     * For Theater Performers page
     */
    public function forTheaterPerformers()
    {
        return view('marketing.for-theater-performers');
    }

    /**
     * For Food Trucks and Vendors page
     */
    public function forFoodTrucksAndVendors()
    {
        return view('marketing.for-food-trucks-and-vendors');
    }

    /**
     * For Comedy Clubs page
     */
    public function forComedyClubs()
    {
        return view('marketing.for-comedy-clubs');
    }

    /**
     * For Restaurants page
     */
    public function forRestaurants()
    {
        return view('marketing.for-restaurants');
    }

    /**
     * For Breweries & Wineries page
     */
    public function forBreweriesAndWineries()
    {
        return view('marketing.for-breweries-and-wineries');
    }

    /**
     * For Art Galleries & Studios page
     */
    public function forArtGalleries()
    {
        return view('marketing.for-art-galleries');
    }

    /**
     * For Community Centers page
     */
    public function forCommunityCenters()
    {
        return view('marketing.for-community-centers');
    }

    /**
     * For Fitness & Yoga page
     */
    public function forFitnessAndYoga()
    {
        return view('marketing.for-fitness-and-yoga');
    }

    /**
     * For Workshop Instructors page
     */
    public function forWorkshopInstructors()
    {
        return view('marketing.for-workshop-instructors');
    }

    /**
     * For Visual Artists page
     */
    public function forVisualArtists()
    {
        return view('marketing.for-visual-artists');
    }

    /**
     * For Farmers Markets page
     */
    public function forFarmersMarkets()
    {
        return view('marketing.for-farmers-markets');
    }

    /**
     * For Craft Fairs page
     */
    public function forCraftFairs()
    {
        return view('marketing.for-craft-fairs');
    }

    /**
     * For Flea Markets page
     */
    public function forFleaMarkets()
    {
        return view('marketing.for-flea-markets');
    }

    /**
     * For Conferences & Expos page
     */
    public function forConferencesAndExpos()
    {
        return view('marketing.for-conferences-and-expos');
    }

    /**
     * For Hotels & Resorts page
     */
    public function forHotelsAndResorts()
    {
        return view('marketing.for-hotels-and-resorts');
    }

    /**
     * For Libraries page
     */
    public function forLibraries()
    {
        return view('marketing.for-libraries');
    }

    /**
     * For Churches page
     */
    public function forChurches()
    {
        return view('marketing.for-churches');
    }

    /**
     * For Schools page
     */
    public function forSchools()
    {
        return view('marketing.for-schools');
    }

    /**
     * For Nonprofits page
     */
    public function forNonprofits()
    {
        return view('marketing.for-nonprofits');
    }

    /**
     * For Festivals page
     */
    public function forFestivals()
    {
        return view('marketing.for-festivals');
    }

    /**
     * For Sports Leagues page
     */
    public function forSportsLeagues()
    {
        return view('marketing.for-sports-leagues');
    }

    /**
     * For Museums page
     */
    public function forMuseums()
    {
        return view('marketing.for-museums');
    }

    /**
     * For Meetup Groups page
     */
    public function forMeetupGroups()
    {
        return view('marketing.for-meetup-groups');
    }

    /**
     * For Webinars page
     */
    public function forWebinars()
    {
        return view('marketing.for-webinars');
    }

    /**
     * For Live Concerts page
     */
    public function forLiveConcerts()
    {
        return view('marketing.for-live-concerts');
    }

    /**
     * For Online Classes page
     */
    public function forOnlineClasses()
    {
        return view('marketing.for-online-classes');
    }

    /**
     * For Virtual Conferences page
     */
    public function forVirtualConferences()
    {
        return view('marketing.for-virtual-conferences');
    }

    /**
     * For Live Q&A Sessions page
     */
    public function forLiveQaSessions()
    {
        return view('marketing.for-live-qa-sessions');
    }

    /**
     * For Watch Parties sub-audience page
     */
    public function forWatchParties()
    {
        return view('marketing.for-watch-parties');
    }

    /**
     * For AI Agents page
     */
    public function forAiAgents()
    {
        return view('marketing.for-ai-agents');
    }

    /**
     * Use Cases page
     */
    public function useCases()
    {
        return view('marketing.use-cases');
    }

    /**
     * Compare page
     */
    public function compare()
    {
        return view('marketing.compare', [
            'sections' => $this->getHubComparisonData(),
            'headToHead' => $this->getHubHeadToHead(),
            'rates' => TicketFees::rates(),
            // The open-source card renders the live star badge, which is a
            // no-op without this and leaves the card visibly empty.
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * Ticket Fee Calculator page
     */
    public function ticketFeeCalculator()
    {
        return view('marketing.ticket-fee-calculator');
    }

    /**
     * Compare vs Eventbrite page
     */
    public function compareEventbrite()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('eventbrite')));
    }

    /**
     * Compare vs Luma page
     */
    public function compareLuma()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('luma')));
    }

    /**
     * Compare vs Ticket Tailor page
     */
    public function compareTicketTailor()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('ticket-tailor')));
    }

    /**
     * Compare vs Google Calendar page
     */
    public function compareGoogleCalendar()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('google-calendar')));
    }

    /**
     * Compare vs Meetup page
     */
    public function compareMeetup()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('meetup')));
    }

    /**
     * Compare vs Dice page
     */
    public function compareDice()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('dice')));
    }

    /**
     * Compare vs Brown Paper Tickets page
     */
    public function compareBrownPaperTickets()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('brown-paper-tickets')));
    }

    /**
     * Compare vs Splash page
     */
    public function compareSplash()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('splash')));
    }

    /**
     * Compare vs Sched page
     */
    public function compareSched()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('sched')));
    }

    /**
     * Compare vs Whova page
     */
    public function compareWhova()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('whova')));
    }

    /**
     * Compare vs Accelevents page
     */
    public function compareAccelevents()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('accelevents')));
    }

    /**
     * Compare vs Tito page
     */
    public function compareTito()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('tito')));
    }

    /**
     * Compare vs AddEvent page
     */
    public function compareAddEvent()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('addevent')));
    }

    /**
     * Compare vs Pretix page
     */
    public function comparePretix()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('pretix')));
    }

    /**
     * Compare vs Humanitix page
     */
    public function compareHumanitix()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('humanitix')));
    }

    /**
     * Compare vs Eventzilla page
     */
    public function compareEventzilla()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('eventzilla')));
    }

    /**
     * Compare vs Timely page
     */
    public function compareTimely()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('timely')));
    }

    /**
     * Compare vs The Events Calendar page
     */
    public function compareTheEventsCalendar()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('the-events-calendar')));
    }

    /**
     * Compare vs Bandsintown page
     */
    public function compareBandsintown()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('bandsintown')));
    }

    /**
     * Compare vs Posh page
     */
    public function comparePosh()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('posh')));
    }

    /**
     * Compare vs Partiful page
     */
    public function comparePartiful()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('partiful')));
    }

    /**
     * Compare vs Facebook Events page
     */
    public function compareFacebookEvents()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('facebook-events')));
    }

    /**
     * Compare vs Zeffy page
     */
    public function compareZeffy()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('zeffy')));
    }

    /**
     * Compare vs Tockify page
     */
    public function compareTockify()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('tockify')));
    }

    /**
     * Compare vs Hi.Events page
     */
    public function compareHiEvents()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('hi-events')));
    }

    /**
     * Compare vs Mobilizon page
     */
    public function compareMobilizon()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('mobilizon')));
    }

    /**
     * Compare vs TicketLeap page
     */
    public function compareTicketLeap()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('ticketleap')));
    }

    /**
     * Compare vs Songkick page
     */
    public function compareSongkick()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('songkick')));
    }

    /**
     * Compare vs AllEvents page
     */
    public function compareAllEvents()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('allevents')));
    }

    /**
     * Compare vs Universe page
     */
    public function compareUniverse()
    {
        return view('marketing.compare-single', $this->shownMarketingData($this->getComparisonData('universe')));
    }

    /**
     * Replace hub page
     */
    public function replace()
    {
        return view('marketing.replace');
    }

    /**
     * Replace Google Forms page
     */
    public function replaceGoogleForms()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('google-forms')));
    }

    /**
     * Replace Mailchimp page
     */
    public function replaceMailchimp()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('mailchimp')));
    }

    /**
     * Replace Canva page
     */
    public function replaceCanva()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('canva')));
    }

    /**
     * Replace Linktree page
     */
    public function replaceLinktree()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('linktree')));
    }

    /**
     * Replace Google Sheets page
     */
    public function replaceGoogleSheets()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('google-sheets')));
    }

    /**
     * Replace Calendly page
     */
    public function replaceCalendly()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('calendly')));
    }

    /**
     * Replace SurveyMonkey page
     */
    public function replaceSurveymonkey()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('surveymonkey')));
    }

    /**
     * Replace Doodle page
     */
    public function replaceDoodle()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('doodle')));
    }

    /**
     * Replace QR code generators page
     */
    public function replaceQrCodeGenerators()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('qr-code-generators')));
    }

    /**
     * Replace Squarespace page
     */
    public function replaceSquarespace()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('squarespace')));
    }

    /**
     * Replace Notion page
     */
    public function replaceNotion()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('notion')));
    }

    /**
     * Replace Trello page
     */
    public function replaceTrello()
    {
        return view('marketing.replace-single', $this->shownMarketingData($this->getReplacementData('trello')));
    }

    /**
     * Contact page
     */
    public function contact()
    {
        return view('marketing.contact', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * Integrations page
     */
    public function integrations()
    {
        return view('marketing.integrations');
    }

    /**
     * Public accessibility declaration (marketing site).
     */
    public function accessibility()
    {
        return view('marketing.accessibility');
    }

    /**
     * Selfhost documentation: accessibility obligations for operators.
     */
    public function docsSelfhostAccessibility()
    {
        return view('marketing.docs.selfhost.accessibility');
    }

    /**
     * Self-Hosting Terms of Service page
     */
    public function selfHostingTerms()
    {
        return view('marketing.self-hosting-terms');
    }

    /**
     * Self-Host page
     */
    public function selfHost()
    {
        return view('marketing.selfhost', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * SaaS white-label page
     */
    public function saas()
    {
        return view('marketing.saas', [
            'githubStars' => GitHubUtils::getStars(),
        ]);
    }

    /**
     * Documentation index page
     */
    public function docsIndex()
    {
        // No searchIndex here on purpose: the widget fetches the cached
        // /docs/search-index.json endpoint instead of having 364 rows inlined
        // into the page. Passing it built those rows and made ~35 route() calls
        // on every request, uncached, only to throw the array away.
        return view('marketing.docs.index');
    }

    /**
     * The docs search index, served as JSON.
     *
     * 364 entries, ~97 KB raw. Inlining that into all 41 doc pages would add
     * ~18 KB gzipped to every one of them, so the search widget fetches this
     * on first focus instead and the browser caches it across the section.
     *
     * The payload is host-independent (rows carry the same URLs the index
     * always used), so it is safe to cache globally.
     */
    public function docsSearchIndex()
    {
        $index = Cache::remember(
            // Keyed by which optional features are set up, so switching one on or off is
            // picked up at once rather than after a day (getDocSearchIndex() leaves them out).
            'docs.search-index.'.app()->getLocale().'.'.substr(md5(json_encode($this->docFeaturesOffered())), 0, 8),
            now()->addDay(),
            function () {
                // Attach the manifest's icon key to each row so the results can
                // render <use href="#docs-icon-..."> against the page sprite.
                // The /docs search widget used to carry its own hand-written
                // 26-entry copy of the icon paths in JavaScript.
                // Keyed on the short nav_title as well as the title, lowercased:
                // search rows label the page the way a reader would say it
                // ("Sharing"), which is exactly what nav_title is for. Matching
                // on title alone silently fell back to the generic book icon.
                $icons = [];
                foreach (DocsUtils::pages() as $page) {
                    $icons[mb_strtolower($page['title'])] = $page['icon'];

                    if (! empty($page['nav_title'])) {
                        $icons[mb_strtolower($page['nav_title'])] = $page['icon'];
                    }
                }

                return array_map(function ($row) use ($icons) {
                    $row['icon'] = $icons[mb_strtolower($row['page'])] ?? 'book';

                    return $row;
                }, $this->getDocSearchIndex());
            }
        );

        return response()
            ->json($index)
            ->header('Cache-Control', 'public, max-age=3600');
    }

    // ==========================================
    // User Guide Pages (at /docs root level)
    // ==========================================

    /**
     * Getting Started documentation page
     */
    public function docsGettingStarted()
    {
        return view('marketing.docs.getting-started');
    }

    /**
     * Creating Schedules documentation page
     */
    public function docsCreatingSchedules()
    {
        $customFieldsData = [];

        if (auth()->check()) {
            $user = auth()->user();
            $roles = $user->member()->get();

            foreach ($roles as $role) {
                if ($role->isPro()) {
                    $fields = (new ScheduleCustomFields($role))->getEventCustomFields();
                    if (! empty($fields)) {
                        $customFieldsData[] = [
                            'role_name' => $role->name,
                            'fields' => $fields,
                        ];
                    }
                }
            }
        }

        return view('marketing.docs.creating-schedules', array_merge([
            'customFieldsData' => $customFieldsData,
        ]));
    }

    /**
     * Schedule Styling documentation page
     */
    public function docsScheduleStyling()
    {
        return view('marketing.docs.schedule-styling');
    }

    /**
     * Creating Events documentation page
     */
    public function docsCreatingEvents()
    {
        return view('marketing.docs.creating-events');
    }

    /**
     * Sharing documentation page
     */
    public function docsSharing()
    {
        return view('marketing.docs.sharing');
    }

    /**
     * Tickets documentation page
     */
    public function docsTickets()
    {
        return view('marketing.docs.tickets');
    }

    /**
     * Subscriptions & passes documentation page
     */
    public function docsSubscriptions()
    {
        return view('marketing.docs.subscriptions');
    }

    /**
     * Gift cards documentation page
     */
    public function docsGiftCards()
    {
        return view('marketing.docs.gift-cards');
    }

    public function docsAllocatedSeating()
    {
        return view('marketing.docs.allocated-seating');
    }

    public function docsVendorMaps()
    {
        return view('marketing.docs.vendor-maps');
    }

    public function docsAppointments()
    {
        return view('marketing.docs.appointments');
    }

    /**
     * Newsletters documentation page
     */
    public function docsNewsletters()
    {
        return view('marketing.docs.newsletters');
    }

    /**
     * Event Graphics documentation page
     */
    public function docsEventGraphics()
    {
        $customFieldsData = [];

        if (auth()->check()) {
            $user = auth()->user();
            // Get roles where user is owner or admin
            $roles = $user->member()->get();

            foreach ($roles as $role) {
                if ($role->isPro()) {
                    $fields = (new ScheduleCustomFields($role))->getEventCustomFields();
                    if (! empty($fields)) {
                        $customFieldsData[] = [
                            'role_name' => $role->name,
                            'fields' => $fields,
                        ];
                    }
                }
            }
        }

        return view('marketing.docs.event-graphics', array_merge([
            'customFieldsData' => $customFieldsData,
        ]));
    }

    /**
     * Analytics documentation page
     */
    public function docsAnalytics()
    {
        return view('marketing.docs.analytics');
    }

    /**
     * Account Settings documentation page
     */
    public function docsAccountSettings()
    {
        return view('marketing.docs.account-settings');
    }

    /**
     * Managing Schedules documentation page
     */
    public function docsManagingSchedules()
    {
        return view('marketing.docs.managing-schedules');
    }

    /**
     * Boost documentation page
     */
    public function docsBoost()
    {
        return view('marketing.docs.boost');
    }

    /**
     * AI Import documentation page
     */
    public function docsAiImport()
    {
        return view('marketing.docs.ai-import');
    }

    /**
     * Scan Agenda documentation page
     */
    public function docsScanAgenda()
    {
        return view('marketing.docs.scan-agenda');
    }

    // ==========================================
    // Selfhost Section
    // ==========================================

    /**
     * Selfhost section index page
     */
    public function docsSelfhostIndex()
    {
        return view('marketing.docs.selfhost.index');
    }

    /**
     * Installation documentation page
     */
    public function docsSelfhostInstallation()
    {
        return view('marketing.docs.selfhost.installation');
    }

    public function docsSelfhostDocker()
    {
        return view('marketing.docs.selfhost.docker');
    }

    public function docsSelfhostSynology()
    {
        return view('marketing.docs.selfhost.synology');
    }

    /**
     * SaaS setup documentation page
     */
    public function docsSaasSetup()
    {
        return view('marketing.docs.saas.setup');
    }

    /**
     * SaaS custom domains documentation page
     */
    public function docsSaasCustomDomains()
    {
        return view('marketing.docs.saas.custom-domains');
    }

    /**
     * SaaS Twilio integration documentation page
     */
    public function docsSaasTwilio()
    {
        return view('marketing.docs.saas.twilio');
    }

    /**
     * Facebook Login setup documentation
     */
    public function docsSaasFacebookLogin()
    {
        return view('marketing.docs.saas.facebook-login');
    }

    /**
     * Federation documentation.
     *
     * Mirrored across both docs trees because federation is available to any
     * non-nexus install, single-tenant selfhost and selfhosted SaaS alike. Both
     * pages share one body partial so they cannot drift apart.
     */
    public function docsSaasFederation()
    {
        return view('marketing.docs.saas.federation');
    }

    /**
     * Monetization documentation page (SaaS operators).
     */
    public function docsSaasMonetization()
    {
        return view('marketing.docs.saas.monetization');
    }

    public function docsSelfhostFederation()
    {
        return view('marketing.docs.selfhost.federation');
    }

    /**
     * Boost documentation page
     */
    public function docsSelfhostBoost()
    {
        return view('marketing.docs.selfhost.boost');
    }

    /**
     * Admin panel documentation page
     */
    public function docsSelfhostAdmin()
    {
        return view('marketing.docs.selfhost.admin');
    }

    /**
     * Stripe documentation page
     */
    public function docsSelfhostStripe()
    {
        return view('marketing.docs.selfhost.stripe');
    }

    /**
     * Google Calendar documentation page
     */
    public function docsSelfhostGoogleCalendar()
    {
        return view('marketing.docs.selfhost.google-calendar');
    }

    /**
     * Google Wallet documentation page
     */
    public function docsSelfhostGoogleWallet()
    {
        return view('marketing.docs.selfhost.google-wallet');
    }

    /**
     * Apple Wallet documentation page
     */
    public function docsSelfhostAppleWallet()
    {
        return view('marketing.docs.selfhost.apple-wallet');
    }

    /**
     * Outlook / Microsoft Calendar documentation page
     */
    public function docsSelfhostMicrosoftCalendar()
    {
        return view('marketing.docs.selfhost.microsoft-calendar');
    }

    /**
     * Email setup documentation page
     */
    public function docsSelfhostEmail()
    {
        return view('marketing.docs.selfhost.email');
    }

    /**
     * AI setup documentation page
     */
    public function docsSelfhostAi()
    {
        return view('marketing.docs.selfhost.ai');
    }

    // ==========================================
    // Developer Section
    // ==========================================

    /**
     * API documentation page
     */
    public function docsDeveloperApi()
    {
        return view('marketing.docs.developer.api');
    }

    public function docsDeveloperWebhooks()
    {
        return view('marketing.docs.developer.webhooks');
    }

    /**
     * Get user personas data
     */
    protected function getPersonas(): array
    {
        return [
            [
                'title' => 'Event schedule',
                'icon' => 'microphone',
                'description' => 'Musicians, DJs, performers, and artists who want to share their upcoming shows and build their audience.',
            ],
            [
                'title' => 'Venue',
                'icon' => 'building',
                'description' => 'Bars, clubs, theaters, and event spaces that host regular events and need to keep their calendar updated.',
            ],
            [
                'title' => 'Curator',
                'icon' => 'calendar',
                'description' => 'Event promoters, bloggers, and community organizers who aggregate and share events from multiple sources.',
            ],
            [
                'title' => 'Vendor',
                'icon' => 'store',
                'description' => 'Food trucks, market vendors, and mobile businesses that appear at different locations on different days.',
            ],
        ];
    }

    /**
     * Get 3-step process data
     */
    protected function getSteps(): array
    {
        return [
            [
                'number' => '1',
                'title' => 'Create Your Schedule',
                'description' => 'Sign up and add your events in seconds. Import from other calendars or add them manually.',
            ],
            [
                'number' => '2',
                'title' => 'Share Your Link',
                'description' => 'Get a custom URL for your schedule. Share it on social media, your website, or anywhere else.',
            ],
            [
                'number' => '3',
                'title' => 'Grow Your Audience',
                'description' => 'Fans can follow your schedule and get notified about new events. Build your community effortlessly.',
            ],
        ];
    }

    /**
     * Get comparison data for the hub /compare page
     */
    private function getHubComparisonData(): array
    {
        return [
            'Pricing & Fees' => [
                ['Free plan', 'Yes (forever)', 'Free to publish events', 'Yes (forever)', 'Free events only', 'Yes (forever)'],
                ['Paid plan price', 'From '.plan_price($this->planPrice()).'/mo ('.$this->trialDays().'-day free trial)', 'Free (fees on tickets)', '$59/mo', 'No subscription ($0.30-$0.85/ticket)', 'Free'],
                ['Platform fees', '0%', '3.7% + $1.79/ticket', '5% (free plan), 0% (Plus)', '$0.30-$0.85/ticket', 'N/A (no ticketing)'],
                ['Payment processing', 'Stripe/PayPal/Payfast/Razorpay', 'Built-in (2.9% per order, on top)', 'Stripe (2.9% + $0.30)', 'Stripe/PayPal/Square', 'No'],
            ],
            'Events & Ticketing' => [
                ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Unlimited ticket sales', 'Yes (Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['QR check-ins', 'Yes (Free)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Ticket waitlist', 'Yes (Pro)', 'Yes', 'Yes', 'Yes (email sign-ups)', 'No'],
                ['Check-in dashboard', 'Yes (Pro)', 'Yes', 'No', 'Yes', 'No'],
                ['Sale notifications', 'Yes (Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Sales data export', 'Yes (Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Online events', 'Yes (Free)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Free event RSVP', 'Yes (Free)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Recurring events', 'Yes (Free)', 'Yes', 'Via cloning', 'Yes', 'Yes'],
                ['Event polls', 'Yes (Pro)', 'No', 'No', 'No', 'No'],
                ['Promo/discount codes', 'Yes (Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Post-event feedback', 'Yes (Pro)', 'Yes', 'Yes', 'No', 'No'],
                ['Embed ticket widget', 'Yes (Pro)', 'Yes', 'No', 'Yes', 'No'],
                ['Individual tickets', 'Yes (Pro)', 'Yes', 'No', 'No', 'No'],
                // Competitor cells checked against each one's own help pages, 2026-09-10, and the whole table again on 2026-11-11.
                ['Refunds, full or partial', 'Yes (Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Reserved seating', 'Yes (Enterprise)', 'Yes', 'No', 'Yes', 'No'],
                ['Reminder emails before the event', 'Yes (every plan; on by default on paid plans)', 'Yes', 'Yes', 'Scheduled broadcasts', 'N/A'],
                ['Donations / pay what you want', 'Yes (Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Promoter links with commission', 'Yes (Pro)', 'Tracking only', 'Tracking only', 'Tracking only', 'No'],
            ],
            'Integrations' => [
                ['Calendar sync, both ways', 'Yes (Free)', 'No native 2-way sync', 'One-way iCal feed', 'No', 'N/A'],
                ['CalDAV sync', 'Yes (Free)', 'No', 'No', 'No', 'No'],
                ['Newsletters', 'Yes (Free)', 'Yes', 'Yes', 'No', 'No'],
                ['Embed calendar on website', 'Yes (Free)', 'Yes', 'Yes', 'Yes', 'Yes (limited styling)'],
            ],
            'Customization' => [
                ['Custom domains', 'Yes (Enterprise)', 'No', 'No (custom luma.com URL)', 'Yes ($8/mo add-on)', 'No'],
                ['Remove branding', 'Yes (Pro)', 'No', 'Yes (Plus)', 'Yes (paid)', 'No'],
                ['Custom fields', 'Yes (Pro)', 'Yes', 'Yes', 'Yes', 'No'],
                ['Built-in analytics', 'Yes (Free)', 'Yes', 'Yes', 'Yes', 'No'],
            ],
            'Unique Features' => [
                ['AI event parsing, agenda scanning & flyer generation', 'Yes (parsing on every plan, scanning & flyers Enterprise)', 'No', 'No', 'No', 'No'],
                ['Event graphics gen', 'Yes (Free)', 'No', 'No', 'No', 'No'],
                ['Sub-schedules', 'Yes (Free)', 'No', 'No', 'No', 'Multiple calendars'],
                ['Fan videos & comments', 'Yes (Free)', 'No', 'No', 'No', 'No'],
                ['Event boost (ads)', 'Yes (Pro)', 'Yes (paid)', 'No', 'No', 'No'],
                ['Team collaboration', '1 member (Free), multiple (Enterprise)', 'Yes', '3 admins (free), 5 (Plus)', 'Yes', 'Yes'],
                ['Private/password-protected events', 'Yes (Enterprise)', 'Yes (password)', 'Unlisted only', 'Yes (access code)', 'No'],
                ['Availability management', 'Yes (Enterprise)', 'No', 'No', 'No', 'No'],
                ['WhatsApp event creation', 'Yes (Enterprise)', 'No', 'No', 'No', 'No'],
                ['Scheduled graphic emails', 'Yes (Enterprise)', 'No', 'No', 'No', 'No'],
                ['Carpool matching', 'Yes (Pro)', 'No', 'No', 'No', 'No'],
                ['Sponsor/partner logos', 'Yes (Pro)', 'No', 'No', 'No', 'No'],
            ],
            'Platform' => [
                ['REST API', 'Yes (Pro)', 'Yes', 'Yes (Plus)', 'Yes', 'Yes'],
                ['Webhooks', 'Yes (Pro)', 'Yes', 'Yes (Plus)', 'Yes', 'No'],
                ['Open source', 'Yes', 'No', 'No', 'No', 'No'],
                ['Selfhosting', 'Yes', 'No', 'No', 'No', 'No'],
            ],
        ];
    }

    /**
     * The order competitors appear in the /compare picker: roughly how often
     * people arrive already using them. The first eight are the ones shown
     * before the "show all" expander on small screens.
     */
    private const HUB_PICKER_ORDER = [
        'eventbrite', 'luma', 'ticket-tailor', 'google-calendar',
        'meetup', 'dice', 'humanitix', 'tito',
        'sched', 'whova', 'splash', 'accelevents',
        'brown-paper-tickets', 'addevent', 'pretix', 'eventzilla',
        'facebook-events', 'partiful', 'posh', 'bandsintown',
        'the-events-calendar', 'timely', 'tockify', 'zeffy',
        'hi-events', 'mobilizon', 'ticketleap', 'songkick',
        'allevents', 'universe',
    ];

    /**
     * Feature rows the /compare head-to-head prefers, highest signal first.
     * Nearly every competitor carries most of these labels, so in practice
     * almost all of them fill the six slots from this list alone.
     */
    private const HUB_HEAD_TO_HEAD_ROWS = [
        'Platform fees',
        'Paid plan price',
        'Free plan',
        'Ticketing',
        'Calendar sync, both ways',
        'Open source',
        'Selfhosting',
    ];

    /**
     * Compact head-to-head summaries for the /compare picker, one per
     * competitor, derived from the same getComparisonData() rows that drive
     * the detail pages so the hub and the detail page can never disagree.
     *
     * Deriving rather than restating also means no competitor fact is ever
     * authored twice. getComparisonData() is pinned byte-for-byte by
     * MarketingDataCharacterizationTest, so it is read here and never touched.
     *
     * Labels vary between competitors (Google Calendar has no ticketing rows
     * at all), so the preferred list above is applied first and any competitor
     * left short is topped up from its own rows, in their authored order.
     */
    private function getHubHeadToHead(): array
    {
        $out = [];

        foreach (self::HUB_PICKER_ORDER as $slug) {
            $data = $this->getComparisonData($slug);

            // Flatten the competitor's sections to label => row. Later
            // sections win on the rare duplicate label, which is harmless
            // because the values agree.
            $byLabel = [];
            foreach ($data['sections'] as $rows) {
                foreach ($rows as $row) {
                    $byLabel[$row[0]] = $row;
                }
            }

            $picked = [];
            foreach (self::HUB_HEAD_TO_HEAD_ROWS as $label) {
                if (count($picked) >= 6) {
                    break;
                }
                if (isset($byLabel[$label])) {
                    $picked[$label] = $byLabel[$label];
                }
            }
            foreach ($byLabel as $label => $row) {
                if (count($picked) >= 6) {
                    break;
                }
                $picked[$label] = $row;
            }

            $out[$slug] = [
                'name' => $data['name'],
                'slug' => $data['slug'] ?? $slug,
                'tagline' => $data['tagline'] ?? '',
                'route' => 'marketing.compare_'.str_replace('-', '_', $slug),
                'rows' => array_values(array_map(fn ($row) => [
                    'feature' => $row[0],
                    'ours' => $row[1],
                    'theirs' => $row[2],
                    'esWins' => (bool) ($row[3] ?? false),
                ], $picked)),
            ];
        }

        return $out;
    }

    /**
     * Comparison and replacement data as this install can stand behind it. The data itself is
     * pinned by golden fixtures (MarketingDataCharacterizationTest), so what the install does not
     * have is taken out here, on its way to the page: with no Azure app (outlook_sync_enabled())
     * no row, FAQ or summary sells Outlook sync or the Teams links that come with it.
     */
    private function shownMarketingData(array $data): array
    {
        if (outlook_sync_enabled()) {
            return $data;
        }

        $patterns = [
            // A clause about the Teams meetings the Outlook sync creates goes with it.
            '~,? and (?:the Outlook sync|with Outlook connected|a schedule synced with Outlook)[^.]*\.~' => '.',
            '~, and Outlook offers the same choices~' => '',
            '~, or an Outlook one,~' => '',
            '~Google Calendar, Outlook and (any )?CalDAV~' => 'Google Calendar and $1CalDAV',
            '~Google Calendar, Outlook or (a )?CalDAV~' => 'Google Calendar or $1CalDAV',
            '~Google, Outlook and CalDAV~' => 'Google and CalDAV',
            '~Google, Outlook or CalDAV~' => 'Google or CalDAV',
            '~Google, Outlook, CalDAV~' => 'Google, CalDAV',
            '~Google or Outlook~' => 'Google',
            '~Outlook and CalDAV~' => 'CalDAV',
        ];

        array_walk_recursive($data, function (&$value) use ($patterns) {
            if (is_string($value) && str_contains($value, 'Outlook')) {
                $value = preg_replace(array_keys($patterns), array_values($patterns), $value) ?? $value;
            }
        });

        return $data;
    }

    /**
     * The data behind one comparison page, from App\Services\Marketing\ComparisonData. Kept here by
     * name: the hub summaries and the golden-fixture tests call it.
     */
    private function getComparisonData(string $competitor): array
    {
        return ComparisonData::for($competitor);
    }

    /**
     * The data behind one replacement page, from App\Services\Marketing\ReplacementData. Kept here
     * by name: the golden-fixture tests call it.
     */
    private function getReplacementData(string $tool): array
    {
        return ReplacementData::for($tool);
    }

    /**
     * Examples page: the demo schedules, on two walls of their own pictures
     */
    public function demos()
    {
        $categories = ExampleSchedules::byCategory();
        $allSchedules = collect($categories)->flatten(1);
        // What app:generate-example-shots wrote: the schedules' pictures at the size the wall
        // uses, and the photographs of their pages. Empty on an install that has not run it.
        $pictures = ExampleSchedules::shots();

        return view('marketing.demos', [
            'categories' => $categories,
            'scheduleCount' => $allSchedules->count(),
            'allSchedules' => $allSchedules->toArray(),
            'walls' => ExampleSchedules::walls($categories, $pictures['art']),
            'art' => $pictures['art'],
            'shots' => $pictures['shots'],
            'xray' => $pictures['xray'],
            'shotsDate' => $pictures['taken'],
        ]);
    }

    /**
     * Get ticketing features data
     */
    protected function getTicketFeatures(): array
    {
        return [
            [
                'title' => 'QR Code Tickets',
                'icon' => 'qrcode',
                'description' => 'Every ticket includes a unique QR code for quick and easy check-in at your event.',
            ],
            [
                'title' => 'Multiple Ticket Types',
                'icon' => 'layers',
                'description' => 'Create different ticket tiers: general admission, VIP, early bird, and more.',
            ],
            [
                'title' => 'Secure Payments',
                'icon' => 'shield',
                'description' => 'Accept credit cards securely with Stripe. Funds go directly to your account.',
            ],
            [
                'title' => 'Real-time Sales',
                'icon' => 'chart',
                'description' => 'Track ticket sales as they happen. See who bought tickets and manage attendees.',
            ],
            [
                'title' => 'Mobile Scanner',
                'icon' => 'scan',
                'description' => 'Use your phone to scan tickets at the door. No special hardware required.',
            ],
            [
                'title' => 'Automatic Emails',
                'icon' => 'mail',
                'description' => 'Buyers receive confirmation emails with their tickets automatically.',
            ],
        ];
    }

    /**
     * Beacon target for the onboarding funnel's marketing page-view counters.
     *
     * Anonymous marketing HTML is cached at the edge (CacheableMarketingResponse), so a
     * cached page never reaches TrackMarketingVisit and the /admin/users funnel would
     * collapse to whatever the CDN happened to miss. layouts/marketing.blade.php therefore
     * sends the route name here once per page view, and the middleware stands down on any
     * response that shipped the beacon, so there is still exactly one writer per view.
     *
     * CSRF is excluded on the route: navigator.sendBeacon() cannot carry a token, and this
     * changes no state a token would protect - it moves a counter, behind the same
     * bot/suspicious-request filters and the same per-IP+UA daily dedup as before, plus a
     * rate limit. The route name is validated against the router rather than trusted.
     */
    public function recordVisit(Request $request)
    {
        abort_unless(config('app.is_nexus'), 404);

        $routeName = $request->input('route');
        $routeName = is_string($routeName) ? $routeName : null;

        if (! TrackMarketingVisit::isCountableRouteName($routeName)) {
            return response()->noContent(422);
        }

        TrackMarketingVisit::record($request, $routeName, expectDocumentAccept: false);

        return response()->noContent();
    }

    /**
     * Beacon target for the homepage headline test. Filtered exactly like the visit beacon
     * above (signed-in users, bots, requests that do not look like a browser), so the
     * per-variant visitor count and the site-wide one agree on who counts.
     *
     * Deduped per IP+UA per day, per event and variant, on the same daily-salted hash as the
     * site-wide visitor counter. The browser already sends each event once per session, but
     * its click flag is per TAB, and the endpoint is unauthenticated: without this, one
     * visitor with several tabs counted as several clicks, and anyone could POST clicks for
     * one variant and steer the traffic while it is still following clicks.
     */
    public function recordHeroEvent(Request $request)
    {
        abort_unless(config('app.is_nexus'), 404);

        $variant = $request->input('variant');
        $event = $request->input('event');

        if (! HeroExperiment::isVariant($variant) || ! is_string($event) || ! isset(HeroExperiment::EVENTS[$event])) {
            return response()->noContent(422);
        }

        if (! auth()->check()
            && ! PageView::isBot($request->userAgent())
            && ! PageView::isSuspiciousRequest($request, false)
            && PageView::isFirstDailyVisit('mkt_hero_'.$event.'_'.$variant, PageView::clientIp($request), $request->userAgent())) {
            HeroExperiment::recordEvent($variant, $event);
        }

        return response()->noContent();
    }

    /**
     * The docs search index. It lives in App\Services\Marketing\DocSearchIndex; this name is kept
     * for the callers and tests that reach it here.
     */
    protected function getDocSearchIndex(): array
    {
        return DocSearchIndex::entries();
    }

    /** Which optional features the guide describes; see DocSearchIndex::featuresOffered(). */
    protected function docFeaturesOffered(): array
    {
        return DocSearchIndex::featuresOffered();
    }
}
