<x-marketing-layout :hp="true">
    <x-slot name="title">{{ __('messages.why_create_account_title') }} | Event Schedule</x-slot>
    <x-slot name="description">{{ __('messages.why_create_account_description') }}</x-slot>
    <x-slot name="breadcrumbTitle">{{ __('messages.why_create_account_title') }}</x-slot>

    <x-slot name="structuredData">
    <script type="application/ld+json" {!! nonce_attr() !!}>
    {
        "@context": "https://schema.org",
        "@type": "WebPage",
        "name": "Why Create an Account - Event Schedule",
        "description": "Most of Event Schedule works without signing in. An account is what puts your name on the record: follow schedules, keep every ticket in one place, own the events you submit, claim a page an organizer made for you, and publish a schedule of your own. Free, no card.",
        "url": "{{ url()->current() }}",
        "isPartOf": {
            "@type": "WebSite",
            "name": "Event Schedule",
            "url": "{{ config('app.url') }}"
        },
        "about": {
            "@type": "Thing",
            "name": "Event Schedule free account"
        },
        "mainEntity": {
            "@type": "ItemList",
            "name": "What an Event Schedule account adds",
            "itemListElement": [
                { "@type": "ListItem", "position": 1, "name": "Every schedule you follow, on one Following page" },
                { "@type": "ListItem", "position": 2, "name": "Every ticket and registration you bought, on one page" },
                { "@type": "ListItem", "position": 3, "name": "Events you submit are saved on a schedule of your own" },
                { "@type": "ListItem", "position": 4, "name": "An email when a schedule accepts or declines your event" },
                { "@type": "ListItem", "position": 5, "name": "A schedule of your own with its own address" },
                { "@type": "ListItem", "position": 6, "name": "A page an organizer created for you, claimed with the address on it" },
                { "@type": "ListItem", "position": 7, "name": "A team seat on somebody else's schedule" },
                { "@type": "ListItem", "position": 8, "name": "Two-factor sign-in, backup and restore, and account deletion" }
            ]
        }
    }
    </script>
    </x-slot>

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present,
         so no-JS visitors, crawlers, and reduced-motion users always see everything. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        /* ==============================================================
           Why-create-account "The Keyring" styles. An account is not a
           paywall and not a feature bundle: it is one ring that carries
           a different key for every door, and the page is literally a
           list of unlocks, so a set of distinct engraved key tags is the
           form the content already has.

           THE ARGUMENT AND THE METAPHOR ARE THE SAME SENTENCE. Most
           doors here need no key at all (checkout writes
           sales.user_id = null, a guest submission is saved on the
           SCHEDULE's own record). What the ring adds is ownership, so
           the page runs two materials against each other:
             - .es-key-blank  bare pale plate  = a door already open
             - .es-key-tag    engraved blue    = a key the account cuts
           Both are FIXED PHYSICAL OBJECTS: identical with .dark on and
           off, verified with --bands. Nothing inside a tag may use a
           `dark:` utility or a shared class that flips.

           COLOUR: the page keeps its inherited blue family, but NOT as
           the shared blue-to-sky-to-cyan chrome gradient - that belongs
           to the site chrome, so a page-level gradient heading would
           read as furniture. Instead one solid deep blue (#1749c4 light,
           #7db8f5 dark) plus the anodised plate (#1e3a8a). The plate is
           anodised-flat, deliberately NOT brushed: brushed steel as a
           material is /for-nightclubs' and this must not read as metal
           tooling.

           NEVER text-gray-500 here: #6b7280 measures only ~4.3 on this
           page's tinted #f4f6fa ground. Use .es-key-muted (6.96).

           BLADE RULE: no @supports probes in this block - a "#" hex
           inside a parenthesised at-rule condition breaks Blade
           compilation of every later parenthesised directive.
           ============================================================== */

        /* --- Ground and ink ------------------------------------------ */
        .es-key-page { background-color: #f4f6fa; color: #101722; }
        .dark .es-key-page { background-color: #0a0e15; color: #e7ecf3; }
        .es-key-ink { color: #101722; }
        .dark .es-key-ink { color: #e7ecf3; }
        .es-key-muted { color: #4a5568; }
        .dark .es-key-muted { color: #97a3b4; }
        .es-key-accent { color: #1749c4; }
        .dark .es-key-accent { color: #7db8f5; }
        /* Always-lit accent, for the bands that stay dark in both modes. */
        .es-key-lit { color: #8fc7fb; }
        .es-key-dim { color: #aab6c6; }

        /* --- Cards --------------------------------------------------- */
        .es-key-card {
            border: 1px solid rgba(16, 23, 34, 0.12);
            border-radius: 1rem;
            background-color: #ffffff;
        }
        .dark .es-key-card {
            border-color: rgba(231, 236, 243, 0.12);
            background-color: rgba(231, 236, 243, 0.045);
        }
        .es-key-band .es-key-card {
            border-color: rgba(231, 236, 243, 0.13);
            background-color: rgba(231, 236, 243, 0.05);
        }

        /* Hairline rules. These are page-local on purpose: an arbitrary
           `border-[rgba(...)]` utility that is not already in the built
           marketing CSS silently paints nothing, and no build may run. */
        .es-key-rule { border-color: rgba(16, 23, 34, 0.1); }
        .dark .es-key-rule { border-color: rgba(231, 236, 243, 0.11); }

        /* Dot-nav tooltip, so it does not borrow another page's tint. */
        .es-key-tip {
            border: 1px solid rgba(16, 23, 34, 0.12);
            background-color: #ffffff;
            color: #2b3648;
        }
        .dark .es-key-tip {
            border-color: rgba(231, 236, 243, 0.12);
            background-color: #141a24;
            color: #d2d9e3;
        }

        /* --- Fixed-dark band ---------------------------------------- */
        .es-key-band {
            background-color: #0c1220;
            background-image: radial-gradient(125% 105% at 50% 0%, #16203a 0%, #0e1526 55%, #070b13 100%);
            box-shadow: inset 0 0 90px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(231, 236, 243, 0.05);
        }
        /* Shared classes that flip with the colour mode inside a band. */
        .es-key-band .grid-overlay {
            background-image:
                linear-gradient(rgba(231, 236, 243, 0.05) 1px, transparent 1px),
                linear-gradient(90deg, rgba(231, 236, 243, 0.05) 1px, transparent 1px);
        }
        .es-key-band .animate-shimmer {
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.15), transparent);
            background-size: 200% 100%;
        }
        .es-key-band .es-claim:focus-within {
            border-color: rgba(143, 199, 251, 0.78);
            box-shadow: 0 0 0 4px rgba(143, 199, 251, 0.22);
        }

        /* --- THE KEY TAG. A fixed physical object: anodised blue plate,
               punched hole, engraved lettering. Identical in both colour
               modes, so every value here is mode-independent. --------- */
        .es-key-tag {
            position: relative;
            display: inline-flex;
            flex-direction: column;
            justify-content: center;
            gap: 0.1rem;
            padding: 0.5rem 0.85rem 0.5rem 1.75rem;
            border: 1px solid rgba(255, 255, 255, 0.22);
            border-radius: 0.45rem;
            background-color: #1e3a8a;
            background-image: linear-gradient(180deg, rgba(255, 255, 255, 0.15) 0%, rgba(255, 255, 255, 0) 44%, rgba(0, 0, 0, 0.2) 100%);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2), 0 7px 16px -10px rgba(4, 10, 26, 0.85);
            color: #ffffff;
        }
        /* The punched hole. Geometry, not an illustration. */
        .es-key-tag::before {
            content: "";
            position: absolute;
            inset-inline-start: 0.6rem;
            top: 50%;
            margin-top: -0.23rem;
            width: 0.46rem;
            height: 0.46rem;
            border-radius: 9999px;
            background-color: #0a1024;
            box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.3), inset 0 1px 1px rgba(0, 0, 0, 0.6);
        }
        .es-key-tag-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.6rem;
            font-weight: 700;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #bcd3f2;
        }
        .es-key-tag-name {
            font-size: 0.84rem;
            font-weight: 700;
            letter-spacing: 0.01em;
            line-height: 1.2;
            color: #ffffff;
            text-shadow: 0 1px 0 rgba(0, 0, 0, 0.4);
        }

        /* A BLANK plate: no engraving, because the door needs no key.
           Also fixed in both modes. */
        .es-key-blank {
            border-color: rgba(23, 32, 48, 0.24);
            background-color: #cfd7e4;
            background-image: linear-gradient(180deg, rgba(255, 255, 255, 0.6) 0%, rgba(255, 255, 255, 0) 46%, rgba(23, 32, 48, 0.15) 100%);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.65), 0 7px 16px -10px rgba(4, 10, 26, 0.5);
            color: #1b2434;
        }
        .es-key-blank::before {
            background-color: #a7b3c6;
            box-shadow: 0 0 0 1px rgba(23, 32, 48, 0.3), inset 0 1px 1px rgba(23, 32, 48, 0.35);
        }
        .es-key-blank .es-key-tag-code { color: #41506a; }
        .es-key-blank .es-key-tag-name { color: #1b2434; text-shadow: 0 1px 0 rgba(255, 255, 255, 0.6); }

        /* Section mark: the same tag, engraved with a number. */
        .es-key-mark {
            flex-direction: row;
            align-items: center;
            padding: 0.3rem 0.75rem 0.3rem 1.6rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.76rem;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-shadow: 0 1px 0 rgba(0, 0, 0, 0.4);
        }
        /* A blank mark is engraved into a pale plate, so its relief runs the
           other way. Compound selector, so it beats .es-key-mark above. */
        .es-key-blank.es-key-mark { text-shadow: 0 1px 0 rgba(255, 255, 255, 0.6); }

        /* --- THE RING. An ellipse of nickel with the tags hung off it.
               Abstract geometry, identical in both modes so the object
               stays the same object. --------------------------------- */
        .es-key-ring { position: relative; padding-inline-start: 2.9rem; }
        .es-key-ring::before {
            content: "";
            position: absolute;
            inset-inline-start: 0.1rem;
            top: 0.9rem;
            bottom: 0.9rem;
            width: 3.1rem;
            border: 2px solid #93a1b5;
            border-radius: 9999px;
            background-image: linear-gradient(105deg, rgba(255, 255, 255, 0.32) 0%, rgba(255, 255, 255, 0) 46%, rgba(20, 28, 44, 0.18) 100%);
        }
        .es-key-hang {
            position: relative;
            display: flex;
            transform-origin: left center;
            animation: es-key-swing 7s ease-in-out infinite;
        }
        .es-key-hang + .es-key-hang { margin-top: 0.5rem; }
        .es-key-hang:nth-child(2) { animation-delay: -1.4s; margin-inline-start: 1rem; }
        .es-key-hang:nth-child(3) { animation-delay: -2.8s; }
        .es-key-hang:nth-child(4) { animation-delay: -4.2s; margin-inline-start: 1rem; }
        .es-key-hang:nth-child(5) { animation-delay: -5.6s; }
        @keyframes es-key-swing {
            0%, 100% { transform: rotate(-0.55deg); }
            50% { transform: rotate(0.65deg); }
        }

        /* --- Eyebrow / labels --------------------------------------- */
        .es-key-tagline {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.26em;
            text-transform: uppercase;
            color: #4a5568;
        }
        .dark .es-key-tagline { color: #97a3b4; }
        .es-key-band .es-key-tagline { color: #8fc7fb; }

        /* --- Plan pills --------------------------------------------- */
        .es-key-plan {
            display: inline-flex;
            align-items: center;
            flex: none;
            padding: 0.1rem 0.45rem;
            border: 1px solid rgba(23, 73, 196, 0.42);
            border-radius: 0.25rem;
            font-size: 0.6rem;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #1749c4;
        }
        .dark .es-key-plan { border-color: rgba(125, 184, 245, 0.45); color: #7db8f5; }
        /* No plan pill ever renders inside a fixed-dark band on this page: the
           bands carry the "no key needed" and finale arguments, neither of which
           is plan-tiered. A .es-key-band override here would paint nothing. */
        .es-key-plan-pro { border-color: rgba(16, 23, 34, 0.35); color: #101722; }
        .dark .es-key-plan-pro { border-color: rgba(231, 236, 243, 0.38); color: #e7ecf3; }

        /* --- The duplex ledger: one action, two records -------------- */
        .es-key-table { border-collapse: collapse; width: 100%; }
        .es-key-table th,
        .es-key-table td {
            border-top: 1px solid rgba(16, 23, 34, 0.1);
            vertical-align: top;
        }
        .dark .es-key-table th,
        .dark .es-key-table td { border-top-color: rgba(231, 236, 243, 0.1); }
        .es-key-table thead th { border-top: 0; }
        /* The signed-in column is tinted, so the duplex reads as two
           records rather than as a feature checklist. */
        .es-key-col-in { background-color: rgba(23, 73, 196, 0.05); }
        .dark .es-key-col-in { background-color: rgba(125, 184, 245, 0.07); }
        .es-key-col-rule { border-inline-start: 1px solid rgba(23, 73, 196, 0.28); }
        .dark .es-key-col-rule { border-inline-start-color: rgba(125, 184, 245, 0.32); }

        /* --- Chips -------------------------------------------------- */
        .es-key-chip {
            display: inline-flex;
            align-items: center;
            white-space: nowrap;
            padding: 0.3rem 0.75rem;
            border: 1px solid rgba(16, 23, 34, 0.14);
            border-radius: 9999px;
            background-color: rgba(255, 255, 255, 0.7);
            color: #41506a;
            font-size: 0.74rem;
            font-weight: 600;
            letter-spacing: 0.05em;
        }
        .dark .es-key-chip {
            border-color: rgba(231, 236, 243, 0.16);
            background-color: rgba(231, 236, 243, 0.05);
            color: #aab6c6;
        }

        /* --- Links and buttons -------------------------------------- */
        .es-key-link { color: #1749c4; }
        .es-key-link:hover { color: #101722; }
        .dark .es-key-link { color: #7db8f5; }
        .dark .es-key-link:hover { color: #e7ecf3; }
        .es-key-band .es-key-link { color: #8fc7fb; }
        .es-key-band .es-key-link:hover { color: #ffffff; }

        .es-key-btn {
            background-color: #1749c4;
            color: #ffffff;
            box-shadow: 0 18px 36px -14px rgba(23, 73, 196, 0.55);
        }
        .es-key-btn:hover {
            background-color: #12379a;
            box-shadow: 0 22px 44px -14px rgba(23, 73, 196, 0.65);
        }
        .dark .es-key-btn { background-color: #7db8f5; color: #08111f; }
        .dark .es-key-btn:hover { background-color: #a3cefa; color: #08111f; }
        .es-key-band .es-key-btn { background-color: #7db8f5; color: #08111f; }
        .es-key-band .es-key-btn:hover { background-color: #a3cefa; }

        .es-key-ghost {
            border: 1px solid rgba(16, 23, 34, 0.16);
            background-color: rgba(255, 255, 255, 0.72);
            color: #101722;
        }
        .es-key-ghost:hover { border-color: rgba(23, 73, 196, 0.5); }
        .dark .es-key-ghost {
            border-color: rgba(231, 236, 243, 0.16);
            background-color: rgba(231, 236, 243, 0.05);
            color: #e7ecf3;
        }
        .dark .es-key-ghost:hover { border-color: rgba(125, 184, 245, 0.5); }

        /* --- Hover treatment shared by FAQ and related cards -------- */
        .es-key-hover:hover { border-color: rgba(23, 73, 196, 0.45); }
        .dark .es-key-hover:hover { border-color: rgba(125, 184, 245, 0.45); }
        .es-key-hover:hover .es-key-hover-title{ color: #1749c4; }
        .dark .es-key-hover:hover .es-key-hover-title{ color: #7db8f5; }

        /* --- Shared-system recolors (brand blue chrome by default) --- */
        .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(23, 73, 196, 0.13), transparent 60%);
        }
        .dark .es-hero .es-spot {
            background: radial-gradient(560px circle at var(--mx, 50%) var(--my, 40%), rgba(125, 184, 245, 0.13), transparent 60%);
        }
        .es-dot:hover .es-dot-pip { background-color: rgba(23, 73, 196, 0.62); }
        .dark .es-dot:hover .es-dot-pip { background-color: rgba(125, 184, 245, 0.62); }
        .es-dot.is-active .es-dot-pip { background: #1749c4; }
        .dark .es-dot.is-active .es-dot-pip { background: #7db8f5; }

        /* --- Focus rings. No border-radius here: setting it changes the
               element's own shape on focus. Outlines already follow it. */
        #es-key-page a:focus-visible,
        #es-key-page summary:focus-visible,
        #es-key-page button:focus-visible,
        #es-key-page input:focus-visible {
            outline: 2px solid #1749c4;
            outline-offset: 3px;
        }
        .dark #es-key-page a:focus-visible,
        .dark #es-key-page summary:focus-visible,
        .dark #es-key-page button:focus-visible,
        .dark #es-key-page input:focus-visible {
            outline-color: #7db8f5;
        }
        .es-key-band a:focus-visible,
        .es-key-band summary:focus-visible,
        .es-key-band button:focus-visible,
        .es-key-band input:focus-visible {
            outline-color: #8fc7fb !important;
        }

        @media (prefers-reduced-motion: reduce) {
            .es-key-hang { animation: none !important; transform: none !important; }
        }

        /* On a phone the page's own object (the thing in the hero's second column) sat below
           the first screen, so every page opened on the same pill, headline, paragraph and two
           buttons. A little less air, a headline one step down and a 16px lede bring its top
           into view. Phones only; nothing changes from 640px up. */
        @media (max-width: 639.98px) {
            #top { padding-top: 2.5rem; }
            #top h1 { font-size: 2.125rem; margin-bottom: 1.25rem; }
            #top h1 > :first-child { margin-bottom: 1.25rem; }
            #top h1 + p { font-size: 1rem; line-height: 1.5rem; margin-bottom: 1.5rem; }
            #top div:has(> div > h1) { gap: 2rem; }
        }
    </style>

    @php
        // The five tags on the hero ring. Each is a real door: the code is the
        // surface it opens, the name is what the account does there.
        $ringTags = [
            ['Follow', 'Follow a schedule'],
            ['Tickets', 'Every ticket you bought'],
            ['Submit', 'Events you sent in'],
            ['Publish', 'A schedule of your own'],
            ['Team', 'A seat on somebody else\'s'],
        ];

        // The duplex ledger. Same action, two records.
        $ledger = [
            [
                'Buy a ticket',
                'Confirmed by email. The order is filed under your email address with no account attached, so for now it lives in that email. Sign up later with the same address and it moves onto your Tickets page.',
                'The same order, listed on your Tickets page with everything else you have bought, upcoming and past.',
            ],
            [
                'Register for a free event',
                'Registered, confirmed by email, and counted against the capacity for that date.',
                'Registered, and it joins the same list as your tickets.',
            ],
            [
                'Submit an event',
                'Saved on the schedule you sent it to. It is their record from that moment on.',
                'Saved on a schedule of your own and linked to theirs, so it shows on both pages once they accept it.',
            ],
            [
                'Hear the verdict',
                'Nothing comes back to you. There is no address to write to.',
                'An email when the schedule accepts it, and an email when it declines it.',
            ],
            [
                'Fix a detail later',
                'Ask the schedule to change it for you.',
                'Open the event and change it yourself. It is your record.',
            ],
            [
                'Vote in a poll',
                'Not available. A vote is a record too, so the poll asks you to sign in before it counts one.',
                'Counted once, against your account. Polls are a Pro feature for the schedule running them.',
            ],
            [
                // Hosted: a signed-out Follow opens the subscribe form (action-buttons.blade.php), and
                // confirming it runs RoleSubscriberController::linkAccount(). A signed-in Follow
                // (RoleController::follow) writes the pivot only, with no subscriber row.
                'Follow a schedule',
                'Follow opens a short form for your name and email address instead. Confirm the link it sends and you are following, on an account set up for you, and on the new-event digest as well.',
                'Following at once: on your ring, listed on your Following page, and one click to unfollow. The digest is a separate choice, made in the sign-up panel.',
            ],
            [
                // role/show-guest-unclaimed.blade.php (noindex), RoleController::claimStart/claimConfirm,
                // AccountClaims::claimSchedule() + preserveExistingListers(), RoleController::claimNotMeSubmit().
                'Claim a page made for you',
                'The page says who created it and that it has not been claimed, and it stays out of search engines. Claim this page asks you to sign in or sign up first.',
                'Signed in with the address on it, confirming makes the page yours, and the schedules that listed you keep listing you. This is not me takes it down instead.',
            ],
        ];

        // Free-plan tools that come with a schedule of your own.
        $freeTools = [
            outlook_sync_enabled() ? 'Google, Outlook and CalDAV sync' : 'Google and CalDAV sync',
            'Built-in analytics',
            'Embeddable calendar',
            'Sub-schedules',
            'Recurring events',
            'Free registration and capacity',
            'iCal downloads',
            'Event cloning',
            'Backup and restore',
        ];

        // Door by door: does this need an account? Each answer is the code's, not a policy.
        // Checkout + RSVP: TicketController (sales.user_id null when signed out; the Create Account
        // box is hosted and not in embeds), AccountClaims::claimSalesByEmail() on sign-up. Fan content:
        // EventController::submitComment() + fan_content_require_account. Polls: docs
        // creating-events "Sign in required". Carpool: CarpoolController::storeOffer() aborts
        // signed out. Appointments and the waitlist validate a name and an email only.
        $doors = [
            ['Buy a ticket', 'No', 'A name and an email address. The ticket and its QR code arrive by email, and the order moves onto your Tickets page if you later sign up with that address.'],
            ['Register for a free event', 'No', 'The same as a ticket: a name and an email, a confirmation with a QR code, and a link to your ticket page, where you can cancel your place yourself.'],
            ['Join the waitlist for a full date', 'No', 'A name and an email address, and you are told when a spot becomes available.'],
            ['Hear when tickets go on sale', 'No', 'An email address only, on events whose organizer has switched on the "Notify me" card.'],
            ['Put the schedule in your calendar app', 'No', 'Subscribe to its calendar feed, offered in the schedule\'s sign-up panel and in the Add to Calendar menu of many event pages. No address is asked for, and a moved date updates itself.'],
            ['Get new events by email', 'No', 'Give a name and an email in the sign-up panel and confirm the link it sends. Confirming usually sets up a passwordless account for you as well, which you are free to ignore.'],
            ['Follow a schedule', 'Made for you', 'Signed in, it is one click. Signed out on eventschedule.com, Follow asks for a name and an email, and confirming it sets up the account, already following.'],
            ['Comment, or share a photo or video', 'Depends', 'By default a name and an email, and the email is never shown publicly. A schedule can turn on Require an account for its fan content.'],
            ['Book an appointment', 'No', 'A name and an email address on the booking page, and the confirmation comes by email.'],
            ['Send an event to a schedule', 'Depends', 'Each schedule decides with its Require Account switch, which is on by default for Curator schedules and off for Venue schedules. An event schedule never asks: its requests come through the Booking Form with a name and an email.'],
            ['Vote in a poll', 'Yes', 'A vote counts once per person, and the account is how it knows.'],
            ['Offer or ask for a lift', 'Yes', 'Carpool offers and seat requests are made from an account, so a driver knows who is asking.'],
            ['Publish a schedule of your own', 'Yes', 'Free, with no card. Where the free plan stops is set out further down this page.'],
            ['Help run somebody else\'s schedule', 'Yes', 'An owner or admin adds you by name and email address, on a schedule with the Enterprise plan, and it appears on your account.'],
        ];
        // Where the free plan stops, for somebody who publishes. Units copied from docs/FEATURES.md
        // (newsletter limits count recipients; ScheduleLimits::newsletterLimit() is null with email settings).
        $freeLimits = [
            ['Events', 'Unlimited', 'No cap on events. One account can own up to 50 schedules on eventschedule.com.'],
            ['Free sign-ups and free tickets', 'Unlimited', 'Every plan takes unlimited registrations. Putting a price on a ticket is what needs Pro.'],
            ['Door scanning', 'Every ticket', 'Scanning QR codes with a phone is free. The live check-in dashboard is Pro.'],
            ['Newsletters', '10 emails a month', 'Each recipient counts as one email: 100 a month on Pro and 1,000 on Enterprise, and no limit once the schedule sends through its own email settings, which any plan can set up.'],
            ['AI import', '50 AI requests a day', 'Per schedule, the same on Pro. Enterprise has 100 a day, and a calendar feed link uses none.'],
            ['Fan photos', '25 per schedule', 'Pro removes the cap and adds a download of every photo at once.'],
            ['Appointment types', '1, and free', 'Pro adds more types, a price on a booking and the advanced scheduling rules.'],
            ['Team', 'Just you', 'Adding anyone else to a schedule is Enterprise, up to five members in all on eventschedule.com.'],
        ];

        $faqs = [
            [
                'q' => 'Do I need an account to buy a ticket?',
                'a' => 'No. Checkout asks for a name and an email, and the ticket and its QR code arrive by email. What signing in first changes is where the order lives afterwards: it appears on your Tickets page along with everything else you have bought, upcoming and past, rather than only in that one email. On eventschedule.com the checkout also has a Create Account box that sets a password as you buy, and an order bought without one is not lost: sign up later with the same email address and it moves onto your Tickets page.',
            ],
            [
                'q' => 'Do I need an account to RSVP to a free event?',
                'a' => 'No. Registering for a free event asks for a name and an email address, the same as buying a ticket. You get a confirmation email with a QR code for the door and a calendar invite, and the ticket page it links to lets you cancel your place yourself, which frees it for somebody else. If the date is full, you can join its waitlist with a name and an email too.',
            ],
            [
                'q' => 'I bought tickets before I had an account. Can I see them all in one place?',
                'a' => 'Yes. Orders made signed out are kept under the email address you used. Sign up with that same address, confirm it, and those orders move onto your Tickets page beside everything you buy afterwards. An order made with a different address stays with that address, so it pays to use one email for tickets.',
            ],
            [
                'q' => 'What can I only do with an account?',
                'a' => 'Vote in an event poll, offer or ask for a seat in a carpool, publish a schedule of your own and help run somebody else\'s. Two more depend on the schedule: sending it an event (Curator schedules ask for an account by default, Venue schedules do not, and an event schedule\'s Booking Form never does) and posting comments, photos or videos (allowed with a name and an email unless the schedule turns on Require an account). Buying, registering, joining a waitlist, booking an appointment and subscribing to a calendar never need one.',
            ],
            [
                'q' => 'Is the free plan a trial?',
                'a' => 'No. The free plan has no end date and takes no card, and you can publish unlimited events on it. The only trial is the '.config('app.trial_days').'-day free trial when you first subscribe a schedule to Pro or Enterprise, one per account: a card is saved and not charged until it ends. You can start it from the schedule\'s plan page, or from the event editor when you first put a price on a ticket.',
            ],
            [
                'q' => 'Do I need an account to hear when tickets go on sale?',
                'a' => 'No. Where the organizer offers it on the event page, "Tell me when tickets go on sale" takes an email address and nothing else. You hear once when tickets go on sale, once if it is cancelled and once shortly before it starts, and you get any notice the organizer sends if the date or venue changes. It is about that one date, it creates no account and it is not a subscription to the schedule, and the unsubscribe link in any of those emails deletes the address.',
            ],
            [
                'q' => 'Does an account cost anything?',
                'a' => 'No. The account is free and asks for no card. What costs money is a schedule you run, once you want more than the free plan: the free plan takes unlimited free registrations and scans the QR code on every ticket at the door, Pro at '.plan_price($proMonthly).' a month is what lets a ticket carry a price and adds the live check-in dashboard, custom fields and a ticket waitlist, and Enterprise at '.plan_price($entMonthly).' a month adds multiple team members and custom domains. Event Schedule charges zero platform fees on ticket sales on every plan, the free one included, so past the payment processor the money is yours.',
            ],
            [
                'q' => 'What actually changes when I submit an event signed in?',
                'a' => 'Whose record it is. Signed out, the event is saved on the schedule you sent it to, so they own it and they are the only ones who can edit it. Signed in, it is saved on a schedule of your own and linked to theirs, so it appears on both pages once they accept, you can edit it yourself, and you get an email whether they accept it or decline it.',
            ],
            [
                'q' => 'Will following a schedule fill my inbox?',
                'a' => 'No, and it is worth knowing why, because the two ways to follow land you on different lists. Pressing Follow while signed in makes you an ACCOUNT FOLLOWER: it puts the schedule on your Following page and lets that schedule include you when somebody there writes a newsletter, capped at 10 emails a month on the free plan, 100 on Pro and 1,000 on Enterprise, each recipient counting as one. The sign-up panel on a schedule page, which is also what Follow opens when you are signed out, asks for a name and an email address, and confirming it does two things: it sets up an account that follows the schedule, and it adds a short digest when new events are published, at most one every three days. Nothing fires at an account follower who has not also confirmed an address there.',
            ],
            [
                'q' => 'Can I have an account without creating a schedule?',
                'a' => 'Yes. Following schedules and keeping your tickets in one place need nothing else. A schedule is what you add when you want a page of your own to publish from, and you can add it months later.',
            ],
            [
                'q' => 'Somebody already made a page with my name on it. How do I claim it?',
                'a' => 'Sign in with the email address on the page, or sign up with it, and press Claim this page. Pages like that are made when an organizer lists a performer or venue who is not on Event Schedule yet: the page says who created it and that you have not claimed it, and it stays out of search engines until you do. Claiming makes you the owner, and the schedules that already listed you keep listing you. If the page is not you, This is not me takes it down at once when you are signed in with that address, and is recorded for review from any other account.',
            ],
            [
                'q' => 'Can one account run more than one schedule?',
                'a' => 'Yes, and they share one login. A schedule somebody else runs can also add you to theirs as an admin, who can edit it, or as a viewer, who can only look, and that lands on the same account. Adding more than one team member is an Enterprise feature for the schedule doing the inviting, capped at five.',
            ],
            [
                'q' => 'How do I get rid of it?',
                'a' => 'Your settings page has a delete option that removes the account outright, on one screen rather than through a support request. Before that, backup and restore lets you export a schedule with or without its images, so you can take the data with you.',
            ],
        ];

        $dotSections = [
            ['top', 'The ring'],
            ['ledger', 'Two records'],
            ['doors', 'Door by door'],
            ['keys', 'The keys'],
            ['free-plan', 'Where free stops'],
            ['faq', 'Questions'],
            ['claim', 'Claim a name'],
        ];
    @endphp

    <div id="es-key-page" class="es-key-page">

    <!-- ============================================================ -->
    <!-- 1. Hero: the ring                                            -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero noise relative flex min-h-[calc(88svh-4rem)] scroll-mt-24 items-center overflow-hidden py-16">
        <div class="absolute inset-0" aria-hidden="true">
            <div class="es-aurora es-aurora-1" style="background: radial-gradient(circle at 30% 30%, rgba(23, 73, 196, 0.24), rgba(23, 73, 196, 0) 65%);"></div>
            <div class="es-aurora es-aurora-2" style="background: radial-gradient(circle at 70% 40%, rgba(125, 184, 245, 0.16), rgba(125, 184, 245, 0) 65%);"></div>
            <div class="es-spot absolute inset-0"></div>
            <div class="grid-pattern absolute inset-0 bg-[size:60px_60px] [mask-image:radial-gradient(ellipse_75%_65%_at_50%_40%,black_25%,transparent_75%)]"></div>
        </div>

        <div class="relative z-10 mx-auto w-full max-w-6xl px-4 sm:px-6 lg:px-8">
            <div class="grid items-center gap-14 lg:grid-cols-[1.05fr_1fr]">
                <div>
                    <h1 class="es-balance es-key-ink mb-8 text-[2.4rem] font-black leading-[1.05] tracking-tight sm:text-6xl">
                        <x-marketing.hero-eyebrow class="es-fade-up es-d-1 glass inline-flex items-center gap-3 rounded-full px-5 py-2.5 mb-8">
                            <svg aria-hidden="true" class="es-key-accent h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <span class="es-key-muted text-sm font-medium tracking-wide">{{ __('messages.why_create_account_hero_badge') }} &middot; no card</span>
                        </x-marketing.hero-eyebrow>
                        <span class="es-mask"><span class="es-mask-line">Most of this is already</span></span>
                        <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="es-key-accent">unlocked.</span></span></span>
                    </h1>

                    <p class="es-fade-up es-d-2 es-key-muted mb-10 max-w-xl text-lg sm:text-xl">
                        You can read a schedule, buy a ticket, register for a free night, ask to hear when tickets go on sale where the organizer offers it, and often submit an event without signing in to anything. What an account adds is ownership: your name on the record, the record in one place, and the right to change it later.
                    </p>

                    <div class="es-fade-up es-d-3 flex flex-col items-start gap-4 sm:flex-row">
                        <a href="#ledger" class="es-key-ghost group inline-flex items-center justify-center gap-2 rounded-2xl px-7 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
                            See both records
                            <svg aria-hidden="true" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3" /></svg>
                        </a>
                        <a href="{{ app_url('/sign_up') }}" class="es-key-btn group inline-flex items-center justify-center gap-2 rounded-2xl px-8 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            {{ __('messages.why_create_account_cta') }}
                            <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- The ring itself: one loop, five engraved tags. -->
                <div class="es-fade-up es-d-4" data-reveal>
                    <div class="es-key-card p-6 sm:p-7">
                        <p class="es-key-tagline mb-1">One login</p>
                        <h2 class="es-key-ink mb-5 text-lg font-bold">A different key for each door</h2>

                        {{-- The ring geometry is decorative (a ::before ellipse, never announced),
                             but the five tag NAMES are the hero's only content list, so they stay
                             in the accessibility tree. Only the engraved key numbers are hidden. --}}
                        <div class="es-key-ring">
                            @foreach ($ringTags as $ringIndex => [$tagCode, $tagName])
                                <div class="es-key-hang">
                                    <div class="es-key-tag">
                                        <span class="es-key-tag-code" aria-hidden="true">{{ str_pad($ringIndex + 1, 2, '0', STR_PAD_LEFT) }} &middot; {{ $tagCode }}</span>
                                        <span class="es-key-tag-name">{{ $tagName }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <p class="es-key-muted mt-6 es-key-rule border-t pt-4 text-xs">
                            Five keys, and not one of them costs anything. Everything on this ring is on the free plan.
                        </p>
                    </div>
                </div>
            </div>

            <!-- What the ring reaches -->
            <div class="es-fade-up es-d-4 mx-auto mt-14 max-w-3xl">
                <div class="es-marquee-mask">
                    <div class="es-marquee" data-marquee="1">
                        <div class="es-marquee-track">
                            @for ($chipCopy = 0; $chipCopy < 2; $chipCopy++)
                                @foreach (['Following', 'Tickets', 'Submissions', 'Your own schedule', 'Sub-schedules', 'Calendar sync', 'Analytics', 'Embed', 'Newsletters', 'Team seat', 'Backups', 'Two-factor'] as $chip)
                                    <span @if ($chipCopy === 1) aria-hidden="true" @endif class="es-key-chip">{{ $chip }}</span>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. The duplex ledger: one action, two records               -->
    <!-- ============================================================ -->
    <section id="ledger" class="scroll-mt-24 py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <span class="es-key-tag es-key-mark mb-6" data-reveal aria-hidden="true">02</span>
                <p class="es-key-tagline mb-4" data-reveal style="--reveal-delay: 0.05s;">The same action, twice</p>
                <h2 class="es-balance es-key-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    One action. <span class="es-key-accent">Two records.</span>
                </h2>
                <p class="es-key-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Almost nothing here is about permission. It is about whose record the thing becomes, and that is the whole argument for a key.
                </p>
            </div>

            <div class="es-key-card overflow-x-auto p-4 sm:p-6" data-reveal="panel">
                <table class="es-key-table text-left">
                    <caption class="sr-only">The same {{ \Illuminate\Support\Number::spell(count($ledger)) }} actions performed signed out and signed in, and the record each one leaves</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="es-key-tagline pb-3 pe-3 font-bold">Action</th>
                            <th scope="col" class="es-key-tagline pb-3 pe-3 font-bold">Signed out</th>
                            <th scope="col" class="es-key-tagline es-key-col-in es-key-col-rule px-3 pb-3 font-bold">Signed in</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ledger as [$actName, $actOut, $actIn])
                            <tr>
                                <th scope="row" class="es-key-ink py-4 pe-3 text-sm font-bold">{{ $actName }}</th>
                                <td class="es-key-muted py-4 pe-3 text-sm leading-relaxed">{{ $actOut }}</td>
                                <td class="es-key-ink es-key-col-in es-key-col-rule px-3 py-4 text-sm leading-relaxed">{{ $actIn }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="es-key-muted mx-auto mt-6 max-w-3xl text-center text-sm" data-reveal>
                Charging for a ticket is a Pro feature for the schedule doing the selling; free registration is not, on any plan. Buying a ticket, with or without an account, is free, and Event Schedule takes no cut of the sale either way.
            </p>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. Door by door: do I need an account for this?              -->
    <!-- ============================================================ -->
    <section id="doors" class="es-key-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <span class="es-key-tag es-key-mark mb-6" data-reveal aria-hidden="true">03</span>
                <p class="es-key-tagline mb-4" data-reveal style="--reveal-delay: 0.05s;">Door by door</p>
                <h2 class="es-balance es-key-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Do I need an account <span class="es-key-accent">for this?</span>
                </h2>
                <p class="es-key-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    The short answers, for everything a visitor can do on a schedule or an event page. Most need an email address and nothing more; four need an account, and two are up to the schedule.
                </p>
            </div>

            <div class="es-key-card overflow-x-auto p-4 sm:p-6" data-reveal="panel">
                <table class="es-key-table text-left">
                    <caption class="sr-only">Things a visitor can do, whether each one needs an account, and what it asks for instead</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="es-key-tagline pb-3 pe-3 font-bold">To do this</th>
                            <th scope="col" class="es-key-tagline pb-3 pe-3 font-bold">Account?</th>
                            <th scope="col" class="es-key-tagline pb-3 font-bold">What it takes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($doors as [$doorAct, $doorNeeds, $doorHow])
                            <tr>
                                <th scope="row" class="es-key-ink py-4 pe-3 text-sm font-bold">{{ $doorAct }}</th>
                                <td class="{{ $doorNeeds === 'Yes' ? 'es-key-ink' : 'es-key-accent' }} whitespace-nowrap py-4 pe-3 text-sm font-bold">{{ $doorNeeds }}</td>
                                <td class="es-key-muted py-4 text-sm leading-relaxed">{{ $doorHow }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-8 grid grid-cols-1 gap-4 md:grid-cols-2">
                <div class="es-key-card flex flex-col p-6" data-reveal="panel">
                    <h3 class="es-key-ink mb-3 text-lg font-bold">Bought before you had an account?</h3>
                    <p class="es-key-muted text-sm leading-relaxed">
                        Nothing is lost. A ticket or registration made signed out is kept under the email address you gave. When you sign up with that same address and confirm it, those orders move onto your Tickets page with everything you buy afterwards. The same holds if you confirmed an email sign-up on somebody's schedule: that left an account on your address with no password yet, and on eventschedule.com signing up with the address completes it, follows and all.
                    </p>
                </div>
                <div class="es-key-card flex flex-col p-6" data-reveal="panel">
                    <h3 class="es-key-ink mb-3 text-lg font-bold">Use the same address every time</h3>
                    <p class="es-key-muted text-sm leading-relaxed">
                        The email address is the thread that ties it all together. Buy with a work address and sign up with a personal one, and the work orders stay in the work inbox. If you are not sure which one you used, the confirmation email says it, and the "Download my data" option in your settings later lists every ticket and booking held under your account's address, including ones bought before the account existed.
                    </p>
                    <a href="{{ marketing_url('/docs/account-settings#your-data') }}" class="es-key-link mt-auto pt-4 text-sm font-semibold hover:underline">Your data, in the user guide</a>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. The keys on the ring: bento                               -->
    <!-- ============================================================ -->
    <section id="keys" class="es-key-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-14 max-w-3xl text-center">
                <span class="es-key-tag es-key-mark mb-6" data-reveal aria-hidden="true">04</span>
                <p class="es-key-tagline mb-4" data-reveal style="--reveal-delay: 0.05s;">On the ring</p>
                <h2 class="es-balance es-key-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Six keys, <span class="es-key-accent">one login.</span>
                </h2>
                <p class="es-key-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    Each one is a real surface with a plan next to it, so you can see exactly where the free plan stops.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" data-reveal-group="110">
                <!-- 1 -->
                <div class="es-bento group relative md:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner es-key-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10 flex h-full flex-col">
                            <div class="mb-4 flex flex-wrap items-center gap-3">
                                <span class="es-key-tag" aria-hidden="true">
                                    <span class="es-key-tag-code">04 &middot; Publish</span>
                                    <span class="es-key-tag-name">A page of your own</span>
                                </span>
                                <span class="es-key-plan">Free</span>
                            </div>
                            <h3 class="es-key-ink mb-3 text-xl font-bold">A schedule with its own address</h3>
                            <p class="es-key-muted mb-5">Pick Event schedule, Venue or Curator, give it a name, and it lives at that name on eventschedule.com. Add a profile image, a header and an accent colour and it stops looking like anybody else's. Everything below comes with it on the free plan, with no trial attached and no card taken.</p>
                            <div class="mt-auto flex flex-wrap gap-2">
                                @foreach ($freeTools as $tool)
                                    <span class="es-key-chip">{{ $tool }}</span>
                                @endforeach
                            </div>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 2 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner es-key-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-3">
                                <span class="es-key-tag" aria-hidden="true">
                                    <span class="es-key-tag-code">01 &middot; Follow</span>
                                    <span class="es-key-tag-name">Follow a schedule</span>
                                </span>
                                <span class="es-key-plan">Free</span>
                            </div>
                            <h3 class="es-key-ink mb-3 text-xl font-bold">The guest version cuts the key for you</h3>
                            <p class="es-key-muted mb-4">Following collects the schedules you care about on one page you can sort, search and prune in bulk. Signed out, Follow asks for a name and an email address instead, and confirming it sets up the account, already following. You choose a password on that confirmation page, or any time later from the link at the foot of anything the schedule sends you. Either way it lets the schedule write to you: 10 newsletter emails a month on the free plan, 100 on Pro, 1,000 on Enterprise, each recipient counting as one.</p>
                            <p class="es-key-muted text-sm">Worth saying plainly: following is permission, not an alert feed. A newsletter is written and sent by a person, and the automatic new-event digest reaches only an address somebody confirmed.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 3 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner es-key-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-3">
                                <span class="es-key-tag" aria-hidden="true">
                                    <span class="es-key-tag-code">02 &middot; Tickets</span>
                                    <span class="es-key-tag-name">Every ticket you bought</span>
                                </span>
                                <span class="es-key-plan">Free</span>
                            </div>
                            <h3 class="es-key-ink mb-3 text-xl font-bold">Not in a search of your inbox</h3>
                            <p class="es-key-muted">Buy or register while signed in and the order joins one list, upcoming and past, with the event it belongs to. Buy signed out and the order waits under your email address, in the confirmation email, until you create an account with that same address: then it joins the list as well.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 4 -->
                <div class="es-bento group relative md:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner es-key-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-3">
                                <span class="es-key-tag" aria-hidden="true">
                                    <span class="es-key-tag-code">03 &middot; Submit</span>
                                    <span class="es-key-tag-name">Events you sent in</span>
                                </span>
                                <span class="es-key-plan">Free</span>
                            </div>
                            <h3 class="es-key-ink mb-3 text-xl font-bold">Your submission, and the reply</h3>
                            <p class="es-key-muted mb-4">Submit while signed in and the event is saved on your own schedule and linked to the one you sent it to. It is live on your own page straight away, the schedule you sent it to is told as it arrives, you get an email whether they accept it or decline it, and you can correct a time or swap an image without asking anybody.</p>
                            <p class="es-key-muted text-sm">Signed out, the event becomes the receiving schedule's record. That is not a punishment, it is just who the row belongs to, and it is why the reply has nowhere to go.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 5 -->
                <div class="es-bento group relative" data-reveal="panel" data-tilt="5">
                    <div class="es-tilt-inner es-key-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-3">
                                <span class="es-key-tag" aria-hidden="true">
                                    <span class="es-key-tag-code">05 &middot; Team</span>
                                    <span class="es-key-tag-name">Somebody else's schedule</span>
                                </span>
                                <span class="es-key-plan es-key-plan-pro">Enterprise</span>
                            </div>
                            <h3 class="es-key-ink mb-3 text-xl font-bold">A key you were handed</h3>
                            <p class="es-key-muted">A schedule can add you as an admin, who can edit it, or as a viewer, who can only look, and it turns up on the same ring as everything else. Adding more than one team member is Enterprise for the schedule inviting you, capped at five.</p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>

                <!-- 6 -->
                <div class="es-bento group relative lg:col-span-2" data-reveal="panel" data-tilt="3.5">
                    <div class="es-tilt-inner es-key-card relative flex h-full flex-col overflow-hidden p-7">
                        <div class="relative z-10">
                            <div class="mb-4 flex flex-wrap items-center gap-3">
                                <span class="es-key-tag" aria-hidden="true">
                                    <span class="es-key-tag-code">06 &middot; Yours</span>
                                    <span class="es-key-tag-name">Locking and leaving</span>
                                </span>
                                <span class="es-key-plan">Free</span>
                            </div>
                            <h3 class="es-key-ink mb-3 text-xl font-bold">The ring is yours to unpick</h3>
                            <p class="es-key-muted mb-4">Turn on two-factor from your settings so the ring needs a second factor to open. Export a schedule, with or without its images, and import it again. Event Schedule is open source, so a copy you run on your own server reads the same export.</p>
                            <p class="es-key-muted text-sm">
                                And when you are done, deleting the account is one screen in settings rather than a support request.
                                <a href="{{ marketing_url('/selfhost') }}" class="es-key-link font-medium hover:underline">Selfhost it instead</a>
                            </p>
                        </div>
                        <div class="es-glare" aria-hidden="true"></div>
                        <div class="es-ring-glow" aria-hidden="true"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. Where the free plan stops                                 -->
    <!-- ============================================================ -->
    <section id="free-plan" class="es-key-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto mb-12 max-w-3xl text-center">
                <span class="es-key-tag es-key-mark mb-6" data-reveal aria-hidden="true">05</span>
                <p class="es-key-tagline mb-4" data-reveal style="--reveal-delay: 0.05s;">If you publish</p>
                <h2 class="es-balance es-key-ink text-3xl font-black tracking-tight md:text-5xl" data-reveal style="--reveal-delay: 0.1s;">
                    Where the free plan <span class="es-key-accent">stops.</span>
                </h2>
                <p class="es-key-muted mt-5 text-lg" data-reveal style="--reveal-delay: 0.15s;">
                    "Free account" is easy to say. These are the numbers behind it on eventschedule.com, with the unit each one is counted in, so you can tell before you start whether your events fit.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4" data-reveal-group="70">
                @foreach ($freeLimits as [$limitName, $limitValue, $limitNote])
                    <div class="es-key-card flex flex-col p-6" data-reveal="panel">
                        <p class="es-key-tagline mb-2">{{ $limitName }}</p>
                        <p class="es-key-ink mb-3 text-2xl font-black tracking-tight">{{ $limitValue }}</p>
                        <p class="es-key-muted text-sm leading-relaxed">{{ $limitNote }}</p>
                    </div>
                @endforeach
            </div>

            <div class="mt-8 grid grid-cols-1 gap-4 lg:grid-cols-3">
                <div class="es-key-card flex flex-col p-6" data-reveal="panel">
                    <h3 class="es-key-ink mb-3 text-lg font-bold">A community calendar</h3>
                    <p class="es-key-muted text-sm leading-relaxed">
                        A weekly meetup, a club or a library listing free events never needs to leave the free plan. Registrations are unlimited, a capacity per date stops sign-ups when the room is full, the waitlist on a full free date works on every plan, and the door is scanned with a phone.
                    </p>
                </div>
                <div class="es-key-card flex flex-col p-6" data-reveal="panel">
                    <h3 class="es-key-ink mb-3 text-lg font-bold">The first paid ticket</h3>
                    <p class="es-key-muted text-sm leading-relaxed">
                        Charging for a ticket is the point where a schedule needs Pro, at {{ plan_price($proMonthly) }} a month for that schedule. Pro starts with a {{ config('app.trial_days') }}-day free trial, one per account, and Event Schedule takes no platform fee on any plan: what you pay per ticket is your payment processor's own charge.
                    </p>
                </div>
                <div class="es-key-card flex flex-col p-6" data-reveal="panel">
                    <h3 class="es-key-ink mb-3 text-lg font-bold">A team, or your own domain</h3>
                    <p class="es-key-muted text-sm leading-relaxed">
                        Enterprise, at {{ plan_price($entMonthly) }} a month, adds team members and a custom domain. Or run the open source code on your own server: a selfhosted install includes every feature, with no plan to buy.
                    </p>
                    <a href="{{ marketing_url('/pricing') }}" class="es-key-link mt-auto pt-4 text-sm font-semibold hover:underline">Compare the plans</a>
                </div>
            </div>
        </div>
    </section>

    @include('marketing.partials.pricing-nudge')

    <!-- ============================================================ -->
    <!-- 6. FAQ                                                       -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$faqs" />

    <section id="faq" class="es-key-rule scroll-mt-24 border-t py-20 lg:py-28">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="mb-12 text-center">
                <span class="es-key-tag es-key-mark mb-6" data-reveal aria-hidden="true">06</span>
                <h2 class="es-balance es-key-ink mb-4 text-3xl font-black tracking-tight md:text-4xl" data-reveal style="--reveal-delay: 0.05s;">
                    Frequently asked questions
                </h2>
                <p class="es-key-muted text-lg" data-reveal style="--reveal-delay: 0.1s;">
                    What people ask before they hand over an email address.
                </p>
            </div>

            <div class="space-y-3" data-reveal-group="80">
                @foreach ($faqs as $faqIndex => $faq)
                    <details name="faq" class="es-key-hover es-key-card group p-6 transition-all duration-200" data-reveal>
                        <summary class="es-key-ink flex cursor-pointer items-start gap-3 font-semibold">
                            <span class="es-key-accent flex-none font-mono text-sm font-bold" aria-hidden="true">{{ str_pad($faqIndex + 1, 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="es-key-hover-title flex-1 transition-colors">{{ $faq['q'] }}</span>
                            <svg aria-hidden="true" class="es-key-muted mt-0.5 h-5 w-5 flex-none transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                        </summary>
                        <p class="faq-answer es-key-muted mt-4 leading-relaxed ps-9">{{ $faq['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <x-marketing.related-pages />

    <!-- ============================================================ -->
    <!-- 7. Finale: cut the key                                       -->
    <!-- ============================================================ -->
    <section id="claim" class="relative scroll-mt-24 px-2 py-16 sm:px-4 lg:py-24">
        <div class="mx-auto max-w-6xl">
            <div class="es-key-band noise relative overflow-hidden rounded-[2.5rem] border border-white/10 px-6 py-16 text-center shadow-2xl sm:px-12 lg:py-24" data-confetti data-reveal="panel">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="grid-overlay absolute inset-0 opacity-30"></div>
                </div>

                <div class="relative z-10">
                    {{-- The concept's payoff, stated as the two materials the whole page has
                         been arguing with: the blank plate anybody already carries, and the
                         one engraving turns it into. What gets engraved is the name the field
                         below asks for. Both plates are mode-independent, like every other
                         plate on the page, so this reads the same in a dark room. --}}
                    <div class="mb-9 flex flex-wrap items-center justify-center gap-4" aria-hidden="true">
                        <span class="es-key-tag es-key-blank">
                            <span class="es-key-tag-code">Blank</span>
                            <span class="es-key-tag-name">Anyone</span>
                        </span>
                        <svg aria-hidden="true" class="es-key-lit h-6 w-6 shrink-0 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                        </svg>
                        <span class="es-key-tag">
                            <span class="es-key-tag-code">Cut</span>
                            <span class="es-key-tag-name" dir="ltr">your-name</span>
                        </span>
                    </div>
                    <p class="es-key-tagline mb-4">Free forever</p>
                    <h2 class="es-balance mx-auto mb-6 max-w-3xl text-3xl font-black tracking-tight text-white md:text-5xl">
                        Cut the key. <span class="es-key-lit">Keep the record.</span>
                    </h2>
                    <p class="es-key-dim mx-auto mb-10 max-w-2xl text-lg sm:text-xl">
                        Claim a name now and leave the rest until you need it. Nothing on this page costs anything, and nothing here asks for a card.
                    </p>

                    <div class="mx-auto flex max-w-2xl flex-col items-stretch justify-center gap-3 sm:flex-row">
                        <label for="es-claim-input" class="sr-only">Your schedule name</label>
                        <div dir="ltr" class="es-claim flex min-w-0 flex-1 items-center rounded-2xl border border-white/15 bg-white/[0.07] px-4 sm:px-5 py-4 backdrop-blur-md transition-all">
                            <input id="es-claim-input" type="text" placeholder="your-name" autocomplete="off" spellcheck="false" maxlength="30"
                                class="min-w-0 flex-1 border-0 bg-transparent p-0 text-right font-mono text-base font-semibold text-white placeholder-gray-400 focus:outline-none focus:ring-0">
                            <span class="shrink-0 select-none font-mono text-sm text-gray-400 sm:text-base">.eventschedule.com</span>
                        </div>
                        <a href="{{ app_url('/sign_up') }}" class="es-key-btn group relative inline-flex shrink-0 items-center justify-center gap-2 overflow-hidden rounded-2xl px-8 py-4 text-lg font-semibold transition-all duration-200 hover:-translate-y-0.5 hover:scale-[1.02]">
                            <span class="relative z-10 flex items-center gap-2">
                                {{ __('messages.why_create_account_cta') }}
                                <svg aria-hidden="true" class="h-5 w-5 transition-transform group-hover:translate-x-1 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </span>
                            <span class="absolute inset-0 animate-shimmer" aria-hidden="true"></span>
                        </a>
                    </div>

                    <p class="es-key-dim mt-6 text-sm">{{ __('messages.why_create_account_no_cc') }}</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Desktop dot nav -->
    <nav class="es-dotnav fixed top-1/2 z-40 hidden -translate-y-1/2 lg:block ltr:right-5 rtl:left-5" aria-label="Page sections">
        <ul class="glass flex flex-col items-center gap-1.5 rounded-full px-2 py-3">
            @foreach ($dotSections as [$sectionId, $sectionLabel])
                <li class="relative">
                    <a href="#{{ $sectionId }}" class="es-dot group block rounded-full" aria-label="{{ $sectionLabel }}">
                        <span class="es-dot-pip block h-2 w-2 rounded-full bg-gray-400/60 dark:bg-white/30"></span>
                        <span class="pointer-events-none absolute top-1/2 -translate-y-1/2 es-key-tip whitespace-nowrap rounded-full px-3 py-1 text-xs font-medium opacity-0 shadow-lg transition-opacity duration-200 group-hover:opacity-100 group-focus-visible:opacity-100 ltr:right-full ltr:mr-3 rtl:left-full rtl:ml-3">{{ $sectionLabel }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    </div>

    <!-- Local confetti (no CDN) + motion engines -->
    <script src="{{ asset('vendor/canvas-confetti/confetti.browser.min.js') }}" {!! nonce_attr() !!} defer></script>
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
