<x-app-admin-layout>

    <x-slot name="head">
        {{-- What the list of followed schedules needs beyond the page kit: a narrow column for the
             row's checkbox, and on a phone the checkbox and the name sharing the row's first line
             (the kit gives a list's first cell the whole line). --}}
        <style {!! nonce_attr() !!}>
            .following-list .c-check {
              width: 1%;
              padding-inline-end: 0;
            }
            .following-list .c-check input {
              display: block;
            }
            /* An address stays on one line where there is a table to give it a column, and breaks
               where it must in a phone's row. */
            .following-list .c-contact {
              white-space: nowrap;
            }
            .following-list tbody tr {
              cursor: pointer;
            }
            .following-search {
              position: relative;
            }
            .following-search input {
              width: 100%;
              padding-inline-end: 2.25rem;
            }
            .following-search button {
              position: absolute;
              inset-block: 0;
              inset-inline-end: 0.5rem;
              display: flex;
              align-items: center;
              color: rgb(var(--ap-ink-4));
            }
            .following-search button:hover {
              color: rgb(var(--ap-ink-2));
            }
            /* A class that sets display outranks the hidden attribute. */
            .following-search button[hidden],
            #bulk-action-btn[hidden] {
              display: none;
            }
            /* A phone's row: the tick, the name and the row's menu on one line, and whatever the
               schedule shows of its addresses beneath, under the name. */
            @media (max-width: 639.98px) {
              .following-list .c-check {
                flex: none;
                width: auto;
              }
              .following-list .c-main {
                flex: 1 1 0;
              }
              /* The kit gives a link in a phone's row room for a thumb at its sides, which set a
                 name that is a link in from one that is not, and its second line out from its first. */
              .following-list .c-main a.event-link {
                margin-inline: 0;
                padding-inline: 0;
              }
              .following-list .c-actions {
                order: 2;
                margin-inline-start: 0;
              }
              .following-list .c-contact {
                order: 3;
                flex: 1 1 100%;
                padding-inline-start: 1.875rem;
                white-space: normal;
                overflow-wrap: anywhere;
              }
            }
        </style>
    </x-slot>

    <div class="page-shell">
        <x-page-header :title="__('messages.following')" :lead="__('messages.following_lead')" />

        <div class="page-stack">
            {{-- Somebody who wanted a newsletter has just been handed the admin portal, and the only
                 sentence explaining why used to be a three-second toast. A persistent panel instead,
                 with the way back to the schedule they actually came for.

                 Its own session key rather than the shared 'message': that one is toasted by
                 layouts/app.blade.php for the whole app, and this needs to stay on the page. --}}
            @if (session('subscriber_welcome'))
            <x-page-notice tone="success">
                {{ session('subscriber_welcome') }}
                @if (session('subscriber_welcome_url'))
                <x-slot name="action">
                    <x-link href="{{ session('subscriber_welcome_url') }}">{{ __('messages.back_to_schedule') }}</x-link>
                </x-slot>
                @endif
            </x-page-notice>
            @endif

            @if (! empty($duplicateVenueCount) && $duplicateVenueCount > 0 && ! request()->filter)
            <x-page-notice tone="warn" id="duplicate-venues-notice">
                {{ str_replace(':count', $duplicateVenueCount, __('messages.possible_duplicate_venues_banner')) }}
                <x-slot name="action">
                    <a href="{{ route('following.merge_venues') }}" class="event-link">{{ __('messages.review') }}</a>
                </x-slot>
            </x-page-notice>
            @endif

            @if (! empty($duplicateParticipantCount) && ! request()->filter)
            <x-page-notice tone="warn" id="duplicate-participants-notice">
                {{ str_replace(':count', $duplicateParticipantCount, __('messages.possible_duplicate_participants_banner')) }}
                <x-slot name="action">
                    <a href="{{ route('following.merge_participants') }}" class="event-link">{{ __('messages.review') }}</a>
                </x-slot>
            </x-page-notice>
            @endif

            <div>
                <div class="page-filters">
                    <div class="page-filter is-grow following-search">
                        <label for="filter" class="sr-only">{{ __('messages.filter') }}</label>
                        <x-text-input type="text" name="filter" id="filter" placeholder="{{ __('messages.filter') }}"
                            value="{{ request()->filter }}" autocomplete="off" />
                        <button type="button" id="clear-filter" aria-label="{{ __('messages.clear_filter') }}" hidden>
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>
                    <form id="bulk-action-form" method="POST" action="{{ route('following.bulk-unfollow') }}" class="is-end">
                        @csrf
                        <input type="hidden" name="subdomains" id="bulk-subdomains" value="">
                        <button type="submit" id="bulk-action-btn" class="page-tool" hidden>
                            {{ __('messages.unfollow') }}
                        </button>
                    </form>
                </div>

                <div id="following-table">
                    @include('role.following_table')
                </div>
            </div>

            {{-- Below the list, never above it: the list is what the page is for. --}}
            @if ($offerSchedule ?? false)
                @include('partials.create-schedule-card', ['menuId' => 'following-create-menu'])
            @endif
        </div>
    </div>

{{-- The page's script is resources/js/pages/following.js, named on the request so layouts/app
     loads it ahead of app.js; what the server tells it is this island. --}}
@php
    request()->attributes->set('page_vite_entries', array_merge(request()->attributes->get('page_vite_entries', []), ['resources/js/pages/following.js']));
    $followingPageConfig = [
        'sortBy' => $sortBy,
        'sortDir' => $sortDir,
        't' => [
            'unfollow' => __('messages.unfollow'),
            'delete' => __('messages.delete'),
            'confirm' => __('messages.are_you_sure'),
            'copied' => __('messages.copied'),
            'syncError' => __('messages.sync_error'),
            'notConnected' => __('messages.google_calendar_not_connected'),
            'selectCalendar' => __('messages.select_your_calendar'),
        ],
        'calendarsUrl' => url('/google-calendar/calendars'),
        'memberSyncUrl' => url('/google-calendar/member-sync'),
    ];
@endphp
<script {!! nonce_attr() !!}>
    window.FollowingPageConfig = @json($followingPageConfig);
</script>

</x-app-admin-layout>
