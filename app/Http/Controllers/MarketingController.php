<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TrackMarketingVisit;
use App\Models\DiscoveryHiddenSchedule;
use App\Models\Event;
use App\Models\FederatedEvent;
use App\Models\FederationClicksDaily;
use App\Models\PageView;
use App\Models\Role;
use App\Services\AuditService;
use App\Services\Marketing\ComparisonData;
use App\Services\Marketing\PlanFigures;
use App\Services\Marketing\ReplacementData;
use App\Services\OneSignalService;
use App\Services\Stay22Service;
use App\Services\Wallet\AppleWalletService;
use App\Services\Wallet\GoogleWalletService;
use App\Utils\AdminReauthUtils;
use App\Utils\BrowseWall;
use App\Utils\DiscoveryUtils;
use App\Utils\DocsUtils;
use App\Utils\ExampleSchedules;
use App\Utils\GitHubUtils;
use App\Utils\HeroExperiment;
use App\Utils\HomeQuotes;
use App\Utils\TicketFees;
use App\Utils\UrlUtils;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
            'discoverEvents' => $this->discoverWallEvents(),
            'hero' => HeroExperiment::forPage(),
            // The operator's quotes, nexus only: the homepage elsewhere is a selfhost's own.
            'homeQuotes' => config('app.is_nexus') ? HomeQuotes::forPage() : [],
        ]);
    }

    /**
     * The events behind the homepage poster wall, the mobile strip and the discover rail.
     *
     * Same visibility rules as /browse: only events whose card shows a real image (own flyer, or
     * a talent/venue schedule's profile photo), so the wall is guaranteed visually rich posters.
     *
     * ONE event for each schedule, its soonest, and no more (DiscoveryUtils::onePerSchedule()),
     * as on /browse (BrowseWall). The wall, the phone strip, the rail and the structured list all
     * read this one collection, so the rule holds for all four. The wall above the fold is 25
     * pictures with no names under them, and a schedule's second poster is very often its
     * profile photo again. Until 2026-10 a schedule's other events followed once every schedule
     * had had its turn, so the list was never short: with sixteen schedules for the 25 places,
     * one of them was on the wall five times. A short list is this page's honest state now. The
     * wall fills the places left with its demo flyers, and the rail drops its pinned scroll
     * below four.
     *
     * Cached for `marketing.wall_cache_seconds`: this is five correlated subqueries plus an
     * excludeLikelyTest() regex pass, run on the single most-hit page on the site, and its answer
     * only moves when somebody publishes an event. Keyed on the app URL so a white-label nexus
     * install cannot be served another install's wall, and busted by forgetWallCache() from
     * Event's saved/deleted hooks - the admin Hide/Unhide button is rendered ON this page, so a
     * stale wall would contradict its own flash message and flip the event back on a re-click.
     *
     * A TTL of 0 (the test default) skips the cache entirely.
     */
    private function discoverWallEvents()
    {
        $limit = 25;
        $perSchedule = 1;

        // Chosen INSIDE the closure so the cached collection is already one per schedule, and
        // so the cache holds at most $limit models rather than the whole candidate pool.
        $build = fn () => DiscoveryUtils::onePerSchedule(
            DiscoveryUtils::candidates(
                $this->publicUpcomingEventsQuery()
                    ->where('is_hidden_from_discovery', false)
                    ->where(function ($sub) {
                        $sub->where(function ($f) {
                            $f->whereNotNull('flyer_image_url')
                                ->where('flyer_image_url', '!=', '');
                        })
                            ->orWhereHas('roles', function ($r) {
                                $r->whereIn('roles.type', ['talent', 'venue'])
                                    ->whereNotNull('roles.profile_image_url')
                                    ->where('roles.profile_image_url', '!=', '');
                            });
                    })
                    ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END, starts_at IS NULL, starts_at ASC, events.id ASC', [Carbon::today()]),
                $limit,
                $perSchedule
            ),
            $limit
        );

        $ttl = (int) config('marketing.wall_cache_seconds');

        if ($ttl <= 0) {
            return $build();
        }

        return Cache::remember(self::wallCacheKey(), $ttl, $build);
    }

    /**
     * The cache key discoverWallEvents() reads and writes.
     *
     * Per app URL: a white-label nexus install shares this process's cache store on the hosted
     * deploy and must never be served another install's wall.
     */
    public static function wallCacheKey(): string
    {
        return 'marketing.wall.'.md5((string) config('app.url'));
    }

    /**
     * The cache key browseWall() reads and writes: which events and listings /browse's wall is
     * chosen from. Named for its shape (v2: local and network ids, the teaser and the count): a
     * copy cached under the old name by the code before it would not hold the new keys.
     */
    public static function browseCacheKey(): string
    {
        return self::wallCacheKey().'.browse.v2';
    }

    /**
     * Drop the cached homepage wall, and what /browse's wall is chosen from.
     *
     * Called from Event's saved/deleted hooks (see Event::WALL_CACHE_FIELDS) and from the admin
     * discovery toggle. Two Cache::forgets, so it is cheap enough to run on every qualifying
     * save; the next hit on each page pays for its rebuild.
     */
    public static function forgetWallCache(): void
    {
        Cache::forget(self::wallCacheKey());
        Cache::forget(self::browseCacheKey());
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
            // Real upcoming shows from talent schedules, used as the page's proof
            // rail. Same visibility rules as /browse and the homepage: only events
            // whose card resolves to a real image, so no placeholder ever ships.
            // The section hides itself entirely when this comes back empty - it is
            // never padded with demo flyers, which would read as fake proof. Spread
            // across schedules for the same reason: a rail of one schedule's dates
            // proves less than a rail of several. Note the quota is keyed on the
            // schedule the card credits, which for an act playing a claimed venue can
            // be the VENUE, so this spreads rooms as readily as acts. The view wants 8
            // or 4 exactly, so the spread has to reorder rather than drop or the rail
            // can fall through a threshold.
            'talentEvents' => DiscoveryUtils::spread(
                DiscoveryUtils::candidates(
                    $this->publicUpcomingEventsQuery()
                        ->where('is_hidden_from_discovery', false)
                        ->whereHas('roles', function ($r) {
                            $r->where('roles.type', 'talent');
                        })
                        ->where(function ($sub) {
                            $sub->where(function ($f) {
                                $f->whereNotNull('flyer_image_url')
                                    ->where('flyer_image_url', '!=', '');
                            })
                                ->orWhereHas('roles', function ($r) {
                                    $r->where('roles.type', 'talent')
                                        ->whereNotNull('roles.profile_image_url')
                                        ->where('roles.profile_image_url', '!=', '');
                                });
                        })
                        ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END, starts_at IS NULL, starts_at ASC, events.id ASC', [Carbon::today()]),
                    8
                ),
                8
            ),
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
                    $fields = $role->getEventCustomFields();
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
                    $fields = $role->getEventCustomFields();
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
     * Search page
     */
    public function search(Request $request)
    {
        $query = trim($request->input('q', ''));
        $schedules = collect();
        $events = collect();
        $networkEvents = collect();

        if (strlen($query) >= 2) {
            $escapedQuery = str_replace(['%', '_'], ['\\%', '\\_'], $query);

            $excludeCountry = strtolower(trim((string) config('app.search_exclude_country', '')));

            $schedules = Role::where(function ($q) use ($escapedQuery) {
                $q->where('subdomain', 'like', $escapedQuery.'%')
                    ->orWhere('name', 'like', '%'.$escapedQuery.'%')
                    ->orWhere('city', 'like', '%'.$escapedQuery.'%')
                    ->orWhere('short_description', 'like', '%'.$escapedQuery.'%');
            })
                ->where($this->publicScheduleFilter())
                // Explicit, because demoContent() below is null-safe by necessity and so no longer
                // filters these rows out as a side effect of NULL propagation, the way the
                // `subdomain != ...` pair it replaced did. A schedule with no subdomain has no
                // guest URL, so a result card for it would link nowhere.
                ->whereNotNull('subdomain')
                ->whereNot(fn ($q) => $q->demoContent())
                // A schedule a platform admin hid from discovery is not suggested here either.
                ->whereNot(fn ($q) => $q->hiddenFromDiscovery())
                ->when($excludeCountry !== '', function ($q) use ($excludeCountry) {
                    // strict: only schedules with a known country other than the excluded one
                    $q->whereNotNull('country_code')
                        ->where('country_code', '!=', '')
                        ->whereRaw('LOWER(country_code) != ?', [$excludeCountry]);
                })
                ->orderBy('name')
                ->limit(12)
                ->get();

            // Spread like the other discovery surfaces. It can never hide a match: the pool is
            // drawn from the SAME LIKE, so a lookup that only one schedule answers still returns
            // every one of its events, just with the near-duplicates moved down the list.
            $events = DiscoveryUtils::spread(
                DiscoveryUtils::candidates(
                    $this->publicUpcomingEventsQuery()
                        ->where(function ($q) use ($escapedQuery) {
                            $q->where('name', 'like', '%'.$escapedQuery.'%')
                                ->orWhere('short_description', 'like', '%'.$escapedQuery.'%');
                        })
                        ->where('is_hidden_from_discovery', false)
                        // Same order as the homepage wall: dated events from today first, soonest first, then the
                        // recurring series whose starts_at is the date the series BEGAN (already past), then
                        // undated rows. A plain starts_at sort put a weekly night that started last year ahead
                        // of next week's one-offs, contradicting the /search page's own "soonest first".
                        // The id tiebreak makes the spread's pick deterministic when events share a start.
                        ->orderByRaw('CASE WHEN starts_at >= ? THEN 0 ELSE 1 END, starts_at IS NULL, starts_at ASC, events.id ASC', [Carbon::today()]),
                    12
                ),
                12
            );

            // Events other Event Schedule sites share with this one. They have no schedule row
            // here to be found by, so their schedule's name, venue and city are matched as well:
            // otherwise a search for the schedule itself (its name is the obvious thing to type)
            // finds none of its events. listable() is what /browse shows - approved instance,
            // image fetched, not blocked or past - and the intake already applied the
            // excluded-country policy. Soonest first, like /browse's network section.
            if (config('app.is_nexus')) {
                $networkEvents = FederatedEvent::listable()
                    ->where(function ($q) use ($escapedQuery) {
                        $like = '%'.$escapedQuery.'%';
                        $q->where('name', 'like', $like)
                            ->orWhere('short_description', 'like', $like)
                            ->orWhere('schedule_name', 'like', $like)
                            ->orWhere('venue_name', 'like', $like)
                            ->orWhere('city', 'like', $like);
                    })
                    ->orderBy('next_occurrence_at')
                    ->orderBy('id')
                    ->limit(12)
                    ->get();
            }
        }

        return view('marketing.search', [
            'query' => $query,
            'searched' => strlen($query) >= 2,
            'schedules' => $schedules,
            'events' => $events,
            // The date, time, place and source host exactly as /browse's posters from other sites
            // word them, each with its blurb.
            'networkCards' => BrowseWall::remote($networkEvents)['tiles'],
        ]);
    }

    /**
     * Browse page - highlights upcoming public events across the platform.
     */
    public function browse(Request $request)
    {
        $isAdmin = auth()->check() && auth()->user()->isAdmin();

        $now = Carbon::now('UTC');

        // Normalise every filter to a scalar BEFORE the query. filled() is true for an array too,
        // so ?country[]=US used to reach strtoupper(array) - a TypeError, i.e. a 500 on this
        // public page.
        $scalar = fn (string $key) => is_scalar($request->input($key)) ? trim((string) $request->input($key)) : '';

        $federatedCountry = strtoupper($scalar('country'));
        // Everything one site publishes here: installs' "See your listings" and the review screen.
        $federatedInstance = $scalar('instance');
        $show = $scalar('show');
        // `language`, not `lang`: ?lang= also sets the page's own language for a guest
        // (SetUserLanguage). An old link's `lang` is read only beside `show` or `instance`, where
        // it can only have meant the filter.
        $federatedLanguage = $scalar('language') !== ''
            ? $scalar('language')
            : ($show !== '' || $federatedInstance !== '' ? $scalar('lang') : '');

        // "From other sites": asked for, or implied by any of its filters or its page size.
        $networkView = $show === 'network'
            || $federatedInstance !== '' || $federatedCountry !== '' || $scalar('language') !== ''
            || $request->has('federated_limit');

        // Admins also see hidden events so they can restore them. Deliberately NOT spread and
        // NOT widened: this is a moderation list, where demoting an event past the 50th row
        // would put it out of reach of the person whose job is to find it. The mixed wall only.
        $hiddenEvents = $isAdmin && ! $networkView
            ? $this->publicUpcomingEventsQuery()
                ->where('is_hidden_from_discovery', true)
                ->orderByRaw('starts_at IS NULL, starts_at ASC')
                ->limit(50)
                ->get()
            : collect();

        // And the schedules hidden whole ("Hide schedule"), newest first, each with its Unhide.
        $hiddenSchedules = $isAdmin && ! $networkView
            ? DiscoveryHiddenSchedule::with('role')->latest()->latest('id')->limit(100)->get()->filter(fn ($row) => $row->role)
            : collect();

        // The mixed wall: one poster for each schedule, local and from other sites, soonest first
        // (BrowseWall), the count of what other sites have on, and the next few of theirs.
        [$items, $more, $networkTotal, $teaser] = $this->browseWall($now);

        $networkItems = collect();
        $federatedTotal = 0;
        $federatedLimit = BrowseWall::LIMIT;
        $nextHash = null;
        $instanceListing = null;

        if ($networkView) {
            $instanceId = (int) ($federatedInstance !== '' ? UrlUtils::decodeId($federatedInstance) : 0);

            $listings = FederatedEvent::listable()
                ->when($federatedCountry !== '', fn ($q) => $q->where('country_code', $federatedCountry))
                ->when($federatedLanguage !== '', fn ($q) => $q->where('language', $federatedLanguage))
                // Keyed on the raw string, NEVER on the decoded id. decodeId() returns null for an
                // unreadable hash, so when($instanceId) would fall through and serve the whole
                // network as though no site had been asked for. Cast to 0, it matches nothing.
                ->when($federatedInstance !== '', fn ($q) => $q->where('federated_instance_id', $instanceId))
                ->orderBy('next_occurrence_at')
                ->orderBy('id')
                ->limit(BrowseWall::NETWORK_POOL)
                ->get();

            $all = BrowseWall::networkPick($listings, $now);
            $federatedTotal = $all->count();
            // 24 at a time, up to 192: past that a country narrows it better than scrolling.
            $federatedLimit = min(max((int) $request->input('federated_limit', BrowseWall::LIMIT), BrowseWall::LIMIT), self::NETWORK_VIEW_CAP);
            $federatedLimit -= $federatedLimit % BrowseWall::LIMIT;
            $networkItems = $all->take($federatedLimit)->values();

            // "Show more" lands on the first poster it adds (its link names it), not at the top.
            if ($all->count() > $federatedLimit) {
                $nextHash = UrlUtils::encodeId($all->values()[$federatedLimit]->id);
            }

            if ($federatedInstance !== '') {
                $instanceListing = $listings->first();
            }
        }

        // Structured data names this site's own events only: a listing is another site's page.
        $events = $items->filter(fn ($item) => $item instanceof Event)->values();

        return view('marketing.browse', [
            'events' => $events,
            'networkView' => $networkView,
            'wall' => BrowseWall::build($networkView ? $networkItems : $items, $networkView ? [] : $more, $now),
            'teaser' => $networkView ? null : BrowseWall::build($teaser, [], $now, plain: true),
            'networkTotal' => $networkTotal,
            'nextHash' => $nextHash,
            'instanceListing' => $instanceListing,
            'hidden' => BrowseWall::build($hiddenEvents, [], $now, plain: true),
            'browseAdmin' => $isAdmin,
            'hiddenEvents' => $hiddenEvents,
            'hiddenSchedules' => $hiddenSchedules,
            'federatedTotal' => $federatedTotal,
            'federatedLimit' => $federatedLimit,
            'federatedCountries' => $networkView ? $this->federatedFilterValues('country_code') : [],
            'federatedLanguages' => $networkView ? $this->federatedFilterValues('language') : [],
            'federatedCountry' => $federatedCountry,
            'federatedLanguage' => $federatedLanguage,
            'federatedInstance' => $federatedInstance,
        ]);
    }

    /** The most listings the "From other sites" view shows, 24 at a time. */
    public const NETWORK_VIEW_CAP = 192;

    /** Listings from other sites shown after the mixed wall, beside "See all". */
    public const NETWORK_TEASER = 6;

    /**
     * What /browse's mixed wall is made of: local events and listings from other sites, one for
     * each schedule (BrowseWall::pickMixed(), at most BrowseWall::NETWORK_CAP from other sites),
     * the schedules among the local ones that have more, the count of listings other sites have
     * on, and the next few of theirs that are not on the wall.
     *
     * Two reads make the local pool. Dated events that have not ended, a few per owning schedule
     * (DiscoveryUtils::candidates()), in the order they are on: what is running now first, then
     * by start. And every series, because when a series is next on cannot be asked of SQL - the
     * rhythm, the skipped dates and the end of the run are Event::nextOccurrenceFrom()'s.
     * Listings come from FederatedEvent::listable(), and when each is next on is worked out from
     * its own dates (BrowseWall::nextListing()).
     *
     * "Not ended" is in the SQL, before the pool is cut, on purpose. Chosen afterwards, a studio
     * with three classes already over today had no row left in its three places, and was off the
     * wall with one on tonight. It is start plus length, and SIX HOURS for an event with no
     * length recorded, which is BrowseWall::NO_LENGTH_HOURS: the two must agree, or the pool
     * holds rows the pick then throws away.
     *
     * Only events whose poster shows a picture (own flyer, or a talent/venue schedule's profile
     * photo); a listing always has one. The FAQ on the page describes these rules, so keep the two
     * in step.
     *
     * The ids are cached with the homepage wall's (marketing.wall_cache_seconds, 0 in tests) and
     * dropped with it. Each request reloads those rows through the same visibility rules
     * (listable() for a listing, so an admin's Hide is immediate) and picks again, so an event that
     * has ended or been unpublished since is gone at once and only a NEW event waits out the cache.
     *
     * @return array{0: Collection, 1: array<string, bool>, 2: int, 3: Collection}
     */
    private function browseWall(Carbon $now): array
    {
        $listed = fn () => $this->publicEventsQuery()
            ->where('is_hidden_from_discovery', false)
            ->where(function ($sub) {
                $sub->where(function ($f) {
                    $f->whereNotNull('flyer_image_url')
                        ->where('flyer_image_url', '!=', '');
                })
                    ->orWhereHas('roles', function ($r) {
                        $r->whereIn('roles.type', ['talent', 'venue'])
                            ->whereNotNull('roles.profile_image_url')
                            ->where('roles.profile_image_url', '!=', '');
                    });
            });

        $build = function () use ($listed, $now) {
            $at = $now->format('Y-m-d H:i:s');

            $dated = DiscoveryUtils::candidates(
                $listed()
                    ->whereNull('days_of_week')
                    ->whereNotNull('starts_at')
                    ->whereRaw(
                        'DATE_ADD(starts_at, INTERVAL ROUND(IF(duration IS NULL OR duration <= 0, ?, duration) * 60) MINUTE) >= ?',
                        [BrowseWall::NO_LENGTH_HOURS, $at]
                    )
                    ->orderByRaw('GREATEST(starts_at, ?) ASC, events.id ASC', [$at]),
                BrowseWall::LIMIT,
                1
            );

            $series = $listed()
                ->whereNotNull('days_of_week')
                ->orderByDesc('events.id')
                ->limit(BrowseWall::SERIES)
                ->get();

            $listings = FederatedEvent::listable()
                ->orderBy('next_occurrence_at')
                ->orderBy('id')
                ->limit(BrowseWall::NETWORK_POOL)
                ->get();

            $pool = $dated->concat($series);
            $picked = BrowseWall::pickMixed($pool, $listings, BrowseWall::LIMIT, BrowseWall::NETWORK_CAP, $now);
            $local = $picked->filter(fn ($item) => $item instanceof Event)->values();
            $remote = $picked->filter(fn ($item) => $item instanceof FederatedEvent)->pluck('id')->all();
            $network = BrowseWall::networkPick($listings, $now);

            return [
                'ids' => $local->pluck('id')->all(),
                'remote' => $remote,
                'more' => BrowseWall::schedulesWithMore($pool, $local, $now),
                'network_total' => $network->count(),
                'teaser' => $network->reject(fn ($listing) => in_array($listing->id, $remote, true))
                    ->take(self::NETWORK_TEASER)->pluck('id')->values()->all(),
            ];
        };

        $ttl = (int) config('marketing.wall_cache_seconds');
        $chosen = $ttl > 0 ? Cache::remember(self::browseCacheKey(), $ttl, $build) : $build();

        $events = ($chosen['ids'] ?? []) ? $listed()->whereIn('events.id', $chosen['ids'])->get() : collect();
        // The wall's listings and the next few after it, in one read.
        $remoteIds = array_merge($chosen['remote'] ?? [], $chosen['teaser'] ?? []);
        $read = $remoteIds ? FederatedEvent::listable()->whereIn('id', $remoteIds)->get() : collect();
        $listings = $read->whereIn('id', $chosen['remote'] ?? [])->values();
        $teaser = BrowseWall::networkPick($read->whereIn('id', $chosen['teaser'] ?? [])->values(), $now);

        return [
            BrowseWall::pickMixed($events, $listings, BrowseWall::LIMIT, BrowseWall::NETWORK_CAP, $now),
            $chosen['more'] ?? [],
            (int) ($chosen['network_total'] ?? 0),
            $teaser,
        ];
    }

    /**
     * Distinct filter values actually present in the federated corpus, so the
     * dropdowns never offer a choice that returns nothing.
     */
    private function federatedFilterValues(string $column): array
    {
        return FederatedEvent::listable()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->all();
    }

    /**
     * Record a click sent out to a federated instance.
     *
     * Fired by a beacon rather than by routing the link through a redirect: the
     * card's href must stay a direct, followable link to the origin, because that
     * backlink IS what federation offers operators. A tracking redirect would point
     * the link at this domain and quietly destroy it.
     */
    public function federatedClick(Request $request, string $hash)
    {
        abort_unless(config('app.is_nexus'), 404);

        // Resolved through listable() so counts cannot be inflated by posting hashes for
        // listings that are blocked, expired, or from an unapproved instance.
        $event = FederatedEvent::listable()
            ->whereKey(UrlUtils::decodeId($hash))
            ->first();

        if ($event) {
            FederationClicksDaily::incrementClick($event->federated_instance_id);
        }

        return response()->noContent();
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
     * Admin-only: toggle whether an event is hidden from the platform discovery
     * surfaces (homepage Discover, /browse, /search). Does not unpublish the event.
     */
    /**
     * Block or unblock a federated listing from the browse page.
     *
     * Lives here rather than on AdminFederationController because /browse is served
     * from the base domain, while the admin routes sit behind the app-subdomain group:
     * posting there gets 302'd by RedirectToAppSubdomain, which browsers replay as GET
     * (405). Same shape as toggleEventDiscovery below, which solves this for local events.
     *
     * Being outside the admin route group means EnsureUserIsAdmin never runs, and isAdmin()
     * alone knows nothing about the password re-confirmation window - so this action, a
     * verbatim duplicate of the in-gate AdminFederationController::blockEvent(), would
     * otherwise be the one way to moderate the platform without a current confirmation.
     * Ask AdminReauthUtils directly instead. The session reaches here because
     * AppServiceProvider::defaultHostedSessionDomain() scopes the cookie to the base domain.
     */
    public function toggleFederatedBlock(string $hash)
    {
        abort_unless(config('app.is_nexus'), 404);
        abort_unless(auth()->check() && auth()->user()->isAdmin(), 403);

        if (! AdminReauthUtils::isCurrent(request()->session())) {
            return back()->with('error', __('messages.admin_confirm_password'));
        }

        $listing = FederatedEvent::findOrFail(UrlUtils::decodeIdOrFail($hash));
        $listing->isBlocked() ? $listing->unblock() : $listing->block();

        AuditService::log(
            AuditService::ADMIN_FEDERATION_BLOCK_EVENT,
            auth()->id(),
            'FederatedEvent',
            $listing->id,
            null,
            ['blocked' => $listing->isBlocked()],
            $listing->isBlocked() ? 'Blocked federated listing' : 'Unblocked federated listing',
        );

        return back()->with('message', __('messages.saved'));
    }

    /**
     * Hide or unhide a local event from the browse wall.
     *
     * Same gate reasoning as toggleFederatedBlock above: served from the base domain, outside the
     * admin route group, so the re-confirmation window has to be checked by hand.
     */
    public function toggleEventDiscovery(Request $request, string $hash)
    {
        abort_unless(auth()->check() && auth()->user()->isAdmin(), 403);

        if (! AdminReauthUtils::isCurrent($request->session())) {
            return $this->discoveryRefused($request);
        }

        $event = Event::findOrFail(UrlUtils::decodeIdOrFail($hash));
        // The pills and Undo say which state they want, so a double press cannot flip it back; a
        // post that does not say still flips, as this action always has.
        $event->is_hidden_from_discovery = $request->has('hide')
            ? $request->boolean('hide')
            : ! $event->is_hidden_from_discovery;
        $event->save();

        // The save() above already busts it through Event's saved hook. Repeated here because
        // this button is rendered ON the cached page: the redirect below re-renders the wall
        // immediately, and a stale one would show the badge and the flash contradicting each
        // other and flip the event back the next time it is clicked.
        self::forgetWallCache();

        AuditService::log(
            'event.toggle_discovery',
            auth()->id(),
            Event::class,
            $event->id,
            null,
            ['is_hidden_from_discovery' => $event->is_hidden_from_discovery],
        );

        $said = $event->is_hidden_from_discovery
            ? 'Event hidden from discovery'
            : 'Event restored to discovery';

        return $this->backToDiscovery($request, 'message', $said, [
            'undo' => [
                'action' => route('marketing.discovery.toggle', $event->hashedId()),
                'hide' => ! $event->is_hidden_from_discovery,
            ],
        ]);
    }

    /**
     * Hide or unhide every event FROM a schedule (Event::constrainFromSchedule()) on the homepage,
     * /browse, /search, /for-talent and the global sitemap, and the schedule from /search's
     * schedule results. Its own pages are not touched.
     *
     * The same gate as toggleEventDiscovery() and for the same reason. Not a flip: the form says
     * hide=1 or hide=0, so a double press, or Undo pressed twice, lands where it was meant to.
     * The row lives in its own table, whose write fires no model hook, so the wall's cache is
     * dropped here by hand.
     */
    public function toggleScheduleDiscovery(Request $request, string $hash)
    {
        abort_unless(auth()->check() && auth()->user()->isAdmin(), 403);

        if (! AdminReauthUtils::isCurrent($request->session())) {
            return $this->discoveryRefused($request);
        }

        $role = Role::findOrFail(UrlUtils::decodeIdOrFail($hash));
        $hide = $request->boolean('hide');

        if ($hide) {
            DiscoveryHiddenSchedule::firstOrCreate(['role_id' => $role->id]);
        } else {
            DiscoveryHiddenSchedule::where('role_id', $role->id)->delete();
        }

        self::forgetWallCache();

        AuditService::log(
            AuditService::ADMIN_DISCOVERY_HIDE_SCHEDULE,
            auth()->id(),
            'Role',
            $role->id,
            null,
            ['hidden' => $hide],
            $hide ? 'Hid a schedule from discovery' : 'Restored a schedule to discovery',
        );

        // What the press moved: its upcoming events that discovery would otherwise list. Counted
        // with the hidden schedules left in, so the number is the same before and after the write.
        $count = Event::constrainFromSchedule($this->publicUpcomingEventsQuery(hiddenSchedulesToo: true), $role->id)
            ->where('is_hidden_from_discovery', false)
            ->count();
        $events = $count === 1 ? '1 upcoming event' : $count.' upcoming events';

        $said = match (true) {
            $hide && $count > 0 => $events.' from '.$role->name.($count === 1 ? ' is' : ' are').' now hidden from the homepage, Browse and search.',
            $hide => $role->name.' is now hidden from the homepage, Browse and search. It has no upcoming events listed.',
            $count > 0 => $role->name.' is back on the homepage, Browse and search, with '.$events.'.',
            default => $role->name.' is back on the homepage, Browse and search.',
        };

        return $this->backToDiscovery($request, 'message', $said, [
            'undo' => [
                'action' => route('marketing.discovery.schedule', UrlUtils::encodeId($role->id)),
                'hide' => ! $hide,
            ],
            // The lasting way back: /search leaves a hidden schedule out even for an admin.
            'list' => $hide ? route('marketing.browse').'#hidden-schedules' : null,
        ]);
    }

    /** The session key a homepage discovery note waits under for discoveryControls(). */
    private const HOME_NOTICE = 'discovery_notice_home';

    /**
     * A platform admin's pills for the homepage rail's cards, and the note left by the last one
     * pressed there, as HTML for the page to put in place.
     *
     * The homepage is served from the edge's one anonymous copy to everyone, signed-in visitors
     * included (docs/CACHING.md), so anything drawn for an admin on the server never reaches them.
     * The page asks here after it loads, when the browser holds es_signed_in (MarkSignedIn). Named
     * outside marketing.*, so CacheableMarketingResponse can never mark it public, and said
     * private besides. Each card's state is read now, not from the copy: the edge can show a card
     * for up to ten minutes after it was hidden, and its pill then offers the way back.
     */
    public function discoveryControls(Request $request)
    {
        $private = ['Cache-Control' => 'private, no-store'];

        // An ordinary signed-in visitor asks too (the cookie does not say who is an admin). Their
        // flash is kept for the page it was meant for.
        $request->session()->reflash();

        if (! $request->user()?->isAdmin()) {
            return response()->noContent(204, $private);
        }

        $ids = collect(explode(',', (string) $request->query('events')))
            ->take(30)
            ->map(fn ($hash) => UrlUtils::decodeId(trim($hash)))
            ->filter()
            ->all();

        $events = Event::with(['roles', 'creatorRole'])->whereIn('id', $ids)->get();
        $cardRoles = $events->mapWithKeys(fn (Event $event) => [$event->id => $event->getViewableRole()]);
        $hiddenSchedules = DiscoveryHiddenSchedule::whereIn('role_id', $cardRoles->filter()->pluck('id'))
            ->pluck('role_id')
            ->flip();

        $cards = [];

        foreach ($events as $event) {
            $cardRole = $cardRoles[$event->id];
            // Offered only where hiding the schedule takes this card away: never a curator's listing.
            $schedule = $cardRole && $event->isFromSchedule($cardRole) ? $cardRole : null;
            $scheduleHidden = $schedule && $hiddenSchedules->has($schedule->id);

            $cards[$event->hashedId()] = [
                'html' => view('marketing.partials.home-discovery-pills', [
                    'event' => $event,
                    'schedule' => $schedule,
                    'scheduleHidden' => $scheduleHidden,
                ])->render(),
                'dim' => $event->is_hidden_from_discovery || $scheduleHidden,
            ];
        }

        $notice = $request->session()->pull(self::HOME_NOTICE);

        return response()->json([
            'cards' => (object) $cards,
            'notice' => is_array($notice) ? view('marketing.partials.home-discovery-notice', ['notice' => $notice])->render() : null,
        ], 200, $private);
    }

    /**
     * Where a discovery pill returns the admin to: a fixed page for each anchor the forms send,
     * never the Referer. back() reads the Referer and then the session's last page, and the hosted
     * session is shared with the app's subdomains, so without one it could land on the admin
     * area. A post that names no anchor goes back() as it always has.
     */
    private function discoveryTarget(Request $request): ?string
    {
        return match ($request->input('anchor')) {
            'discover' => route('marketing.index').'#discover',
            'events' => route('marketing.browse').'#events',
            'hidden-events' => route('marketing.browse').'#hidden-events',
            'hidden-schedules' => route('marketing.browse').'#hidden-schedules',
            default => null,
        };
    }

    /**
     * Back to where the pill was pressed, with the flash /browse has always printed ($key) and the
     * notice the homepage and /browse's sections print: $said, plus Undo or a link, and the anchor
     * it was pressed at ('at'), so the section the page lands on is the one that says it.
     */
    private function backToDiscovery(Request $request, string $key, string $said, array $notice): RedirectResponse
    {
        $target = $this->discoveryTarget($request);

        // The homepage is the edge's anonymous copy, so nothing reads a flash there: the page asks
        // discoveryControls() for the note after it loads. Kept until that request takes it, not
        // flashed, because the page's own beacons reach the session first and would age a flash.
        if ($request->input('anchor') === 'discover') {
            $request->session()->put(self::HOME_NOTICE, $notice + ['text' => $said]);

            return redirect()->to($target);
        }

        return ($target ? redirect()->to($target) : back())
            ->with($key, $said)
            ->with('discovery_notice', $notice + ['text' => $said, 'at' => $target ? $request->input('anchor') : null]);
    }

    /**
     * A lapsed password confirmation. The homepage printed nothing at all for this, and /browse
     * said "to access the admin area" with no way to do it: the notice links to the confirm page,
     * which returns through url.intended to the place the pill was pressed.
     */
    private function discoveryRefused(Request $request): RedirectResponse
    {
        $target = $this->discoveryTarget($request);

        if ($target) {
            $request->session()->put('url.intended', $target);
        }

        return $this->backToDiscovery($request, 'error', __('messages.admin_confirm_password'), [
            'text' => 'Confirm your password to hide or restore events, then press the button again.',
            'bad' => true,
            'confirm' => route('admin.password.confirm.show'),
        ]);
    }

    /**
     * Closure constraining a Role query to publicly listed, claimed, verified schedules.
     */
    private function publicScheduleFilter(): \Closure
    {
        return function ($q) {
            $q->where(function ($query) {
                $query->where(function ($q) {
                    $q->whereNotNull('email')
                        ->whereNotNull('email_verified_at');
                })->orWhere(function ($q) {
                    $q->whereNotNull('phone')
                        ->whereNotNull('phone_verified_at');
                });
            })
                ->where('is_deleted', false)
                ->where('is_unlisted', false)
                ->whereNotNull('user_id');
        };
    }

    /**
     * Base query for upcoming, public, non-demo events shown on the homepage Discover, /search
     * and /for-talent. Callers add hidden-state filtering, any text search, ordering and limits.
     *
     * "Upcoming" here is from the start of today (UTC), every series, and anything of a day or
     * longer that is still running. /browse asks a finer question (not ended, to the minute) and
     * builds on publicEventsQuery() itself.
     */
    private function publicUpcomingEventsQuery(bool $hiddenSchedulesToo = false): Builder
    {
        return $this->publicEventsQuery($hiddenSchedulesToo)
            ->where(function ($q) {
                $q->where('starts_at', '>=', Carbon::today())
                    ->orWhereNotNull('days_of_week')
                    ->orWhere(function ($q2) {
                        $q2->where('duration', '>=', 24)
                            ->whereRaw('DATE_ADD(starts_at, INTERVAL duration HOUR) >= ?', [Carbon::today()]);
                    });
            });
    }

    /**
     * Which events the platform's discovery surfaces may show at all, whenever they are on:
     * public, accepted by a listed schedule, not demo content, not a likely test and not from a
     * schedule a platform admin has hidden. Every caller adds its own rule about time.
     *
     * $hiddenSchedulesToo keeps a hidden schedule's events, for the one caller that has to count
     * them: the notice that says how many a "Hide schedule" took out.
     */
    private function publicEventsQuery(bool $hiddenSchedulesToo = false): Builder
    {
        $excludeCountry = strtolower(trim((string) config('app.search_exclude_country', '')));
        $publicScheduleFilter = $this->publicScheduleFilter();

        // creatorRole: every card renders the date in its own schedule's timezone.
        //
        // roles is ordered explicitly because the relation has no ordering of its own, and three
        // things read its FIRST element: getViewableRole() (the name and city on the card),
        // getGuestUrlData() via role()/venue (the card's href and the url in the ItemList JSON-LD)
        // and DiscoveryUtils::scheduleKey() (the schedule an event is counted against, on every surface).
        //
        // event_role.id, NOT roles.id. It is attachment order, which is what the unordered query
        // was already returning in practice - the join drives off the event_id index, whose leaves
        // are (event_id, PK) - so pinning it keeps serving the URLs production already serves.
        // roles.id would pin a DIFFERENT order: the schedule that registered earliest would take
        // the credit on every event it touches, so a venue from 2024 would out-rank every act it
        // books. withPivot('id') already selects the column, so this costs no extra read, and it
        // avoids the filesort that ordering by roles.id forces over the joined result.
        //
        // Scoped to discovery rather than added to Event::roles(), which guest pages, graphics and
        // emails all read. The sitemap deliberately keeps the natural order for the same reason.
        return Event::with(['roles' => fn ($q) => $q->orderBy('event_role.id'), 'creatorRole'])
            ->where('is_private', false)
            ->where('is_draft', false)
            ->where('is_cancelled', false)
            // A save keeps a password only on an unlisted event now, but older rows carry one while
            // listed, and every card here shows the event's name and flyer to anyone. /search
            // matches on its short description too.
            ->notPasswordProtected()
            // Only surface events a public schedule has actually accepted (is_accepted = true).
            // Pending (null) or rejected (false) curator associations stay out of discovery,
            // matching the guest portal, which never shows un-accepted events for a schedule.
            ->whereHas('roles', function ($q) use ($publicScheduleFilter) {
                $publicScheduleFilter($q);
                $q->where('event_role.is_accepted', true);
            })
            // Keep demo content out of the public showcase. See Role::scopeDemoContent() for why
            // that is a wider question than the subdomain shapes this used to test.
            //
            // Note this drops an event if ANY attached schedule is demo, where
            // SitemapController::eventQuery() instead binds its demo check to the same pivot row as
            // is_accepted, so a real schedule's event survives a demo curator picking it up. The
            // stricter rule here is what actually removes the reported "Wine & Jazz Evening", whose
            // only schedules are demo ones - but widening the predicate widens that exposure, so
            // the asymmetry is deliberate rather than overlooked.
            ->whereDoesntHave('roles', fn ($r) => $r->demoContent())
            // Keep throwaway "test" events (and events under "test"-named schedules) out too.
            ->excludeLikelyTest()
            // And every event FROM a schedule a platform admin hid with "Hide schedule": the ones
            // it owns and the ones it is on as a talent or venue, never a curator's listings
            // (Event::constrainFromSchedule() says why).
            ->unless($hiddenSchedulesToo, fn ($q) => Event::constrainNotOnHiddenSchedule($q))
            ->when($excludeCountry !== '', function ($q) use ($excludeCountry) {
                // strict: require at least one schedule with a known country, and exclude events
                // linked to any schedule in the configured country
                $q->whereHas('roles', function ($r) {
                    $r->whereNotNull('country_code')->where('country_code', '!=', '');
                })
                    ->whereDoesntHave('roles', function ($r) use ($excludeCountry) {
                        $r->whereRaw('LOWER(country_code) = ?', [$excludeCountry]);
                    });
            });
    }

    /**
     * Get the search index for the documentation pages.
     * Each entry has: page, section, description, url, category, keywords
     */
    protected function getDocSearchIndex(): array
    {
        $offered = $this->docFeaturesOffered();

        $r = [
            'getting_started' => route('marketing.docs.getting_started'),
            'creating_schedules' => route('marketing.docs.creating_schedules'),
            'schedule_styling' => route('marketing.docs.schedule_styling'),
            'managing_schedules' => route('marketing.docs.managing_schedules'),
            'creating_events' => route('marketing.docs.creating_events'),
            'ai_import' => route('marketing.docs.ai_import'),
            'sharing' => route('marketing.docs.sharing'),
            'newsletters' => route('marketing.docs.newsletters'),
            'tickets' => route('marketing.docs.tickets'),
            'subscriptions' => route('marketing.docs.subscriptions'),
            'gift_cards' => route('marketing.docs.gift_cards'),
            'allocated_seating' => route('marketing.docs.allocated_seating'),
            'vendor_maps' => route('marketing.docs.vendor_maps'),
            'appointments' => route('marketing.docs.appointments'),
            'event_graphics' => route('marketing.docs.event_graphics'),
            'analytics' => route('marketing.docs.analytics'),
            'account_settings' => route('marketing.docs.account_settings'),
            'scan_agenda' => route('marketing.docs.scan_agenda'),
            'boost' => route('marketing.docs.boost'),
            'selfhost_index' => route('marketing.docs.selfhost'),
            'selfhost_installation' => route('marketing.docs.selfhost.installation'),
            'selfhost_docker' => route('marketing.docs.selfhost.docker'),
            'selfhost_stripe' => route('marketing.docs.selfhost.stripe'),
            'selfhost_google_calendar' => route('marketing.docs.selfhost.google_calendar'),
            'selfhost_google_wallet' => route('marketing.docs.selfhost.google_wallet'),
            'selfhost_apple_wallet' => route('marketing.docs.selfhost.apple_wallet'),
            'selfhost_microsoft_calendar' => route('marketing.docs.selfhost.microsoft_calendar'),
            'selfhost_email' => route('marketing.docs.selfhost.email'),
            'selfhost_ai' => route('marketing.docs.selfhost.ai'),
            'selfhost_admin' => route('marketing.docs.selfhost.admin'),
            'selfhost_boost' => route('marketing.docs.selfhost.boost'),
            'selfhost_accessibility' => route('marketing.docs.selfhost.accessibility'),
            'saas_setup' => route('marketing.docs.saas.setup'),
            'saas_custom_domains' => route('marketing.docs.saas.custom_domains'),
            'saas_twilio' => route('marketing.docs.saas.twilio'),
            'saas_facebook_login' => route('marketing.docs.saas.facebook_login'),
            'saas_federation' => route('marketing.docs.saas.federation'),
            'saas_monetization' => route('marketing.docs.saas.monetization'),
            'selfhost_federation' => route('marketing.docs.selfhost.federation'),
            'developer_api' => route('marketing.docs.developer.api'),
            'developer_webhooks' => route('marketing.docs.developer.webhooks'),
            'embed_calendar_feature' => route('marketing.embed_calendar'),
            'embed_tickets_feature' => route('marketing.embed_tickets'),
            'referral_program' => route('marketing.docs.referral_program'),
        ];

        $index = [
            // ===== USER GUIDE =====

            // Getting Started
            ['page' => 'Getting Started', 'section' => 'Create Your Account', 'description' => 'Register with email or Google login to get started.', 'url' => $r['getting_started'].'#create-account', 'category' => 'User Guide', 'keywords' => 'register sign up'],
            ['page' => 'Getting Started', 'section' => 'Create Your Schedule', 'description' => 'Set up your first schedule with a unique URL.', 'url' => $r['getting_started'].'#create-schedule', 'category' => 'User Guide', 'keywords' => 'new schedule setup'],
            ['page' => 'Getting Started', 'section' => 'Schedule Types', 'description' => 'Choose between Event schedule (the standard kind), Venue, and Curator schedule types.', 'url' => $r['getting_started'].'#schedule-types', 'category' => 'User Guide', 'keywords' => 'event schedule standard talent performer venue curator type'],
            ['page' => 'Getting Started', 'section' => 'Customize Your Schedule', 'description' => 'What each section of the schedule form holds.', 'url' => $r['getting_started'].'#customize', 'category' => 'User Guide', 'keywords' => 'customize personalize configure'],
            ['page' => 'Getting Started', 'section' => 'Your Dashboard', 'description' => 'The page you land on after signing in: views, followers, revenue and live visitors, what is coming up, recent sales and followers, and the calendar.', 'url' => $r['getting_started'].'#dashboard', 'category' => 'User Guide', 'keywords' => 'dashboard home overview tiles views followers revenue realtime coming up recent activity customize add event'],
            ['page' => 'Getting Started', 'section' => 'Frequently Asked Questions', 'description' => 'Common questions about schedules, URLs, importing, getting paid, how people hear about new events, and claiming a page someone created for you.', 'url' => $r['getting_started'].'#faq', 'category' => 'User Guide', 'keywords' => 'faq help questions claim my venue page someone made a page for me get paid payment methods stripe paypal refund hear about new events subscribers'],
            ['page' => 'Getting Started', 'section' => 'Next Steps', 'description' => 'Links to related documentation for further setup.', 'url' => $r['getting_started'].'#next-steps', 'category' => 'User Guide', 'keywords' => ''],
            ['page' => 'Getting Started', 'section' => 'The Setup Guide', 'description' => 'The card that walks a new organizer from a first schedule to a live, shared page.', 'url' => $r['getting_started'].'#setup-guide', 'category' => 'User Guide', 'keywords' => 'setup guide steps first event share hide'],

            // Creating Schedules, in the order of the schedule form
            ['page' => 'Creating Schedules', 'section' => 'The Schedule Form', 'description' => 'Where the schedule form is, its sections and rows, and how the one Save works.', 'url' => $r['creating_schedules'].'#schedule-form', 'category' => 'User Guide', 'keywords' => 'edit schedule form sections rows save'],
            ['page' => 'Creating Schedules', 'section' => 'Saving', 'description' => 'The save bar: unsaved sections, what saving removes, and what a refused save asks you to check.', 'url' => $r['creating_schedules'].'#saving', 'category' => 'User Guide', 'keywords' => 'save bar unsaved saving removes check cancel discard'],
            ['page' => 'Creating Schedules', 'section' => 'Schedule Types', 'description' => 'Choose the right schedule type for your use case.', 'url' => $r['creating_schedules'].'#schedule-types', 'category' => 'User Guide', 'keywords' => 'event schedule standard talent performer venue curator'],
            ['page' => 'Creating Schedules', 'section' => 'Details', 'description' => 'Name, short description and description, language and time, and contact info.', 'url' => $r['creating_schedules'].'#details', 'category' => 'User Guide', 'keywords' => 'name description short description ai generator'],
            ['page' => 'Creating Schedules', 'section' => 'AI Details Generator', 'description' => 'Use AI to generate schedule descriptions (Enterprise).', 'url' => $r['creating_schedules'].'#ai-details-generator', 'category' => 'User Guide', 'keywords' => 'ai generate details description automatic'],
            ['page' => 'Creating Schedules', 'section' => 'First Day of Week', 'description' => 'Choose which day your schedule\'s calendar week starts on, in the Language and time row beside the timezone.', 'url' => $r['creating_schedules'].'#details-localization', 'category' => 'User Guide', 'keywords' => 'first day of week monday sunday calendar week start language and time timezone 24-hour advanced'],
            ['page' => 'Creating Schedules', 'section' => 'Language and second language', 'description' => 'The language you write in, from thirteen including Portuguese (Portugal) and Portuguese (Brazil), and a second language your schedule is translated into for visitors.', 'url' => $r['creating_schedules'].'#details-localization', 'category' => 'User Guide', 'keywords' => 'language second language translate into translation multilingual bilingual portuguese european portugal brazil pt-pt switcher visitors offer'],
            ['page' => 'Creating Schedules', 'section' => 'How automatic translation works', 'description' => 'What is translated, how soon (a run every 15 minutes), what translates it again, and the language switcher and ?lang= links visitors use.', 'url' => $r['creating_schedules'].'#details-translation', 'category' => 'User Guide', 'keywords' => 'automatic translation how long when appear retranslate re-translate switcher lang query parameter link language visitors ai translate'],
            ['page' => 'Creating Schedules', 'section' => 'Translation glossary', 'description' => 'Names automatic translation keeps exactly as written, and words with a fixed translation, matched as whole words. Changing the list translates again what uses a changed term.', 'url' => $r['creating_schedules'].'#details-glossary', 'category' => 'User Guide', 'keywords' => 'translation glossary keep name untranslated do not translate fixed translation terms whole word brand program organization weglot second language'],
            ['page' => 'Creating Schedules', 'section' => 'Contact Info', 'description' => 'Add contact methods to your schedule.', 'url' => $r['creating_schedules'].'#contact-info', 'category' => 'User Guide', 'keywords' => 'email phone website contact city country'],
            ['page' => 'Creating Schedules', 'section' => 'Announcement Bar', 'description' => 'Show an announcement banner at the top of your schedule\'s guest pages, and on its event pages too.', 'url' => $r['creating_schedules'].'#announcement-bar', 'category' => 'User Guide', 'keywords' => 'banner announcement message notice top of page'],
            ['page' => 'Creating Schedules', 'section' => 'Event Sources', 'description' => 'Follow event and venue schedules so all of their events appear on a curator automatically.', 'url' => $r['creating_schedules'].'#event-sources', 'category' => 'User Guide', 'keywords' => 'curator sources follow aggregate event schedule talent performer venue automatic city guide festival'],
            ['page' => 'Creating Schedules', 'section' => 'Address', 'description' => 'Configure location settings for your schedule.', 'url' => $r['creating_schedules'].'#address', 'category' => 'User Guide', 'keywords' => 'location map'],
            ['page' => 'Creating Schedules', 'section' => 'Merging Duplicates', 'description' => 'Merge a duplicate venue schedule into another, or bulk-merge look-alike venues from Following or a curator schedule, and look-alike participants from Following.', 'url' => $r['creating_schedules'].'#merge', 'category' => 'User Guide', 'keywords' => 'merge duplicate venue venues participant participants talent performer team combine consolidate merge into not duplicates unclaimed following listed twice someone new'],
            ['page' => 'Creating Schedules', 'section' => 'Style', 'description' => 'Visual styling options for your schedule.', 'url' => $r['creating_schedules'].'#style', 'category' => 'User Guide', 'keywords' => 'design theme appearance'],
            ['page' => 'Creating Schedules', 'section' => 'Page Content', 'description' => 'What your schedule page shows besides its events: social links, videos, a gallery, sponsors'.($offered['stay22'] ? ', a venue map and nearby accommodation.' : ' and a venue map.'), 'url' => $r['creating_schedules'].'#page-content', 'category' => 'User Guide', 'keywords' => 'page content public page social links videos gallery sponsors venue map'.($offered['stay22'] ? ' accommodation' : '').' videos & links'],
            ['page' => 'Creating Schedules', 'section' => 'Social Links', 'description' => 'Add your social links to your schedule page, each with a short link on your own schedule URL that counts its clicks.', 'url' => $r['creating_schedules'].'#social-links', 'category' => 'User Guide', 'keywords' => 'social links instagram facebook spotify short link vanity url custom slug forwarding redirect videos & links videos and links'],
            ['page' => 'Creating Schedules', 'section' => 'Videos', 'description' => 'Show YouTube videos on your schedule page, and hide the strip of your performers\' videos.', 'url' => $r['creating_schedules'].'#videos', 'category' => 'User Guide', 'keywords' => 'youtube videos video panel hide performers videos hide videos videos & links'],
            ['page' => 'Creating Schedules', 'section' => 'Gallery', 'description' => 'Show a gallery of photos of your venue, past events or team on your schedule page.', 'url' => $r['creating_schedules'].'#gallery', 'category' => 'User Guide', 'keywords' => 'gallery photos images pictures slideshow lightbox album upload'],
            ['page' => 'Creating Schedules', 'section' => 'Sponsors', 'description' => 'Showcase sponsor logos and links on your schedule page.', 'url' => $r['creating_schedules'].'#sponsors', 'category' => 'User Guide', 'keywords' => 'sponsors logos branding partners'],
            ['page' => 'Creating Schedules', 'section' => 'Venue map', 'description' => 'Show your venues as pins on a map on your schedule page, each with its logo.', 'url' => $r['creating_schedules'].'#venue-map', 'category' => 'User Guide', 'keywords' => 'venue map pins locations openstreetmap streets directions nearby approximate position address not found show map'],
            ['page' => 'Creating Schedules', 'section' => 'Accommodation', 'description' => 'Show nearby hotels and rentals on event pages, and earn affiliate commission.', 'url' => $r['creating_schedules'].'#accommodation', 'category' => 'User Guide', 'keywords' => 'accommodation hotels lodging stay22 affiliate commission where to stay travel booking rentals'],
            ['page' => 'Creating Schedules', 'section' => 'Customize', 'description' => 'Sub-schedules, custom fields, categories and custom labels.', 'url' => $r['creating_schedules'].'#customize', 'category' => 'User Guide', 'keywords' => 'customize personalize'],
            ['page' => 'Creating Schedules', 'section' => 'Sub-schedules', 'description' => 'Create categories to organize events within a schedule.', 'url' => $r['creating_schedules'].'#customize-subschedules', 'category' => 'User Guide', 'keywords' => 'groups categories organize'],
            ['page' => 'Creating Schedules', 'section' => 'Custom Fields', 'description' => 'Add custom fields to your events.', 'url' => $r['creating_schedules'].'#customize-custom-fields', 'category' => 'User Guide', 'keywords' => 'custom fields metadata request form validation pattern regex hint multiselect checklist show as filter room floor on event page public search shareable link'],
            ['page' => 'Creating Schedules', 'section' => 'Categories', 'description' => 'Customise the event categories shown on your schedule.', 'url' => $r['creating_schedules'].'#customize-categories', 'category' => 'User Guide', 'keywords' => 'categories custom rename add'],
            ['page' => 'Creating Schedules', 'section' => 'Custom Labels', 'description' => 'Override default labels shown on your schedule page.', 'url' => $r['creating_schedules'].'#customize-custom-labels', 'category' => 'User Guide', 'keywords' => 'custom labels text rename override buttons'],
            ['page' => 'Creating Schedules', 'section' => 'Engagement', 'description' => 'Configure visitor interaction features for your schedule.', 'url' => $r['creating_schedules'].'#engagement', 'category' => 'User Guide', 'keywords' => 'engagement interaction community'],
            ['page' => 'Creating Schedules', 'section' => 'Requests', 'description' => 'Configure public event request submissions.', 'url' => $r['creating_schedules'].'#engagement-requests', 'category' => 'User Guide', 'keywords' => 'submissions public requests custom questions extra fields validation pattern booking form required fields mandatory online in-person request terms guest without account phone number contact details who submitted reply to requester'],
            ['page' => 'Creating Schedules', 'section' => 'Mailing List', 'description' => 'For your visitors: the Stay up to date sign-up panel and the "Notify me" card on your pages, where they leave an email address, and whether subscribers are emailed about new events. Not your own email preferences.', 'url' => $r['creating_schedules'].'#engagement-mailing-list', 'category' => 'User Guide', 'keywords' => 'mailing list sign-up panel signup panel stay up to date subscribe subscribers followers notify me card tell me when tickets go on sale interest list visitors email capture show sign-up panel turn off advanced'],
            ['page' => 'Creating Schedules', 'section' => 'Fan Content', 'description' => 'Allow visitors to submit photos and videos to events.', 'url' => $r['creating_schedules'].'#engagement-fan-content', 'category' => 'User Guide', 'keywords' => 'fan content photos videos submissions'],
            ['page' => 'Creating Schedules', 'section' => 'Feedback', 'description' => 'Send feedback requests to attendees after events, and optionally publish the results.', 'url' => $r['creating_schedules'].'#engagement-feedback', 'category' => 'User Guide', 'keywords' => 'feedback reviews ratings attendees show feedback publicly public reviews delay'],
            ['page' => 'Creating Schedules', 'section' => 'Carpool', 'description' => 'Enable carpool matching for event attendees.', 'url' => $r['creating_schedules'].'#engagement-carpool', 'category' => 'User Guide', 'keywords' => 'carpool ride sharing matching driver attendee'],
            ['page' => 'Creating Schedules', 'section' => 'Tickets', 'description' => 'The ticket presets new events start from, and gift cards.', 'url' => $r['creating_schedules'].'#tickets', 'category' => 'User Guide', 'keywords' => 'tickets ticket presets gift cards default tickets gift cards tab'],
            ['page' => 'Creating Schedules', 'section' => 'Ticket Presets', 'description' => 'Named ticket setups new events start from, and the owner\'s switch that has the team pick from them instead of typing prices.', 'url' => $r['creating_schedules'].'#ticket-presets', 'category' => 'User Guide', 'keywords' => 'ticket presets default tickets price team members staff pick lock cash regular special free event'],
            ['page' => 'Creating Schedules', 'section' => 'Gift Cards', 'description' => 'Sell gift cards that buyers send by email, from the Gift cards row of the schedule\'s Tickets tab.', 'url' => $r['creating_schedules'].'#gift-cards', 'category' => 'User Guide', 'keywords' => 'gift cards section gift cards tab tickets'],
            ['page' => 'Creating Schedules', 'section' => 'Reminders', 'description' => 'The email ticket holders and registered guests get before an event, when it is on by default and when it goes out.', 'url' => $r['creating_schedules'].'#ticket-reminders', 'category' => 'User Guide', 'keywords' => 'reminder reminders email before event tomorrow ticket holders attendees no-shows notification default on off free plan'],
            ['page' => 'Creating Schedules', 'section' => 'Settings', 'description' => 'Configure general schedule settings.', 'url' => $r['creating_schedules'].'#settings', 'category' => 'User Guide', 'keywords' => 'configuration options preferences'],
            ['page' => 'Creating Schedules', 'section' => 'Schedule URL', 'description' => 'Your schedule\'s address, and a custom domain for it.', 'url' => $r['creating_schedules'].'#settings-general', 'category' => 'User Guide', 'keywords' => 'schedule url address subdomain path custom domain'],
            ['page' => 'Creating Schedules', 'section' => 'Custom Domain', 'description' => 'Set up a custom domain for your schedule using Direct (CNAME) or Redirect (Cloudflare) mode.', 'url' => $r['creating_schedules'].'#custom-domain', 'category' => 'User Guide', 'keywords' => 'custom domain cname dns branded url'],
            ['page' => 'Creating Schedules', 'section' => 'New Events', 'description' => 'The visibility, URL pattern, category and curator schedules every new event starts with, and the fields of the AI import form.', 'url' => $r['creating_schedules'].'#settings-new-events', 'category' => 'User Guide', 'keywords' => 'new events defaults default visibility public draft internal unlisted event url pattern slug default category default curator schedules import form fields ai import update all events advanced'],
            ['page' => 'Creating Schedules', 'section' => 'URL Pattern Variables', 'description' => 'The variables an event URL pattern can use.', 'url' => $r['creating_schedules'].'#url-pattern-variables', 'category' => 'User Guide', 'keywords' => 'url pattern variables slug event link'],
            ['page' => 'Creating Schedules', 'section' => 'Notifications', 'description' => 'Choose your own email notifications for a schedule, and whether its email subscribers get a digest of new events.', 'url' => $r['creating_schedules'].'#settings-notifications', 'category' => 'User Guide', 'keywords' => 'notifications email alerts new event requests ticket sale feedback poll installment payments digest announce new events subscribers shared mailbox'],
            ['page' => 'Creating Schedules', 'section' => 'Shared Notification Address', 'description' => 'Send a copy of a schedule\'s notifications, such as new event requests, to a shared mailbox your team works from.', 'url' => $r['creating_schedules'].'#notification-email', 'category' => 'User Guide', 'keywords' => 'shared mailbox team inbox notification address copy send notifications to another email confirm stop unsubscribe'],
            ['page' => 'Creating Schedules', 'section' => 'Push Notifications', 'description' => 'Get schedule notifications in your browser and on your phone, in addition to email.', 'url' => $r['creating_schedules'].'#notifications-push', 'category' => 'User Guide', 'keywords' => 'push notifications browser mobile device test onesignal enable push ios home screen'],
            ['page' => 'Creating Schedules', 'section' => 'Advanced Settings', 'description' => $offered['promotions'] ? 'The accessibility widget, declining other schedules\' promotions, and listing the schedule on the network.' : 'The accessibility widget, and listing the schedule on the network.', 'url' => $r['creating_schedules'].'#settings-advanced', 'category' => 'User Guide', 'keywords' => 'advanced options accessibility widget font size contrast motion'.($offered['promotions'] ? ' promotions opt out' : '').' network federation'],
            ['page' => 'Creating Schedules', 'section' => 'Do Not Show Other Schedules\' Promotions', 'description' => 'Decline to carry other schedules\' paid promotions, and any ads, on your public pages.', 'url' => $r['creating_schedules'].'#settings-advanced', 'category' => 'User Guide', 'keywords' => 'ads adsense advertising promotions opt out opt-out decline hide ads no ads free plan'],
            ['page' => 'Creating Schedules', 'section' => 'List This Schedule on the Network', 'description' => 'List a schedule on the Event Schedule network to share its public events with the eventschedule.com listings, or keep it off.', 'url' => $r['creating_schedules'].'#settings-advanced', 'category' => 'User Guide', 'keywords' => 'federation network list schedule share events eventschedule.com listings opt in opt out discovery list on the network prompt dashboard listed badge'],
            ['page' => 'Creating Schedules', 'section' => 'Integrations', 'description' => 'Connect with calendar and third-party services.', 'url' => $r['creating_schedules'].'#integrations', 'category' => 'User Guide', 'keywords' => 'connect sync third-party'],
            ['page' => 'Creating Schedules', 'section' => 'Email Settings', 'description' => 'Configure email delivery for your schedule.', 'url' => $r['creating_schedules'].'#integrations-email', 'category' => 'User Guide', 'keywords' => 'email smtp sender notifications permission denied authentication failed test email error unverified sender app password troubleshooting'],
            ['page' => 'Creating Schedules', 'section' => 'Calendar Sync', 'description' => 'Sync direction and what the '.($offered['outlook'] ? 'Google, Outlook and CalDAV rows share.' : 'Google and CalDAV rows share.'), 'url' => $r['creating_schedules'].'#calendar-sync', 'category' => 'User Guide', 'keywords' => 'calendar sync direction google'.($offered['outlook'] ? ' outlook' : '').' caldav'],
            ['page' => 'Creating Schedules', 'section' => 'Publish New Events Automatically', 'description' => 'Events pulled in from a calendar arrive as drafts unless you turn on publishing them as they arrive, for the calendar you chose.', 'url' => $r['creating_schedules'].'#publish-on-arrival', 'category' => 'User Guide', 'keywords' => 'publish automatically drafts arrive calendar sync google outlook caldav main calendar'],
            ['page' => 'Creating Schedules', 'section' => 'What Stays Off Your Page', 'description' => 'Private, declined and cancelled entries, and ones with meeting passcodes or an email thread, stay off your public page; meeting links never become venues.', 'url' => $r['creating_schedules'].'#calendar-privacy', 'category' => 'User Guide', 'keywords' => 'private calendar passcode zoom teams dial-in meeting link email thread declined hidden'],
            ['page' => 'Creating Schedules', 'section' => 'Events From Your Calendar', 'description' => 'The list of events a calendar sync is keeping off your page: publish them, keep them hidden, or publish all.', 'url' => $r['creating_schedules'].'#calendar-review', 'category' => 'User Guide', 'keywords' => 'review drafts waiting taken off publish all keep hidden calendar sync'],
            ['page' => 'Creating Schedules', 'section' => 'Calendar Delete Sync', 'description' => 'Choose what happens when you delete an imported event in your external calendar: keep it, mark it cancelled, or delete it.', 'url' => $r['creating_schedules'].'#delete-sync', 'category' => 'User Guide', 'keywords' => 'delete cancel on delete calendar delete sync tombstone keep it mark cancelled removed google outlook inbound'],
            ['page' => 'Creating Schedules', 'section' => 'Google Calendar', 'description' => 'Set up Google Calendar sync for your schedule.', 'url' => $r['creating_schedules'].'#integrations-google', 'category' => 'User Guide', 'keywords' => 'google calendar sync'],
            ['page' => 'Creating Schedules', 'section' => 'Outlook Calendar', 'description' => 'Set up Outlook / Microsoft 365 calendar sync for your schedule.', 'url' => $r['creating_schedules'].'#integrations-microsoft', 'category' => 'User Guide', 'keywords' => 'outlook microsoft 365 office calendar sync teams'],
            ['page' => 'Creating Schedules', 'section' => 'CalDAV Calendar', 'description' => 'Set up CalDAV protocol integration.', 'url' => $r['creating_schedules'].'#integrations-caldav', 'category' => 'User Guide', 'keywords' => 'caldav ical protocol'],
            ['page' => 'Creating Schedules', 'section' => 'Auto Import', 'description' => 'On a selfhosted install, read events from a list of web pages once a day, optionally keeping only certain cities.', 'url' => $r['creating_schedules'].'#auto-import', 'category' => 'User Guide', 'keywords' => 'import automatic daily urls web pages city filter selfhost auto import tab integrations'],
            ['page' => 'Creating Schedules', 'section' => 'Feeds from Other Sites', 'description' => 'Keep a schedule up to date from a calendar address, an RSS feed or a page that lists events.', 'url' => $r['creating_schedules'].'#integrations-feeds', 'category' => 'User Guide', 'keywords' => 'feed rss atom ics ical webcal sync import subscribe'],
            ['page' => 'Creating Schedules', 'section' => 'Calendar Text and Feeds', 'description' => 'Calendar description template and iCal/RSS feed URLs.', 'url' => $r['creating_schedules'].'#integrations-advanced', 'category' => 'User Guide', 'keywords' => 'advanced feeds ical rss subscribe calendar description template variables price discount before after coupon calendar text'],
            ['page' => 'Creating Schedules', 'section' => 'Template Variables', 'description' => 'Every variable a calendar description template can use.', 'url' => $r['creating_schedules'].'#available-variables', 'category' => 'User Guide', 'keywords' => 'template variables calendar description'],
            ['page' => 'Creating Schedules', 'section' => 'Custom domain main address', 'description' => 'Choose whether your domain or your subdomain is the main address search engines, mail and shared links use.', 'url' => $r['creating_schedules'].'#custom-domain-main-address', 'category' => 'User Guide', 'keywords' => 'custom domain main address subdomain canonical primary direct mode sitemap emails shared links qr also at'],
            ['page' => 'Creating Schedules', 'section' => 'When calendar reading stops', 'description' => 'What happens when an admin pauses a calendar or the schedule changes owner, and how reading resumes.', 'url' => $r['creating_schedules'].'#reading-stopped', 'category' => 'User Guide', 'keywords' => 'calendar sync reading stopped paused private calendar owner transfer no sync to google calendar to outlook calendar resume publish automatically'],

            // Schedule Styling
            ['page' => 'Schedule Styling', 'section' => 'Overview', 'description' => 'Introduction to schedule styling options.', 'url' => $r['schedule_styling'].'#overview', 'category' => 'User Guide', 'keywords' => 'design appearance theme'],
            ['page' => 'Schedule Styling', 'section' => 'Default Layout', 'description' => 'Choose between the month calendar and the list as your schedule\'s default layout.', 'url' => $r['schedule_styling'].'#event-layout', 'category' => 'User Guide', 'keywords' => 'calendar grid list layout display default'],
            ['page' => 'Schedule Styling', 'section' => 'Hide Past Events', 'description' => 'Keep past events off your public schedule, from the Events row of the Style section.', 'url' => $r['schedule_styling'].'#hide-past-events', 'category' => 'User Guide', 'keywords' => 'hide past events upcoming only old events public schedule events row advanced'],
            ['page' => 'Schedule Styling', 'section' => 'Event Pictures in the List', 'description' => 'Show each event flyer in the list small, medium or large.', 'url' => $r['schedule_styling'].'#list-pictures', 'category' => 'User Guide', 'keywords' => 'flyer image picture size small medium large list'],
            ['page' => 'Schedule Styling', 'section' => 'Show Next Event', 'description' => 'Show or hide the cards above the month calendar that name your next three events.', 'url' => $r['schedule_styling'].'#next-event', 'category' => 'User Guide', 'keywords' => 'next event card upcoming featured today tomorrow above calendar hide remove events row'],
            ['page' => 'Schedule Styling', 'section' => 'Header Style', 'description' => 'Choose the Banner or Compact header style for your public schedule page.', 'url' => $r['schedule_styling'].'#header-style', 'category' => 'User Guide', 'keywords' => 'header style banner compact slim full-width bar'],
            ['page' => 'Schedule Styling', 'section' => 'Profile Image', 'description' => 'Upload and set your profile or logo image, which also becomes your favicon on Pro.', 'url' => $r['schedule_styling'].'#profile-image', 'category' => 'User Guide', 'keywords' => 'logo avatar photo favicon browser tab icon apple touch home screen'],
            ['page' => 'Schedule Styling', 'section' => 'Header Image', 'description' => 'Pick a header picture from a wall of presets, upload your own, or show a venue logo wall.', 'url' => $r['schedule_styling'].'#header-images', 'category' => 'User Guide', 'keywords' => 'banner cover header logo wall venue logos pictures thumbnails upload accent gradient'],
            ['page' => 'Schedule Styling', 'section' => 'Background', 'description' => 'Choose Aurora, a gradient by its swatch, a solid color, or an image background shown across the top of your pages.', 'url' => $r['schedule_styling'].'#backgrounds', 'category' => 'User Guide', 'keywords' => 'background color gradient image swatch rotation hex upload sharp blurry resolution'],
            ['page' => 'Schedule Styling', 'section' => 'Page Style', 'description' => 'Make your public pages light or dark: Automatic, or one of six palettes.', 'url' => $r['schedule_styling'].'#backgrounds', 'category' => 'User Guide', 'keywords' => 'page style light dark mode palette sand mist paper espresso midnight carbon automatic'],
            ['page' => 'Schedule Styling', 'section' => 'Aurora', 'description' => 'Soft drifting lights drawn from your colors, sharp at any size, following light and dark mode.', 'url' => $r['schedule_styling'].'#aurora', 'category' => 'User Guide', 'keywords' => 'aurora background palette shuffle motion drift match header accent animated'],
            ['page' => 'Schedule Styling', 'section' => 'Accent Color', 'description' => 'Set the accent color for buttons and highlights, with a picker, a hex code or a preset.', 'url' => $r['schedule_styling'].'#color-scheme', 'category' => 'User Guide', 'keywords' => 'color accent theme palette scheme hex'],
            ['page' => 'Schedule Styling', 'section' => 'Font Family', 'description' => 'Choose a Google Font from a list that shows your schedule\'s name in each one.', 'url' => $r['schedule_styling'].'#typography', 'category' => 'User Guide', 'keywords' => 'font text typeface google fonts typography search'],
            ['page' => 'Schedule Styling', 'section' => 'Event Animation', 'description' => 'Animate event cards as visitors scroll your schedule.', 'url' => $r['schedule_styling'].'#list-animation', 'category' => 'User Guide', 'keywords' => 'animation motion scroll reveal rise focus slide deal shine curtain effect'],
            ['page' => 'Schedule Styling', 'section' => 'Event List Wording', 'description' => 'Word each event on your schedule\'s list like your Events graphic caption, or with a template of the list\'s own.', 'url' => $r['schedule_styling'].'#list-wording', 'category' => 'User Guide', 'keywords' => 'event list wording template caption whatsapp same text card title variables event_name custom wording list layout format standard events row advanced'],
            ['page' => 'Schedule Styling', 'section' => 'AI Style Generator', 'description' => 'Use AI to generate cohesive branding, images, colors, and fonts (Enterprise).', 'url' => $r['schedule_styling'].'#ai-style-generator', 'category' => 'User Guide', 'keywords' => 'ai generate style branding images automatic'],
            ['page' => 'Schedule Styling', 'section' => 'Remove Branding', 'description' => 'Remove the "Made with Event Schedule" credit (Pro), and what a selfhosted install keeps.', 'url' => $r['schedule_styling'].'#remove-branding', 'category' => 'User Guide', 'keywords' => 'branding badge made with powered by footer white label selfhost attribution credit licence'],
            ['page' => 'Schedule Styling', 'section' => 'Custom CSS', 'description' => 'Add custom CSS for advanced styling (Pro).', 'url' => $r['schedule_styling'].'#custom-css', 'category' => 'User Guide', 'keywords' => 'css stylesheet custom code'],
            ['page' => 'Schedule Styling', 'section' => 'Hiding Sections', 'description' => 'Hide any panel on your schedule or event pages with one line of CSS (Pro).', 'url' => $r['schedule_styling'].'#hiding-sections', 'category' => 'User Guide', 'keywords' => 'hide remove section panel css display none notify me performer list'],
            ['page' => 'Schedule Styling', 'section' => 'Live Preview', 'description' => 'See your header, events, background and colors as you change them, in light and dark.', 'url' => $r['schedule_styling'].'#live-preview', 'category' => 'User Guide', 'keywords' => 'preview real-time light dark view schedule not saved'],

            // Managing Schedules
            ['page' => 'Managing Schedules', 'section' => 'Overview', 'description' => 'Introduction to the schedule admin panel and tabs.', 'url' => $r['managing_schedules'].'#overview', 'category' => 'User Guide', 'keywords' => 'admin panel dashboard'],
            ['page' => 'Managing Schedules', 'section' => 'Schedule', 'description' => 'Main calendar view with event management.', 'url' => $r['managing_schedules'].'#schedule', 'category' => 'User Guide', 'keywords' => 'calendar events manage filters search chips copy link'],
            ['page' => 'Managing Schedules', 'section' => 'Actions Menu', 'description' => 'The Actions menu beside the schedule\'s name: import events, scan an agenda, sync calendars, graphics, embedding, the audit log and deleting.', 'url' => $r['managing_schedules'].'#actions', 'category' => 'User Guide', 'keywords' => 'actions dropdown import sync graphic embed delete'],
            ['page' => 'Managing Schedules', 'section' => 'Templates', 'description' => 'Save an event as a reusable template (preset) and create new events from it in seconds (Pro).', 'url' => $r['managing_schedules'].'#templates', 'category' => 'User Guide', 'keywords' => 'template preset reusable recurring duplicate clone save as template'],
            ['page' => 'Managing Schedules', 'section' => 'Participants', 'description' => 'Keep private booking details about the people on your events: contacts, notes, files and links such as riders, photos and promo text.', 'url' => $r['managing_schedules'].'#participants', 'category' => 'User Guide', 'keywords' => 'participants performers artists speakers booking details rider tech rider hospitality rider contract agent agency contacts notes press kit photos'],
            ['page' => 'Managing Schedules', 'section' => 'Videos', 'description' => 'Assign YouTube videos for curator schedules.', 'url' => $r['managing_schedules'].'#videos', 'category' => 'User Guide', 'keywords' => 'youtube video curator'],
            ['page' => 'Managing Schedules', 'section' => 'Availability', 'description' => 'Set availability dates for event schedules.', 'url' => $r['managing_schedules'].'#availability', 'category' => 'User Guide', 'keywords' => 'available dates event schedule talent booking'],
            ['page' => 'Managing Schedules', 'section' => 'Appointments', 'description' => 'The Appointments tab: set up bookable types, see your bookings, and share your booking page. One type is free; Pro adds more, paid bookings and scheduling rules.', 'url' => $r['managing_schedules'].'#appointments', 'category' => 'User Guide', 'keywords' => 'appointments tab bookings booking page tab free calendly'],
            ['page' => 'Managing Schedules', 'section' => 'Requests', 'description' => 'Manage public event request submissions and appointment bookings that need approval.', 'url' => $r['managing_schedules'].'#requests', 'category' => 'User Guide', 'keywords' => 'submissions approve reject appointment booking approval pending'],
            ['page' => 'Managing Schedules', 'section' => 'Feeds', 'description' => 'Keep a schedule up to date from a calendar address, an RSS feed or a page that lists events.', 'url' => $r['managing_schedules'].'#feeds', 'category' => 'User Guide', 'keywords' => 'feed rss atom ics ical webcal sync import subscribe standing automatic'],
            ['page' => 'Managing Schedules', 'section' => 'Adding a Feed', 'description' => 'Check an address, choose how new events arrive and what happens when one leaves the feed.', 'url' => $r['managing_schedules'].'#feeds-add', 'category' => 'User Guide', 'keywords' => 'add feed address check publish drafts'],
            ['page' => 'Managing Schedules', 'section' => 'Reviewing Drafts', 'description' => 'Publish, skip or edit the events a feed holds as drafts.', 'url' => $r['managing_schedules'].'#feeds-review', 'category' => 'User Guide', 'keywords' => 'review drafts publish skip publish all'],
            ['page' => 'Managing Schedules', 'section' => 'Feed Updates and Your Edits', 'description' => 'What a feed copies from its source, and why a field you changed is kept.', 'url' => $r['managing_schedules'].'#feeds-updates', 'category' => 'User Guide', 'keywords' => 'feed update edits overwrite keep changed'],
            ['page' => 'Managing Schedules', 'section' => 'When an Event Leaves a Feed', 'description' => 'Leave, cancel or remove an event that is no longer listed, and the decisions held for you.', 'url' => $r['managing_schedules'].'#feeds-gone', 'category' => 'User Guide', 'keywords' => 'feed removed cancelled gone decision registered'],
            ['page' => 'Managing Schedules', 'section' => 'When a Feed Cannot Be Read', 'description' => 'Retries, the emails a team gets, and when a feed is paused.', 'url' => $r['managing_schedules'].'#feeds-trouble', 'category' => 'User Guide', 'keywords' => 'feed failing paused resume read now error'],
            ['page' => 'Managing Schedules', 'section' => 'Followers', 'description' => 'Manage your audience, follow links and the Account badge.', 'url' => $r['managing_schedules'].'#followers', 'category' => 'User Guide', 'keywords' => 'subscribers audience follow account badge remove'],
            ['page' => 'Managing Schedules', 'section' => 'Team', 'description' => 'Invite team members as admins or viewers: who sees sales and refunds, who runs check-in, and who can scan tickets at the door.', 'url' => $r['managing_schedules'].'#team', 'category' => 'User Guide', 'keywords' => 'members permissions collaborate admin viewer access level staff door scanner sales refunds'],
            ['page' => 'Managing Schedules', 'section' => 'Transferring Ownership', 'description' => 'Hand a schedule and everything on it to another account, with the new owner accepting by email.', 'url' => $r['managing_schedules'].'#transfer-ownership', 'category' => 'User Guide', 'keywords' => 'transfer ownership hand over change owner give away new owner sell venue'],
            ['page' => 'Managing Schedules', 'section' => 'Promoters', 'description' => 'Give each person who sells for you their own link, and see the clicks, tickets, revenue and commission each one brought in.', 'url' => $r['managing_schedules'].'#promoters', 'category' => 'User Guide', 'keywords' => 'promoter promoters affiliate referral tracking link via street team commission ambassador sales attribution'],
            ['page' => 'Managing Schedules', 'section' => 'Plan', 'description' => 'View and manage your subscription plan.', 'url' => $r['managing_schedules'].'#plan', 'category' => 'User Guide', 'keywords' => 'subscription billing upgrade'],
            ['page' => 'Managing Schedules', 'section' => 'Ads on Free Schedules', 'description' => 'Why some sites show ads on free schedules, where they never appear, and how to switch them off.', 'url' => $r['managing_schedules'].'#plan-ads', 'category' => 'User Guide', 'keywords' => 'ads adsense advertising free plan remove ads ad-free upgrade pro'],
            ['page' => 'Managing Schedules', 'section' => 'Audit Log', 'description' => 'Track who changed what on your schedule, with filters and per-entry details.', 'url' => $r['managing_schedules'].'#audit-log', 'category' => 'User Guide', 'keywords' => 'audit log activity history changes tracking who'],
            ['page' => 'Managing Schedules', 'section' => 'Seating Plans', 'description' => 'Reusable seating plans on a Venue schedule: new plan, designer, duplicate, delete (Enterprise).', 'url' => $r['managing_schedules'].'#seating', 'category' => 'User Guide', 'keywords' => 'seating plans tab venue'],
            ['page' => 'Managing Schedules', 'section' => 'Filter Events', 'description' => 'Search and filter the admin calendar, filter chips, and Copy Link for a filtered public address.', 'url' => $r['managing_schedules'].'#schedule-filters', 'category' => 'User Guide', 'keywords' => 'filter events search chips copy link'],
            ['page' => 'Managing Schedules', 'section' => 'Curator Notices', 'description' => 'Duplicate venues and events in another timezone on a Curator schedule.', 'url' => $r['managing_schedules'].'#schedule-notices', 'category' => 'User Guide', 'keywords' => 'curator duplicate venues timezone notice'],
            ['page' => 'Managing Schedules', 'section' => 'When someone leaves the team', 'description' => 'What happens to events, appointment hosts, feeds and calendar sync when a member leaves, is removed or becomes a viewer.', 'url' => $r['managing_schedules'].'#team-leaving', 'category' => 'User Guide', 'keywords' => 'team member leave remove viewer events owner appointment host feeds paused calendar sync'],
            ['page' => 'Managing Schedules', 'section' => 'Other notices above the calendar', 'description' => 'The import band, calendar-sync notices and the network prompt on the Schedule tab.', 'url' => $r['managing_schedules'].'#schedule-other-notices', 'category' => 'User Guide', 'keywords' => 'notice import band calendar sync drafts network prompt schedule tab'],

            // Creating Events
            ['page' => 'Creating Events', 'section' => 'Manual Event Creation', 'description' => 'Create events manually with full control over details.', 'url' => $r['creating_events'].'#manual', 'category' => 'User Guide', 'keywords' => 'add new event create'],
            ['page' => 'Creating Events', 'section' => 'Notifying Attendees of Changes', 'description' => 'Email ticket buyers and the interest list when the date, venue or online link of an event changes, or when you cancel it.', 'url' => $r['creating_events'].'#notify-attendees', 'category' => 'User Guide', 'keywords' => 'notify attendees change date time venue moved rescheduled cancel event cancellation email notice buyers interest list'],
            ['page' => 'Creating Events', 'section' => 'Correcting the Translation', 'description' => 'Correct the automatic translation of an event\'s name and descriptions by hand, and keep your wording when the original changes.', 'url' => $r['creating_events'].'#translation', 'category' => 'User Guide', 'keywords' => 'translation translate second language edit correct fix wording portuguese manual override keep mine reset automatic'],
            ['page' => 'Creating Events', 'section' => 'The Event Tab', 'description' => 'Set the event name, date and time, location, flyer and description on the first tab of the event form.', 'url' => $r['creating_events'].'#details', 'category' => 'User Guide', 'keywords' => 'name date time description'],
            ['page' => 'Creating Events', 'section' => 'Event Visibility', 'description' => 'Choose who can see an event: Public, Draft, Internal, or Unlisted. Hidden events stay off your public schedule, the calendar feed, the subscriber digest, graphics and newsletters.', 'url' => $r['creating_events'].'#draft', 'category' => 'User Guide', 'keywords' => 'visibility draft internal unlisted public private unpublished hidden publish digest feed'],
            ['page' => 'Creating Events', 'section' => 'Location', 'description' => 'Pick a saved venue, enter a new one, find a venue by email or phone, or mark the event as online.', 'url' => $r['creating_events'].'#venue', 'category' => 'User Guide', 'keywords' => 'location place address map'],
            ['page' => 'Creating Events', 'section' => 'Participants', 'description' => 'Add performers, speakers, or participants. Naming someone who is not on Event Schedule yet creates a page for them.', 'url' => $r['creating_events'].'#participants', 'category' => 'User Guide', 'keywords' => 'performers speakers artists lineup members bill'],
            ['page' => 'Creating Events', 'section' => 'Pages Created for Others', 'description' => 'Naming a performer or venue who is not on Event Schedule creates a page for them, which they can claim. Your event page shows the whole lineup and links to it.', 'url' => $r['creating_events'].'#claim', 'category' => 'User Guide', 'keywords' => 'claim unclaimed claim this page is this you not me invitation page created for me remove my page profile someone made a page lineup approval'],
            ['page' => 'Creating Events', 'section' => 'Recurring Events', 'description' => 'Set up events that repeat on a schedule.', 'url' => $r['creating_events'].'#recurring', 'category' => 'User Guide', 'keywords' => 'repeat weekly monthly recurring'],
            ['page' => 'Creating Events', 'section' => 'Agenda', 'description' => 'Create agenda items and event parts.', 'url' => $r['creating_events'].'#agenda', 'category' => 'User Guide', 'keywords' => 'parts itinerary lineup schedule'],
            ['page' => 'Creating Events', 'section' => 'Listing', 'description' => 'Set an event\'s visibility, link, category, the other schedules it appears on and the calendars it is copied to.', 'url' => $r['creating_events'].'#listing', 'category' => 'User Guide', 'keywords' => 'visibility slug url category draft public also list on calendar sync'],
            ['page' => 'Creating Events', 'section' => 'Also List On', 'description' => 'Show the event on your other schedules and on schedules you follow that take requests.', 'url' => $r['creating_events'].'#schedules', 'category' => 'User Guide', 'keywords' => 'cross-list curator appearances'],
            ['page' => 'Creating Events', 'section' => 'Calendar Sync', 'description' => 'At the end of the Listing tab: see whether one event is on your '.($offered['outlook'] ? 'Google or Outlook calendar' : 'Google calendar').', sync it now or remove it.', 'url' => $r['creating_events'].'#google-calendar', 'category' => 'User Guide', 'keywords' => 'google calendar sync'.($offered['outlook'] ? ' outlook' : '').' tab listing'],
            ['page' => 'Creating Events', 'section' => 'WhatsApp Integration', 'description' => 'Create an event by sending a WhatsApp message or a photo of a flyer (Enterprise).', 'url' => $r['creating_events'].'#whatsapp', 'category' => 'User Guide', 'keywords' => 'whatsapp chat message flyer photo phone twilio'],
            ['page' => 'Creating Events', 'section' => 'Ticket Configuration', 'description' => 'Free registration, Sell tickets or Tickets elsewhere, and what each opens.', 'url' => $r['creating_events'].'#tickets', 'category' => 'User Guide', 'keywords' => 'tickets pricing sell payment method stripe paypal registration'],
            ['page' => 'Creating Events', 'section' => 'Custom Fields', 'description' => 'Add custom information fields to events.', 'url' => $r['creating_events'].'#custom-fields', 'category' => 'User Guide', 'keywords' => 'custom fields metadata'],
            ['page' => 'Creating Events', 'section' => 'Internal & Unlisted Events', 'description' => 'Enterprise visibility options: keep events members-only (Internal) or reachable by direct link with an optional password (Unlisted).', 'url' => $r['creating_events'].'#privacy', 'category' => 'User Guide', 'keywords' => 'internal unlisted private password direct link visibility enterprise'],
            ['page' => 'Creating Events', 'section' => 'Page Content', 'description' => 'The Page content tab of an event: its Gallery and Sponsors rows.', 'url' => $r['creating_events'].'#page-content', 'category' => 'User Guide', 'keywords' => 'page content tab gallery sponsors photos logos'],
            ['page' => 'Creating Events', 'section' => 'Sponsors', 'description' => 'Choose which sponsors one event shows, in the Sponsors row of the Page content tab.', 'url' => $r['creating_events'].'#sponsors', 'category' => 'User Guide', 'keywords' => 'sponsors logos branding partners per-event override tab'],
            ['page' => 'Creating Events', 'section' => 'Gallery', 'description' => 'Add a photo gallery to an event in the Gallery row of the Page content tab: upload, arrange, caption and credit photos, or add approved fan photos.', 'url' => $r['creating_events'].'#gallery', 'category' => 'User Guide', 'keywords' => 'gallery photos images pictures multiple photos flyer album lightbox captions credit upload tab'],
            ['page' => 'Creating Events', 'section' => 'Engagement', 'description' => 'The Engagement tab of the event form: a row each for polls, fan content, feedback and carpool, saying what is in force and whether it follows the schedule.', 'url' => $r['creating_events'].'#engagement', 'category' => 'User Guide', 'keywords' => 'engagement tab rows same as schedule override polls fan content feedback carpool'],
            ['page' => 'Creating Events', 'section' => 'Polls', 'description' => 'Add multiple-choice polls to an event for signed-in guests to vote on (Pro).', 'url' => $r['creating_events'].'#polls', 'category' => 'User Guide', 'keywords' => 'voting survey poll vote results suggested options'],
            ['page' => 'Creating Events', 'section' => 'Feedback', 'description' => 'Control per-event feedback override settings.', 'url' => $r['creating_events'].'#feedback', 'category' => 'User Guide', 'keywords' => 'feedback rating review post-event override'],
            ['page' => 'Creating Events', 'section' => 'Fan Content', 'description' => 'Per-event comment, photo and video settings, and approving what guests send in.', 'url' => $r['creating_events'].'#fan-content', 'category' => 'User Guide', 'keywords' => 'user content videos submissions ugc'],
            ['page' => 'Creating Events', 'section' => 'AI Flyer Generation', 'description' => 'Generate event flyer images using AI (Enterprise).', 'url' => $r['creating_events'].'#ai-flyer', 'category' => 'User Guide', 'keywords' => 'ai flyer image generate poster design'],
            ['page' => 'Creating Events', 'section' => 'AI Details Generator', 'description' => 'Use AI to fill in an event category, flyer image and descriptions from its name (Enterprise).', 'url' => $r['creating_events'].'#ai-details-generator', 'category' => 'User Guide', 'keywords' => 'ai generate details description automatic category flyer short description'],
            ['page' => 'Creating Events', 'section' => 'Tabs of the Event Form', 'description' => 'The seven tabs of the event form, what each covers and when it appears.', 'url' => $r['creating_events'].'#tabs', 'category' => 'User Guide', 'keywords' => 'tabs event tickets participants agenda page content gallery sponsors listing calendar sync engagement'],
            ['page' => 'Creating Events', 'section' => 'Saving an Event', 'description' => 'What the save bar says, what saving removes, and what a refused save keeps.', 'url' => $r['creating_events'].'#saving', 'category' => 'User Guide', 'keywords' => 'save bar publish save draft unsaved changes cancel'],
            ['page' => 'Creating Events', 'section' => 'Importing an Agenda with AI', 'description' => 'Read an agenda from text or a photo into event parts from the Agenda tab\'s Import row.', 'url' => $r['creating_events'].'#agenda-import', 'category' => 'User Guide', 'keywords' => 'agenda import ai photo text parts'],
            ['page' => 'Creating Events', 'section' => 'Default curator schedules', 'description' => 'List every new event on chosen Curator schedules automatically, clones included.', 'url' => $r['creating_events'].'#default-curators', 'category' => 'User Guide', 'keywords' => 'default curators also list on automatic curator clone duplicate'],

            // AI Import
            ['page' => 'AI Import', 'section' => 'The Import Page', 'description' => 'Import events from a link, pasted text or a flyer image.', 'url' => $r['ai_import'].'#ai-import', 'category' => 'User Guide', 'keywords' => 'ai artificial intelligence import parse bring existing events'],
            ['page' => 'AI Import', 'section' => 'Importing from a Link', 'description' => 'Paste the address of an events page or a calendar and its events are read for you.', 'url' => $r['ai_import'].'#link-import', 'category' => 'User Guide', 'keywords' => 'link url website web page calendar feed ics ical webcal google calendar outlook meetup facebook instagram one-time copy time zone repeating recurring'],
            ['page' => 'AI Import', 'section' => 'Importing from Google Calendar', 'description' => 'Connect Google Calendar with read-only access, choose a calendar, and pick which of its events to add.', 'url' => $r['ai_import'].'#google-import', 'category' => 'User Guide', 'keywords' => 'google calendar gcal connect read-only private calendar choose events copy import main calendar different account'],
            ['page' => 'AI Import', 'section' => 'Importing from Text', 'description' => 'Paste event text and let AI extract the details.', 'url' => $r['ai_import'].'#text-import', 'category' => 'User Guide', 'keywords' => 'text paste extract parse'],
            ['page' => 'AI Import', 'section' => 'New Pages and Requests', 'description' => 'What saving an import does for the performers and venue it names: new claimable pages, or requests to schedules they run.', 'url' => $r['ai_import'].'#new-pages', 'category' => 'User Guide', 'keywords' => 'new page claim claimable unclaimed performer talent venue request approval approved list noindex'],
            ['page' => 'AI Import', 'section' => 'Importing from Images', 'description' => 'Upload flyers and extract event information with AI.', 'url' => $r['ai_import'].'#image-import', 'category' => 'User Guide', 'keywords' => 'image flyer photo scan ocr'],
            ['page' => 'AI Import', 'section' => 'Choosing What to Add', 'description' => 'Tick the events to add from the list a read returns, then add them in one go.', 'url' => $r['ai_import'].'#choosing-events', 'category' => 'User Guide', 'keywords' => 'list select all tick checkbox add events bulk several many progress duplicate already have'],
            ['page' => 'AI Import', 'section' => 'Undoing an Import', 'description' => 'Remove the events an import added, and what the panel after an import offers.', 'url' => $r['ai_import'].'#undo-import', 'category' => 'User Guide', 'keywords' => 'undo remove delete imported events mistake wrong time zone events added panel embed website'],
            ['page' => 'AI Import', 'section' => 'Custom AI Prompts', 'description' => 'Steer the parser with custom field prompts, your categories, the schedule\'s language and the import form fields.', 'url' => $r['ai_import'].'#custom-prompts', 'category' => 'User Guide', 'keywords' => 'prompt instructions customize'],
            ['page' => 'AI Import', 'section' => 'Importing from Eventbrite', 'description' => 'Copy events, ticket types and venues from an Eventbrite account with a private token (Pro).', 'url' => $r['ai_import'].'#eventbrite-import', 'category' => 'User Guide', 'keywords' => 'eventbrite import token migrate'],
            ['page' => 'AI Import', 'section' => 'The Event Card', 'description' => 'What a parsed event holds before you save it: its fields, venue matching and the duplicate warning.', 'url' => $r['ai_import'].'#event-card', 'category' => 'User Guide', 'keywords' => 'parsed event card venue matching duplicate'],
            ['page' => 'AI Import', 'section' => 'Daily Limits', 'description' => 'How many imports a schedule can read in a day on each plan.', 'url' => $r['ai_import'].'#daily-limits', 'category' => 'User Guide', 'keywords' => 'daily limit allowance cap imports'],

            // Sharing
            ['page' => 'Sharing', 'section' => 'Your Schedule URL', 'description' => 'Find your schedule\'s public address under its name in the admin panel, copy it and share it.', 'url' => $r['sharing'].'#schedule-url', 'category' => 'User Guide', 'keywords' => 'link url share'],
            ['page' => 'Sharing', 'section' => 'Embedding on Your Website', 'description' => 'Embed your schedule on external websites.', 'url' => $r['sharing'].'#embed', 'category' => 'User Guide', 'keywords' => 'embed iframe widget website'],
            ['page' => 'Sharing', 'section' => 'When Someone Opens an Event', 'description' => 'Show an event over your own website when it is clicked in the embedded calendar, or open its page in a new tab.', 'url' => $r['sharing'].'#embed-events', 'category' => 'User Guide', 'keywords' => 'embed event details overlay popup modal stay on site open new tab onsite script embed.js wix hostinger squarespace wordpress builder resize height iframe tickets register'],
            ['page' => 'Sharing', 'section' => 'Embed URL Parameters', 'description' => 'Force a calendar or list layout, language, theme, category, sub-schedule or custom field value per embed.', 'url' => $r['sharing'].'#embed-parameters', 'category' => 'User Guide', 'keywords' => 'bilingual multilingual pt-PT layout grid list calendar url parameter query string embed dark light theme lang category month year form subscribe custom field custom_n room filter link qr code events onsite'],
            ['page' => 'Sharing', 'section' => 'A calendar for each language', 'description' => 'Embed one schedule on a bilingual website, one frame per language with lang=, and the language codes to use.', 'url' => $r['sharing'].'#embed-multilingual', 'category' => 'User Guide', 'keywords' => 'weglot multilingual bilingual website two languages embed lang language code pt-PT portuguese english translation iframe per language'],
            ['page' => 'Sharing', 'section' => 'Embedding a Signup Form', 'description' => 'Put the email sign-up form on your own website so visitors can subscribe to your new events.', 'url' => $r['sharing'].'#embed-subscribe-form', 'category' => 'User Guide', 'keywords' => 'embed signup sign up subscribe form newsletter email mailing list website iframe widget subscribers'],
            ['page' => 'Sharing', 'section' => 'Social Media Sharing', 'description' => 'Share your schedule on social media platforms.', 'url' => $r['sharing'].'#social', 'category' => 'User Guide', 'keywords' => 'facebook twitter instagram social'],
            ['page' => 'Sharing', 'section' => 'Building Followers', 'description' => 'Grow your audience: the Follow button, the email sign-up panel, and the account a confirmed sign-up sets up.', 'url' => $r['sharing'].'#followers', 'category' => 'User Guide', 'keywords' => 'followers subscribers grow audience sign up keep me posted stay up to date email subscribe account'],
            ['page' => 'Sharing', 'section' => 'Calendar Subscriptions', 'description' => 'Let guests subscribe to a live iCal feed of your upcoming events from the Add to Calendar menu or the sign-up panel, or copy the iCal and RSS URLs.', 'url' => $r['sharing'].'#calendar-feeds', 'category' => 'User Guide', 'keywords' => 'ical rss feed subscribe calendar live feed subscribe to all events add to calendar'],
            ['page' => 'Sharing', 'section' => 'QR Codes', 'description' => 'Print a QR code that opens your schedule with the sign-up form ready.', 'url' => $r['sharing'].'#qr-code', 'category' => 'User Guide', 'keywords' => 'qr code scan print poster flyer sign up'],
            ['page' => 'Sharing', 'section' => 'Embed Troubleshooting', 'description' => 'Fix common embedding issues.', 'url' => $r['sharing'].'#troubleshooting', 'category' => 'User Guide', 'keywords' => 'troubleshoot fix embed problem'],
            ['page' => 'Sharing', 'section' => 'Embed Calendar (Feature Page)', 'description' => 'Embed your event calendar on any website with one line of code.', 'url' => $r['embed_calendar_feature'], 'category' => 'User Guide', 'keywords' => 'embed calendar iframe widget website'],
            ['page' => 'Sharing', 'section' => 'Managing Followers', 'description' => 'The Followers tab: its three figures, the subscriber and follower lists, Embed Signup Form and QR Code.', 'url' => $r['sharing'].'#managing-followers', 'category' => 'User Guide', 'keywords' => 'followers tab subscribers list qr code embed signup form'],
            ['page' => 'Sharing', 'section' => 'Subscribers and Followers', 'description' => 'Following and subscribing are two lists: who is on each and what each one receives.', 'url' => $r['sharing'].'#followers-two-lists', 'category' => 'User Guide', 'keywords' => 'follow subscribe difference email list'],

            // Newsletters
            ['page' => 'Newsletters', 'section' => 'Overview', 'description' => 'Send branded email newsletters to your audience.', 'url' => $r['newsletters'].'#overview', 'category' => 'User Guide', 'keywords' => 'email newsletter campaign'],
            ['page' => 'Newsletters', 'section' => 'Newsletter Builder', 'description' => 'The three-tab builder (Content, Style, Settings), the live preview that follows the open block, and the bar that saves, tests and sends.', 'url' => $r['newsletters'].'#newsletter-builder', 'category' => 'User Guide', 'keywords' => 'builder editor compose preview text preheader inbox line desktop mobile phone preview save unsaved review and send undo move block'],
            ['page' => 'Newsletters', 'section' => 'Block Types', 'description' => 'Available content blocks: heading, text, events, button, image, video, quote, sponsors, poll, divider, spacer, social links, profile image and header banner.', 'url' => $r['newsletters'].'#block-types', 'category' => 'User Guide', 'keywords' => 'blocks content heading text button image video quote sponsors poll divider spacer social profile image header banner events to list date range next 7 days next 30 days this month next month'],
            ['page' => 'Newsletters', 'section' => 'Templates', 'description' => 'The five designs, and the Templates tab for newsletters you save to start from.', 'url' => $r['newsletters'].'#templates', 'category' => 'User Guide', 'keywords' => 'template design preset modern classic minimal bold compact save as template'],
            ['page' => 'Newsletters', 'section' => 'Style Customization', 'description' => 'Customize colors, fonts, and button styles.', 'url' => $r['newsletters'].'#style-customization', 'category' => 'User Guide', 'keywords' => 'color font button style design system font dark mode'],
            ['page' => 'Newsletters', 'section' => 'Email Subscribers', 'description' => 'Collect email addresses from visitors, give them an account when they confirm, and send an automatic digest when you publish new events.', 'url' => $r['newsletters'].'#email-subscribers', 'category' => 'User Guide', 'keywords' => 'subscribers email subscribe sign up audience mailing list new event announcement notify automatic digest opt in confirm'],
            ['page' => 'Newsletters', 'section' => 'Recipients & Segments', 'description' => 'Choose audiences: followers, email subscribers, ticket buyers, waitlists, sub-schedules or manual lists. An event\'s interest list is not a segment.', 'url' => $r['newsletters'].'#recipients', 'category' => 'User Guide', 'keywords' => 'recipients segments audience list subscribers followers ticket buyers waitlist interest list who receives default everyone'],
            ['page' => 'Newsletters', 'section' => 'Managing Segments', 'description' => 'The Segments tab: create, rename and delete audience segments, and change the event or sub-schedule one is narrowed to.', 'url' => $r['newsletters'].'#managing-segments', 'category' => 'User Guide', 'keywords' => 'segments create edit delete reusable event filter sub-schedule'],
            ['page' => 'Newsletters', 'section' => 'Importing Emails', 'description' => 'Bulk import contacts via form entry, paste, or CSV upload.', 'url' => $r['newsletters'].'#importing-emails', 'category' => 'User Guide', 'keywords' => 'import csv paste emails bulk contacts'],
            ['page' => 'Newsletters', 'section' => 'Sending', 'description' => 'Review and send: who it goes to, how many, and what is left of the allowance, then send now or schedule it; send a test to yourself first. On eventschedule.com a send to more than 50 recipients needs email settings or a verified phone.', 'url' => $r['newsletters'].'#sending', 'category' => 'User Guide', 'keywords' => 'send schedule deliver review test verification verify phone smtp email settings 50 recipients refused timezone'],
            ['page' => 'Newsletters', 'section' => 'A/B Testing', 'description' => 'Send two versions of a newsletter to a sample, and the better one to everyone else after the wait.', 'url' => $r['newsletters'].'#ab-testing', 'category' => 'User Guide', 'keywords' => 'ab test split experiment sample winner variant'],
            ['page' => 'Newsletters', 'section' => 'Analytics', 'description' => 'A sent newsletter\'s statistics: sent, opens, clicks, failed, unsubscribed, top links and recipients, and the email itself.', 'url' => $r['newsletters'].'#analytics', 'category' => 'User Guide', 'keywords' => 'opens clicks metrics performance unsubscribed view email progress'],
            ['page' => 'Newsletters', 'section' => 'Managing Newsletters', 'description' => 'The Newsletters tab: statuses, sorting, cloning, deleting and unsubscribes.', 'url' => $r['newsletters'].'#managing', 'category' => 'User Guide', 'keywords' => 'drafts manage list'],
            ['page' => 'Newsletters', 'section' => 'Monthly Allowance', 'description' => '10, 100 or 1,000 newsletter emails a month by plan, counted per recipient.', 'url' => $r['newsletters'].'#allowance', 'category' => 'User Guide', 'keywords' => 'allowance limit emails per month recipients'],
            ['page' => 'Newsletters', 'section' => 'Saving Your Own Templates', 'description' => 'Save a newsletter\'s blocks and style as a template, and use, edit or delete it on the Templates tab.', 'url' => $r['newsletters'].'#saved-templates', 'category' => 'User Guide', 'keywords' => 'save as template templates tab reuse'],
            ['page' => 'Newsletters', 'section' => 'Repeating Newsletters', 'description' => 'Send a newsletter every week or every month on its own, with the Events block listing that week or month, and {month} in the subject naming it.', 'url' => $r['newsletters'].'#repeating', 'category' => 'User Guide', 'keywords' => 'repeat repeating recurring automatic automatically monthly weekly every month first day of the month this month next month date range month placeholder stop repeating skipped'],
            ['page' => 'Newsletters', 'section' => 'Verification Above 50 Recipients', 'description' => 'Sending to more than 50 people needs a verified phone number or your own email settings.', 'url' => $r['newsletters'].'#verification', 'category' => 'User Guide', 'keywords' => 'verify phone 50 recipients email settings'],
            ['page' => 'Newsletters', 'section' => 'Review of a First Newsletter', 'description' => 'A newer account\'s first newsletter to more than 10 people waits for a quick review, and email sending can be paused on an account while we take a look, with Request access to ask for it back.', 'url' => $r['newsletters'].'#review', 'category' => 'User Guide', 'keywords' => 'review in review held approved waiting paused email sending request access first newsletter'],
            ['page' => 'Newsletters', 'section' => 'When Imported Addresses Are Mailed', 'description' => 'Imported and hand-added addresses are mailed once your plan\'s first payment has gone through, or with your own email settings; a trial is not a payment.', 'url' => $r['newsletters'].'#imported-addresses', 'category' => 'User Guide', 'keywords' => 'import imported csv hand added manual segment trial first payment left out'],

            // Tickets
            ['page' => 'Selling Tickets', 'section' => 'General Ticketing', 'description' => 'Overview of ticket sales setup and features.', 'url' => $r['tickets'].'#general', 'category' => 'User Guide', 'keywords' => 'ticketing overview sell'],
            ['page' => 'Selling Tickets', 'section' => 'Ticket Presets', 'description' => 'Start an event\'s tickets from a named preset, save a setup as one, and have the team pick from them.', 'url' => $r['tickets'].'#ticket-presets', 'category' => 'User Guide', 'keywords' => 'preset presets template default ticket setup regular special save as default team staff pick price lock'],
            ['page' => 'Selling Tickets', 'section' => 'Tickets Elsewhere', 'description' => 'Link to external registration pages and display event pricing, coupon code and discount.', 'url' => $r['tickets'].'#external', 'category' => 'User Guide', 'keywords' => 'external registration url price coupon discount link'],
            ['page' => 'Selling Tickets', 'section' => 'Free Registration', 'description' => 'Enable free event registration with optional capacity limits.', 'url' => $r['tickets'].'#registration', 'category' => 'User Guide', 'keywords' => 'registration rsvp free sign up attend'],
            ['page' => 'Selling Tickets', 'section' => 'Sell Tickets', 'description' => 'Set up paid or multi-type ticketing for events.', 'url' => $r['tickets'].'#ticketing', 'category' => 'User Guide', 'keywords' => 'ticketing setup paid pro sell'],
            ['page' => 'Selling Tickets', 'section' => 'Start with a free trial', 'description' => 'Save and start free trial: Pro starts with a free trial, once per account, and a plan covers one schedule.', 'url' => $r['tickets'].'#selling-trial', 'category' => 'User Guide', 'keywords' => 'trial free trial sell paid tickets plan pro upgrade checkout charged card once per account second schedule per schedule'],
            ['page' => 'Selling Tickets', 'section' => 'Ticket Types', 'description' => 'Configure different ticket type options.', 'url' => $r['tickets'].'#ticket-types', 'category' => 'User Guide', 'keywords' => 'general vip types tiers'],
            ['page' => 'Selling Tickets', 'section' => 'Buying Several Events at Once', 'description' => 'Let a visitor collect tickets to several events and pay for them in one checkout.', 'url' => $r['tickets'].'#cart', 'category' => 'User Guide', 'keywords' => 'cart basket multiple events one checkout add to cart order several'],
            ['page' => 'Selling Tickets', 'section' => 'Volume Discount', 'description' => 'Discount a ticket type once a buyer takes a minimum quantity, as a percentage or a fixed amount.', 'url' => $r['tickets'].'#volume-discount', 'category' => 'User Guide', 'keywords' => 'volume discount bulk group minimum quantity percentage fixed amount stacks promo code'],
            ['page' => 'Selling Tickets', 'section' => 'Max Per Order', 'description' => 'Cap how many of one ticket type a single buyer can take in one order.', 'url' => $r['tickets'].'#max-per-order', 'category' => 'User Guide', 'keywords' => 'max per order limit cap quantity per buyer add limit'],
            ['page' => 'Selling Tickets', 'section' => 'Free Tickets', 'description' => 'Offer free tickets by setting the price to zero.', 'url' => $r['tickets'].'#free-events', 'category' => 'User Guide', 'keywords' => 'free no cost zero price ticket'],
            ['page' => 'Selling Tickets', 'section' => 'Payment Processing', 'description' => 'Configure payment methods for ticket sales.', 'url' => $r['tickets'].'#payment', 'category' => 'User Guide', 'keywords' => 'payment stripe paypal invoice ninja payfast razorpay gateway'],
            ['page' => 'Selling Tickets', 'section' => 'PayPal', 'description' => 'Connect PayPal to sell tickets.', 'url' => $r['tickets'].'#paypal', 'category' => 'User Guide', 'keywords' => 'paypal client id secret sandbox test mode developer dashboard apps and credentials orders capture currencies supported pending review echeck refund partial refund multi-event cart installments gift cards'],
            ['page' => 'Selling Tickets', 'section' => 'When a PayPal checkout is refused', 'description' => 'Why PayPal may not appear, and what a buyer sees when a checkout cannot start.', 'url' => $r['tickets'].'#paypal-refused', 'category' => 'User Guide', 'keywords' => 'paypal refused declined unsupported currency no longer available amount mismatch seats released reservation expired'],
            ['page' => 'Selling Tickets', 'section' => 'Razorpay', 'description' => 'Connect Razorpay to sell tickets in Indian rupees by UPI, card, netbanking or wallet.', 'url' => $r['tickets'].'#razorpay', 'category' => 'User Guide', 'keywords' => 'razorpay india inr indian rupees upi netbanking wallet card key id key secret rzp_live rzp_test test mode payment link refund partial refund multi-event cart installments gift cards provided by this installation'],
            ['page' => 'Selling Tickets', 'section' => 'Why the Razorpay webhook matters', 'description' => 'Add the Razorpay webhook so a buyer who pays and never comes back still gets a ticket, and an unfinished checkout gives its seats back.', 'url' => $r['tickets'].'#razorpay-webhook', 'category' => 'User Guide', 'keywords' => 'razorpay webhook secret payment_link.paid payment_link.expired upi app closed tab seats held expire unpaid tickets mark paid no webhook test mode live mode'],
            ['page' => 'Selling Tickets', 'section' => 'When a Razorpay checkout is refused', 'description' => 'Why Razorpay may not appear, and what a buyer sees when a checkout cannot start.', 'url' => $r['tickets'].'#razorpay-refused', 'category' => 'User Guide', 'keywords' => 'razorpay refused minimum one rupee inr currency no longer available try again amount mismatch seats released'],
            ['page' => 'Selling Tickets', 'section' => 'Payfast', 'description' => 'Connect Payfast to sell tickets in South African rand.', 'url' => $r['tickets'].'#payfast', 'category' => 'User Guide', 'keywords' => 'payfast south africa zar rand instant eft capitec pay merchant id merchant key passphrase sandbox test mode itn instant transaction notification notify url payfast refund provided by this installation'],
            ['page' => 'Selling Tickets', 'section' => 'Invoice Ninja Modes', 'description' => 'Invoice mode vs. payment link mode for Invoice Ninja.', 'url' => $r['tickets'].'#invoiceninja-modes', 'category' => 'User Guide', 'keywords' => 'invoice ninja mode payment link'],
            ['page' => 'Selling Tickets', 'section' => 'Checkout', 'description' => 'The Checkout row (Registration form on free registration): phone number, custom fields, individual tickets, the terms link and ticket notes.', 'url' => $r['tickets'].'#checkout', 'category' => 'User Guide', 'keywords' => 'checkout registration form phone individual tickets notes terms options settings'],
            ['page' => 'Selling Tickets', 'section' => 'Sales Rules', 'description' => 'The Sales rules row: selling after the event starts, showing sold-out types and expiring unpaid orders. Sales start and end dates are set on each ticket type.', 'url' => $r['tickets'].'#sales-rules', 'category' => 'User Guide', 'keywords' => 'sales rules sales dates start end expire unpaid sell after start show unavailable options settings'],
            ['page' => 'Selling Tickets', 'section' => 'Custom Checkout Fields', 'description' => 'Add custom fields to the checkout form.', 'url' => $r['tickets'].'#checkout-fields', 'category' => 'User Guide', 'keywords' => 'checkout form fields custom'],
            ['page' => 'Selling Tickets', 'section' => 'Installment Payments', 'description' => 'Let buyers pay for an expensive ticket over monthly installments.', 'url' => $r['tickets'].'#installments', 'category' => 'User Guide', 'keywords' => 'installment installments monthly payment plan instalment split pay later spread cost deposit'],
            ['page' => 'Selling Tickets', 'section' => 'Promo Codes', 'description' => 'Create discount codes for ticket purchases.', 'url' => $r['tickets'].'#promo-codes', 'category' => 'User Guide', 'keywords' => 'promo discount coupon code'],
            ['page' => 'Selling Tickets', 'section' => 'Add-ons', 'description' => 'Offer optional items customers can add to their ticket purchase, such as parking, merchandise, or meal packages.', 'url' => $r['tickets'].'#add-ons', 'category' => 'User Guide', 'keywords' => 'add-ons optional extras merchandise parking meals'],
            ['page' => 'Allocated Seating', 'section' => 'What allocated seating is', 'description' => 'Sell the seats themselves rather than a quantity: draw your room once and reuse it across every date.', 'url' => $r['allocated_seating'].'#overview', 'category' => 'User Guide', 'keywords' => 'allocated reserved seating seats seat map assigned numbered auditorium theatre stadium'],
            ['page' => 'Allocated Seating', 'section' => 'Build the plan', 'description' => 'Levels, sections, rows, tables, standing areas, seat kinds, gangways and wheelchair spaces.', 'url' => $r['allocated_seating'].'#build', 'category' => 'User Guide', 'keywords' => 'seating plan designer rows sections levels tables wheelchair companion accessible aisle gangway layout curve'],
            ['page' => 'Allocated Seating', 'section' => 'How rows and seats are numbered', 'description' => 'Lettered or numbered rows, letters to skip, and seats running left to right, right to left or odds and evens from the middle.', 'url' => $r['allocated_seating'].'#build-numbering', 'category' => 'User Guide', 'keywords' => 'row labels seat numbering odds evens lettered numbered rename label preview'],
            ['page' => 'Allocated Seating', 'section' => 'The stage, and labels on the map', 'description' => 'Add a stage marker so buyers know which way they face, plus text labels for bars and entrances.', 'url' => $r['allocated_seating'].'#build-decorations', 'category' => 'User Guide', 'keywords' => 'stage marker decoration text label bar entrance orient facing rotate'],
            ['page' => 'Allocated Seating', 'section' => 'Put it on sale', 'description' => 'Attach a plan to an event and price each band; the plan sets the ticket quantity.', 'url' => $r['allocated_seating'].'#sell', 'category' => 'User Guide', 'keywords' => 'price band ticket type quantity attach seating plan event'],
            ['page' => 'Allocated Seating', 'section' => 'Change a single date', 'description' => 'Edit one performance without touching the rest of the run, and revert it again.', 'url' => $r['allocated_seating'].'#one-date', 'category' => 'User Guide', 'keywords' => 'modify this date only revert per date occurrence recurring'],
            ['page' => 'Allocated Seating', 'section' => 'What the buyer sees', 'description' => 'Best available or choose your own seats, the hold countdown, map and list views.', 'url' => $r['allocated_seating'].'#buying', 'category' => 'User Guide', 'keywords' => 'seat picker choose your own best available hold countdown map list'],
            ['page' => 'Allocated Seating', 'section' => 'Rules that refuse a selection', 'description' => 'The single-seat rule, accessible seating and whole-table bookings.', 'url' => $r['allocated_seating'].'#rules', 'category' => 'User Guide', 'keywords' => 'single seat orphan rule wheelchair companion whole table refused'],
            ['page' => 'Allocated Seating', 'section' => 'Run the door', 'description' => 'The box office console: hold seats back, book by phone, move or release seats, and refund the share of a released seat from Sales.', 'url' => $r['allocated_seating'].'#box-office', 'category' => 'User Guide', 'keywords' => 'box office house seats block reserve exchange release phone booking comp lookup select whole row arrived refund partial'],
            ['page' => 'Allocated Seating', 'section' => 'Seating plan report', 'description' => 'Printable seat by seat report of who is sitting where, or a CSV.', 'url' => $r['allocated_seating'].'#report', 'category' => 'User Guide', 'keywords' => 'seating report print front of house csv manifest'],
            ['page' => 'Allocated Seating', 'section' => 'Every option and limit', 'description' => 'Reference table of every seating option, choice and size limit.', 'url' => $r['allocated_seating'].'#reference', 'category' => 'User Guide', 'keywords' => 'reference options limits seat kinds table booking row labels curve caps'],
            ['page' => 'Allocated Seating', 'section' => 'The Seating plans tab', 'description' => 'A venue schedule\'s plan cards: open the designer, duplicate a plan or delete it.', 'url' => $r['allocated_seating'].'#plans-tab', 'category' => 'User Guide', 'keywords' => 'seating plans tab new plan duplicate delete open designer'],
            ['page' => 'Allocated Seating', 'section' => 'When a date stops following the plan', 'description' => 'Each date takes its own copy of the plan the first time it is opened, and later edits to the plan do not reach it.', 'url' => $r['allocated_seating'].'#date-copy', 'category' => 'User Guide', 'keywords' => 'snapshot copy date plan changes not applied'],
            ['page' => 'Vendor Maps', 'section' => 'Turning it on', 'description' => 'Open the Vendor map tab of a venue schedule, say what kind of event it is and which event it is for.', 'url' => $r['vendor_maps'].'#turning-it-on', 'category' => 'User Guide', 'keywords' => 'vendor map stall map market fair expo booth turn on setup kind farmers market craft fair flea market food festival conference'],
            ['page' => 'Vendor Maps', 'section' => 'Drafting the map from photos', 'description' => 'Take a few photos, or upload the map you already print, and AI draws the spots, areas and names for you to check.', 'url' => $r['vendor_maps'].'#drafting-from-photos', 'category' => 'User Guide', 'keywords' => 'ai photos draft map pdf printed map gemini stand somewhere high whole row signs readable pro'],
            ['page' => 'Vendor Maps', 'section' => 'Drawing and editing the map', 'description' => 'Add a row or a spot, number in order, areas, landmarks, You are here and undo, on a computer or a phone.', 'url' => $r['vendor_maps'].'#drawing', 'category' => 'User Guide', 'keywords' => 'designer draw map add row add spot number in order areas landmarks entrance restrooms parking stage you are here undo'],
            ['page' => 'Vendor Maps', 'section' => 'The Vendor map tab', 'description' => 'The two cards, the market day view, reviewing requests, moves, not coming, a vendor for one day and cancelling a day.', 'url' => $r['vendor_maps'].'#the-tab', 'category' => 'User Guide', 'keywords' => 'vendor map tab review approve decline approve all conflicts move this day only from now on not coming add vendor cancel day rain'],
            ['page' => 'Vendor Maps', 'section' => 'Sending the vendor link', 'description' => 'Send one link on WhatsApp; vendors find their spot, say what they sell and sign in with an emailed code or Google.', 'url' => $r['vendor_maps'].'#vendor-link', 'category' => 'User Guide', 'keywords' => 'vendor link whatsapp claim spot is one of these you emailed code google not coming vendor home pro'],
            ['page' => 'Vendor Maps', 'section' => 'What shoppers see', 'description' => 'The visitors\' map page, the printable entrance sign with its QR code, and the map on your own website.', 'url' => $r['vendor_maps'].'#shoppers', 'category' => 'User Guide', 'keywords' => 'shoppers visitors map page qr code entrance sign print embed iframe website search categories'],
            ['page' => 'Vendor Maps', 'section' => 'Kinds and plans', 'description' => 'The five kinds of map and which parts are free and which need Pro.', 'url' => $r['vendor_maps'].'#kinds-and-plans', 'category' => 'User Guide', 'keywords' => 'kinds market craft fair flea market food festival expo plans free pro pricing'],
            ['page' => 'Selling Tickets', 'section' => 'Managing Sales', 'description' => 'View and manage ticket sale records.', 'url' => $r['tickets'].'#managing-sales', 'category' => 'User Guide', 'keywords' => 'sales orders manage view'],
            ['page' => 'Selling Tickets', 'section' => 'Refunds', 'description' => 'Refund a Stripe, PayPal or Razorpay sale in full or in part from the Sales page, or mark a sale paid another way as refunded.', 'url' => $r['tickets'].'#refunds', 'category' => 'User Guide', 'keywords' => 'refund partial refund money back return stripe paypal mark as refunded refunded so far available to refund installment plan'],
            ['page' => 'Selling Tickets', 'section' => 'Filtering Sales', 'description' => 'Search and filter sales by buyer name, email, or event name.', 'url' => $r['tickets'].'#filtering-sales', 'category' => 'User Guide', 'keywords' => 'filter search sales buyer name email'],
            ['page' => 'Selling Tickets', 'section' => 'Sale Notifications', 'description' => 'Get notified when tickets are purchased.', 'url' => $r['tickets'].'#sale-notifications', 'category' => 'User Guide', 'keywords' => 'notification alert email'],
            ['page' => 'Selling Tickets', 'section' => 'Export Sales Data', 'description' => 'Export ticket sales as CSV.', 'url' => $r['tickets'].'#export', 'category' => 'User Guide', 'keywords' => 'export csv download data'],
            ['page' => 'Selling Tickets', 'section' => 'Check-In System', 'description' => 'QR code-based check-in for attendees.', 'url' => $r['tickets'].'#check-in', 'category' => 'User Guide', 'keywords' => 'check-in qr code scan attendee camera door'],
            ['page' => 'Selling Tickets', 'section' => 'Check-In Dashboard', 'description' => 'Dashboard for managing event check-ins.', 'url' => $r['tickets'].'#checkin-dashboard', 'category' => 'User Guide', 'keywords' => 'dashboard check-in manage'],
            ['page' => 'Selling Tickets', 'section' => 'Donations and Pay What You Want', 'description' => 'Let buyers add a donation at checkout, or pay what they want for a free ticket.', 'url' => $r['tickets'].'#donations', 'category' => 'User Guide', 'keywords' => 'donation donations pay what you want pwyw tip suggested amount fundraising sliding scale'],
            ['page' => 'Selling Tickets', 'section' => 'Wallet Passes', 'description' => 'Let buyers save their ticket to '.implode(' or ', array_keys(array_filter(['Google Wallet' => $offered['google_wallet'], 'Apple Wallet' => $offered['apple_wallet']]))).' and scan it at the door.', 'url' => $r['tickets'].'#wallet-passes', 'category' => 'User Guide', 'keywords' => ($offered['google_wallet'] ? 'google ' : '').'wallet pass phone add to wallet'.($offered['apple_wallet'] ? ' apple passbook' : '').' qr'],
            ['page' => 'Selling Tickets', 'section' => 'Waitlist', 'description' => 'Manage waitlists for sold-out events.', 'url' => $r['tickets'].'#waitlist', 'category' => 'User Guide', 'keywords' => 'waitlist waiting list sold out'],
            ['page' => 'Selling Tickets', 'section' => 'Interest List', 'description' => 'Switch on the "Notify me" card so visitors can leave an email to hear when an event\'s tickets go on sale, if it is cancelled, and shortly before it starts.', 'url' => $r['tickets'].'#interest-list', 'category' => 'User Guide', 'keywords' => 'interest notify me tell me when tickets go on sale tell me if anything changes remind reminder cancelled change notice email capture waiting turn on enable show notify me card'],
            ['page' => 'Selling Tickets', 'section' => 'Post-Event Feedback', 'description' => 'Collect star ratings and comments from attendees after events.', 'url' => $r['tickets'].'#feedback', 'category' => 'User Guide', 'keywords' => 'feedback rating stars review comment post-event'],
            ['page' => 'Selling Tickets', 'section' => 'Financial Information', 'description' => 'Refunds, taxes, processing fees, cancelled events and payouts.', 'url' => $r['tickets'].'#financial', 'category' => 'User Guide', 'keywords' => 'revenue money financial report'],
            ['page' => 'Selling Tickets', 'section' => 'Embed Widget', 'description' => 'Embed a ticket purchase or RSVP form on any website.', 'url' => $r['tickets'].'#embed-widget', 'category' => 'User Guide', 'keywords' => 'embed widget iframe ticket rsvp website'],
            ['page' => 'Selling Tickets', 'section' => 'Embed Tickets (Feature Page)', 'description' => 'Embed a ticket purchase or RSVP form on any website with one line of code.', 'url' => $r['embed_tickets_feature'], 'category' => 'User Guide', 'keywords' => 'embed tickets iframe widget website sell rsvp purchase'],
            ['page' => 'Selling Tickets', 'section' => 'The Tickets Tab', 'description' => 'The three tiles, Not needed, and what a save removes.', 'url' => $r['tickets'].'#tickets-tab', 'category' => 'User Guide', 'keywords' => 'tickets tab tiles free registration sell tickets tickets elsewhere not needed'],
            ['page' => 'Selling Tickets', 'section' => 'What Each Plan Includes', 'description' => 'Which ticketing features are on Free and which need Pro.', 'url' => $r['tickets'].'#plan-table', 'category' => 'User Guide', 'keywords' => 'plan free pro ticketing features'],
            ['page' => 'Selling Tickets', 'section' => 'The Payment Row', 'description' => 'An event\'s payment method, currency and instructions, and the warnings when a method is not connected.', 'url' => $r['tickets'].'#payment-row', 'category' => 'User Guide', 'keywords' => 'payment row method currency instructions'],
            ['page' => 'Selling Tickets', 'section' => 'Connecting Stripe', 'description' => 'Connect Stripe in Settings so an event can take card payments.', 'url' => $r['tickets'].'#stripe', 'category' => 'User Guide', 'keywords' => 'stripe connect card payments'],
            ['page' => 'Selling Tickets', 'section' => 'The Sales List', 'description' => 'The columns of the Sales list and what opening a row shows.', 'url' => $r['tickets'].'#sales-list', 'category' => 'User Guide', 'keywords' => 'sales list columns customer event total status date'],
            ['page' => 'Selling Tickets', 'section' => 'Sale Actions', 'description' => 'The three-dot menu on a sale: mark paid, refund, cancel, resend and more, and when each is offered.', 'url' => $r['tickets'].'#sale-actions', 'category' => 'User Guide', 'keywords' => 'sale actions mark paid refund cancel resend'],
            ['page' => 'Selling Tickets', 'section' => 'What the Scanner Shows', 'description' => 'Each result the ticket scanner can give at the door, and what it means.', 'url' => $r['tickets'].'#scan-results', 'category' => 'User Guide', 'keywords' => 'scanner scan result valid already checked in another event another date admit anyway overdue'],
            ['page' => 'Selling Tickets', 'section' => 'Currency Lock', 'description' => 'Why an event\'s currency cannot change once it has sales.', 'url' => $r['tickets'].'#currency-lock', 'category' => 'User Guide', 'keywords' => 'currency lock change sales'],
            ['page' => 'Selling Tickets', 'section' => 'Viewing Feedback', 'description' => 'The Feedback tab of Sales: the figures, the queue and the responses.', 'url' => $r['tickets'].'#feedback-tab', 'category' => 'User Guide', 'keywords' => 'feedback tab responses ratings export'],
            ['page' => 'Selling Tickets', 'section' => 'Tracking Installments', 'description' => 'Follow each installment plan and its payments on the Installments tab of Sales.', 'url' => $r['tickets'].'#installments-tracking', 'category' => 'User Guide', 'keywords' => 'installments tab plans payments due'],

            // Subscriptions & Passes
            ['page' => 'Subscriptions & Passes', 'section' => 'Subscriptions & Passes', 'description' => 'Sell one pass a guest pays for once and reuses across many events.', 'url' => $r['subscriptions'].'#overview', 'category' => 'User Guide', 'keywords' => 'subscription pass multi-use membership punch card visit festival season recurring reuse'],
            ['page' => 'Subscriptions & Passes', 'section' => 'How It Works', 'description' => 'The buy, scan, and track lifecycle of a pass.', 'url' => $r['subscriptions'].'#how-it-works', 'category' => 'User Guide', 'keywords' => 'how it works lifecycle buy scan track visits'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Subscription Types', 'description' => 'Visit pass, membership, festival pass, and season pass.', 'url' => $r['subscriptions'].'#types', 'category' => 'User Guide', 'keywords' => 'visit pass membership festival season punch card unlimited type'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Covered Events', 'description' => 'Choose which events a pass works at: all events, a sub-schedule, or specific events.', 'url' => $r['subscriptions'].'#coverage', 'category' => 'User Guide', 'keywords' => 'coverage covered all events sub-schedule specific cross-event'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Advance Booking', 'description' => 'Let pass holders reserve a seat for specific dates in advance, sharing one pool with regular ticket sales so you never oversell.', 'url' => $r['subscriptions'].'#advance-booking', 'category' => 'User Guide', 'keywords' => 'advance booking reserve seat ahead capacity overbooking shared pool book dates per-occurrence cap'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Cancellation Policy', 'description' => 'Set a cancellation deadline for booked dates and decide whether a late cancellation forfeits the visit or is blocked, so no-shows do not cost you seats.', 'url' => $r['subscriptions'].'#cancellation-policy', 'category' => 'User Guide', 'keywords' => 'cancellation policy deadline cutoff late cancel forfeit block no-show credit visit back seat released waiting list'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Admissions Per Event', 'description' => 'Let one pass admit more than one person per event - for example the holder plus a guest - without using extra visits.', 'url' => $r['subscriptions'].'#admissions-per-event', 'category' => 'User Guide', 'keywords' => 'admissions per event admit guest bring a guest plus one party size scan twice couple family membership holder companion'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Redeeming Passes', 'description' => 'Scan a pass at the door and read the result.', 'url' => $r['subscriptions'].'#redeeming', 'category' => 'User Guide', 'keywords' => 'redeem scan check-in door event selector visit already expired not covered'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Tracking Subscriptions', 'description' => 'See who used a pass, how many visits, and at which events.', 'url' => $r['subscriptions'].'#monitoring', 'category' => 'User Guide', 'keywords' => 'track usage visits subscriptions tab subscribers report monitor'],
            ['page' => 'Subscriptions & Passes', 'section' => 'Passes and Individual tickets', 'description' => 'An event with a pass type cannot use Individual tickets.', 'url' => $r['subscriptions'].'#pass-individual-tickets', 'category' => 'User Guide', 'keywords' => 'pass individual tickets disabled switch off'],

            // Gift Cards
            ['page' => 'Appointments', 'section' => 'Overview', 'description' => 'Let guests book time with you on a public page: appointment types, weekly hours, and a shareable booking link.', 'url' => $r['appointments'].'#overview', 'category' => 'User Guide', 'keywords' => 'appointments booking calendly book a time one on one slots meeting'],
            ['page' => 'Appointments', 'section' => 'Appointment Types', 'description' => 'Create appointment types with a name, any duration and a start-time interval; one is free, more and pricing are Pro. Toggle them active or inactive.', 'url' => $r['appointments'].'#appointment-types', 'category' => 'User Guide', 'keywords' => 'appointment type duration create toggle active inactive intro call session start times interval slot'],
            ['page' => 'Appointments', 'section' => 'Hosts', 'description' => 'Book a type with one person on your team (Enterprise): their bookings and days away block its times, they get the booking emails, and guests see who they are meeting.', 'url' => $r['appointments'].'#hosts', 'category' => 'User Guide', 'keywords' => 'host team member staff admin with sam hours days away calendar per person round robin left the team choose a host enterprise'],
            ['page' => 'Appointments', 'section' => 'When a Host Leaves the Team', 'description' => 'A departing host\'s types are switched off and the owner emailed; their bookings stay and can be moved or cancelled.', 'url' => $r['appointments'].'#hosts-leaving', 'category' => 'User Guide', 'keywords' => 'host left team removed viewer off choose a host bookings move cancel'],
            ['page' => 'Appointments', 'section' => 'Weekly Hours', 'description' => 'Set the hours you take bookings for each day of the week, in your schedule timezone.', 'url' => $r['appointments'].'#weekly-hours', 'category' => 'User Guide', 'keywords' => 'weekly hours availability days ranges timezone open'],
            ['page' => 'Appointments', 'section' => 'Date Overrides', 'description' => 'Close a single date or give it different hours, for holidays and one-off changes to your weekly hours.', 'url' => $r['appointments'].'#date-overrides', 'category' => 'User Guide', 'keywords' => 'date override block date holiday day off closed unavailable special hours one off vacation'],
            ['page' => 'Appointments', 'section' => 'Scheduling Rules', 'description' => 'Add buffers between appointments, require minimum notice, and limit how far ahead guests can book.', 'url' => $r['appointments'].'#buffers-and-notice', 'category' => 'User Guide', 'keywords' => 'buffer minimum notice booking window lead time padding'],
            ['page' => 'Appointments', 'section' => 'Where You Meet', 'description' => 'Set each appointment type as in person, online, or by phone, with the address, meeting link, or number.', 'url' => $r['appointments'].'#location', 'category' => 'User Guide', 'keywords' => 'location in person online phone address meeting link video call zoom number where'],
            ['page' => 'Appointments', 'section' => 'What You Ask Guests', 'description' => 'Collect a name and email, optionally ask for or require a phone number, and let guests leave notes.', 'url' => $r['appointments'].'#guest-details', 'category' => 'User Guide', 'keywords' => 'guest details name email phone number required notes questions'],
            ['page' => 'Appointments', 'section' => 'Payments', 'description' => 'Take payment for appointments on Pro with Stripe, PayPal, Payfast, Razorpay, a payment link, or cash; online payments hold the time until paid, and a booking is refunded from the Sales page.', 'url' => $r['appointments'].'#payments', 'category' => 'User Guide', 'keywords' => 'paid appointment stripe paypal payfast razorpay payment link cash price charge currency payment pending expired unpaid hold refund'],
            ['page' => 'Appointments', 'section' => 'Refunds', 'description' => 'Refund a booking from the Sales page: a full Stripe, PayPal or Razorpay refund cancels it and frees the time, a partial one keeps it, and Payfast, payment link or cash bookings are marked refunded.', 'url' => $r['appointments'].'#refunds', 'category' => 'User Guide', 'keywords' => 'refund appointment booking stripe paypal razorpay partial refund mark as refunded money back cancel paid booking refund before cancelling'],
            ['page' => 'Appointments', 'section' => 'Approval', 'description' => 'Require approval so new bookings arrive as requests you accept or decline.', 'url' => $r['appointments'].'#approval', 'category' => 'User Guide', 'keywords' => 'approval request accept decline confirm pending'],
            ['page' => 'Appointments', 'section' => 'Managing Bookings', 'description' => 'View upcoming, pending, past, and cancelled bookings; approve or decline pending ones and cancel a booking when needed.', 'url' => $r['appointments'].'#bookings', 'category' => 'User Guide', 'keywords' => 'bookings manage cancel upcoming pending past list approve decline accept phone notes amount'],
            ['page' => 'Appointments', 'section' => 'Rescheduling', 'description' => 'Move a booking to another time without cancelling it: the guest can do it from their private link, you can do it from the Bookings row, and the payment and calendar invite carry over.', 'url' => $r['appointments'].'#rescheduling', 'category' => 'User Guide', 'keywords' => 'reschedule rescheduling move change time moved change booking time new time short notice notify guest note requires approval again'],
            ['page' => 'Appointments', 'section' => 'The Booking Page', 'description' => 'Share your /book link or the Book a Time button; guests pick an open time in their own timezone and get a confirmation, a calendar invite, and a reminder.', 'url' => $r['appointments'].'#guest-booking', 'category' => 'User Guide', 'keywords' => 'guest booking page book link share url book a time button timezone confirmation calendar invite reminder manage link cancel'],
            ['page' => 'Appointments', 'section' => 'Good to Know', 'description' => 'Email settings are required for confirmations, reminders skip unconfirmed bookings, and bookings stay off your public schedule.', 'url' => $r['appointments'].'#good-to-know', 'category' => 'User Guide', 'keywords' => 'email settings required reminder private booking not on schedule deactivate availability difference pro google wallet pass qr ticket buyers newsletter'],
            ['page' => 'Appointments', 'section' => 'The Types List', 'description' => 'What each appointment type shows on the Appointments tab, its Actions menu and the "Your booking page" row.', 'url' => $r['appointments'].'#types-list', 'category' => 'User Guide', 'keywords' => 'appointment types list preview copy link clone delete active'],
            ['page' => 'Appointments', 'section' => 'What a Free Schedule Can Save', 'description' => 'Date overrides, scheduling rules, approval and paid bookings need Pro; what happens when a Free schedule fills them in.', 'url' => $r['appointments'].'#advanced-on-free', 'category' => 'User Guide', 'keywords' => 'free plan pro date overrides buffers approval paid'],
            ['page' => 'Gift Cards', 'section' => 'Overview', 'description' => 'Sell gift cards that customers buy for someone else and redeem toward tickets for any event on your schedule.', 'url' => $r['gift_cards'].'#overview', 'category' => 'User Guide', 'keywords' => 'gift card voucher present buy for someone denomination balance redeem credit'],
            ['page' => 'Gift Cards', 'section' => 'Enabling Gift Cards', 'description' => 'Turn on gift cards, set the denominations, currency, validity period, and how buyers pay.', 'url' => $r['gift_cards'].'#setup', 'category' => 'User Guide', 'keywords' => 'enable setup denominations amounts currency validity expiry payment method pro'],
            ['page' => 'Gift Cards', 'section' => 'Buying a Gift Card', 'description' => 'Buyers pick an amount, enter the recipient details and a message, and pay; the recipient is emailed the code.', 'url' => $r['gift_cards'].'#buying', 'category' => 'User Guide', 'keywords' => 'buy purchase recipient message send to self email delivery receipt'],
            ['page' => 'Gift Cards', 'section' => 'Redeeming at Checkout', 'description' => 'Customers enter the gift card code at ticket checkout to deduct the balance; any remainder stays on the card.', 'url' => $r['gift_cards'].'#redeeming', 'category' => 'User Guide', 'keywords' => 'redeem checkout code balance partial remainder deduct apply pay difference'],
            ['page' => 'Gift Cards', 'section' => 'Managing Gift Cards', 'description' => 'Track sold gift cards, balances, and redemptions on the Sales page, and mark, cancel, or refund them.', 'url' => $r['gift_cards'].'#managing', 'category' => 'User Guide', 'keywords' => 'manage track sales tab balance outstanding mark paid cancel refund resend'],
            ['page' => 'Gift Cards', 'section' => 'Why a Code Can Be Refused', 'description' => 'The reasons checkout turns a gift card code down.', 'url' => $r['gift_cards'].'#code-refused', 'category' => 'User Guide', 'keywords' => 'gift card code refused invalid expired currency'],
            ['page' => 'Gift Cards', 'section' => 'Abandoned Checkout', 'description' => 'The balance goes back to the card when an unpaid order expires.', 'url' => $r['gift_cards'].'#abandoned-checkout', 'category' => 'User Guide', 'keywords' => 'abandoned checkout balance returned unpaid'],

            // Event Graphics
            ['page' => 'Event Graphics', 'section' => 'Overview', 'description' => 'Generate a shareable image and ready-to-paste text from your upcoming events, free on every plan.', 'url' => $r['event_graphics'].'#overview', 'category' => 'User Guide', 'keywords' => 'graphics images social media flyer free plan credit watermark download copy'],
            ['page' => 'Event Graphics', 'section' => 'Layout and Shape', 'description' => 'Grid, Rows or List, flyers per row, and a fixed social shape: Square, Portrait, Story or Wide, or leave it on Natural.', 'url' => $r['event_graphics'].'#overview', 'category' => 'User Guide', 'keywords' => 'layout grid rows list flyers per row shape image size square portrait story wide landscape natural auto 1080 1200 630 social format instagram facebook dimensions aspect ratio'],
            ['page' => 'Event Graphics', 'section' => 'Which Events', 'description' => 'Which upcoming events are used, how many, a limit per performer or venue, and leaving recurring events out.', 'url' => $r['event_graphics'].'#events', 'category' => 'User Guide', 'keywords' => 'events number of events limit per performer talent venue per schedule max cap variety diversity same band repeat dominate spread lineup unlimited recurring exclude flyer required'],
            ['page' => 'Event Graphics', 'section' => 'Dates and Numbers', 'description' => 'A date strip on or above each flyer, your own text in place of the date, and a numbered badge per flyer.', 'url' => $r['event_graphics'].'#dates-and-numbers', 'category' => 'User Guide', 'keywords' => 'date strip overlay above flyer show text number badge numbered flyers'],
            ['page' => 'Event Graphics', 'section' => 'Header & Footer Text', 'description' => 'Add a header image, your profile image, a headline above and a sign-off below the events.', 'url' => $r['event_graphics'].'#header-footer-text', 'category' => 'User Guide', 'keywords' => 'header footer text headline tagline branding signoff header image profile image logo'],
            ['page' => 'Event Graphics', 'section' => 'Text Template', 'description' => 'How each event is written in the caption that goes with the graphic.', 'url' => $r['event_graphics'].'#text-template', 'category' => 'User Guide', 'keywords' => 'template text format caption wording whatsapp bold'],
            ['page' => 'Event Graphics', 'section' => 'Quick Reference', 'description' => 'Essential template variables at a glance.', 'url' => $r['event_graphics'].'#quick-reference', 'category' => 'User Guide', 'keywords' => 'variables reference cheatsheet price discount before after coupon'],
            ['page' => 'Event Graphics', 'section' => 'All Template Variables', 'description' => 'Complete list of available template variables.', 'url' => $r['event_graphics'].'#variables', 'category' => 'User Guide', 'keywords' => 'variables placeholders tokens price discount before after coupon'],
            ['page' => 'Event Graphics', 'section' => 'AI Text Prompt', 'description' => 'Tell AI how to rewrite the caption (Enterprise).', 'url' => $r['event_graphics'].'#ai-prompt', 'category' => 'User Guide', 'keywords' => 'ai prompt transform text rewrite caption instruction'],
            ['page' => 'Event Graphics', 'section' => 'Email Scheduling', 'description' => 'Have the graphic and its caption emailed daily, weekly or monthly (Enterprise).', 'url' => $r['event_graphics'].'#email-scheduling', 'category' => 'User Guide', 'keywords' => 'email schedule scheduled automatic send it now last sent'],
            ['page' => 'Event Graphics', 'section' => 'Public Link', 'description' => 'Keep the graphic at a fixed public address, redrawn every hour, for a screen or a website (Enterprise).', 'url' => $r['event_graphics'].'#public-link', 'category' => 'User Guide', 'keywords' => 'public link static url address digital signage screen tv display embed image website kiosk'],
            ['page' => 'Event Graphics', 'section' => 'Caption Options', 'description' => 'The switches that decide what the caption beside the graphic includes.', 'url' => $r['event_graphics'].'#text-options', 'category' => 'User Guide', 'keywords' => 'caption text options url link short https event id english every upcoming event'],
            ['page' => 'Event Graphics', 'section' => 'Graphic shapes and sizes', 'description' => 'The shapes a graphic can take and where each is used.', 'url' => $r['event_graphics'].'#shape', 'category' => 'User Guide', 'keywords' => 'shape size square story portrait landscape instagram'],

            // Analytics
            ['page' => 'Analytics', 'section' => 'Overview', 'description' => 'Introduction to the analytics dashboard.', 'url' => $r['analytics'].'#overview', 'category' => 'User Guide', 'keywords' => 'analytics dashboard stats'],
            ['page' => 'Analytics', 'section' => 'Filters', 'description' => 'Filter by schedule, date range, and period.', 'url' => $r['analytics'].'#filters', 'category' => 'User Guide', 'keywords' => 'filter date range period'],
            ['page' => 'Analytics', 'section' => 'Web Analytics', 'description' => 'Views, devices, top events, broken links, traffic sources, visitor locations, and clicks on your social and short links.', 'url' => $r['analytics'].'#web-analytics', 'category' => 'User Guide', 'keywords' => 'views devices traffic sources geography country visitor locations social clicks short links link clicks broken links 404 not found missing event views'],
            ['page' => 'Analytics', 'section' => 'Revenue', 'description' => 'Revenue stats, conversion rates, promo codes, boost and newsletter funnels; revenue is not net of partial refunds.', 'url' => $r['analytics'].'#revenue', 'category' => 'User Guide', 'keywords' => 'revenue conversion promo boost newsletter funnel refund partial refund gross appointments'],
            ['page' => 'Analytics', 'section' => 'Check-ins', 'description' => 'Tickets sold, attendance rates, arrival times, and event breakdown.', 'url' => $r['analytics'].'#checkins', 'category' => 'User Guide', 'keywords' => 'checkins attendance arrival tickets sold no-shows'],
            ['page' => 'Analytics', 'section' => 'Realtime', 'description' => 'The Realtime tab of Analytics: live traffic to your own schedule pages, page views as they happen, visitors who accepted cookies as rows with no name, the last 24 hours of sales, registrations, followers and requests with no names, and how many have checked in at an event that is on.', 'url' => $r['analytics'].'#realtime', 'category' => 'User Guide', 'keywords' => 'realtime live visitors now right now traffic page views online who is on my page activity last 24 hours sales registrations followers requests at the door arrivals checked in checkouts'],
            ['page' => 'Analytics', 'section' => 'No Data State', 'description' => 'Why analytics data might be missing.', 'url' => $r['analytics'].'#no-data', 'category' => 'User Guide', 'keywords' => 'empty no data missing'],
            ['page' => 'Analytics', 'section' => 'What Counts as a View', 'description' => 'Bots, your own team, embeds and the per-visitor daily caps: what is left out of the count.', 'url' => $r['analytics'].'#web-counting', 'category' => 'User Guide', 'keywords' => 'view counted bots team embed cap'],
            ['page' => 'Analytics', 'section' => 'Realtime: Live Traffic', 'description' => 'Page views and visitors on your pages now, top pages, sources, countries and devices.', 'url' => $r['analytics'].'#realtime-traffic', 'category' => 'User Guide', 'keywords' => 'realtime live traffic visitors now page views'],
            ['page' => 'Analytics', 'section' => 'Realtime: At the Door Today', 'description' => 'Arrivals at an event that is on: checked in out of sold, and the last 30 minutes.', 'url' => $r['analytics'].'#realtime-door', 'category' => 'User Guide', 'keywords' => 'door check-in arrivals today event'],
            ['page' => 'Analytics', 'section' => 'Realtime: Activity', 'description' => 'The last 24 hours of sales, registrations, bookings, followers and requests, with no names.', 'url' => $r['analytics'].'#realtime-activity', 'category' => 'User Guide', 'keywords' => 'activity last 24 hours sales registrations followers requests'],
            ['page' => 'Analytics', 'section' => 'Realtime: Who Is Counted', 'description' => 'Who is left out, who is a page view only, and who is listed without a name.', 'url' => $r['analytics'].'#realtime-privacy', 'category' => 'User Guide', 'keywords' => 'privacy cookies consent counted listed'],

            // Account Settings
            ['page' => 'Account Settings', 'section' => 'Profile Information', 'description' => 'Manage name, email, phone number, default schedule and profile image.', 'url' => $r['account_settings'].'#profile', 'category' => 'User Guide', 'keywords' => 'name email phone profile image avatar default schedule'],
            ['page' => 'Account Settings', 'section' => 'Preferences', 'description' => 'Email updates, suggestions, and being asked before you follow a schedule.', 'url' => $r['account_settings'].'#preferences', 'category' => 'User Guide', 'keywords' => 'preferences email updates unsubscribe suggestions setup guide follow consent'],
            ['page' => 'Account Settings', 'section' => 'Localization', 'description' => 'Set your timezone, language and 12 or 24-hour clock.', 'url' => $r['account_settings'].'#localization', 'category' => 'User Guide', 'keywords' => 'timezone language 24 hour time clock localization portuguese brazil portugal european'],
            ['page' => 'Account Settings', 'section' => 'Accessibility', 'description' => 'Bring back the accessibility widget after hiding it.', 'url' => $r['account_settings'].'#accessibility', 'category' => 'User Guide', 'keywords' => 'accessibility widget show hidden'],
            ['page' => 'Account Settings', 'section' => 'Appearance', 'description' => 'Choose light or dark mode and pick from three light and three dark colour palettes.', 'url' => $r['account_settings'].'#appearance', 'category' => 'User Guide', 'keywords' => 'appearance theme dark mode light palette colours colors sand mist paper espresso midnight carbon'],
            ['page' => 'Account Settings', 'section' => 'Payment Methods', 'description' => 'Configure payment methods for ticket sales.', 'url' => $r['account_settings'].'#payments', 'category' => 'User Guide', 'keywords' => 'payment method gateway stripe paypal invoice ninja payfast razorpay payment link cash refund refunds installments'],
            ['page' => 'Account Settings', 'section' => 'Stripe', 'description' => 'Connect Stripe for payment processing.', 'url' => $r['account_settings'].'#stripe', 'category' => 'User Guide', 'keywords' => 'stripe connect payment'],
            ['page' => 'Account Settings', 'section' => 'Invoice Ninja', 'description' => 'Set up Invoice Ninja as a payment gateway.', 'url' => $r['account_settings'].'#invoice-ninja', 'category' => 'User Guide', 'keywords' => 'invoice ninja payment'],
            ['page' => 'Account Settings', 'section' => 'Payment Link', 'description' => 'Send buyers to your own payment page, such as a bank transfer page.', 'url' => $r['account_settings'].'#payment-url', 'category' => 'User Guide', 'keywords' => 'payment link url custom bank transfer external mark paid'],
            ['page' => 'Account Settings', 'section' => 'PayPal', 'description' => 'Connect PayPal to take payments.', 'url' => $r['account_settings'].'#paypal', 'category' => 'User Guide', 'keywords' => 'paypal client id secret test mode sandbox developer dashboard checked when you save provided by this installation administrator account'],
            ['page' => 'Account Settings', 'section' => 'Payfast', 'description' => 'Connect Payfast to take South African payments.', 'url' => $r['account_settings'].'#payfast', 'category' => 'User Guide', 'keywords' => 'payfast south africa zar rand merchant id merchant key passphrase test mode sandbox instant eft capitec provided by this installation administrator account'],
            ['page' => 'Account Settings', 'section' => 'When you are paid', 'description' => 'Ticket money goes straight to your own payment account, which pays it out to your bank on its own schedule.', 'url' => $r['account_settings'].'#payouts', 'category' => 'User Guide', 'keywords' => 'payout payouts paid when bank transfer stripe paypal razorpay payfast settlement first payout 7 to 14 days vendors balance'],
            ['page' => 'Account Settings', 'section' => 'Razorpay', 'description' => 'Connect Razorpay to take payments in Indian rupees.', 'url' => $r['account_settings'].'#razorpay', 'category' => 'User Guide', 'keywords' => 'razorpay india inr indian rupees upi key id key secret webhook secret webhook url test mode checked when you save no webhook provided by this installation administrator account'],
            ['page' => 'Account Settings', 'section' => 'API Settings', 'description' => 'Manage API access and keys (Pro).', 'url' => $r['account_settings'].'#api', 'category' => 'User Guide', 'keywords' => 'api key token access'],
            ['page' => 'Account Settings', 'section' => 'Webhooks', 'description' => 'Configure webhook notifications (Pro).', 'url' => $r['account_settings'].'#webhooks', 'category' => 'User Guide', 'keywords' => 'webhooks notifications callback'],
            ['page' => 'Account Settings', 'section' => 'Google Settings', 'description' => 'Manage Google account and calendar sync.', 'url' => $r['account_settings'].'#google', 'category' => 'User Guide', 'keywords' => 'google account calendar oauth'],
            ['page' => 'Account Settings', 'section' => 'Outlook Calendar', 'description' => 'Connect your Outlook / Microsoft 365 account for calendar sync.', 'url' => $r['account_settings'].'#microsoft', 'category' => 'User Guide', 'keywords' => 'outlook microsoft 365 office account calendar oauth'],
            ['page' => 'Account Settings', 'section' => 'Facebook Settings', 'description' => 'Connect your Facebook account to log in with Facebook.', 'url' => $r['account_settings'].'#facebook', 'category' => 'User Guide', 'keywords' => 'facebook login sign in connect disconnect social account'],
            ['page' => 'Account Settings', 'section' => 'Boosts', 'description' => 'For a boost partner: connect your Facebook Page and ad account, say how businesses pay you, and add the fee card.', 'url' => $r['account_settings'].'#boosts', 'category' => 'User Guide', 'keywords' => 'boost partner page ad account share business id confirm fee card'],
            ['page' => 'Account Settings', 'section' => 'Backup & Restore', 'description' => 'Export and import schedule data as backup files.', 'url' => $r['account_settings'].'#backup', 'category' => 'User Guide', 'keywords' => 'backup restore export import data migration download upload interest list waitlist subscribers personal data'],
            ['page' => 'Account Settings', 'section' => 'App Update', 'description' => 'Check application update status (selfhosted).', 'url' => $r['account_settings'].'#app-update', 'category' => 'User Guide', 'keywords' => 'update version selfhosted'],
            ['page' => 'Account Settings', 'section' => 'Exporting a Backup', 'description' => 'Export schedules as a .zip file, with or without their images.', 'url' => $r['account_settings'].'#backup-export', 'category' => 'User Guide', 'keywords' => 'backup export download zip schedules'],
            ['page' => 'Account Settings', 'section' => 'Importing a Backup', 'description' => 'Restore schedules from a backup file as new schedules.', 'url' => $r['account_settings'].'#backup-import', 'category' => 'User Guide', 'keywords' => 'backup import restore upload zip'],
            ['page' => 'Account Settings', 'section' => 'Update Password', 'description' => 'Change your account password.', 'url' => $r['account_settings'].'#password', 'category' => 'User Guide', 'keywords' => 'password change security'],
            ['page' => 'Account Settings', 'section' => 'Two-Factor Authentication', 'description' => 'Enable 2FA for account security.', 'url' => $r['account_settings'].'#two-factor', 'category' => 'User Guide', 'keywords' => '2fa two-factor authentication security totp'],
            ['page' => 'Account Settings', 'section' => 'Your Data', 'description' => 'Download a copy of the personal data held about your account and email address.', 'url' => $r['account_settings'].'#your-data', 'category' => 'User Guide', 'keywords' => 'download my data export gdpr personal data access portability copy'],
            ['page' => 'Account Settings', 'section' => 'Delete Account', 'description' => 'Permanently delete your account.', 'url' => $r['account_settings'].'#delete-account', 'category' => 'User Guide', 'keywords' => 'delete remove account'],

            // Scan Agenda
            ['page' => 'Scan Agenda', 'section' => 'Overview', 'description' => 'Use AI to scan printed agendas and create event parts.', 'url' => $r['scan_agenda'].'#overview', 'category' => 'User Guide', 'keywords' => 'scan photo agenda ai camera'],
            ['page' => 'Scan Agenda', 'section' => 'Getting Started', 'description' => 'Access Scan Agenda from the admin panel.', 'url' => $r['scan_agenda'].'#getting-started', 'category' => 'User Guide', 'keywords' => 'start begin access'],
            ['page' => 'Scan Agenda', 'section' => 'How It Works', 'description' => 'Steps for scanning, parsing, reviewing, and saving.', 'url' => $r['scan_agenda'].'#how-it-works', 'category' => 'User Guide', 'keywords' => 'process steps workflow'],
            ['page' => 'Scan Agenda', 'section' => 'Custom AI Prompt', 'description' => 'Customize AI instructions for agenda parsing.', 'url' => $r['scan_agenda'].'#custom-prompt', 'category' => 'User Guide', 'keywords' => 'prompt customize instructions'],
            ['page' => 'Scan Agenda', 'section' => 'Tips', 'description' => 'Best practices for scanning agendas.', 'url' => $r['scan_agenda'].'#tips', 'category' => 'User Guide', 'keywords' => 'tips best practices lighting'],

            // Boost
            ['page' => 'Boost', 'section' => 'Overview', 'description' => 'Promote events with Facebook and Instagram ads.', 'url' => $r['boost'].'#overview', 'category' => 'User Guide', 'keywords' => 'boost promote advertise facebook instagram meta'],
            ['page' => 'Boost', 'section' => 'On-Network Promotions', 'description' => 'Buy promoted placement on other schedules on this site, priced per view or per click.', 'url' => $r['boost'].'#on-network', 'category' => 'User Guide', 'keywords' => 'promotion promoted network cpm cpc budget targeting countries review refund'],
            ['page' => 'Boost', 'section' => 'Hosting Other Schedules\' Promotions', 'description' => 'Decline to carry other schedules\' promotions, and any ads, on your own public pages.', 'url' => $r['boost'].'#on-network-hosting', 'category' => 'User Guide', 'keywords' => 'host promotions opt out opt-out decline ads adsense free plan my pages'],
            ['page' => 'Boost', 'section' => 'Quick Mode', 'description' => 'Create ad campaigns quickly with minimal setup.', 'url' => $r['boost'].'#quick-mode', 'category' => 'User Guide', 'keywords' => 'quick fast simple campaign'],
            ['page' => 'Boost', 'section' => 'Advanced Mode', 'description' => 'Full control over budget, targeting, and creative.', 'url' => $r['boost'].'#advanced-mode', 'category' => 'User Guide', 'keywords' => 'advanced targeting budget creative'],
            ['page' => 'Boost', 'section' => 'Smart Defaults', 'description' => 'Automatic configuration based on event type.', 'url' => $r['boost'].'#smart-defaults', 'category' => 'User Guide', 'keywords' => 'defaults automatic smart'],
            ['page' => 'Boost', 'section' => 'Managing Campaigns', 'description' => 'View campaign statuses and manage ads.', 'url' => $r['boost'].'#managing-campaigns', 'category' => 'User Guide', 'keywords' => 'campaigns manage status'],
            ['page' => 'Boost', 'section' => 'Spending Limits', 'description' => 'Budget limits based on campaign history.', 'url' => $r['boost'].'#spending-limits', 'category' => 'User Guide', 'keywords' => 'budget limits spending cap'],
            ['page' => 'Boost', 'section' => 'Boosting Under Your Own Page', 'description' => 'Run every boost on your schedules under your own Facebook Page and ad account, approving each ad first.', 'url' => $r['boost'].'#partners', 'category' => 'User Guide', 'keywords' => 'partner network reseller own page ad account approve request share business'],
            ['page' => 'Boost', 'section' => 'Every Boost Is a Request', 'description' => 'Approve or send back each ad, record the payment, and stop a boost.', 'url' => $r['boost'].'#partners-requests', 'category' => 'User Guide', 'keywords' => 'approve decline payment received stop withdraw request version'],
            ['page' => 'Boost', 'section' => 'Campaigns and Statements', 'description' => 'Spend, payments and the monthly fee on actual ad spend.', 'url' => $r['boost'].'#partners-campaigns', 'category' => 'User Guide', 'keywords' => 'statement fee spend export reconcile invoice monthly'],
            ['page' => 'Boost', 'section' => 'Analytics', 'description' => 'View campaign performance and metrics.', 'url' => $r['boost'].'#analytics', 'category' => 'User Guide', 'keywords' => 'analytics performance metrics reach impressions'],
            ['page' => 'Boost', 'section' => 'Billing & Refunds', 'description' => 'Pricing structure and refund policy.', 'url' => $r['boost'].'#billing', 'category' => 'User Guide', 'keywords' => 'billing pricing refund cost'],
            ['page' => 'Boost', 'section' => 'Tips', 'description' => 'Best practices for successful ad campaigns.', 'url' => $r['boost'].'#tips', 'category' => 'User Guide', 'keywords' => 'tips best practices advice'],
            ['page' => 'Boost', 'section' => 'The Boost Event Button on an Event', 'description' => 'Where the Boost Event button is on the event form, and what each of its states means.', 'url' => $r['boost'].'#boost-from-event', 'category' => 'User Guide', 'keywords' => 'boost event button event form actions'],

            // ===== SELFHOST =====

            // Overview (the group's landing page)
            ['page' => 'Selfhost', 'section' => 'Selfhost Guides', 'description' => 'Where to start when deploying Event Schedule on your own server, and which integration guides to add.', 'url' => $r['selfhost_index'].'#guides', 'category' => 'Selfhost', 'keywords' => 'selfhost self hosted on premise own server single tenant guides index overview'],

            // Installation
            ['page' => 'Docker', 'section' => 'Overview', 'description' => 'Run Event Schedule with Docker Compose: the app, Nginx, MariaDB and the scheduler as four containers.', 'url' => $r['selfhost_docker'].'#overview', 'category' => 'Selfhost', 'keywords' => 'docker compose container install selfhost'],
            ['page' => 'Docker', 'section' => 'Fix the Application Key', 'description' => 'Keep APP_KEY in .env so a rebuilt image does not sign everyone out.', 'url' => $r['selfhost_docker'].'#app-key', 'category' => 'Selfhost', 'keywords' => 'docker app_key key generate rebuild'],
            ['page' => 'Docker', 'section' => 'Serve It Over HTTPS', 'description' => 'APP_ENV, APP_URL, SESSION_SECURE_COOKIE and TRUSTED_PROXIES behind Caddy, SWAG, Nginx Proxy Manager or Traefik.', 'url' => $r['selfhost_docker'].'#https', 'category' => 'Selfhost', 'keywords' => 'docker https reverse proxy caddy swag traefik nginx proxy manager trusted_proxies'],
            ['page' => 'Docker', 'section' => 'Backups', 'description' => 'Dump the MariaDB database and archive the storage volume.', 'url' => $r['selfhost_docker'].'#backups', 'category' => 'Selfhost', 'keywords' => 'docker backup volume mariadb dump restore'],
            ['page' => 'Docker', 'section' => 'Updating', 'description' => 'Rebuild the image without the cache, or pin a release with APP_REF.', 'url' => $r['selfhost_docker'].'#updating', 'category' => 'Selfhost', 'keywords' => 'docker update upgrade rebuild no-cache app_ref release'],
            ['page' => 'Installation', 'section' => 'Overview', 'description' => 'Manual installation guide for selfhosted deployments.', 'url' => $r['selfhost_installation'].'#overview', 'category' => 'Selfhost', 'keywords' => 'install setup deploy server'],
            ['page' => 'Installation', 'section' => 'Requirements', 'description' => 'Server requirements: PHP 8.2+, MySQL 5.7+ or MariaDB 10.3+, the PHP extensions, HTTPS and a cron entry.', 'url' => $r['selfhost_installation'].'#requirements', 'category' => 'Selfhost', 'keywords' => 'requirements php 8.2 mysql mariadb extensions gd server'],
            ['page' => 'Installation', 'section' => 'Set Up the Database', 'description' => 'Create MySQL database and user.', 'url' => $r['selfhost_installation'].'#database', 'category' => 'Selfhost', 'keywords' => 'database mysql create'],
            ['page' => 'Installation', 'section' => 'Download the Application', 'description' => 'Download and extract Event Schedule files.', 'url' => $r['selfhost_installation'].'#download', 'category' => 'Selfhost', 'keywords' => 'download extract files'],
            ['page' => 'Installation', 'section' => 'Set File Permissions', 'description' => 'Set proper directory permissions.', 'url' => $r['selfhost_installation'].'#permissions', 'category' => 'Selfhost', 'keywords' => 'permissions chmod directories'],
            ['page' => 'Installation', 'section' => 'Run the Setup Wizard', 'description' => 'Copy .env, hand it to the web-server user, and run the browser setup wizard.', 'url' => $r['selfhost_installation'].'#environment', 'category' => 'Selfhost', 'keywords' => 'env environment configuration'],
            ['page' => 'Installation', 'section' => 'User Accounts and Registration', 'description' => 'Selfhost is single user by default; enable ALLOW_REGISTRATION to let others sign up.', 'url' => $r['selfhost_installation'].'#user-accounts', 'category' => 'Selfhost', 'keywords' => 'registration sign up register accounts users ALLOW_REGISTRATION single user attendees multi user public registration'],
            ['page' => 'Installation', 'section' => 'Running Behind a Reverse Proxy', 'description' => 'Set TRUSTED_PROXIES when running behind Nginx, Apache, or Cloudflare.', 'url' => $r['selfhost_installation'].'#reverse-proxy', 'category' => 'Selfhost', 'keywords' => 'proxy reverse proxy nginx apache cloudflare hestiacp https forwarded proto redirect loop TRUSTED_PROXIES'],
            ['page' => 'Installation', 'section' => 'Set Up the Cron Job', 'description' => 'Configure scheduled tasks for the application.', 'url' => $r['selfhost_installation'].'#cron', 'category' => 'Selfhost', 'keywords' => 'cron scheduler task'],
            ['page' => 'Installation', 'section' => 'Verification', 'description' => 'Test and verify the installation.', 'url' => $r['selfhost_installation'].'#verification', 'category' => 'Selfhost', 'keywords' => 'verify test check'],
            ['page' => 'Installation', 'section' => 'Troubleshooting', 'description' => 'Fix setup problems: permission denied on laravel.log, 500 errors, getting back to the setup wizard, and QR codes that will not scan.', 'url' => $r['selfhost_installation'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'troubleshoot fix permission denied laravel.log 500 setup wizard locked out app_url storage qr code will not scan invalid ticket document root public directory'],
            ['page' => 'Installation', 'section' => 'Push Notifications', 'description' => 'Enable optional OneSignal web push notifications that mirror email notifications.', 'url' => $r['selfhost_installation'].'#push-notifications', 'category' => 'Selfhost', 'keywords' => 'push notifications onesignal web push browser mobile alerts ONESIGNAL_APP_ID'],
            ['page' => 'Installation', 'section' => 'Spam Protection', 'description' => 'Add a Cloudflare Turnstile challenge to checkout, gift card purchases and fan content submissions.', 'url' => $r['selfhost_installation'].'#spam-protection', 'category' => 'Selfhost', 'keywords' => 'spam bots turnstile cloudflare captcha challenge TURNSTILE_SITE_KEY TURNSTILE_SECRET_KEY checkout gift cards fan content'],

            // Stripe (Selfhost)
            ['page' => 'Stripe Integration', 'section' => 'Overview', 'description' => 'Set up Stripe for payment processing.', 'url' => $r['selfhost_stripe'].'#overview', 'category' => 'Selfhost', 'keywords' => 'stripe payment setup'],
            ['page' => 'Stripe Integration', 'section' => 'Choose Your Setup', 'description' => 'Select the right deployment option.', 'url' => $r['selfhost_stripe'].'#choose-setup', 'category' => 'Selfhost', 'keywords' => 'setup option deployment'],
            ['page' => 'Stripe Integration', 'section' => 'For Selfhosted Users', 'description' => 'Stripe configuration for selfhosted deployments.', 'url' => $r['selfhost_stripe'].'#selfhosted-users', 'category' => 'Selfhost', 'keywords' => 'selfhosted stripe configuration'],
            ['page' => 'Stripe Integration', 'section' => 'For SaaS Operators', 'description' => 'Stripe Connect setup for SaaS platforms.', 'url' => $r['selfhost_stripe'].'#saas-operators', 'category' => 'Selfhost', 'keywords' => 'saas stripe connect'],
            ['page' => 'Stripe Integration', 'section' => 'Plan pricing', 'description' => 'Set what you advertise Pro and Enterprise at, from the admin panel or the STRIPE_PRICE_*_AMOUNT variables.', 'url' => $r['selfhost_stripe'].'#cashier', 'category' => 'Selfhost', 'keywords' => 'plan pricing custom pricing price amount pro enterprise monthly yearly STRIPE_PRICE_MONTHLY_AMOUNT selfhost change price'],
            ['page' => 'Stripe Integration', 'section' => 'Plan currency', 'description' => 'PLATFORM_CURRENCY decides the symbol beside your plan prices, and the currency a new event starts in when its schedule has no country; the Stripe price decides what is charged.', 'url' => $r['selfhost_stripe'].'#cashier', 'category' => 'Selfhost', 'keywords' => 'PLATFORM_CURRENCY plan price currency symbol dollar euro pound rand default event currency no country'],
            ['page' => 'Stripe Integration', 'section' => 'Invoice Ninja Integration', 'description' => 'Configure Invoice Ninja as a payment gateway.', 'url' => $r['selfhost_stripe'].'#invoice-ninja', 'category' => 'Selfhost', 'keywords' => 'invoice ninja payment gateway'],
            ['page' => 'Stripe Integration', 'section' => 'Testing', 'description' => 'Test your payment setup.', 'url' => $r['selfhost_stripe'].'#testing', 'category' => 'Selfhost', 'keywords' => 'test payment debug'],
            ['page' => 'Stripe Integration', 'section' => 'Troubleshooting', 'description' => 'Fix common payment issues.', 'url' => $r['selfhost_stripe'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'troubleshoot fix problem'],
            ['page' => 'Stripe Integration', 'section' => 'Security', 'description' => 'Payment security considerations.', 'url' => $r['selfhost_stripe'].'#security', 'category' => 'Selfhost', 'keywords' => 'security keys secrets'],
            ['page' => 'Stripe Integration', 'section' => 'PayPal', 'description' => 'PayPal on a selfhosted install: one account for everyone via .env, or one per user.', 'url' => $r['selfhost_stripe'].'#paypal', 'category' => 'Selfhost', 'keywords' => 'paypal selfhost client id secret webhook localhost capture no public host needed'],
            ['page' => 'Stripe Integration', 'section' => 'PayPal for the whole install', 'description' => 'Set PAYPAL_CLIENT_ID and PAYPAL_CLIENT_SECRET so every schedule can sell without connecting an account.', 'url' => $r['selfhost_stripe'].'#paypal', 'category' => 'Selfhost', 'keywords' => 'PAYPAL_CLIENT_ID PAYPAL_CLIENT_SECRET PAYPAL_SANDBOX PAYPAL_WEBHOOK_ID env platform wide install wide paypal every schedule default account stripe not available'],
            ['page' => 'Stripe Integration', 'section' => 'Payfast', 'description' => 'Payfast on a selfhosted install: one account for everyone via .env, or one per user.', 'url' => $r['selfhost_stripe'].'#payfast', 'category' => 'Selfhost', 'keywords' => 'payfast selfhost south africa zar itn notification publicly reachable localhost'],
            ['page' => 'Stripe Integration', 'section' => 'Payfast for the whole install', 'description' => 'Set PAYFAST_MERCHANT_ID, PAYFAST_MERCHANT_KEY and PAYFAST_PASSPHRASE so every schedule can sell without connecting an account.', 'url' => $r['selfhost_stripe'].'#payfast', 'category' => 'Selfhost', 'keywords' => 'PAYFAST_MERCHANT_ID PAYFAST_MERCHANT_KEY PAYFAST_PASSPHRASE PAYFAST_SANDBOX PAYFAST_PAYMENT_TYPES env platform wide install wide payfast every schedule default account south africa stripe not available'],
            ['page' => 'Stripe Integration', 'section' => 'Razorpay', 'description' => 'Razorpay on a selfhosted install: one account for everyone via .env, or one per user.', 'url' => $r['selfhost_stripe'].'#razorpay', 'category' => 'Selfhost', 'keywords' => 'razorpay selfhost india inr indian rupees upi localhost no public host needed payment link'],
            ['page' => 'Stripe Integration', 'section' => 'Razorpay for the whole install', 'description' => 'Set RAZORPAY_KEY_ID and RAZORPAY_KEY_SECRET so every schedule can sell in Indian rupees without connecting an account.', 'url' => $r['selfhost_stripe'].'#razorpay', 'category' => 'Selfhost', 'keywords' => 'RAZORPAY_KEY_ID RAZORPAY_KEY_SECRET RAZORPAY_WEBHOOK_SECRET env platform wide install wide razorpay every schedule default account india'],
            ['page' => 'Stripe Integration', 'section' => 'Razorpay webhook', 'description' => 'Add the Razorpay webhook for an install-wide account, or late payments stay unpaid and unfinished checkouts keep their seats.', 'url' => $r['selfhost_stripe'].'#razorpay-webhook', 'category' => 'Selfhost', 'keywords' => 'razorpay webhook secret payment_link.paid payment_link.expired install-wide'],
            ['page' => 'Stripe Integration', 'section' => 'Default payment method', 'description' => 'DEFAULT_PAYMENT_METHOD sets what new events start on instead of Cash.', 'url' => $r['selfhost_stripe'].'#default-payment-method', 'category' => 'Selfhost', 'keywords' => 'DEFAULT_PAYMENT_METHOD default payment method new event cash payfast paypal razorpay stripe env'],
            ['page' => 'Stripe Integration', 'section' => 'Payfast ITN and proxies', 'description' => 'Why the unrecognised source address warning is harmless behind Cloudflare or Docker.', 'url' => $r['selfhost_stripe'].'#payfast-itn-log', 'category' => 'Selfhost', 'keywords' => 'payfast itn unrecognised source address trusted proxies cloudflare docker reverse proxy warning'],
            ['page' => 'Stripe Integration', 'section' => 'Refunds', 'description' => 'Refund a Stripe, PayPal or Razorpay sale from the Sales page, in full or in part; other methods only record it, and dashboard refunds are not reported back.', 'url' => $r['selfhost_stripe'].'#refunds', 'category' => 'Selfhost', 'keywords' => 'refund refunds partial refund full refund mark as refunded money back stripe dashboard paypal dashboard razorpay dashboard sales page installment plan'],
            ['page' => 'Stripe Integration', 'section' => 'Stripe Connect', 'description' => 'Let each customer connect their own Stripe account, and what the Stripe row in Settings shows.', 'url' => $r['selfhost_stripe'].'#stripe-connect', 'category' => 'Selfhost', 'keywords' => 'stripe connect onboarding connected setup not finished'],
            ['page' => 'Stripe Integration', 'section' => 'PayPal webhook', 'description' => 'Add the listener for an install-wide PayPal account yourself, or late payments stay unpaid.', 'url' => $r['selfhost_stripe'].'#paypal-webhook', 'category' => 'Selfhost', 'keywords' => 'paypal webhook listener install-wide'],
            ['page' => 'Stripe Integration', 'section' => 'Payfast currency', 'description' => 'Payfast settles in rand only, and what that means for an event priced in another currency.', 'url' => $r['selfhost_stripe'].'#payfast-currency', 'category' => 'Selfhost', 'keywords' => 'payfast zar rand currency'],

            // Google Calendar (Selfhost)
            ['page' => 'Google Wallet', 'section' => 'Prerequisites', 'description' => 'What you need before enabling Google Wallet passes.', 'url' => $r['selfhost_google_wallet'].'#prerequisites', 'category' => 'Selfhost', 'keywords' => 'google wallet issuer account prerequisites pass'],
            ['page' => 'Google Wallet', 'section' => 'Setup Instructions', 'description' => 'Issuer account, service account and env keys for Google Wallet passes.', 'url' => $r['selfhost_google_wallet'].'#setup', 'category' => 'Selfhost', 'keywords' => 'google wallet setup issuer service account GOOGLE_WALLET_ISSUER_ID GOOGLE_WALLET_SERVICE_ACCOUNT'],
            ['page' => 'Google Wallet', 'section' => 'Verifying it works', 'description' => 'Confirm the Add to Google Wallet button and demo mode.', 'url' => $r['selfhost_google_wallet'].'#verify', 'category' => 'Selfhost', 'keywords' => 'google wallet verify demo mode test account'],
            ['page' => 'Google Wallet', 'section' => 'What is sent to Google', 'description' => 'The attendee data a saved wallet pass carries.', 'url' => $r['selfhost_google_wallet'].'#privacy', 'category' => 'Selfhost', 'keywords' => 'google wallet privacy data sent attendee secret'],
            ['page' => 'Google Wallet', 'section' => 'How it works', 'description' => 'Pass classes, snapshots and when a pass expires.', 'url' => $r['selfhost_google_wallet'].'#behaviour', 'category' => 'Selfhost', 'keywords' => 'google wallet pass class snapshot expiry archive'],
            ['page' => 'Google Wallet', 'section' => 'Troubleshooting', 'description' => 'Why the Add to Google Wallet button is missing or failing.', 'url' => $r['selfhost_google_wallet'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'google wallet troubleshooting button missing error log'],
            ['page' => 'Apple Wallet', 'section' => 'Prerequisites', 'description' => 'What you need before enabling Apple Wallet passes.', 'url' => $r['selfhost_apple_wallet'].'#prerequisites', 'category' => 'Selfhost', 'keywords' => 'apple wallet pkpass prerequisites developer program'],
            ['page' => 'Apple Wallet', 'section' => 'Setup Instructions', 'description' => 'Pass Type ID, certificate and env keys for Apple Wallet passes.', 'url' => $r['selfhost_apple_wallet'].'#setup', 'category' => 'Selfhost', 'keywords' => 'apple wallet pass type id certificate p12 pem team id env'],
            ['page' => 'Apple Wallet', 'section' => 'What is sent to Apple', 'description' => 'Nothing: the pass is a signed file the buyer\'s device opens.', 'url' => $r['selfhost_apple_wallet'].'#privacy', 'category' => 'Selfhost', 'keywords' => 'apple wallet privacy data'],
            ['page' => 'Apple Wallet', 'section' => 'Troubleshooting', 'description' => 'Why the Add to Apple Wallet button is missing, or the pass will not add.', 'url' => $r['selfhost_apple_wallet'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'apple wallet button missing pass cannot be added badge'],
            ['page' => 'Google Wallet', 'section' => 'Overview', 'description' => 'Where the Add to Google Wallet badge appears, and what switches it on.', 'url' => $r['selfhost_google_wallet'].'#overview', 'category' => 'Selfhost', 'keywords' => 'overview badge add to google wallet'],
            ['page' => 'Google Calendar', 'section' => 'Prerequisites', 'description' => 'Google Cloud project requirements for calendar sync.', 'url' => $r['selfhost_google_calendar'].'#prerequisites', 'category' => 'Selfhost', 'keywords' => 'google cloud project prerequisites'],
            ['page' => 'Google Calendar', 'section' => 'Setup Instructions', 'description' => 'Step-by-step OAuth2 setup for Google Calendar.', 'url' => $r['selfhost_google_calendar'].'#setup', 'category' => 'Selfhost', 'keywords' => 'setup oauth2 credentials'],
            ['page' => 'Google Calendar', 'section' => 'Features', 'description' => 'Google Calendar sync capabilities.', 'url' => $r['selfhost_google_calendar'].'#features', 'category' => 'Selfhost', 'keywords' => 'features sync bidirectional'],
            ['page' => 'Google Calendar', 'section' => 'Usage', 'description' => 'How to use the Google Calendar integration.', 'url' => $r['selfhost_google_calendar'].'#usage', 'category' => 'Selfhost', 'keywords' => 'usage connect calendar'],
            ['page' => 'Google Calendar', 'section' => 'API Endpoints', 'description' => 'Google Calendar API endpoints reference.', 'url' => $r['selfhost_google_calendar'].'#api-endpoints', 'category' => 'Selfhost', 'keywords' => 'api endpoints routes'],
            ['page' => 'Google Calendar', 'section' => 'Troubleshooting', 'description' => 'Debug Google Calendar sync issues.', 'url' => $r['selfhost_google_calendar'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'troubleshoot fix debug sync'],
            ['page' => 'Google Calendar', 'section' => 'Security', 'description' => 'Token storage and security considerations.', 'url' => $r['selfhost_google_calendar'].'#security', 'category' => 'Selfhost', 'keywords' => 'security tokens oauth'],
            ['page' => 'Google Calendar', 'section' => 'Overview', 'description' => 'What the Google OAuth client is used for, and where sync lives in the app.', 'url' => $r['selfhost_google_calendar'].'#overview', 'category' => 'Selfhost', 'keywords' => 'overview oauth client sign in sync import'],
            ['page' => 'Google Calendar', 'section' => 'Read-Only Connections', 'description' => 'A connection made from the import page can read but not write; press Allow at Google to change it.', 'url' => $r['selfhost_google_calendar'].'#read-only', 'category' => 'Selfhost', 'keywords' => 'read only readonly scope allow at google'],
            ['page' => 'Google Calendar', 'section' => 'One-Time Import', 'description' => 'The read-only Google Calendar source on the import page.', 'url' => $r['selfhost_google_calendar'].'#one-time-import', 'category' => 'Selfhost', 'keywords' => 'import google calendar one time'],
            ['page' => 'Google Calendar', 'section' => 'Deletions in Google', 'description' => 'Keep, mark cancelled or delete when an event is deleted in the connected calendar.', 'url' => $r['selfhost_google_calendar'].'#delete-sync', 'category' => 'Selfhost', 'keywords' => 'delete deletion cancelled keep'],
            ['page' => 'Google Calendar', 'section' => 'Member Calendars', 'description' => 'Sync to My Calendar for team members.', 'url' => $r['selfhost_google_calendar'].'#member-sync', 'category' => 'Selfhost', 'keywords' => 'team member my calendar sync'],
            ['page' => 'Google Calendar', 'section' => 'Calendar Sync on an Event', 'description' => 'The Calendar sync block at the end of an event\'s Listing tab: Synced, Not synced, Sync Now and Remove.', 'url' => $r['selfhost_google_calendar'].'#calendar-sync-tab', 'category' => 'Selfhost', 'keywords' => 'event calendar sync tab sync now remove'],

            // Outlook / Microsoft Calendar (Selfhost)
            ['page' => 'Outlook Calendar', 'section' => 'Prerequisites', 'description' => 'Azure app registration requirements for Outlook calendar sync.', 'url' => $r['selfhost_microsoft_calendar'].'#prerequisites', 'category' => 'Selfhost', 'keywords' => 'microsoft azure app registration prerequisites outlook 365'],
            ['page' => 'Outlook Calendar', 'section' => 'Setup Instructions', 'description' => 'Step-by-step Microsoft Graph OAuth setup for Outlook Calendar.', 'url' => $r['selfhost_microsoft_calendar'].'#setup', 'category' => 'Selfhost', 'keywords' => 'setup oauth graph credentials microsoft outlook'],
            ['page' => 'Outlook Calendar', 'section' => 'Features', 'description' => 'Outlook Calendar sync capabilities including Teams meetings.', 'url' => $r['selfhost_microsoft_calendar'].'#features', 'category' => 'Selfhost', 'keywords' => 'features sync bidirectional teams meetings outlook'],
            ['page' => 'Outlook Calendar', 'section' => 'Usage', 'description' => 'How to use the Outlook Calendar integration.', 'url' => $r['selfhost_microsoft_calendar'].'#usage', 'category' => 'Selfhost', 'keywords' => 'usage connect calendar outlook microsoft'],
            ['page' => 'Outlook Calendar', 'section' => 'API Endpoints', 'description' => 'Outlook Calendar API endpoints reference.', 'url' => $r['selfhost_microsoft_calendar'].'#api-endpoints', 'category' => 'Selfhost', 'keywords' => 'api endpoints routes microsoft outlook webhook'],
            ['page' => 'Outlook Calendar', 'section' => 'Troubleshooting', 'description' => 'Debug Outlook Calendar sync issues.', 'url' => $r['selfhost_microsoft_calendar'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'troubleshoot fix debug sync outlook microsoft'],
            ['page' => 'Outlook Calendar', 'section' => 'Security', 'description' => 'Token storage and security considerations for Outlook sync.', 'url' => $r['selfhost_microsoft_calendar'].'#security', 'category' => 'Selfhost', 'keywords' => 'security tokens oauth microsoft outlook'],
            ['page' => 'Outlook Calendar', 'section' => 'Overview', 'description' => 'What is set up, and where Outlook sync lives in the app.', 'url' => $r['selfhost_microsoft_calendar'].'#overview', 'category' => 'Selfhost', 'keywords' => 'overview microsoft outlook sync'],
            ['page' => 'Outlook Calendar', 'section' => 'Teams Meeting Links', 'description' => 'Create Teams meetings for online events.', 'url' => $r['selfhost_microsoft_calendar'].'#teams', 'category' => 'Selfhost', 'keywords' => 'teams meeting link online'],
            ['page' => 'Outlook Calendar', 'section' => 'Deletions in Outlook', 'description' => 'What a deletion in Outlook does here.', 'url' => $r['selfhost_microsoft_calendar'].'#delete-sync', 'category' => 'Selfhost', 'keywords' => 'delete deletion cancelled keep'],
            ['page' => 'Outlook Calendar', 'section' => 'Calendar Sync on an Event', 'description' => 'The Calendar sync block at the end of an event\'s Listing tab: Sync Now and Remove.', 'url' => $r['selfhost_microsoft_calendar'].'#calendar-sync-tab', 'category' => 'Selfhost', 'keywords' => 'event calendar sync tab sync now remove'],

            // Email (Selfhost)
            ['page' => 'Email Setup', 'section' => 'Overview', 'description' => 'Configure email for your selfhosted instance.', 'url' => $r['selfhost_email'].'#overview', 'category' => 'Selfhost', 'keywords' => 'email mail setup'],
            ['page' => 'Email Setup', 'section' => 'What Is Sent Automatically', 'description' => 'Ticket reminders, the new-event digest, interest-list emails, change notices and sign-up confirmations, and what each needs on a selfhosted install.', 'url' => $r['selfhost_email'].'#what-is-sent', 'category' => 'Selfhost', 'keywords' => 'digest announcements interest list tell me when tickets go on sale reminder cancellation change notice buyers sign-up confirmation subscriber account ALLOW_REGISTRATION claim invitation AUDIENCE_ANNOUNCEMENT_MIN_HOURS EVENT_INTEREST_REMINDER_HOURS'],
            ['page' => 'Email Setup', 'section' => 'SMTP Setup', 'description' => 'Configure SMTP for sending emails.', 'url' => $r['selfhost_email'].'#smtp', 'category' => 'Selfhost', 'keywords' => 'smtp mail server'],
            ['page' => 'Email Setup', 'section' => 'Other Mail Drivers', 'description' => 'SES, sendmail, Postmark, Resend, failover and round robin. Mailgun goes through SMTP.', 'url' => $r['selfhost_email'].'#drivers', 'category' => 'Selfhost', 'keywords' => 'mailgun ses postmark driver'],
            ['page' => 'Email Setup', 'section' => 'Sender Configuration', 'description' => 'Configure the email sender address and name.', 'url' => $r['selfhost_email'].'#sender', 'category' => 'Selfhost', 'keywords' => 'sender from address name'],
            ['page' => 'Email Setup', 'section' => 'Testing', 'description' => 'Test your email configuration.', 'url' => $r['selfhost_email'].'#testing', 'category' => 'Selfhost', 'keywords' => 'test email verify'],
            ['page' => 'Email Setup', 'section' => 'Troubleshooting', 'description' => 'Fix email delivery issues.', 'url' => $r['selfhost_email'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'troubleshoot fix delivery'],
            ['page' => 'Email Setup', 'section' => 'No Mail Transport', 'description' => 'What is skipped and what is only written to the log while MAIL_MAILER is log or array.', 'url' => $r['selfhost_email'].'#no-transport', 'category' => 'Selfhost', 'keywords' => 'mail_mailer log array skipped not sent'],
            ['page' => 'Email Setup', 'section' => 'Differences from the Hosted Service', 'description' => 'No per-schedule sender, no newsletter allowance, and no platform nudges or digests on a selfhosted install.', 'url' => $r['selfhost_email'].'#hosted-differences', 'category' => 'Selfhost', 'keywords' => 'hosted selfhost difference onboarding digest nudges'],
            ['page' => 'Email Setup', 'section' => 'Packages and updates', 'description' => 'A package added with composer require is removed by the next update; use the provider\'s SMTP.', 'url' => $r['selfhost_email'].'#composer-packages', 'category' => 'Selfhost', 'keywords' => 'postmark resend composer vendor update package removed smtp'],

            // AI (Selfhost)
            ['page' => 'AI Setup', 'section' => 'Overview', 'description' => 'Enable AI features with Google Gemini and OpenAI.', 'url' => $r['selfhost_ai'].'#overview', 'category' => 'Selfhost', 'keywords' => 'ai gemini openai setup'],
            ['page' => 'AI Setup', 'section' => 'AI Features', 'description' => 'Every AI feature a key turns on: import, a daily auto import from event URLs, agenda scanning, translation and image generation.', 'url' => $r['selfhost_ai'].'#features', 'category' => 'Selfhost', 'keywords' => 'features import scan translate images auto import daily urls cities filter curator unclaimed'],
            ['page' => 'AI Setup', 'section' => 'Get a Gemini API Key', 'description' => 'Obtain a Google Gemini API key for text features.', 'url' => $r['selfhost_ai'].'#gemini-api-key', 'category' => 'Selfhost', 'keywords' => 'api key gemini google'],
            ['page' => 'AI Setup', 'section' => 'Get an OpenAI API Key', 'description' => 'Obtain an OpenAI API key for image generation.', 'url' => $r['selfhost_ai'].'#openai-api-key', 'category' => 'Selfhost', 'keywords' => 'api key openai dall-e image'],
            ['page' => 'AI Setup', 'section' => 'Configuration', 'description' => 'Set the GEMINI_API_KEY and OPENAI_API_KEY environment variables.', 'url' => $r['selfhost_ai'].'#configuration', 'category' => 'Selfhost', 'keywords' => 'configuration env variable'],
            ['page' => 'AI Setup', 'section' => 'Troubleshooting', 'description' => 'Fix AI API issues.', 'url' => $r['selfhost_ai'].'#troubleshooting', 'category' => 'Selfhost', 'keywords' => 'troubleshoot fix api error'],
            ['page' => 'AI Setup', 'section' => 'With No Key', 'description' => 'Which screens change, and what guests see, on an install with no AI key.', 'url' => $r['selfhost_ai'].'#no-key', 'category' => 'Selfhost', 'keywords' => 'no api key setup required import guest'],

            // Web accessibility (selfhost operators)
            ['page' => 'Web Accessibility', 'section' => 'Overview', 'description' => 'Legal context for selfhost operators and configuration keys for accessibility.', 'url' => $r['selfhost_accessibility'].'#overview', 'category' => 'Selfhost', 'keywords' => 'accessibility wcag declaration israel eu legal selfhost'],
            ['page' => 'Web Accessibility', 'section' => 'Your declaration', 'description' => 'Publish your own accessibility statement on your domain when you serve regulated markets.', 'url' => $r['selfhost_accessibility'].'#your-declaration', 'category' => 'Selfhost', 'keywords' => 'declaration statement coordinator'],
            ['page' => 'Web Accessibility', 'section' => 'Configuration', 'description' => 'Environment variables for the contact email, SLA days, WCAG label, review date and measured pages.', 'url' => $r['selfhost_accessibility'].'#configuration', 'category' => 'Selfhost', 'keywords' => 'env accessibility contact email ACCESSIBILITY_LAST_REVIEWED ACCESSIBILITY_PUBLIC_PAGES_MEASURED ACCESSIBILITY_PUBLIC_MEASUREMENT_DATE measurement'],

            ['page' => 'Installation', 'section' => 'Custom translations', 'description' => 'Rename Event schedule to Artist schedule, Lineup to Artists, or any other UI term. Overrides live in storage/app/lang/ and survive upgrades.', 'url' => $r['selfhost_installation'].'#translations', 'category' => 'Selfhost', 'keywords' => 'translation language rename customize override messages event schedule lineup talent artist curator event planner locale'],
            ['page' => 'SaaS Setup', 'section' => 'Scheduler and queue', 'description' => 'Drive timed tasks with a cron entry, a schedule:work process, or the /translate_data HTTP endpoint. Includes the stalled-scheduler alert.', 'url' => $r['saas_setup'].'#scheduler', 'category' => 'SaaS', 'keywords' => 'cron scheduler schedule:work schedule:run queue worker queue:work translate_data APP_CRON_SECRET heartbeat stalled timed tasks background jobs'],
            ['page' => 'SaaS Setup', 'section' => 'Backup storage', 'description' => 'Point schedule exports at object storage when the app runs on more than one server. Must be a private bucket, never the images bucket.', 'url' => $r['saas_setup'].'#backup-storage', 'category' => 'SaaS', 'keywords' => 'backup export storage bucket spaces s3 private BACKUP_SPACES_BUCKET download archive'],
            ['page' => 'Facebook Login', 'section' => 'Overview', 'description' => 'Add Continue with Facebook sign-in and a Facebook Settings section for your customers. Off by default.', 'url' => $r['saas_facebook_login'].'#overview', 'category' => 'SaaS', 'keywords' => 'facebook login sign in sign up oauth meta social login continue with facebook events import export sync'],
            ['page' => 'Facebook Login', 'section' => 'Reusing the Boost app', 'description' => 'When the Boost Meta app can also be used for login, and why a separate Consumer app is recommended.', 'url' => $r['saas_facebook_login'].'#reuse-boost-app', 'category' => 'SaaS', 'keywords' => 'facebook boost meta app reuse business app consumer facebook login for business META_APP_ID META_APP_SECRET'],
            ['page' => 'Facebook Login', 'section' => 'Create the app', 'description' => 'Create a Consumer Meta app with the Facebook Login use case.', 'url' => $r['saas_facebook_login'].'#create-app', 'category' => 'SaaS', 'keywords' => 'facebook meta app developers create app consumer business'],
            ['page' => 'Facebook Login', 'section' => 'Basic settings', 'description' => 'App domains, privacy policy, terms, data deletion URL, icon and category.', 'url' => $r['saas_facebook_login'].'#basic-settings', 'category' => 'SaaS', 'keywords' => 'facebook meta app domains privacy policy terms data deletion app secret app id'],
            ['page' => 'Facebook Login', 'section' => 'Facebook Login settings', 'description' => 'Register the three OAuth redirect URIs on the app subdomain.', 'url' => $r['saas_facebook_login'].'#login-settings', 'category' => 'SaaS', 'keywords' => 'facebook redirect uri callback oauth valid oauth redirect uris strict mode https'],
            ['page' => 'Facebook Login', 'section' => 'Permissions', 'description' => 'Add the email and public_profile permissions. No App Review needed.', 'url' => $r['saas_facebook_login'].'#permissions', 'category' => 'SaaS', 'keywords' => 'facebook permissions email public_profile advanced access app review'],
            ['page' => 'Facebook Login', 'section' => 'Configure Event Schedule', 'description' => 'Set FACEBOOK_CLIENT_ID and FACEBOOK_CLIENT_SECRET in .env.', 'url' => $r['saas_facebook_login'].'#configure', 'category' => 'SaaS', 'keywords' => 'facebook env FACEBOOK_CLIENT_ID FACEBOOK_CLIENT_SECRET FACEBOOK_REDIRECT_URI config'],
            ['page' => 'Facebook Login', 'section' => 'Test, then go Live', 'description' => 'Test with app roles and test users, then switch the app to Live.', 'url' => $r['saas_facebook_login'].'#go-live', 'category' => 'SaaS', 'keywords' => 'facebook test users app roles development live mode app not active'],
            ['page' => 'Facebook Login', 'section' => 'How accounts are matched', 'description' => 'How a Facebook sign-in links to an existing account or creates a new one.', 'url' => $r['saas_facebook_login'].'#account-matching', 'category' => 'SaaS', 'keywords' => 'facebook account linking matching existing email placeholder rotate app secret'],
            ['page' => 'Facebook Login', 'section' => 'Turning it off', 'description' => 'Unset either value to hide Facebook login. Stored links are kept.', 'url' => $r['saas_facebook_login'].'#disable', 'category' => 'SaaS', 'keywords' => 'facebook disable turn off remove login reset password'],
            ['page' => 'SaaS Setup', 'section' => 'Custom translations', 'description' => 'Override UI strings in storage/app/lang/ across every tenant. Survives upgrades.', 'url' => $r['saas_setup'].'#translations', 'category' => 'SaaS', 'keywords' => 'translation language rename customize override messages event schedule lineup talent artist curator event planner locale'],
            ['page' => 'Installation', 'section' => 'Custom dashboard links', 'description' => 'Add custom links to the admin sidebar via CUSTOM_LINK_* environment variables.', 'url' => $r['selfhost_installation'].'#custom-links', 'category' => 'Selfhost', 'keywords' => 'custom links sidebar dashboard navigation menu env environment'],
            ['page' => 'Installation', 'section' => 'Updating', 'description' => 'Update from the App Update page in Settings or the admin panel, or with php artisan app:update.', 'url' => $r['selfhost_installation'].'#updating', 'category' => 'Selfhost', 'keywords' => 'update upgrade app:update new version php version newer php migrate error page unfinished'],
            ['page' => 'Installation', 'section' => 'Cron URL', 'description' => 'Drive the scheduler over HTTP with APP_CRON_SECRET when the host has no crontab.', 'url' => $r['selfhost_installation'].'#cron-url', 'category' => 'Selfhost', 'keywords' => 'cron url translate_data app_cron_secret no crontab'],
            ['page' => 'Installation', 'section' => 'Google Maps and YouTube keys', 'description' => 'BACKEND_GOOGLE_KEY and MAPS_API_KEY: venue coordinates, map images, the Google Map on event pages, YouTube search.', 'url' => $r['selfhost_installation'].'#google-keys', 'category' => 'Selfhost', 'keywords' => 'google maps geocoding youtube BACKEND_GOOGLE_KEY MAPS_API_KEY api key'],
            ['page' => 'Installation', 'section' => 'PHP settings that ship with the app', 'description' => 'Upload size, request time and PHP2Shell stopgaps set by public/.user.ini.', 'url' => $r['selfhost_installation'].'#php-settings', 'category' => 'Selfhost', 'keywords' => 'upload_max_filesize max_execution_time user.ini php2shell php settings'],
            ['page' => 'Installation', 'section' => 'Page Expired on sign up', 'description' => 'Sign Up returns 419 on plain HTTP because SESSION_SECURE_COOKIE is true.', 'url' => $r['selfhost_installation'].'#troubleshooting-page-expired', 'category' => 'Selfhost', 'keywords' => '419 page expired http session secure cookie SESSION_SECURE_COOKIE'],
            ['page' => 'SaaS Setup', 'section' => 'Custom dashboard links', 'description' => 'Add platform-wide custom links to the admin sidebar via CUSTOM_LINK_* environment variables.', 'url' => $r['saas_setup'].'#custom-links', 'category' => 'SaaS', 'keywords' => 'custom links sidebar dashboard navigation menu env environment'],

            // Admin Panel (Selfhost)
            ['page' => 'Admin Panel', 'section' => 'Overview', 'description' => 'Admin panel organization and sections.', 'url' => $r['selfhost_admin'].'#overview', 'category' => 'Selfhost', 'keywords' => 'admin panel dashboard'],
            ['page' => 'Admin Panel', 'section' => 'Accessing /admin', 'description' => 'How to access the admin panel.', 'url' => $r['selfhost_admin'].'#accessing', 'category' => 'Selfhost', 'keywords' => 'access login admin url session timeout re-auth reauth password confirmation ADMIN_REAUTH_TIMEOUT ADMIN_REAUTH_MAX_LIFETIME SESSION_LIFETIME'],
            ['page' => 'Admin Panel', 'section' => 'Venue map', 'description' => 'Enable the map of venues with MAP_GEOCODER_URL and MAP_TILE_URL, and what each service is sent.', 'url' => $r['selfhost_admin'].'#venue-map', 'category' => 'Selfhost', 'keywords' => 'venue map openstreetmap nominatim tiles geocoder address search MAP_GEOCODER_URL MAP_TILE_URL attribution'],
            ['page' => 'Admin Panel', 'section' => 'Dashboard', 'description' => 'Who is on the site right now with recurring revenue beside it, then the newest schedules and events, sign-ups, active users, sources, upcoming events and federation.', 'url' => $r['selfhost_admin'].'#dashboard', 'category' => 'Selfhost', 'keywords' => 'dashboard metrics overview live realtime sign-ups signups organizers active users mrr arr trials revenue upcoming events online in person federation traffic sources'],
            ['page' => 'Admin Panel', 'section' => 'Needs Attention', 'description' => 'Everything waiting on an admin, collected into one list on the dashboard with matching nav badges.', 'url' => $r['selfhost_admin'].'#needs-attention', 'category' => 'Selfhost', 'keywords' => 'needs attention alerts badges scheduler stalled not running jobs not draining failed jobs queue unrecognized subscriptions refunds awaiting confirmation unconfirmed pending domains stuck boosts promotions review federation flagged support unread update available'],
            ['page' => 'Admin Panel', 'section' => 'Accommodation Affiliate', 'description' => 'Enable the nearby-lodging map with STAY22_ENABLED and set the fallback affiliate ID.', 'url' => $r['selfhost_admin'].'#settings-accommodation', 'category' => 'Selfhost', 'keywords' => 'accommodation stay22 affiliate commission hotels lodging STAY22_ENABLED STAY22_AID config cache'],
            ['page' => 'Admin Panel', 'section' => 'Live view', 'description' => 'The live part of the dashboard: visitors, pages, sources, countries and the last 24 hours of sign-ups and orders. Visitors are identified only after they accept cookies.', 'url' => $r['selfhost_admin'].'#realtime', 'category' => 'Selfhost', 'keywords' => 'realtime live visitors online now active users traffic who is on the site consent sign-ups signups new users registrations activity orders'],
            ['page' => 'Admin Panel', 'section' => 'What schedule owners see', 'description' => 'The second Realtime switch: gives everyone who manages a schedule live traffic to their own pages, with visitors as rows with no name, and their own last 24 hours of sales, registrations, followers and requests. Says whose consent counts.', 'url' => $r['selfhost_admin'].'#realtime-owner-view', 'category' => 'Selfhost', 'keywords' => 'realtime schedule owners organizers own view second switch live traffic unnamed rows consent cookie banner listed activity sales registrations followers requests door arrivals'],
            ['page' => 'Admin Panel', 'section' => 'Users', 'description' => 'Who signed up, how far they got and where they came from.', 'url' => $r['selfhost_admin'].'#insights-users', 'category' => 'Selfhost', 'keywords' => 'users management accounts'],
            ['page' => 'Admin Panel', 'section' => 'Revenue', 'description' => 'Ticket revenue across every schedule, MRR by plan, sales with an amount mismatch, and refunds awaiting confirmation.', 'url' => $r['selfhost_admin'].'#insights-revenue', 'category' => 'Selfhost', 'keywords' => 'revenue income money analytics mrr arr recurring subscriptions trial at risk outside stripe amount mismatch approve refund refunds awaiting confirmation unconfirmed stripe paypal refund rate partial'],
            ['page' => 'Admin Panel', 'section' => 'Analytics', 'description' => 'Traffic and usage analytics.', 'url' => $r['selfhost_admin'].'#insights-analytics', 'category' => 'Selfhost', 'keywords' => 'analytics traffic views'],
            ['page' => 'Admin Panel', 'section' => 'Usage', 'description' => 'Calls to email, AI, calendar and payment providers against daily limits, and the translation backlog.', 'url' => $r['selfhost_admin'].'#insights-usage', 'category' => 'Selfhost', 'keywords' => 'usage features tracking'],
            ['page' => 'Admin Panel', 'section' => 'Boost Management', 'description' => 'Manage Boost ad campaigns.', 'url' => $r['selfhost_admin'].'#manage-boost', 'category' => 'Selfhost', 'keywords' => 'boost campaigns manage ads'],
            ['page' => 'Admin Panel', 'section' => 'Schedules', 'description' => 'Manage any schedule on any install: edit its details, verify it, release a squatted subdomain, mark it deleted and restore it. Plans are assigned on hosted installs only.', 'url' => $r['selfhost_admin'].'#manage-plans', 'category' => 'Selfhost', 'keywords' => 'plans tiers subscription manage schedules delete deleted restore rename subdomain release free up squatted taken unclaimed ownerless junk takedown undo this is not me claimed owner filter curator approved list'],
            ['page' => 'Admin Panel', 'section' => 'Blocked', 'description' => 'Block an account that abuses the service: it is signed out, its schedules go offline, and its email address, domain, network address or country can be refused at sign-up, for as long as you choose.', 'url' => $r['selfhost_admin'].'#manage-blocked', 'category' => 'Selfhost', 'keywords' => 'block blocked ban banned spam spammer spammers abuse suspend account unblock blocklist blacklist refuse sign-up signup email domain ip address network range country geoblock temporary expires'],
            ['page' => 'Admin Panel', 'section' => 'Private Calendars', 'description' => 'Schedules that look as though a calendar import is publishing a private calendar: hide what is public, pause the sync, tell the owner, mark reviewed.', 'url' => $r['selfhost_admin'].'#manage-private-calendars', 'category' => 'Selfhost', 'keywords' => 'private calendar passcode zoom teams dial-in email thread exposed leak hide pause owner review'],
            ['page' => 'Admin Panel', 'section' => 'Accounts that may be spam', 'description' => 'Accounts with a watched word such as paypal or bitcoin, or a sign such as a phone number in a name, in a schedule they own or an event they made are listed for review: block them or mark them not spam.', 'url' => $r['selfhost_admin'].'#blocked-spam', 'category' => 'Selfhost', 'keywords' => 'spam suspect suspicious may be spam watch words watched words paypal bitcoin crypto flag flagged not spam review'],
            ['page' => 'Admin Panel', 'section' => 'Feeds', 'description' => 'Every feed on the install: which schedule reads what, whether it is being read, and Read now or Resume for one that is not.', 'url' => $r['selfhost_admin'].'#manage-feeds', 'category' => 'Selfhost', 'keywords' => 'feeds admin failing paused read now resume ics rss import'],
            ['page' => 'Admin Panel', 'section' => 'Domains Management', 'description' => 'Manage custom domains (SaaS only).', 'url' => $r['selfhost_admin'].'#manage-domains', 'category' => 'Selfhost', 'keywords' => 'domains custom manage'],
            ['page' => 'Admin Panel', 'section' => 'Newsletters Management', 'description' => 'Manage newsletters from the admin panel.', 'url' => $r['selfhost_admin'].'#manage-newsletters', 'category' => 'Selfhost', 'keywords' => 'newsletters manage admin'],
            ['page' => 'Admin Panel', 'section' => 'Audit Log', 'description' => 'View platform activity audit log.', 'url' => $r['selfhost_admin'].'#system-audit-log', 'category' => 'Selfhost', 'keywords' => 'audit log activity tracking'],
            ['page' => 'Admin Panel', 'section' => 'Queue', 'description' => 'Monitor the scheduler and the background job queue: heartbeat, rails, per-task health and failed jobs.', 'url' => $r['selfhost_admin'].'#system-queue', 'category' => 'Selfhost', 'keywords' => 'queue jobs background worker scheduler schedule tasks cron heartbeat stalled overdue rails'],
            ['page' => 'Admin Panel', 'section' => 'Logs', 'description' => 'View application error logs.', 'url' => $r['selfhost_admin'].'#system-logs', 'category' => 'Selfhost', 'keywords' => 'logs errors debug'],
            ['page' => 'Admin Panel', 'section' => 'Settings', 'description' => 'Add custom header and footer code (Google Tag Manager, analytics) injected into all public guest pages.', 'url' => $r['selfhost_admin'].'#system-settings', 'category' => 'Selfhost', 'keywords' => 'settings header footer code google tag manager gtm analytics tracking script head body'],
            ['page' => 'Admin Panel', 'section' => 'Home Schedule', 'description' => 'Show one schedule at your site\'s own address instead of the sign-in page.', 'url' => $r['selfhost_admin'].'#settings-home-schedule', 'category' => 'Selfhost', 'keywords' => 'home schedule homepage root domain address url path default schedule landing'],
            ['page' => 'Admin Panel', 'section' => 'Plan pricing', 'description' => 'Set what your platform advertises Pro and Enterprise at, without editing .env, and move every page at once.', 'url' => $r['selfhost_admin'].'#settings-plan-pricing', 'category' => 'Selfhost', 'keywords' => 'plan pricing custom pricing price amount pro enterprise monthly yearly advertise marketing prices upgrade prompts STRIPE_PRICE_MONTHLY_AMOUNT selfhost'],
            ['page' => 'Admin Panel', 'section' => 'Platform Currency', 'description' => 'Set the currency your platform shows its own prices in, and the fallback currency for a new event.', 'url' => $r['selfhost_admin'].'#settings-currency', 'category' => 'Selfhost', 'keywords' => 'platform currency symbol dollar euro pound rand yen PLATFORM_CURRENCY plan price marketing prices default currency white label'],
            ['page' => 'Admin Panel', 'section' => 'Event Schedule network', 'description' => 'Share your public events with eventschedule.com, pick which of your schedules to list, and see what has been sent.', 'url' => $r['selfhost_admin'].'#settings-network', 'category' => 'Selfhost', 'keywords' => 'federation network share events eventschedule.com listings contact email list these schedules connection status pending approved suspended preview sent needs an image visits last 30 days'],
            ['page' => 'Admin Panel', 'section' => 'Cookie consent banner', 'description' => 'When the cookie banner appears, what the UTM attribution cookies do, and why the built-in analytics need no consent.', 'url' => $r['selfhost_admin'].'#cookie-consent', 'category' => 'Selfhost', 'keywords' => 'cookie consent banner gdpr privacy COOKIE_CONSENT_BANNER utm_params utm_referrer_url utm_landing_page attribution tracking analytics anonymous aggregate hashed ip'],
            ['page' => 'Admin Panel', 'section' => 'App Update', 'description' => 'See the installed version next to the latest release, and apply an update in one click.', 'url' => $r['selfhost_admin'].'#system-app-update', 'category' => 'Selfhost', 'keywords' => 'update upgrade version release github selfhost one click migrations app:update update app missing notification badge'],
            ['page' => 'Admin Panel', 'section' => 'Translations', 'description' => 'Review and customize the app\'s text in any language, and share improvements with the community.', 'url' => $r['selfhost_admin'].'#system-translations', 'category' => 'Selfhost', 'keywords' => 'translations translate language customize text terminology rename wording localization locale strings'],
            ['page' => 'Admin Panel', 'section' => 'Sharing translations', 'description' => 'Share your translation improvements with the EventSchedule community for review.', 'url' => $r['selfhost_admin'].'#translations-sharing', 'category' => 'Selfhost', 'keywords' => 'share translations community contribute suggestions auto-share'],
            ['page' => 'Admin Panel', 'section' => 'Legal Pages', 'description' => 'Replace the built-in privacy policy and terms of service with your own, and add a cookie policy.', 'url' => $r['selfhost_admin'].'#system-legal-pages', 'category' => 'Selfhost', 'keywords' => 'legal privacy policy terms of service cookie policy gdpr paia popia ccpa compliance jurisdiction consent custom documents markdown'],
            ['page' => 'Admin Panel', 'section' => 'Growth', 'description' => 'Hosted only: activation, free plan pressure, MRR, nudges, churn and acquisition.', 'url' => $r['selfhost_admin'].'#insights-growth', 'category' => 'Selfhost', 'keywords' => 'growth activation mrr churn acquisition'],
            ['page' => 'Admin Panel', 'section' => 'Referrals', 'description' => 'Hosted only: every referral and its status.', 'url' => $r['selfhost_admin'].'#manage-referrals', 'category' => 'Selfhost', 'keywords' => 'referrals admin status credit'],
            ['page' => 'Admin Panel', 'section' => 'Blog', 'description' => 'eventschedule.com only: the blog\'s posts.', 'url' => $r['selfhost_admin'].'#manage-blog', 'category' => 'Selfhost', 'keywords' => 'blog posts admin'],
            ['page' => 'Admin Panel', 'section' => 'Realtime visitors setting', 'description' => 'Switch live page views on or off, and whether schedule owners see traffic to their own pages.', 'url' => $r['selfhost_admin'].'#settings-realtime', 'category' => 'Selfhost', 'keywords' => 'realtime setting live page views owners'],
            ['page' => 'Admin Panel', 'section' => 'Work Waiting', 'description' => 'Rows the scheduled tasks still have to get through, with the translation rate.', 'url' => $r['selfhost_admin'].'#queue-work-waiting', 'category' => 'Selfhost', 'keywords' => 'work waiting backlog translation queue'],
            ['page' => 'Admin Panel', 'section' => 'Subscriptions billing for deleted schedules', 'description' => 'Subscriptions Stripe is still charging for a schedule that was deleted, with Cancel in Stripe.', 'url' => $r['selfhost_admin'].'#revenue-orphaned-subscriptions', 'category' => 'Selfhost', 'keywords' => 'orphaned subscription deleted schedule cancel in stripe'],
            ['page' => 'Admin Panel', 'section' => 'Date range', 'description' => 'The period select on the admin pages and what it covers.', 'url' => $r['selfhost_admin'].'#date-range', 'category' => 'Selfhost', 'keywords' => 'date range period last 30 days'],
            ['page' => 'Admin Panel', 'section' => 'Federation', 'description' => 'eventschedule.com only: reviewing the installs that share events with the network.', 'url' => $r['selfhost_admin'].'#system-federation', 'category' => 'Selfhost', 'keywords' => 'federation moderation approve suspend'],
            ['page' => 'Admin Panel', 'section' => 'Support', 'description' => 'Hosted only: the support chat inbox.', 'url' => $r['selfhost_admin'].'#system-support', 'category' => 'Selfhost', 'keywords' => 'support chat conversations'],
            ['page' => 'Admin Panel', 'section' => 'Boost partners', 'description' => 'The Boost partners card: partners who run boosts on their own Page and ad account.', 'url' => $r['selfhost_admin'].'#boost-partners', 'category' => 'Selfhost', 'keywords' => 'boost partners partner meta page ad account fee statements'],

            // Boost Setup (Selfhost)
            ['page' => 'Boost Setup', 'section' => 'Overview', 'description' => 'Set up Meta/Facebook boost for selfhosted instances.', 'url' => $r['selfhost_boost'].'#overview', 'category' => 'Selfhost', 'keywords' => 'boost meta facebook setup'],
            ['page' => 'Boost Setup', 'section' => 'Create a Facebook App', 'description' => 'Create and configure a Facebook app.', 'url' => $r['selfhost_boost'].'#facebook-app', 'category' => 'Selfhost', 'keywords' => 'facebook app create meta'],
            ['page' => 'Boost Setup', 'section' => 'Meta Business & Ad Account', 'description' => 'Set up business and ad accounts.', 'url' => $r['selfhost_boost'].'#ad-account', 'category' => 'Selfhost', 'keywords' => 'business ad account meta'],
            ['page' => 'Boost Setup', 'section' => 'Facebook Page', 'description' => 'Configure a Facebook page for ads.', 'url' => $r['selfhost_boost'].'#facebook-page', 'category' => 'Selfhost', 'keywords' => 'facebook page configure'],
            ['page' => 'Boost Setup', 'section' => 'System User & Access Token', 'description' => 'Generate a system user access token.', 'url' => $r['selfhost_boost'].'#system-user', 'category' => 'Selfhost', 'keywords' => 'system user token access'],
            ['page' => 'Boost Setup', 'section' => 'Meta Pixel', 'description' => 'Set up Meta Pixel for conversion tracking.', 'url' => $r['selfhost_boost'].'#pixel', 'category' => 'Selfhost', 'keywords' => 'pixel tracking conversion meta cookie consent'],
            ['page' => 'Boost Setup', 'section' => 'Webhooks', 'description' => 'Configure webhooks for Boost integration.', 'url' => $r['selfhost_boost'].'#webhooks', 'category' => 'Selfhost', 'keywords' => 'webhooks callback notifications'],
            ['page' => 'Boost Setup', 'section' => 'App Review', 'description' => 'Submit your app for Meta review.', 'url' => $r['selfhost_boost'].'#app-review', 'category' => 'Selfhost', 'keywords' => 'review approval meta facebook'],
            ['page' => 'Boost Setup', 'section' => 'Environment Variables', 'description' => 'Complete .env configuration for Boost.', 'url' => $r['selfhost_boost'].'#environment', 'category' => 'Selfhost', 'keywords' => 'env environment variables configuration'],
            ['page' => 'Boost Setup', 'section' => 'Scheduled Command', 'description' => 'Set up the Boost sync scheduler.', 'url' => $r['selfhost_boost'].'#scheduled-command', 'category' => 'Selfhost', 'keywords' => 'scheduler cron command sync'],
            ['page' => 'Boost Setup', 'section' => 'The Admin Boost Page', 'description' => 'What the admin panel\'s Boost page shows on a selfhosted install, and which cards are hosted only.', 'url' => $r['selfhost_boost'].'#admin-boost-page', 'category' => 'Selfhost', 'keywords' => 'admin boost page campaigns credit spending limit'],
            ['page' => 'Boost Setup', 'section' => 'Boost partners (hosted only)', 'description' => 'The extra variables and how a partner connects and is confirmed.', 'url' => $r['selfhost_boost'].'#boost-partners', 'category' => 'Selfhost', 'keywords' => 'boost partners BOOST_PARTNERS_ENABLED META_BUSINESS_ID META_SYSTEM_USER_ID META_LOGIN_CONFIG_ID hosted'],

            // ===== SAAS =====

            // SaaS Setup
            ['page' => 'SaaS Setup', 'section' => 'Overview', 'description' => 'Deploy Event Schedule as a multi-tenant SaaS.', 'url' => $r['saas_setup'].'#overview', 'category' => 'SaaS', 'keywords' => 'saas multi-tenant deploy'],
            ['page' => 'SaaS Setup', 'section' => 'Domains and Your Marketing Site', 'description' => 'The expected layout: the app on app.yourdomain.com and customer subdomains, your own marketing site (WordPress or any other) on the root domain. The Event Schedule marketing pages are not available on your platform.', 'url' => $r['saas_setup'].'#domain-layout', 'category' => 'SaaS', 'keywords' => 'marketing site landing page home page wordpress root domain www subdomain app subdomain domain layout APP_MARKETING_URL static site webflow'],
            ['page' => 'SaaS Setup', 'section' => 'Addresses the App Links To', 'description' => 'The paths your marketing site should answer or redirect: /pricing, /features, /docs for the Help button, legal pages and more.', 'url' => $r['saas_setup'].'#marketing-paths', 'category' => 'SaaS', 'keywords' => 'redirect help button learn more pricing features docs 404 not found wordpress redirection htaccess nginx'],
            ['page' => 'SaaS Setup', 'section' => 'Search Engines and Your Customers\' Schedules', 'description' => 'Pass the app\'s sitemap through your marketing site so search engines find every schedule.', 'url' => $r['saas_setup'].'#marketing-sitemap', 'category' => 'SaaS', 'keywords' => 'sitemap seo search engines proxy google search console'],
            ['page' => 'SaaS Setup', 'section' => 'Prerequisites', 'description' => 'Requirements for SaaS deployment.', 'url' => $r['saas_setup'].'#prerequisites', 'category' => 'SaaS', 'keywords' => 'requirements prerequisites'],
            ['page' => 'SaaS Setup', 'section' => 'Environment Variables', 'description' => 'SaaS-specific .env configuration, your own branding, and the one licence credit you cannot repoint.', 'url' => $r['saas_setup'].'#environment', 'category' => 'SaaS', 'keywords' => 'env environment configuration branding white label logo app name APP_MARKETING_URL attribution credit licence'],
            ['page' => 'SaaS Setup', 'section' => 'Push Notifications', 'description' => 'Enable optional OneSignal web push notifications platform-wide.', 'url' => $r['saas_setup'].'#push-notifications', 'category' => 'SaaS', 'keywords' => 'push notifications onesignal web push browser mobile alerts ONESIGNAL_APP_ID'],
            ['page' => 'SaaS Setup', 'section' => 'Google Wallet Passes', 'description' => 'Give every ticket buyer on your platform an Add to Google Wallet button with one issuer account.', 'url' => $r['saas_setup'].'#google-wallet', 'category' => 'SaaS', 'keywords' => 'google wallet pass passes ticket mobile wallet issuer GOOGLE_WALLET_ISSUER_ID GOOGLE_WALLET_SERVICE_ACCOUNT GOOGLE_WALLET_ID_PREFIX'],
            ['page' => 'SaaS Setup', 'section' => 'Running Behind a Reverse Proxy', 'description' => 'Set TRUSTED_PROXIES when running behind Nginx, Apache, or Cloudflare.', 'url' => $r['saas_setup'].'#reverse-proxy', 'category' => 'SaaS', 'keywords' => 'proxy reverse proxy nginx apache cloudflare hestiacp https forwarded proto redirect loop TRUSTED_PROXIES'],
            ['page' => 'SaaS Setup', 'section' => 'DNS Setup', 'description' => 'Configure subdomain DNS for SaaS.', 'url' => $r['saas_setup'].'#dns', 'category' => 'SaaS', 'keywords' => 'dns subdomain wildcard'],
            ['page' => 'SaaS Setup', 'section' => 'Web Server', 'description' => 'Web server configuration for SaaS mode.', 'url' => $r['saas_setup'].'#webserver', 'category' => 'SaaS', 'keywords' => 'webserver nginx apache'],
            ['page' => 'SaaS Setup', 'section' => 'Stripe Integration', 'description' => 'Configure Stripe for SaaS subscriptions.', 'url' => $r['saas_setup'].'#stripe', 'category' => 'SaaS', 'keywords' => 'stripe payment subscription'],
            ['page' => 'SaaS Setup', 'section' => 'Plan pricing', 'description' => 'Set the Pro and Enterprise amounts your platform shows; the Stripe Price decides the charge.', 'url' => $r['saas_setup'].'#stripe-variables', 'category' => 'SaaS', 'keywords' => 'plan pricing custom pricing price amount pro enterprise monthly yearly white label STRIPE_PRICE_MONTHLY_AMOUNT'],
            ['page' => 'SaaS Setup', 'section' => 'Plan currency', 'description' => 'Set PLATFORM_CURRENCY so your plan prices show in your own currency rather than dollars.', 'url' => $r['saas_setup'].'#stripe-variables', 'category' => 'SaaS', 'keywords' => 'PLATFORM_CURRENCY plan price currency symbol dollar euro pound rand white label branding'],
            ['page' => 'SaaS Setup', 'section' => 'Example', 'description' => 'Complete SaaS setup example.', 'url' => $r['saas_setup'].'#example', 'category' => 'SaaS', 'keywords' => 'example tutorial walkthrough'],
            ['page' => 'SaaS Setup', 'section' => 'Verification', 'description' => 'Verify your SaaS setup is working.', 'url' => $r['saas_setup'].'#verification', 'category' => 'SaaS', 'keywords' => 'verify test check'],
            ['page' => 'SaaS Setup', 'section' => 'Demo Mode', 'description' => 'The demo host and its sample data, created and reset hourly by the scheduler on a hosted install.', 'url' => $r['saas_setup'].'#demo', 'category' => 'SaaS', 'keywords' => 'demo test account sample'],
            ['page' => 'SaaS Setup', 'section' => 'Troubleshooting', 'description' => 'Fix common SaaS setup issues.', 'url' => $r['saas_setup'].'#troubleshooting', 'category' => 'SaaS', 'keywords' => 'troubleshoot fix problem'],
            ['page' => 'SaaS Setup', 'section' => 'Related Documentation', 'description' => 'Links to related SaaS documentation.', 'url' => $r['saas_setup'].'#related', 'category' => 'SaaS', 'keywords' => ''],
            ['page' => 'SaaS Setup', 'section' => 'Security', 'description' => 'Security considerations for SaaS deployments.', 'url' => $r['saas_setup'].'#security', 'category' => 'SaaS', 'keywords' => 'security ssl https'],
            ['page' => 'SaaS Setup', 'section' => 'Support Chat', 'description' => 'Built-in real-time chat for user support.', 'url' => $r['saas_setup'].'#support-chat', 'category' => 'SaaS', 'keywords' => 'support chat help message admin conversation availability online offline visitor'],
            ['page' => 'SaaS Setup', 'section' => 'Legal Pages', 'description' => 'Publish your own privacy policy, terms and cookie policy under System, Legal Pages.', 'url' => $r['saas_setup'].'#legal-pages', 'category' => 'SaaS', 'keywords' => 'legal privacy policy terms cookies'],
            ['page' => 'SaaS Setup', 'section' => 'Trials', 'description' => 'TRIAL_DAYS sets the length of the one free trial, once per account.', 'url' => $r['saas_setup'].'#trials', 'category' => 'SaaS', 'keywords' => 'trial trial_days once per account selling trial retired'],
            ['page' => 'SaaS Setup', 'section' => 'Branding', 'description' => 'Your logos and name, the licence credit, and why the Event Schedule name is not yours to use.', 'url' => $r['saas_setup'].'#branding', 'category' => 'SaaS', 'keywords' => 'logo app_logo branding white label trademark name rebrand powered by'],
            ['page' => 'SaaS Setup', 'section' => 'Webhook Endpoint', 'description' => 'The Stripe webhook endpoint for subscriptions and the events it needs.', 'url' => $r['saas_setup'].'#stripe-webhook', 'category' => 'SaaS', 'keywords' => 'stripe webhook endpoint subscription'],
            ['page' => 'SaaS Setup', 'section' => 'How Subscriptions Work', 'description' => 'From Upgrade on the Plan tab to the webhook that grants the plan.', 'url' => $r['saas_setup'].'#stripe-flow', 'category' => 'SaaS', 'keywords' => 'subscription flow upgrade plan tab'],
            ['page' => 'SaaS Setup', 'section' => 'HTTP cron endpoint', 'description' => 'Drive the scheduler by requesting a URL once a minute.', 'url' => $r['saas_setup'].'#http-cron', 'category' => 'SaaS', 'keywords' => 'http cron translate_data app_cron_secret'],
            ['page' => 'SaaS Setup', 'section' => 'Knowing that it stopped', 'description' => 'The Scheduler card on the Queue page, SCHEDULER_RAIL and SCHEDULER_EXPECTED_RAIL.', 'url' => $r['saas_setup'].'#scheduler-health', 'category' => 'SaaS', 'keywords' => 'scheduler stalled health rail'],
            ['page' => 'SaaS Setup', 'section' => 'The minimum to go live', 'description' => 'The steps a platform needs before it opens.', 'url' => $r['saas_setup'].'#go-live-checklist', 'category' => 'SaaS', 'keywords' => 'go live checklist launch minimum steps'],

            // Custom Domains (SaaS)
            ['page' => 'Custom Domains', 'section' => 'Overview', 'description' => 'Allow users to use custom domains.', 'url' => $r['saas_custom_domains'].'#overview', 'category' => 'SaaS', 'keywords' => 'custom domain branded url'],
            ['page' => 'Custom Domains', 'section' => 'Prerequisites', 'description' => 'DigitalOcean requirements for custom domains.', 'url' => $r['saas_custom_domains'].'#prerequisites', 'category' => 'SaaS', 'keywords' => 'digitalocean requirements'],
            ['page' => 'Custom Domains', 'section' => 'Environment Setup', 'description' => 'Configure DigitalOcean API for domains.', 'url' => $r['saas_custom_domains'].'#environment', 'category' => 'SaaS', 'keywords' => 'env configuration digitalocean api'],
            ['page' => 'Custom Domains', 'section' => 'How It Works', 'description' => 'Redirect vs Direct domain modes.', 'url' => $r['saas_custom_domains'].'#how-it-works', 'category' => 'SaaS', 'keywords' => 'redirect direct mode proxy'],
            ['page' => 'Custom Domains', 'section' => 'DNS Setup for Customers', 'description' => 'Customer CNAME configuration instructions.', 'url' => $r['saas_custom_domains'].'#dns-setup', 'category' => 'SaaS', 'keywords' => 'dns cname configuration'],
            ['page' => 'Custom Domains', 'section' => 'Admin Management', 'description' => 'Domain management dashboard for admins.', 'url' => $r['saas_custom_domains'].'#admin-management', 'category' => 'SaaS', 'keywords' => 'admin manage dashboard'],
            ['page' => 'Custom Domains', 'section' => 'Troubleshooting', 'description' => 'Fix custom domain issues.', 'url' => $r['saas_custom_domains'].'#troubleshooting', 'category' => 'SaaS', 'keywords' => 'troubleshoot fix dns ssl'],
            ['page' => 'Custom Domains', 'section' => 'What changes on a direct custom domain', 'description' => 'What works differently on a schedule served from its own domain.', 'url' => $r['saas_custom_domains'].'#direct-differences', 'category' => 'SaaS', 'keywords' => 'direct custom domain differences signed in'],
            ['page' => 'Custom Domains', 'section' => 'Main address', 'description' => 'Keep the subdomain as a schedule\'s main address while the custom domain still serves every page.', 'url' => $r['saas_custom_domains'].'#main-address', 'category' => 'SaaS', 'keywords' => 'main address subdomain canonical custom domain direct sitemap emails links'],

            // Twilio (SaaS)
            ['page' => 'Twilio Integration', 'section' => 'Overview', 'description' => 'Phone verification and WhatsApp for SaaS.', 'url' => $r['saas_twilio'].'#overview', 'category' => 'SaaS', 'keywords' => 'twilio phone sms whatsapp'],
            ['page' => 'Twilio Integration', 'section' => 'Create a Twilio Account', 'description' => 'Set up a Twilio account for messaging.', 'url' => $r['saas_twilio'].'#create-account', 'category' => 'SaaS', 'keywords' => 'twilio account setup register'],
            ['page' => 'Twilio Integration', 'section' => 'Environment Setup', 'description' => 'Configure Twilio environment variables.', 'url' => $r['saas_twilio'].'#environment', 'category' => 'SaaS', 'keywords' => 'env configuration twilio'],
            ['page' => 'Twilio Integration', 'section' => 'Phone Verification', 'description' => 'Implement phone number verification.', 'url' => $r['saas_twilio'].'#phone-verification', 'category' => 'SaaS', 'keywords' => 'phone verify number sms'],
            ['page' => 'Twilio Integration', 'section' => 'WhatsApp Setup', 'description' => 'Register and configure WhatsApp messaging.', 'url' => $r['saas_twilio'].'#whatsapp', 'category' => 'SaaS', 'keywords' => 'whatsapp messaging sender'],
            ['page' => 'Twilio Integration', 'section' => 'Testing', 'description' => 'Test SMS and WhatsApp functionality.', 'url' => $r['saas_twilio'].'#testing', 'category' => 'SaaS', 'keywords' => 'test sms whatsapp verify'],
            ['page' => 'Twilio Integration', 'section' => 'SMS Invitations', 'description' => 'Team invitations and claim links sent by text message.', 'url' => $r['saas_twilio'].'#sms-invitations', 'category' => 'SaaS', 'keywords' => 'sms invitations text message invite team claim link phone'],
            ['page' => 'Event Schedule Network', 'section' => 'Overview', 'description' => 'Share your public events with the eventschedule.com listings.', 'url' => $r['saas_federation'].'#overview', 'category' => 'SaaS', 'keywords' => 'federation network listings discovery traffic backlink'],
            ['page' => 'Monetization', 'section' => 'Overview', 'description' => 'Show ads on free schedules and sell promotional placement to paid ones. The licence credit is not an upsell.', 'url' => $r['saas_monetization'].'#overview', 'category' => 'SaaS', 'keywords' => 'monetization ads adsense revenue advertising free tier earn upsell branding white label attribution credit'],
            ['page' => 'Monetization', 'section' => 'Consent and privacy', 'description' => 'Consent management, non-personalized ads and Global Privacy Control.', 'url' => $r['saas_monetization'].'#consent', 'category' => 'SaaS', 'keywords' => 'consent gdpr cmp privacy personalized ads sec-gpc eea uk cookie banner COOKIE_CONSENT_BANNER utm attribution cookies'],
            ['page' => 'Monetization', 'section' => 'Google AdSense', 'description' => 'Configure your publisher ID and ad slot for free-tier pages.', 'url' => $r['saas_monetization'].'#adsense', 'category' => 'SaaS', 'keywords' => 'adsense google publisher id ad slot ca-pub display unit'],
            ['page' => 'Monetization', 'section' => 'The promotions network', 'description' => 'Let paid schedules buy promotional placement on free schedules.', 'url' => $r['saas_monetization'].'#promotions', 'category' => 'SaaS', 'keywords' => 'promotions network cpm cpc budget placement advertise sponsored'],
            ['page' => 'Monetization', 'section' => 'Reviewing promotions', 'description' => 'Approve or reject campaigns before they run.', 'url' => $r['saas_monetization'].'#review', 'category' => 'SaaS', 'keywords' => 'review approve reject moderation queue refund'],
            ['page' => 'Monetization', 'section' => 'Where ads appear', 'description' => 'Which pages carry ads, and which never do.', 'url' => $r['saas_monetization'].'#where', 'category' => 'SaaS', 'keywords' => 'where ads appear checkout embed preview custom domain'],
            ['page' => 'Monetization', 'section' => 'Accommodation affiliate', 'description' => 'Let schedules show a map of nearby lodging, and set the fallback affiliate ID.', 'url' => $r['saas_monetization'].'#accommodation', 'category' => 'SaaS', 'keywords' => 'accommodation stay22 affiliate commission hotels lodging travel STAY22_ENABLED fallback affiliate id'],
            ['page' => 'Monetization', 'section' => 'Turning it on', 'description' => 'Switch on ads and the promotions network for the install.', 'url' => $r['saas_monetization'].'#enable', 'category' => 'SaaS', 'keywords' => 'enable ads_enabled monetization card'],
            ['page' => 'Monetization', 'section' => 'Turning it off', 'description' => 'What is safe to switch off, and what stops settling if ADS_ENABLED is removed with campaigns outstanding.', 'url' => $r['saas_monetization'].'#disable', 'category' => 'SaaS', 'keywords' => 'disable turn off ads_enabled'],
            ['page' => 'Monetization', 'section' => 'Environment variables', 'description' => 'Every monetization variable and its default.', 'url' => $r['saas_monetization'].'#environment', 'category' => 'SaaS', 'keywords' => 'env variables ads adsense promotions stay22'],
            ['page' => 'Monetization', 'section' => 'Opting out', 'description' => 'How any schedule keeps promotions and AdSense off its pages.', 'url' => $r['saas_monetization'].'#promotions-opt-out', 'category' => 'SaaS', 'keywords' => 'opt out promotions do not show'],
            ['page' => 'Event Schedule Network', 'section' => 'Turning it on', 'description' => 'Enable the network and register your install for review.', 'url' => $r['saas_federation'].'#enable', 'category' => 'SaaS', 'keywords' => 'enable turn on register approve settings welcome email contact email list these schedules checklist status'],
            ['page' => 'Event Schedule Network', 'section' => 'Per-schedule control', 'description' => 'Each schedule opts in for itself, in one click from the dashboard or its page; new schedules start undecided and share nothing.', 'url' => $r['saas_federation'].'#per-schedule', 'category' => 'SaaS', 'keywords' => 'opt in opt out per schedule toggle undecided co-listed veto list on the network prompt dashboard one click dismiss listed badge'],
            ['page' => 'Event Schedule Network', 'section' => 'What a listing looks like', 'description' => 'Listings link straight back to the event on your site.', 'url' => $r['saas_federation'].'#listings', 'category' => 'SaaS', 'keywords' => 'listing card link backlink filter country language image needs an image preview'],
            ['page' => 'Event Schedule Network', 'section' => 'Keeping it in sync', 'description' => 'Sharing runs hourly and removes events that stop qualifying.', 'url' => $r['saas_federation'].'#sync', 'category' => 'SaaS', 'keywords' => 'sync hourly cron federation:push verified reconnect rejected not recognised'],
            ['page' => 'Event Schedule Network', 'section' => 'What is shared', 'description' => 'Every field that leaves your install, and where each one ends up.', 'url' => $r['saas_federation'].'#privacy', 'category' => 'SaaS', 'keywords' => 'privacy data shared attendees tickets what is sent fields schedule link contact email version online joining link'],
            ['page' => 'Event Schedule Network', 'section' => 'Which Events Are Listed', 'description' => 'The conditions an event must meet to be shared with the network.', 'url' => $r['saas_federation'].'#what-qualifies', 'category' => 'SaaS', 'keywords' => 'qualify eligible public image listed'],
            ['page' => 'Event Schedule Network', 'section' => 'When a Sync Does Not Complete', 'description' => 'The notices on the settings card and what to do about each.', 'url' => $r['saas_federation'].'#sync-errors', 'category' => 'SaaS', 'keywords' => 'sync error notice failed'],
            ['page' => 'Event Schedule Network', 'section' => 'Moving to a New Address', 'description' => 'What happens to your listings when APP_URL changes, and how the new address is confirmed.', 'url' => $r['saas_federation'].'#moving', 'category' => 'SaaS', 'keywords' => 'app_url domain move change address redirect'],
            ['page' => 'Event Schedule Network', 'section' => 'Turning It Off', 'description' => 'Switching off takes the listings down.', 'url' => $r['saas_federation'].'#turning-off', 'category' => 'SaaS', 'keywords' => 'disable turn off remove listings'],
            ['page' => 'Event Schedule Network', 'section' => 'The Prompt on the Dashboard', 'description' => 'List on the network, in one click, from a schedule owner\'s dashboard.', 'url' => $r['saas_federation'].'#listing-prompt', 'category' => 'SaaS', 'keywords' => 'dashboard prompt list on the network'],
            ['page' => 'Event Schedule Network', 'section' => 'The Invitation on the Dashboard', 'description' => 'How often an administrator is invited to share events on eventschedule.com, and how to stop it.', 'url' => $r['saas_federation'].'#invitation', 'category' => 'SaaS', 'keywords' => 'invitation invite modal pop-up dashboard not now don\'t ask again three times 30 days choose what to share see what\'s on it'],
            ['page' => 'Event Schedule Network', 'section' => 'Overview', 'description' => 'Share your public events with the eventschedule.com listings.', 'url' => $r['selfhost_federation'].'#overview', 'category' => 'Selfhost', 'keywords' => 'federation network listings discovery traffic backlink'],
            ['page' => 'Event Schedule Network', 'section' => 'Turning it on', 'description' => 'Enable the network and register your install for review.', 'url' => $r['selfhost_federation'].'#enable', 'category' => 'Selfhost', 'keywords' => 'enable turn on register approve settings welcome email contact email list these schedules checklist status'],
            ['page' => 'Event Schedule Network', 'section' => 'Per-schedule control', 'description' => 'Each schedule opts in for itself, in one click from the dashboard or its page; new schedules start undecided and share nothing.', 'url' => $r['selfhost_federation'].'#per-schedule', 'category' => 'Selfhost', 'keywords' => 'opt in opt out per schedule toggle undecided co-listed veto list on the network prompt dashboard one click dismiss listed badge'],
            ['page' => 'Event Schedule Network', 'section' => 'What a listing looks like', 'description' => 'Listings link straight back to the event on your site.', 'url' => $r['selfhost_federation'].'#listings', 'category' => 'Selfhost', 'keywords' => 'listing card link backlink filter country language image needs an image preview'],
            ['page' => 'Event Schedule Network', 'section' => 'Keeping it in sync', 'description' => 'Sharing runs hourly and removes events that stop qualifying.', 'url' => $r['selfhost_federation'].'#sync', 'category' => 'Selfhost', 'keywords' => 'sync hourly cron federation:push verified reconnect rejected not recognised'],
            ['page' => 'Event Schedule Network', 'section' => 'What is shared', 'description' => 'Every field that leaves your install, and where each one ends up.', 'url' => $r['selfhost_federation'].'#privacy', 'category' => 'Selfhost', 'keywords' => 'privacy data shared attendees tickets what is sent fields schedule link contact email version online joining link'],
            ['page' => 'Event Schedule Network', 'section' => 'Which Events Are Listed', 'description' => 'The conditions an event must meet to be shared with the network.', 'url' => $r['selfhost_federation'].'#what-qualifies', 'category' => 'Selfhost', 'keywords' => 'qualify eligible public image listed'],
            ['page' => 'Event Schedule Network', 'section' => 'When a Sync Does Not Complete', 'description' => 'The notices on the settings card and what to do about each.', 'url' => $r['selfhost_federation'].'#sync-errors', 'category' => 'Selfhost', 'keywords' => 'sync error notice failed'],
            ['page' => 'Event Schedule Network', 'section' => 'Moving to a New Address', 'description' => 'What happens to your listings when APP_URL changes, and how the new address is confirmed.', 'url' => $r['selfhost_federation'].'#moving', 'category' => 'Selfhost', 'keywords' => 'app_url domain move change address redirect'],
            ['page' => 'Event Schedule Network', 'section' => 'Turning It Off', 'description' => 'Switching off takes the listings down.', 'url' => $r['selfhost_federation'].'#turning-off', 'category' => 'Selfhost', 'keywords' => 'disable turn off remove listings'],
            ['page' => 'Event Schedule Network', 'section' => 'The Prompt on the Dashboard', 'description' => 'List on the network, in one click, from a schedule owner\'s dashboard.', 'url' => $r['selfhost_federation'].'#listing-prompt', 'category' => 'Selfhost', 'keywords' => 'dashboard prompt list on the network'],
            ['page' => 'Event Schedule Network', 'section' => 'The Invitation on the Dashboard', 'description' => 'How often an administrator is invited to share events on eventschedule.com, and how to stop it.', 'url' => $r['selfhost_federation'].'#invitation', 'category' => 'Selfhost', 'keywords' => 'invitation invite modal pop-up dashboard not now don\'t ask again three times 30 days choose what to share see what\'s on it'],

            // ===== DEVELOPER =====

            // API Reference
            ['page' => 'API Reference', 'section' => 'Authentication', 'description' => 'API key authentication for REST endpoints.', 'url' => $r['developer_api'].'#authentication', 'category' => 'Developer', 'keywords' => 'api key auth token bearer'],
            ['page' => 'API Reference', 'section' => 'Rate Limits', 'description' => 'API rate limiting and quotas.', 'url' => $r['developer_api'].'#rate-limits', 'category' => 'Developer', 'keywords' => 'rate limit throttle quota retry-after 429 window'],
            ['page' => 'API Reference', 'section' => 'Response Format', 'description' => 'JSON response structure and conventions.', 'url' => $r['developer_api'].'#response-format', 'category' => 'Developer', 'keywords' => 'json response format structure'],
            ['page' => 'API Reference', 'section' => 'Pagination', 'description' => 'Paginate through list endpoints.', 'url' => $r['developer_api'].'#pagination', 'category' => 'Developer', 'keywords' => 'pagination page per_page cursor'],
            ['page' => 'API Reference', 'section' => 'Register', 'description' => 'POST /api/register - Create an account and receive an API key.', 'url' => $r['developer_api'].'#register', 'category' => 'Developer', 'keywords' => 'register user create account send-code verification code'],
            ['page' => 'API Reference', 'section' => 'Login', 'description' => 'POST /api/login - Exchange an email and password for an API key.', 'url' => $r['developer_api'].'#login', 'category' => 'Developer', 'keywords' => 'login authenticate session api key 409 two-factor'],
            ['page' => 'API Reference', 'section' => 'List Schedules', 'description' => 'GET /api/schedules - List all schedules.', 'url' => $r['developer_api'].'#list-schedules', 'category' => 'Developer', 'keywords' => 'list schedules get index'],
            ['page' => 'API Reference', 'section' => 'Show Schedule', 'description' => 'GET /api/schedules/{subdomain} - Get schedule details.', 'url' => $r['developer_api'].'#show-schedule', 'category' => 'Developer', 'keywords' => 'show schedule get detail'],
            ['page' => 'API Reference', 'section' => 'Create Schedule', 'description' => 'POST /api/schedules - Create a new schedule.', 'url' => $r['developer_api'].'#create-schedule', 'category' => 'Developer', 'keywords' => 'create schedule post new'],
            ['page' => 'API Reference', 'section' => 'Update Schedule', 'description' => 'PUT /api/schedules/{subdomain} - Update a schedule.', 'url' => $r['developer_api'].'#update-schedule', 'category' => 'Developer', 'keywords' => 'update schedule put modify'],
            ['page' => 'API Reference', 'section' => 'Delete Schedule', 'description' => 'DELETE /api/schedules/{subdomain} - Delete a schedule.', 'url' => $r['developer_api'].'#delete-schedule', 'category' => 'Developer', 'keywords' => 'delete schedule remove destroy'],
            ['page' => 'API Reference', 'section' => 'List Sub-Schedules', 'description' => 'GET /api/schedules/{subdomain}/groups - List sub-schedules.', 'url' => $r['developer_api'].'#list-groups', 'category' => 'Developer', 'keywords' => 'list groups sub-schedules get'],
            ['page' => 'API Reference', 'section' => 'Create Sub-Schedule', 'description' => 'POST /api/schedules/{subdomain}/groups - Create a sub-schedule.', 'url' => $r['developer_api'].'#create-group', 'category' => 'Developer', 'keywords' => 'create group sub-schedule post'],
            ['page' => 'API Reference', 'section' => 'Update Sub-Schedule', 'description' => 'PUT /api/schedules/{subdomain}/groups/{group_id} - Update a sub-schedule.', 'url' => $r['developer_api'].'#update-group', 'category' => 'Developer', 'keywords' => 'update group sub-schedule put'],
            ['page' => 'API Reference', 'section' => 'Delete Sub-Schedule', 'description' => 'DELETE /api/schedules/{subdomain}/groups/{group_id} - Delete a sub-schedule.', 'url' => $r['developer_api'].'#delete-group', 'category' => 'Developer', 'keywords' => 'delete group sub-schedule remove'],
            ['page' => 'API Reference', 'section' => 'List Events', 'description' => 'GET /api/events - List all events.', 'url' => $r['developer_api'].'#list-events', 'category' => 'Developer', 'keywords' => 'list events get index'],
            ['page' => 'API Reference', 'section' => 'Show Event', 'description' => 'GET /api/events/{id} - Get event details.', 'url' => $r['developer_api'].'#show-event', 'category' => 'Developer', 'keywords' => 'show event get detail'],
            ['page' => 'API Reference', 'section' => 'Create Event', 'description' => 'POST /api/events/{subdomain} - Create a new event.', 'url' => $r['developer_api'].'#create-event', 'category' => 'Developer', 'keywords' => 'create event post new'],
            ['page' => 'API Reference', 'section' => 'Update Event', 'description' => 'PUT /api/events/{id} - Update an event.', 'url' => $r['developer_api'].'#update-event', 'category' => 'Developer', 'keywords' => 'update event put modify'],
            ['page' => 'API Reference', 'section' => 'Delete Event', 'description' => 'DELETE /api/events/{id} - Delete an event.', 'url' => $r['developer_api'].'#delete-event', 'category' => 'Developer', 'keywords' => 'delete event remove destroy'],
            ['page' => 'API Reference', 'section' => 'Cancel Event', 'description' => 'POST /api/events/{id}/cancel - Call an event off and keep its sales.', 'url' => $r['developer_api'].'#cancel-event', 'category' => 'Developer', 'keywords' => 'cancel event call off cancelled notify attendees sales is_cancelled'],
            ['page' => 'API Reference', 'section' => 'Restore Event', 'description' => 'POST /api/events/{id}/restore - Undo a cancellation.', 'url' => $r['developer_api'].'#restore-event', 'category' => 'Developer', 'keywords' => 'restore event undo cancellation uncancel'],
            ['page' => 'API Reference', 'section' => 'Upload Flyer', 'description' => 'POST /api/events/flyer/{event_id} - Upload an event flyer image.', 'url' => $r['developer_api'].'#upload-flyer', 'category' => 'Developer', 'keywords' => 'upload flyer image poster'],
            ['page' => 'API Reference', 'section' => 'List Categories', 'description' => 'GET /api/categories - List event categories.', 'url' => $r['developer_api'].'#list-categories', 'category' => 'Developer', 'keywords' => 'list categories get'],
            ['page' => 'API Reference', 'section' => 'List Sales', 'description' => 'GET /api/sales - List ticket sales.', 'url' => $r['developer_api'].'#list-sales', 'category' => 'Developer', 'keywords' => 'list sales tickets get'],
            ['page' => 'API Reference', 'section' => 'Show Sale', 'description' => 'GET /api/sales/{id} - Get sale details.', 'url' => $r['developer_api'].'#show-sale', 'category' => 'Developer', 'keywords' => 'show sale get detail'],
            ['page' => 'API Reference', 'section' => 'Create Sale', 'description' => 'POST /api/sales - Create a new sale.', 'url' => $r['developer_api'].'#create-sale', 'category' => 'Developer', 'keywords' => 'create sale post new'],
            ['page' => 'API Reference', 'section' => 'Update Sale Status', 'description' => 'PUT /api/sales/{id} - Mark a sale paid, refund it in full or in part, or cancel it.', 'url' => $r['developer_api'].'#update-sale', 'category' => 'Developer', 'keywords' => 'update sale put status mark_paid refund partial refund cancel idempotency_key'],
            ['page' => 'API Reference', 'section' => 'Delete Sale', 'description' => 'DELETE /api/sales/{id} - Delete a sale.', 'url' => $r['developer_api'].'#delete-sale', 'category' => 'Developer', 'keywords' => 'delete sale remove'],
            ['page' => 'API Reference', 'section' => 'List Feedback', 'description' => 'GET /api/feedback - Post-event ratings and comments.', 'url' => $r['developer_api'].'#list-feedback', 'category' => 'Developer', 'keywords' => 'feedback ratings reviews stars comments get'],
            ['page' => 'API Reference', 'section' => 'List Fan Content', 'description' => 'GET /api/fan-content - Approved fan comments, photos and videos.', 'url' => $r['developer_api'].'#list-fan-content', 'category' => 'Developer', 'keywords' => 'fan content comments photos videos approved get'],
            ['page' => 'API Reference', 'section' => 'List Appointment Types', 'description' => 'GET /api/schedules/{subdomain}/appointment-types - The appointment types a guest can book, with price, host and questions.', 'url' => $r['developer_api'].'#list-appointment-types', 'category' => 'Developer', 'keywords' => 'appointment types bookable get voice agent host questions next available'],
            ['page' => 'API Reference', 'section' => 'List Open Times', 'description' => 'GET /api/appointment-types/{id}/slots - Open times, each with a label in the schedule\'s timezone to read out.', 'url' => $r['developer_api'].'#list-appointment-slots', 'category' => 'Developer', 'keywords' => 'appointment slots open times availability label timezone get'],
            ['page' => 'API Reference', 'section' => 'Book an Appointment', 'description' => 'POST /api/appointment-types/{id}/bookings - Book a time for a guest; a taken time answers 409 with the nearest open ones.', 'url' => $r['developer_api'].'#create-appointment-booking', 'category' => 'Developer', 'keywords' => 'book appointment booking post voice agent slot_taken alternatives idempotency-key awaiting_payment pay_by summary'],
            ['page' => 'API Reference', 'section' => 'List Boosts', 'description' => 'GET /api/boosts - A boost partner\'s requests, with the exact ad, approval, payment and spend; updated_since keeps a checkout in step.', 'url' => $r['developer_api'].'#boosts', 'category' => 'Developer', 'keywords' => 'boosts partner network list updated_since version approval payment spend'],
            ['page' => 'API Reference', 'section' => 'Approve a Boost', 'description' => 'POST /api/boosts/{id}/approve - Approve the version reviewed; a stale version answers 409.', 'url' => $r['developer_api'].'#approve-boost', 'category' => 'Developer', 'keywords' => 'approve boost version stale decline note'],
            ['page' => 'API Reference', 'section' => 'Confirm a Payment', 'description' => 'POST /api/boosts/{id}/confirm-payment - Record your own payment reference; approved and paid launches the boost.', 'url' => $r['developer_api'].'#confirm-boost-payment', 'category' => 'Developer', 'keywords' => 'confirm payment reference amount stripe withdraw delete stop'],
            ['page' => 'API Reference', 'section' => 'Boost Statements', 'description' => 'GET /api/boost-statements - The monthly fee on actual ad spend, line by line.', 'url' => $r['developer_api'].'#boost-statements', 'category' => 'Developer', 'keywords' => 'statement fee spend adjustment monthly invoice'],
            ['page' => 'API Reference', 'section' => 'Error Handling', 'description' => 'HTTP status codes and error responses.', 'url' => $r['developer_api'].'#error-handling', 'category' => 'Developer', 'keywords' => 'error status code http'],
            ['page' => 'API Reference', 'section' => 'Ask for JSON', 'description' => 'Send Accept: application/json, or some errors come back as HTML.', 'url' => $r['developer_api'].'#accept-header', 'category' => 'Developer', 'keywords' => 'accept header json html error'],
            ['page' => 'API Reference', 'section' => 'Dates and Times', 'description' => 'The UTC, date and ISO 8601 formats the API uses.', 'url' => $r['developer_api'].'#dates-and-times', 'category' => 'Developer', 'keywords' => 'date time format utc iso 8601 timezone starts_at'],
            ['page' => 'API Reference', 'section' => 'The Schedule Object', 'description' => 'Every field the schedule endpoints return.', 'url' => $r['developer_api'].'#schedule-object', 'category' => 'Developer', 'keywords' => 'schedule object fields response'],
            ['page' => 'API Reference', 'section' => 'The Event Object', 'description' => 'Every field the event endpoints return.', 'url' => $r['developer_api'].'#event-object', 'category' => 'Developer', 'keywords' => 'event object fields response tickets members'],
            ['page' => 'API Reference', 'section' => 'The Sale Object', 'description' => 'Every field the sale endpoints return.', 'url' => $r['developer_api'].'#sale-object', 'category' => 'Developer', 'keywords' => 'sale object fields response tickets'],
            ['page' => 'API Reference', 'section' => 'What an Update Replaces or Removes', 'description' => 'What PUT /api/events/{id} resets or deletes when a field is left out.', 'url' => $r['developer_api'].'#update-event-removes', 'category' => 'Developer', 'keywords' => 'put update event removes promo codes tickets recurring'],
            ['page' => 'API Reference', 'section' => 'Refunds', 'description' => 'Full and partial refunds through PUT /api/sales/{id}.', 'url' => $r['developer_api'].'#refunds', 'category' => 'Developer', 'keywords' => 'refund sale partial amount stripe paypal'],
            ['page' => 'API Reference', 'section' => 'End Time', 'description' => 'Send ends_at instead of working out a duration in hours.', 'url' => $r['developer_api'].'#event-end-time', 'category' => 'Developer', 'keywords' => 'ends_at end time duration length hours utc daylight saving clock change'],
            ['page' => 'API Reference', 'section' => 'Flyer from an Address', 'description' => 'Send flyer_image_url with an event and the picture is fetched and stored as its flyer.', 'url' => $r['developer_api'].'#event-flyer-url', 'category' => 'Developer', 'keywords' => 'flyer_image_url flyer image url address picture poster remove flyer same call'],
            ['page' => 'API Reference', 'section' => 'Custom fields', 'description' => 'Answer a schedule\'s custom fields on an event by field name, and read the answers back.', 'url' => $r['developer_api'].'#event-custom-fields', 'category' => 'Developer', 'keywords' => 'custom_field_values custom fields event fields metadata answers name value dropdown yes no date'],
            ['page' => 'API Reference', 'section' => 'External ID', 'description' => 'Give an event the id your own system knows it by, and find it again on the next sync.', 'url' => $r['developer_api'].'#event-external-id', 'category' => 'Developer', 'keywords' => 'external_id external id sync duplicate 409 conflict lookup source id import'],
            ['page' => 'API Reference', 'section' => 'Create or Update in One Call', 'description' => 'Send "upsert": true with an external_id: the first call creates the event, later calls update it.', 'url' => $r['developer_api'].'#event-upsert', 'category' => 'Developer', 'keywords' => 'upsert create or update external_id sync idempotent duplicate post events'],
            ['page' => 'API Reference', 'section' => 'Daily Cap', 'description' => 'The daily limit on events created per schedule and per account.', 'url' => $r['developer_api'].'#event-daily-cap', 'category' => 'Developer', 'keywords' => 'daily cap limit event_create_limit 422'],
            ['page' => 'API Reference', 'section' => 'Other ticket settings', 'description' => 'Ticket settings the API keeps but does not document: questions, seating band, passes.', 'url' => $r['developer_api'].'#event-ticket-settings', 'category' => 'Developer', 'keywords' => 'ticket custom fields seating band pass is_pass pass_ api'],

            // Webhooks (Developer)
            ['page' => 'Webhooks', 'section' => 'Overview', 'description' => 'Real-time notifications for events via HTTP callbacks.', 'url' => $r['developer_webhooks'].'#overview', 'category' => 'Developer', 'keywords' => 'webhooks callback http notifications retries retry timeout delivery log'],
            ['page' => 'Webhooks', 'section' => 'Setup', 'description' => 'Configure webhook endpoints and event types.', 'url' => $r['developer_webhooks'].'#setup', 'category' => 'Developer', 'keywords' => 'setup configure endpoint url settings developers tab all events secret'],
            ['page' => 'Webhooks', 'section' => 'Event Types', 'description' => 'Every webhook event type and exactly when each one fires.', 'url' => $r['developer_webhooks'].'#event-types', 'category' => 'Developer', 'keywords' => 'event types subscribe trigger sale.paid sale.refunded sale.cancelled installment.paid event.updated ticket.scanned'],
            ['page' => 'Webhooks', 'section' => 'Payload Format', 'description' => 'Webhook payload JSON structure.', 'url' => $r['developer_webhooks'].'#payload', 'category' => 'Developer', 'keywords' => 'payload json data format'],
            ['page' => 'Webhooks', 'section' => 'Request Headers', 'description' => 'HTTP headers sent with webhook requests.', 'url' => $r['developer_webhooks'].'#headers', 'category' => 'Developer', 'keywords' => 'headers http request'],
            ['page' => 'Webhooks', 'section' => 'Signature Verification', 'description' => 'Verify webhooks with HMAC-SHA256 signatures.', 'url' => $r['developer_webhooks'].'#verification', 'category' => 'Developer', 'keywords' => 'signature hmac sha256 verify security'],
            ['page' => 'Webhooks', 'section' => 'Best Practices', 'description' => 'Best practices for reliable webhook handling.', 'url' => $r['developer_webhooks'].'#best-practices', 'category' => 'Developer', 'keywords' => 'best practices reliability idempotent'],
            ['page' => 'Webhooks', 'section' => 'Testing', 'description' => 'Test webhook endpoints and payloads.', 'url' => $r['developer_webhooks'].'#testing', 'category' => 'Developer', 'keywords' => 'test debug webhook'],
            ['page' => 'Webhooks', 'section' => 'Managing a Webhook', 'description' => 'Enable or disable, test, edit, regenerate the secret, view deliveries and delete.', 'url' => $r['developer_webhooks'].'#managing', 'category' => 'Developer', 'keywords' => 'manage webhook enable disable test edit regenerate secret deliveries'],
            ['page' => 'Webhooks', 'section' => 'Group Orders', 'description' => 'One delivery per ticket holder, tied together by order_id and group_id.', 'url' => $r['developer_webhooks'].'#group-orders', 'category' => 'Developer', 'keywords' => 'group order order_id group_id individual tickets'],

            // ===== REFERRAL PROGRAM =====
            ['page' => 'Referral Program', 'section' => 'Overview', 'description' => 'Earn free months by referring other event organizers.', 'url' => $r['referral_program'].'#overview', 'category' => 'User Guide', 'keywords' => 'referral refer earn free credit discount'],
            ['page' => 'Referral Program', 'section' => 'How It Works', 'description' => 'They sign up, they subscribe, you earn a month, you apply it.', 'url' => $r['referral_program'].'#how-it-works', 'category' => 'User Guide', 'keywords' => 'referral steps share link sign up subscribe earn apply'],
            ['page' => 'Referral Program', 'section' => 'Your Referral Link', 'description' => 'Find and share your unique referral link.', 'url' => $r['referral_program'].'#referral-link', 'category' => 'User Guide', 'keywords' => 'referral link copy share'],
            ['page' => 'Referral Program', 'section' => 'Rewards', 'description' => 'Pro ('.plan_price($this->planPrice()).') and Enterprise ('.plan_price($this->planPrice(true)).') referral credits.', 'url' => $r['referral_program'].'#rewards', 'category' => 'User Guide', 'keywords' => 'referral reward credit pro enterprise free month'],
            ['page' => 'Referral Program', 'section' => 'Applying Credits', 'description' => 'Apply an earned credit to a schedule, and see what it will do there first.', 'url' => $r['referral_program'].'#applying-credits', 'category' => 'User Guide', 'keywords' => 'apply credit schedule referral invoice free month'],
            ['page' => 'Referral Program', 'section' => 'Referral Statuses', 'description' => 'Signed up, Subscribed, Earned, Applied and Expired statuses.', 'url' => $r['referral_program'].'#statuses', 'category' => 'User Guide', 'keywords' => 'referral status signed up subscribed earned applied expired pending qualified credited'],
            ['page' => 'Referral Program', 'section' => 'Referral History', 'description' => 'Every referral, its status and what comes next.', 'url' => $r['referral_program'].'#history', 'category' => 'User Guide', 'keywords' => 'referral history table list credit due expired'],
            ['page' => 'Referral Program', 'section' => 'Your Referrals', 'description' => 'How many of your referrals are at each of the four steps.', 'url' => $r['referral_program'].'#dashboard', 'category' => 'User Guide', 'keywords' => 'referrals dashboard steps signed up subscribed earned applied next credit due'],
        ];

        // A passage the guide leaves out (a feature this hosted install has not set up) is not
        // offered by its search either, or a result would open a section that is not there.
        $hidden = array_keys(array_filter([
            'Creating Schedules|Accommodation' => ! $offered['stay22'],
            'Creating Schedules|Push Notifications' => ! $offered['push'],
            'Creating Schedules|Do Not Show Other Schedules\' Promotions' => ! $offered['promotions'],
            'Creating Schedules|Outlook Calendar' => ! $offered['outlook'],
            // The Plan tab's ads passage is in its hosted branch: a selfhost guide has no such section.
            'Managing Schedules|Ads on Free Schedules' => ! (config('app.hosted') && config('ads.enabled')),
            'Selling Tickets|Wallet Passes' => ! $offered['google_wallet'] && ! $offered['apple_wallet'],
            'Account Settings|Outlook Calendar' => ! $offered['outlook'],
            'Account Settings|Facebook Settings' => ! $offered['facebook'],
            'Boost|On-Network Promotions' => ! $offered['promotions'],
            'Boost|Hosting Other Schedules\' Promotions' => ! $offered['promotions'],
        ]));

        return array_values(array_filter($index, fn ($entry) => ! in_array($entry['page'].'|'.$entry['section'], $hidden, true)));
    }

    /**
     * Which of the features an operator switches on with credentials the user guide describes.
     * On hosted, only those that are set up: the admin portal hides the panel of one that is
     * not, so the guide and its search leave it out too. A selfhost operator reads about each
     * either way, because the admin portal there says how to set it up.
     */
    protected function docFeaturesOffered(): array
    {
        $selfhost = ! config('app.hosted');

        return [
            'outlook' => outlook_sync_offered(),
            'facebook' => facebook_login_enabled() || $selfhost,
            'push' => OneSignalService::isConfigured() || $selfhost,
            'stay22' => Stay22Service::isEnabled() || $selfhost,
            'promotions' => (bool) config('ads.enabled') || $selfhost,
            'google_wallet' => GoogleWalletService::isConfigured() || $selfhost,
            'apple_wallet' => AppleWalletService::isConfigured() || $selfhost,
        ];
    }
}
