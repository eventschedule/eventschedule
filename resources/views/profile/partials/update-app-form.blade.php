<section>
    @include('profile.partials.heading')
    <p class="form-kit-lead">{{ __('messages.app_update_help') }}</p>

    <div class="form-kit-fields">
        {{-- Two short lines, kept narrow so each value sits beside its name. --}}
        <div class="max-w-xs">
            <div class="event-setting">
                <span class="event-setting-label">{{ __('messages.installed_version') }}</span>
                <span class="settings-mono text-gray-700 dark:text-gray-300"><bdi dir="ltr">{{ $version_installed }}</bdi></span>
            </div>
            <div class="event-setting">
                <span class="event-setting-label">{{ __('messages.latest_version') }}</span>
                <span class="settings-mono text-gray-700 dark:text-gray-300">
                    @if ($version_available !== null)
                        <bdi dir="ltr">{{ $version_available }}</bdi>
                    @else
                        {{ __('messages.unknown') }}
                    @endif
                </span>
            </div>
        </div>

        {{-- $update_available, not a string comparison of the two versions. A failed lookup leaves
             $version_available null, and comparing that against the installed version used to render
             an Update button during any GitHub outage. --}}
        @if ($unfinished ?? null)
            <div class="mt-4">@include('partials.app-update-unfinished')</div>
        @endif

        @if ($update_running_since ?? null)
            {{-- One update at a time (AppUpdateService::RUNNING_KEY): no second button. --}}
            @include('profile.partials.notice', ['noticeText' => __('messages.app_update_running', ['time' => $update_running_since->diffForHumans()]), 'noticeClass' => 'mt-4 mb-0'])
        @elseif ($obstacle ?? null)
            <div class="mt-4">@include('partials.app-update-obstacle')</div>
        @elseif ($files_blocked ?? null)
            <div class="mt-4">@include('partials.app-update-blocked', ['blocked' => $files_blocked])</div>
        @elseif ($update_available)
            {{-- It downloads a release, replaces the app's files and migrates the database, so it
                 asks first. It used to start on the click. data-busy: once confirmed, the layout's
                 submit handler says it is working and refuses a second send. --}}
            <div class="mt-4">@include('partials.app-update-copy', ['docsUrl' => marketing_url('/docs/account-settings#app-update')])</div>
            @if (($files_check ?? null) && ! $files_check['complete'])
                <div class="mt-4">@include('partials.app-update-cut-short')</div>
            @endif

            <form method="POST" action="{{ route('app.update') }}" enctype="multipart/form-data" class="mt-5" data-confirm="{{ __('messages.confirm_app_update') }}" data-busy>
                @csrf
                <x-brand-button type="submit">{{ __('messages.update') }}</x-brand-button>
                <p class="event-hint mt-3" role="status" data-busy-note hidden>{{ __('messages.app_update_in_progress') }}</p>
            </form>
        @elseif ($version_available === null)
            @include('profile.partials.notice', ['noticeText' => __('messages.version_check_failed'), 'noticeClass' => 'mt-4 mb-0'])
        @else
            @unless ($unfinished ?? null)
                <p class="mt-4"><span class="event-status is-on">{{ __('messages.up_to_date') }}</span></p>
            @endunless
            <div class="mt-3">@include('partials.app-update-copy', ['docsUrl' => marketing_url('/docs/account-settings#app-update')])</div>
        @endif
    </div>
</section>
