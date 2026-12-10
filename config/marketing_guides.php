<?php

/*
|--------------------------------------------------------------------------
| Marketing page -> guide map
|--------------------------------------------------------------------------
|
| The docs page a marketing page sends a reader to once they want the how, rendered as "Read the
| guide" beside the heading of that page's related strip (<x-marketing.related-pages />).
|
| Only the pages whose guide is a judgement call are listed here: the audience pages, where one
| venue's guide is its weekly programme and another's is its box office. A feature page needs no
| entry - DocsUtils::guideForPath() falls back to the docs page whose `feature` (config/docs.php)
| names it, which is also what makes that guide link back.
|
| Keyed by URL path, like config/marketing_keywords.php. Values are a docs manifest key with an
| optional #anchor. DocsManifestTest fails the build on a path that is not a marketing page, a key
| the manifest does not know and an anchor the page does not declare.
|
| Scalars only: this file is var_export()ed by `php artisan config:cache`.
|
*/

return [
    // Performers: the job is a page of dates that people find and follow, so the guide is sharing
    // it (links, embeds, feeds, followers).
    '/for-talent' => 'sharing',
    '/for-djs' => 'sharing',
    '/for-comedians' => 'sharing',
    '/for-circus-acrobatics' => 'sharing',
    '/for-magicians' => 'sharing',
    '/for-spoken-word' => 'sharing',

    // Venues and communities that run a weekly programme: the guide is setting a repeat up once.
    '/for-bars' => 'creating-events#recurring',
    '/for-nightclubs' => 'creating-events#recurring',
    '/for-restaurants' => 'creating-events#recurring',
    '/for-breweries-and-wineries' => 'creating-events#recurring',
    '/for-art-galleries' => 'creating-events#recurring',
    '/for-community-centers' => 'creating-events#recurring',
    '/for-farmers-markets' => 'vendor-maps#turning-it-on',
    '/for-craft-fairs' => 'vendor-maps#turning-it-on',
    '/for-flea-markets' => 'vendor-maps#turning-it-on',
    '/for-conferences-and-expos' => 'vendor-maps#turning-it-on',
    '/for-hotels-and-resorts' => 'creating-events#recurring',
    '/for-libraries' => 'creating-events#recurring',
    '/for-churches' => 'creating-events#recurring',

    // Venues whose programme is sold by the ticket.
    '/for-venues' => 'tickets',
    '/for-music-venues' => 'tickets',
    '/for-theaters' => 'tickets',
    '/for-comedy-clubs' => 'tickets',
    '/for-festivals' => 'tickets',

    // Curating other people's events: sources and the requests that come in.
    '/for-curators' => 'creating-schedules#engagement-requests',
    '/community-event-calendar' => 'creating-schedules#engagement-requests',

    // The request form and its inbox: a section of a broad guide rather than a guide of its own, so
    // it is named here instead of by a `feature` key on Creating Schedules, whose docs hero would
    // then call the whole page a booking request form.
    '/features/booking-requests' => 'creating-schedules#engagement-requests',

    // The lineup, the pages made for the acts on it, the logo wall and sponsors are four sections of
    // three guides. The Participants tab is where a reader starts, and Pages Created for Others
    // follows it on the same page.
    '/features/lineup' => 'creating-events#participants',

    // Free sign-ups first, paid tickets only sometimes.
    '/for-nonprofits' => 'tickets#registration',

    // Class packs and memberships.
    '/for-fitness-and-yoga' => 'subscriptions',

    // Online events: the event form's online link and its settings.
    '/for-webinars' => 'creating-events',
    '/for-online-classes' => 'creating-events',
    '/for-virtual-conferences' => 'creating-events',
    '/for-live-qa-sessions' => 'creating-events',
    '/for-live-concerts' => 'creating-events',

    // The page teaches the iframe, so the guide is the embed section.
    '/wordpress-event-calendar' => 'sharing#embed',

    // The anatomy of an event's page: the guide is the event form that fills it in.
    '/event-landing-page' => 'creating-events',

    // A calculator of what platforms take; the guide is connecting your own Stripe or PayPal, which
    // is where our side of the sum is paid.
    '/ticket-fee-calculator' => 'tickets#payment',
    // A tool for writing an agenda; the guide is the event form's Agenda tab, where one is published.
    '/event-agenda-maker' => 'creating-events#agenda',
    // A tool for add to calendar links; the guide is the Add to Calendar menu every event page has,
    // and the live calendar feed beside it.
    '/add-to-calendar-generator' => 'sharing#calendar-feeds',
    // A tool for planning who sits where; the guide is drawing a room that buyers pick seats from.
    '/seating-chart-maker' => 'allocated-seating#build',
    // A tool for making a flyer by hand; the guide is the graphic the app makes from a schedule's own events.
    '/event-flyer-maker' => 'event-graphics',
];
