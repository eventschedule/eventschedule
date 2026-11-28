<x-marketing-layout :hp="true">
    <x-slot name="title">Artist Management: Booking Details for Every Act and Speaker</x-slot>
    <x-slot name="description">Keep contacts, agents, riders, contracts, press photos, promo text and notes for every act or speaker on your events, private to your team, on the Participants tab.</x-slot>
    <x-slot name="breadcrumbTitle">Participants</x-slot>

    {{-- Claims on this page, checked against the code and docs/FEATURES.md ("Participants tab",
         "Participant files and photos"):
         - The tab (role.view_admin tab participants) lists the talent schedules on the schedule's
           OWN events (ParticipantDirectory::ownEventIds(): a venue's created and accepted events,
           a curator's and an event schedule's created ones), plus bookings made by name; it is
           shown once there is one (ParticipantDirectory::hasAny()).
         - Booking details are per (schedule, participant) and never written onto the participant's
           own page; the participant never sees them; a participant deleting their account leaves
           them, with the name (participant_id nullOnDelete).
         - Contacts with role, organisation, email, phone, website; an organisation used before
           fills in its details. Notes, promo text, files and links with a label, photos at full
           size (never resized). Files: PDF, DOCX, XLSX, JPG, PNG; photos JPG, PNG, WEBP.
         - Uploading files and photos is Pro ($role->isPro()); links on every plan. 5 MB a file on
           eventschedule.com (GalleryUtils::maxUploadBytes()), 250 MB a schedule; a selfhosted
           install has everything.
         - Viewers (a team, Enterprise on eventschedule.com) see photos, promo text and the items
           marked "Viewers can see it", never contacts or notes.
         - Coming up: today's and tomorrow's events with their participants and files.
         - The event form's Participants section links each one to its booking details and offers
           bookings not on an event yet. Backups carry the text, contacts and links, not files.
         No price is quoted here, so nothing needs plan_price(). --}}

    <x-slot name="structuredData">
    <x-seo.webpage
        name="Event Schedule - Participants"
        description="Booking details for the acts, speakers and hosts on a schedule's events: contacts and agents, riders and contracts as files or links, press photos at full size, promo text and notes, private to the schedule's team."
        audience="Music venues, clubs, festivals, theaters, conference organizers and promoters"
        keywords="artist management, booking details, tech rider, hospitality rider, band contacts, booking agent, speaker management, press kit, venue booking" />
    </x-slot>

    @php
        $ptShot = fn (string $name) => asset('images/marketing/participants/'.$name.'.webp');
        $ptCheck = '<span class="hp-ok" aria-hidden="true"><svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg></span>';

        $ptFaqs = [
            ['q' => 'Who are participants?', 'a' => 'The people in each event\'s Participants section: the bands, DJs, speakers, hosts or teams on the bill. Each one has a page of their own on Event Schedule, and the Participants tab is where your team keeps what it needs to know about them.'],
            ['q' => 'Does the artist see what we write about them?', 'a' => 'No. Booking details belong to your schedule and only your team sees them. The artist never does, even if they run their own page on Event Schedule, and another venue that books the same act keeps booking details of its own.'],
            ['q' => 'Can I keep someone we are still talking to?', 'a' => 'Yes. Add them by name and they are listed as not on an event yet, with nothing published anywhere. When you put them on an event, pick them in the event\'s Participants section and the booking details come with them.'],
            ['q' => 'How do I keep a booking agency?', 'a' => 'Add a contact with the agency as its organisation. The next time you type that organisation for another act, its email, phone and website are filled in for you.'],
            ['q' => 'Can our sound engineer see the tech rider?', 'a' => 'Yes, as a team member with the Viewer role. Mark a file or link "Viewers can see it" and they see it on the tab and in Coming up. Viewers never see contacts or notes, and a file is hidden from them until you mark it, so a contract stays private.'],
            ['q' => 'How big can files be?', 'a' => 'Up to 5 MB a file on eventschedule.com, and 250 MB for a schedule\'s files in all. For anything larger, add a link to where the file already lives, such as Dropbox or Google Drive. Files can be PDF, Word, Excel, JPG or PNG, and photos are kept exactly as you upload them.'],
            ['q' => 'What happens if the artist deletes their account?', 'a' => 'Your booking details stay, under their name, with every contact, file and note. They are your records.'],
            ['q' => 'Which plan do I need?', 'a' => 'The tab, contacts, notes, promo text and links are free on every plan. Uploading files and photos is part of Pro. A selfhosted install has all of it.'],
        ];
    @endphp

    {{-- Motion gate: hidden pre-reveal states only apply when this class is present, so no-JS
         visitors, crawlers and reduced-motion users always see the whole page. --}}
    <script {!! nonce_attr() !!}>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('es-anim');
        }
    </script>

    <style {!! nonce_attr() !!}>
        /* ==============================================================
           Participants: "The folder behind the bill".

           The page is the product's own screens, on the house style kit
           (partials/hp-kit). /features/lineup owns the public side of
           the people on an event; this page is the team's private side.
           ============================================================== */
        .es-pt-split { display: grid; grid-template-columns: minmax(0, 1fr); gap: 3rem; align-items: center; }
        @media (min-width: 1024px) { .es-pt-split { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .es-pt-frame { overflow: hidden; border: 1px solid var(--hp-line); border-radius: 1.1rem; background: var(--hp-bg-2); box-shadow: var(--hp-card-shadow); }
        .es-pt-frame img { display: block; width: 100%; height: auto; }
        .es-pt-frame img.is-night { display: none; }
        .dark .es-pt-frame img.is-night { display: block; }
        .dark .es-pt-frame img.is-day { display: none; }
        .es-pt-cap { margin-top: 0.75rem; font-size: 0.85rem; color: var(--hp-ink-3); text-align: center; }

        .es-pt-cards { display: grid; gap: 1rem; }
        @media (min-width: 640px) { .es-pt-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (min-width: 1024px) { .es-pt-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .es-pt-card { display: flex; flex-direction: column; padding: 1.4rem; }
        .es-pt-card h3 { font-weight: 800; font-size: 1.1rem; color: var(--hp-ink); }
        .es-pt-card p { margin-top: 0.5rem; font-size: 0.92rem; line-height: 1.55; color: var(--hp-ink-2); }
        .es-pt-card a { margin-top: auto; padding-top: 1rem; }

        .es-pt-pill { display: inline-flex; align-items: center; min-height: 1.5rem; padding: 0 0.6rem; border-radius: 999px; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; }
        .es-pt-pill.is-free { background: rgba(16, 185, 129, 0.12); color: #047857; }
        .dark .es-pt-pill.is-free { background: rgba(16, 185, 129, 0.16); color: #6ee7b7; }
        .es-pt-pill.is-pro { background: rgba(78, 129, 250, 0.12); color: #1d4ed8; }
        .dark .es-pt-pill.is-pro { background: rgba(78, 129, 250, 0.18); color: #a5c0ff; }

        .es-pt-plans { display: grid; gap: 1rem; }
        @media (min-width: 768px) { .es-pt-plans { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .es-pt-plan { display: flex; flex-direction: column; padding: 1.6rem; }
        .es-pt-plan ul { margin-top: 1rem; display: grid; gap: 0.6rem; }
        .es-pt-plan li { display: flex; gap: 0.6rem; align-items: flex-start; color: var(--hp-ink-2); font-size: 0.95rem; }
        .es-pt-plan li .hp-ok { margin-top: 0.1rem; }
        .es-pt-plan .es-pt-plan-foot { margin-top: auto; padding-top: 1.25rem; font-size: 0.85rem; color: var(--hp-ink-3); }
    </style>

    <!-- ============================================================ -->
    <!-- 1. Hero                                                      -->
    <!-- ============================================================ -->
    <section id="top" class="es-hero hp-hero">
        <div class="hp-hero-sky" aria-hidden="true"></div>

        <div class="hp-hero-copy">
            <h1 class="hp-h1">
                <x-marketing.hero-eyebrow class="es-fade-up es-d-1 hp-eyebrow">
                    <span class="hp-live" aria-hidden="true"><i></i></span>
                    Artist management: booking details for every act you book
                </x-marketing.hero-eyebrow>
                <span class="es-mask"><span class="es-mask-line">Everyone on your bill,</span></span>
                <span class="es-mask es-mask-2"><span class="es-mask-line"><span class="hp-ink-grad">and everything about them</span></span></span>
            </h1>

            <p class="es-fade-up es-d-2 hp-sub">
                The agent's number, the tech rider, the contract, the press photos and the note about the fee, kept beside the act on your schedule. Private to your team, and one press away on the night.
            </p>

            <div class="es-fade-up es-d-3 hp-hero-actions">
                <a href="{{ marketing_url('/docs/managing-schedules') }}#participants" class="hp-btn hp-btn-ghost is-still">
                    Read the guide
                </a>
                <a href="{{ app_url('/sign_up') }}" class="hp-btn hp-btn-primary">
                    Start free
                    <svg aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                </a>
            </div>

            <nav class="es-fade-up es-d-4 hp-toc" aria-label="On this page">
                @foreach ([['screens', 'The tab'], ['details', 'Booking details'], ['night', 'On the night'], ['private', 'Private'], ['who', 'Who it is for'], ['plans', 'Plans']] as $tocIndex => [$tocId, $tocLabel])
                    <a href="#{{ $tocId }}"><b>{{ sprintf('%02d', $tocIndex + 1) }}</b>{{ $tocLabel }}</a>
                @endforeach
            </nav>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 2. The tab                                                   -->
    <!-- ============================================================ -->
    <section id="screens" class="hp-sec hp-alt">
        <div class="hp-wrap">
            <div class="hp-head is-center">
                <span class="hp-kicker" data-reveal>The tab</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">Everyone who plays here, <span class="hp-ink-grad">in the order they play.</span></h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                    The Participants tab lists the people on your own events, soonest first, with the ones you are still talking to at the end. It appears on your schedule as soon as one of your events names someone.
                </p>
            </div>

            <figure class="mt-12" data-reveal="panel">
                <div class="es-pt-frame">
                    <img src="{{ $ptShot('tab-desktop-light') }}" width="1440" height="1180" loading="lazy" decoding="async" class="is-day"
                         alt="The Participants tab of a music venue: Coming up with tonight's and tomorrow's acts and their riders as buttons, a search box, and the list of acts by their next date, with how many files each has and how many events">
                    <img src="{{ $ptShot('tab-desktop-dark') }}" width="1440" height="1180" loading="lazy" decoding="async" class="is-night"
                         alt="The Participants tab in dark mode: Coming up, the search box and the list of acts">
                </div>
                <figcaption class="es-pt-cap">Coming up puts tonight's and tomorrow's riders one press away. Below, every act, by when they next play.</figcaption>
            </figure>

            <ul class="hp-checks mt-12 grid gap-4 sm:grid-cols-2" data-reveal-group="70">
                @foreach ([
                    'Sorted by each act\'s next date here, then by the last time they played.',
                    'Search finds names, and your team also finds contacts and agencies.',
                    'Add someone you are still talking to: nothing is published until they are on an event.',
                    'Hide an act you no longer book; Show hidden brings them back.',
                    'A venue sees the acts of the events it made and the ones it accepted; a festival or promoter, the events it made.',
                    'Thirty to a page, however many years of acts you keep.',
                ] as $listCheck)
                    <li data-reveal>{!! $ptCheck !!}<span>{{ $listCheck }}</span></li>
                @endforeach
            </ul>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. Booking details                                           -->
    <!-- ============================================================ -->
    <section id="details" class="hp-sec">
        <div class="hp-wrap">
            <div class="es-pt-split">
                <div class="min-w-0">
                    <div class="hp-head">
                        <span class="hp-kicker" data-reveal>Booking details</span>
                        <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">One page an act. <span class="hp-ink-grad">Nothing in five inboxes.</span></h2>
                        <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                            Open an act and everything your team keeps about them is on one page, beside their public page, which is shown as it is and never changed from here.
                        </p>
                    </div>
                    <ul class="hp-checks" data-reveal-group="70">
                        @foreach ([
                            'Contacts: the booking contact, the agent, the tour manager, each with an organisation, email, phone and website. An agency you used before fills itself in.',
                            'Files and links: the tech rider, the hospitality rider, the stage plot, the contract, the press kit, each named your way.',
                            'Photos kept at full size, ready for the poster and the press.',
                            'Promo text for your listings, copied from their page in one press if you like.',
                            'Notes: the fee, the timings, the meals, anything your team should know.',
                            'Their events at your place, coming and past.',
                        ] as $detailCheck)
                            <li data-reveal>{!! $ptCheck !!}<span>{{ $detailCheck }}</span></li>
                        @endforeach
                    </ul>
                </div>

                <figure data-reveal="panel">
                    <div class="es-pt-frame">
                        <img src="{{ $ptShot('card-desktop-light') }}" width="1440" height="1400" loading="lazy" decoding="async" class="is-day"
                             alt="Booking details for a band: their public page with its links and description, then the contacts, a booking contact and an agent at an agency, each with an email and a phone">
                        <img src="{{ $ptShot('card-desktop-dark') }}" width="1440" height="1400" loading="lazy" decoding="async" class="is-night"
                             alt="Booking details for a band in dark mode: the public page and the contacts">
                    </div>
                    <figcaption class="es-pt-cap">An act's booking details: their public page, then your contacts, notes, files and photos.</figcaption>
                </figure>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 4. On the night                                              -->
    <!-- ============================================================ -->
    <section id="night" class="hp-sec hp-alt">
        <div class="hp-wrap">
            <div class="hp-head is-center">
                <span class="hp-kicker" data-reveal>On the night</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">The rider is where <span class="hp-ink-grad">the person who needs it looks.</span></h2>
            </div>

            <div class="es-pt-cards mt-12" data-reveal-group="80">
                @foreach ([
                    ['Coming up', 'Today\'s and tomorrow\'s events at the top of the tab, each act with its files as buttons. The person running the night opens the tab and is one press from the rider.'],
                    ['Your sound engineer', 'Add them to your team as a viewer. They see the files and links you mark "Viewers can see it", the photos and the promo text, and never the contacts or the notes with the fee.'],
                    ['From the event', 'In the event form, each act in the Participants section has a Booking details link and a count of their files, and the acts you are still talking to are there to pick.'],
                ] as [$nightTitle, $nightBody])
                    <div class="hp-card es-pt-card" data-reveal>
                        <h3>{{ $nightTitle }}</h3>
                        <p>{{ $nightBody }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. Private                                                   -->
    <!-- ============================================================ -->
    <section id="private" class="hp-sec">
        <div class="hp-wrap">
            <div class="hp-head is-center">
                <span class="hp-kicker" data-reveal>Private</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">Your notes about them <span class="hp-ink-grad">stay yours.</span></h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                    The acts on your bill have public pages of their own, and booking details are kept apart from them on purpose.
                </p>
            </div>
            <ul class="hp-checks mt-12 grid gap-4 sm:grid-cols-2" data-reveal-group="70">
                @foreach ([
                    'Only your team sees booking details. The artist never does, even when they run their own page.',
                    'Nothing you keep here is written onto their public page, and nothing is ever sent to the contacts you list.',
                    'Another venue that books the same act keeps its own booking details, and never sees yours.',
                    'If the artist deletes their account, your booking details stay, under their name.',
                    'Files are stored privately and opened only through your schedule, never from a public address.',
                    'A schedule backup carries the text, the contacts and the links.',
                ] as $privateCheck)
                    <li data-reveal>{!! $ptCheck !!}<span>{{ $privateCheck }}</span></li>
                @endforeach
            </ul>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 6. Who it is for                                             -->
    <!-- ============================================================ -->
    <section id="who" class="hp-sec hp-alt">
        <div class="hp-wrap">
            <div class="hp-head is-center">
                <span class="hp-kicker" data-reveal>Who it is for</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">A band, a speaker, <span class="hp-ink-grad">a guest preacher.</span></h2>
                <p class="hp-lead" data-reveal style="--reveal-delay: 0.16s;">
                    You name the files and the contacts, so the same tab fits whoever you book.
                </p>
            </div>

            <div class="es-pt-cards mt-12" data-reveal-group="70">
                @foreach ([
                    ['Music venues and clubs', 'Riders, stage plots, the agent and the fee for every band on your calendar.', '/for-music-venues', 'For music venues'],
                    ['Festivals', 'Every act on every stage, with their contacts and files, on the events you run.', '/for-festivals', 'For festivals'],
                    ['Conferences', 'Speakers\' bios, headshots and slides, and who to call about travel.', '/for-conferences-and-expos', 'For conferences and expos'],
                    ['Theaters', 'The touring company\'s contacts, technical requirements and press images.', '/for-theaters', 'For theaters'],
                    ['Comedy clubs', 'Each comic\'s agent, set length notes and promo photo.', '/for-comedy-clubs', 'For comedy clubs'],
                    ['Promoters', 'The acts on the nights you put on, wherever they play.', '/for-talent', 'For event schedules'],
                ] as [$whoTitle, $whoBody, $whoPage, $whoLink])
                    <div class="hp-card es-pt-card" data-reveal>
                        <h3>{{ $whoTitle }}</h3>
                        <p>{{ $whoBody }}</p>
                        <a href="{{ marketing_url($whoPage) }}" class="hp-more">
                            {{ $whoLink }}
                            <svg aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" /></svg>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 7. Plans                                                     -->
    <!-- ============================================================ -->
    <section id="plans" class="hp-sec">
        <div class="hp-wrap">
            <div class="hp-head is-center">
                <span class="hp-kicker" data-reveal>Which plan</span>
                <h2 class="hp-h2" data-reveal style="--reveal-delay: 0.08s;">The tab is free. <span class="hp-ink-grad">Uploading files is Pro.</span></h2>
            </div>

            <div class="es-pt-plans mt-12" data-reveal-group="90">
                <div class="hp-card es-pt-plan" data-reveal>
                    <span class="es-pt-pill is-free self-start">Free</span>
                    <ul>
                        @foreach (['The Participants tab and Coming up', 'Contacts, agencies, notes and promo text', 'Links to riders, contracts and press kits, wherever they live', 'Acts you are still talking to, and the Booking details link in the event form'] as $freeLine)
                            <li>{!! $ptCheck !!}<span>{{ $freeLine }}</span></li>
                        @endforeach
                    </ul>
                    <p class="es-pt-plan-foot">On every plan, with no limit on acts.</p>
                </div>
                <div class="hp-card es-pt-plan" data-reveal>
                    <span class="es-pt-pill is-pro self-start">Pro</span>
                    <ul>
                        @foreach (['Uploading riders, contracts and other files: PDF, Word, Excel, JPG or PNG', 'Press photos, kept at full size', 'Up to 5 MB a file and 250 MB a schedule on eventschedule.com'] as $proLine)
                            <li>{!! $ptCheck !!}<span>{{ $proLine }}</span></li>
                        @endforeach
                    </ul>
                    <p class="es-pt-plan-foot">If Pro ends, the files you uploaded stay there to open and remove. A selfhosted install has all of it.</p>
                </div>
            </div>
            <div class="mt-8 flex flex-wrap justify-center gap-3" data-reveal>
                <a href="{{ route('marketing.pricing') }}" class="hp-btn hp-btn-ghost is-still">See pricing</a>
                <a href="{{ marketing_url('/features/lineup') }}" class="hp-btn hp-btn-ghost is-still">The public side: the lineup</a>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 8. Questions, the strip and the finale                       -->
    <!-- ============================================================ -->
    <x-seo.faq-schema :items="$ptFaqs" />
    <x-marketing.hp-faq :items="$ptFaqs">Participants <span class="hp-ink-grad">questions</span></x-marketing.hp-faq>

    <x-marketing.related-pages />

    <x-marketing.hp-finale lead="Put an act on an event and the tab is there, with a page for everything your team keeps about them." placeholder="your-venue">
        Keep every booking <span class="hp-ink-grad">in one place</span>
    </x-marketing.hp-finale>

    {{-- Load-bearing, not decoration: marketing.css hides every [data-reveal] element behind
         html.es-anim, so a page that sets that class and never loads the reveal observer renders
         completely blank below the nav. --}}
    @vite('resources/js/marketing-home.js')
</x-marketing-layout>
