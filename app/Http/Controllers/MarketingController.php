<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TrackMarketingVisit;
use App\Models\DiscoveryHiddenSchedule;
use App\Models\Event;
use App\Models\FederatedEvent;
use App\Models\FederationClicksDaily;
use App\Models\PageView;
use App\Models\Role;
use App\Queries\Events\EventConstraints;
use App\Services\Admin\AdminReauthUtils;
use App\Services\Admin\AuditService;
use App\Services\Docs\DocsUtils;
use App\Services\Events\EventProvenance;
use App\Services\Events\ScheduleForEvent;
use App\Services\Marketing\BrowseWall;
use App\Services\Marketing\ComparisonData;
use App\Services\Marketing\DiscoveryUtils;
use App\Services\Marketing\DocSearchIndex;
use App\Services\Marketing\ExampleSchedules;
use App\Services\Marketing\GitHubUtils;
use App\Services\Marketing\HeroExperiment;
use App\Services\Marketing\HomeQuotes;
use App\Services\Marketing\PlanFigures;
use App\Services\Marketing\ReplacementData;
use App\Services\Marketing\TicketFees;
use App\Services\Schedules\ScheduleCustomFields;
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
     * An event that runs longer than BrowseWall::MAX_RUN_DAYS is left out in the same place, for
     * the same reason.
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
                    ->where(fn ($q) => $q->whereNull('duration')->orWhere('duration', '<=', BrowseWall::MAX_RUN_DAYS * 24))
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
     * Hide or unhide every event FROM a schedule (EventConstraints::constrainFromSchedule()) on the homepage,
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
        $count = EventConstraints::constrainFromSchedule($this->publicUpcomingEventsQuery(hiddenSchedulesToo: true), $role->id)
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
        $cardRoles = $events->mapWithKeys(fn (Event $event) => [$event->id => (new ScheduleForEvent($event))->getViewableRole()]);
        $hiddenSchedules = DiscoveryHiddenSchedule::whereIn('role_id', $cardRoles->filter()->pluck('id'))
            ->pluck('role_id')
            ->flip();

        $cards = [];

        foreach ($events as $event) {
            $cardRole = $cardRoles[$event->id];
            // Offered only where hiding the schedule takes this card away: never a curator's listing.
            $schedule = $cardRole && (new EventProvenance($event))->isFromSchedule($cardRole) ? $cardRole : null;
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
            // (EventConstraints::constrainFromSchedule() says why).
            ->unless($hiddenSchedulesToo, fn ($q) => EventConstraints::constrainNotOnHiddenSchedule($q))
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
