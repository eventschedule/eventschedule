<section>
    @include('profile.partials.heading')
    {{-- "Connect your Outlook calendar ..." is an invitation, for somebody who has not. --}}
    @unless (auth()->user()->microsoft_token)
    <p class="form-kit-lead">{{ __('messages.microsoft_settings_description') }}</p>
    @endunless

    @include('profile.partials.notice', ['noticeDemo' => true])

    <div class="form-kit-fields {{ is_demo_mode() ? 'opacity-50 pointer-events-none' : '' }}">
        @if (auth()->user()->microsoft_token)
            <div class="event-picked">
                <div class="settings-picked-main">
                    <span class="event-status is-on">{{ __('messages.microsoft_calendar_connected') }}</span>
                </div>
                <div class="settings-picked-actions">
                    <form method="POST" action="{{ route('microsoft.calendar.disconnect') }}" class="inline">
                        @csrf
                        <button type="submit" id="disconnect-microsoft-calendar" data-confirm="{{ __('messages.settings_confirm_disconnect_calendar') }}" class="event-link is-danger">{{ __('messages.disconnect') }}</button>
                    </form>
                </div>
            </div>
            {{-- Connected is half of it: nothing syncs until a schedule is told to. --}}
            <p class="event-hint mt-3">{{ __('messages.settings_calendar_sync_per_schedule', ['section' => __('messages.integrations')]) }}</p>

        @elseif (! config('services.microsoft.client_id'))
            @include('profile.partials.not-configured', ['notConfiguredText' => __('messages.microsoft_calendar_not_configured'), 'notConfiguredGuide' => '/docs/selfhost/microsoft-calendar'])

        @else
            {{-- The same outline as the Google and Facebook buttons, with Microsoft's own mark. --}}
            <a href="{{ is_demo_mode() ? '#' : route('microsoft.calendar.redirect') }}"
                class="inline-flex items-center justify-center px-4 py-3 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-md font-semibold text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[var(--brand-blue)] dark:focus:ring-offset-gray-800 transition ease-in-out duration-150">
                <svg class="w-5 h-5 me-2" viewBox="0 0 23 23" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path fill="#f25022" d="M1 1h10v10H1z"/>
                    <path fill="#7fba00" d="M12 1h10v10H12z"/>
                    <path fill="#00a4ef" d="M1 12h10v10H1z"/>
                    <path fill="#ffb900" d="M12 12h10v10H12z"/>
                </svg>
                {{ __('messages.connect_microsoft_calendar') }}
            </a>
        @endif
    </div>
</section>
