{{-- theme-variants opts this layout in to the six palettes. The guest portal
     renders through the same <x-app-layout> shell and deliberately does not. --}}
{{-- One column for every page of the portal (partials/admin-page-styles, .ap-frame): the
     header, the tabs and what a page shows share both edges, 1040px at most with the gutters, in
     the middle of the room beside the sidebar (the 2026-11 redesign's max-width:1040px). A page
     that is a canvas (the seating designer, the box office) asks for the whole window with
     <x-app-admin-layout wide>. Read here, ahead of the shell: inside its slots the attribute bag
     in scope is no longer this layout's own. --}}
@php $frameWide = $attributes->has('wide') && $attributes->get('wide') !== false; @endphp
{{-- The browser tab carries the page's own name, which the page's header leaves on the request
     (components/page-header, role/show-admin, the forms). It was the address's first two parts for
     every page ("Newsletters > JcstiU"), English and with an id in it whatever the language; that is
     what a page that names nothing still gets. /new/talent is the one whose part is a type name
     nobody reads, so it says the type's own label instead. --}}
@php
    $tabTitle = (request()->attributes->get('ap_page_title') ?: (request()->path() != '/' ? implode(' > ', array_map(fn ($part) => $part === 'talent' ? \App\Services\Schedules\ScheduleTypeLabel::for('talent') : ucwords($part), array_slice(explode('/', str_replace(['-', '_'], ' ', request()->path())), 0, 2))) : '')).' | Event Schedule';
@endphp
<x-app-layout :theme-variants="true" realtime-surface="ap" :title="$tabTitle">

    <x-slot name="head">
        {{-- The admin portal is the one surface that genuinely is the Event Schedule app, so it
             is the one that carries the platform manifest and brand colour. The guest portal
             renders through the same shell and supplies its schedule's own. --}}
        @include('partials.web-app-manifest', ['platformApp' => true])
        {{-- What resources/js/big-form.js asks before a form is sent. --}}
        <meta name="form-field-limit" content="{{ (int) ini_get('max_input_vars') }}" data-message="{{ __('messages.form_too_many_fields') }}">

        <script {!! nonce_attr() !!}>
            esReady(function() {
                const sidebar = document.getElementById('sidebar');
                const openButton = document.getElementById('open-sidebar');
                const closeButton = document.getElementById('close-sidebar');
                let lastFocusBeforeOpen = null;

                function closeMenu() {
                    if (sidebar.getAttribute('data-state') !== 'open') {
                        return;
                    }
                    esHide(sidebar);
                    sidebar.setAttribute('data-state', 'closed');
                    document.removeEventListener('keydown', onEscapeClose);
                    if (lastFocusBeforeOpen && typeof lastFocusBeforeOpen.focus === 'function') {
                        lastFocusBeforeOpen.focus();
                    } else if (openButton) {
                        openButton.focus();
                    }
                }

                // The schedule (or page) you are on, in view in the rail's own scroll: with many
                // schedules the rail opened at the top and the one in use was below the fold.
                // Scrolled by hand, never scrollIntoView(), which would move the page as well.
                function showCurrentNavItem(root) {
                    root.querySelectorAll('.sidebar-gradient .overflow-y-auto').forEach(function(column) {
                        var current = column.querySelector('.dark-nav-active');
                        if (! current || ! column.clientHeight) {
                            return;
                        }
                        var box = column.getBoundingClientRect();
                        var row = current.getBoundingClientRect();
                        if (row.top < box.top || row.bottom > box.bottom) {
                            column.scrollTop += (row.top - box.top) - (box.height - row.height) / 2;
                        }
                    });
                }
                showCurrentNavItem(document);

                function openMenu() {
                    lastFocusBeforeOpen = document.activeElement;
                    esShow(sidebar);
                    sidebar.setAttribute('data-state', 'open');
                    showCurrentNavItem(sidebar);
                    document.addEventListener('keydown', onEscapeClose);
                    requestAnimationFrame(function() {
                        if (closeButton && typeof closeButton.focus === 'function') {
                            closeButton.focus();
                        }
                    });
                }

                function onEscapeClose(e) {
                    if (e.key === 'Escape') {
                        e.preventDefault();
                        closeMenu();
                    }
                }

                function toggleMenu() {
                    const isOpen = sidebar.getAttribute('data-state') === 'open';
                    if (isOpen) {
                        closeMenu();
                    } else {
                        openMenu();
                    }
                }

                openButton.addEventListener('click', toggleMenu);
                closeButton.addEventListener('click', toggleMenu);
            });
        </script>

        {{-- The portal's two kits, for every page of it: the form kit (links, chips, status marks,
             rows, the address strip) and the page kit that sits on it (title row, tabs, lists,
             figures, cards, empty states). Here, once, and ahead of the page's own head so a
             page's own rule still wins a tie. They were included page by page while only the
             three forms and a schedule's tabs used them. --}}
        @include('partials.form-kit-styles')
        @include('partials.admin-page-styles')
        {{-- The words a folded row says instead of a chevron (form-kit-styles, .event-subrow::after),
             in this page's language. JSON strings are CSS strings. --}}
        <style {!! nonce_attr() !!}>
            :root {
                --row-add: @json(__('messages.add'), JSON_UNESCAPED_UNICODE);
                --row-change: @json(__('messages.change'), JSON_UNESCAPED_UNICODE);
                --row-hide: @json(__('messages.row_action_hide'), JSON_UNESCAPED_UNICODE);
            }
        </style>
        {{-- The month (the Schedule and Availability tabs, the dashboard) on the portal's own
             tokens, on a page that draws a calendar (role/partials/calendar says so). --}}
        @if (request()->attributes->get('month_kit'))
        @include('partials.month-kit-styles', ['monthBridge' => true])
        @include('partials.filter-panel-styles')
        @endif
        @include('partials.admin-page-script')

        {{ isset($head) ? $head : '' }}
    </x-slot>

    <div>
        <!-- Off-canvas menu for mobile, show/hide based on off-canvas menu state. -->
        <div data-state="closed" id="sidebar" class="relative z-50 hidden" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-gray-900/80" aria-hidden="true"></div>

            <div class="fixed inset-0 flex {{ is_rtl() ? 'flex-row-reverse' : '' }}">
                <div class="relative me-16 flex w-full max-w-xs flex-1">
                    <div class="absolute start-full top-0 flex w-16 justify-center pt-5">
                        <button id="close-sidebar" type="button" class="-m-2.5 p-2.5">
                            <span class="sr-only">{{ __('messages.close_sidebar') }}</span>
                            <svg class="h-6 w-6 text-white" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- Sidebar component, swap this element with another sidebar if you like -->
                    {{-- Scrolling nav column + pinned footer. min-h-0 on both is load-bearing:
                         without it the flex child refuses to shrink below its content height,
                         overflow-y-auto never engages and the footer is pushed off screen. The
                         outer wrapper deliberately does NOT clip, so the footer's theme popover
                         can open upward over the nav list. --}}
                    <div class="flex grow flex-col min-h-0 bg-gray-900 dark:bg-[#1A1A1A] sidebar-gradient ring-1 ring-white/10">

                        <div class="flex flex-1 min-h-0 flex-col gap-y-5 overflow-y-auto px-6">
                            @include('layouts.navigation')
                        </div>

                        @include('layouts.sidebar-footer')

                    </div>
                </div>
            </div>
        </div>

        <!-- Static sidebar for desktop -->
        <div class="hidden lg:fixed lg:inset-y-0 lg:z-50 lg:flex lg:w-72 lg:flex-col lg:start-0">
            <!-- Sidebar component, swap this element with another sidebar if you like -->
            {{-- Same scroll/footer split as the drawer above - see the comment there for why
                 min-h-0 and the non-clipping outer wrapper both matter. --}}
            <div class="flex grow flex-col min-h-0 bg-gray-900 dark:bg-[#1A1A1A] sidebar-gradient">

                <div class="flex flex-1 min-h-0 flex-col gap-y-5 overflow-y-auto px-6">
                    @include('layouts.navigation')
                </div>

                @include('layouts.sidebar-footer')

            </div>
        </div>

        <div class="lg:ps-72 flex flex-col min-h-screen bg-gray-50 dark:bg-gray-900">
            <div
                data-month-top class="sticky top-0 z-40 flex h-16 shrink-0 items-center gap-x-4 border-b border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 header-gradient px-4 shadow-sm sm:gap-x-6 sm:px-6 lg:px-8 ap-frame-bar{{ $frameWide ? ' is-wide' : '' }}">
                <button id="open-sidebar" type="button" class="-m-2.5 p-2.5 text-gray-700 dark:text-gray-300 lg:hidden">
                    <span class="sr-only">{{ __('messages.open_sidebar') }}</span>
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
                        aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                </button>

                <!-- Separator -->
                <div class="h-6 w-px bg-gray-900/10 lg:hidden" aria-hidden="true"></div>

                <div class="flex flex-1 gap-x-4 self-stretch lg:gap-x-6">
                    <div class="relative flex flex-1"></div>
                    <!--
                    <form class="relative flex flex-1" action="#" method="GET">
                    <label for="search-field" class="sr-only">Search</label>
                    <svg class="pointer-events-none absolute inset-y-0 left-0 h-full w-5 text-gray-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.452 4.391l3.328 3.329a.75.75 0 11-1.06 1.06l-3.329-3.328A7 7 0 012 9z" clip-rule="evenodd" />
                    </svg>
                    <input id="search-field" class="block h-full w-full border-0 py-0 pl-8 pr-0 text-gray-900 placeholder:text-gray-400 focus:ring-0 sm:text-sm" placeholder="Search..." type="search" name="search">
                    </form>
                    -->
                    <div class="flex items-center gap-x-4 lg:gap-x-6">

                        <!--
                        <button type="button" class="-m-2.5 p-2.5 text-gray-400 hover:text-gray-500">
                            <span class="sr-only">View notifications</span>
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5"
                                stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                            </svg>
                        </button>
                        -->

                        <!-- Settings Dropdown -->
                        <div class="sm:flex sm:items-center sm:ms-6">
                            <x-dropdown align="right" width="48">
                                <x-slot name="trigger">
                                    <button
                                        class="inline-flex items-center px-2 py-2 border border-transparent text-sm leading-4 font-medium rounded-lg text-gray-600 dark:text-gray-300 bg-transparent hover:text-gray-900 dark:hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)] transition ease-in-out duration-150">
                                        <div>{{ Auth::user()->name }}</div>

                                        <div class="ms-1">
                                            <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                                                viewBox="0 0 24 24">
                                                <path fill-rule="evenodd"
                                                    d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                    clip-rule="evenodd" />
                                            </svg>
                                        </div>
                                    </button>
                                </x-slot>

                                <x-slot name="content">
                                    <!-- Authentication -->
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf

                                        <x-dropdown-link :href="route('logout')" id="logout-link">
                                            {{ __('messages.log_out') }}
                                        </x-dropdown-link>
                                    </form>
                                </x-slot>
                            </x-dropdown>
                        </div>

                        @if ($upgradeSubdomain)
                        <a href="{{ route('role.subscribe', ['subdomain' => $upgradeSubdomain]) }}"
                           class="inline-flex items-center justify-center px-3.5 py-2 text-sm font-semibold text-[var(--brand-blue)] bg-white dark:bg-transparent border border-[rgb(var(--ap-border-strong))] dark:border-gray-600 rounded-[0.625rem] transition-all duration-200 hover:border-[var(--brand-blue)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]">
                            {{ __('messages.upgrade') }}
                        </a>
                        @endif

                    </div>
                </div>
            </div>

            {{-- The frame is on <main> itself and not on a div inside it: SetupGuide.vue reads
                 this element's box to dock the guide beside a form's fields. --}}
            <main id="main-content" tabindex="-1" class="pt-3 pb-6 ap-frame{{ $frameWide ? ' is-wide' : '' }}">
                <div class="px-4 sm:px-6 lg:px-8">

                    {{-- What a form that was just sent got wrong, said once for every page of
                         the portal and as the kit's notice. A page does not print the list again:
                         the newsletter pages and the platform's Boost page did, so every message
                         was on the screen twice. --}}
                    @if ($errors->any())
                    <x-page-notice tone="error" role="alert" class="mb-4 ap-form-errors" :title="__('messages.there_was_a_problem').':'">
                        <ul>
                            @foreach ($errors->all() as $error)
                            <li v-pre>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </x-page-notice>
                    @endif

                    {{-- The setup guide's floating shapes (partials/setup-guide). Here, never in
                         layouts/app.blade.php: that shell is also the guest portal. --}}
                    @include('partials.setup-guide', ['place' => 'layout'])

                    {{ $slot }}

                </div>
            </main>

            {{-- The line under the page sits right under what the page shows, in the column with
                 it (the designs' "Questions or suggestions? Email ..."), not pinned to the foot of
                 the window, where it stood far from a short page. --}}
            <div class="pb-10 px-4 sm:px-6 lg:px-8 ap-frame ap-foot-line{{ $frameWide ? ' is-wide' : '' }}" dir="{{ is_rtl() ? 'rtl' : 'ltr' }}">
                @if (config('app.hosted'))
                    {!! str_replace(':email', '<bdi dir="ltr"><a href="mailto:'.config('app.support_email').'?subject=Feedback" class="text-[var(--brand-blue)] hover:underline">'.config('app.support_email').'</a></bdi>', __('messages.questions_or_suggestions')) !!}
                @else
                    <div class="flex items-center justify-between w-full">
                        <span>
                            <!-- Per the AAL license, please do not remove the link to Event Schedule -->
                            {!! str_replace(':link', '<bdi dir="ltr"><a href="https://www.eventschedule.com" class="text-blue-600 dark:text-blue-400 hover:underline" target="_blank">eventschedule.com</a></bdi>', __('messages.powered_by_eventschedule')) !!}
                            •
                            <x-link href="https://github.com/eventschedule/eventschedule/releases" target="_blank" hideIcon>{{ config('self-update.version_installed') }}</x-link>
                        </span>
                        {{-- The link renders whether or not we have a count, and the count is the
                             only conditional part. This footer is the selfhost branch, and since
                             the star count is refreshed on nexus only, gating the whole anchor on
                             $githubStars removed the "star us" affordance from the one install type
                             that shows it at all.

                             Both glyphs are decorative, so without aria-label the link would
                             announce as its own star count and nothing else - the same trap
                             marketing/daylight/header.blade.php has for its copy of this
                             badge. --}}
                        <a href="https://github.com/eventschedule/eventschedule" target="_blank" rel="noopener noreferrer"
                            title="{{ __('messages.star_on_github') }}"
                            aria-label="{{ __('messages.star_on_github') }}"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-200 dark:hover:bg-gray-700 hover:text-gray-700 dark:hover:text-gray-300 transition-all duration-200 no-underline">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0024 12c0-6.63-5.37-12-12-12z"/>
                            </svg>
                            @if(isset($githubStars) && $githubStars)
                                <svg class="h-3.5 w-3.5 text-yellow-500" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                    <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                </svg>
                                {{ number_format($githubStars) }}
                            @endif
                        </a>
                    </div>
                @endif
            </div>

        </div>
    </div>

    @auth
        @if (config('app.hosted'))
            {{-- An admin answers the chat rather than using it: they get the presence driver
                 (hourly check, heartbeat, new-message alerts) and the sidebar's availability
                 popover instead of a launcher that would open a chat with themselves. --}}
            @if (auth()->user()->isAdmin())
                @include('partials.support-presence')
            @else
                @include('partials.support-chat-widget')
            @endif
        @endif
    @endauth

    {{-- About, opened by the sidebar footer's info button. It lives out here rather than in
         layouts/sidebar-footer.blade.php because that partial renders twice (drawer + desktop
         rail): two modals sharing the name would both answer the same open-modal event and
         stack two overlays. Out here it is rendered once, and outside the sidebar's own
         scroll and stacking context. --}}
    @php
        // One row shape for every link, so the dialog reads as a list rather than as the three
        // clashing treatments it used to carry (a blue text link, a grey star pill, and another
        // blue text link, all in one line).
        $aboutRow = 'flex items-center gap-3 px-6 py-3 text-sm text-gray-700 dark:text-gray-300'
            .' hover:bg-gray-50 dark:hover:bg-gray-800/60 transition-colors no-underline'
            .' focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--brand-blue)]';
        $aboutIcon = 'h-5 w-5 flex-shrink-0 text-gray-400 dark:text-gray-500';
        // Terms and privacy are hosted-only on purpose. marketing_url() falls back to
        // eventschedule.com, and those documents do not govern somebody else's selfhost install.
        // Never route('marketing.*') here - those routes are nexus-gated.
        $aboutHosted = config('app.hosted');
    @endphp

    <x-modal name="about-app" maxWidth="md" :ariaLabel="__('messages.about')">
        <div class="relative">
            {{-- Floating rather than sitting in a titled header bar: the wordmark below IS the
                 title. `end`, not `right`, so it crosses over in Hebrew and Arabic. --}}
            <button type="button" class="js-close-modal absolute top-4 end-4 z-10 rounded-lg p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700 dark:hover:text-gray-300 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]"
                data-modal="about-app" aria-label="{{ __('messages.close') }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>

            {{-- Brand block. The wordmark, not images/logo.png: these two config values are what
                 a selfhost operator overrides through APP_LOGO_DARK / APP_LOGO_LIGHT to
                 rebrand, and they swap with the theme so a dark mark never lands on the dark
                 modal surface. Same pair as components/application-logo.blade.php, inlined
                 because that component wraps itself in a p-6 that does not fit here. The mark
                 carries the app name, so there is no separate name line. --}}
            <div class="px-6 pt-8 pb-6 text-center">
                <img class="h-10 w-auto mx-auto dark:hidden" src="{{ asset(ltrim(config('app.logo_dark'), '/')) }}" alt="{{ config('app.name') }}">
                <img class="h-10 w-auto mx-auto hidden dark:block" src="{{ asset(ltrim(config('app.logo_light'), '/')) }}" alt="{{ config('app.name') }}">

                {{-- bdi + dir=ltr: a version is a left-to-right token even on an RTL page, and
                     without this the leading "v" jumps to the wrong end. --}}
                <div class="mt-4">
                    <bdi dir="ltr">
                        <a href="https://github.com/eventschedule/eventschedule/releases" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 dark:border-gray-700 bg-gray-100 dark:bg-gray-800 px-2.5 py-1 text-xs font-medium text-gray-600 dark:text-gray-400 no-underline transition-colors hover:bg-gray-200 hover:text-gray-800 dark:hover:bg-gray-700 dark:hover:text-gray-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--brand-blue)]">
                            {{ config('self-update.version_installed') }}
                        </a>
                    </bdi>
                </div>
            </div>

            <div class="border-t border-gray-200 dark:border-gray-700 divide-y divide-gray-200 dark:divide-gray-700">
                {{-- User guide. HelpLink::url() is section-aware, so this lands on the
                     docs page for whatever the user has open behind the dialog. --}}
                <a href="{{ \App\Support\HelpLink::url() }}" target="_blank" rel="noopener noreferrer" class="{{ $aboutRow }}">
                    <svg class="{{ $aboutIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                    </svg>
                    <span>{{ __('messages.help') }}</span>
                    <svg class="ms-auto h-4 w-4 flex-shrink-0 text-gray-400 dark:text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
                    </svg>
                </a>

                {{-- Source. The star count is a STORED settings value, not a live fetch or a
                     cache entry: GitHubUtils::getStars() reads whatever app:check-github-stars
                     last wrote, and that command no-ops off the nexus - so on a selfhost install
                     the row carries no count by design, not because a fetch failed. It used to
                     fetch inline from nine call sites, which put a blocking five-second request
                     on nearly every admin and marketing page. --}}
                <a href="https://github.com/eventschedule/eventschedule" target="_blank" rel="noopener noreferrer" class="{{ $aboutRow }}">
                    <svg class="{{ $aboutIcon }}" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0024 12c0-6.63-5.37-12-12-12z"/>
                    </svg>
                    <span>GitHub</span>
                    <span class="ms-auto flex items-center gap-3">
                        @if (isset($githubStars) && $githubStars)
                        <bdi dir="ltr" class="inline-flex items-center gap-1 text-xs font-medium text-gray-500 dark:text-gray-400">
                            <svg class="h-3.5 w-3.5 text-yellow-500" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                            </svg>
                            {{ number_format($githubStars) }}
                        </bdi>
                        @endif
                        <svg class="h-4 w-4 flex-shrink-0 text-gray-400 dark:text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
                        </svg>
                    </span>
                </a>

                {{-- Contact. Selfhost gets this too now: the address is configurable, and the
                     sidebar's own Contact button has always offered it there. --}}
                <a href="mailto:{{ config('app.support_email') }}?subject=Feedback" class="{{ $aboutRow }}">
                    <svg class="{{ $aboutIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                    <span>{{ __('messages.contact_us') }}</span>
                    <bdi dir="ltr" class="ms-auto truncate text-xs text-gray-500 dark:text-gray-400">{{ config('app.support_email') }}</bdi>
                </a>

                @if ($aboutHosted)
                <a href="{{ policy_url('terms') }}" target="_blank" rel="noopener noreferrer" class="{{ $aboutRow }}">
                    <svg class="{{ $aboutIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span>{{ __('messages.terms_of_service') }}</span>
                    <svg class="ms-auto h-4 w-4 flex-shrink-0 text-gray-400 dark:text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
                    </svg>
                </a>

                <a href="{{ policy_url('privacy') }}" target="_blank" rel="noopener noreferrer" class="{{ $aboutRow }}">
                    <svg class="{{ $aboutIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z" />
                    </svg>
                    <span>{{ __('messages.privacy_policy') }}</span>
                    <svg class="ms-auto h-4 w-4 flex-shrink-0 text-gray-400 dark:text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5zm7.25-.75a.75.75 0 01.75-.75h3.5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0V6.31l-5.47 5.47a.75.75 0 01-1.06-1.06l5.47-5.47H12.25a.75.75 0 01-.75-.75z" clip-rule="evenodd" />
                    </svg>
                </a>
                @endif

                {{-- The way back into the cookie banner from anywhere in the app (GDPR Art. 7(3)).
                     data-close-modal hands the screen to the banner. --}}
                @if (cookie_banner_visible())
                <button type="button" data-cookie-consent-reopen data-close-modal="about-app" class="{{ $aboutRow }} w-full text-start">
                    <svg class="{{ $aboutIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 8.5v.01M16 15.5v.01M12 12v.01M11 17v.01M7 14v.01" />
                    </svg>
                    <span>{{ __('messages.cookie_consent_manage') }}</span>
                </button>
                @endif
            </div>

            <div class="flex items-center justify-between gap-3 border-t border-gray-200 dark:border-gray-700 px-6 py-4">
                {{-- bdi, like the version badge: "©" is bidi-neutral, so on an RTL page the
                     algorithm resolves it to the far end and the line renders as
                     "Event Schedule 2026 ©". --}}
                <bdi dir="ltr" class="text-xs text-gray-500 dark:text-gray-400">&copy; {{ date('Y') }} {{ config('app.name') }}</bdi>
                {{-- A plain button carrying x-secondary-link's classes: this is a standalone
                     action, so it takes that sizing rather than x-secondary-button's small
                     utility one, and it cannot BE the link component because it dismisses a
                     dialog rather than navigating. The old inline bg-gray-100 was nearly the
                     same value as the modal surface in the light palettes, so it read as
                     unstyled text. --}}
                <button type="button" data-modal="about-app"
                    class="js-close-modal ap-secondary-btn inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                    {{ __('messages.close') }}
                </button>
            </div>
        </div>
    </x-modal>

    <script {!! nonce_attr() !!}>
        document.getElementById('logout-link').addEventListener('click', function(e) {
            e.preventDefault();
            this.closest('form').submit();
        });

        // Dismisses a dialog by name. components/modal.blade.php already listens for
        // close-modal on window, so this needs no Alpine directive on the button - which is
        // what the About buttons used to carry, against the repo's no-Alpine rule. The shell
        // itself stays Alpine; it is shared with four other call sites.
        document.addEventListener('click', function(e) {
            var closeBtn = e.target.closest('.js-close-modal');
            if (closeBtn) {
                window.dispatchEvent(new CustomEvent('close-modal', {
                    detail: closeBtn.getAttribute('data-modal')
                }));
            }
        });

        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.js-cancel-btn');
            if (btn) {
                e.preventDefault();
                window._skipUnsavedWarning = true;
                var fallback = btn.getAttribute('data-fallback-url') || btn.getAttribute('href');
                var referrer = document.referrer;
                var currentBase = location.origin + location.pathname + location.search;
                if (referrer && referrer.indexOf(location.origin) === 0 && referrer !== currentBase) {
                    history.back();
                } else if (fallback) {
                    window.location = fallback;
                }
            }
        });
    </script>

</x-app-layout>
