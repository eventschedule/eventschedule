<?php

namespace App\View\Marketing;

/**
 * The features on the marketing homepage (marketing/partials/home-features): three acts of four, and
 * the names below them.
 *
 * A plan is named wherever a feature needs one, as in docs/FEATURES.md. What the fee section above
 * already says (the scan at the door, who is paid) is not said again here.
 */
final class HomeFeatures
{
    /** Act, then name, page, what it does, and the plan it needs (none: free). */
    private const ACTS = [
        'Plan' => [
            ['AI import', '/features/ai', 'Paste a flyer, a press release or a screenshot, and get a filled-in event back.', ''],
            ['Calendar sync', '/features/calendar-sync', 'Two-way with :calendars. Move a date in either place and the other follows.', ''],
            ['Appointments', '/features/appointments', 'Open your hours and guests book a time in their own timezone. One kind is free.', ''],
            ['Recurring events', '/features/recurring-events', 'Daily, weekly, monthly or yearly. Skip a date or add one, and each keeps its own guest list.', ''],
        ],
        'Promote' => [
            ['Embed your calendar', '/features/embed-calendar', 'One tag puts it on your own website, and it updates as you add events.', ''],
            ['Newsletters', '/features/newsletters', 'Subscribers hear about new dates by email. Write to them yourself when there is more to say.', ''],
            ['Event graphics', '/features/event-graphics', 'Your coming events as one picture, with a caption, ready for Instagram or WhatsApp.', ''],
            ['Analytics', '/features/analytics', 'Page views, where they came from, and what each event sold.', ''],
        ],
        'Sell' => [
            ['Ticketing', '/features/ticketing', 'Ticket types, add-ons and promo codes, and a waitlist for when it sells out.', 'Pro'],
            ['Free registration', '/features/registration', 'Unlimited sign-ups, a limit on places if you want one, and a QR code in every confirmation.', ''],
            ['Passes and gift cards', '/features/passes', 'A season, ten visits, or a present that arrives by email with a balance on it.', 'Pro'],
            ['Reserved seating', '/features/allocated-seating', 'Draw your room once and let guests pick their own seat.', 'Enterprise'],
        ],
    ];

    /** The foot of the bill, in the order it is set: the first are the biggest. */
    private const MORE = [
        'Online events' => '/features/online-events',
        'Booking requests' => '/features/booking-requests',
        'Your own domain' => '/features/custom-domain',
        'Event polls' => '/features/polls',
        'Team scheduling' => '/features/team-scheduling',
        'Fan photos and videos' => '/features/fan-videos',
        'Private events' => '/features/private-events',
        'Custom fields' => '/features/custom-fields',
        'Social ads' => '/features/boost',
        'Sub-schedules' => '/features/sub-schedules',
        'White label' => '/features/white-label',
        'Carpools' => '/features/carpool',
    ];

    /** @return array<string, array<int, array{name: string, url: string, says: string, plan: string}>> */
    public static function acts(): array
    {
        // Outlook only where this install can sync with it.
        $calendars = outlook_sync_enabled() ? 'Google Calendar, Outlook and CalDAV' : 'Google Calendar and CalDAV';

        return array_map(fn (array $features) => array_map(fn (array $feature) => [
            'name' => $feature[0],
            'url' => marketing_url($feature[1]),
            'says' => str_replace(':calendars', $calendars, $feature[2]),
            'plan' => $feature[3],
        ], $features), self::ACTS);
    }

    /** @return array<string, string> */
    public static function more(): array
    {
        return array_map(fn (string $path) => marketing_url($path), self::MORE);
    }
}
