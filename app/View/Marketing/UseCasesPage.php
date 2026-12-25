<?php

namespace App\View\Marketing;

/**
 * Who /use-cases is for: six groups, the kinds of organizer in each and the page written for them,
 * and the pictures that hang in each group's part of the round room.
 */
final class UseCasesPage
{
    /** Group, then use: its page, and who that means. */
    private const GROUPS = [
        'performers' => ['tab' => 'Performers', 'name' => 'Performers and artists', 'guide' => '/for-talent', 'uses' => [
            'DJs' => ['/for-djs', 'Resident DJs, touring DJs, B2B partners, underground DJs, open format DJs, producers'],
            'Comedians' => ['/for-comedians', 'Stand-up comics, improv performers, sketch groups, open mic regulars, touring headliners, hosts and MCs'],
            'Circus and acrobatics' => ['/for-circus-acrobatics', 'Aerialists, circus troupes, fire performers, contortionists, jugglers and prop artists, stilt walkers'],
            'Magicians' => ['/for-magicians', 'Close-up magicians, stage illusionists, mentalists, children\'s entertainers, corporate magicians, variety artists'],
            'Spoken word' => ['/for-spoken-word', 'Slam poets, spoken word artists, page poets, open mic hosts, literary curators, workshop leaders'],
            'Fitness and yoga' => ['/for-fitness-and-yoga', 'Yoga teachers, personal trainers, Pilates instructors, CrossFit coaches, group fitness, meditation guides'],
        ]],
        'venues' => ['tab' => 'Venues', 'name' => 'Venues and event spaces', 'guide' => '/for-venues', 'uses' => [
            'Bars and pubs' => ['/for-bars', 'Craft beer bars, wine bars, sports bars, cocktail lounges, Irish and British pubs, dive bars'],
            'Nightclubs' => ['/for-nightclubs', 'Dance clubs and EDM, hip-hop and urban, Latin clubs, rooftop clubs, underground and warehouse, VIP lounges'],
            'Music venues' => ['/for-music-venues', 'Concert halls, live music bars, jazz clubs, folk and acoustic, rock and indie venues, tribute nights, outdoor amphitheaters'],
            'Theaters' => ['/for-theaters', 'Community theaters, regional theaters, black box theaters, dinner theaters, children\'s theaters'],
            'Comedy clubs' => ['/for-comedy-clubs', 'Stand-up clubs, improv theaters, open mic venues, comedy bars, sketch comedy venues, live podcast studios'],
            'Restaurants' => ['/for-restaurants', 'Fine dining, wine bars and tapas, farm-to-table, supper clubs, casual dining and bistros, chef\'s tables'],
            'Breweries and wineries' => ['/for-breweries-and-wineries', 'Craft breweries, brewpubs and taprooms, wineries and vineyards, cideries and orchards, meaderies and distilleries'],
            'Art galleries' => ['/for-art-galleries', 'Contemporary art, fine art studios, photography galleries, craft and maker studios, artist collectives, pop-up spaces'],
            'Community centers' => ['/for-community-centers', 'Recreation centers, senior centers, youth centers, cultural centers, neighborhood centers, faith-based centers'],
            'Farmers markets' => ['/for-farmers-markets', 'Weekly farmers markets, artisan and craft markets, holiday markets, night markets, specialty food markets'],
            'Hotels and resorts' => ['/for-hotels-and-resorts', 'Boutique hotels, beach resorts, conference hotels, spa and wellness, mountain lodges, casino hotels'],
            'Libraries' => ['/for-libraries', 'Public libraries, university libraries, community reading rooms, children\'s libraries, story time, archive centers, mobile libraries'],
        ]],
        'curators' => ['tab' => 'Curators', 'name' => 'Curators and promoters', 'guide' => '/for-curators', 'uses' => [
            'Event promoters' => ['/for-curators', 'Promoters who list other people\'s events and their own on one calendar'],
            'Scene guides' => ['/for-curators', 'Music bloggers, scene guides and community organizers'],
            'Local media' => ['/for-curators', 'Local media and tourism boards that keep a what\'s-on page'],
        ]],
        'online' => ['tab' => 'Online', 'name' => 'Online events', 'guide' => '/features/online-events', 'uses' => [
            'Webinars' => ['/for-webinars', 'Product demos, training sessions, workshops, panel discussions, all-hands, lectures'],
            'Online classes' => ['/for-online-classes', 'Yoga and fitness, cooking classes, art and music lessons, language courses, coding bootcamps, tutoring'],
            'Virtual conferences' => ['/for-virtual-conferences', 'Tech summits, industry conferences, company retreats, professional summits, annual meetings, panel events'],
            'Live Q&A' => ['/for-live-qa-sessions', 'AMAs, town halls, expert panels, fireside chats, community Q&As, office hours'],
            'Live concerts' => ['/for-live-concerts', 'Acoustic sets, rock shows, jazz nights, festival streams, album release shows, DJ sets'],
        ]],
        'communities' => ['tab' => 'Communities', 'name' => 'Organizations and communities', 'guide' => '/community-event-calendar', 'uses' => [
            'Churches' => ['/for-churches', 'Parish churches, multi-site churches, youth ministries, synagogues, mosques, temples'],
            'Nonprofits' => ['/for-nonprofits', 'Charity fundraisers, volunteer programs, advocacy groups, mutual aid networks'],
            'Festivals' => ['/for-festivals', 'Music festivals, arts and fringe, film festivals, food and street festivals'],
            'Craft fairs' => ['/for-craft-fairs', 'Makers markets, Christmas fairs, art fairs, pop-up markets, school fairs'],
            'Flea markets' => ['/for-flea-markets', 'Car boot sales, swap meets, vintage markets, antique fairs, night markets'],
            'Conferences and expos' => ['/for-conferences-and-expos', 'Trade shows, expos, career fairs, wedding fairs, startup showcases'],
            'Community calendars' => ['/community-event-calendar', 'Towns and councils, neighbourhood groups, local news sites, tourism boards'],
        ]],
        'developers' => ['tab' => 'Developers', 'name' => 'Developers and AI agents', 'guide' => '/for-ai-agents', 'uses' => [
            'REST API' => ['/for-ai-agents', 'Schedules, events, tickets and sales as JSON, described in OpenAPI 3.0.3'],
            'Webhooks' => ['/for-ai-agents', 'A signed POST the moment a ticket sells, an event changes or someone scans in'],
            'AI agents' => ['/for-ai-agents', 'llms.txt, agents.json and named flows, so agents can find the API and use it'],
        ]],
    ];

    /**
     * Ten pictures a group, five above and five below. All are the site's own: the invented posters
     * (posters/) and the homepage's photographs (home/), never a customer's flyer.
     */
    private const PICTURES = [
        'performers' => ['posters/stand-up-saturday', 'posters/open-mic', 'posters/jazz-night', 'posters/sunrise-flow', 'home/laughs', 'posters/new-material', 'posters/improv-jam', 'home/mic', 'posters/breathwork', 'posters/sunday-reset'],
        'venues' => ['posters/blues-and-brews', 'home/tasting', 'home/jazz', 'home/club', 'home/paint', 'home/room', 'home/reading', 'posters/main-stage', 'posters/food-truck-row', 'home/country'],
        'curators' => ['posters/main-stage', 'home/rock', 'posters/jazz-night', 'home/hike', 'posters/improv-jam', 'home/run', 'posters/lantern-walk', 'posters/stand-up-saturday', 'home/fair', 'posters/food-truck-row'],
        'online' => ['posters/breathwork', 'home/yoga', 'posters/open-mic', 'home/paint', 'posters/new-material', 'home/mic', 'posters/sunday-reset', 'home/wood', 'posters/sunrise-flow', 'home/jazz'],
        'communities' => ['posters/lantern-walk', 'home/fair', 'posters/food-truck-row', 'home/flowers', 'home/run', 'home/reading', 'home/hike', 'posters/main-stage', 'home/country', 'home/tasting'],
    ];

    /** The developers' part of the room: what an app or an agent finds here. */
    private const CARDS = [
        ['REST API', 'GET /api/events'], ['Webhooks', "POST sale.paid\nsigned"], ['OpenAPI', 'version 3.0.3'], ['iCal', "every schedule,\nno key"], ['llms.txt', 'for AI agents'],
        ['JSON', "\"name\":\n\"Jazz Night\""], ['RSS', "every schedule,\nno key"], ['Tickets', "types, prices\nand add-ons"], ['Sales', 'GET /api/sales'], ['agents.json', 'named flows'],
    ];

    /** @return array<string, array{tab: string, name: string, guide: string, uses: array<string, array{url: string, kinds: string, find: string}>}> */
    public static function groups(): array
    {
        $directory = config('marketing_directory', []);

        return array_map(function (array $group) use ($directory) {
            $group['guide'] = marketing_url($group['guide']);
            $group['uses'] = array_map(fn (array $use) => [
                'url' => marketing_url($use[0]),
                'kinds' => $use[1],
                // The words the search answers to besides what the page shows.
                'find' => implode(' ', $directory[$use[0]]['find'] ?? []),
            ], $group['uses']);

            return $group;
        }, self::GROUPS);
    }

    /**
     * What hangs in the room, each with its place on the wall: twelve degrees apart, sixty a group.
     *
     * @return array<string, array<int, array{place: string, picture: ?string, card: ?array{0: string, 1: string}}>>
     */
    public static function room(): array
    {
        $room = [];
        foreach (array_keys(self::GROUPS) as $g => $group) {
            for ($i = 0; $i < 10; $i++) {
                $angle = 24 - 12 * ($i % 5) - 60 * $g;
                $picture = self::PICTURES[$group][$i] ?? null;
                $room[$group][] = [
                    'place' => "rotateY({$angle}deg) translateZ(-1100px) translateY(".($i < 5 ? -154 : 154).'px)',
                    'picture' => $picture ? asset('images/marketing/'.$picture.'.webp') : null,
                    'card' => $picture ? null : self::CARDS[$i],
                ];
            }
        }

        return $room;
    }
}
