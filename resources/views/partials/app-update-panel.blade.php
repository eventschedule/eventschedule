{{-- App Update (App\View\AppUpdatePanel::data()), the same on both pages that have it: what is
     installed and what is out, how the last update went or how the one that is running goes, and
     then the one thing to do next: Update, or whatever stands in its way and what to do about it.
     $from is the page it is on, 'admin' or 'settings': an answer comes back to it.

     $update_available, never a comparison of the two versions: a failed lookup leaves
     $version_available null, and comparing that used to offer an Update during any GitHub outage.
     The routes the version before this one did not have are asked for first: right after an update,
     a server may still hold that version's cached routes. --}}
@php($checkRoute = $from === 'admin' ? 'admin.app_update.check' : 'app.update.check')
<div class="space-y-4" data-app-update-panel>
    <x-page-flash :keys="['app_update_said' => 'success', 'app_update_refused' => 'error']" />

    <div class="rounded-xl border border-gray-200 dark:border-gray-700 page-stats is-auto">
        <div class="page-stat">
            {{-- bdi + dir=ltr: a version is a left-to-right token even on an RTL page. --}}
            <div class="page-stat-value"><bdi dir="ltr">{{ $version_installed }}</bdi></div>
            <div class="page-stat-label">{{ __('messages.installed_version') }}</div>
        </div>
        <div class="page-stat">
            <div class="page-stat-value {{ $update_available ? 'is-warn' : '' }}"><bdi dir="ltr">{{ $version_available ?? __('messages.unknown') }}</bdi></div>
            <div class="page-stat-label">{{ __('messages.latest_version') }}</div>
        </div>
        <div class="page-stat">
            <div class="page-stat-value">{{ $last_checked_at ? $last_checked_at->diffForHumans() : __('messages.unknown') }}</div>
            <div class="page-stat-label">{{ __('messages.last_checked') }}</div>
        </div>
    </div>

    @if ($unfinished)
        <p><span class="event-status is-warn">{{ __('messages.app_update_not_finished') }}</span></p>
    @elseif ($update_available)
        <p><span class="event-status is-warn">{{ $obstacle?->kind === 'php' ? __('messages.app_update_available_needs_php', $obstacle->with) : __('messages.app_update_available') }}</span></p>
    @elseif ($version_available !== null)
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="event-status is-on">{{ __('messages.up_to_date') }}</span>
            @if ($last_update && ($update_progress['step'] ?? null) !== 'done')
            <span class="text-sm text-gray-600 dark:text-gray-400">{!! __('messages.app_update_last', ['from' => '<bdi dir="ltr">'.e($last_update['from']).'</bdi>', 'time' => e($last_update['at']->diffForHumans())]) !!}</span>
            @endif
        </p>
    @endif

    @if ($unfinished)
        @include('partials.app-update-unfinished')
    @endif

    @include('partials.app-update-outcome')
    @include('partials.app-update-kept')
    @include('partials.app-update-progress')
    @include('partials.app-update-notes')

    @if ($update_running)
        {{-- One update at a time (AppUpdateService::RUNNING_KEY): no second button. --}}
    @elseif ($obstacle)
        @include('partials.app-update-obstacle')
    @elseif ($files_blocked)
        @include('partials.app-update-blocked', ['blocked' => $files_blocked])
    @elseif ($version_available === null)
        <x-page-notice tone="warn">{{ __('messages.version_check_failed') }}</x-page-notice>
    @else
        @include('partials.app-update-copy')
        @include('partials.app-update-cut-short')
    @endif

    {{-- Checking again is the quiet button; updating, which replaces the app's files and migrates
         the database, is the one that goes on, and asks first (data-confirm, read by the layout's
         one handler). data-busy: once confirmed, the same handler says it is working and refuses a
         second send, as the server does. --}}
    @unless ($update_running)
    <div class="page-form-actions">
        @if (Route::has($checkRoute))
        <form method="POST" action="{{ route($checkRoute) }}" class="contents">
            @csrf
            <button type="submit" class="ap-secondary-btn ap-btn inline-flex items-center justify-center px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-lg font-semibold text-base text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[var(--brand-blue)] focus:ring-offset-2 dark:focus:ring-offset-gray-800">
                {{ __('messages.check_for_updates') }}
            </button>
        </form>
        @endif

        @if ($update_available && ! $obstacle && ! $files_blocked)
        <form method="POST" action="{{ $from === 'admin' ? route('admin.app_update.run') : route('app.update') }}" class="contents" data-confirm="{{ __('messages.confirm_app_update') }}" data-busy data-app-update>
            @csrf
            <x-brand-button type="submit" :disabled="is_demo_mode()">{{ __('messages.update') }}</x-brand-button>
            <p class="text-sm text-gray-600 dark:text-gray-400 self-center" role="status" data-busy-note hidden>{{ __('messages.app_update_in_progress') }}</p>
        </form>
        @endif
    </div>
    @endunless

    @if ($update_mail && Route::has('app.update.mail'))
    {{-- Each admin's own (App\Services\Updates\UpdateMail); saved as it is switched. --}}
    <form method="POST" action="{{ route('app.update.mail') }}" class="border-t border-gray-200 dark:border-gray-700 pt-4">
        @csrf
        <input type="hidden" name="from" value="{{ $from }}">
        <x-toggle name="email_updates" id="app-update-mail" data-auto-submit :checked="$update_mail['wanted']" :label="e(__('messages.app_update_mail_setting'))" />
        <div class="ms-14">
            <p class="event-hint">
                @if ($update_mail['can_send'])
                    {!! __('messages.app_update_mail_help', ['email' => '<bdi dir="ltr">'.e($update_mail['email']).'</bdi>']) !!}
                @else
                    {{ __('messages.app_update_mail_not_set_up') }}
                    <x-link :href="marketing_url('/docs/selfhost/email')" target="_blank">{{ __('messages.set_up_email') }}</x-link>
                @endif
            </p>
        </div>
    </form>
    @endif

    @if (($automatic_updates ?? null) && Route::has('app.update.automatic'))
    {{-- The install's own (App\Services\Updates\AutomaticUpdates), off until an admin turns it on. --}}
    <form method="POST" action="{{ route('app.update.automatic') }}" class="border-t border-gray-200 dark:border-gray-700 pt-4">
        @csrf
        <input type="hidden" name="from" value="{{ $from }}">
        <x-toggle name="automatic_updates" id="app-update-automatic" data-auto-submit :checked="$automatic_updates['on']" :label="e(__('messages.app_update_auto_setting'))" />
        <div class="ms-14">
            <p class="event-hint">
                {{ __('messages.app_update_auto_help', ['time' => sprintf('%02d:00', $automatic_updates['hour']), 'timezone' => $automatic_updates['timezone']]) }}
                @unless ($automatic_updates['can_send'])
                    {{ __('messages.app_update_mail_not_set_up') }}
                @endunless
                <x-link :href="marketing_url('/docs/selfhost/installation#automatic-updates')" target="_blank">{{ __('messages.learn_more') }}</x-link>
            </p>
        </div>
    </form>
    @endif
</div>
