@php
    // A lone schedule is listed with the Dashboard as a regular nav item. A "Talent Schedules"
    // heading over a one-row list reads as a section waiting for more entries.
    $allNavSchedules = $schedules->concat($venues)->concat($curators);
    $singleSchedule = $allNavSchedules->count() === 1 ? $allNavSchedules->first() : null;
    $singleScheduleActive = $singleSchedule
        && (request()->is($singleSchedule->subdomain) || request()->is($singleSchedule->subdomain . '/*'));
    $hasScheduleSections = $allNavSchedules->count() > 1;

    // Moving to another schedule keeps the admin tab you are on (one schedule's Team tab to the
    // next one's). That is the schedule page's own route parameter, never `request()->tab`, which
    // also reads the ?tab= of /analytics and /sales and sent their Revenue, Check-ins and
    // Installments tabs to /{schedule}/revenue and the like, which are no page.
    $navScheduleTab = request()->route('tab');

    // A boost partner answers its schedules' boost requests, so for it the Boost entry leads to
    // Requests, says how many wait, and stands above the schedule lists (a partner owns one
    // schedule per Business, and the entry was at the foot of a long list). It is there whether
    // or not this site's own Meta account is set up: the partner's boosts run on its own.
    // The navigation is drawn twice per page (the drawer and the rail), so it is asked once.
    if (! request()->attributes->has('navBoostPartner')) {
        $navBoostPartnerRow = auth()->user() ? \App\Models\BoostPartner::forUser(auth()->user()) : null;
        request()->attributes->set('navBoostPartner', [
            'partner' => $navBoostPartnerRow,
            'waiting' => $navBoostPartnerRow ? $navBoostPartnerRow->pendingRequestCount() : 0,
        ]);
    }
    $navBoostPartner = request()->attributes->get('navBoostPartner');
@endphp
<a href="{{ marketing_url() }}">
    <div class="flex h-16 pt-2 shrink-0 items-center">
        <picture>
            <source srcset="{{ url('images/light_logo.webp') }}" type="image/webp">
            <img class="h-10 w-auto" src="{{ url('images/light_logo.png') }}" alt="Event Schedule">
        </picture>
    </div>
</a>
<nav class="flex flex-1 flex-col mt-4">
    <ul role="list" class="flex flex-1 flex-col gap-y-7">
        <li>
            <ul role="list" class="-mx-2 space-y-1">

            <li>
                    <a href="{{ route('home') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('dashboard') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('dashboard') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M3 3h8v8H3V3zm10 0h8v8h-8V3zM3 13h8v8H3v-8zm10 0h8v8h-8v-8z" />
                        </svg>
                        {{ __('messages.dashboard') }}
                    </a>
                </li>

                @include('partials.setup-guide-nav')

                @if ($navBoostPartner['partner'])
                <li>
                    <a href="{{ route('boost.partner.requests') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('boost*') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('boost*') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M13.13 22.19L11.5 18.36C13.07 17.78 14.54 17 15.9 16.09L13.13 22.19M5.64 12.5L1.81 10.87L7.91 8.1C7 9.46 6.22 10.93 5.64 12.5M19.22 4C19.5 4 19.75 4 19.96 4.05C20.13 5.44 19.94 8.3 16.66 11.58C14.96 13.29 12.93 14.6 10.65 15.47L8.5 13.37C9.42 11.06 10.73 9.03 12.42 7.34C14.71 5.05 17.11 4.1 18.78 4.04C18.91 4 19.06 4 19.22 4M19.22 2C19.06 2 18.88 2 18.7 2.04C16.56 2.11 13.5 3.31 10.77 6.04C8.95 7.87 7.57 10.04 6.63 12.46C6.37 13.1 6.55 13.85 7.07 14.33L9.65 16.91C10.13 17.42 10.87 17.61 11.53 17.35C13.95 16.42 16.12 15.04 17.95 13.22C20.67 10.5 21.88 7.44 21.95 5.3C22.04 3.5 20.87 2 19.22 2M14.54 9.46C13.76 8.68 13.76 7.41 14.54 6.63S16.59 5.85 17.37 6.63C18.14 7.41 18.15 8.68 17.37 9.46C16.59 10.24 15.32 10.24 14.54 9.46Z"/>
                        </svg>
                        <span class="flex-1 truncate">{{ __('messages.boost') }}</span>
                        @if ($navBoostPartner['waiting'] > 0)
                        <span class="rounded-full bg-[var(--brand-button-bg)] px-2 py-0.5 text-xs font-semibold leading-5 text-white" aria-hidden="true">{{ number_format($navBoostPartner['waiting']) }}</span>
                        <span class="sr-only">{{ trans_choice('messages.boost_partner_nav_waiting', $navBoostPartner['waiting'], ['count' => number_format($navBoostPartner['waiting'])]) }}</span>
                        @endif
                    </a>
                </li>
                @endif

                @if ($singleSchedule)
                <li>
                    <div class="dark-nav-hover group flex items-center rounded-lg p-2 text-lg font-semibold leading-6 hover:text-white {{ $singleScheduleActive ? 'dark-nav-active text-white' : 'text-gray-400' }}">
                        <a href="{{ route('role.view_admin', ['subdomain' => $singleSchedule->subdomain, 'tab' => $singleSchedule->subdomain == request()->subdomain ? 'schedule' : ($navScheduleTab ?: 'schedule')]) }}"
                            class="flex gap-x-4 items-center min-w-0 flex-1">
                            <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                                fill="{{ $singleScheduleActive ? '#ccc' : '#666' }}" aria-hidden="true">
                                <path d="M9,10V12H7V10H9M13,10V12H11V10H13M17,10V12H15V10H17M19,3A2,2 0 0,1 21,5V19A2,2 0 0,1 19,21H5C3.89,21 3,20.1 3,19V5A2,2 0 0,1 5,3H6V1H8V3H16V1H18V3H19M19,19V8H5V19H19M9,14V16H7V14H9M13,14V16H11V14H13M17,14V16H15V14H17Z" />
                            </svg>
                            <span class="truncate">{{ $singleSchedule->name }}</span>
                        </a>
                        <div class="hidden group-hover:flex items-center gap-1 shrink-0">
                            <a href="{{ route('role.edit', ['subdomain' => $singleSchedule->subdomain]) }}" title="{{ __('messages.edit') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z"/></svg>
                            </a>
                            @if ($singleSchedule->isClaimed())
                            <a href="{{ $singleSchedule->getGuestUrl() }}" target="_blank" title="{{ __('messages.view') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M14,3V5H17.59L7.76,14.83L9.17,16.24L19,6.41V10H21V3M19,19H5V5H12V3H5C3.89,3 3,3.9 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V12H19V19Z"/></svg>
                            </a>
                            @endif
                        </div>
                    </div>
                </li>
                @endif

            {{-- The list is only split in two when the per-type sections sit between the halves.
                 With one schedule or none there is nothing in between, so Dashboard and Following
                 stay in ONE list: closing it here would put the outer gap-y-7 above Following. --}}
            @if ($hasScheduleSections)
            </ul>
        </li>

        @if ($schedules->isNotEmpty())
        <li>
            <div class="text-sm font-semibold leading-6 text-gray-400">{{ __('messages.talent_schedules') }}</div>

            <ul role="list" class="-mx-2 mt-2 space-y-2">

                @foreach ($schedules as $each)
                <li>
                    <div class="dark-nav-hover group flex items-center rounded-lg p-2 text-lg font-semibold leading-6 hover:text-white {{ request()->is($each->subdomain) || request()->is($each->subdomain . '/*') ? 'dark-nav-active text-white' : 'text-gray-400' }}">
                        <a href="{{ route('role.view_admin', ['subdomain' => $each->subdomain, 'tab' => $each->subdomain == request()->subdomain ? 'schedule' : ($navScheduleTab ?: 'schedule')]) }}"
                            class="flex gap-x-4 items-center min-w-0 flex-1">
                            <span
                                class="schedule-badge flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-700 bg-gray-800 text-[0.625rem] font-medium group-hover:text-white {{ request()->is($each->subdomain) || request()->is($each->subdomain . '/*') ? 'text-white' : 'text-gray-400' }}">{{ mb_strtoupper(mb_substr(trim((string) $each->name), 0, 1)) }}</span>
                            <span class="truncate">{{ $each->name }}</span>
                        </a>
                        <div class="hidden group-hover:flex items-center gap-1 shrink-0">
                            <a href="{{ route('role.edit', ['subdomain' => $each->subdomain]) }}" title="{{ __('messages.edit') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z"/></svg>
                            </a>
                            @if ($each->isClaimed())
                            <a href="{{ $each->getGuestUrl() }}" target="_blank" title="{{ __('messages.view') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M14,3V5H17.59L7.76,14.83L9.17,16.24L19,6.41V10H21V3M19,19H5V5H12V3H5C3.89,3 3,3.9 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V12H19V19Z"/></svg>
                            </a>
                            @endif
                        </div>
                    </div>
                </li>
                @endforeach

            </ul>
        </li>
        @endif

        @if ($venues->isNotEmpty())
        <li>
            <div class="text-sm font-semibold leading-6 text-gray-400">{{ __('messages.venue_schedules') }}</div>

            <ul role="list" class="-mx-2 mt-2 space-y-2">

                @foreach ($venues as $venue)
                <li>
                    <div class="dark-nav-hover group flex items-center rounded-lg p-2 text-lg font-semibold leading-6 hover:text-white {{ request()->is($venue->subdomain) || request()->is($venue->subdomain . '/*') ? 'dark-nav-active text-white' : 'text-gray-400' }}">
                        <a href="{{ route('role.view_admin', ['subdomain' => $venue->subdomain, 'tab' => $venue->subdomain == request()->subdomain ? 'schedule' : ($navScheduleTab ?: 'schedule')]) }}"
                            class="flex gap-x-4 items-center min-w-0 flex-1">
                            <span
                                class="schedule-badge flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-700 bg-gray-800 text-[0.625rem] font-medium group-hover:text-white {{ request()->is($venue->subdomain) || request()->is($venue->subdomain . '/*') ? 'text-white' : 'text-gray-400' }}">{{ mb_strtoupper(mb_substr(trim((string) $venue->name), 0, 1)) }}</span>
                            <span class="truncate">{{ $venue->name }}</span>
                        </a>
                        <div class="hidden group-hover:flex items-center gap-1 shrink-0">
                            <a href="{{ route('role.edit', ['subdomain' => $venue->subdomain]) }}" title="{{ __('messages.edit') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z"/></svg>
                            </a>
                            @if ($venue->isClaimed())
                            <a href="{{ $venue->getGuestUrl() }}" target="_blank" title="{{ __('messages.view') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M14,3V5H17.59L7.76,14.83L9.17,16.24L19,6.41V10H21V3M19,19H5V5H12V3H5C3.89,3 3,3.9 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V12H19V19Z"/></svg>
                            </a>
                            @endif
                        </div>
                    </div>
                </li>
                @endforeach

            </ul>
        </li>
        @endif

        @if ($curators->isNotEmpty())
        <li>
            <div class="text-sm font-semibold leading-6 text-gray-400">{{ __('messages.curator_schedules') }}</div>

            <ul role="list" class="-mx-2 mt-2 space-y-2">

                @foreach ($curators as $curator)
                <li>
                    <div class="dark-nav-hover group flex items-center rounded-lg p-2 text-lg font-semibold leading-6 hover:text-white {{ request()->is($curator->subdomain) || request()->is($curator->subdomain . '/*') ? 'dark-nav-active text-white' : 'text-gray-400' }}">
                        <a href="{{ route('role.view_admin', ['subdomain' => $curator->subdomain, 'tab' => $curator->subdomain == request()->subdomain ? 'schedule' : ($navScheduleTab ?: 'schedule')]) }}"
                            class="flex gap-x-4 items-center min-w-0 flex-1">
                            <span
                                class="schedule-badge flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-700 bg-gray-800 text-[0.625rem] font-medium group-hover:text-white {{ request()->is($curator->subdomain) || request()->is($curator->subdomain . '/*') ? 'text-white' : 'text-gray-400' }}">{{ mb_strtoupper(mb_substr(trim((string) $curator->name), 0, 1)) }}</span>
                            <span class="truncate">{{ $curator->name }}</span>
                        </a>
                        <div class="hidden group-hover:flex items-center gap-1 shrink-0">
                            <a href="{{ route('role.edit', ['subdomain' => $curator->subdomain]) }}" title="{{ __('messages.edit') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z"/></svg>
                            </a>
                            @if ($curator->isClaimed())
                            <a href="{{ $curator->getGuestUrl() }}" target="_blank" title="{{ __('messages.view') }}" class="p-2 rounded hover:bg-gray-700">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="M14,3V5H17.59L7.76,14.83L9.17,16.24L19,6.41V10H21V3M19,19H5V5H12V3H5C3.89,3 3,3.9 3,5V19A2,2 0 0,0 5,21H19A2,2 0 0,0 21,19V12H19V19Z"/></svg>
                            </a>
                            @endif
                        </div>
                    </div>
                </li>
                @endforeach

            </ul>
        </li>
        @endif

        <li>
            <ul role="list" class="-mx-2 space-y-1">
            @endif

                <li>
                    <a href="{{ route('following') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('following*') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('following*') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M7,5H21V7H7V5M7,13V11H21V13H7M4,4.5A1.5,1.5 0 0,1 5.5,6A1.5,1.5 0 0,1 4,7.5A1.5,1.5 0 0,1 2.5,6A1.5,1.5 0 0,1 4,4.5M4,10.5A1.5,1.5 0 0,1 5.5,12A1.5,1.5 0 0,1 4,13.5A1.5,1.5 0 0,1 2.5,12A1.5,1.5 0 0,1 4,10.5M7,19V17H21V19H7M4,16.5A1.5,1.5 0 0,1 5.5,18A1.5,1.5 0 0,1 4,19.5A1.5,1.5 0 0,1 2.5,18A1.5,1.5 0 0,1 4,16.5Z" />
                        </svg>
                        {{ __('messages.following') }}
                    </a>
                </li>

                {{-- On a selfhost most accounts never buy a ticket, so the entry is for the ones
                     who hold one ($hasTickets, from the view composer). --}}
                @if (config('app.hosted') || ! empty($hasTickets))
                <li>
                    <a href="{{ route('tickets') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('tickets') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('tickets') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M13,8.5H11V6.5H13V8.5M13,13H11V11H13V13M13,17.5H11V15.5H13V17.5M22,10V6C22,4.89 21.1,4 20,4H4A2,2 0 0,0 2,6V10C3.11,10 4,10.9 4,12A2,2 0 0,1 2,14V18A2,2 0 0,0 4,20H20A2,2 0 0,0 22,18V14A2,2 0 0,1 20,12A2,2 0 0,1 22,10Z" />
                        </svg>
                        {{ __('messages.tickets') }}
                    </a>
                </li>
                @endif

                @if($hasCarpoolActivity)
                <li>
                    <a href="{{ route('my_carpools') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('my-carpools') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('my-carpools') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M18.92 6.01C18.72 5.42 18.16 5 17.5 5h-11c-.66 0-1.21.42-1.42 1.01L3 12v8c0 .55.45 1 1 1h1c.55 0 1-.45 1-1v-1h12v1c0 .55.45 1 1 1h1c.55 0 1-.45 1-1v-8l-2.08-5.99zM6.5 16c-.83 0-1.5-.67-1.5-1.5S5.67 13 6.5 13s1.5.67 1.5 1.5S7.33 16 6.5 16zm11 0c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zM5 11l1.5-4.5h11L19 11H5z" />
                        </svg>
                        {{ __('messages.carpool') }}
                    </a>
                </li>
                @endif

                <li>
                    <a href="{{ route('sales') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('sales') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('sales') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M20,8H4V6H20M20,18H4V12H20M20,4H4C2.89,4 2,4.89 2,6V18A2,2 0 0,0 4,20H20A2,2 0 0,0 22,18V6C22,4.89 21.1,4 20,4Z" />
                        </svg>
                        {{ __('messages.sales') }}
                    </a>
                </li>

                <li>
                    <a href="{{ route('analytics') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('analytics') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('analytics') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M22,21H2V3H4V19H6V10H10V19H12V6H16V19H18V14H22V21Z" />
                        </svg>
                        {{ __('messages.analytics') }}
                    </a>
                </li>

                {{-- ??: in the seconds after the update from v1.0.153, its provider may still share for this view. --}}
                @if ($runsNewsletters ?? true)
                <li>
                    <a href="{{ route('newsletter.index') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('newsletters*') || request()->is('newsletter-segments*') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('newsletters*') || request()->is('newsletter-segments*') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M20,8L12,13L4,8V6L12,11L20,6M20,4H4C2.89,4 2,4.89 2,6V18A2,2 0 0,0 4,20H20A2,2 0 0,0 22,18V6C22,4.89 21.1,4 20,4Z" />
                        </svg>
                        {{ __('messages.newsletters') }}
                    </a>
                </li>
                @endif

                @foreach (config('app.custom_links', []) as $customLink)
                <li>
                    <a href="{{ $customLink['url'] }}" target="_blank" rel="noopener noreferrer"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24" fill="#666" aria-hidden="true">
                            <path d="M10.59,13.41C11,13.8 11,14.44 10.59,14.83C10.2,15.22 9.56,15.22 9.17,14.83C7.22,12.88 7.22,9.71 9.17,7.76V7.76L12.71,4.22C14.66,2.27 17.83,2.27 19.78,4.22C21.73,6.17 21.73,9.34 19.78,11.29L18.29,12.78C18.3,11.96 18.17,11.14 17.89,10.36L18.36,9.88C19.54,8.71 19.54,6.81 18.36,5.64C17.19,4.46 15.29,4.46 14.12,5.64L10.59,9.17C9.41,10.34 9.41,12.24 10.59,13.41M13.41,9.17C13.8,8.78 14.44,8.78 14.83,9.17C16.78,11.12 16.78,14.29 14.83,16.24V16.24L11.29,19.78C9.34,21.73 6.17,21.73 4.22,19.78C2.27,17.83 2.27,14.66 4.22,12.71L5.71,11.22C5.7,12.04 5.83,12.86 6.11,13.65L5.64,14.12C4.46,15.29 4.46,17.19 5.64,18.36C6.81,19.54 8.71,19.54 9.88,18.36L13.41,14.83C14.59,13.66 14.59,11.76 13.41,10.59C13,10.2 13,9.56 13.41,9.17Z" />
                        </svg>
                        {{ $customLink['title'] }}
                    </a>
                </li>
                @endforeach

                {{-- Either channel is enough to make the section reachable. Gating on Meta
                     alone hid the whole feature from an operator who had enabled only the
                     on-network promotions engine. --}}
                @if (! $navBoostPartner['partner'] && (\App\Services\Promotions\MetaAdsService::isBoostConfigured() || \App\Services\Promotions\PromotionService::isEnabled()))
                <li>
                    <a href="{{ route('boost.index') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('boost*') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('boost*') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M13.13 22.19L11.5 18.36C13.07 17.78 14.54 17 15.9 16.09L13.13 22.19M5.64 12.5L1.81 10.87L7.91 8.1C7 9.46 6.22 10.93 5.64 12.5M19.22 4C19.5 4 19.75 4 19.96 4.05C20.13 5.44 19.94 8.3 16.66 11.58C14.96 13.29 12.93 14.6 10.65 15.47L8.5 13.37C9.42 11.06 10.73 9.03 12.42 7.34C14.71 5.05 17.11 4.1 18.78 4.04C18.91 4 19.06 4 19.22 4M19.22 2C19.06 2 18.88 2 18.7 2.04C16.56 2.11 13.5 3.31 10.77 6.04C8.95 7.87 7.57 10.04 6.63 12.46C6.37 13.1 6.55 13.85 7.07 14.33L9.65 16.91C10.13 17.42 10.87 17.61 11.53 17.35C13.95 16.42 16.12 15.04 17.95 13.22C20.67 10.5 21.88 7.44 21.95 5.3C22.04 3.5 20.87 2 19.22 2M14.54 9.46C13.76 8.68 13.76 7.41 14.54 6.63S16.59 5.85 17.37 6.63C18.14 7.41 18.15 8.68 17.37 9.46C16.59 10.24 15.32 10.24 14.54 9.46Z"/>
                        </svg>
                        {{ __('messages.boost') }}
                    </a>
                </li>
                @endif

                @if (config('app.hosted'))
                <li>
                    <a href="{{ route('referrals') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('referrals') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('referrals') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M21,12L14,5V9C7,10 4,15 3,20C5.5,16.5 9,14.9 14,14.9V19L21,12Z" />
                        </svg>
                        {{ __('messages.referrals') }}
                    </a>
                </li>
                @endif

                @if (auth()->user()->isAdmin())
                <li>
                    <a href="{{ route('admin.dashboard') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('admin/*') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('admin/*') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M13,3V9H21V3M13,21H21V11H13M3,21H11V15H3M3,13H11V3H3V13Z" />
                        </svg>
                        {{ __('messages.admin') }}
                        @if ($adminLinkBadge ?? null)
                        <span class="ms-auto"><x-nav-badge :badge="$adminLinkBadge" /><span class="sr-only">{{ __('messages.app_update_available') }}</span></span>
                        @endif
                    </a>
                </li>
                @endif

                {{-- Last entry of the main group rather than pinned to the foot of the column,
                     which is what an mt-auto wrapper around it used to do. That left it
                     stranded on its own above the footer band, separated from the list it
                     belongs to by a gap whose height varied with how many schedules the user
                     has. Nothing carries mt-auto in this nav now: the band is pinned by
                     app-admin.blade.php as a sibling of this scrolling column, not from here. --}}
                <li>
                    <a href="{{ route('profile.edit') }}"
                        class="dark-nav-hover group flex gap-x-4 items-center rounded-lg p-2 text-lg font-semibold leading-6 text-gray-400 hover:text-white {{ request()->is('settings') || request()->is('settings/*') ? 'dark-nav-active text-white' : '' }}">
                        <svg class="h-8 w-8 shrink-0" viewBox="0 0 24 24"
                            fill="{{ request()->is('settings') || request()->is('settings/*') ? '#ccc' : '#666' }}" aria-hidden="true">
                            <path d="M12,15.5A3.5,3.5 0 0,1 8.5,12A3.5,3.5 0 0,1 12,8.5A3.5,3.5 0 0,1 15.5,12A3.5,3.5 0 0,1 12,15.5M19.43,12.97C19.47,12.65 19.5,12.33 19.5,12C19.5,11.67 19.47,11.34 19.43,11.03L21.54,9.37C21.73,9.22 21.78,8.95 21.66,8.73L19.66,5.27C19.54,5.05 19.27,4.96 19.05,5.05L16.56,6.05C16.04,5.66 15.5,5.32 14.87,5.07L14.5,2.42C14.46,2.18 14.25,2 14,2H10C9.75,2 9.54,2.18 9.5,2.42L9.13,5.07C8.5,5.32 7.96,5.66 7.44,6.05L4.95,5.05C4.73,4.96 4.46,5.05 4.34,5.27L2.34,8.73C2.22,8.95 2.27,9.22 2.46,9.37L4.57,11.03C4.53,11.34 4.5,11.67 4.5,12C4.5,12.33 4.53,12.65 4.57,12.97L2.46,14.63C2.27,14.78 2.22,15.05 2.34,15.27L4.34,18.73C4.46,18.95 4.73,19.03 4.95,18.95L7.44,17.94C7.96,18.34 8.5,18.68 9.13,18.93L9.5,21.58C9.54,21.82 9.75,22 10,22H14C14.25,22 14.46,21.82 14.5,21.58L14.87,18.93C15.5,18.68 16.04,18.34 16.56,17.94L19.05,18.95C19.27,19.03 19.54,18.95 19.66,18.73L21.66,15.27C21.78,15.05 21.73,14.78 21.54,14.63L19.43,12.97Z" />
                        </svg>
                        {{ __('messages.settings') }}
                    </a>
                </li>

            </ul>
        </li>
    </ul>
</nav>

{{-- Help, Contact, About and the theme switcher live in layouts/sidebar-footer.blade.php,
     which app-admin.blade.php pins below this scrolling column. --}}
@once
<script {!! nonce_attr() !!}>
    (function() {
        var anchorMap = @json(\App\Services\Docs\HelpUtils::getAnchorMap());
        var baseUrl = @json(\App\Services\Docs\HelpUtils::getDocUrl());

        function updateHelpLinks(url) {
            document.querySelectorAll('.js-help-link').forEach(function(link) {
                link.href = url;
            });
        }

        if (Object.keys(anchorMap).length === 0) {
            return;
        }

        function resolveUrl() {
            var hash = window.location.hash.replace('#', '');
            if (hash && anchorMap[hash]) {
                updateHelpLinks(anchorMap[hash]);
                return;
            }

            // /sales selects its tab from ?tab=, not from a hash, and the value reconstructs the
            // tab button id the anchor map is keyed on: ?tab=installments -> tab-installments.
            try {
                var tabParam = new URLSearchParams(window.location.search).get('tab');
                if (tabParam && anchorMap['tab-' + tabParam]) {
                    updateHelpLinks(anchorMap['tab-' + tabParam]);
                    return;
                }
            } catch (e) {}

            updateHelpLinks(baseUrl);
        }

        // Set initial state based on URL hash
        resolveUrl();
        // ...and again once the page is parsed. The Help links are in the sidebar's footer, which
        // comes after this script, so the call above finds none to set: Help opened the top of the
        // guide's page whatever the address named, until something was pressed.
        document.addEventListener('DOMContentLoaded', resolveUrl);

        // The tabbed forms used to remember an inner tab per browser, and this read the same
        // keys to pick the Help page. Their inner tabs are rows now, which start closed and are
        // remembered nowhere, so there is nothing to restore: a row tells Help when it is pressed.

        // Listen for section nav clicks (pushState doesn't fire hashchange)
        document.addEventListener('click', function(e) {
            var target = e.target.closest('.section-nav-link, .mobile-section-header');
            if (target) {
                var sectionId = target.getAttribute('data-section');
                if (sectionId && anchorMap[sectionId]) {
                    updateHelpLinks(anchorMap[sectionId]);
                } else {
                    updateHelpLinks(baseUrl);
                }
                return;
            }

            // The Sales page tabs carry no data-tab: their ids ARE the anchor keys, and the
            // ?tab= parameter reconstructs the same id. Without this branch every tab on /sales
            // opened "Managing Sales", including Installments and Gift Cards.
            var salesTab = e.target.closest('.sales-tab');
            if (salesTab && anchorMap[salesTab.id]) {
                updateHelpLinks(anchorMap[salesTab.id]);
                return;
            }

            // A section that shares its tab with others (the settings page's Security, Integrations,
            // Developers and Data): Help follows the one that was pressed in. Not a return: a row
            // inside it, handled below, is more exact still.
            var block = e.target.closest('.settings-block[id]');
            if (block && anchorMap[block.id]) {
                updateHelpLinks(anchorMap[block.id]);
            }

            var tab = e.target.closest('.payment-tab');
            if (tab) {
                var tabKey = 'payment-tab-' + tab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            // A row that opens in place (x-form-row): Help follows the pane it opens, or the row's
            // own id, whichever the anchor map names. This is what covers the rows that never
            // had a branch of their own below (the Style rows, the profile's rows).
            var row = e.target.closest('button[data-row-group]');
            if (row) {
                var rowKey = anchorMap[row.getAttribute('aria-controls')] ? row.getAttribute('aria-controls') : row.id;
                if (rowKey && anchorMap[rowKey]) {
                    updateHelpLinks(anchorMap[rowKey]);
                    return;
                }
            }

            var detailsTab = e.target.closest('.details-tab');
            if (detailsTab) {
                var tabKey = 'details-tab-' + detailsTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            var customizeTab = e.target.closest('.customize-tab');
            if (customizeTab) {
                var tabKey = 'customize-tab-' + customizeTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            var settingsTab = e.target.closest('.settings-tab');
            if (settingsTab) {
                var tabKey = 'settings-tab-' + settingsTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            var engagementTab = e.target.closest('.engagement-tab');
            if (engagementTab) {
                var tabKey = 'engagement-tab-' + engagementTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            // The event form's other Vue rows: Page content's (Gallery, Sponsors) and the Agenda's
            // Import. The schedule form's Page content rows are handled above by data-row-group.
            var pageTab = e.target.closest('.page-tab, .agenda-tab');
            if (pageTab) {
                var tabKey = (pageTab.classList.contains('agenda-tab') ? 'agenda-tab-' : 'page-tab-') + pageTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            // The event form's Translation row under About.
            if (e.target.closest('#event-translation') && anchorMap['event-translation']) {
                updateHelpLinks(anchorMap['event-translation']);
            }

            // The event form's FAQ row under About.
            if (e.target.closest('#event-faq, #event-faq-body') && anchorMap['event-faq']) {
                updateHelpLinks(anchorMap['event-faq']);
            }

            var integrationTab = e.target.closest('.integration-tab');
            if (integrationTab) {
                var tabKey = 'integration-tab-' + integrationTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            var linksTab = e.target.closest('.links-tab');
            if (linksTab) {
                var tabKey = 'links-tab-' + linksTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }

            var ticketModeRadio = e.target.closest('.ticket-mode-radio');
            if (ticketModeRadio) {
                var modeKey = 'ticket-mode-' + ticketModeRadio.value;
                if (anchorMap[modeKey]) {
                    updateHelpLinks(anchorMap[modeKey]);
                }
            }

            // A ticket preset, as the owner's chip or a team member's tile.
            if (e.target.closest('[data-preset-chip], [data-preset-tile], #ticket_preset_custom') && anchorMap['ticket-presets']) {
                updateHelpLinks(anchorMap['ticket-presets']);
            }

            // The event form's "Not needed" has no page of its own: with tickets off, Help goes
            // back to the Tickets tab's page instead of staying on the choice that was just left.
            if (e.target.closest('#ticket_choice_none') && anchorMap['section-tickets']) {
                updateHelpLinks(anchorMap['section-tickets']);
            }

            var ticketTab = e.target.closest('.ticket-tab');
            if (ticketTab) {
                var tabKey = 'ticket-tab-' + ticketTab.getAttribute('data-tab');
                if (anchorMap[tabKey]) {
                    updateHelpLinks(anchorMap[tabKey]);
                }
            }
        });

        // Handle browser back/forward
        window.addEventListener('popstate', function() {
            resolveUrl();
        });
    })();
</script>
@endonce
