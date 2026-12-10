<?php

/*
|--------------------------------------------------------------------------
| Open source event software, beside ours
|--------------------------------------------------------------------------
|
| The other projects /selfhost and /open-source compare Event Schedule with, so the two pages
| say the same thing. Every line was read on 2026-12-10 from the project's own website, docs or
| repository (its LICENSE file, composer.json / pyproject / package.json, the latest release
| and commit through the GitHub or Framagit API). The Hi.Events and Pretix lines agree with
| their comparison pages (resources/data/comparisons/). Change a line only after reading the
| project's own source again, and move `checked` with it.
|
| Prices here are the other projects' own, in the currency they publish, not ours.
|
| A row: name, url (the project's own site), path (our comparison page, or null), licence,
| stack (what a selfhosted copy runs on), tickets (paid ticket sales), hosted (what the project
| itself offers), focus (what it is for), pick (finishes "Pick it when ..."), short (the
| /selfhost table's three cells: licence, stack, tickets), card (one of the large cards on
| /open-source) and, for a card, the extra rows it shows.
|
*/

return [
    'checked' => '2026-12-10',

    'projects' => [
        [
            'name' => 'Hi.Events',
            'url' => 'https://hi.events',
            'path' => '/hi-events-alternative',
            'licence' => 'AGPL-3.0 with a term that keeps a "Powered by Hi.Events" link on every page and email; reserved seating, the box office and SSO need a paid licence key',
            'stack' => 'Laravel on PHP 8.3 or newer, PostgreSQL and Redis, with an all-in-one Docker image',
            'tickets' => 'Yes, through Stripe or offline payment',
            'hosted' => 'Hi.Events Cloud: no monthly fee, 1.25% + $0.60 a paid ticket',
            'focus' => 'Ticketing for concerts, conferences, festivals and classes',
            'pick' => 'you sell a few paid tickets a year and would rather pay per ticket than per month.',
            'short' => ['AGPL-3.0, with a paid licence for some features', 'PHP 8.3, PostgreSQL, Redis', 'Yes'],
            'card' => true,
            'rows' => [
                ['Credit on a selfhost', 'A "Powered by Hi.Events" link, removed by a paid licence from 249 EUR a year'],
            ],
        ],
        [
            'name' => 'Pretix',
            'url' => 'https://pretix.eu',
            'path' => '/pretix-alternative',
            'licence' => 'AGPL-3.0 with additional terms, among them a "built using pretix" link on every page; seating, the point of sale and some other plugins are paid Enterprise plugins',
            'stack' => 'Python and Django, PostgreSQL and Redis, with a Docker image as the documented small-scale route',
            'tickets' => 'Yes, its focus: Stripe, PayPal and bank transfer',
            'hosted' => 'pretix Hosted: no monthly fee, 2.5% of the ticket price, capped at 15 EUR a ticket',
            'focus' => 'Ticket shops for conferences, festivals and exhibitions',
            'pick' => 'the door needs a scanner that works offline, or a till at the counter.',
            'short' => ['AGPL-3.0, with paid plugins', 'Python, PostgreSQL, Redis', 'Yes'],
            'card' => true,
            'rows' => [
                ['Calendar sync', 'None'],
            ],
        ],
        [
            'name' => 'Attendize',
            'url' => 'https://www.attendize.com',
            'path' => null,
            'licence' => 'Attribution Assurance License, the same as ours; a paid white-label licence removes its credit',
            'stack' => 'Laravel 6 on PHP 7.3 and MySQL, both long past their end of life',
            'tickets' => 'Yes, through Stripe, PayPal or Coinbase',
            'hosted' => 'None',
            'focus' => 'Ticket selling and event management',
            'pick' => 'you already run it. Its last release, v2.8.0, came out in January 2023.',
            'short' => ['AAL', 'PHP 7.3, MySQL (no release since 2023)', 'Yes'],
            'card' => false,
        ],
        [
            'name' => 'Mobilizon',
            'url' => 'https://mobilizon.org',
            'path' => '/compare',
            'licence' => 'AGPL-3.0',
            'stack' => 'Elixir, PostgreSQL with PostGIS, with a Docker image',
            'tickets' => 'None: participation and place limits only',
            'hosted' => 'Instances run by others, federated over ActivityPub; maintained by Kaihuri since Framasoft handed it on',
            'focus' => 'Federated community and group events',
            'pick' => 'your community lives on the fediverse and nobody pays to come.',
            'short' => ['AGPL-3.0', 'Elixir, PostgreSQL', 'No'],
            'card' => true,
            'rows' => [
                ['Calendar sync', 'ICS and RSS feeds, one way'],
            ],
        ],
        [
            'name' => 'Gancio',
            'url' => 'https://gancio.org',
            'path' => null,
            'licence' => 'AGPL-3.0',
            'stack' => 'Node.js with SQLite, PostgreSQL or MariaDB, with a Docker image',
            'tickets' => 'None',
            'hosted' => 'None',
            'focus' => 'A shared agenda for a local community, with ActivityPub, RSS, ICS and embeds',
            'pick' => 'a town or a scene wants one shared, moderated agenda on the fediverse, with no tickets.',
            'short' => ['AGPL-3.0', 'Node.js, SQLite or PostgreSQL', 'No'],
            'card' => false,
        ],
        [
            'name' => 'Eventyay (Open Event)',
            'url' => 'https://github.com/fossasia/eventyay',
            'path' => null,
            'licence' => 'Apache-2.0; FOSSASIA archived the original Open Event server and frontend, whose last releases date from 2020',
            'stack' => 'Python and Django, PostgreSQL, Redis and Celery, with a Docker Compose setup',
            'tickets' => 'Yes, through a Stripe plugin or bank transfer',
            'hosted' => 'Not stated with prices',
            'focus' => 'Conferences: tickets, a call for papers, speakers, the schedule and video',
            'pick' => 'a conference needs its call for papers and speakers in the same system as its tickets.',
            'short' => ['Apache-2.0', 'Python, PostgreSQL, Redis', 'Yes'],
            'card' => false,
        ],
        [
            'name' => 'Indico',
            'url' => 'https://getindico.io',
            'path' => null,
            'licence' => 'MIT',
            'stack' => 'Python, PostgreSQL, Redis and Celery behind nginx',
            'tickets' => 'Registration fees through payment plugins (Stripe, PayPal and others)',
            'hosted' => 'Not stated',
            'focus' => 'Lectures, meetings, workshops and conferences, with room booking; built at CERN',
            'pick' => 'you run academic meetings with timetables, abstracts and room booking.',
            'short' => ['MIT', 'Python, PostgreSQL, Redis', 'Registration fees'],
            'card' => false,
        ],
        [
            'name' => 'The Events Calendar',
            'url' => 'https://wordpress.org/plugins/the-events-calendar/',
            'path' => '/compare',
            'licence' => 'GPLv2 or later',
            'stack' => 'A plugin inside your own WordPress site',
            'tickets' => 'Through the separate Event Tickets plugin, which adds a 2% fee unless you buy Event Tickets Plus',
            'hosted' => 'None: you run the WordPress site',
            'focus' => 'An events calendar for a WordPress site',
            'pick' => 'your website is WordPress and events should wear its theme.',
            'short' => ['GPLv2+', 'WordPress', 'Through a second plugin'],
            'card' => true,
            'rows' => [
                ['Calendar sync', 'Calendar export and one-way imports'],
            ],
        ],
    ],
];
