<?php

/*
 * The /songkick-alternative page: Songkick against Event Schedule.
 *
 * App\Services\Marketing\ComparisonData::for() requires this file from inside the class, so
 * self:: is ComparisonData (its plan figures and fee helpers). GenerateSitemapLastmod dates
 * the page by this file.
 */

// Songkick cells checked 2026-09-24 against songkick.com (/info/about, /info/privacy, /developer), tourbox.songkick.com,
// campaigns.songkick.com and support.songkick.com (Tourbox, ticket links, widget, venues and promoters, insights,
// campaigns, live streams). Songkick sells no tickets. Calendar sync and team roles were not verified and are left out.
return [
    'name' => 'Songkick',
    'key' => 'songkick',
    'slug' => 'songkick-alternative',
    'meta_title' => 'Songkick Alternative With Your Own Tickets | Event Schedule',
    'tagline' => 'A schedule page that takes registrations and sells its own tickets, for artists and venues alike.',
    'description' => 'Compare Event Schedule with Songkick: your own schedule page with free RSVPs and QR tickets, paid tickets on Pro, two-way calendar sync, and venue tools too.',
    'keywords' => 'songkick alternative, songkick tourbox alternative, tour dates widget, concert listings for artists, songkick competitor',
    'about' => 'Songkick is a concert discovery app and website that lists tour dates gathered from hundreds of sources and alerts fans when artists they track announce shows. Artist teams manage their dates with the Tourbox tool, and tickets are sold by outside vendors. Suno acquired Songkick from Warner Music Group in a deal announced in November 2025.',
    'competitor_strengths' => [
        'A large fan audience that gets alerts when the artists they track announce dates',
        'The free Tourbox tool, with a tour-date widget and partners such as Deezer, Bandcamp and SoundCloud',
        'Paid email campaigns to an artist\'s Songkick fans, and fan insights for bigger artists',
    ],
    'sections' => [
        'Pricing & Fees' => [
            ['Free plan', 'Yes (forever)', 'Yes (Tourbox for artists)', false],
            ['Paid plan price', plan_price(self::planPrice()).'/mo ('.self::trialDays().'-day free trial)', 'Free (paid email campaigns)', false],
            ['Platform fees', '0%', 'N/A (links to outside ticket sellers)', false],
        ],
        'Events & Ticketing' => [
            ['Ticketing', 'Yes (free RSVP, paid on Pro)', 'No (links to outside ticket sellers)', true],
            ['Online events', 'Yes (Free)', 'Yes (live stream listings)', false],
            ['Free event RSVP', 'Yes (Free)', 'No (fans mark Interested or Going)', true],
        ],
        'Integrations' => [
            ['Newsletters', 'Yes (Free)', 'Automatic fan alerts, paid campaigns', false],
        ],
        'Customization' => [
            ['Built-in analytics', 'Yes (Free)', 'Fan insights from 3,000 trackers', true],
        ],
        'Unique Features' => [
            ['Embeddable calendar', 'Yes (Free)', 'Yes (Tourbox widget)', false],
            ['Venue and promoter tools', 'Yes (venue and curator schedules)', 'No (Tourbox is for artist teams)', true],
        ],
        'Platform' => [
            ['REST API', 'Yes (Pro)', 'Paid licence, partners only', true],
            ['Open source', 'Yes', 'No', true],
            ['Selfhosting', 'Yes', 'No', true],
        ],
    ],
    'key_advantages' => [
        [
            'title' => 'Tickets on Your Own Page',
            'description' => 'Songkick links fans out to other ticket sellers. Event Schedule takes free registrations with QR tickets on every plan, and paid tickets on Pro with zero platform fees.',
            'icon' => 'ticket',
            'gradient' => 'from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30',
            'border' => 'border-emerald-200 dark:border-emerald-500/20',
            'icon_bg' => 'bg-emerald-100 dark:bg-emerald-500/20',
            'icon_color' => 'text-emerald-600 dark:text-emerald-400',
        ],
        [
            'title' => 'For Venues Too',
            'description' => 'Venue, event and curator schedules link to each other, so a show a venue lists can appear on the performer\'s schedule as well.',
            'icon' => 'globe',
            'gradient' => 'from-sky-50 to-cyan-50 dark:from-sky-900/30 dark:to-cyan-900/30',
            'border' => 'border-sky-200 dark:border-sky-500/20',
            'icon_bg' => 'bg-sky-100 dark:bg-sky-500/20',
            'icon_color' => 'text-sky-600 dark:text-sky-400',
        ],
        [
            'title' => 'Your Own Audience',
            'description' => 'People who sign up on your schedule get an email when you add dates, and you can write to them yourself from inside the app.',
            'icon' => 'mail',
            'gradient' => 'from-teal-50 to-emerald-50 dark:from-teal-900/30 dark:to-emerald-900/30',
            'border' => 'border-teal-200 dark:border-teal-500/20',
            'icon_bg' => 'bg-teal-100 dark:bg-teal-500/20',
            'icon_color' => 'text-teal-600 dark:text-teal-400',
        ],
        [
            'title' => 'Two-Way Calendar Sync',
            'description' => 'Google, Outlook and CalDAV sync both ways, free, so the dates in your calendar and on your page never disagree.',
            'icon' => 'calendar',
            'gradient' => 'from-blue-50 to-sky-50 dark:from-blue-900/30 dark:to-sky-900/30',
            'border' => 'border-blue-200 dark:border-blue-500/20',
            'icon_bg' => 'bg-blue-100 dark:bg-blue-500/20',
            'icon_color' => 'text-blue-600 dark:text-blue-400',
        ],
        [
            'title' => 'Event Graphics',
            'description' => 'Turn your upcoming dates into a shareable graphic for social media in one click, free.',
            'icon' => 'image',
            'gradient' => 'from-amber-50 to-yellow-50 dark:from-amber-900/30 dark:to-yellow-900/30',
            'border' => 'border-amber-200 dark:border-amber-500/20',
            'icon_bg' => 'bg-amber-100 dark:bg-amber-500/20',
            'icon_color' => 'text-amber-600 dark:text-amber-400',
        ],
        [
            'title' => 'Open Source',
            'description' => 'Read the code and selfhost it on your own server. Songkick is a hosted service only.',
            'icon' => 'code',
            'gradient' => 'from-cyan-50 to-sky-50 dark:from-cyan-900/30 dark:to-sky-900/30',
            'border' => 'border-cyan-200 dark:border-cyan-500/20',
            'icon_bg' => 'bg-cyan-100 dark:bg-cyan-500/20',
            'icon_color' => 'text-cyan-600 dark:text-cyan-400',
        ],
    ],
    'cross_links' => [
        ['name' => 'Bandsintown', 'route' => 'marketing.compare_bandsintown'],
        ['name' => 'DICE', 'route' => 'marketing.compare_dice'],
        ['name' => 'Facebook Events', 'route' => 'marketing.compare_facebook_events'],
    ],
    'why_choose' => [
        'summary' => 'Songkick is where fans learn that a date exists. Event Schedule is where the date lives: one page of your own that takes the guest list, sells the ticket on Pro, and is the same page wherever a fan found the link.',
        'points' => [
            'The ticket link in Tourbox can point to your own event page, so a fan who finds you there buys from you',
            'Free registration with a QR ticket, for guest-list nights and free shows',
            'A booking form on every event schedule, which venues and promoters use to ask you for a date, free',
            'Fans can post their videos and photos from a show to its page once you approve them',
            'A digest of your new dates goes to email subscribers by itself and is not counted against your newsletter allowance',
            'Paid tickets on Pro at '.plan_price(self::planPrice()).'/mo, with no platform fee on top of Stripe or PayPal',
        ],
    ],
    'switch_steps' => [
        ['title' => 'Start an event schedule', 'description' => 'Pick Event schedule when you create it. That type comes with the booking form, and every show on it can name the venue it is at.', 'doc' => 'getting-started#schedule-types'],
        ['title' => 'Copy your dates over', 'description' => 'Paste your tour dates as text, or upload the tour poster, into AI import, and check each show before it is saved.', 'doc' => 'ai-import#image-import'],
        ['title' => 'Name the venues', 'description' => 'A venue that is not on Event Schedule yet gets a schedule created for it, which the venue can claim by signing in with the address on it.', 'doc' => 'creating-events#claim'],
        ['title' => 'Point Tourbox at your pages', 'description' => 'Add each event page as the ticket link in Tourbox, and put the embeddable calendar on your own website beside the Tourbox widget or in its place.', 'doc' => 'sharing#embed-code'],
    ],
    'limits' => [
        ['tag' => 'No alerts network', 'title' => 'Nobody is tracking you here yet', 'text' => 'Songkick alerts fans about any artist they track, across its whole app. Here only the people who signed up on your schedule hear about a new date, so the list is the one you build.'],
        ['tag' => 'No streaming partners', 'title' => 'Your dates stay on your pages', 'text' => 'Tourbox sends dates on to partners such as Deezer, Bandcamp and SoundCloud, and Event Schedule has no such partners. Your dates reach fans through your schedule page, the embed on your website and the calendar feed they subscribe to.'],
        ['tag' => 'Your page only', 'title' => 'No data on fans elsewhere', 'text' => 'Songkick\'s fan insights draw on people who track an artist inside its app. The analytics here count the views of your own schedule and event pages and where those visitors came from, free, and know nothing about anyone who has not been there.'],
    ],
    'faq' => [
        ['question' => 'Does Songkick sell tickets?', 'answer' => 'No. Songkick lists dates from hundreds of sources and links fans to outside ticket sellers, so orders and refunds are handled by whoever sold the ticket. Event Schedule takes free registrations with QR tickets on every plan, and paid tickets on Pro with zero platform fees.'],
        ['question' => 'Can I use Event Schedule alongside Songkick?', 'answer' => 'Yes. Keep your Songkick listing for its fan alerts and add your Event Schedule event page as the ticket link in Tourbox, so fans who find a date there land on your own page. Paste your dates in and the AI parser fills in each show for you to check.'],
        ['question' => 'Can venues and promoters use Event Schedule?', 'answer' => 'Yes. Venues, performers and curators each get their own schedule, and a show a venue lists can appear on the performer\'s schedule too. Songkick\'s Tourbox is only for artist teams, and venues and promoters cannot add ticket links themselves.'],
        ['question' => 'How does Event Schedule pricing compare to Songkick?', 'answer' => 'Songkick is free for artists, with paid email campaigns to their fans. Event Schedule is free for listing dates, registrations and newsletters, and Pro is '.plan_price(self::planPrice()).'/mo for paid tickets with zero platform fees.'],
        ['question' => 'Can I put my tour dates on my website?', 'answer' => 'Yes. The embeddable calendar shows your upcoming dates on any website, free, and each date links to its own event page. Fans can also subscribe to your schedule\'s live calendar feed, so a moved date updates in their own calendar.'],
        ['question' => 'Will my fans be told when I add a date?', 'answer' => 'The ones who signed up on your schedule will. People who leave their email address get a digest of the new dates you publish, at most one every 72 hours, and fans who subscribe to the calendar feed see new dates in their own calendar. Nobody who has never visited your page is alerted.'],
        ['question' => 'Can a promoter or festival list several artists?', 'answer' => 'Yes. A curator schedule lists events from other schedules, and can take event and venue schedules as sources so every date they publish appears on it automatically. It is free on every plan, which suits a promoter running a season or a festival line-up.'],
    ],
];
