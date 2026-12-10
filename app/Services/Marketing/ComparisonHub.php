<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Route;

/**
 * The data behind the /compare hub: the table of the five best known tools, and one short
 * head-to-head for each competitor with a page of its own (ComparisonData).
 */
final class ComparisonHub
{
    use PlanFigures;

    /**
     * The order competitors appear in the /compare picker: roughly how often
     * people arrive already using them. The first eight are the ones shown
     * before the "show all" expander on small screens.
     */
    public const PICKER_ORDER = [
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
    private const HEAD_TO_HEAD_ROWS = [
        'Platform fees',
        'Paid plan price',
        'Free plan',
        'Ticketing',
        'Calendar sync, both ways',
        'Open source',
        'Selfhosting',
    ];

    /**
     * Get comparison data for the hub /compare page
     */
    public static function sections(): array
    {
        return [
            'Pricing & Fees' => [
                ['Free plan', 'Yes (forever)', 'Free to publish events', 'Yes (forever)', 'Free events only', 'Yes (forever)'],
                ['Paid plan price', 'From '.plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'Free (fees on tickets)', '$59/mo', 'No subscription ($0.30-$0.85/ticket)', 'Free'],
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
     * Compact head-to-head summaries for the /compare picker, one per
     * competitor, derived from the same ComparisonData rows that drive
     * the detail pages so the hub and the detail page can never disagree.
     *
     * Deriving rather than restating also means no competitor fact is ever
     * authored twice. ComparisonData is pinned byte-for-byte by
     * MarketingDataCharacterizationTest, so it is read here and never touched.
     *
     * Labels vary between competitors (Google Calendar has no ticketing rows
     * at all), so the preferred list above is applied first and any competitor
     * left short is topped up from its own rows, in their authored order.
     */
    public static function headToHead(): array
    {
        $out = [];

        foreach (self::PICKER_ORDER as $slug) {
            $data = ComparisonData::for($slug);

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
            foreach (self::HEAD_TO_HEAD_ROWS as $label) {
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
                // Null once the competitor's own page was folded into this hub (a 301 here, since
                // 2026-12-10): its head-to-head stays on /compare, which is where the old address
                // now lands, and the panel offers no link to a page that is not there.
                'route' => Route::has($route = 'marketing.compare_'.str_replace('-', '_', $slug)) ? $route : null,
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
}
